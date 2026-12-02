<?php

namespace App\Console\Commands;

use App\Support\AccountDeletionLedger;
use App\Support\AccountPrivacy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ReconcileAccountDeletions extends Command
{
    protected $signature = 'resume-studio:reconcile-account-deletions {--database= : Exact name of the isolated restore database} {--apply : Apply recorded deletions}';

    protected $description = 'Replay account deletions against an isolated recovery database';

    public function handle(): int
    {
        if (! app()->environment('recovery', 'testing') || ! $this->option('apply') ||
            $this->option('database') !== DB::connection()->getDatabaseName()) {
            $this->error('Use an isolated recovery environment, the exact restore database name, and --apply.');

            return self::FAILURE;
        }

        try {
            $ids = AccountDeletionLedger::ids();
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $purged = 0;
        foreach ($ids as $id) {
            $purged += (int) AccountPrivacy::reconcile($id);
        }
        $this->info("Replayed the ledger. Removed {$purged} restored account(s).");

        return self::SUCCESS;
    }
}
