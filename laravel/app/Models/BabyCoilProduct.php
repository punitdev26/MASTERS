<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BabyCoilProduct extends Model
{
    protected $fillable = ['name', 'is_active', 'manual_gross_enabled', 'manual_gross_label'];
    protected $casts = ['is_active' => 'boolean', 'manual_gross_enabled' => 'boolean'];

    public function parameters()
    {
        return $this->hasMany(BabyCoilProductParameter::class);
    }
}
