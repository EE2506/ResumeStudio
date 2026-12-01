<?php

namespace App\Support;

use Illuminate\Validation\Rule;

class CvSections
{
    public const int ENTRY_LIMIT = 12;

    private const array GROUPS = [
        'basics' => ['Personal Information', ''],
        'profile' => ['Professional Profile', ''],
        'experience' => ['Experience', ''],
        'education' => ['Education', 'education entry'],
        'projects' => ['Projects', 'project'],
        'skills' => ['Skills', ''],
        'certifications' => ['Certifications and Licenses', 'certification or license'],
        'languages' => ['Languages', 'language'],
        'awards' => ['Awards and Honors', 'award'],
        'volunteer' => ['Volunteer Experience', 'volunteer role'],
        'affiliations' => ['Professional Affiliations', 'affiliation'],
        'references' => ['References', 'reference'],
        'research' => ['Research Experience', 'research entry'],
        'publications' => ['Publications', 'publication'],
        'teaching' => ['Teaching Experience', 'teaching role'],
        'grants' => ['Grants and Fellowships', 'grant or fellowship'],
        'presentations' => ['Conference Presentations', 'presentation'],
        'academic_service' => ['Academic Service', 'service role'],
        'thesis' => ['Thesis or Dissertation', 'thesis or dissertation'],
        'training' => ['Workshops and Training', 'workshop or training'],
        'leadership' => ['Leadership Experience', 'leadership role'],
        'custom_sections' => ['Custom Sections', ''],
    ];

    private const array ACADEMIC_ORDER = [
        'basics', 'profile', 'education', 'research', 'publications', 'teaching', 'grants',
        'presentations', 'awards', 'skills', 'academic_service', 'affiliations', 'references',
    ];

    private const array PRIVATE_REVIEW = ['education', 'references'];

