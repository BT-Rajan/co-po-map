<?php
declare(strict_types=1);

/**
 * Minimal dependency-free PDF writer: A4 pages, Helvetica text, filled and stroked
 * rectangles, and lines. Coordinates are in points, measured from the TOP-left of the page.
 */
final class MiniPdf
{
    public const PAGE_W = 595.28;   // A4 width in points
    public const PAGE_H = 841.89;   // A4 height in points

    /** @var string[] content stream for each page */
    private array $pages = [];

    public function newPage(): void
    {
        $this->pages[] = '';
    }

    public function pageCount(): int
    {
        return count($this->pages);
    }

    private function add(string $op): void
    {
        $i = count($this->pages) - 1;
        $this->pages[$i] .= $op . "\n";
    }

    /** Converts UTF-8 to WinAnsi bytes and escapes PDF string delimiters. */
    private static function encode(string $s): string
    {
        $bytes = mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $bytes);
    }

    /** Rough text width in points. Helvetica averages about half an em per character. */
    public static function width(string $s, float $size, bool $bold = false): float
    {
        return mb_strlen($s, 'UTF-8') * $size * ($bold ? 0.56 : 0.5);
    }

    /**
     * Draws one line of text. $y is the top of the text box.
     * $align is 'L', 'C' or 'R'; for 'C' and 'R' pass the box width in $boxW.
     */
    public function text(
        float $x,
        float $y,
        float $size,
        string $s,
        bool $bold = false,
        string $align = 'L',
        float $boxW = 0.0,
        array $rgb = [0.0, 0.0, 0.0]
    ): void {
        $w = self::width($s, $size, $bold);
        if ($align === 'C') {
            $x += ($boxW - $w) / 2;
        } elseif ($align === 'R') {
            $x += $boxW - $w;
        }
        $baseline = self::PAGE_H - $y - $size;
        $font = $bold ? 'F2' : 'F1';
        $this->add(sprintf(
            '%.3F %.3F %.3F rg BT /%s %.2F Tf %.2F %.2F Td (%s) Tj ET 0 0 0 rg',
            $rgb[0], $rgb[1], $rgb[2], $font, $size, $x, $baseline, self::encode($s)
        ));
    }

    /** Draws a rectangle. $fill and $stroke are RGB arrays (0-1) or null. */
    public function rect(
        float $x,
        float $y,
        float $w,
        float $h,
        ?array $fill = null,
        ?array $stroke = null,
        float $lineWidth = 0.5
    ): void {
        $bottom = self::PAGE_H - $y - $h;
        if ($fill !== null) {
            $this->add(sprintf('%.3F %.3F %.3F rg', $fill[0], $fill[1], $fill[2]));
        }
        if ($stroke !== null) {
            $this->add(sprintf('%.3F %.3F %.3F RG %.2F w', $stroke[0], $stroke[1], $stroke[2], $lineWidth));
        }
        $op = ($fill !== null && $stroke !== null) ? 'B' : (($fill !== null) ? 'f' : 'S');
        $this->add(sprintf('%.2F %.2F %.2F %.2F re %s', $x, $bottom, $w, $h, $op));
        $this->add('0 0 0 rg 0 0 0 RG');
    }

    public function line(float $x1, float $y1, float $x2, float $y2, array $rgb = [0.75, 0.78, 0.85], float $lineWidth = 0.5): void
    {
        $this->add(sprintf(
            '%.3F %.3F %.3F RG %.2F w %.2F %.2F m %.2F %.2F l S 0 0 0 RG',
            $rgb[0], $rgb[1], $rgb[2], $lineWidth, $x1, self::PAGE_H - $y1, $x2, self::PAGE_H - $y2
        ));
    }

    /** Splits text into lines that fit $maxWidth. Words longer than the width are not broken. */
    public static function wrapLines(string $s, float $maxWidth, float $size, bool $bold = false): array
    {
        $words = preg_split('/\s+/u', trim($s), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $lines = [];
        $current = '';
        foreach ($words as $word) {
            $candidate = $current === '' ? $word : $current . ' ' . $word;
            if ($current === '' || self::width($candidate, $size, $bold) <= $maxWidth) {
                $current = $candidate;
            } else {
                $lines[] = $current;
                $current = $word;
            }
        }
        if ($current !== '') {
            $lines[] = $current;
        }
        return $lines ?: [''];
    }

    /** Builds the complete PDF file as a string. */
    public function output(): string
    {
        $n = count($this->pages);
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';

        $kids = [];
        for ($i = 0; $i < $n; $i++) {
            $kids[] = (5 + 2 * $i) . ' 0 R';
        }
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $n . ' >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

        foreach ($this->pages as $i => $content) {
            $pageNo = 5 + 2 * $i;
            $contentNo = $pageNo + 1;
            $objects[$pageNo] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] '
                . '/Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>',
                self::PAGE_W,
                self::PAGE_H,
                $contentNo
            );
            $objects[$contentNo] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . 'endstream';
        }

        ksort($objects);
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $num => $body) {
            $offsets[$num] = strlen($pdf);
            $pdf .= $num . " 0 obj\n" . $body . "\nendobj\n";
        }

        $count = max(array_keys($objects)) + 1;
        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 " . $count . "\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size " . $count . " /Root 1 0 R >>\nstartxref\n" . $xrefOffset . "\n%%EOF\n";
        return $pdf;
    }
}
