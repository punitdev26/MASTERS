<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BabyCoilProductParameter extends Model
{
    protected $fillable = ['name', 'input_type', 'value', 'unit'];
}
