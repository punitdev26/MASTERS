<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryTransactionGroup extends Model
{
    protected $fillable = [
        'transaction_id', 'status', 'remarks', 'started_at', 'completed_at', 'created_by',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function entries()
    {
        return $this->hasMany(InventoryTransaction::class, 'transaction_group_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
