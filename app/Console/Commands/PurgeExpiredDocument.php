<?php

namespace App\Console\Commands;

use App\Support\AccountDeletionLedger;
use App\Support\DocumentPrivacy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class PurgeExpiredDocument extends Command
{
    protected $signature = 'resume-studio:purge-expired-document {document : Exact UUID of the expired draft} {--database= : Exact database name} {--apply : Permanently remove the draft}';

    protected $description = 'Permanently remove one expired draft and record it for recovery';

    public function handle(): int
    {
        $id = $this->argument('document');
        if (! Str::isUuid($id) || ! $this->option('apply') ||
            $this->option('database') !== DB::connection()->getDatabaseName() || ! AccountDeletionLedger::available()) {
            $this->error('Use an exact document UUID and database name, --apply, and an available recovery ledger.');

            return self::FAILURE;
        }

        try {
            $removed = DocumentPrivacy::purge($id);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        if (! $removed) {
            $this->error('Only expired drafts in Trash can be permanently removed.');

            return self::FAILURE;
        }

        $this->info('Removed one expired draft.');

        return self::SUCCESS;
    }
}
