<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\User;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class DocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_verified_member_can_create_and_open_a_private_draft(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $title = 'Operations résumé';

        $this->actingAs($owner)->post(route('documents.store'), [
            'title' => $title,
            'user_id' => $other->id,
        ])->assertRedirect(route('dashboard'));

        $document = $owner->documents()->sole();
        $this->assertDatabaseHas('documents', ['id' => $document->id, 'type' => 'resume']);
        $stored = (string) DB::table('documents')->where('id', $document->id)->value('title');
        $this->assertNotSame($title, $stored);
        $encrypter = new Encrypter(app(Encrypter::class)->getKey(), 'aes-256-gcm');
        $this->assertSame($title, $encrypter->decryptString($stored));
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $owner->id,
            'event' => 'document.created',
            'target_type' => 'document',
            'target_id' => $document->id,
        ]);

        $this->get(route('dashboard'))->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('documents.total', 1)->where('documents.data.0.title', $title)->etc());
        $this->get(route('documents.show', $document))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (AssertableInertia $page) => $page->component('documents/Show')->where('title', $title));

        $this->actingAs($other)->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('documents.total', 0)->etc());
        $this->get(route('documents.show', $document))->assertNotFound()->assertDontSee($title);
    }

    public function test_a_normal_member_cannot_create_a_sixth_draft(): void
    {
        $this->actingAs(User::factory()->create());

        for ($index = 1; $index <= Document::NORMAL_LIMIT; $index++) {
            $this->post(route('documents.store'), ['title' => "Draft {$index}"])->assertSessionHasNoErrors();
        }

        $this->from(route('dashboard'))->post(route('documents.store'), ['title' => 'One too many'])
            ->assertRedirect(route('dashboard'))->assertSessionHasErrors('quota');
        $this->assertDatabaseCount('documents', Document::NORMAL_LIMIT);
        $this->assertDatabaseCount('audit_logs', Document::NORMAL_LIMIT);
    }

    public function test_a_cv_can_be_archived_trashed_and_restored_without_reviving_its_public_link(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner)->post(route('documents.store'), ['title' => 'Fictional academic CV', 'type' => 'cv'])
            ->assertSessionHasNoErrors();
        $this->postJson(route('documents.store'), ['title' => 'Invalid draft', 'type' => 'other'])
            ->assertUnprocessable()->assertJsonValidationErrors('type');
        $draft = $owner->documents()->sole();
        $this->assertSame('cv', $draft->type);
        $editor = route('documents.show', $draft);
        $lifecycle = route('documents.lifecycle', $draft);
        $payload = ['basics' => ['name' => 'Fictional applicant'], 'summary' => 'Academic experience'];
        $this->patch(route('documents.update', $draft), $payload + ['revision' => 0])->assertStatus(303);
        $this->patch(route('documents.update', $draft), $payload + ['revision' => 1])->assertStatus(303);
        $this->get($editor)->assertInertia(fn (AssertableInertia $page) => $page->where('type', 'cv'));
        $this->get(route('documents.pdf', [$draft, 'a4']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->post(route('documents.publish', $draft), ['revision' => 2, 'contact_fields' => [], 'allow_pdf' => true])->assertStatus(303);
        $token = decrypt(DB::table('document_shares')->value('encrypted_token'), false);
        $publicUrl = route('shares.show', $token);
        $pdfUrl = route('shares.pdf', [$token, 'a4']);
        $this->get($pdfUrl)->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="cv.pdf"');

        $this->patch($lifecycle, ['action' => 'archive', 'revision' => 2])->assertStatus(303);
        $this->get($editor)->assertNotFound();
        $this->get($publicUrl)->assertOk();
        $this->get(route('dashboard', ['view' => 'archive']))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('savedDocumentCount', 1)->where('documents.data.0.type', 'cv'));
        $this->patchJson($lifecycle, ['action' => 'trash', 'revision' => 2])->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->patch($lifecycle, ['action' => 'trash', 'revision' => 3])->assertStatus(303);
        $this->get($publicUrl)->assertNotFound();
        $this->get($pdfUrl)->assertNotFound();
        $this->get($editor)->assertNotFound();
        $this->get(route('dashboard', ['view' => 'trash']))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('savedDocumentCount', 0)->where('documents.data.0.canRestore', true));

        $this->actingAs(User::factory()->create())->patch($lifecycle, ['action' => 'restore', 'revision' => 4])->assertNotFound();
        $this->get(route('dashboard', ['view' => 'trash']))->assertInertia(fn (AssertableInertia $page) => $page->has('documents.data', 0));
        $this->actingAs($owner)->patch($lifecycle, ['action' => 'restore', 'revision' => 4])->assertStatus(303);
        $this->assertNotNull($draft->fresh()->archived_at);
        $this->patch($lifecycle, ['action' => 'restore', 'revision' => 5])->assertStatus(303);
        $this->get($editor)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('type', 'cv')->where('summary', 'Academic experience')->where('share', null)->has('versions', 1));
        $this->get($publicUrl)->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['target_id' => $draft->id, 'event' => 'document.trashed']);
    }

    public function test_archive_counts_towards_quota_and_trash_restore_requires_an_open_slot_and_unexpired_window(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        for ($index = 1; $index <= Document::NORMAL_LIMIT; $index++) {
            $owner->documents()->create(['title' => "Draft {$index}"]);
        }
        $draft = $owner->documents()->firstOrFail();
        $lifecycle = route('documents.lifecycle', $draft);
        $this->patch($lifecycle, ['action' => 'archive', 'revision' => 0])->assertStatus(303);
        $this->postJson(route('documents.store'), ['title' => 'Extra CV', 'type' => 'cv'])->assertJsonValidationErrors('quota');
        $this->patch($lifecycle, ['action' => 'trash', 'revision' => 1])->assertStatus(303);
        $this->post(route('documents.store'), ['title' => 'Extra CV', 'type' => 'cv'])->assertSessionHasNoErrors();
        $this->patchJson($lifecycle, ['action' => 'restore', 'revision' => 2])->assertUnprocessable()->assertJsonValidationErrors('quota');
        $this->assertTrue($draft->fresh()->trashed());

        $extra = $owner->documents()->where('type', 'cv')->sole();
        $this->patch(route('documents.lifecycle', $extra), ['action' => 'trash', 'revision' => 0])->assertStatus(303);
        $this->travel(Document::RECOVERY_DAYS)->days();
        $this->patchJson($lifecycle, ['action' => 'restore', 'revision' => 2])->assertUnprocessable()->assertJsonValidationErrors('action');
        $this->assertTrue($draft->fresh()->trashed());
    }

    public function test_draft_access_requires_a_verified_member_and_valid_title(): void
    {
        $owner = User::factory()->create();
        $document = $owner->documents()->create(['title' => 'Private synthetic draft']);
        $this->get(route('documents.show', $document))->assertRedirect(route('login'));
        $this->post(route('documents.store'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->unverified()->create());
        $this->get(route('documents.show', $document))->assertRedirect(route('verification.notice'));
        $this->post(route('documents.store'))->assertRedirect(route('verification.notice'));

        $this->actingAs($owner)->post(route('documents.store'), ['title' => str_repeat('x', 121)])
            ->assertSessionHasErrors('title');
        $this->assertDatabaseCount('documents', 1);
    }

    public function test_plus_can_create_beyond_five_and_sees_at_most_twenty_drafts_per_page(): void
    {
        $owner = User::factory()->create();
        DB::table('user_memberships')->insert(['user_id' => $owner->id, 'plan' => 'plus', 'assigned_at' => now()]);

        for ($index = 1; $index <= 20; $index++) {
            $owner->documents()->create(['title' => "Draft {$index}"]);
        }

        $this->actingAs($owner)->post(route('documents.store'), ['title' => 'Extra draft'])->assertSessionHasNoErrors();
        $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('documents.total', 21)->has('documents.data', 20)->etc());
        $this->get(route('dashboard', ['page' => 2]))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('documents.current_page', 2)->has('documents.data', 1)->etc());
    }

    public function test_document_routes_are_unavailable_in_production(): void
    {
        $owner = User::factory()->create();
        $document = $owner->documents()->create(['title' => 'Synthetic draft']);
        $this->app->detectEnvironment(fn () => 'production');

        $token = str()->random(40);
        $this->actingAs($owner)->withSession(['_token' => $token])
            ->post(route('documents.store'), ['title' => 'Disabled', '_token' => $token])->assertNotFound();
        $this->get(route('documents.show', $document))->assertNotFound();
        $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->where('documents', null)->etc());
    }

    public function test_the_owner_can_save_and_reopen_encrypted_editor_content(): void
    {
        $owner = User::factory()->create();
        $draft = $owner->documents()->create(['title' => 'Résumé draft']);
        $url = route('documents.show', $draft);
        $payload = [
            'revision' => 0,
            'basics' => ['name' => 'Alon Dela Peña', 'email' => 'alon@example.invalid', 'location' => 'Quezon City'],
            'summary' => "Inventory reporting.\nProcess documentation.",
        ];

        $this->actingAs($owner)->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('revision', 0)->where('basics', Document::EMPTY_BASICS)->where('summary', ''));
        $this->patch(route('documents.update', $draft), $payload)->assertRedirect($url)->assertSessionHasNoErrors();
        $this->get($url)->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('revision', 1)->where('basics.name', $payload['basics']['name'])
                ->where('basics.email', $payload['basics']['email'])->where('basics.phone', '')->where('summary', $payload['summary']));

        $stored = (string) DB::table('documents')->where('id', $draft->id)->value('content');
        $this->assertStringNotContainsString($payload['basics']['email'], $stored);
        $encrypter = new Encrypter(app(Encrypter::class)->getKey(), 'aes-256-gcm');
        $this->assertSame($payload['summary'], json_decode($encrypter->decryptString($stored), true)['summary']);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $owner->id, 'event' => 'document.updated', 'target_id' => $draft->id]);
    }

    public function test_the_editor_rejects_unauthorized_invalid_and_stale_updates(): void
    {
        $owner = User::factory()->create();
        $draft = $owner->documents()->create(['title' => 'Résumé draft']);
        $url = route('documents.update', $draft);
        $firstSave = ['revision' => 0, 'basics' => [], 'summary' => 'Original summary'];

        $this->patch($url, $firstSave)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->unverified()->create())->patch($url, $firstSave)->assertRedirect(route('verification.notice'));
        $this->actingAs(User::factory()->create())->patch($url, $firstSave)->assertNotFound();

        $this->actingAs($owner)->patch($url, [
            'revision' => 0,
            'basics' => ['website' => 'javascript:alert(1)'],
            'summary' => str_repeat('x', 2001),
        ])->assertSessionHasErrors(['basics.website', 'summary'])->assertSessionMissing('_old_input.basics');
        $this->patch($url, $firstSave)->assertSessionHasNoErrors();
        $this->patch($url, array_replace($firstSave, ['summary' => 'Stale overwrite']))->assertSessionHasErrors('revision');

        $draft->refresh();
        $this->assertSame(1, $draft->revision);
        $this->assertSame('Original summary', $draft->content['summary']);
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_experience_saves_in_order_and_can_be_removed_without_changing_other_sections(): void
    {
        $owner = User::factory()->create();
        $draft = $owner->documents()->create(['title' => 'Résumé draft']);
        $url = route('documents.update', $draft);
        $content = ['basics' => ['name' => 'Alon Dela Peña'], 'summary' => 'Operations summary'];
        $first = $this->rolePayload();
        $second = array_replace($this->rolePayload(), ['title' => 'Current role', 'company' => 'Second company', 'current' => true]);

        $this->actingAs($owner)->patch($url, $content + ['revision' => 0])->assertSessionHasNoErrors();
        $this->get(route('documents.show', $draft))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('experience', [])->where('summary', $content['summary']));

        $this->patch($url, $content + ['revision' => 1, 'experience' => [$first, $second]])->assertSessionHasNoErrors();
        $this->get(route('documents.show', $draft))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('experience.0.company', 'First company')->where('experience.1.title', 'Current role')
            ->where('experience.1.current', true)->where('experience.1.end_date', '')
            ->where('experience.0.achievements', $first['achievements']));
        $this->assertDatabaseHas('documents', ['id' => $draft->id, 'schema_version' => 2]);
        $stored = (string) DB::table('documents')->where('id', $draft->id)->value('content');
        $this->assertStringNotContainsString('First company', $stored);

        $this->patch($url, $content + ['revision' => 2])->assertSessionHasNoErrors();
        $this->assertCount(2, $draft->refresh()->content['experience']);
        $this->patch($url, $content + ['revision' => 3, 'experience' => [$second]])->assertSessionHasNoErrors();
        $this->get(route('documents.show', $draft))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('experience', 1)->where('experience.0.id', $second['id'])
            ->where('summary', $content['summary'])->where('basics.name', $content['basics']['name']));
    }

    public function test_invalid_experience_does_not_change_the_saved_draft(): void
    {
        $owner = User::factory()->create();
        $draft = $owner->documents()->create(['title' => 'Résumé draft']);
        $url = route('documents.update', $draft);
        $content = ['revision' => 0, 'basics' => [], 'summary' => 'Summary'];
        $role = $this->rolePayload();

        $this->actingAs($owner)->patch($url, $content + [
            'experience' => [array_replace($role, ['end_date' => '2020-01'])],
        ])->assertSessionHasErrors('experience.0.end_date')->assertSessionMissing('_old_input.experience');
        $this->patch($url, $content + ['experience' => [$role, $role]])->assertSessionHasErrors('experience.1.id');
        $this->patch($url, $content + ['experience' => array_fill(0, Document::EXPERIENCE_LIMIT + 1, $role)])
            ->assertSessionHasErrors('experience');

        $this->assertSame(0, $draft->refresh()->revision);
        $this->assertNull($draft->content);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_skills_and_custom_sections_save_in_order_and_older_requests_preserve_them(): void
    {
        $owner = User::factory()->create();
        $draft = $owner->documents()->create(['title' => 'Résumé draft']);
        $update = route('documents.update', $draft);
        $show = route('documents.show', $draft);
        $base = ['basics' => ['location' => 'Quezon City'], 'summary' => 'Operations summary'];
        $sections = [
            ['id' => (string) str()->uuid(), 'title' => 'Community work', 'body' => "Organized stock drives.\nPrepared volunteer schedules."],
            ['id' => (string) str()->uuid(), 'title' => 'Selected clients', 'body' => 'Sample client'],
        ];

        $this->actingAs($owner)->patch($update, $base + ['revision' => 0, 'experience' => [$this->rolePayload()]])
            ->assertSessionHasNoErrors();
        $this->get($show)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('skills', '')->where('customSections', [])->has('experience', 1));

        $this->patch($update, $base + ['revision' => 1, 'skills' => "Inventory reporting\r\n\r\n  Forecasting ", 'custom_sections' => $sections])
            ->assertSessionHasNoErrors();
        $this->get($show)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('skills', "Inventory reporting\nForecasting")->where('customSections', $sections)
            ->where('summary', 'Operations summary')->has('experience', 1));
        $this->assertDatabaseHas('documents', ['id' => $draft->id, 'schema_version' => 3]);
        $stored = (string) DB::table('documents')->where('id', $draft->id)->value('content');
        $this->assertStringNotContainsString('Community work', $stored);

        $this->patch($update, $base + ['revision' => 2, 'experience' => $draft->refresh()->content['experience']])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('documents', ['id' => $draft->id, 'schema_version' => 3]);
        $this->get($show)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('skills', "Inventory reporting\nForecasting")->where('customSections', $sections));

        $this->patch($update, $base + ['revision' => 3, 'skills' => '', 'custom_sections' => [$sections[1]]])
            ->assertSessionHasNoErrors();
        $this->get($show)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('skills', '')->where('customSections', [$sections[1]])->has('experience', 1));
    }

    public function test_invalid_skills_and_custom_sections_are_not_saved_or_flashed(): void
    {
        $owner = User::factory()->create();
        $draft = $owner->documents()->create(['title' => 'Résumé draft']);
        $url = route('documents.update', $draft);
        $base = ['revision' => 0, 'basics' => [], 'summary' => 'Summary'];
        $section = ['id' => (string) str()->uuid(), 'title' => 'Section', 'body' => 'Synthetic text'];

        $this->actingAs($owner)->patch($url, $base + ['skills' => implode("\n", array_fill(0, Document::SKILL_LIMIT + 1, 'Skill'))])
            ->assertSessionHasErrors('skills')->assertSessionMissing('_old_input.skills');
        $this->patch($url, $base + ['skills' => str_repeat('x', Document::SKILL_LENGTH + 1)])
            ->assertSessionHasErrors('skills');
        $this->patch($url, $base + ['custom_sections' => [array_replace($section, ['title' => ''])]])
            ->assertSessionHasErrors('custom_sections.0.title')->assertSessionMissing('_old_input.custom_sections');
        $this->patch($url, $base + ['custom_sections' => array_fill(0, Document::CUSTOM_SECTION_LIMIT + 1, $section)])
            ->assertSessionHasErrors(['custom_sections', 'custom_sections.1.id']);

        $this->assertSame(0, $draft->refresh()->revision);
        $this->assertNull($draft->content);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_only_the_owner_can_download_saved_draft_pdfs(): void
    {
        $owner = User::factory()->create();
        $draft = $owner->documents()->create(['title' => 'Operations résumé']);
        $url = route('documents.pdf', [$draft, 'a4']);

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
        $this->assertDatabaseCount('audit_logs', 0);

        $this->actingAs($owner)->get(route('documents.pdf', [$draft, 'invalid']))->assertNotFound();
        foreach (['a4', 'letter'] as $paper) {
            $response = $this->get(route('documents.pdf', [$draft, $paper]))->assertOk()
                ->assertHeader('Content-Type', 'application/pdf')
                ->assertHeader('Content-Disposition', 'attachment; filename=operations-resume.pdf')
                ->assertHeader('Cache-Control', 'no-store, private');
            $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
        }

        $this->assertDatabaseCount('audit_logs', 4);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $owner->id, 'target_id' => $draft->id, 'event' => 'document.pdf_requested']);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $owner->id, 'target_id' => $draft->id, 'event' => 'document.pdf_generated']);
    }

    public function test_private_versions_restore_as_a_new_revision_and_preserve_current_content(): void
    {
        $owner = User::factory()->create();
        $draft = $owner->documents()->create(['title' => 'Versioned résumé']);
        $update = route('documents.update', $draft);
        $show = route('documents.show', $draft);
        $restore = route('documents.restore', [$draft, 1]);

        $this->actingAs($owner)->patch($update, ['revision' => 0, 'basics' => [], 'summary' => 'First saved version'])
            ->assertSessionHasNoErrors();
        $this->patch($update, ['revision' => 1, 'basics' => [], 'summary' => 'Second saved version', 'skills' => 'Reporting'])
            ->assertSessionHasNoErrors();
        $this->get($show)->assertInertia(fn (AssertableInertia $page) => $page->has('versions', 1)->where('versions.0.revision', 1));

        $this->actingAs(User::factory()->create())->post($restore, ['revision' => 2])->assertNotFound();
        $this->actingAs($owner)->post($restore, ['revision' => 1])->assertSessionHasErrors('revision');
        $this->post(route('documents.restore', [$draft, 999]), ['revision' => 2])->assertNotFound();
        $this->post($restore, ['revision' => 2])->assertRedirect($show)->assertSessionHasNoErrors();
        $this->get($show)->assertInertia(fn (AssertableInertia $page) => $page->where('revision', 3)
            ->where('summary', 'First saved version')->where('skills', '')->has('versions', 2)->where('versions.0.revision', 2));

        $stored = (string) DB::table('document_versions')->where('document_id', $draft->id)->where('revision', 2)->value('content');
        $this->assertStringNotContainsString('Second saved version', $stored);
        $this->assertSame('Second saved version', Document::decryptRevision($stored)['summary']);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $owner->id, 'target_id' => $draft->id, 'event' => 'document.version_restored']);
    }

    public function test_switching_templates_preserves_content_and_validates_the_template(): void
    {
        $owner = User::factory()->create();
        $draft = $owner->documents()->create(['title' => 'Template fixture']);
        $this->actingAs($owner)->get(route('documents.show', $draft))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('template', Document::DEFAULT_TEMPLATE));

        $update = route('documents.update', $draft);
        $data = ['revision' => 0, 'basics' => [], 'summary' => 'Summary', 'experience' => [$this->rolePayload()], 'skills' => 'Reporting'];
        $this->patchJson($update, $data + ['template' => 'unknown'])->assertUnprocessable()->assertJsonValidationErrors('template');
        $this->patch($update, $data + ['template' => 'modern-two-column'])->assertStatus(303)->assertSessionHasNoErrors();
        $this->patch($update, ['revision' => 1, 'basics' => [], 'summary' => 'Summary', 'template' => 'portfolio-grid'])
            ->assertStatus(303)->assertSessionHasNoErrors();
        $this->get(route('documents.show', $draft))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('template', 'portfolio-grid')->where('skills', 'Reporting')->has('experience', 1));
        $this->get(route('documents.pdf', [$draft, 'letter']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_public_shares_use_an_explicit_revocable_snapshot(): void
    {
        $owner = User::factory()->create();
        $draft = $owner->documents()->create(['title' => 'Private workspace title']);
        $update = route('documents.update', $draft);
        $publish = route('documents.publish', $draft);
        $revoke = route('documents.unpublish', $draft);
        $basics = ['name' => 'Published Applicant', 'email' => 'hidden@example.invalid', 'phone' => '+63 999 000 0000'];
        $options = ['revision' => 1, 'contact_fields' => ['phone'], 'allow_pdf' => false];
        $this->actingAs($owner)->patch($update, ['revision' => 0, 'basics' => $basics, 'summary' => '<script>Original version</script>'])
            ->assertStatus(303);
        $this->actingAs(User::factory()->create())->post($publish, $options)->assertNotFound();
        $this->delete($revoke)->assertNotFound();
        $this->actingAs($owner)->post($publish, $options)->assertStatus(303)->assertSessionHasNoErrors();

        $row = DB::table('document_shares')->where('document_id', $draft->id)->firstOrFail();
        $token = decrypt($row->encrypted_token, false);
        $this->assertSame(hash('sha256', $token), $row->token_hash);
        $this->assertStringNotContainsString('Published Applicant', $row->snapshot);
        $this->assertArrayNotHasKey('email', Document::decryptRevision($row->snapshot)['basics']);
        $path = route('shares.show', $token);
        $pdf = route('shares.pdf', [$token, 'a4']);
        auth()->guard()->forgetUser();
        $this->get($path)->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Published Applicant')->assertSee('<script>Original version</script>')
            ->assertDontSee('<script>', false)->assertSee('+63 999 000 0000')
            ->assertDontSee('hidden@example.invalid')->assertDontSee('Private workspace title')->assertDontSee($draft->id);
        $this->get($pdf)->assertNotFound();

        $this->actingAs($owner)->patch($update, ['revision' => 1, 'basics' => $basics, 'summary' => 'Edited draft'])
            ->assertStatus(303);
        $this->get($path)->assertSee('Original version')->assertDontSee('Edited draft');
        $this->postJson($publish, $options)->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->post($publish, ['revision' => 2, 'contact_fields' => [], 'allow_pdf' => true])->assertStatus(303);
        $this->get($path)->assertSee('Edited draft')->assertDontSee('+63 999 000 0000')->assertSee('Download PDF');
        $this->get($pdf)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->delete($revoke)->assertStatus(303);
        $this->get($path)->assertNotFound();
        $this->get($pdf)->assertNotFound();
        $this->post($publish, ['revision' => 2, 'contact_fields' => [], 'allow_pdf' => false])->assertStatus(303);
        $this->get($path)->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['target_id' => $draft->id, 'event' => 'document.unpublished']);
    }

    public function test_website_links_preserve_legacy_data_and_only_publish_on_opt_in(): void
    {
        $owner = User::factory()->create();
        $draft = $owner->documents()->create(['title' => 'Legacy CV', 'type' => 'cv']);
        $links = ['https://portfolio.example.test/', 'https://github.example.test/sample'];
        $draft->content = ['basics' => ['name' => 'Fictional applicant', 'website' => $links[0]], 'summary' => 'Example'];
        $draft->revision = 1;
        $draft->save();
        $show = route('documents.show', $draft);
        $update = route('documents.update', $draft);
        $publish = route('documents.publish', $draft);

        $this->actingAs($owner)->get($show)->assertInertia(fn (AssertableInertia $page) => $page->where('basics.websites', [$links[0]]));
        $this->post($publish, ['revision' => 1, 'contact_fields' => ['website'], 'allow_pdf' => false])->assertStatus(303);
        $snapshot = DB::table('document_shares')->sole();
        $shared = route('shares.show', decrypt($snapshot->encrypted_token, false));
        DB::table('document_shares')->where('document_id', $draft->id)->update([
            'snapshot' => Document::encryptRevision(['type' => 'cv', 'basics' => ['website' => $links[0]]]),
        ]);
        $this->get($shared)->assertOk()->assertSee('href="'.$links[0].'"', false);

        $labels = ['Portfolio', 'GitHub'];
        $payload = ['revision' => 1, 'summary' => 'Example', 'basics' => ['websites' => $links, 'website_labels' => $labels]];
        $unsafe = array_replace($payload, ['basics' => ['websites' => [$links[0], 'javascript:alert(1)']]]);
        $this->patchJson($update, $unsafe)->assertUnprocessable()->assertJsonValidationErrors('basics.websites.1');
        $extraName = array_replace($payload, ['basics' => ['websites' => [$links[0]], 'website_labels' => $labels]]);
        $this->patchJson($update, $extraName)->assertUnprocessable()->assertJsonValidationErrors('basics.website_labels');
        $this->patch($update, $payload)->assertStatus(303);
        $this->assertSame(9, $draft->fresh()->schema_version);
        $this->assertSame($links, $draft->fresh()->content['basics']['websites']);
        $this->assertSame($labels, $draft->fresh()->content['basics']['website_labels']);
        $this->get($shared)->assertDontSee($links[1]);

        $pdfText = implode("\n", $this->getJson(route('documents.health', [$draft, 'a4']))->assertOk()->json('text'));
        foreach ($labels as $label) {
            $this->assertStringContainsString($label, $pdfText);
        }
        $this->post($publish, ['revision' => 2, 'contact_fields' => [], 'allow_pdf' => false])->assertStatus(303);
        $this->get($shared)->assertDontSee($links[0])->assertDontSee($links[1])->assertDontSee('GitHub');
        $this->post($publish, ['revision' => 2, 'contact_fields' => ['website'], 'allow_pdf' => true])->assertStatus(303);
        $this->get($shared)->assertSee('href="'.$links[0].'">Portfolio</a>', false)->assertSee('href="'.$links[1].'">GitHub</a>', false);

        $this->post(route('documents.profile.save', $draft), [
            'revision' => 2, 'profile_revision' => 0, 'sections' => ['basics'],
        ])->assertStatus(303);
        $this->get($show)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('professionalProfile.sections.basics.data.websites', $links)
            ->where('professionalProfile.sections.basics.data.website_labels', $labels));
        $this->post(route('documents.restore', [$draft, 1]), ['revision' => 2])->assertStatus(303);
        $this->get($show)->assertInertia(fn (AssertableInertia $page) => $page->where('basics.websites', [$links[0]]));
    }

    /** @return array{id: string, title: string, company: string, start_date: string, end_date: string, current: bool, achievements: string} */
    private function rolePayload(): array
    {
        return [
            'id' => (string) str()->uuid(),
            'title' => 'Inventory coordinator',
            'company' => 'First company',
            'start_date' => '2021-03',
            'end_date' => '2023-02',
            'current' => false,
            'achievements' => "Improved stock reporting.\nDocumented the receiving process.",
        ];
    }
}
