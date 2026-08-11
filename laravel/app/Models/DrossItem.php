<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DrossItem extends Model
{
    protected $fillable = ['name', 'dross_type_id', 'is_active'];
    protected $casts = ['is_active' => 'boolean'];

    public function drossType()
    {
        return $this->belongsTo(DrossType::class);
    }
}
