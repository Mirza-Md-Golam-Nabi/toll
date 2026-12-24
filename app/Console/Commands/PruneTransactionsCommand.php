<?php

namespace App\Console\Commands;

use App\Services\RetentionService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('toll:prune')]
#[Description('Close and delete stale shifts, and delete toll transactions, shift sessions and audit logs older than the retention window set in the admin panel')]
class PruneTransactionsCommand extends Command
{
    public function handle(RetentionService $retention): int
    {
        if (! $retention->isEnabled()) {
            $this->info('Automatic pruning is turned off.');

            return self::SUCCESS;
        }

        $staleSessions = $retention->pruneStaleSessions();
        $tickets = $retention->pruneExpired();
        $sessions = $retention->pruneExpiredSessions();
        $auditLogs = $retention->pruneExpiredAuditLogs();

        $this->info("Kept the last {$retention->days()} days. Closed and deleted {$staleSessions} running shifts. Deleted {$tickets} transactions, {$sessions} shift sessions and {$auditLogs} audit log entries.");

        return self::SUCCESS;
    }
}
