<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Print {{ $label->name }}</title>
    <style>
        @page {
            size: {{ $label->width_mm }}mm {{ $label->height_mm }}mm;
            margin: 0;
        }

        * { box-sizing: border-box; }
        html, body {
            width: {{ $label->width_mm }}mm;
            height: {{ $label->height_mm }}mm;
            margin: 0;
            padding: 0;
            overflow: hidden;
            background: {{ $label->background_color }};
        }

        .print-label {
            position: relative;
            width: {{ $label->width_mm }}mm;
            height: {{ $label->height_mm }}mm;
            overflow: hidden;
            border-width: {{ $label->border_style === 'none' ? 0 : $label->border_width }}px;
            border-style: {{ $label->border_style }};
            border-color: {{ $label->border_color }};
            background: {{ $label->background_color }};
            color: #172033;
            font-family: Arial, Helvetica, sans-serif;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .print-attribute {
            position: absolute;
            display: block;
            overflow: visible;
            margin: 0;
            padding: 0;
            color: #172033;
            line-height: 1.12;
            white-space: normal;
            overflow-wrap: anywhere;
        }

        .print-attribute.barcode {
            min-height: 8mm;
            background: repeating-linear-gradient(90deg, #000 0, #000 0.4mm, transparent 0.4mm, transparent 0.8mm, #000 0.8mm, #000 1mm, transparent 1mm, transparent 1.5mm);
        }
    </style>
</head>
<body>
    <div class="print-label" aria-label="{{ $label->name }}">
        @foreach($label->elements as $element)
            @php
                $displayText = isset($element['attribute_name'], $element['value'])
                    ? ($element['value'] !== '' ? trim($element['attribute_name'].' '.$element['value']) : $element['attribute_name'])
                    : ($element['text'] ?? '');
            @endphp
            <div
                class="print-attribute {{ ($element['type'] ?? '') === 'barcode' ? 'barcode' : '' }}"
                style="
                    left:{{ $element['x'] ?? 0 }}%;
                    top:{{ $element['y'] ?? 0 }}%;
                    width:{{ $element['width'] ?? 50 }}%;
                    font-size:{{ $element['font_size'] ?? 14 }}px;
                    font-weight:{{ $element['font_weight'] ?? 600 }};
                    text-align:{{ $element['text_align'] ?? 'left' }};
                "
            >{{ ($element['type'] ?? '') === 'barcode' ? '' : $displayText }}</div>
        @endforeach
    </div>
    <script>
        window.addEventListener('load', () => window.setTimeout(() => window.print(), 150));
    </script>
</body>
</html>
