<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateDocumentRequest;
use App\Models\Document;
use App\Models\User;
use App\Support\AccountDeletionLedger;
use App\Support\CvSections;
use App\Support\DocumentHealth;
use App\Support\DocumentPrivacy;
use App\Support\ProfessionalProfile;
use App\Support\ResumePdf;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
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

        $this->createDraft($request->user(), $input);

        return to_route('dashboard')->with('documentStatus', 'Draft created.');
    }

    public function importDocument(Request $request): RedirectResponse
    {
        Gate::authorize('create', Document::class);
        $type = $request->input('type') === 'cv' ? 'cv' : 'resume';
        $contentRules = array_filter(
            UpdateDocumentRequest::editorRules($type),
            static fn (string $key): bool => in_array(explode('.', $key, 2)[0], ['basics', 'summary', 'skills', 'experience', 'custom_sections'], true),
            ARRAY_FILTER_USE_KEY,
        );
        $contentRules['custom_sections.*.title'][] = 'not_regex:/^\s*(?:education(?: and training)?|academic background|(?:professional )?references)\s*:?\s*$/i';
        $input = Validator::make($request->all(), $this->draftRules($request) + $contentRules)
            ->after(UpdateDocumentRequest::checkContent($type))
            ->validate();

        $document = $this->createDraft($request->user(), $input, imported: true);

        return to_route('documents.show', $document, status: 303);
    }

    /** @param array<string, mixed> $input */
    private function createDraft(User $user, array $input, bool $imported = false): Document
    {
        return DB::transaction(function () use ($user, $input, $imported): Document {
            // Lock the owner so concurrent requests cannot claim the same final draft slot.
            $owner = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($owner)->authorize('create', Document::class);

            $this->ensureDraftSlot($owner);
            $document = $owner->documents()->make($this->draftAttributes($input));
            if ($imported) {
                $document->revision = 0;
                $document->schema_version = 1;
                $this->applyContent($document, $input);
            } else {
                $document->save();
            }
            $this->recordEvent($document, $imported ? 'document.imported' : 'document.created');

            return $document;
        }, attempts: 3);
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
                DocumentPrivacy::revokeShare($current->id);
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

            $current->revision = (int) $current->revision + 1;
            $current->save();
            $this->recordEvent($current, 'document.'.$event);

            return [$view, $message];
        }, attempts: 3);

        return to_route('dashboard', $view === 'active' ? [] : ['view' => $view], 303)->with('documentStatus', $message);
    }

    public function saveProfile(Request $request, Document $document): RedirectResponse
    {
        Gate::authorize('view', $document);
        $groups = array_keys(CvSections::groups());
        if ($document->type === 'resume') {
            $groups = ['basics', 'profile', 'experience', 'skills', 'custom_sections'];
        }
        $input = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'profile_revision' => ['required', 'integer', 'min:0'],
            'sections' => ['required', 'array', 'list', 'max:'.count($groups)],
            'sections.*' => ['required', 'distinct', Rule::in($groups)],
        ]);

        DB::transaction(function () use ($document, $input): void {
            User::query()->whereKey($document->user_id)->lockForUpdate()->firstOrFail();
            $source = $this->lockRevision($document, (int) $input['revision']);
            ProfessionalProfile::fromDocument($source, $input['sections'], (int) $input['profile_revision']);
            $this->recordEvent($source, 'professional_profile.updated');
        }, attempts: 3);

        return to_route('documents.show', $document, status: 303);
    }

    public function show(Request $request, Document $document): Response
    {
        Gate::authorize('view', $document);
        Inertia::encryptHistory();
        $content = $document->content ?? [];
        $share = DB::table('document_shares')->where('document_id', $document->id)->first();
        if ($share !== null && AccountDeletionLedger::shareRevoked($share->token_hash)) {
            $share = null;
        }
        $variant = $document->resolvedCvVariant();
        $cv = $variant === null ? null : CvSections::draft($content['cv'] ?? []);
        if ($cv !== null) {
            $cv['layout'] = CvSections::layout($cv, $variant);
        }

        return Inertia::render('documents/Show', [
            'id' => $document->id,
            'title' => $document->title,
            'type' => $document->type,
            'cvVariant' => $variant,
            'hasSavedContent' => $document->getRawOriginal('content') !== null,
            'revision' => $document->revision,
            'recoveryKey' => hash_hmac('sha256', "resume-editor-recovery:{$document->id}:".$request->session()->getId(), app(Encrypter::class)->getKey()),
            'template' => Document::resolveTemplate($document->type, $variant, $content['template'] ?? null),
            'templates' => Document::templatesFor($document->type),
            'pageNumbers' => $variant === null ? null : (bool) ($content['page_numbers'] ?? false),
            'basics' => Document::contactDetails($content['basics'] ?? []),
            'websiteLimit' => Document::WEBSITE_LIMIT,
            'websiteLength' => Document::WEBSITE_LENGTH,
            'websiteLabelLength' => Document::WEBSITE_LABEL_LENGTH,
            'summary' => $content['summary'] ?? '',
            'summaryHidden' => Document::summaryIsHidden($document->type, $content),
            'experience' => $content['experience'] ?? [],
            'experienceLimit' => Document::EXPERIENCE_LIMIT,
            'companyAddressLength' => Document::COMPANY_ADDRESS_LENGTH,
            'skills' => implode("\n", $content['skills'] ?? []),
            'skillLimit' => Document::SKILL_LIMIT,
            'skillTextLimit' => Document::SKILL_TEXT_LIMIT,
            'customSections' => $content['custom_sections'] ?? [],
            'customSectionLimit' => Document::CUSTOM_SECTION_LIMIT,
            'cv' => $cv,
            'cvFields' => $variant === null ? null : CvSections::fields(),
            'cvGroups' => $variant === null ? null : CvSections::groups(),
            'retainedHidden' => array_values(array_filter(['basics', 'experience', 'skills', 'custom_sections'],
                static fn (string $key): bool => CvSections::isHidden($content['cv'] ?? [], $key))),
            'professionalProfile' => ProfessionalProfile::forOwner($document->user_id),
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

            $this->applyContent($current, $input);
            $this->recordEvent($current, 'document.updated');
        }, attempts: 3);

        return to_route('documents.show', $document, status: 303);
    }

    /** @param array<string, mixed> $input */
    private function applyContent(Document $current, array $input): void
    {
        $content = array_replace($current->content ?? [], [
            'basics' => Document::contactDetails($input['basics']),
            'summary' => $input['summary'] ?? '',
        ]);
        if (array_key_exists('websites', $input['basics']) || $content['basics']['websites'] !== []) {
            $named = array_filter($content['basics']['website_labels'], static fn (string $label): bool => $label !== '');
            $current->schema_version = max($current->schema_version, $named === [] ? 7 : 9);
        }
        if ($current->type === 'resume' && isset($input['summary_hidden'])) {
            $content['summary_hidden'] = (bool) $input['summary_hidden'];
        }
        if (isset($input['template'])) {
            $content['template'] = $input['template'];
            $current->schema_version = max($current->schema_version, 4);
        }
        if ($current->type === 'cv' && isset($input['page_numbers'])) {
            $content['page_numbers'] = (bool) $input['page_numbers'];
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
            ] + (isset($role['company_address']) ? ['company_address' => $role['company_address']] : [])
                + (isset($role['hidden']) ? ['hidden' => (bool) $role['hidden']] : []), $input['experience']);
            $current->schema_version = max($current->schema_version, array_column($content['experience'], 'company_address') === [] ? 2 : 8);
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
            ] + (isset($section['hidden']) ? ['hidden' => (bool) $section['hidden']] : []), $input['custom_sections']);
            $current->schema_version = max($current->schema_version, 3);
        }

        if (isset($input['cv'])) {
            $content['cv'] = CvSections::draft(array_replace($content['cv'] ?? [], $input['cv']));
            $legacyFields = ['profile', 'projects', 'certifications'];
            $current->schema_version = max($current->schema_version, array_diff(array_keys($input['cv']), $legacyFields) ? 6 : 5);
        }

        $current->content = $content;
        $current->revision++;
        $current->save();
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
            if (in_array('website', $contactFields, true)) {
                $allowedBasics['websites'] = true;
                $allowedBasics['website_labels'] = true;
            }

            // Copy the public document schema without the private draft title or editor identifiers.
            $visible = static fn (array $entries): array => array_values(array_filter($entries, static fn (array $entry): bool => ! ($entry['hidden'] ?? false)));
            $snapshot = [
                'type' => $current->type,
                'basics' => array_intersect_key(Document::contactDetails($content['basics'] ?? []), $allowedBasics),
                'summary' => $content['summary'] ?? '',
                'template' => Document::resolveTemplate($current->type, $current->resolvedCvVariant(), $content['template'] ?? null),
                'experience' => array_map(static fn (array $role): array => array_intersect_key($role, array_fill_keys(['title', 'company', 'company_address', 'start_date', 'end_date', 'current', 'achievements'], true)), $visible($content['experience'] ?? [])),
                'skills' => $content['skills'] ?? [],
                'custom_sections' => array_map(static fn (array $section): array => array_intersect_key($section, ['title' => true, 'body' => true]), $visible($content['custom_sections'] ?? [])),
            ];
            $cv = $content['cv'] ?? [];
            if ($current->type === 'cv') {
                $snapshot['cv_variant'] = $current->resolvedCvVariant();
                $snapshot['page_numbers'] = (bool) ($content['page_numbers'] ?? false);
                $snapshot['cv'] = CvSections::visible($cv, public: true);
                if (isset($cv['layout'])) {
                    $snapshot['cv']['layout'] = array_map(
                        static fn (array $section): array => $section['hidden'] ? array_replace($section, ['title' => CvSections::groups(true)[$section['key']][0]]) : $section,
                        CvSections::layout($cv, $current->resolvedCvVariant(), public: true),
                    );
                }
            }
            foreach (['basics', 'experience', 'skills', 'custom_sections'] as $section) {
                if (CvSections::isHidden($cv, $section)) {
                    unset($snapshot[$section]);
                }
            }
            if (Document::summaryIsHidden($current->type, $content)) {
                unset($snapshot['summary']);
            }

            $existing = DB::table('document_shares')->where('document_id', $current->id)->first();
            if ($existing !== null && AccountDeletionLedger::shareRevoked($existing->token_hash)) {
                $existing = null;
            }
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
            if (DocumentPrivacy::revokeShare($current->id)) {
                $this->recordEvent($current, 'document.unpublished');
            }
        }, attempts: 3);

        return to_route('documents.show', $document, status: 303);
    }

    public function health(Document $document, string $paper, DocumentHealth $checker): JsonResponse
    {
        Gate::authorize('view', $document);
        abort_if($document->getRawOriginal('content') === null, 409, 'Save your draft before running the check.');

        $snapshot = DB::table('document_shares')->where('document_id', $document->id)->value('snapshot');
        $public = is_string($snapshot) ? Document::decryptRevision($snapshot) : [];

        return response()->json($checker->check($document, $paper, $public), headers: [
            'Cache-Control' => 'private, no-store',
        ]);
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
