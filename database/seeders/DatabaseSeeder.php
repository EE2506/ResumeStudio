<?php

namespace Database\Seeders;

use App\Support\WorkspaceAvailability;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (! WorkspaceAvailability::enabled()) {
            return;
        }

        $staging = app()->environment('staging');
        $version = $staging ? 'staging-1' : 'local-1';
        $policies = $staging ? [
            'terms' => 'This restricted staging workspace is for testing only. Use fictional documents and do not upload real résumés or CVs.',
            'privacy' => 'The staging workspace stores your test account, fictional documents, and policy choices in its own database. It uses your test email address to send verification messages.',
        ] : [
            'terms' => 'This local prototype is for testing with fictional information. Use it to exercise account registration and the member workspace.',
            'privacy' => 'This local prototype stores your fictional name, email, and policy choices in a local database. It uses a local log for verification email.',
        ];

        DB::transaction(function () use ($policies, $version): void {
            foreach ($policies as $slug => $body) {
                DB::table('legal_documents')->insertOrIgnore(['slug' => $slug]);
                DB::table('legal_versions')->insertOrIgnore([
                    'document_slug' => $slug,
                    'version' => $version,
                    'body' => $body,
                    'body_hash' => hash('sha256', $body),
                    'effective_at' => '2026-11-30 00:00:00',
                ]);
            }
        });
    }
}
