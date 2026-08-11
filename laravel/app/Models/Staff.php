<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Staff extends Model
{
    protected $table = 'staff';
    protected $fillable = ['name', 'phone', 'email', 'designation', 'employee_code', 'is_active'];
    protected $casts = ['is_active' => 'boolean'];

    public function user()
    {
        return $this->hasOne(User::class);
    }
}
