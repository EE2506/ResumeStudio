<?php

namespace App\Console\Commands;

use App\Support\AccountDeletionLedger;
use App\Support\RetentionRecords;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class CleanupRetention extends Command
{
    protected $signature = 'resume-studio:retention-cleanup';

    protected $description = 'Remove one bounded batch per approved retention category on opted-in staging';

    public function handle(): int
    {
        if (! RetentionRecords::cleanupEnabled() || ! AccountDeletionLedger::available()) {
            $this->error('Retention cleanup requires enabled staging configuration and an available recovery ledger.');

            return self::FAILURE;
        }

        $counts = Cache::lock('resume-studio:retention-cleanup', 3600)->get(
            fn (): array => RetentionRecords::cleanup(now()->toImmutable()),
        );
        if ($counts === false) {
            $this->info('Retention cleanup is already running.');

            return self::SUCCESS;
        }

        Log::info('Resume Studio retention cleanup completed.', ['removed' => $counts]);
        $this->table(['Category', 'Removed'], array_map(null, array_keys($counts), array_values($counts)));

        return self::SUCCESS;
    }
}
