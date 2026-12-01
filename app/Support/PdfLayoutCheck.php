<?php

namespace App\Support;

use Dompdf\Canvas;
use Dompdf\FontMetrics;
use Dompdf\Frame;
use Dompdf\FrameDecorator\Text;

class PdfLayoutCheck
{
    /** @var array<int, list<array{text: string, heading: int, y: float, bottom: float}>> */
    private array $frames = [];

    /** @var array<int, true> */
    private array $overflow = [];

    /** @var array<int, true> */
    private array $small = [];

    public function record(Frame $frame, Canvas $canvas, FontMetrics $fonts): void
    {
        if (! $frame instanceof Text || trim($text = $frame->get_text()) === '') {
            return;
        }

        $style = $frame->get_style();
        if (in_array($style->visibility, ['hidden', 'collapse'], true)) {
            return;
        }
        $position = $frame->get_position();
        $containingBlock = $frame->get_containing_block();
        if (! is_array($position) || ! is_array($containingBlock)) {
            return;
        }
        [$x, $y] = $position;
        $x += (float) $style->length_in_pt([$style->margin_left, $style->padding_left, $style->border_left_width], $containingBlock['w']);
        $width = $fonts->getTextWidth($text, $style->font_family, $style->font_size, $frame->get_text_spacing() + $style->word_spacing, $style->letter_spacing);
        $bottom = $y + $fonts->getFontHeight($style->font_family, $style->font_size);
        $page = (int) $canvas->get_page_number();

        // Dompdf uses points. Tolerate fractional positioning at the physical paper edge.
        if ($x < -1 || $y < -1 || $x + $width > $canvas->get_width() + 1 || $bottom > $canvas->get_height() + 1) {
            $this->overflow[$page] = true;
        }
        if ($style->font_size < 9) {
            $this->small[$page] = true;
        }

        $heading = 0;
        for ($node = $frame->get_node()->parentNode; $node !== null; $node = $node->parentNode) {
            if (in_array($node->nodeName, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true)) {
                $heading = (int) substr($node->nodeName, 1);
                break;
            }
        }
        $this->frames[$page][] = ['text' => trim($text), 'heading' => $heading, 'y' => $y, 'bottom' => $bottom];
    }

    /** @return array{pages: int, text: list<string>, blank: list<int>, orphaned: list<int>, spacing: list<int>, clipped: list<int>, small: list<int>} */
    public function result(int $count): array
    {
        $blank = $orphaned = $spacing = $text = [];
        for ($page = 1; $page <= $count; $page++) {
            $frames = $this->frames[$page] ?? [];
            $text[] = $this->pageText($frames);
            if ($frames === []) {
                $blank[] = $page;

                continue;
            }

            usort($frames, static fn (array $a, array $b): int => $a['y'] <=> $b['y']);
            $nextPage = $this->frames[$page + 1] ?? [];
            usort($nextPage, static fn (array $a, array $b): int => $a['y'] <=> $b['y']);
            $last = $frames[array_key_last($frames)]['heading'];
            $next = $nextPage[0]['heading'] ?? null;
            if ($last >= 2 && $next !== null && ($next === 0 || $next > $last)) {
                $orphaned[] = $page;
            }

            $bottom = $frames[0]['bottom'];
            foreach ($frames as $frame) {
                if ($frame['y'] - $bottom >= 144) {
                    $spacing[] = $page;
                    break;
                }
                $bottom = max($bottom, $frame['bottom']);
            }
        }

        return [
            'pages' => $count, 'text' => $text, 'blank' => $blank,
            'orphaned' => $orphaned, 'spacing' => $spacing,
            'clipped' => array_keys($this->overflow), 'small' => array_keys($this->small),
        ];
    }

    /** @param list<array{text: string, heading: int, y: float, bottom: float}> $frames */
    private function pageText(array $frames): string
    {
        $text = '';
        $lastY = null;
        foreach ($frames as $frame) {
            if ($lastY !== null) {
                $text .= abs($lastY - $frame['y']) < 2 ? ' ' : "\n";
            }
            $text .= $frame['text'];
            $lastY = $frame['y'];
        }

        return $text;
    }
}
