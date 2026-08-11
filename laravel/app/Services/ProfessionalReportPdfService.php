<?php

namespace App\Services;

class ProfessionalReportPdfService
{
    private const PAGE_WIDTH = 842;

    private const PAGE_HEIGHT = 595;

    private const MARGIN = 28;

    public static function table(string $title, string $subtitle, array $columns, array $rows, array $summary = [], array $filters = []): string
    {
        $pages = array_chunk($rows ?: [[]], 8);
        $pageCount = count($pages);
        $objects = [];
        $kids = [];
        $fontRegular = 3 + ($pageCount * 2);
        $fontBold = $fontRegular + 1;

        foreach ($pages as $index => $pageRows) {
            $pageObject = 3 + ($index * 2);
            $contentObject = $pageObject + 1;
            $kids[] = $pageObject.' 0 R';
            $stream = self::tablePage($title, $subtitle, $columns, $pageRows, $summary, $filters, $index + 1, $pageCount, count($rows));
            $objects[$pageObject] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 842 595] /Resources << /Font << /F1 '.$fontRegular.' 0 R /F2 '.$fontBold.' 0 R >> >> /Contents '.$contentObject.' 0 R >>';
            $objects[$contentObject] = '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream";
        }

        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.$pageCount.' >>';
        $objects[$fontRegular] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        $objects[$fontBold] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>';

