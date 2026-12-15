<?php

namespace App\Services;

use App\Enums\AuditEvent;
use App\Enums\ShiftStatus;
use App\Exceptions\TollException;
use App\Models\Booth;
use App\Models\Shift;
use App\Models\ShiftSession;
use App\Models\TollTransaction;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Shift lifecycle: open (always with no opening cash) -> collect -> close -> a manager enters the cash
 * collected from the shift, which is reconciled against the tickets.
 */
class ShiftService
{
    public function __construct(private AuditLogger $audit) {}

    public function currentSession(User $user): ?ShiftSession
    {
        return ShiftSession::query()
            ->open()
            ->where('user_id', $user->id)
            ->with(['shift:id,name,start_time,end_time', 'booth:id,code,name'])
            ->latest('opened_at')
            ->first();
    }

    /** The shift whose time window contains the given moment. */
    public function detectShift(?CarbonInterface $at = null): ?Shift
    {
        $at ??= now();

        return Shift::query()->active()->orderBy('sort_order')->get()
            ->first(fn (Shift $shift) => $shift->covers($at));
    }

    public function boothFor(User $user): Booth
    {
        return $user->booth ?? Booth::current() ?? throw TollException::because('No booth is assigned to this user.');
    }

    public function open(User $user, Shift $shift): ShiftSession
    {
        $booth = $this->boothFor($user);

        return DB::transaction(function () use ($user, $shift, $booth): ShiftSession {
            $busy = ShiftSession::query()->open()->where('booth_id', $booth->id)->lockForUpdate()->exists();

            if ($busy) {
                throw TollException::because('Another shift is already open on this booth. Close it first.');
            }

            $session = ShiftSession::query()->create([
                'booth_id' => $booth->id,
                'shift_id' => $shift->id,
                'user_id' => $user->id,
                'status' => ShiftStatus::Open,
                'opened_at' => now(),
                'opening_cash' => 0,
            ]);

            $this->audit->log(AuditEvent::ShiftOpened, $session, new: ['shift' => $shift->name], actor: $user);

            return $session;
        });
    }

    /** Totals for one session in a single aggregate query. */
    public function summary(ShiftSession $session): array
    {
        $row = TollTransaction::query()
            ->where('shift_session_id', $session->id)
            ->selectRaw(TransactionAggregates::columns())
            ->toBase()
            ->first();

        return TransactionAggregates::normalize($row);
    }

    /** Closes the shift without any cash: a manager enters the collected cash later. */
    public function close(ShiftSession $session, ?User $actor = null): ShiftSession
    {
        if (! $session->isOpen()) {
            throw TollException::because('This shift is already closed.');
        }

        return DB::transaction(function () use ($session, $actor): ShiftSession {
            $summary = $this->summary($session);

            $session->update([
                'status' => ShiftStatus::Closed,
                'closed_at' => now(),
                'expected_cash' => (float) $session->opening_cash + $summary['revenue'],
                'transaction_count' => $summary['vehicles'],
            ]);

            $this->audit->log(AuditEvent::ShiftClosed, $session, new: [
                'expected_cash' => $session->expected_cash,
                'vehicles' => $summary['vehicles'],
            ], actor: $actor);

            return $session;
        });
    }

    /** Enters (or corrects) the cash collected from a closed shift and reconciles it against the tickets. */
    public function recordCash(ShiftSession $session, float|string $collectedCash, ?string $notes, User $actor): ShiftSession
    {
        if ($session->isOpen()) {
            throw TollException::because('Close the shift before entering the collected cash.');
        }

        if (! $session->isOwnedHere()) {
            throw TollException::because('Enter the cash of this shift on its booth.');
        }

        return DB::transaction(function () use ($session, $collectedCash, $notes, $actor): ShiftSession {
            $old = $session->only(['declared_cash', 'notes']);
            $summary = $this->summary($session);
            $expected = (float) $session->opening_cash + $summary['revenue'];

            $session->update([
                'expected_cash' => $expected,
                'transaction_count' => $summary['vehicles'],
                'declared_cash' => $collectedCash,
                'cash_difference' => (float) $collectedCash - $expected,
                'notes' => $notes,
            ]);

            $this->audit->log(
                AuditEvent::ShiftCashRecorded,
                $session,
                old: $old,
                new: $session->only(['declared_cash', 'notes']),
                actor: $actor,
            );

            return $session;
        });
    }
}
