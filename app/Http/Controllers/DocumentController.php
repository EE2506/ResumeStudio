<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateDocumentRequest;
use App\Models\Document;
use App\Models\User;
use App\Support\ResumePdf;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Throwable;

class DocumentController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Document::class);
        $input = $request->validate(['title' => ['required', 'string', 'max:120']]);

        DB::transaction(function () use ($request, $input): void {
            // Lock the owner so concurrent requests cannot claim the same final draft slot.
            $owner = User::query()->whereKey($request->user()->getAuthIdentifier())->lockForUpdate()->firstOrFail();
            Gate::forUser($owner)->authorize('create', Document::class);

            if ($owner->membershipPlan() === 'Normal' && $owner->documents()->count() >= Document::NORMAL_LIMIT) {
                throw ValidationException::withMessages([
                    'quota' => 'Your Normal plan has reached its five-document limit.',
                ]);
            }

            $document = $owner->documents()->create(['title' => $input['title']]);
            $this->recordEvent($document, 'document.created');
        }, attempts: 3);

        return to_route('dashboard');
    }

    public function show(Request $request, Document $document): Response
    {
        Gate::authorize('view', $document);
        Inertia::encryptHistory();
        $content = $document->content ?? [];
        $share = DB::table('document_shares')->where('document_id', $document->id)->first();

        return Inertia::render('documents/Show', [
            'id' => $document->id,
            'title' => $document->title,
            'revision' => $document->revision,
            'recoveryKey' => hash_hmac('sha256', "resume-editor-recovery:{$document->id}:".$request->session()->getId(), app(Encrypter::class)->getKey()),
            'template' => $content['template'] ?? Document::DEFAULT_TEMPLATE,
            'templates' => Document::TEMPLATES,
            'basics' => array_replace(Document::EMPTY_BASICS, $content['basics'] ?? []),
            'summary' => $content['summary'] ?? '',
            'experience' => $content['experience'] ?? [],
            'experienceLimit' => Document::EXPERIENCE_LIMIT,
            'skills' => implode("\n", $content['skills'] ?? []),
            'skillLimit' => Document::SKILL_LIMIT,
            'skillTextLimit' => Document::SKILL_TEXT_LIMIT,
            'customSections' => $content['custom_sections'] ?? [],
            'customSectionLimit' => Document::CUSTOM_SECTION_LIMIT,
            'versions' => DB::table('document_versions')->where('document_id', $document->id)
                ->orderByDesc('revision')->limit(20)->get(['revision', 'saved_at']),
            'share' => $share === null ? null : [
                'path' => route('shares.show', Crypt::decryptString($share->encrypted_token), absolute: false),
                'contactFields' => json_decode($share->contact_fields, true, flags: JSON_THROW_ON_ERROR),
                'allowPdf' => (bool) $share->allow_pdf,
                'revision' => (int) $share->revision,
            ],
        ]);
    }

    public function update(UpdateDocumentRequest $request, Document $document): RedirectResponse
    {
        $input = $request->validated();

        DB::transaction(function () use ($document, $input): void {
            $current = $this->lockRevision($document, (int) $input['revision']);
            $this->snapshot($current);

            $content = array_replace($current->content ?? [], [
                'basics' => array_replace(Document::EMPTY_BASICS, array_filter($input['basics'], fn ($value): bool => $value !== null)),
                'summary' => $input['summary'] ?? '',
            ]);
            if (isset($input['template'])) {
                $content['template'] = $input['template'];
                $current->schema_version = max($current->schema_version, 4);
            }

            if (array_key_exists('experience', $input)) {
                $content['experience'] = array_map(static fn (array $role): array => [
                    'id' => strtolower($role['id']),
                    'title' => $role['title'],
                    'company' => $role['company'],
                    'start_date' => $role['start_date'] ?? '',
                    'end_date' => $role['current'] ? '' : ($role['end_date'] ?? ''),
                    'current' => (bool) $role['current'],
                    'achievements' => $role['achievements'] ?? '',
                ], $input['experience']);
                $current->schema_version = max($current->schema_version, 2);
            }

            if (array_key_exists('skills', $input)) {
                $content['skills'] = Document::skillLines($input['skills']);
                $current->schema_version = max($current->schema_version, 3);
            }

            if (array_key_exists('custom_sections', $input)) {
                $content['custom_sections'] = array_map(static fn (array $section): array => [
                    'id' => strtolower($section['id']),
                    'title' => $section['title'],
                    'body' => $section['body'] ?? '',
                ], $input['custom_sections']);
                $current->schema_version = max($current->schema_version, 3);
            }

            $current->content = $content;
            $current->revision++;
            $current->save();
            $this->recordEvent($current, 'document.updated');
        }, attempts: 3);

        return to_route('documents.show', $document, status: 303);
    }

    public function restore(Request $request, Document $document, int $version): RedirectResponse
    {
        Gate::authorize('update', $document);
        $input = $request->validate(['revision' => ['required', 'integer', 'min:0']]);

        DB::transaction(function () use ($document, $version, $input): void {
            $current = $this->lockRevision($document, (int) $input['revision']);
            $snapshot = DB::table('document_versions')->where('document_id', $current->id)
                ->where('revision', $version)->first();
            abort_if($snapshot === null, 404);

            $this->snapshot($current);
            $current->content = Document::decryptRevision($snapshot->content);
            $current->schema_version = $snapshot->schema_version;
            $current->revision++;
            $current->save();
            $this->recordEvent($current, 'document.version_restored');
        }, attempts: 3);

        return to_route('documents.show', $document, status: 303);
    }

    public function publish(Request $request, Document $document): RedirectResponse
    {
        Gate::authorize('update', $document);
        $input = $request->validateWithBag('share', [
            'revision' => ['required', 'integer', 'min:1'],
            'contact_fields' => ['present', 'array', 'list', 'max:4'],
            'contact_fields.*' => ['required', 'string', 'distinct', Rule::in(Document::SHARE_CONTACT_FIELDS)],
            'allow_pdf' => ['required', 'boolean'],
        ]);
        DB::transaction(function () use ($document, $input): void {
            $current = $this->lockRevision($document, (int) $input['revision'], 'share');
            $content = $current->content ?? [];
            $contactFields = $input['contact_fields'];
            $allowedBasics = array_fill_keys(['name', ...$contactFields], true);

            // Copy the public document schema without the private draft title or editor identifiers.
            $snapshot = [
                'basics' => array_intersect_key($content['basics'] ?? [], $allowedBasics),
                'summary' => $content['summary'] ?? '',
                'template' => $content['template'] ?? Document::DEFAULT_TEMPLATE,
                'experience' => array_map(static fn (array $role): array => array_intersect_key($role, array_fill_keys(['title', 'company', 'start_date', 'end_date', 'current', 'achievements'], true)), $content['experience'] ?? []),
                'skills' => $content['skills'] ?? [],
                'custom_sections' => array_map(static fn (array $section): array => array_intersect_key($section, ['title' => true, 'body' => true]), $content['custom_sections'] ?? []),
            ];
            $existing = DB::table('document_shares')->where('document_id', $current->id)->first();
            $token = $existing ? Crypt::decryptString($existing->encrypted_token) : bin2hex(random_bytes(24));
            DB::table('document_shares')->updateOrInsert(['document_id' => $current->id], [
                'token_hash' => hash('sha256', $token),
                'encrypted_token' => $existing->encrypted_token ?? Crypt::encryptString($token),
                'snapshot' => Document::encryptRevision($snapshot),
                'contact_fields' => json_encode($contactFields, JSON_THROW_ON_ERROR),
                'allow_pdf' => $input['allow_pdf'],
                'revision' => $current->revision,
                'published_at' => now(),
            ]);
            $this->recordEvent($current, 'document.published');
        }, attempts: 3);

        return to_route('documents.show', $document, status: 303);
    }

    public function unpublish(Document $document): RedirectResponse
    {
        Gate::authorize('update', $document);
        DB::transaction(function () use ($document): void {
            $current = Document::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('update', $current);
            if (DB::table('document_shares')->where('document_id', $current->id)->delete() > 0) {
                $this->recordEvent($current, 'document.unpublished');
            }
        }, attempts: 3);

        return to_route('documents.show', $document, status: 303);
    }

    public function pdf(Document $document, string $paper, ResumePdf $renderer): \Illuminate\Http\Response
    {
        Gate::authorize('view', $document);
        $this->recordEvent($document, 'document.pdf_requested');

        try {
            $bytes = $renderer->render($document, $paper);
        } catch (Throwable $exception) {
            $this->recordEvent($document, 'document.pdf_failed');
            throw $exception;
        }

        $this->recordEvent($document, 'document.pdf_generated');
        $name = substr(Str::slug($document->title), 0, 80) ?: 'resume';
        $headers = new ResponseHeaderBag;

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $headers->makeDisposition('attachment', "{$name}.pdf"),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function recordEvent(Document $document, string $event): void
    {
        DB::table('audit_logs')->insert([
            'actor_id' => $document->user_id,
            'event' => $event,
            'target_type' => 'document',
            'target_id' => $document->id,
            'created_at' => now(),
        ]);
    }

    private function lockRevision(Document $document, int $revision, string $errorBag = 'default'): Document
    {
        // Compare under the lock so stale saves and restores cannot overwrite newer work.
        $current = Document::query()->whereKey($document->id)->lockForUpdate()->firstOrFail();
        Gate::authorize('update', $current);

        if ($current->revision !== $revision) {
            throw ValidationException::withMessages([
                'revision' => 'A newer version was saved. Copy any edits you want to keep before loading it.',
            ])->errorBag($errorBag);
        }

        return $current;
    }

    private function snapshot(Document $document): void
    {
        $ciphertext = $document->getRawOriginal('content');
        if ($document->revision === 0 || $ciphertext === null) {
            return;
        }

        DB::table('document_versions')->insert([
            'document_id' => $document->id,
            'revision' => $document->revision,
            'schema_version' => $document->schema_version,
            'content' => $ciphertext,
            'saved_at' => $document->getRawOriginal('updated_at'),
        ]);
    }
}
