<?php

namespace App\Http\Controllers;

use App\Models\InventoryTransaction;
use App\Models\ProductionLine;
use App\Services\AuditService;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InventoryController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'line' => ['nullable', 'integer', 'exists:production_lines,id'],
            'category' => ['nullable', Rule::in(array_keys(InventoryTransaction::CATEGORIES))],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $query = InventoryTransaction::with('productionLine')->latest('transaction_date')->latest();
        if ($request->filled('from')) $query->whereDate('transaction_date', '>=', $request->from);
        if ($request->filled('to')) $query->whereDate('transaction_date', '<=', $request->to);
        if ($request->filled('line')) $query->where('production_line_id', $request->integer('line'));
        if ($request->filled('category')) $query->where('stock_category', $request->category);
        if ($request->filled('search')) $query->where('reference_number', 'like', '%'.$request->search.'%');

        $allFiltered = (clone $query)->get()->map(function ($transaction) {
            $transaction->item_name = StockService::itemName($transaction->stock_category, $transaction->item_id);
            return $transaction;
        });

        if ($request->filled('search')) {
            $needle = strtolower($request->search);
            $allFiltered = $allFiltered->filter(fn ($row) => str_contains(strtolower($row->item_name.' '.$row->reference_number), $needle));
        }

        $summary = $allFiltered->groupBy(fn ($row) => $row->stock_category.'|'.$row->item_id.'|'.($row->production_line_id ?: 0))
            ->map(function ($rows) {
                $first = $rows->first();
                return [
                    'category' => InventoryTransaction::CATEGORIES[$first->stock_category],
                    'item' => $first->item_name,
                    'line' => $first->productionLine?->name ?: 'Not applicable',
                    'inward' => $rows->whereIn('movement_type', ['inward', 'produced'])->sum('quantity'),
                    'outward' => $rows->whereIn('movement_type', ['outward', 'used'])->sum('quantity'),
                    'closing' => StockService::signedTotal($rows),
                    'unit' => $first->unit,
                ];
            })->values();

        $transactions = $query->paginate(12)->withQueryString();
        $transactions->getCollection()->transform(function ($transaction) {
            $transaction->item_name = StockService::itemName($transaction->stock_category, $transaction->item_id);
            return $transaction;
        });

        $lines = ProductionLine::where('is_active', true)->orderBy('name')->get();
        $itemsByCategory = collect(array_keys(InventoryTransaction::CATEGORIES))->mapWithKeys(fn ($category) => [
            $category => StockService::items($category)->values(),
        ]);

        return view('inventory.index', compact('transactions', 'summary', 'lines', 'itemsByCategory'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'transaction_date' => ['required', 'date'],
            'reference_number' => ['required', 'string', 'max:100', 'unique:inventory_transactions,reference_number'],
            'weighbridge_entry_id' => ['nullable', 'integer', 'exists:weighbridge_entries,id'],
            'invoice_number' => ['nullable', 'string', 'max:100'],
            'stock_category' => ['required', Rule::in(array_keys(InventoryTransaction::CATEGORIES))],
            'item_id' => ['required', 'integer'],
            'production_line_id' => ['nullable', 'exists:production_lines,id'],
            'movement_type' => ['required', Rule::in(['inward', 'produced', 'outward', 'used'])],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit' => ['required', 'string', 'max:20'],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'save_mode' => ['nullable', Rule::in(['close', 'another'])],
        ]);

        $model = StockService::modelFor($data['stock_category']);
        abort_unless($model::whereKey($data['item_id'])->exists(), 422, 'The selected stock item is invalid.');

        if (in_array($data['movement_type'], ['outward', 'used'], true)) {
            $available = StockService::currentStock($data['stock_category'], $data['item_id'], $data['production_line_id'] ?? null);
            if ((float) $data['quantity'] > $available) {
                return back()->withErrors(['quantity' => 'Not enough stock. Available: '.number_format($available, 3).' '.$data['unit']])->withInput();
            }
        }

        $data['created_by'] = auth()->id();
        unset($data['save_mode']);
        $transaction = InventoryTransaction::create($data);
        AuditService::record('created', $transaction, ['reference' => $transaction->reference_number]);

        return redirect()->route('inventory.index')->with('success', 'Inventory movement recorded successfully.')
            ->with('reopen_create', $request->save_mode === 'another');
    }

    public function export(Request $request)
    {
        $rows = InventoryTransaction::with('productionLine')->latest('transaction_date')->get();
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Reference', 'Category', 'Item', 'Production Line', 'Movement', 'Quantity', 'Unit', 'Remarks']);
            foreach ($rows as $row) {
                fputcsv($out, [
                    $row->transaction_date->format('Y-m-d'), $row->reference_number,
                    InventoryTransaction::CATEGORIES[$row->stock_category], StockService::itemName($row->stock_category, $row->item_id),
                    $row->productionLine?->name, ucfirst($row->movement_type), $row->quantity, $row->unit, $row->remarks,
                ]);
            }
            fclose($out);
        }, 'master-india-inventory-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }
}
