<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MetalAlloy extends Model
{
    protected $fillable = ['name', 'code_number', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