        return self::document($objects, $fontBold + 1);
    }

    public static function receipt(string $title, string $reference, array $sections): string
    {
        $fontRegular = 5;
        $fontBold = 6;
        $content = self::receiptPage($title, $reference, $sections);
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 5 0 R /F2 6 0 R >> >> /Contents 4 0 R >>',
            4 => '<< /Length '.strlen($content)." >>\nstream\n{$content}\nendstream",
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            6 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>',
        ];

        return self::document($objects, 7);
    }

    public static function weighbridgeReceipt(array $data): string
    {
        $fontRegular = 5;
        $fontBold = 6;
        $content = self::weighbridgeReceiptPage($data);
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 5 0 R /F2 6 0 R >> >> /Contents 4 0 R >>',
            4 => '<< /Length '.strlen($content)." >>\nstream\n{$content}\nendstream",
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            6 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>',
        ];

        return self::document($objects, 7);
    }

    private static function tablePage(string $title, string $subtitle, array $columns, array $rows, array $summary, array $filters, int $page, int $pageCount, int $recordCount): string
    {
        $s = self::fill(0.035, 0.18, 0.29).self::rect(0, 513, self::PAGE_WIDTH, 82, true);
        $s .= self::fill(0.08, 0.75, 0.69).self::rect(0, 509, self::PAGE_WIDTH, 4, true);
        $s .= self::text('MASTER INDIA', 30, 563, 9, true, [0.48, 0.91, 0.87]);
        $s .= self::text($title, 30, 535, 20, true, [1, 1, 1]);
        $s .= self::text($subtitle, 500, 538, 9, false, [0.75, 0.84, 0.88]);
        $s .= self::text('Generated '.now()->format('d M Y, h:i A'), 500, 523, 8, false, [0.75, 0.84, 0.88]);

        $summary = $summary ?: ['Records' => $recordCount];
        $cardWidth = min(142, (self::PAGE_WIDTH - 56 - (count($summary) - 1) * 10) / max(1, count($summary)));
        $x = self::MARGIN;
        foreach ($summary as $label => $value) {
            $s .= self::fill(0.94, 0.98, 0.97).self::rect($x, 466, $cardWidth, 31, true);
            $s .= self::text(strtoupper((string) $label), $x + 9, 484, 6.5, true, [0.08, 0.47, 0.44]);
            $s .= self::text((string) $value, $x + 9, 472, 10, true, [0.04, 0.16, 0.27]);
            $x += $cardWidth + 10;
        }

        $filterText = $filters ? 'FILTERS  '.implode('  |  ', $filters) : 'FILTERS  All records';
        $s .= self::text(self::truncate($filterText, 145), self::MARGIN, 450, 7, false, [0.35, 0.43, 0.50]);

        $tableX = self::MARGIN;
        $tableY = 418;
        $tableWidth = array_sum(array_column($columns, 'width'));
        $s .= self::fill(0.04, 0.31, 0.40).self::rect($tableX, $tableY, $tableWidth, 24, true);
        $x = $tableX;
        foreach ($columns as $column) {
            $s .= self::text(strtoupper($column['label']), $x + 5, $tableY + 9, 6.2, true, [1, 1, 1]);
            $x += $column['width'];
        }

        $y = $tableY - 45;
        if ($recordCount === 0) {
            $s .= self::text('No records match the selected filters.', $tableX + 12, $y + 20, 10, false, [0.35, 0.43, 0.50]);
        } else {
            foreach ($rows as $rowIndex => $row) {
                $s .= self::fill(...($rowIndex % 2 ? [0.965, 0.98, 0.985] : [1, 1, 1])).self::rect($tableX, $y, $tableWidth, 45, true);
                $s .= self::stroke(0.84, 0.88, 0.90).self::line($tableX, $y, $tableX + $tableWidth, $y);
                $x = $tableX;
                foreach ($columns as $key => $column) {
                    $lines = self::wrap((string) ($row[$key] ?? '-'), $column['width'] - 10, 6.8, 3);
                    foreach ($lines as $lineIndex => $line) {
                        $color = $key === 'movement' ? self::movementColor((string) ($row[$key] ?? '')) : [0.08, 0.16, 0.24];
                        $s .= self::text($line, $x + 5, $y + 31 - ($lineIndex * 10), 6.8, $lineIndex === 0 && in_array($key, ['date', 'material', 'product', 'quantity'], true), $color);
                    }
                    $x += $column['width'];
                }
                $y -= 45;
            }
        }

        $s .= self::stroke(0.82, 0.87, 0.89).self::line(self::MARGIN, 35, self::PAGE_WIDTH - self::MARGIN, 35);
        $s .= self::text('Master India Inventory System  |  Confidential operational report', self::MARGIN, 20, 7, false, [0.40, 0.47, 0.52]);
        $s .= self::text('Page '.$page.' of '.$pageCount, 748, 20, 7, true, [0.04, 0.31, 0.40]);

        return $s;
    }

    private static function receiptPage(string $title, string $reference, array $sections): string
    {
        $s = self::fill(0.035, 0.18, 0.29).self::rect(0, 720, 595, 122, true);
        $s .= self::fill(0.08, 0.75, 0.69).self::rect(0, 714, 595, 6, true);
        $s .= self::text('MASTER INDIA', 42, 807, 10, true, [0.48, 0.91, 0.87]);
        $s .= self::text($title, 42, 772, 23, true, [1, 1, 1]);
        $s .= self::text('REFERENCE', 420, 802, 7, true, [0.68, 0.79, 0.84]);
        $s .= self::text($reference, 420, 780, 12, true, [1, 1, 1]);
        $s .= self::text('Generated '.now()->format('d M Y, h:i A'), 42, 742, 8, false, [0.75, 0.84, 0.88]);

        $y = 675;
        foreach ($sections as $heading => $fields) {
            $s .= self::text(strtoupper($heading), 42, $y, 8, true, [0.04, 0.48, 0.45]);
            $s .= self::stroke(0.08, 0.75, 0.69).self::line(42, $y - 8, 553, $y - 8);
            $y -= 32;
            $column = 0;
            foreach ($fields as $label => $value) {
                $x = $column % 2 === 0 ? 42 : 305;
                if ($column > 0 && $column % 2 === 0) {
                    $y -= 48;
                }
                $s .= self::text(strtoupper((string) $label), $x, $y, 6.5, true, [0.43, 0.49, 0.55]);
                foreach (self::wrap((string) ($value ?: '-'), 235, 9.5, 2) as $i => $line) {
                    $s .= self::text($line, $x, $y - 16 - ($i * 12), 9.5, $i === 0, [0.05, 0.16, 0.26]);
                }
                $column++;
            }
            $y -= 66;
        }
        $s .= self::fill(0.94, 0.98, 0.97).self::rect(42, 52, 511, 42, true);
        $s .= self::text('SYSTEM GENERATED DOCUMENT', 56, 77, 7, true, [0.04, 0.48, 0.45]);
        $s .= self::text('This report was generated from the Master India Inventory System.', 56, 63, 8, false, [0.30, 0.39, 0.45]);

        return $s;
    }

    private static function weighbridgeReceiptPage(array $data): string
    {
        $s = self::fill(0.035, 0.18, 0.29).self::rect(0, 720, 595, 122, true);
        $s .= self::fill(0.08, 0.75, 0.69).self::rect(0, 714, 595, 6, true);
        $s .= self::text('MASTER INDIA', 42, 807, 10, true, [0.48, 0.91, 0.87]);
        $s .= self::text('WEIGHBRIDGE RECEIPT', 42, 773, 23, true, [1, 1, 1]);
        $s .= self::text('Verified vehicle weight transaction', 42, 751, 9, false, [0.75, 0.84, 0.88]);
        $s .= self::text('RECEIPT NUMBER', 390, 804, 7, true, [0.68, 0.79, 0.84]);
        $s .= self::text((string) $data['receipt_number'], 390, 781, 13, true, [1, 1, 1]);
        $s .= self::text('Generated '.now()->format('d M Y, h:i A'), 390, 755, 7.5, false, [0.75, 0.84, 0.88]);

        $s .= self::fill(0.94, 0.98, 0.97).self::rect(42, 650, 511, 45, true);
        $s .= self::text('VEHICLE', 56, 678, 7, true, [0.04, 0.48, 0.45]);
        $s .= self::text((string) $data['truck_number'], 122, 674, 16, true, [0.04, 0.16, 0.27]);
        $s .= self::text('STATUS', 430, 680, 6.5, true, [0.40, 0.48, 0.54]);
        $s .= self::text(strtoupper((string) $data['status']), 430, 662, 10, true, [0.02, 0.48, 0.37]);

        $s .= self::text('WEIGHT SUMMARY', 42, 625, 8, true, [0.04, 0.48, 0.45]);
        $weightCards = [
            ['GROSS WEIGHT', $data['gross_weight'], 42, [0.95, 0.97, 0.98], [0.16, 0.29, 0.39]],
            ['TARE WEIGHT', $data['tare_weight'], 216, [1.00, 0.97, 0.90], [0.55, 0.36, 0.08]],
            ['NET WEIGHT', $data['net_weight'], 390, [0.89, 0.98, 0.95], [0.02, 0.43, 0.34]],
        ];
        foreach ($weightCards as [$label, $value, $x, $fill, $color]) {
            $s .= self::fill(...$fill).self::rect($x, 548, 163, 62, true);
            $s .= self::text($label, $x + 13, 588, 7, true, $color);
            $s .= self::text((string) $value, $x + 13, 563, 15, true, $color);
        }

        $s .= self::text('ENTRY DETAILS', 42, 520, 8, true, [0.04, 0.48, 0.45]);
        $s .= self::text('PARTY AND MATERIAL', 308, 520, 8, true, [0.04, 0.48, 0.45]);
        $s .= self::stroke(0.08, 0.75, 0.69).self::line(42, 511, 287, 511);
        $s .= self::stroke(0.08, 0.75, 0.69).self::line(308, 511, 553, 511);
        $leftFields = [
            ['Weighbridge', $data['weighbridge']], ['Area', $data['area']],
            ['Entry time', $data['entry_time']], ['Exit time', $data['exit_time']],
        ];
        $rightFields = [
            ['Party', $data['party']], ['Material', $data['material']],
            ['Driver', $data['driver']], ['Phone', $data['phone']],
        ];
        foreach ([[$leftFields, 42], [$rightFields, 308]] as [$fields, $x]) {
            $y = 488;
            foreach ($fields as [$label, $value]) {
                $s .= self::text(strtoupper($label), $x, $y, 6.5, true, [0.44, 0.51, 0.57]);
                $s .= self::text(self::truncate((string) $value, 38), $x, $y - 15, 9.5, true, [0.05, 0.16, 0.26]);
                $y -= 45;
            }
        }

        $s .= self::text('REMARKS', 42, 314, 8, true, [0.04, 0.48, 0.45]);
        $s .= self::fill(0.97, 0.98, 0.985).self::rect(42, 235, 511, 62, true);
        foreach (self::wrap((string) $data['remarks'], 485, 9.5, 3) as $index => $line) {
            $s .= self::text($line, 56, 275 - ($index * 14), 9.5, $index === 0, [0.17, 0.27, 0.36]);
        }

        $s .= self::fill(0.94, 0.98, 0.97).self::rect(42, 166, 511, 42, true);
        $s .= self::text('SYSTEM VERIFIED', 56, 191, 7, true, [0.04, 0.48, 0.45]);
        $s .= self::text('This receipt is generated from the recorded weighbridge entry and exit data.', 56, 177, 8, false, [0.30, 0.39, 0.45]);

        $s .= self::stroke(0.82, 0.87, 0.89).self::line(42, 65, 553, 65);
        $s .= self::text('Master India Inventory System  |  Weighbridge Control', 42, 46, 7.5, false, [0.40, 0.47, 0.52]);
        $s .= self::text('Page 1 of 1', 495, 46, 7.5, true, [0.04, 0.31, 0.40]);

        return $s;
    }

    private static function document(array $objects, int $size): string
    {
        ksort($objects);
        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $number => $object) {
            $offsets[$number] = strlen($pdf);
            $pdf .= $number." 0 obj\n{$object}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 {$size}\n0000000000 65535 f \n";
        for ($number = 1; $number < $size; $number++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$number]);
        }

        return $pdf."trailer\n<< /Size {$size} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
    }

    private static function text(string $text, float $x, float $y, float $size, bool $bold = false, array $color = [0, 0, 0]): string
    {
        return sprintf("BT %.3F %.3F %.3F rg /%s %.2F Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET\n", $color[0], $color[1], $color[2], $bold ? 'F2' : 'F1', $size, $x, $y, self::escape($text));
    }

    private static function fill(float $r, float $g, float $b): string
    {
        return sprintf("%.3F %.3F %.3F rg\n", $r, $g, $b);
    }

    private static function stroke(float $r, float $g, float $b): string
    {
        return sprintf("%.3F %.3F %.3F RG\n", $r, $g, $b);
    }

    private static function rect(float $x, float $y, float $w, float $h, bool $fill): string
    {
        return sprintf("%.2F %.2F %.2F %.2F re %s\n", $x, $y, $w, $h, $fill ? 'f' : 'S');
    }

    private static function line(float $x1, float $y1, float $x2, float $y2): string
    {
        return sprintf("%.2F %.2F m %.2F %.2F l S\n", $x1, $y1, $x2, $y2);
    }

    private static function wrap(string $text, float $width, float $fontSize, int $maxLines): array
    {
        $maxChars = max(5, (int) floor($width / ($fontSize * 0.52)));
        $parts = explode("\n", wordwrap($text ?: '-', $maxChars, "\n", true));
        if (count($parts) > $maxLines) {
            $parts = array_slice($parts, 0, $maxLines);
            $parts[$maxLines - 1] = self::truncate($parts[$maxLines - 1], max(3, $maxChars - 2)).'...';
        }

        return $parts;
    }

    private static function truncate(string $text, int $length): string
    {
        return mb_strlen($text) <= $length ? $text : mb_substr($text, 0, $length - 3).'...';
    }

    private static function movementColor(string $movement): array
    {
        return in_array(strtolower($movement), ['outward', 'used', 'dispatch'], true) ? [0.74, 0.16, 0.12] : [0.02, 0.48, 0.37];
    }

    private static function escape(string $text): string
    {
        $encoded = mb_convert_encoding(str_replace(['•', '·'], '-', $text), 'Windows-1252', 'UTF-8');

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $encoded);
    }
}