    public const array FIELDS = [
        'profile' => [
            'objectives' => ['label' => 'Career objectives', 'type' => 'textarea', 'max' => 750],
            'interests' => ['label' => 'Professional interests', 'type' => 'textarea', 'max' => 750],
            'specializations' => ['label' => 'Areas of specialization', 'type' => 'textarea', 'max' => 750],
        ],
        'projects' => [
            'name' => ['label' => 'Project name', 'type' => 'text', 'max' => 120, 'required' => true],
            'role' => ['label' => 'Project role', 'type' => 'text', 'max' => 120],
            'organization' => ['label' => 'Client or organization', 'type' => 'text', 'max' => 120],
            'start_date' => ['label' => 'Start month', 'type' => 'month'],
            'end_date' => ['label' => 'End month', 'type' => 'month'],
            'stack' => ['label' => 'Technology stack', 'type' => 'text', 'max' => 255],
            'description' => ['label' => 'Description', 'type' => 'textarea', 'max' => 1500],
            'responsibilities' => ['label' => 'Responsibilities', 'type' => 'textarea', 'max' => 1500],
            'achievements' => ['label' => 'Achievements', 'type' => 'textarea', 'max' => 1500],
            'repository_url' => ['label' => 'Repository URL', 'type' => 'url', 'max' => 255],
            'live_url' => ['label' => 'Live website URL', 'type' => 'url', 'max' => 255],
            'portfolio_url' => ['label' => 'Portfolio URL', 'type' => 'url', 'max' => 255],
        ],
        'certifications' => [
            'title' => ['label' => 'Certification or license title', 'type' => 'text', 'max' => 120, 'required' => true],
            'issuer' => ['label' => 'Issuing organization', 'type' => 'text', 'max' => 120, 'required' => true],
            'issued_on' => ['label' => 'Date issued', 'type' => 'date'],
            'expires_on' => ['label' => 'Expiration date', 'type' => 'date'],
            'credential_id' => ['label' => 'Credential identifier', 'type' => 'text', 'max' => 120],
            'verification_url' => ['label' => 'Verification URL', 'type' => 'url', 'max' => 255],
            'status' => ['label' => 'License status', 'type' => 'text', 'max' => 80],
        ],
        'education' => [
            'title' => ['label' => 'Degree or qualification', 'required' => true],
            'organization' => ['label' => 'Institution'], 'specialization' => ['label' => 'Specialization'],
            'start_date' => ['label' => 'Start month', 'type' => 'month'],
            'end_date' => ['label' => 'Graduation month', 'type' => 'month'],
            'coursework' => ['label' => 'Coursework, distinctions, thesis or achievements', 'type' => 'textarea'],
        ],
        'languages' => [
            'title' => ['label' => 'Language', 'required' => true],
            'proficiency' => ['label' => 'Proficiency'], 'certification' => ['label' => 'Certification'],
        ],
        'awards' => [
            'title' => ['label' => 'Award title', 'required' => true],
            'organization' => ['label' => 'Awarding organization'],
            'date' => ['label' => 'Date received', 'type' => 'date'],
            'description' => ['label' => 'Description', 'type' => 'textarea'],
        ],
        'volunteer' => [
            'title' => ['label' => 'Volunteer role', 'required' => true], 'organization' => ['label' => 'Organization'],
            'start_date' => ['label' => 'Start month', 'type' => 'month'], 'end_date' => ['label' => 'End month', 'type' => 'month'],
            'description' => ['label' => 'Responsibilities and contributions', 'type' => 'textarea'],
        ],
        'affiliations' => [
            'title' => ['label' => 'Organization', 'required' => true], 'position' => ['label' => 'Position'],
            'membership' => ['label' => 'Membership type'],
            'start_date' => ['label' => 'Start month', 'type' => 'month'], 'end_date' => ['label' => 'End month', 'type' => 'month'],
            'description' => ['label' => 'Responsibilities', 'type' => 'textarea'],
        ],
        'references' => [
            'title' => ['label' => 'Reference name', 'required' => true], 'position' => ['label' => 'Position'],
            'organization' => ['label' => 'Organization'], 'relationship' => ['label' => 'Relationship'],
            'contact' => ['label' => 'Contact details'],
        ],
        'research' => [
            'title' => ['label' => 'Research title', 'required' => true],
            'organization' => ['label' => 'Institution'], 'role' => ['label' => 'Research role'],
            'start_date' => ['label' => 'Start month', 'type' => 'month'], 'end_date' => ['label' => 'End month', 'type' => 'month'],
            'description' => ['label' => 'Description', 'type' => 'textarea'], 'outcomes' => ['label' => 'Outcomes', 'type' => 'textarea'],
            'link' => ['label' => 'Supporting URL', 'type' => 'url'],
        ],
        'publications' => [
            'title' => ['label' => 'Publication title', 'required' => true], 'authors' => ['label' => 'Published author credit'],
            'venue' => ['label' => 'Journal or publisher'], 'year' => ['label' => 'Publication year', 'type' => 'year'],
            'publication_type' => ['label' => 'Publication type'], 'volume' => ['label' => 'Volume and issue'],
            'doi' => ['label' => 'DOI'], 'link' => ['label' => 'Publication URL', 'type' => 'url'], 'status' => ['label' => 'Publication status'],
        ],
        'teaching' => [
            'title' => ['label' => 'Teaching position', 'required' => true], 'organization' => ['label' => 'Institution'], 'subjects' => ['label' => 'Subjects taught'],
            'start_date' => ['label' => 'Start month', 'type' => 'month'], 'end_date' => ['label' => 'End month', 'type' => 'month'],
            'description' => ['label' => 'Responsibilities and achievements', 'type' => 'textarea'],
        ],
        'grants' => [
            'title' => ['label' => 'Grant or fellowship name', 'required' => true], 'organization' => ['label' => 'Awarding institution'],
            'date' => ['label' => 'Award date', 'type' => 'date'], 'duration' => ['label' => 'Duration'], 'description' => ['label' => 'Description', 'type' => 'textarea'],
        ],
        'presentations' => [
            'title' => ['label' => 'Presentation title', 'required' => true], 'conference' => ['label' => 'Conference name'],
            'organization' => ['label' => 'Organizer'], 'location' => ['label' => 'Location'],
            'date' => ['label' => 'Presentation date', 'type' => 'date'], 'participation' => ['label' => 'Participation type'],
            'link' => ['label' => 'Supporting URL', 'type' => 'url'],
        ],
        'academic_service' => [
            'title' => ['label' => 'Service role', 'required' => true], 'organization' => ['label' => 'Department or organization'],
            'start_date' => ['label' => 'Start month', 'type' => 'month'], 'end_date' => ['label' => 'End month', 'type' => 'month'],
            'description' => ['label' => 'Responsibilities and contributions', 'type' => 'textarea'],
        ],
        'thesis' => [
            'title' => ['label' => 'Thesis title', 'required' => true], 'organization' => ['label' => 'Institution'],
            'year' => ['label' => 'Year', 'type' => 'year'], 'description' => ['label' => 'Abstract or outcomes', 'type' => 'textarea'],
            'link' => ['label' => 'Thesis URL', 'type' => 'url'],
        ],
        'training' => [
            'title' => ['label' => 'Training title', 'required' => true], 'organization' => ['label' => 'Organizer'],
            'date' => ['label' => 'Completion date', 'type' => 'date'], 'duration' => ['label' => 'Duration'],
            'description' => ['label' => 'Description', 'type' => 'textarea'], 'link' => ['label' => 'Certificate URL', 'type' => 'url'],
        ],
        'leadership' => [
            'title' => ['label' => 'Leadership position', 'required' => true], 'organization' => ['label' => 'Organization'],
            'start_date' => ['label' => 'Start month', 'type' => 'month'], 'end_date' => ['label' => 'End month', 'type' => 'month'],
            'description' => ['label' => 'Responsibilities and achievements', 'type' => 'textarea'],
        ],
    ];

