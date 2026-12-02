<?php

namespace Tests\Feature\Settings;

use App\Models\Document;
use App\Models\User;
use App\Support\AccountDeletionLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AccountPrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_download_requires_the_current_password_and_excludes_other_members_and_secrets(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $draft = $owner->documents()->create(['title' => 'Personal draft', 'type' => 'cv']);
        $trash = $owner->documents()->create(['title' => 'My Trash']);
        $trash->delete();
        $other->documents()->create(['title' => 'Someone else’s document']);
        DB::table('document_versions')->insert([
            'document_id' => $draft->id, 'revision' => 1, 'schema_version' => 9,
            'content' => Document::encryptRevision(['summary' => 'My earlier summary']), 'saved_at' => now(),
        ]);
        $token = $this->publishFixture($draft);

        $this->get(route('profile.export'))->assertRedirect(route('login'));
        $this->actingAs($owner)->get(route('profile.export'))->assertForbidden();
        $this->post(route('profile.export.authorize'), ['current_password' => 'incorrect'])
            ->assertSessionHasErrors('current_password')->assertSessionMissing('_old_input.current_password');
        $this->post(route('profile.export.authorize'), ['current_password' => 'password'], ['X-Inertia' => 'true'])
            ->assertStatus(409)->assertHeader('X-Inertia-Location', route('profile.export'));
        $response = $this->get(route('profile.export'))->assertOk()->assertDownload('resume-studio-account.json');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $raw = $response->streamedContent();
        $json = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        $documents = collect($json['documents'])->keyBy('id');
        $this->assertSame($owner->email, $json['account']['email']);
        $this->assertArrayNotHasKey('password', $json['account']);
        $this->assertCount(2, $documents);
        $this->assertNotNull($documents[$trash->id]['deleted_at']);
        $this->assertSame('My earlier summary', $documents[$draft->id]['versions'][0]['content']['summary']);
        $this->assertSame('Shared summary', $documents[$draft->id]['published_snapshot']['snapshot']['summary']);
        $this->assertStringNotContainsString($token, $raw);
        $this->assertStringNotContainsString(hash('sha256', $token), $raw);
        $this->assertStringNotContainsString($other->email, $raw);
        $this->get(route('profile.export'))->assertForbidden();
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $owner->id, 'event' => 'account.export_requested']);

        $this->post(route('profile.export.authorize'), ['current_password' => 'password'])->assertRedirect(route('profile.export'));
        $this->travel(61)->seconds();
        $this->get(route('profile.export'))->assertForbidden();
    }

    public function test_deletion_survives_reloading_older_account_records_and_replay_is_idempotent(): void
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'resume-studio-deletions-'.Str::uuid();
        mkdir($directory, 0700);
        touch($directory.DIRECTORY_SEPARATOR.AccountDeletionLedger::MARKER);
        config(['resume-studio.deletion_ledger_path' => $directory]);

        $member = User::factory()->create(['remember_token' => Str::random(60)]);
        $developer = User::factory()->create();
        $developer->forceFill(['role' => 'developer'])->save();
        $other = User::factory()->create();
        $otherDraft = $other->documents()->create(['title' => 'Keep this draft']);
        $draft = $member->documents()->create(['title' => 'Test draft']);
        $token = $this->publishFixture($draft);
        $session = ['id' => 'deletion-test-session', 'user_id' => $member->id, 'payload' => '', 'last_activity' => now()->timestamp];
        DB::table('sessions')->insert($session);
        DB::table('password_reset_tokens')->insert(['email' => $member->email, 'token' => 'old-reset-token']);
        $oldShare = (array) DB::table('document_shares')->where('document_id', $draft->id)->first();

        $this->get(route('shares.show', $token))->assertOk();
        $this->actingAs($developer)->delete(route('profile.destroy'), ['password' => 'password'])->assertForbidden();
        $this->assertModelExists($developer);
        $this->actingAs($member)->delete(route('profile.destroy'), ['password' => 'incorrect'])
            ->assertSessionHasErrors('password');
        $this->assertFalse(AccountDeletionLedger::contains($member->id));
        $this->assertModelExists($member);
        $this->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect('/');
        $this->assertGuest();
        $this->assertTrue(AccountDeletionLedger::contains($member->id));
        $this->assertModelMissing($member);
        $this->assertDatabaseMissing('documents', ['id' => $draft->id]);
        $this->assertDatabaseMissing('document_shares', ['document_id' => $draft->id]);
        $this->assertDatabaseMissing('sessions', ['id' => $session['id']]);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $member->email]);
        $this->get(route('shares.show', $token))->assertNotFound();

        // Reload pre-deletion database rows while preserving the independent ledger.
        DB::table('users')->insert($member->getRawOriginal());
        DB::table('documents')->insert($draft->getRawOriginal());
        DB::table('document_shares')->insert($oldShare);
        DB::table('sessions')->insert($session);
        $this->get(route('shares.show', $token))->assertNotFound();
        $this->get(route('shares.pdf', [$token, 'a4']))->assertNotFound();
        $this->actingAs($member)->get(route('profile.edit'))->assertForbidden();
        $this->assertGuest();

        $command = 'resume-studio:reconcile-account-deletions';
        $database = DB::connection()->getDatabaseName();
        $this->artisan($command, ['--database' => 'wrong', '--apply' => true])->assertFailed();
        $this->artisan($command, ['--database' => $database])->assertFailed();
        $this->artisan($command, ['--database' => $database, '--apply' => true])
            ->expectsOutput('Replayed the ledger. Removed 1 restored account(s).')->assertSuccessful();
        $this->artisan($command, ['--database' => $database, '--apply' => true])
            ->expectsOutput('Replayed the ledger. Removed 0 restored account(s).')->assertSuccessful();
        $this->assertModelMissing($member);
        $this->assertDatabaseMissing('sessions', ['id' => $session['id']]);
        $this->assertModelExists($otherDraft);
        $this->get(route('shares.show', $token))->assertNotFound();
    }

    public function test_replay_refuses_a_missing_ledger_and_recovery_http_stays_offline(): void
    {
        $database = DB::connection()->getDatabaseName();
        $this->artisan('resume-studio:reconcile-account-deletions', ['--database' => $database, '--apply' => true])
            ->assertFailed();

        $this->app->instance('env', 'recovery');
        $this->get('/up')->assertServiceUnavailable();
    }

    private function publishFixture(Document $document): string
    {
        $token = bin2hex(random_bytes(24));
        DB::table('document_shares')->insert([
            'document_id' => $document->id, 'token_hash' => hash('sha256', $token), 'encrypted_token' => encrypt($token),
            'snapshot' => Document::encryptRevision(['type' => $document->type, 'summary' => 'Shared summary']),
            'revision' => 1, 'allow_pdf' => true, 'contact_fields' => '[]', 'published_at' => now(),
        ]);

        return $token;
    }
}
