<?php

namespace App\Services;

use App\Enums\AppMode;
use App\Enums\AuditEvent;
use App\Enums\ShiftStatus;
use App\Models\AuditLog;
use App\Models\ShiftSession;
use App\Models\TollTransaction;
use App\Models\User;
use App\Support\Settings;
use App\Support\Toll;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the database small by removing old toll transactions, the shift sessions they belonged to
 * and old audit log entries.
 *
 * The daily job runs pruneStaleSessions(), pruneExpired(), pruneExpiredSessions() and
 * pruneExpiredAuditLogs() on a retention window the admin sets. By hand, an admin can clear the tickets of one closed shift with purgeSession(), or remove
 * the closed shift together with its tickets with deleteSession().
 */
class RetentionService
{
    public function __construct(private AuditLogger $audit, private ShiftService $shifts) {}

    /** Whether the daily automatic prune is switched on. */
    public function isEnabled(): bool
    {
        return (bool) Settings::get('retention_enabled', true);
    }

    /** How many days of tickets to keep (at least one). */
    public function days(): int
    {
        return max(1, (int) Settings::get('retention_days', 7));
    }

    /** Tickets issued before this moment are considered expired. */
    public function cutoff(?CarbonInterface $now = null): CarbonImmutable
    {
        return CarbonImmutable::instance($now ?? now())->subDays($this->days());
    }

    /**
     * Close and delete every shift left running since before the retention cutoff, together with all
     * of its tickets. Each shift is closed the normal way first, so its summary and the closing are
     * recorded in the audit log. On a syncing booth, a shift whose tickets have not reached central
     * yet is only closed; it is deleted with the other closed shifts once its tickets are delivered.
     *
     * @return int the number of shift sessions deleted
     */
    public function pruneStaleSessions(?CarbonInterface $now = null): int
    {
        $cutoff = $this->cutoff($now);
        $deleted = 0;

        ShiftSession::query()
            ->open()
            ->where('opened_at', '<', $cutoff)
            ->get()
            ->each(function (ShiftSession $session) use (&$deleted): void {
                $this->shifts->close($session);

                if ($this->hasUndeliveredTickets($session)) {
                    return;
                }

                $deleted += (int) $this->deleteSession($session);
            });

        return $deleted;
    }

    /**
     * Delete every expired ticket: issued before the retention cutoff and belonging to a shift that
     * is no longer running. On a booth that syncs to a central server, tickets not yet delivered are
     * kept until they are, so nothing is lost before it reaches central.
     *
     * @return int the number of tickets deleted
     */
    public function pruneExpired(?CarbonInterface $now = null): int
    {
        $cutoff = $this->cutoff($now);

        $deleted = $this->deleteIn(
            $this->keepUnsynced(
                $this->notRunning(
                    TollTransaction::query()->where('issued_at', '<', $cutoff)
                )
            )
        );

        if ($deleted > 0) {
            $this->audit->log(AuditEvent::Deleted, null, [], [
                'retention' => 'expired',
                'deleted' => $deleted,
                'kept_days' => $this->days(),
                'cutoff' => $cutoff->toDateTimeString(),
            ]);
        }

        return $deleted;
    }

    /**
     * Delete every expired shift session: closed before the retention cutoff and with no tickets
     * left. Run it after pruneExpired(), which removes their tickets first; a session whose tickets
     * were kept (for example not yet synced) is kept with them. On a syncing booth, sessions not yet
     * delivered to central are kept too.
     *
     * @return int the number of shift sessions deleted
     */
    public function pruneExpiredSessions(?CarbonInterface $now = null): int
    {
        $cutoff = $this->cutoff($now);

        $deleted = $this->deleteIn(
            $this->keepUnsynced(
                ShiftSession::query()
                    ->where('status', '!=', ShiftStatus::Open->value)
                    ->where(fn (Builder $query) => $query
                        ->where('closed_at', '<', $cutoff)
                        ->orWhere(fn (Builder $query) => $query->whereNull('closed_at')->where('opened_at', '<', $cutoff)))
                    ->whereDoesntHave('transactions')
            )
        );

        if ($deleted > 0) {
            $this->audit->log(AuditEvent::Deleted, null, [], [
                'retention' => 'expired_shift_sessions',
                'deleted' => $deleted,
                'kept_days' => $this->days(),
                'cutoff' => $cutoff->toDateTimeString(),
            ]);
        }

        return $deleted;
    }

