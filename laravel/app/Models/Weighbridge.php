<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Weighbridge extends Model
{
    protected $fillable = ['name', 'area', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function entries()
    {
        return $this->hasMany(WeighbridgeEntry::class);
    }
}
