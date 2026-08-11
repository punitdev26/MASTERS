<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomLabel extends Model
{
    protected $fillable = [
        'name', 'width_mm', 'height_mm', 'border_style', 'border_width',
        'border_color', 'background_color', 'elements', 'created_by',
    ];

    protected $casts = [
        'width_mm' => 'integer',
        'height_mm' => 'integer',
        'border_width' => 'integer',
        'elements' => 'array',
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
