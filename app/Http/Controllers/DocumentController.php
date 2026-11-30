<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateDocumentRequest;
use App\Models\Document;
use App\Models\User;
use App\Support\CvSections;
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
        $input = $request->validate($this->draftRules($request));

        DB::transaction(function () use ($request, $input): void {
            // Lock the owner so concurrent requests cannot claim the same final draft slot.
            $owner = User::query()->whereKey($request->user()->getAuthIdentifier())->lockForUpdate()->firstOrFail();
            Gate::forUser($owner)->authorize('create', Document::class);

            $this->ensureDraftSlot($owner);
            $document = $owner->documents()->create($this->draftAttributes($input));
            $this->recordEvent($document, 'document.created');
        }, attempts: 3);

        return to_route('dashboard')->with('documentStatus', 'Draft created.');
    }

    public function convert(Request $request, Document $document): RedirectResponse
    {
        Gate::authorize('view', $document);
        $input = $request->validate([
            'type' => ['required', Rule::in(array_diff(Document::TYPES, [$document->type]))],
            'revision' => ['required', 'integer', 'min:0'],
        ] + $this->draftRules($request));

        $copy = DB::transaction(function () use ($request, $document, $input): Document {
            // Match the owner-then-document lock order used for lifecycle changes.
            $owner = User::query()->whereKey($request->user()->getAuthIdentifier())->lockForUpdate()->firstOrFail();
            Gate::forUser($owner)->authorize('create', Document::class);
            $source = $this->lockRevision($document, (int) $input['revision']);
            $this->ensureDraftSlot($owner);

            $copy = $owner->documents()->make($this->draftAttributes($input));
            if ($source->content !== null) {
                $content = $source->content;
                if (Document::summaryIsHidden($source->type, $content)) {
                    if ($copy->type === 'cv') {
                        $content['cv']['profile']['hidden'] = true;
                    } else {
                        $content['summary_hidden'] = true;
                    }
                } elseif ($copy->type === 'resume') {
                    unset($content['summary_hidden']);
                }
                $copy->content = $content;
                $copy->schema_version = $source->schema_version;
                $copy->revision = 1;
            }
            $copy->save();
            $this->recordEvent($copy, 'document.created');

            return $copy;
        }, attempts: 3);

        return to_route('documents.show', $copy, status: 303);
    }

    public function lifecycle(Request $request, Document $document): RedirectResponse
    {
        Gate::authorize('manage', $document);
        $input = $request->validate([
            'action' => ['required', Rule::in(['archive', 'trash', 'restore'])],
            'revision' => ['required', 'integer', 'min:0'],
        ]);

        [$view, $message] = DB::transaction(function () use ($request, $document, $input): array {
            // The same owner lock protects both mutations that can claim a document slot.
            $owner = User::query()->whereKey($request->user()->getAuthIdentifier())->lockForUpdate()->firstOrFail();
            $current = $owner->documents()->withTrashed()->whereKey($document->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($owner)->authorize('manage', $current);
            if ($current->revision !== (int) $input['revision']) {
                throw ValidationException::withMessages(['revision' => 'This draft changed. Reload the document list and try again.']);
            }

            $view = $current->trashed() ? 'trash' : ($current->archived_at === null ? 'active' : 'archive');
            $action = $input['action'];
            abort_if(($action === 'archive' && $view !== 'active')
                || ($action === 'trash' && $view === 'trash')
                || ($action === 'restore' && $view === 'active'), 404);

            if ($action === 'archive') {
                $current->archived_at = now();
                $event = 'archived';
                $message = 'Draft archived.';
            } elseif ($action === 'trash') {
                $current->deleted_at = now();
                DB::table('document_shares')->where('document_id', $current->id)->delete();
                $event = 'trashed';
                $message = 'Draft moved to Trash.';
            } else {
                if ($current->deleted_at !== null) {
                    if ($current->deleted_at->addDays(Document::RECOVERY_DAYS)->lte(now())) {
                        throw ValidationException::withMessages(['action' => 'The recovery period for this draft has ended.']);
                    }
                    $this->ensureDraftSlot($owner);
                    $current->deleted_at = null;
                } else {
                    $current->archived_at = null;
                }
                $event = 'restored';
                $message = 'Draft restored.';
            }

            $current->revision++;
            $current->save();
            $this->recordEvent($current, 'document.'.$event);

            return [$view, $message];
        }, attempts: 3);

        return to_route('dashboard', $view === 'active' ? [] : ['view' => $view], 303)->with('documentStatus', $message);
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
            'type' => $document->type,
            'cvVariant' => $document->resolvedCvVariant(),
            'hasSavedContent' => $document->getRawOriginal('content') !== null,
            'revision' => $document->revision,
            'recoveryKey' => hash_hmac('sha256', "resume-editor-recovery:{$document->id}:".$request->session()->getId(), app(Encrypter::class)->getKey()),
            'template' => $content['template'] ?? Document::DEFAULT_TEMPLATE,
            'templates' => Document::TEMPLATES,
            'basics' => array_replace(Document::EMPTY_BASICS, $content['basics'] ?? []),
            'summary' => $content['summary'] ?? '',
            'summaryHidden' => Document::summaryIsHidden($document->type, $content),
            'experience' => $content['experience'] ?? [],
            'experienceLimit' => Document::EXPERIENCE_LIMIT,
            'skills' => implode("\n", $content['skills'] ?? []),
            'skillLimit' => Document::SKILL_LIMIT,
            'skillTextLimit' => Document::SKILL_TEXT_LIMIT,
            'customSections' => $content['custom_sections'] ?? [],
            'customSectionLimit' => Document::CUSTOM_SECTION_LIMIT,
            'cv' => $document->type === 'cv' ? CvSections::draft($content['cv'] ?? []) : null,
            'cvFields' => $document->type === 'cv' ? CvSections::FIELDS : null,
            'cvEntryLimit' => CvSections::ENTRY_LIMIT,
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
            if ($current->type === 'resume' && isset($input['summary_hidden'])) {
                $content['summary_hidden'] = (bool) $input['summary_hidden'];
            }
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

            if (isset($input['cv'])) {
                $content['cv'] = CvSections::draft(array_replace($content['cv'] ?? [], $input['cv']));
                $current->schema_version = max($current->schema_version, 5);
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
            $content = $current->content;
            if ($content === null) {
                throw ValidationException::withMessages(['revision' => 'Save the draft before publishing.'])->errorBag('share');
            }
            $contactFields = $input['contact_fields'];
            $allowedBasics = array_fill_keys(['name', ...$contactFields], true);

            // Copy the public document schema without the private draft title or editor identifiers.
            $snapshot = [
                'type' => $current->type,
                'basics' => array_intersect_key($content['basics'] ?? [], $allowedBasics),
                'summary' => $content['summary'] ?? '',
                'template' => $content['template'] ?? Document::DEFAULT_TEMPLATE,
                'experience' => array_map(static fn (array $role): array => array_intersect_key($role, array_fill_keys(['title', 'company', 'start_date', 'end_date', 'current', 'achievements'], true)), $content['experience'] ?? []),
                'skills' => $content['skills'] ?? [],
                'custom_sections' => array_map(static fn (array $section): array => array_intersect_key($section, ['title' => true, 'body' => true]), $content['custom_sections'] ?? []),
            ];
            if ($current->type === 'cv') {
                $snapshot['cv'] = CvSections::visible($content['cv'] ?? [], public: true);
            }
            if (Document::summaryIsHidden($current->type, $content)) {
                unset($snapshot['summary']);
            }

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
        $name = substr(Str::slug($document->title), 0, 80) ?: ($document->type === 'cv' ? 'cv' : 'resume');
        $headers = new ResponseHeaderBag;

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $headers->makeDisposition('attachment', "{$name}.pdf"),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** @return array<string, list<mixed>> */
    private function draftRules(Request $request): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'type' => ['sometimes', 'required', Rule::in(Document::TYPES)],
            'cv_variant' => ['sometimes', 'nullable', Rule::prohibitedIf($request->input('type') !== 'cv'), Rule::in(Document::CV_VARIANTS)],
        ];
    }

    /** @param array<string, mixed> $input
     * @return array{title: string, type: string, cv_variant: string|null}
     */
    private function draftAttributes(array $input): array
    {
        $type = $input['type'] ?? 'resume';

        return [
            'title' => $input['title'],
            'type' => $type,
            'cv_variant' => $type === 'cv' ? ($input['cv_variant'] ?? Document::DEFAULT_CV_VARIANT) : null,
        ];
    }

    private function ensureDraftSlot(User $owner): void
    {
        if ($owner->membershipPlan() === 'Normal' && $owner->documents()->count() >= Document::NORMAL_LIMIT) {
            throw ValidationException::withMessages(['quota' => 'Your Normal plan has reached its five-document limit.']);
        }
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
