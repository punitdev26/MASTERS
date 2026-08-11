<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\InventoryTransaction;
use App\Models\ProductionLine;
use App\Services\StockService;

class DashboardController extends Controller
{
    public function index()
    {
        $transactions = InventoryTransaction::with('productionLine')->latest('transaction_date')->latest()->get();
        $totals = collect(InventoryTransaction::CATEGORIES)->mapWithKeys(fn ($label, $key) => [$key => [
            'label' => $label,
            'quantity' => StockService::signedTotal($transactions->where('stock_category', $key)),
            'unit' => 'kg',
        ]]);

        $lines = ProductionLine::orderBy('name')->get()->map(fn ($line) => [
            'id' => $line->id,
            'name' => $line->name,
            'is_active' => $line->is_active,
            'total_stock' => StockService::signedTotal($transactions->where('production_line_id', $line->id)),
        ])->sortByDesc('total_stock')->take(5)->values();

        $recent = $transactions->take(10)->map(fn ($row) => [
            'id' => $row->id,
            'date' => $row->transaction_date->format('Y-m-d'),
            'reference' => $row->reference_number,
            'category' => $row->stock_category,
            'category_label' => InventoryTransaction::CATEGORIES[$row->stock_category],
            'item_name' => StockService::itemName($row->stock_category, $row->item_id),
            'production_line' => $row->productionLine ? ['id' => $row->productionLine->id, 'name' => $row->productionLine->name] : null,
            'movement_type' => $row->movement_type,
            'quantity' => (float) $row->quantity,
            'unit' => $row->unit,
        ])->values();

        return response()->json(['data' => [
            'totals' => $totals,
            'production_lines' => $lines,
            'recent_movements' => $recent,
        ]]);
    }
}
