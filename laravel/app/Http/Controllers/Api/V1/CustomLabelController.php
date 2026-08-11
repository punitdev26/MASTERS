<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CustomLabel;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomLabelController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'size' => ['nullable', Rule::in(['100x100', '100x150', '75x75', '50x50', '75x50'])],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $query = CustomLabel::latest();
        if (! empty($data['search'])) {
            $query->where('name', 'like', '%'.$data['search'].'%');
        }
        if (! empty($data['size'])) {
            [$width, $height] = array_map('intval', explode('x', $data['size']));
            $query->where('width_mm', $width)->where('height_mm', $height);
        }

        $labels = $query->paginate($data['per_page'] ?? 20);
        $labels->through(fn (CustomLabel $label) => [
            'id' => $label->id,
            'name' => $label->name,
            'size' => [
                'key' => $label->width_mm.'x'.$label->height_mm,
                'width_mm' => $label->width_mm,
                'height_mm' => $label->height_mm,
                'label' => $label->width_mm.' × '.$label->height_mm.' mm',
            ],
            'appearance' => [
                'border_style' => $label->border_style,
                'border_width' => $label->border_width,
                'border_color' => $label->border_color,
                'background_color' => $label->background_color,
            ],
            'elements' => $label->elements,
            'created_at' => $label->created_at?->toIso8601String(),
            'updated_at' => $label->updated_at?->toIso8601String(),
        ]);

        return response()->json($labels);
    }
}
