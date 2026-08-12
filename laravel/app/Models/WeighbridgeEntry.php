<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WeighbridgeEntry extends Model
{
    public const STATUSES = [
        'inside' => 'Currently inside',
        'weighing' => 'Weighing pending',
        'completed' => 'Exit completed',
    ];

    protected $fillable = [
        'external_id', 'weighbridge_id', 'receipt_number', 'truck_number',
        'driver_name', 'driver_phone', 'party_name', 'material_name',
        'entry_at', 'exit_at', 'gross_weight', 'tare_weight', 'net_weight',
        'status', 'inventory_posting_required', 'remarks', 'source', 'created_by',
    ];

    protected $casts = [
        'entry_at' => 'datetime',
        'exit_at' => 'datetime',
        'gross_weight' => 'decimal:3',
        'tare_weight' => 'decimal:3',
        'net_weight' => 'decimal:3',
        'inventory_posting_required' => 'boolean',
    ];

    public function weighbridge()
    {
        return $this->belongsTo(Weighbridge::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function inventoryTransactions()
    {
        return $this->hasMany(InventoryTransaction::class);
    }

    public function getInventoryPostingStatusAttribute(): string
    {
        if (! $this->inventory_posting_required) {
            return 'not_required';
        }
        if ($this->status !== 'completed') {
            return 'not_ready';
        }

        $count = array_key_exists('inventory_transactions_count', $this->attributes)
            ? (int) $this->attributes['inventory_transactions_count']
            : $this->inventoryTransactions()->count();

        return $count > 0 ? 'posted' : 'pending';
    }
}
