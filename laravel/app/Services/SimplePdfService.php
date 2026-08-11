<?php

namespace App\Services;

class SimplePdfService
{
    public static function make(string $title, array $lines): string
    {
        $wrapped = [];
        foreach ($lines as $line) {
            $parts = $line === '' ? [''] : explode("\n", wordwrap((string) $line, 92, "\n", true));
            array_push($wrapped, ...$parts);
        }
        $pages = array_chunk($wrapped ?: ['No records found.'], 42);
        $pageCount = count($pages);
        $fontObject = 3 + ($pageCount * 2);
        $objects = [];
        $kids = [];
        foreach ($pages as $index => $pageLines) {
            $pageObject = 3 + ($index * 2);
            $contentObject = $pageObject + 1;
            $kids[] = $pageObject.' 0 R';
            $stream = self::pageStream($title, $pageLines, $index + 1, $pageCount);
            $objects[$pageObject] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 '.$fontObject.' 0 R >> >> /Contents '.$contentObject.' 0 R >>';
            $objects[$contentObject] = "<< /Length ".strlen($stream)." >>\nstream\n{$stream}\nendstream";
        }
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.$pageCount.' >>';
        $objects[$fontObject] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $number => $object) {
            $offsets[$number] = strlen($pdf);
            $pdf .= $number." 0 obj\n{$object}\nendobj\n";
        }
        $xref = strlen($pdf);
        $size = $fontObject + 1;
        $pdf .= "xref\n0 {$size}\n0000000000 65535 f \n";
        for ($number = 1; $number < $size; $number++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$number]);
        }
        $pdf .= "trailer\n<< /Size {$size} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
        return $pdf;
    }

    private static function pageStream(string $title, array $lines, int $page, int $pageCount): string
    {
        $stream = "BT\n/F1 16 Tf 1 0 0 1 42 800 Tm (".self::escape($title).") Tj\n";
        $stream .= "/F1 8 Tf 1 0 0 1 455 800 Tm (Page {$page} of {$pageCount}) Tj\n";
        $stream .= "/F1 9 Tf\n";
        $y = 774;
        foreach ($lines as $line) {
            $stream .= "1 0 0 1 42 {$y} Tm (".self::escape($line).") Tj\n";
            $y -= 17;
        }
        return $stream."ET";
    }

    private static function escape(string $text): string
    {
        $encoded = mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $encoded);
    }
}
