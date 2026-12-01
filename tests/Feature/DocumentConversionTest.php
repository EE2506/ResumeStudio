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

class DocumentConversionTest extends TestCase
{
    use RefreshDatabase;

    public function test_creation_accepts_both_cv_variants_and_falls_back_for_older_cvs(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);

        foreach (Document::CV_VARIANTS as $variant) {
            $this->post(route('documents.store'), ['title' => $variant, 'type' => 'cv', 'cv_variant' => $variant])->assertSessionHasNoErrors();
            $this->assertDatabaseHas('documents', ['user_id' => $owner->id, 'type' => 'cv', 'cv_variant' => $variant]);
        }

        $legacy = $owner->documents()->create(['title' => 'Older CV', 'type' => 'cv']);
        $this->get(route('documents.show', $legacy))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('type', 'cv')->where('cvVariant', 'professional'));
        $this->postJson(route('documents.store'), ['title' => 'Invalid variant', 'type' => 'cv', 'cv_variant' => 'creative'])
            ->assertUnprocessable()->assertJsonValidationErrors('cv_variant');
        $this->postJson(route('documents.store'), ['title' => 'Résumé with variant', 'type' => 'resume', 'cv_variant' => 'academic'])
            ->assertUnprocessable()->assertJsonValidationErrors('cv_variant');
        $this->assertSame(3, $owner->documents()->count());
    }

    public function test_round_trip_conversion_keeps_structured_content_and_isolates_history_and_publication(): void
    {
        $owner = User::factory()->create();
        $source = $owner->documents()->create(['type' => 'cv', 'title' => 'Source CV', 'cv_variant' => 'academic']);
        $projectId = (string) Str::uuid();
        $payload = ['basics' => ['name' => 'Fictional applicant'], 'summary' => 'Fictional experience', 'template' => 'editorial-serif'];
        $this->actingAs($owner)->patch(route('documents.update', $source), $payload + [
            'revision' => 0,
            'cv' => ['projects' => [['id' => $projectId, 'name' => 'Hidden project', 'hidden' => true]]],
        ])->assertStatus(303);
        $this->patch(route('documents.update', $source), ['revision' => 1] + $payload)->assertStatus(303);
        $this->post(route('documents.publish', $source), ['revision' => 2, 'contact_fields' => [], 'allow_pdf' => true])->assertStatus(303);
        $source->refresh();

        $toResume = ['title' => 'Copied résumé', 'type' => 'resume', 'revision' => 2];
        $this->post(route('documents.convert', $source), $toResume)->assertStatus(303)
            ->assertRedirect(route('documents.show', $resume = $owner->documents()->where('type', 'resume')->sole()));
        $this->assertSame(1, $resume->revision);
        $this->assertNull($resume->cv_variant);
        $this->assertSame($source->content, $resume->content);
        $this->assertNotSame($source->getRawOriginal('content'), $resume->getRawOriginal('content'));
        $this->assertDatabaseMissing('document_shares', ['document_id' => $resume->id]);
        $this->assertDatabaseMissing('document_versions', ['document_id' => $resume->id]);
        $this->get(route('documents.show', $resume))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('cv', null)->where('cvVariant', null)->where('template', 'editorial-serif'));

        $this->patch(route('documents.update', $resume), ['revision' => 1, 'summary' => 'Edited résumé summary', 'cv' => null] + $payload)->assertStatus(303);
        $this->post(route('documents.convert', $resume), ['title' => 'Round-trip CV', 'type' => 'cv', 'cv_variant' => 'professional', 'revision' => 2])->assertStatus(303);
        $roundTrip = $owner->documents()->where('cv_variant', 'professional')->sole();
        $this->get(route('documents.show', $roundTrip))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('cvVariant', 'professional')->where('summary', 'Edited résumé summary')
            ->where('cv.projects.0.id', $projectId)->where('cv.projects.0.hidden', true));
        $this->assertSame($source->content, $source->fresh()->content);
        $this->assertDatabaseHas('document_shares', ['document_id' => $source->id, 'revision' => 2]);
        $this->assertDatabaseHas('document_versions', ['document_id' => $source->id, 'revision' => 1]);
        $this->assertDatabaseHas('document_versions', ['document_id' => $resume->id, 'revision' => 1]);
    }

    public function test_conversion_checks_owner_revision_destination_type_and_combined_quota(): void
    {
        $owner = User::factory()->create();
        $source = $owner->documents()->create(['type' => 'resume', 'title' => 'Fictional résumé']);
        $route = route('documents.convert', $source);
        $input = ['title' => 'New CV', 'type' => 'cv', 'cv_variant' => 'academic', 'revision' => 0];
        $this->actingAs(User::factory()->create())->postJson($route, $input)->assertNotFound();
        $this->actingAs($owner)->postJson($route, ['revision' => 1] + $input)->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->postJson($route, ['type' => 'resume', 'cv_variant' => null] + $input)->assertUnprocessable()->assertJsonValidationErrors('type');

        foreach (['cv', 'resume', 'cv', 'resume'] as $type) {
            $this->post(route('documents.store'), ['title' => 'Quota fixture', 'type' => $type])->assertSessionHasNoErrors();
        }
        $this->postJson($route, $input)->assertUnprocessable()->assertJsonValidationErrors('quota');
        $this->postJson(route('documents.store'), $input)->assertUnprocessable()->assertJsonValidationErrors('quota');
        $this->assertSame(Document::NORMAL_LIMIT, $owner->documents()->count());
        $this->assertSame(0, $source->fresh()->revision);
        $this->assertSame(Document::NORMAL_LIMIT - 1, DB::table('audit_logs')->where('actor_id', $owner->id)->count());
    }

    public function test_a_hidden_cv_summary_stays_private_in_the_converted_resume_until_explicitly_shown(): void
    {
        $owner = User::factory()->create();
        $cv = $owner->documents()->create(['title' => 'Source CV', 'type' => 'cv']);
        $payload = ['basics' => [], 'summary' => 'Private fictional profile'];
        $this->actingAs($owner)->patch(route('documents.update', $cv), $payload + [
            'revision' => 0, 'cv' => ['profile' => ['hidden' => true, 'objectives' => 'Private fictional goals']],
        ])->assertStatus(303);
        $this->post(route('documents.convert', $cv), ['title' => 'Résumé copy', 'type' => 'resume', 'revision' => 1])->assertStatus(303);
        $resume = $owner->documents()->where('type', 'resume')->sole();
        $this->get(route('documents.show', $resume))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('summary', $payload['summary'])->where('summaryHidden', true));
        $privateView = app(ResumePdf::class)->view(['type' => 'resume'] + $resume->content)->render();
        $this->assertStringNotContainsString($payload['summary'], $privateView);

        $publish = route('documents.publish', $resume);
        $this->post($publish, ['revision' => 1, 'contact_fields' => [], 'allow_pdf' => true])->assertStatus(303);
        $this->assertArrayNotHasKey('summary', Document::decryptRevision(DB::table('document_shares')->sole()->snapshot));

        $this->patch(route('documents.update', $resume), $payload + ['revision' => 1, 'summary_hidden' => false])->assertStatus(303);
        $this->post($publish, ['revision' => 2, 'contact_fields' => [], 'allow_pdf' => true])->assertStatus(303);
        $snapshot = Document::decryptRevision(DB::table('document_shares')->sole()->snapshot);
        $this->assertSame($payload['summary'], $snapshot['summary']);
        $this->assertArrayNotHasKey('cv', $snapshot);
    }

    public function test_cv_templates_default_by_variant_and_switch_without_losing_saved_content(): void
    {
        $owner = User::factory()->create();
        $professional = $owner->documents()->create(['type' => 'cv', 'title' => 'Synthetic professional CV']);
        $academic = $owner->documents()->create(['type' => 'cv', 'title' => 'Synthetic academic CV', 'cv_variant' => 'academic']);
        $resume = $owner->documents()->create(['type' => 'resume', 'title' => 'Synthetic résumé']);
        $this->actingAs($owner);
        $this->get(route('documents.show', $professional))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('template', 'professional-cv')->has('templates.academic-cv')->where('pageNumbers', false));
        $this->get(route('documents.show', $academic))->assertInertia(fn (AssertableInertia $page) => $page->where('template', 'academic-cv'));
        $input = ['basics' => ['name' => 'Fictional Name'], 'summary' => 'Fictional profile', 'revision' => 0];
        $this->patchJson(route('documents.update', $resume), $input + ['template' => 'academic-cv', 'page_numbers' => true])
            ->assertUnprocessable()->assertJsonValidationErrors(['template', 'page_numbers']);
        $this->patch(route('documents.update', $academic), $input + ['template' => 'academic-cv', 'page_numbers' => true])->assertStatus(303);
        $this->patch(route('documents.update', $academic), ['revision' => 1, 'template' => 'professional-cv'] + $input)->assertStatus(303);
        $this->get(route('documents.show', $academic))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('template', 'professional-cv')->where('pageNumbers', true)->where('summary', 'Fictional profile'));
        $this->actingAs(User::factory()->create())->get(route('documents.pdf', [$academic, 'a4']))->assertNotFound();
        $this->actingAs($owner)->get(route('documents.pdf', [$academic, 'a4']))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('Cache-Control', 'no-store, private');
    }
}
