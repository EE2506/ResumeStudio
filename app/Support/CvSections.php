<?php

namespace App\Support;

class CvSections
{
    public const int ENTRY_LIMIT = 12;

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
    ];

    /** @return array<string, list<string>> */
    public static function rules(): array
    {
        $rules = ['cv' => ['sometimes', 'nullable', 'array:profile,projects,certifications']];

        foreach (self::FIELDS as $section => $fields) {
            $path = "cv.{$section}";
            $keys = ['hidden', ...array_keys($fields)];
            if ($section === 'profile') {
                $rules[$path] = ['sometimes', 'array:'.implode(',', $keys)];
            } else {
                $rules[$path] = ['sometimes', 'array', 'list', 'max:'.self::ENTRY_LIMIT];
                $path .= '.*';
                $rules[$path] = ['required', 'array:id,'.implode(',', $keys)];
                $rules["{$path}.id"] = ['required', 'uuid', 'distinct:ignore_case'];
            }

            $rules["{$path}.hidden"] = ['sometimes', 'boolean'];
            foreach ($fields as $key => $field) {
                $format = match ($field['type']) {
                    'month' => 'date_format:Y-m',
                    'date' => 'date_format:Y-m-d',
                    'url' => 'url:http,https',
                    default => 'string',
                };
                $rules["{$path}.{$key}"] = [
                    ($field['required'] ?? false) ? 'required' : 'nullable',
                    $format,
                    ...(isset($field['max']) ? ['max:'.$field['max']] : []),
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
        $normalize = static function (string $section, array $entry): array {
            $fields = array_fill_keys(array_keys(self::FIELDS[$section]), '');
            $values = array_replace($fields, array_filter(array_intersect_key($entry, $fields), static fn ($value): bool => $value !== null));

            return ['hidden' => (bool) ($entry['hidden'] ?? false)] + $values;
        };

        return [
            'profile' => $normalize('profile', $cv['profile'] ?? []),
            'projects' => array_map(static fn (array $entry): array => ['id' => strtolower($entry['id'])] + $normalize('projects', $entry), $cv['projects'] ?? []),
            'certifications' => array_map(static fn (array $entry): array => ['id' => strtolower($entry['id'])] + $normalize('certifications', $entry), $cv['certifications'] ?? []),
        ];
    }

    /**
     * @param  array<string, mixed>  $cv
     * @return array<string, mixed>
     */
    public static function visible(array $cv, bool $public = false): array
    {
        $visible = static function (string $section, array $entry) use ($public): array {
            $fields = self::FIELDS[$section];
            if ($public) {
                unset($fields['credential_id']);
            }

            return array_intersect_key($entry, $fields);
        };
        $entries = static fn (string $section): array => array_values(array_map(
            static fn (array $entry): array => $visible($section, $entry),
            array_filter($cv[$section] ?? [], static fn (array $entry): bool => ! ($entry['hidden'] ?? false)),
        ));

        return [
            'profile' => ($cv['profile']['hidden'] ?? false) ? [] : $visible('profile', $cv['profile'] ?? []),
            'projects' => $entries('projects'),
            'certifications' => $entries('certifications'),
        ];
    }
}
