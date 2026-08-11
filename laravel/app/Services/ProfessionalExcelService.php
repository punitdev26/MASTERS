<?php

namespace App\Services;

class ProfessionalExcelService
{
    public static function output(string $title, string $subtitle, array $headers, array $rows, array $summary = [], array $filters = []): void
    {
        echo '<?xml version="1.0" encoding="UTF-8"?><?mso-application progid="Excel.Sheet"?>';
        echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet" xmlns:x="urn:schemas-microsoft-com:office:excel">';
        echo '<Styles>';
        echo '<Style ss:ID="Default" ss:Name="Normal"><Alignment ss:Vertical="Center"/><Font ss:FontName="Aptos" ss:Size="10"/></Style>';
        echo '<Style ss:ID="Title"><Alignment ss:Vertical="Center"/><Font ss:FontName="Aptos Display" ss:Size="20" ss:Bold="1" ss:Color="#FFFFFF"/><Interior ss:Color="#092E4A" ss:Pattern="Solid"/></Style>';
        echo '<Style ss:ID="Subtitle"><Font ss:FontName="Aptos" ss:Size="10" ss:Color="#D6E5EA"/><Interior ss:Color="#092E4A" ss:Pattern="Solid"/></Style>';
        echo '<Style ss:ID="SummaryLabel"><Font ss:Bold="1" ss:Size="8" ss:Color="#087A70"/><Interior ss:Color="#EAF8F5" ss:Pattern="Solid"/></Style>';
        echo '<Style ss:ID="SummaryValue"><Font ss:Bold="1" ss:Size="12" ss:Color="#0B2D46"/><Interior ss:Color="#EAF8F5" ss:Pattern="Solid"/></Style>';
        echo '<Style ss:ID="Filter"><Font ss:Italic="1" ss:Color="#536572"/><Interior ss:Color="#F4F7F9" ss:Pattern="Solid"/></Style>';
        echo '<Style ss:ID="Header"><Alignment ss:Horizontal="Center" ss:Vertical="Center" ss:WrapText="1"/><Font ss:Bold="1" ss:Color="#FFFFFF"/><Interior ss:Color="#0B5066" ss:Pattern="Solid"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="2" ss:Color="#14B8A6"/></Borders></Style>';
        echo '<Style ss:ID="Body"><Alignment ss:Vertical="Center" ss:WrapText="1"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#DCE5E9"/></Borders></Style>';
        echo '<Style ss:ID="Alt"><Alignment ss:Vertical="Center" ss:WrapText="1"/><Interior ss:Color="#F5F9FA" ss:Pattern="Solid"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#DCE5E9"/></Borders></Style>';
        echo '<Style ss:ID="Number"><Alignment ss:Horizontal="Right" ss:Vertical="Center"/><NumberFormat ss:Format="0.000"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#DCE5E9"/></Borders></Style>';
        echo '</Styles>';
        echo '<Worksheet ss:Name="'.self::xml(mb_substr($title, 0, 31)).'"><Table>';
        foreach ($headers as $header) {
            echo '<Column ss:AutoFitWidth="0" ss:Width="'.($header['width'] ?? 90).'"/>';
        }
        $span = max(0, count($headers) - 1);
        echo '<Row ss:Height="34"><Cell ss:StyleID="Title" ss:MergeAcross="'.$span.'"><Data ss:Type="String">'.self::xml('MASTER INDIA  |  '.$title).'</Data></Cell></Row>';
        echo '<Row ss:Height="22"><Cell ss:StyleID="Subtitle" ss:MergeAcross="'.$span.'"><Data ss:Type="String">'.self::xml($subtitle.'  •  Generated '.now()->format('d M Y, h:i A')).'</Data></Cell></Row>';
        if ($summary) {
            echo '<Row ss:Height="18">';
            foreach ($summary as $label => $value) {
                echo '<Cell ss:StyleID="SummaryLabel"><Data ss:Type="String">'.self::xml(strtoupper((string) $label)).'</Data></Cell><Cell ss:StyleID="SummaryValue"><Data ss:Type="String">'.self::xml((string) $value).'</Data></Cell>';
            }
            echo '</Row>';
        }
        echo '<Row ss:Height="22"><Cell ss:StyleID="Filter" ss:MergeAcross="'.$span.'"><Data ss:Type="String">'.self::xml('FILTERS: '.($filters ? implode(' | ', $filters) : 'All records')).'</Data></Cell></Row>';
        echo '<Row ss:Height="28">';
        foreach ($headers as $header) {
            echo '<Cell ss:StyleID="Header"><Data ss:Type="String">'.self::xml($header['label']).'</Data></Cell>';
        }
        echo '</Row>';
        foreach ($rows as $index => $row) {
            echo '<Row ss:Height="32">';
            foreach ($headers as $key => $header) {
                $value = $row[$key] ?? '';
                $numeric = ($header['type'] ?? '') === 'number' && is_numeric($value);
                $style = $numeric ? 'Number' : ($index % 2 ? 'Alt' : 'Body');
                echo '<Cell ss:StyleID="'.$style.'"><Data ss:Type="'.($numeric ? 'Number' : 'String').'">'.self::xml((string) $value).'</Data></Cell>';
            }
            echo '</Row>';
        }
        echo '</Table><WorksheetOptions xmlns="urn:schemas-microsoft-com:office:excel"><FreezePanes/><FrozenNoSplit/><SplitHorizontal>5</SplitHorizontal><TopRowBottomPane>5</TopRowBottomPane><ProtectObjects>False</ProtectObjects><ProtectScenarios>False</ProtectScenarios></WorksheetOptions><AutoFilter x:Range="R5C1:R'.(5 + count($rows)).'C'.count($headers).'" xmlns="urn:schemas-microsoft-com:office:excel"/></Worksheet></Workbook>';
    }

    private static function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
