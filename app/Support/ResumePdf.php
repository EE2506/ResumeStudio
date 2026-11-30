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
        return $this->renderView($this->view($document->content ?? [], $document->title), $paper);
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
    public function view(array $content, string $fallbackName = 'Résumé'): View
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

        return view('documents.pdf', [
            'name' => $basics['name'] ?: $fallbackName,
            'template' => $template,
            'rail' => $rail,
            'basics' => $basics,
            'website' => Str::isUrl($basics['website'], ['http', 'https']) ? $basics['website'] : '',
            'phone' => $phone,
            'summary' => $content['summary'] ?? '',
            'experience' => $content['experience'] ?? [],
            'skills' => $skills,
            'sections' => $content['custom_sections'] ?? [],
        ]);
    }
}
