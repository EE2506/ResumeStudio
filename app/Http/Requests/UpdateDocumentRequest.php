<?php

namespace App\Http\Requests;

use App\Models\Document;
use App\Support\CvSections;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('update', $this->route('document'));

        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $document = $this->route('document');
        $type = $document instanceof Document ? $document->type : 'resume';

        return ['revision' => ['required', 'integer', 'min:0']] + self::editorRules($type);
    }

    /** @return array<string, list<mixed>> */
    public static function editorRules(string $type): array
    {
        return [
            'template' => ['sometimes', 'required', Rule::in(array_keys(Document::templatesFor($type)))],
            'page_numbers' => ['sometimes', 'nullable', Rule::prohibitedIf($type !== 'cv'), 'boolean'],
            'basics' => ['present', 'array:name,email,phone,location,website,websites,website_labels'],
            'basics.name' => ['nullable', 'string', 'max:120'],
            'basics.email' => ['nullable', 'email', 'max:254'],
            'basics.phone' => ['nullable', 'string', 'max:40'],
            'basics.location' => ['nullable', 'string', 'max:120'],
            'basics.website' => ['nullable', 'url:http,https', 'max:'.Document::WEBSITE_LENGTH],
            'basics.websites' => ['sometimes', 'array', 'list', 'max:'.Document::WEBSITE_LIMIT],
            'basics.websites.*' => ['required', 'string', 'url:http,https', 'max:'.Document::WEBSITE_LENGTH, 'distinct:strict'],
            'basics.website_labels' => ['sometimes', 'array', 'list', 'max:'.Document::WEBSITE_LIMIT],
            'basics.website_labels.*' => ['nullable', 'string', 'max:'.Document::WEBSITE_LABEL_LENGTH],
            'summary' => ['present', 'nullable', 'string', 'max:2000'],
            'summary_hidden' => ['sometimes', 'boolean'],
            'experience' => ['sometimes', 'array', 'list', 'max:'.Document::EXPERIENCE_LIMIT],
            'experience.*' => ['required', 'array:id,title,company,company_address,start_date,end_date,current,achievements,hidden'],
            'experience.*.id' => ['required', 'uuid', 'distinct:ignore_case'],
            'experience.*.title' => ['required', 'string', 'max:120'],
            'experience.*.company' => ['required', 'string', 'max:120'],
            'experience.*.company_address' => ['nullable', 'string', 'max:'.Document::COMPANY_ADDRESS_LENGTH],
            'experience.*.start_date' => ['nullable', 'date_format:Y-m'],
            'experience.*.end_date' => ['nullable', 'date_format:Y-m'],
            'experience.*.current' => ['required', 'boolean'],
            'experience.*.achievements' => ['nullable', 'string', 'max:1500'],
            'experience.*.hidden' => ['sometimes', 'boolean'],
            'skills' => ['sometimes', 'nullable', 'string', 'max:'.Document::SKILL_TEXT_LIMIT],
            'custom_sections' => ['sometimes', 'array', 'list', 'max:'.Document::CUSTOM_SECTION_LIMIT],
            'custom_sections.*' => ['required', 'array:id,title,body,hidden'],
            'custom_sections.*.id' => ['required', 'uuid', 'distinct:ignore_case'],
            'custom_sections.*.title' => ['required', 'string', 'max:80'],
            'custom_sections.*.body' => ['nullable', 'string', 'max:1500'],
            'custom_sections.*.hidden' => ['sometimes', 'boolean'],
        ] + CvSections::rules();
    }

    /** @return list<Closure(Validator): void> */
    public function after(): array
    {
        $document = $this->route('document');

        return [self::checkContent($document instanceof Document ? $document->type : 'resume')];
    }

    /** @return Closure(Validator): void */
    public static function checkContent(string $type): Closure
    {
        return static function (Validator $validator) use ($type): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $input = $validator->validated();
            if (count($input['basics']['website_labels'] ?? []) > count($input['basics']['websites'] ?? [])) {
                $validator->errors()->add('basics.website_labels', 'Each link name must have a corresponding website URL.');
            }
            if (isset($input['cv']) && $type !== 'cv') {
                $validator->errors()->add('cv', 'These sections are available only for CVs.');
            }

            foreach (array_diff(array_keys(CvSections::fields()), ['profile']) as $section) {
                [$from, $to] = $section === 'certifications' ? ['issued_on', 'expires_on'] : ['start_date', 'end_date'];
                foreach ($input['cv'][$section] ?? [] as $index => $entry) {
                    if (isset($entry[$from], $entry[$to]) && $entry[$to] < $entry[$from]) {
                        $validator->errors()->add("cv.{$section}.{$index}.{$to}", 'Enter a date on or after the first date.');
                    }
                }
            }

            $skills = Document::skillLines($input['skills'] ?? null);
            if (count($skills) > Document::SKILL_LIMIT) {
                $validator->errors()->add('skills', 'Enter up to '.Document::SKILL_LIMIT.' skills.');
            } elseif (collect($skills)->contains(static fn (string $skill): bool => mb_strlen($skill) > Document::SKILL_LENGTH)) {
                $validator->errors()->add('skills', 'Each skill must be '.Document::SKILL_LENGTH.' characters or fewer.');
            }

            foreach ($input['experience'] ?? [] as $index => $role) {
                $start = $role['start_date'] ?? null;
                $end = $role['end_date'] ?? null;

                if (! $role['current'] && $start !== null && $end !== null && $end < $start) {
                    $validator->errors()->add("experience.{$index}.end_date", 'The end month must be on or after the start month.');
                }
            }
        };
    }
}
