<?php

namespace App\Services;

use App\Models\BabyCoilProduct;
use App\Models\DrossItem;
use App\Models\InventoryTransaction;
use App\Models\MotherCoilProduct;
use App\Models\RawMaterialVariant;
use Illuminate\Support\Collection;

class StockService
{
    public static function modelFor(string $category): string
    {
        return match ($category) {
            'scrap' => RawMaterialVariant::class,
            'dross' => DrossItem::class,
            'mother_coil' => MotherCoilProduct::class,
            'baby_product' => BabyCoilProduct::class,
            default => throw new \InvalidArgumentException('Unknown stock category.'),
        };
    }

    public static function items(string $category): Collection
    {
        $model = self::modelFor($category);
        $query = $model::query()->where('is_active', true)->orderBy('name');

        if ($category === 'scrap') {
            $query->with('rawMaterial');
        } elseif ($category === 'dross') {
            $query->with('drossType');
        }

        return $query->get()->map(function ($item) use ($category) {
            $label = match ($category) {
                'scrap' => $item->rawMaterial->name.' · '.$item->name,
                'dross' => $item->drossType->name.' · '.$item->name,
                default => $item->name,
            };
            return ['id' => $item->id, 'name' => $label];
        });
    }

    public static function itemName(string $category, int $itemId): string
    {
        $model = self::modelFor($category);
        $query = $model::query();
        if ($category === 'scrap') {
            $query->with('rawMaterial');
        } elseif ($category === 'dross') {
            $query->with('drossType');
        }
        $item = $query->find($itemId);
        if (! $item) {
            return 'Archived item #'.$itemId;
        }
        return match ($category) {
            'scrap' => $item->rawMaterial->name.' / '.$item->name,
            'dross' => $item->drossType->name.' / '.$item->name,
            default => $item->name,
        };
    }

    public static function signedTotal(Collection $transactions): float
    {
        return $transactions->sum(fn ($transaction) => $transaction->signed_quantity);
    }

    public static function currentStock(string $category, int $itemId, ?int $lineId = null): float
    {
        $query = InventoryTransaction::where('stock_category', $category)->where('item_id', $itemId);
        if ($lineId) {
            $query->where('production_line_id', $lineId);
        }
        return self::signedTotal($query->get());
    }

    public static function currentStockForRecord(string $category, string $recordId): float
    {
        $recordId = trim($recordId);
        if ($recordId === '') {
            return 0.0;
        }

        $incoming = InventoryTransaction::query()
            ->where('stock_category', $category)
            ->where('record_id', $recordId)
            ->whereIn('movement_type', ['inward', 'produced'])
            ->sum('quantity');

        $outgoingByRecord = InventoryTransaction::query()
            ->where('stock_category', $category)
            ->where('record_id', $recordId)
            ->whereIn('movement_type', ['outward', 'used'])
            ->sum('quantity');

        $outgoingByParent = InventoryTransaction::query()
            ->where('stock_category', $category)
            ->where('parent_record_id', $recordId)
            ->whereIn('movement_type', ['outward', 'used'])
            ->sum('quantity');

        return round((float) $incoming - (float) $outgoingByRecord - (float) $outgoingByParent, 3);
    }
}
