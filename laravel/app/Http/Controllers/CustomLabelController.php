<?php

namespace App\Http\Controllers;

use App\Models\BabyCoilProductParameter;
use App\Models\CustomLabel;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CustomLabelController extends Controller
{
    private const SIZES = [
        '100x100' => [100, 100],
        '100x150' => [100, 150],
        '75x75' => [75, 75],
        '50x50' => [50, 50],
        '75x50' => [75, 50],
    ];

    public function index()
    {
        $labels = CustomLabel::with('creator')->latest()->paginate(12);
        $productParameters = BabyCoilProductParameter::query()
            ->orderBy('name')
            ->pluck('name')
            ->filter()
            ->unique(fn ($name) => mb_strtolower(trim($name)))
            ->values();

        return view('custom-labels.index', ['labels' => $labels, 'sizes' => self::SIZES, 'productParameters' => $productParameters]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $label = CustomLabel::create($data + ['created_by' => $request->user()->id]);
        AuditService::record('created', $label, ['name' => $label->name]);

        return redirect()->route('custom-labels.index')->with('success', 'Custom label saved successfully.');
    }

    public function update(Request $request, CustomLabel $customLabel)
    {
        $data = $this->validated($request, $customLabel->id);
        $customLabel->update($data);
        AuditService::record('updated', $customLabel, ['name' => $customLabel->name]);

        return redirect()->route('custom-labels.index')->with('success', 'Custom label updated successfully.');
    }

    public function printLabel(CustomLabel $customLabel)
    {
        return view('custom-labels.print', ['label' => $customLabel]);
    }

    public function destroy(CustomLabel $customLabel)
    {
        $name = $customLabel->name;
        $customLabel->delete();
        AuditService::record('deleted', $customLabel, ['name' => $name]);

        return back()->with('success', 'Custom label deleted.');
    }

    private function validated(Request $request, ?int $id = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100', Rule::unique('custom_labels')->ignore($id)],
            'label_size' => ['required', Rule::in(array_keys(self::SIZES))],
            'border_style' => ['required', Rule::in(['none', 'solid', 'dashed', 'dotted', 'double'])],
            'border_width' => ['required', 'integer', 'between:0,6'],
            'border_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'background_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'elements' => ['required', 'json'],
        ]);

        $elements = json_decode($data['elements'], true);
        if (! is_array($elements) || count($elements) < 1 || count($elements) > 30) {
            throw ValidationException::withMessages(['elements' => 'Add between 1 and 30 label attributes.']);
        }

        $allowedTypes = ['custom_text', 'product_name', 'batch_number', 'serial_number', 'weight', 'variant', 'material', 'production_line', 'date', 'barcode'];
        $defaultNames = [
            'custom_text' => 'Label',
            'product_name' => 'Product',
            'batch_number' => 'Batch No.',
            'serial_number' => 'Sr. No.',
            'weight' => 'Net Weight',
            'variant' => 'Variant',
            'material' => 'Material',
            'production_line' => 'Production Line',
            'date' => 'Date',
            'barcode' => 'Barcode',
        ];
        $cleanElements = [];
        foreach ($elements as $element) {
            if (! is_array($element)) {
                throw ValidationException::withMessages(['elements' => 'One or more label attributes are invalid.']);
            }
            $elementType = (string) ($element['type'] ?? '');
            $isProductParameter = preg_match('/^product_parameter_[a-z0-9_]{1,60}$/', $elementType) === 1;
            if (! in_array($elementType, $allowedTypes, true) && ! $isProductParameter) {
                throw ValidationException::withMessages(['elements' => 'One or more label attributes are invalid.']);
            }
            $elementWidth = min(100, max(10, (float) ($element['width'] ?? 50)));
            $fontWeight = (int) ($element['font_weight'] ?? 600);
            $hasStructuredValue = array_key_exists('attribute_name', $element) || array_key_exists('value', $element);
            $attributeName = substr(trim((string) ($element['attribute_name'] ?? ($defaultNames[$elementType] ?? 'Parameter'))), 0, 50);
            $attributeValue = substr(trim((string) ($element['value'] ?? $element['text'] ?? '')), 0, 120);
            if ($attributeName === '' || ($attributeValue === '' && ! $isProductParameter)) {
                throw ValidationException::withMessages(['elements' => 'Every label attribute needs both a name and a value.']);
            }
            $displayText = $isProductParameter && $attributeValue === ''
                ? $attributeName
                : ($hasStructuredValue
                ? substr(trim($attributeName.' '.$attributeValue), 0, 180)
                : substr(trim((string) ($element['text'] ?? $attributeValue)), 0, 180));
            $cleanElements[] = [
                'id' => substr((string) ($element['id'] ?? uniqid('label-', true)), 0, 80),
                'type' => $element['type'],
                'attribute_name' => $attributeName,
                'value' => $attributeValue,
                'text' => $displayText,
                'x' => min(100 - $elementWidth, max(0, (float) ($element['x'] ?? 5))),
                'y' => min(95, max(0, (float) ($element['y'] ?? 5))),
                'width' => $elementWidth,
                'font_size' => min(48, max(8, (int) ($element['font_size'] ?? 14))),
                'font_weight' => in_array($fontWeight, [400, 600, 700, 800], true) ? $fontWeight : 600,
                'text_align' => in_array($element['text_align'] ?? 'left', ['left', 'center', 'right'], true) ? $element['text_align'] : 'left',
            ];
        }

        [$width, $height] = self::SIZES[$data['label_size']];

        return [
            'name' => $data['name'],
            'width_mm' => $width,
            'height_mm' => $height,
            'border_style' => $data['border_style'],
            'border_width' => $data['border_width'],
            'border_color' => strtolower($data['border_color']),
            'background_color' => strtolower($data['background_color']),
            'elements' => $cleanElements,
        ];
    }
}
