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

class CvProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_cv_sections_follow_layout_and_chronology_and_exclude_private_content(): void
    {
        $owner = User::factory()->create();
        $cv = $owner->documents()->create(['title' => 'Synthetic CV', 'type' => 'cv', 'cv_variant' => 'academic']);
        $layout = [
            ['key' => 'publications', 'title' => 'Selected Papers', 'hidden' => false],
            ['key' => 'basics', 'title' => 'Hidden heading', 'hidden' => true],
            ['key' => 'languages', 'title' => 'Languages', 'hidden' => false],
        ];
        $publication = fn (string $name, string $year, bool $hidden = false): array => ['id' => (string) Str::uuid(), 'title' => $name, 'year' => $year, 'hidden' => $hidden];
        $this->actingAs($owner)->patch(route('documents.update', $cv), [
            'revision' => 0, 'summary' => 'Fictional statement',
            'basics' => ['name' => 'Hidden applicant name'],
            'cv' => [
                'layout' => $layout,
                'publications' => [$publication('Older paper', '2021'), $publication('Newer paper', '2026'), $publication('Hidden paper', '2025', true)],
                'languages' => [['id' => (string) Str::uuid(), 'title' => 'Filipino']],
                'education' => [['id' => (string) Str::uuid(), 'title' => 'Synthetic private degree']],
                'references' => [['id' => (string) Str::uuid(), 'title' => 'Synthetic private reference']],
            ],
        ])->assertStatus(303);

        $cv->refresh();
        $this->assertSame(6, $cv->schema_version);
        $this->assertSame($layout, $cv->content['cv']['layout']);
        $privateView = app(ResumePdf::class)->view(['type' => 'cv'] + $cv->content)->render();
        $this->assertStringContainsString('Synthetic private degree', $privateView);
        $this->assertStringNotContainsString('Hidden applicant name', $privateView);
        $this->post(route('documents.publish', $cv), ['revision' => 1, 'contact_fields' => [], 'allow_pdf' => true])->assertStatus(303);
        $share = DB::table('document_shares')->sole();
        $snapshot = Document::decryptRevision($share->snapshot);
        $this->assertArrayNotHasKey('basics', $snapshot);
        $this->assertArrayNotHasKey('education', $snapshot['cv']);
        $this->assertArrayNotHasKey('references', $snapshot['cv']);
        $this->get(route('shares.show', decrypt($share->encrypted_token, false)))->assertOk()
            ->assertSeeInOrder(['Selected Papers', 'Newer paper', 'Older paper', 'Filipino'])
            ->assertDontSee('Hidden heading')->assertDontSee('Hidden paper')->assertDontSee('Synthetic private reference');

        $this->app->instance('env', 'local');
        $this->withSession(['_token' => 'fictional-test-token'])->withHeader('X-CSRF-TOKEN', 'fictional-test-token')->patchJson(route('documents.update', $cv), [
            'revision' => 1, 'summary' => '', 'basics' => [],
            'cv' => ['education' => [['id' => (string) Str::uuid(), 'title' => 'Synthetic blocked fixture']]],
        ])->assertUnprocessable()->assertJsonValidationErrors('cv');
    }

    public function test_saving_selected_profile_sections_keeps_other_sections_and_documents_independent(): void
    {
        $owner = User::factory()->create();
        $cv = $owner->documents()->create(['title' => 'Synthetic CV', 'type' => 'cv']);
        $resume = $owner->documents()->create(['title' => 'Synthetic résumé', 'type' => 'resume']);
        $url = route('documents.profile.save', $cv);
        $profileInput = ['revision' => 1, 'profile_revision' => 0, 'sections' => ['profile', 'projects']];
        $this->actingAs($owner)->patch(route('documents.update', $cv), [
            'revision' => 0, 'summary' => 'Independent source statement', 'basics' => ['name' => 'Private source name'],
            'cv' => ['projects' => [['id' => (string) Str::uuid(), 'name' => 'Synthetic source project']]],
        ])->assertStatus(303);
        $this->actingAs(User::factory()->create())->postJson($url, $profileInput)->assertNotFound();
        $this->actingAs($owner)->post($url, $profileInput)->assertStatus(303);
        $row = DB::table('professional_profiles')->sole();
        $this->assertStringNotContainsString('Independent source statement', $row->content);
        $this->assertSame(['profile', 'projects'], array_keys(Document::decryptRevision($row->content)));
        $this->postJson($url, $profileInput)->assertUnprocessable()->assertJsonValidationErrors('profile_revision');

        $this->get(route('documents.show', $resume))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('summary', '')->where('professionalProfile.revision', 1)
            ->where('professionalProfile.sections.profile.data.summary', 'Independent source statement'));
        $this->patch(route('documents.update', $resume), [
            'revision' => 0, 'summary' => 'Customized résumé statement', 'basics' => [],
            'custom_sections' => [['id' => (string) Str::uuid(), 'title' => 'Reusable custom section', 'body' => 'Synthetic body']],
        ])->assertStatus(303);
        $this->post(route('documents.profile.save', $resume), [
            'revision' => 1, 'profile_revision' => 1, 'sections' => ['custom_sections'],
        ])->assertStatus(303);
        $this->assertSame(['profile', 'projects', 'custom_sections'], array_keys(Document::decryptRevision(DB::table('professional_profiles')->sole()->content)));
        $this->assertSame('Independent source statement', $cv->fresh()->content['summary']);
        $this->assertSame('Customized résumé statement', $resume->fresh()->content['summary']);
    }
}
