<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    protected $fillable = ['name', 'phone', 'contact_person', 'gst_number', 'address', 'is_active'];
    protected $casts = ['is_active' => 'boolean'];
}
