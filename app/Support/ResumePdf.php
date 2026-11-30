<?php

namespace App\Support;

use App\Models\Document;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ResumePdf
{
    public function render(Document $document, string $paper): string
    {
        return $this->renderView($this->view(['type' => $document->type] + ($document->content ?? []), $document->title), $paper);
    }

    public function renderView(View $view, string $paper): string
    {
        $options = new Options([
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
            'isFontSubsettingEnabled' => true,
        ]);
        $pdf = new Dompdf($options);
        $pdf->setPaper($paper);
        $pdf->loadHtml($view->render(), 'UTF-8');
        $pdf->render();

        return $pdf->output();
    }

    /** @param array<string, mixed> $content */
    public function view(array $content, ?string $fallbackName = null): View
    {
        $basics = array_replace(Document::EMPTY_BASICS, $content['basics'] ?? []);
        $phone = preg_replace('/[^0-9+]/', '', $basics['phone']) ?? '';
        $template = $content['template'] ?? Document::DEFAULT_TEMPLATE;
        $skills = $content['skills'] ?? [];
        $rail = [];
        if (in_array($template, ['modern-two-column', 'editorial-serif'], true)) {
            $characters = 0;
            // Keep the first-page rail bounded and let remaining skills flow with the document.
            foreach (array_slice($skills, 0, 4) as $skill) {
                $characters += mb_strlen($skill);
                if ($characters > 128) {
                    break;
                }
                $rail[] = $skill;
            }
        }

        $label = ($content['type'] ?? null) === 'cv' ? 'CV' : 'Résumé';
        $cv = $label === 'CV' ? ($content['cv'] ?? []) : [];

        return view('documents.pdf', [
            'name' => $basics['name'] ?: ($fallbackName ?? $label),
            'documentLabel' => $label,
            'template' => $template,
            'rail' => $rail,
            'basics' => $basics,
            'website' => Str::isUrl($basics['website'], ['http', 'https']) ? $basics['website'] : '',
            'phone' => $phone,
            'summary' => Document::summaryIsHidden($content['type'] ?? 'resume', $content) ? '' : ($content['summary'] ?? ''),
            'cv' => CvSections::visible($cv),
            'cvFields' => CvSections::FIELDS,
            'experience' => $content['experience'] ?? [],
            'skills' => $skills,
            'sections' => $content['custom_sections'] ?? [],
        ]);
    }
}
