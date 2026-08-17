<?php

namespace App\Http\Controllers;

use App\Models\InventoryTransaction;
use App\Models\ProductionLine;
use App\Models\WeighbridgeEntry;
use App\Services\StockService;

class DashboardController extends Controller
{
    public function index()
    {
        $transactions = InventoryTransaction::with('productionLine')->latest('transaction_date')->latest()->get();
        $totals = collect(InventoryTransaction::CATEGORIES)->mapWithKeys(fn ($label, $key) => [
            $key => StockService::signedTotal($transactions->where('stock_category', $key)),
        ]);

        $lineSummary = ProductionLine::orderBy('name')->get()->map(function ($line) use ($transactions) {
            return [
                'name' => $line->name,
                'total' => StockService::signedTotal($transactions->where('production_line_id', $line->id)),
            ];
        })->sortByDesc('total')->take(5)->values();

        $recent = $transactions->take(7)->map(function ($transaction) {
            $transaction->item_name = StockService::itemName($transaction->stock_category, $transaction->item_id);
            return $transaction;
        });
        $pendingWeighbridgePostings = WeighbridgeEntry::query()
            ->where('status', 'completed')
            ->where('inventory_posting_required', true)
            ->whereDoesntHave('inventoryTransactions')
            ->count();

        return view('dashboard', compact('totals', 'lineSummary', 'recent', 'pendingWeighbridgePostings'));
    }
}
