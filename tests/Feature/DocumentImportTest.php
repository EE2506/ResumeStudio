<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DocumentImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_reviewed_content_creates_a_private_encrypted_draft_for_its_owner(): void
    {
        $owner = User::factory()->create();
        $payload = $this->payload();
        $this->post(route('documents.import-content'), $payload)->assertRedirect(route('login'));
        $this->actingAs($owner)->post(route('documents.import-content'), $payload)->assertRedirect();

        $draft = Document::query()->sole();
        $this->assertSame($owner->id, $draft->user_id);
        $this->assertSame('academic', $draft->cv_variant);
        $this->assertSame(1, $draft->revision);
        $this->assertSame(8, $draft->schema_version);
        $this->assertSame('Fictional imported name', $draft->content['basics']['name']);
        $this->assertSame($payload['basics']['websites'], $draft->content['basics']['websites']);
        $this->assertSame(['Research', 'Writing'], $draft->content['skills']);
        $this->assertSame('Analyst', $draft->content['experience'][0]['title']);
        $this->assertSame('Unit 3, Fictional Building', $draft->content['experience'][0]['company_address']);
        $this->assertSame('Projects', $draft->content['custom_sections'][0]['title']);
        $this->assertStringNotContainsString('Fictional imported name', $draft->getRawOriginal('content'));
        $this->assertDatabaseEmpty('document_shares');
        $this->assertDatabaseHas('audit_logs', ['event' => 'document.imported', 'target_id' => $draft->id]);
        $this->assertNull(DB::table('document_versions')->where('document_id', $draft->id)->first());
        $this->actingAs(User::factory()->create())->get(route('documents.show', $draft))->assertNotFound();
        $this->actingAs($owner)->post(route('documents.publish', $draft), [
            'revision' => 1, 'contact_fields' => [], 'allow_pdf' => false,
        ])->assertStatus(303);
        $snapshot = DB::table('document_shares')->sole();
        $this->get(route('shares.show', decrypt($snapshot->encrypted_token, false)))->assertOk()
            ->assertSee('Unit 3, Fictional Building');
    }

    public function test_invalid_content_and_the_normal_quota_leave_no_partial_draft(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $payload = $this->payload();
        $invalid = $payload;
        $invalid['basics']['websites'] = ['file:///sample'];
        $invalid['skills'] = str_repeat('x', Document::SKILL_LENGTH + 1);
        $this->postJson(route('documents.import-content'), $invalid)->assertUnprocessable()
            ->assertJsonValidationErrors('basics.websites.0');
        $invalid['basics'] = $payload['basics'];
        $this->postJson(route('documents.import-content'), $invalid)->assertUnprocessable()
            ->assertJsonValidationErrors('skills');
        $invalid = $payload;
        $invalid['custom_sections'][0]['title'] = 'Education';
        $this->postJson(route('documents.import-content'), $invalid)->assertUnprocessable()
            ->assertJsonValidationErrors('custom_sections.0.title');
        $invalid = $payload;
        $invalid['experience'][0]['company_address'] = str_repeat('x', Document::COMPANY_ADDRESS_LENGTH + 1);
        $this->postJson(route('documents.import-content'), $invalid)->assertUnprocessable()
            ->assertJsonValidationErrors('experience.0.company_address');
        $this->assertDatabaseCount('documents', 0);

        foreach (range(1, Document::NORMAL_LIMIT) as $number) {
            $owner->documents()->create(['title' => 'Existing draft '.$number]);
        }
        $this->postJson(route('documents.import-content'), $payload)->assertUnprocessable()
            ->assertJsonValidationErrors('quota');
        $this->assertDatabaseCount('documents', Document::NORMAL_LIMIT);
        $this->assertDatabaseMissing('audit_logs', ['event' => 'document.imported']);
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        return [
            'title' => 'Review example',
            'type' => 'cv',
            'cv_variant' => 'academic',
            'basics' => [
                'name' => 'Fictional imported name', 'email' => 'sample@example.test',
                'websites' => ['https://portfolio.example.test/', 'https://source.example.test/'],
            ],
            'summary' => 'Example summary.',
            'skills' => "Research\nWriting",
            'experience' => [[
                'id' => (string) Str::uuid(), 'title' => 'Analyst', 'company' => 'Example Studio',
                'company_address' => 'Unit 3, Fictional Building',
                'current' => false, 'achievements' => 'Worked with fictional data.',
            ]],
            'custom_sections' => [['id' => (string) Str::uuid(), 'title' => 'Projects', 'body' => 'Example project.']],
        ];
    }
}
