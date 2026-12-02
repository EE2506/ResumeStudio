<?php

namespace App\Support;

use App\Models\Document;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class RetentionRecords
{
    public const int BATCH_SIZE = 100;

    public static function cleanupEnabled(): bool
    {
        return app()->environment('staging', 'testing') && config('resume-studio.retention_cleanup_enabled') === true;
    }

    /** @return array<string, array{cutoff: string, query: Builder, key: string}> */
    public static function targets(CarbonImmutable $now): array
    {
        return [
            'Drafts in Trash' => [
                'cutoff' => Document::RECOVERY_DAYS.' days after trashing',
                'query' => DB::table('documents')->where('deleted_at', '<=', $now->subDays(Document::RECOVERY_DAYS)),
                'key' => 'id',
            ],
            'Email verification codes' => [
                'cutoff' => '24 hours after expiry',
                'query' => DB::table('email_verification_codes')->where('expires_at', '<=', $now->subDay()->timestamp),
                'key' => 'user_id',
            ],
            'Database sessions' => [
                'cutoff' => '7 days after expiry',
                'query' => DB::table('sessions')->where('last_activity', '<=', $now->subDays(7)->subMinutes((int) config('session.lifetime'))->timestamp),
                'key' => 'id',
            ],
            'PDF export events' => [
                'cutoff' => '90 days after recording',
                'query' => DB::table('audit_logs')->whereIn('event', ['document.pdf_requested', 'document.pdf_generated', 'document.pdf_failed'])
                    ->where('created_at', '<=', $now->subDays(90)),
                'key' => 'id',
            ],
            'Security events' => [
                'cutoff' => '365 days after recording',
                'query' => DB::table('audit_logs')->where('event', 'like', 'security.%')->where('created_at', '<=', $now->subDays(365)),
                'key' => 'id',
            ],
        ];
    }

    /** @return array<string, int> */
    public static function cleanup(CarbonImmutable $now): array
    {
        $deleted = [];
        foreach (self::targets($now) as $category => ['query' => $query, 'key' => $key]) {
            $ids = (clone $query)->orderBy($key)->limit(self::BATCH_SIZE)->pluck($key);
            if ($category === 'Drafts in Trash') {
                $deleted[$category] = 0;
                foreach ($ids as $id) {
                    $deleted[$category] += (int) DocumentPrivacy::purge($id);
                }
            } else {
                // Recheck the cutoff so a renewed code or session survives the batch.
                $deleted[$category] = $query->whereIn($key, $ids)->delete();
            }
        }

        return $deleted;
    }
}
