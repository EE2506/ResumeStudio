<?php

namespace App\Support;

use App\Models\Document;
use DateTimeImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class DocumentHealth
{
    public function __construct(private ResumePdf $renderer) {}

    /**
     * @param  array<string, mixed>  $public
     * @return array{revision: int, pages: int, issues: list<array{code: string, title: string, advice: string}>, text: list<string>}
     */
    public function check(Document $document, string $paper, array $public): array
    {
        $content = $document->content ?? [];
        $cv = $content['cv'] ?? [];
        $type = $document->type;
        $variant = $document->resolvedCvVariant();
        $view = $this->renderer->view(['type' => $type, 'cv_variant' => $variant] + $content, $document->title);
        $visible = $view->getData();
        $layout = $this->renderer->inspectView($view, $paper);
        $issues = [];
        $add = static function (string $code, string $title, string $advice) use (&$issues): void {
            $issues[] = ['code' => $code, 'title' => $title, 'advice' => $advice];
        };

        $contact = $visible['basics'];
        if (CvSections::isHidden($cv, 'basics')) {
            $add('contact-hidden', 'Personal information is hidden', 'Show personal information if this document needs contact details.');
        } elseif ($this->blank($contact['name'] ?? '') || ($this->blank($contact['email'] ?? '') && $this->blank($contact['phone'] ?? ''))) {
            $add('contact', 'Missing contact details', 'Add a full name and at least one way to reach you, such as an email address or phone number.');
        }

        $roles = $visible['experience'];
        if (Arr::some($roles, fn (array $role): bool => $this->blank($role['title'] ?? '') || $this->blank($role['company'] ?? '') || $this->blank($role['start_date'] ?? ''))) {
            $add('employment', 'Incomplete experience entries', 'Review visible work entries and add the role, organization, and start month where known.');
        }
        if (Arr::some($visible['cv']['certifications'], fn (array $entry): bool => $this->blank($entry['issuer'] ?? ''))) {
            $add('issuer', 'Missing certification issuer', 'Add the issuing organization to each visible certification.');
        }
        if (Arr::some($visible['cv']['publications'], fn (array $entry): bool => Arr::some(['authors', 'title', 'venue', 'year'], fn (string $key): bool => $this->blank($entry[$key] ?? ''))
            || ($this->blank($entry['link'] ?? '') && $this->blank($entry['doi'] ?? '')))) {
            $add('publication', 'Incomplete publication details', 'Review author credit, title, venue, and year. Add a publication URL or DOI where available.');
        }

        $hasInvalidLink = Arr::some($contact['websites'], static fn (string $website): bool => ! Str::isUrl($website, ['http', 'https']));
        $hasInvalidDate = Arr::some($roles, fn (array $role): bool => $this->invalidDate($role['start_date'] ?? '', 'Y-m')
            || (! ($role['current'] ?? false) && $this->invalidDate($role['end_date'] ?? '', 'Y-m')));

        foreach ($visible['cvFields'] as $group => $fields) {
            if ($group === 'profile') {
                continue;
            }
            foreach ($visible['cv'][$group] ?? [] as $entry) {
                foreach ($fields as $key => $field) {
                    $value = $entry[$key] ?? '';
                    $date = match ($field['type']) {
                        'year' => 'Y',
                        'month' => 'Y-m',
                        'date' => 'Y-m-d',
                        default => null,
                    };
                    $hasInvalidDate = $hasInvalidDate || ($date !== null && $this->invalidDate($value, $date));
                    $hasInvalidLink = $hasInvalidLink || ($field['type'] === 'url' && ! $this->blank($value) && ! Str::isUrl($value, ['http', 'https']));
                }
            }
        }
        if ($hasInvalidLink) {
            $add('link', 'Invalid professional links', 'Review visible links and enter a complete URL that starts with https:// or http://.');
        }
        if ($hasInvalidDate) {
            $add('date', 'Inconsistent date formatting', 'Re-enter flagged dates with the date fields. A year, month, or day can be used where the field expects that precision.');
        }

        $this->checkSections($visible, $cv, $variant, $add);

        $shared = array_intersect_key(array_filter($public['basics'] ?? []), array_fill_keys(['email', 'phone', 'location'], true));
        if ($shared !== []) {
            $add('public-contact', 'Contact details in the published link', 'Review your public snapshot and update the link settings if these contact details should stay private.');
        }
        if ($type === 'resume' && $layout['pages'] > 2) {
            $add('resume-length', 'Résumé exceeds two pages', 'Consider shortening older or less relevant entries for the role you are targeting.');
        }
        if ($type === 'resume' && in_array($visible['template'], ['modern-two-column', 'editorial-serif', 'portfolio-grid'], true)) {
            $add('reading-order', 'Creative layout reading order', 'Review the rendered text order if you plan to upload this résumé to an applicant tracking system.');
        }

        foreach ([
            'blank' => ['Pages with no document text', 'Add content or remove empty sections, then check the saved pages again.'],
            'orphaned' => ['Headings at a page break', 'Open the pages around this break and check whether the heading should move with its first entry.'],
            'spacing' => ['Large vertical gaps', 'Review these pages for unintended gaps between sections.'],
            'clipped' => ['Text extends past the paper edge', 'Review long links or uninterrupted text and try a shorter value or a different paper size.'],
            'small' => ['Text smaller than 9 pt', 'Choose a more readable template and review the affected pages.'],
        ] as $code => [$title, $advice]) {
            if ($layout[$code] !== []) {
                $add($code, $title.' ('.implode(', ', $layout[$code]).')', $advice);
            }
        }

        return ['revision' => $document->revision, 'pages' => $layout['pages'], 'issues' => $issues, 'text' => $layout['text']];
    }

    /**
     * @param  array<string, mixed>  $visible
     * @param  array<string, mixed>  $cv
     * @param  callable(string, string, string): void  $add
     */
    private function checkSections(array $visible, array $cv, ?string $variant, callable $add): void
    {
        $filled = [
            'basics' => Arr::some($visible['basics'], fn (mixed $value): bool => ! $this->blank($value)),
            'profile' => ! $this->blank($visible['summary']) || Arr::some($visible['cv']['profile'], fn (mixed $value): bool => ! $this->blank($value)),
            'experience' => $visible['experience'] !== [],
            'skills' => $visible['skills'] !== [],
            'custom_sections' => $visible['sections'] !== [],
        ];
        $empty = Arr::some($visible['sections'], fn (array $section): bool => $this->blank($section['body'] ?? ''));
        $defaults = array_column(CvSections::layout([], $variant), 'title', 'key');
        $order = [];
        foreach ($visible['cvLayout'] ?? [] as $section) {
            $key = $section['key'];
            if ($section['hidden'] || ($key === 'profile' && ($cv['profile']['hidden'] ?? false))) {
                continue;
            }
            if ($filled[$key] ?? (($visible['cv'][$key] ?? []) !== [])) {
                $order[$key] = count($order);
            } elseif ($section['title'] !== $defaults[$key]) {
                // Unused optional sections are skipped automatically unless the owner named them.
                $empty = true;
            }
        }
        if ($empty) {
            $add('empty-section', 'Empty sections', 'Fill or hide any empty custom sections and any renamed sections without content.');
        }

        [$first, $second] = $variant === 'academic' ? ['research', 'publications'] : ['profile', 'experience'];
        if (isset($order[$first], $order[$second]) && $order[$first] > $order[$second]) {
            $add('section-order', 'Review section order', $variant === 'academic'
                ? 'Academic CVs usually introduce research before publications.'
                : 'Professional CVs usually introduce the profile before work experience.');
        }
    }

    private function blank(mixed $value): bool
    {
        return ! is_string($value) || trim($value) === '';
    }

    private function invalidDate(mixed $value, string $format): bool
    {
        if ($value === null || $value === '') {
            return false;
        }

        if (! is_string($value) || str_contains($value, "\0")) {
            return true;
        }
        $date = DateTimeImmutable::createFromFormat('!'.$format, $value);

        return $date === false || $date->format($format) !== $value || (int) $date->format('Y') < 1;
    }
}
