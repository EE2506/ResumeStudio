<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\User;
use App\Support\AccountDeletionLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class RecoveryRetentionTest extends TestCase
{
    use RefreshDatabase;

    public function test_replay_removes_restored_documents_and_revoked_links_and_invalidates_all_sessions(): void
    {
        $this->initializeLedger();
        $owner = User::factory()->create(['remember_token' => Str::random(60)]);
        $expired = $owner->documents()->create(['title' => 'Expired CV', 'type' => 'cv']);
        $expired->refresh();
        $revoked = $owner->documents()->create(['title' => 'Previously shared']);
        $retained = $owner->documents()->create(['title' => 'Still shared']);
        [$expiredToken, $oldExpiredShare] = $this->share($expired);
        [$revokedToken, $oldRevokedShare] = $this->share($revoked);
        [$retainedToken] = $this->share($retained);
        $oldExpired = $expired->getRawOriginal();

        $this->get(route('shares.show', $expiredToken))->assertOk();
        $this->get(route('shares.show', $revokedToken))->assertOk();
        $this->actingAs($owner)->patch(route('documents.lifecycle', $expired), [
            'action' => 'trash', 'revision' => $expired->revision,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue(AccountDeletionLedger::shareRevoked($oldExpiredShare['token_hash']));
        $this->delete(route('documents.unpublish', $revoked))->assertRedirect();
        $this->assertTrue(AccountDeletionLedger::shareRevoked($oldRevokedShare['token_hash']));
        $this->assertDatabaseMissing('document_shares', ['document_id' => $revoked->id]);

        $arguments = ['document' => $expired->id, '--database' => DB::connection()->getDatabaseName(), '--apply' => true];
        $this->artisan('resume-studio:purge-expired-document', $arguments)->assertFailed();
        $this->assertFalse(AccountDeletionLedger::documentDeleted($expired->id));
        DB::table('documents')->where('id', $expired->id)->update(['deleted_at' => now()->subDays(Document::RECOVERY_DAYS)]);
        $this->artisan('resume-studio:purge-expired-document', [...$arguments, '--database' => 'wrong-db'])->assertFailed();
        $this->artisan('resume-studio:purge-expired-document', $arguments)->assertSuccessful();
        $this->assertDatabaseMissing('documents', ['id' => $expired->id]);
        $this->assertTrue(AccountDeletionLedger::documentDeleted($expired->id));

        // Reload pre-deletion rows from the older backup with the current ledger.
        DB::table('documents')->insert($oldExpired);
        DB::table('document_shares')->insert([$oldExpiredShare, $oldRevokedShare]);
        DB::table('sessions')->insert([
            ['id' => 'restored-user-session', 'user_id' => $owner->id, 'payload' => '', 'last_activity' => time()],
            ['id' => 'restored-guest-session', 'user_id' => null, 'payload' => '', 'last_activity' => time()],
        ]);
        $this->get(route('documents.show', $expired))->assertNotFound();
        $this->get(route('shares.show', $expiredToken))->assertNotFound();
        $this->get(route('shares.pdf', [$revokedToken, 'a4']))->assertNotFound();
        $this->get(route('shares.show', $retainedToken))->assertOk();

        $restore = ['--database' => DB::connection()->getDatabaseName(), '--apply' => true];
        $this->artisan('resume-studio:reconcile-recovery', $restore)
            ->expectsOutput('Removed 1 restored document(s) and 1 revoked share(s).')
            ->expectsOutput('Invalidated 2 restored session(s) and 1 remember token(s).')
            ->assertSuccessful();
        $this->assertDatabaseMissing('documents', ['id' => $expired->id]);
        $this->assertModelExists($revoked);
        $this->assertDatabaseMissing('document_shares', ['document_id' => $revoked->id]);
        $this->assertDatabaseCount('sessions', 0);
        $this->assertNull($owner->refresh()->remember_token);
        $this->get(route('shares.show', $retainedToken))->assertOk();
        $this->artisan('resume-studio:reconcile-recovery', $restore)
            ->expectsOutput('Removed 0 restored document(s) and 0 revoked share(s).')
            ->expectsOutput('Invalidated 0 restored session(s) and 0 remember token(s).')
            ->assertSuccessful();
    }

    public function test_republish_rotates_a_revoked_token_when_an_old_snapshot_row_exists(): void
    {
        $this->initializeLedger();
        $owner = User::factory()->create();
        $document = $owner->documents()->create(['title' => 'Republication']);
        $document->forceFill(['revision' => 1, 'content' => ['summary' => 'New snapshot']])->save();
        [$oldToken, $oldShare] = $this->share($document);
        AccountDeletionLedger::recordShare($oldShare['token_hash']);

        $this->actingAs($owner)->post(route('documents.publish', $document), [
            'revision' => 1, 'contact_fields' => [], 'allow_pdf' => false,
        ])->assertRedirect(route('documents.show', $document));

        $newToken = Crypt::decryptString(DB::table('document_shares')->where('document_id', $document->id)->value('encrypted_token'));
        $this->assertNotSame($oldToken, $newToken);
        $this->get(route('shares.show', $oldToken))->assertNotFound();
        $this->get(route('shares.show', $newToken))->assertOk();
    }

    public function test_retention_report_and_cleanup_use_the_same_cutoffs(): void
    {
        $this->freezeTime();
        config(['session.lifetime' => 120]);
        $expiredOwner = User::factory()->create();
        $recentOwner = User::factory()->create();
        $expired = $expiredOwner->documents()->create(['title' => 'Expired draft']);
        $recent = $recentOwner->documents()->create(['title' => 'Recent draft']);
        $expired->forceFill(['deleted_at' => now()->subDays(Document::RECOVERY_DAYS)])->save();
        $recent->forceFill(['deleted_at' => now()->subDays(Document::RECOVERY_DAYS)->addSecond()])->save();
        $codeCutoff = now()->subDay()->timestamp;
        $sessionCutoff = now()->subDays(7)->subMinutes(120)->timestamp;
        foreach ([[$expiredOwner, 0], [$recentOwner, 1]] as [$owner, $offset]) {
            DB::table('email_verification_codes')->insert([
                'user_id' => $owner->id, 'generation' => str_repeat('a', 32), 'digest' => str_repeat('b', 64),
                'attempts' => 0, 'send_history' => '[]', 'expires_at' => $codeCutoff + $offset,
            ]);
            DB::table('sessions')->insert(['id' => "retention-{$offset}", 'user_id' => $owner->id,
                'payload' => '', 'last_activity' => $sessionCutoff + $offset]);
        }
        foreach ([
            ['document.pdf_generated', now()->subDays(90)],
            ['document.pdf_failed', now()->subDays(90)->addSecond()],
            ['security.session_revoked', now()->subDays(365)],
            ['security.google_linked', now()->subDays(365)->addSecond()],
            ['account.deleted', now()->subYears(2)],
        ] as [$event, $createdAt]) {
            DB::table('audit_logs')->insert([
                'event' => $event, 'target_type' => 'user', 'target_id' => $expiredOwner->id, 'created_at' => $createdAt,
            ]);
        }

        $this->artisan('resume-studio:retention-report')
            ->expectsTable(['Category', 'Cutoff', 'Eligible'], [
                ['Drafts in Trash', Document::RECOVERY_DAYS.' days after trashing', 1],
                ['Email verification codes', '24 hours after expiry', 1],
                ['Database sessions', '7 days after expiry', 1],
                ['PDF export events', '90 days after recording', 1],
                ['Security events', '365 days after recording', 1],
            ])->assertSuccessful();
        $this->assertDatabaseCount('documents', 2);
        $this->assertDatabaseCount('email_verification_codes', 2);
        $this->assertDatabaseCount('sessions', 2);
        $this->assertDatabaseCount('audit_logs', 5);

        $this->artisan('resume-studio:retention-cleanup')->assertFailed();
        config(['resume-studio.retention_cleanup_enabled' => true]);
        $this->artisan('resume-studio:retention-cleanup')->assertFailed();
        $this->assertDatabaseCount('documents', 2);
        $this->initializeLedger();
        $this->app->instance('env', 'production');
        $this->artisan('resume-studio:retention-cleanup')->assertFailed();
        $this->app->instance('env', 'testing');

        $this->artisan('resume-studio:retention-cleanup')
            ->expectsTable(['Category', 'Removed'], [
                ['Drafts in Trash', 1], ['Email verification codes', 1],
                ['Database sessions', 1], ['PDF export events', 1], ['Security events', 1],
            ])->assertSuccessful();
        $this->assertDatabaseMissing('documents', ['id' => $expired->id]);
        $this->assertTrue(AccountDeletionLedger::documentDeleted($expired->id));
        $this->assertDatabaseHas('documents', ['id' => $recent->id]);
        $this->assertDatabaseMissing('email_verification_codes', ['user_id' => $expiredOwner->id]);
        $this->assertDatabaseHas('email_verification_codes', ['user_id' => $recentOwner->id]);
        $this->assertDatabaseMissing('sessions', ['id' => 'retention-0']);
        $this->assertDatabaseHas('sessions', ['id' => 'retention-1']);
        $this->assertDatabaseMissing('audit_logs', ['event' => 'document.pdf_generated']);
        $this->assertDatabaseMissing('audit_logs', ['event' => 'security.session_revoked']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'account.deleted']);
        $this->artisan('resume-studio:retention-cleanup')
            ->expectsTable(['Category', 'Removed'], [
                ['Drafts in Trash', 0], ['Email verification codes', 0],
                ['Database sessions', 0], ['PDF export events', 0], ['Security events', 0],
            ])->assertSuccessful();
    }

    public function test_retention_cleanup_skips_overlapping_runs_and_limits_each_batch(): void
    {
        $this->initializeLedger();
        config(['resume-studio.retention_cleanup_enabled' => true]);
        $sessions = [];
        for ($index = 0; $index < 101; $index++) {
            $sessions[] = [
                'id' => "old-{$index}", 'payload' => '', 'last_activity' => now()->subDays(8)->timestamp,
            ];
        }
        DB::table('sessions')->insert($sessions);
        $lock = Cache::lock('resume-studio:retention-cleanup', 3600);
        $this->assertTrue($lock->get());
        try {
            $this->artisan('resume-studio:retention-cleanup')
                ->expectsOutput('Retention cleanup is already running.')->assertSuccessful();
            $this->assertDatabaseCount('sessions', 101);
        } finally {
            $lock->release();
        }

        $this->artisan('resume-studio:retention-cleanup')->assertSuccessful();
        $this->assertDatabaseCount('sessions', 1);
        $this->artisan('resume-studio:retention-cleanup')->assertSuccessful();
        $this->assertDatabaseCount('sessions', 0);
    }

    private function initializeLedger(): void
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'resume-studio-recovery-'.Str::uuid();
        mkdir($directory, 0700);
        touch($directory.DIRECTORY_SEPARATOR.AccountDeletionLedger::MARKER);
        config(['resume-studio.deletion_ledger_path' => $directory]);
    }

    private function share(Document $document): array
    {
        $token = bin2hex(random_bytes(24));
        $share = [
            'document_id' => $document->id, 'token_hash' => hash('sha256', $token),
            'encrypted_token' => Crypt::encryptString($token), 'revision' => 1, 'allow_pdf' => true,
            'snapshot' => Document::encryptRevision(['type' => $document->type, 'summary' => 'Fictional document']),
            'contact_fields' => '[]', 'published_at' => now(),
        ];
        DB::table('document_shares')->insert($share);

        return [$token, $share];
    }
}
