<?php

namespace App\Services;

use App\Enums\AppMode;
use App\Enums\AuditEvent;
use App\Enums\ShiftStatus;
use App\Models\ShiftSession;
use App\Models\TollTransaction;
use App\Models\User;
use App\Support\Settings;
use App\Support\Toll;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Keeps the database small by removing old toll transactions. Only the ticket rows are deleted;
 * shift session summaries and the audit trail are never touched, so the system still has a record
 * of how many shifts ran and who worked them.
 *
 * Two entry points: pruneExpired() runs daily on a retention window the admin sets, and
 * purgeSession() lets an admin clear the tickets of one closed shift by hand.
 */
class RetentionService
{
    public function __construct(private AuditLogger $audit) {}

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

    /** On a syncing booth, keep tickets that have not reached the central server yet. */
    private function keepUnsynced(Builder $query): Builder
    {
        if (AppMode::isBooth() && Toll::syncEnabled()) {
            $query->whereNotNull('synced_at');
        }

        return $query;
    }

    /** Delete the matched tickets in batches; returns how many were removed. */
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
