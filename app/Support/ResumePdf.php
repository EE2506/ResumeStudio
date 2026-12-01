<?php

namespace App\Support;

use App\Models\Document;
use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use Dompdf\Options;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ResumePdf
{
    public function render(Document $document, string $paper): string
    {
        return $this->renderView($this->view(['type' => $document->type, 'cv_variant' => $document->resolvedCvVariant()] + ($document->content ?? []), $document->title), $paper);
    }

    public function renderView(View $view, string $paper): string
    {
        return $this->renderDocument($view, $paper)->output();
    }

    /** @return array{pages: int, text: list<string>, blank: list<int>, orphaned: list<int>, spacing: list<int>, clipped: list<int>, small: list<int>} */
    public function inspectView(View $view, string $paper): array
    {
        $check = new PdfLayoutCheck;
        $pdf = $this->renderDocument($view, $paper, $check);

        return $check->result((int) $pdf->getCanvas()->get_page_count());
    }

    private function renderDocument(View $view, string $paper, ?PdfLayoutCheck $check = null): Dompdf
    {
        $options = new Options([
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
            'isFontSubsettingEnabled' => true,
        ]);
        $pdf = new Dompdf($options);
        if ($check !== null) {
            $pdf->setCallbacks([['event' => 'begin_frame', 'f' => $check->record(...)]]);
        }
        $pdf->setPaper($paper);
        $pdf->loadHtml($view->render(), 'UTF-8');
        $pdf->render();
        if ($view->getData()['pageNumbers'] ?? false) {
            $pdf->getCanvas()->page_script(static function (int $page, int $total, Canvas $canvas, FontMetrics $fontMetrics): void {
                if ($page < 2) {
                    return;
                }
                $label = "Page {$page} of {$total}";
                $font = $fontMetrics->getFont('DejaVu Sans');
                $canvas->text($canvas->get_width() - 42 - $canvas->get_text_width($label, $font, 8), $canvas->get_height() - 24, $label, $font, 8, [0.27, 0.34, 0.33]);
            });
        }

        return $pdf;
    }

    /** @param array<string, mixed> $content */
    public function view(array $content, ?string $fallbackName = null): View
    {
        $cv = $content['cv'] ?? [];
        $label = ($content['type'] ?? null) === 'cv' ? 'CV' : 'Résumé';
        $visible = static fn (string $key): array => CvSections::isHidden($cv, $key) ? [] : array_values(array_filter(
            $content[$key] ?? [],
            static fn (array $entry): bool => ! ($entry['hidden'] ?? false),
        ));
        if (CvSections::isHidden($cv, 'basics')) {
            unset($content['basics']);
        }
        $basics = Document::contactDetails($content['basics'] ?? []);
        $phone = preg_replace('/[^0-9+]/', '', $basics['phone']) ?? '';
        $template = Document::resolveTemplate($content['type'] ?? 'resume', $content['cv_variant'] ?? null, $content['template'] ?? null);
        $skills = CvSections::isHidden($cv, 'skills') ? [] : ($content['skills'] ?? []);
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
            'name' => $basics['name'] ?: (CvSections::isHidden($cv, 'basics') ? $label : ($fallbackName ?? $label)),
            'documentLabel' => $label,
            'pageNumbers' => $label === 'CV' && ($content['page_numbers'] ?? false),
            'template' => $template,
            'rail' => $rail,
            'basics' => $basics,
            'websites' => array_filter($basics['websites'], static fn (string $website): bool => Str::isUrl($website, ['http', 'https'])),
            'phone' => $phone,
            'summary' => Document::summaryIsHidden($content['type'] ?? 'resume', $content) ? '' : ($content['summary'] ?? ''),
            'cv' => CvSections::visible($label === 'CV' ? $cv : []),
            'cvFields' => CvSections::fields(),
            'cvLayout' => $label === 'CV' ? CvSections::layout($cv, $content['cv_variant'] ?? null) : null,
            'sortCvEntries' => isset($cv['layout']),
            'experience' => $visible('experience'),
            'skills' => $skills,
            'sections' => $visible('custom_sections'),
        ]);
    }
}