    /** @return array<string, array<string, array{label: string, type: string, max: int, required?: bool}>> */
    public static function fields(bool $public = false): array
    {
        $fields = self::FIELDS;
        if ($public || ! app()->environment('testing')) {
            $fields = array_diff_key($fields, array_flip(self::PRIVATE_REVIEW));
        }

        return array_map(static fn (array $fields): array => array_map(static function (array $field): array {
            $type = $field['type'] ?? 'text';

            return $field + ['type' => $type, 'max' => match ($type) {
                'textarea' => 1500,
                'year' => 4,
                'url' => 255,
                default => 160,
            }];
        }, $fields), $fields);
    }

    /** @return array<string, array{string, string}> */
    public static function groups(bool $public = false): array
    {
        return array_filter(self::GROUPS, static fn (string $key): bool => ! in_array($key, self::PRIVATE_REVIEW, true) || (! $public && app()->environment('testing')), ARRAY_FILTER_USE_KEY);
    }

    /**
     * @param  array<string, mixed>  $cv
     * @return list<array{key: string, title: string, hidden: bool}>
     */
    public static function layout(array $cv, ?string $variant, bool $public = false): array
    {
        $groups = self::groups($public);
        $layout = array_values(array_filter($cv['layout'] ?? [], static fn (array $entry): bool => isset($groups[$entry['key']])));
        $keys = $variant === 'academic' ? array_unique([...self::ACADEMIC_ORDER, ...array_keys($groups)]) : array_keys($groups);
        foreach (array_diff($keys, array_column($layout, 'key')) as $key) {
            if (isset($groups[$key])) {
                $layout[] = ['key' => $key, 'title' => $key === 'profile' && $variant === 'academic' ? 'Research Statement' : $groups[$key][0], 'hidden' => false];
            }
        }

        return $layout;
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     * @return list<array<string, mixed>>
     */
    public static function chronological(array $entries): array
    {
        $date = static fn (array $entry): string => ($entry['current'] ?? false) ? '9999' : max($entry['end_date'] ?? '', $entry['start_date'] ?? '', $entry['issued_on'] ?? '', $entry['date'] ?? '', $entry['year'] ?? '');
        usort($entries, static fn (array $a, array $b): int => strcmp($date($b), $date($a)));

        return $entries;
    }

    /** @param array<string, mixed> $cv */
    public static function isHidden(array $cv, string $key): bool
    {
        return (bool) (array_column($cv['layout'] ?? [], 'hidden', 'key')[$key] ?? false);
    }

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        $fields = self::fields();
        $rules = [
            'cv' => ['sometimes', 'nullable', 'array:layout,'.implode(',', array_keys($fields))],
            'cv.layout' => ['sometimes', 'array', 'list', 'max:'.count(self::groups())],
            'cv.layout.*' => ['required', 'array:key,title,hidden'],
            'cv.layout.*.key' => ['required', 'distinct', Rule::in(array_keys(self::groups()))],
            'cv.layout.*.title' => ['required', 'string', 'max:80'],
            'cv.layout.*.hidden' => ['required', 'boolean'],
        ];

        foreach ($fields as $section => $definitions) {
            $path = "cv.{$section}";
            $keys = ['hidden', ...array_keys($definitions)];
            if ($section === 'profile') {
                $rules[$path] = ['sometimes', 'array:'.implode(',', $keys)];
            } else {
                $rules[$path] = ['sometimes', 'array', 'list', 'max:'.self::ENTRY_LIMIT];
                $path .= '.*';
                $rules[$path] = ['required', 'array:id,'.implode(',', $keys)];
                $rules["{$path}.id"] = ['required', 'uuid', 'distinct:ignore_case'];
            }

            $rules["{$path}.hidden"] = ['sometimes', 'boolean'];
            foreach ($definitions as $key => $field) {
                $format = match ($field['type']) {
                    'month' => 'date_format:Y-m',
                    'date' => 'date_format:Y-m-d',
                    'year' => 'regex:/^[0-9]{4}$/',
                    'url' => 'url:http,https',
                    default => 'string',
                };
                $rules["{$path}.{$key}"] = [
                    ($field['required'] ?? false) ? 'required' : 'nullable',
                    ...($field['type'] === 'year' ? ['string'] : []),
                    $format,
                    'max:'.$field['max'],
                ];
            }
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $cv
     * @return array<string, mixed>
     */
    public static function draft(array $cv): array
    {
        $definitions = self::fields();
        $normalize = static function (string $section, array $entry) use ($definitions): array {
            $fields = array_fill_keys(array_keys($definitions[$section]), '');
            $values = array_replace($fields, array_filter(array_intersect_key($entry, $fields), static fn ($value): bool => $value !== null));

            return ['hidden' => (bool) ($entry['hidden'] ?? false)] + $values;
        };

        $result = [];
        if (isset($cv['layout'])) {
            $result['layout'] = array_map(static fn (array $section): array => [
                'key' => $section['key'],
                'title' => $section['title'],
                'hidden' => (bool) $section['hidden'],
            ], $cv['layout']);
        }
        foreach ($definitions as $section => $fields) {
            $result[$section] = $section === 'profile'
                ? $normalize($section, $cv[$section] ?? [])
                : array_map(static fn (array $entry): array => ['id' => strtolower($entry['id'])] + $normalize($section, $entry), $cv[$section] ?? []);
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $cv
     * @return array<string, mixed>
     */
    public static function visible(array $cv, bool $public = false): array
    {
        $definitions = self::fields($public);
        $visible = static function (string $section, array $entry) use ($public, $definitions): array {
            $fields = $definitions[$section];
            if ($public) {
                unset($fields['credential_id']);
            }

            return array_intersect_key($entry, $fields);
        };
        $entries = static fn (string $section): array => array_values(array_map(
            static fn (array $entry): array => $visible($section, $entry),
            array_filter($cv[$section] ?? [], static fn (array $entry): bool => ! ($entry['hidden'] ?? false)),
        ));

        $result = [];
        $hidden = array_column($cv['layout'] ?? [], 'hidden', 'key');
        foreach ($definitions as $section => $fields) {
            $result[$section] = ($hidden[$section] ?? false) ? [] : ($section === 'profile'
                ? (($cv['profile']['hidden'] ?? false) ? [] : $visible('profile', $cv['profile'] ?? []))
                : $entries($section));
        }

        return $result;
    }
}
