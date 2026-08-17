<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryTransaction extends Model
{
    public const CATEGORIES = [
        'scrap' => 'Scrap Stock',
        'dross' => 'Dross Stock',
        'mother_coil' => 'Mother Coil Product Stock',
        'baby_product' => 'Baby Product Stock',
    ];

    public const SOURCE_MODULES = [
        'admin_inventory' => 'Admin inventory',
        'weighbridge_inward' => 'Weighbridge inward',
        'scrap_yard_to_line' => 'Scrap Yard to Line',
        'line_to_scrap_yard' => 'Line to Scrap Yard',
        'dross_weight' => 'Dross weighing',
        'line_output' => 'Line output',
        'baby_inward' => 'Baby inward',
        'baby_inward_mother_consumption' => 'Baby inward · Mother Coil consumption',
        'line_to_scrap_yard_mother_consumption' => 'Line to Scrap Yard · Mother Coil consumption',
        'coil_dispatch' => 'Coil dispatch',
    ];

    protected $fillable = [
        'transaction_group_id', 'transaction_date', 'reference_number', 'record_id', 'parent_record_id', 'weighbridge_entry_id', 'invoice_number', 'stock_category', 'item_id',
        'production_line_id', 'movement_type', 'source_module', 'quantity', 'gross_weight', 'tare_weight', 'net_weight', 'unit', 'remarks', 'created_by',
    ];

    protected $casts = [
        'transaction_date' => 'date',
        'quantity' => 'decimal:3',
        'gross_weight' => 'decimal:3',
        'tare_weight' => 'decimal:3',
        'net_weight' => 'decimal:3',
    ];

    public function productionLine()
    {
        return $this->belongsTo(ProductionLine::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function weighbridgeEntry()
    {
        return $this->belongsTo(WeighbridgeEntry::class);
    }

    public function transactionGroup()
    {
        return $this->belongsTo(InventoryTransactionGroup::class, 'transaction_group_id');
    }

    public function getSignedQuantityAttribute(): float
    {
        return in_array($this->movement_type, ['outward', 'used'], true)
            ? -1 * (float) $this->quantity
            : (float) $this->quantity;
    }

    public function getSourceModuleLabelAttribute(): string
    {
        return self::SOURCE_MODULES[$this->source_module] ?? ($this->source_module ? str($this->source_module)->replace('_', ' ')->title() : 'Legacy / unspecified');
    }
}
