<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BabyCoilProduct extends Model
{
    protected $fillable = ['name', 'is_active'];
    protected $casts = ['is_active' => 'boolean'];

    public function parameters()
    {
        return $this->hasMany(BabyCoilProductParameter::class);
    }
}
