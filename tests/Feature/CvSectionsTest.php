<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\User;
use App\Support\ResumePdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class CvSectionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_structured_cv_content_survives_saves_and_restore_and_public_snapshots_omit_private_fields(): void
    {
        $owner = User::factory()->create();
        $draft = $owner->documents()->create(['type' => 'cv', 'title' => 'Test CV']);
        $update = route('documents.update', $draft);
        $payload = ['basics' => [], 'summary' => 'Private professional summary', 'template' => 'editorial-serif'];
        $this->actingAs($owner)->patch($update, $payload + ['revision' => 0])->assertStatus(303);
        $this->get(route('documents.show', $draft))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('summary', $payload['summary'])->where('cv.profile.hidden', false)->has('cv.projects', 0));

        $cv = [
            'profile' => ['hidden' => true, 'objectives' => 'Private career goals'],
            'projects' => [
                ['id' => (string) Str::uuid(), 'name' => 'Second visible project', 'role' => 'Maintainer', 'repository_url' => 'https://example.test/source'],
                ['id' => (string) Str::uuid(), 'name' => 'Private project', 'hidden' => true],
                ['id' => (string) Str::uuid(), 'name' => 'First visible project', 'start_date' => '2025-02'],
            ],
            'certifications' => [
                ['id' => (string) Str::uuid(), 'title' => 'Visible certification', 'issuer' => 'Example institute', 'credential_id' => 'Private credential ID'],
                ['id' => (string) Str::uuid(), 'title' => 'Private certification', 'issuer' => 'Example institute', 'hidden' => true],
            ],
        ];
        $this->patch($update, $payload + ['revision' => 1, 'cv' => $cv])->assertStatus(303);
        $draft->refresh();
        $this->assertSame(5, $draft->schema_version);
        $this->assertSame($cv['projects'][2]['id'], $draft->content['cv']['projects'][2]['id']);
        $this->assertStringNotContainsString('Private credential ID', $draft->getRawOriginal('content'));
        $privateView = app(ResumePdf::class)->view(['type' => 'cv'] + $draft->content)->render();
        $this->assertStringContainsString('Private credential ID', $privateView);
        foreach (['Private professional summary', 'Private career goals', 'Private project', 'Private certification'] as $hiddenText) {
            $this->assertStringNotContainsString($hiddenText, $privateView);
        }
        $this->get(route('documents.pdf', [$draft, 'letter']))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->post(route('documents.publish', $draft), ['revision' => 2, 'contact_fields' => [], 'allow_pdf' => true])->assertStatus(303);
        $share = DB::table('document_shares')->sole();
        $token = decrypt($share->encrypted_token, false);
        $snapshot = Document::decryptRevision($share->snapshot);
        $this->assertArrayNotHasKey('summary', $snapshot);
        $this->assertSame([], $snapshot['cv']['profile']);
        $this->assertSame(['Second visible project', 'First visible project'], array_column($snapshot['cv']['projects'], 'name'));
        $this->assertArrayNotHasKey('id', $snapshot['cv']['projects'][0]);
        $this->assertArrayNotHasKey('credential_id', $snapshot['cv']['certifications'][0]);

        $this->patch($update, ['template' => 'modern-two-column'] + $payload + ['revision' => 2, 'cv' => ['projects' => [], 'certifications' => []]])->assertStatus(303);
        $this->assertSame([], $draft->fresh()->content['cv']['projects']);
        $this->assertSame([], $draft->fresh()->content['cv']['certifications']);
        $this->assertTrue($draft->fresh()->content['cv']['profile']['hidden']);
        $this->post(route('documents.restore', [$draft, 2]), ['revision' => 3])->assertStatus(303);
        $this->get(route('documents.show', $draft))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('template', 'editorial-serif')
            ->where('cv.projects.1.hidden', true)
            ->where('cv.certifications.0.credential_id', 'Private credential ID'));
        $this->app['auth']->forgetGuards();
        $this->get(route('shares.show', $token))->assertOk()
            ->assertSeeInOrder(['Second visible project', 'First visible project', 'Visible certification'])
            ->assertDontSee('Private credential ID')->assertDontSee('Private project')->assertDontSee('Private professional summary');
        $this->get(route('shares.pdf', [$token, 'a4']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_only_cvs_accept_valid_structured_cv_content(): void
    {
        $owner = User::factory()->create();
        $cv = $owner->documents()->create(['type' => 'cv', 'title' => 'Test CV']);
        $resume = $owner->documents()->create(['type' => 'resume', 'title' => 'Test résumé']);
        $payload = ['revision' => 0, 'basics' => [], 'summary' => ''];

        $this->actingAs($owner)->patchJson(route('documents.update', $resume), $payload + ['cv' => ['projects' => []]])
            ->assertUnprocessable()->assertJsonValidationErrors('cv');
        $this->patchJson(route('documents.update', $cv), $payload + ['cv' => [
            'projects' => [['id' => (string) Str::uuid(), 'name' => 'Example', 'live_url' => 'javascript:alert(1)', 'unexpected' => 'unlisted']],
        ]])->assertUnprocessable()->assertJsonValidationErrors(['cv.projects.0', 'cv.projects.0.live_url']);
        $this->patchJson(route('documents.update', $cv), $payload + ['cv' => [
            'certifications' => [['id' => (string) Str::uuid(), 'title' => 'Example', 'issuer' => 'Example', 'issued_on' => '2026-06-01', 'expires_on' => '2026-05-01']],
        ]])->assertUnprocessable()->assertJsonValidationErrors('cv.certifications.0.expires_on');
        $this->assertSame(0, $cv->fresh()->revision);
    }
}