    /**
     * Delete every audit log entry older than the retention cutoff. On a syncing booth, entries not
     * yet delivered to central are kept until they are. One new entry records the prune itself.
     *
     * @return int the number of audit log entries deleted
     */
    public function pruneExpiredAuditLogs(?CarbonInterface $now = null): int
    {
        $cutoff = $this->cutoff($now);

        $deleted = $this->deleteIn(
            $this->keepUnsynced(AuditLog::query()->where('created_at', '<', $cutoff))
        );

        if ($deleted > 0) {
            $this->audit->log(AuditEvent::Deleted, null, [], [
                'retention' => 'expired_audit_logs',
                'deleted' => $deleted,
                'kept_days' => $this->days(),
                'cutoff' => $cutoff->toDateTimeString(),
            ]);
        }

        return $deleted;
    }

    /**
     * Delete one closed shift session by hand, together with all of its tickets. Running shifts are
     * refused so a shift in progress can never be lost.
     *
     * @return bool whether the session was deleted
     */
    public function deleteSession(ShiftSession $session, ?User $actor = null): bool
    {
        if ($session->status === ShiftStatus::Open) {
            return false;
        }

        $tickets = DB::transaction(function () use ($session): int {
            $tickets = $this->deleteIn(TollTransaction::query()->where('shift_session_id', $session->id));

            ShiftSession::query()->whereKey($session->id)->delete();

            return $tickets;
        });

        $this->audit->log(AuditEvent::Deleted, $session, [], [
            'retention' => 'shift_session_deleted',
            'deleted' => $tickets,
            'shift_id' => $session->shift_id,
            'user_id' => $session->user_id,
            'opened_at' => $session->opened_at?->toDateTimeString(),
            'closed_at' => $session->closed_at?->toDateTimeString(),
            'expected_cash' => $session->expected_cash,
            'declared_cash' => $session->declared_cash,
        ], actor: $actor);

        return true;
    }

    /**
     * Delete every ticket of one closed shift session by hand. Running shifts are refused so a shift
     * in progress can never lose its tickets.
     *
     * @return int the number of tickets deleted
     */
    public function purgeSession(ShiftSession $session, ?User $actor = null): int
    {
        if ($session->status === ShiftStatus::Open) {
            return 0;
        }

        $deleted = $this->deleteIn(
            TollTransaction::query()->where('shift_session_id', $session->id)
        );

        if ($deleted > 0) {
            $this->audit->log(AuditEvent::Deleted, $session, [], [
                'retention' => 'shift_session',
                'deleted' => $deleted,
            ], actor: $actor);
        }

        return $deleted;
    }

    /** Exclude tickets whose shift is still open. */
    private function notRunning(Builder $query): Builder
    {
        return $query->whereDoesntHave('shiftSession', function (Builder $session): void {
            $session->where('status', ShiftStatus::Open->value);
        });
    }

    /** Whether a syncing booth still holds tickets of this shift that central has not received. */
    private function hasUndeliveredTickets(ShiftSession $session): bool
    {
        return AppMode::isBooth()
            && Toll::syncEnabled()
            && TollTransaction::query()->where('shift_session_id', $session->id)->whereNull('synced_at')->exists();
    }

    /** On a syncing booth, keep records that have not reached the central server yet. */
    private function keepUnsynced(Builder $query): Builder
    {
        if (AppMode::isBooth() && Toll::syncEnabled()) {
            $query->whereNotNull('synced_at');
        }

        return $query;
    }

    /** Delete the matched rows in batches; returns how many were removed. */
    private function deleteIn(Builder $query): int
    {
        $deleted = 0;

        do {
            $batch = (clone $query)->limit(1000)->delete();
            $deleted += $batch;
        } while ($batch > 0);

        return $deleted;
    }
}
