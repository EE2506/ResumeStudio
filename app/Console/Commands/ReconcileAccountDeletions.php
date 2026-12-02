<?php

namespace App\Console\Commands;

use App\Support\AccountDeletionLedger;
use App\Support\AccountPrivacy;
use App\Support\DocumentPrivacy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ReconcileAccountDeletions extends Command
{
    protected $signature = 'resume-studio:reconcile-recovery {--database= : Exact name of the isolated restore database} {--apply : Apply recovery records and revoke sessions}';

    protected $aliases = ['resume-studio:reconcile-account-deletions'];

    protected $description = 'Apply the recovery ledger and revoke sessions in an isolated restore database';

    public function handle(): int
    {
        if (! app()->environment('recovery', 'testing') || ! $this->option('apply') ||
            $this->option('database') !== DB::connection()->getDatabaseName()) {
            $this->error('Use an isolated recovery environment, the exact restore database name, and --apply.');

            return self::FAILURE;
        }

        try {
            $entries = AccountDeletionLedger::entries();
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $purged = 0;
        foreach ($entries['deleted'] as $id) {
            $purged += (int) AccountPrivacy::reconcile($id);
        }
        $documents = 0;
        foreach ($entries['document-deleted'] as $id) {
            $documents += (int) DocumentPrivacy::reconcile($id);
        }
        [$shares, $sessions, $remembered] = DB::transaction(function () use ($entries): array {
            $shares = 0;
            foreach (array_chunk($entries['share-revoked'], 500) as $hashes) {
                $shares += DB::table('document_shares')->whereIn('token_hash', $hashes)->delete();
            }

            return [
                $shares,
                DB::table('sessions')->delete(),
                DB::table('users')->whereNotNull('remember_token')->update(['remember_token' => null]),
            ];
        }, attempts: 3);
        $this->info("Replayed the ledger. Removed {$purged} restored account(s).");
        $this->info("Removed {$documents} restored document(s) and {$shares} revoked share(s).");
        $this->info("Invalidated {$sessions} restored session(s) and {$remembered} remember token(s).");

        return self::SUCCESS;
    }
}
