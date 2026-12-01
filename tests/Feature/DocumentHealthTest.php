<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\User;
use App\Support\PdfLayoutCheck;
use Dompdf\Dompdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class DocumentHealthTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_an_owner_with_saved_content_can_check_the_document(): void
    {
        $owner = User::factory()->create();
        $resume = $owner->documents()->create(['title' => 'Fictional draft', 'type' => 'resume']);
        $url = route('documents.health', [$resume, 'a4']);
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson($url)->assertNotFound();
        $this->actingAs($owner)->getJson($url)->assertConflict();
        $this->getJson(route('documents.health', [$resume, 'legal']))->assertNotFound();

        $this->patch(route('documents.update', $resume), [
            'revision' => 0, 'summary' => 'Fictional statement', 'basics' => ['name' => 'Fictional Name', 'email' => 'fictional@example.test'],
        ])->assertStatus(303);
        $this->getJson($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('revision', 1)->assertJsonPath('pages', 1)->assertJsonPath('issues', []);
    }

    public function test_cv_data_checks_review_visible_sections_and_actual_published_contact_fields(): void
    {
        $owner = User::factory()->create();
        $cv = $owner->documents()->create(['title' => 'Fictional CV', 'type' => 'cv', 'cv_variant' => 'academic']);
        $id = fn (): string => (string) Str::uuid();
        $cv->content = [
            'basics' => ['name' => '', 'email' => 'fictional@example.test', 'website' => 'bad website'],
            'summary' => 'Synthetic research statement',
            'experience' => [['id' => $id(), 'title' => 'Fictional role', 'company' => 'Fictional workplace', 'start_date' => '', 'end_date' => '', 'current' => false, 'achievements' => '']],
            'custom_sections' => [['id' => $id(), 'title' => 'Planned section', 'body' => '']],
            'cv' => [
                'layout' => [
                    ['key' => 'publications', 'title' => 'Papers', 'hidden' => false],
                    ['key' => 'research', 'title' => 'Research Experience', 'hidden' => false],
                    ['key' => 'awards', 'title' => 'Hidden prizes', 'hidden' => true],
                ],
                'projects' => [['id' => $id(), 'name' => 'Fictional project', 'start_date' => '03/2025']],
                'publications' => [['id' => $id(), 'title' => 'Fictional paper', 'year' => '2026']],
                'research' => [['id' => $id(), 'title' => 'Fictional research']],
                'awards' => [['id' => $id(), 'title' => 'Hidden award', 'date' => 'bad date']],
                'certifications' => [['id' => $id(), 'title' => 'Fictional certification']],
            ],
        ];
        $cv->revision = 1;
        $cv->save();
        $url = route('documents.health', [$cv, 'letter']);
        $initial = $this->actingAs($owner)->getJson($url)->assertOk();
        $this->assertEqualsCanonicalizing(
            ['contact', 'employment', 'issuer', 'publication', 'link', 'date', 'empty-section', 'section-order'],
            array_column($initial->json('issues'), 'code'),
        );
        $this->assertStringContainsString('Fictional paper', implode("\n", $initial->json('text')));
        $this->assertStringNotContainsString('Hidden award', implode("\n", $initial->json('text')));
        $this->post(route('documents.publish', $cv), ['revision' => 1, 'contact_fields' => ['email'], 'allow_pdf' => false])->assertStatus(303);
        $published = $this->getJson($url)->assertOk();
        $this->assertContains('public-contact', array_column($published->json('issues'), 'code'));
    }

    public function test_date_precision_is_intentional_and_the_length_suggestion_applies_only_to_resumes(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        foreach (Document::TYPES as $type) {
            $document = $owner->documents()->create(['title' => 'Fictional long draft', 'type' => $type]);
            $sections = [];
            for ($n = 1; $n <= Document::CUSTOM_SECTION_LIMIT; $n++) {
                $sections[] = ['id' => (string) Str::uuid(), 'title' => 'Section '.$n, 'body' => str_repeat('Fictional course presentation, structured evaluation and project coordination. ', 18)];
            }
            $input = ['revision' => 0, 'summary' => '', 'basics' => ['name' => 'Fictional Name', 'email' => 'fictional@example.test'], 'custom_sections' => $sections];
            if ($type === 'cv') {
                $input['cv'] = [
                    'projects' => [['id' => (string) Str::uuid(), 'name' => 'Fictional project', 'start_date' => '2025-03']],
                    'training' => [['id' => (string) Str::uuid(), 'title' => 'Fictional training', 'date' => '2026-05-17']],
                    'publications' => [['id' => (string) Str::uuid(), 'title' => 'Fictional paper', 'authors' => 'Fictional Name', 'venue' => 'Fictional journal', 'year' => '2025', 'link' => 'https://example.test/paper']],
                ];
            }
            $this->patch(route('documents.update', $document), $input)->assertStatus(303);
            $report = $this->getJson(route('documents.health', [$document, 'a4']))->assertOk();
            $this->assertGreaterThan(2, $report->json('pages'));
            $this->assertSame($type === 'resume' ? ['resume-length'] : [], array_column($report->json('issues'), 'code'));
        }
    }

    public function test_the_renderer_locates_small_clipped_text_large_gaps_blank_pages_and_a_separated_heading(): void
    {
        $check = new PdfLayoutCheck;
        $pdf = new Dompdf;
        $pdf->setCallbacks([['event' => 'begin_frame', 'f' => $check->record(...)]]);
        $pdf->loadHtml(<<<'HTML'
            <style>@page { margin: 40pt } h2 { margin-top: 210pt }</style>
            <p style="font-size: 7pt">Small text</p>
            <p style="position: absolute; left: -60pt; top: 25pt">Clipped text</p>
            <h2>Separated heading</h2>
            <p style="page-break-before: always">Details on another page</p>
            <div style="page-break-before: always; page-break-after: always; height: 20pt"></div>
            <p>Details after a blank page</p>
            HTML);
        $pdf->render();
        $result = $check->result((int) $pdf->getCanvas()->get_page_count());
        $this->assertSame([1], $result['small']);
        $this->assertSame([1], $result['clipped']);
        $this->assertSame([1], $result['spacing']);
        $this->assertSame([1], $result['orphaned']);
        $this->assertSame([3], $result['blank']);
    }
}
