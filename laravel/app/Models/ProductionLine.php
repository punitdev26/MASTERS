<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductionLine extends Model
{
    protected $fillable = ['name', 'code', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function motherCoilProducts()
    {
        return $this->belongsToMany(MotherCoilProduct::class);
    }

    public function drossTypes()
    {
        return $this->belongsToMany(DrossType::class);
    }
}
