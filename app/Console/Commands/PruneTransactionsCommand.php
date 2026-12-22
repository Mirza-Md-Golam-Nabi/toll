<?php

namespace App\Console\Commands;

use App\Services\RetentionService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('toll:prune')]
#[Description('Delete toll transactions older than the retention window set in the admin panel')]
class PruneTransactionsCommand extends Command
{
    public function handle(RetentionService $retention): int
    {
        if (! $retention->isEnabled()) {
            $this->info('Automatic pruning is turned off.');

            return self::SUCCESS;
        }

        $deleted = $retention->pruneExpired();

        $this->info("Kept the last {$retention->days()} days. Deleted {$deleted} transactions.");

        return self::SUCCESS;
    }
}
