<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RawMaterialVariant extends Model
{
    protected $fillable = ['name', 'is_active'];
    protected $casts = ['is_active' => 'boolean'];

    public function rawMaterial()
    {
        return $this->belongsTo(RawMaterial::class);
    }
}
