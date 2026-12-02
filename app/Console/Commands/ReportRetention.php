<?php

namespace App\Console\Commands;

use App\Models\Document;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReportRetention extends Command
{
    protected $signature = 'resume-studio:retention-report';

    protected $description = 'Count records eligible under the draft retention schedule without changing data';

    public function handle(): int
    {
        $now = now()->toImmutable();
        $this->info('Dry run using draft retention periods.');
        $this->table(['Category', 'Cutoff', 'Eligible'], [
            ['Drafts in Trash', Document::RECOVERY_DAYS.' days after trashing',
                Document::onlyTrashed()->where('deleted_at', '<=', $now->subDays(Document::RECOVERY_DAYS))->count()],
            ['Email verification codes', '24 hours after expiry',
                DB::table('email_verification_codes')->where('expires_at', '<=', $now->subDay()->timestamp)->count()],
            ['Database sessions', '7 days after expiry',
                DB::table('sessions')->where('last_activity', '<=', $now->subDays(7)->subMinutes((int) config('session.lifetime'))->timestamp)->count()],
            ['PDF export events', '90 days after recording',
                DB::table('audit_logs')->whereIn('event', ['document.pdf_requested', 'document.pdf_generated', 'document.pdf_failed'])
                    ->where('created_at', '<=', $now->subDays(90))->count()],
            ['Security events', '365 days after recording',
                DB::table('audit_logs')->where('event', 'like', 'security.%')->where('created_at', '<=', $now->subDays(365))->count()],
        ]);

        return self::SUCCESS;
    }
}
