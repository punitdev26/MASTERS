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
        $filters = $this->validatedFilters($request);
        $query = $this->filteredQuery($filters);

        $allFiltered = (clone $query)->get()->map(function ($transaction) {
            $transaction->item_name = StockService::itemName($transaction->stock_category, $transaction->item_id);
            return $transaction;
        });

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
        $sourceModules = InventoryTransaction::query()->whereNotNull('source_module')->distinct()->orderBy('source_module')->pluck('source_module');

        return view('inventory.index', compact('transactions', 'summary', 'lines', 'itemsByCategory', 'sourceModules'));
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
            'source_module' => ['nullable', 'string', 'max:50'],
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
        $data['source_module'] = 'admin_inventory';
        unset($data['save_mode']);
        $transaction = InventoryTransaction::create($data);
        AuditService::record('created', $transaction, ['reference' => $transaction->reference_number]);

        return redirect()->route('inventory.index')->with('success', 'Inventory movement recorded successfully.')
            ->with('reopen_create', $request->save_mode === 'another');
    }

    public function export(Request $request)
    {
        $rows = $this->filteredQuery($this->validatedFilters($request))->get();
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Reference', 'Category', 'Item', 'Production Line', 'Source module', 'Movement', 'Signed quantity', 'Unit', 'Remarks']);
            foreach ($rows as $row) {
                fputcsv($out, [
                    $row->transaction_date->format('Y-m-d'), $row->reference_number,
                    InventoryTransaction::CATEGORIES[$row->stock_category], StockService::itemName($row->stock_category, $row->item_id),
                    $row->productionLine?->name, $row->source_module_label, ucfirst($row->movement_type), $row->signed_quantity, $row->unit, $row->remarks,
                ]);
            }
            fclose($out);
        }, 'master-india-inventory-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'line' => ['nullable', 'integer', 'exists:production_lines,id'],
            'category' => ['nullable', Rule::in(array_keys(InventoryTransaction::CATEGORIES))],
            'movement' => ['nullable', Rule::in(['inward', 'produced', 'outward', 'used'])],
            'source' => ['nullable', 'string', 'max:50'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
    }

    private function filteredQuery(array $filters)
    {
        $query = InventoryTransaction::with('productionLine')->latest('transaction_date')->latest();
        if (! empty($filters['from'])) $query->whereDate('transaction_date', '>=', $filters['from']);
        if (! empty($filters['to'])) $query->whereDate('transaction_date', '<=', $filters['to']);
        if (! empty($filters['line'])) $query->where('production_line_id', $filters['line']);
        if (! empty($filters['category'])) $query->where('stock_category', $filters['category']);
        if (! empty($filters['movement'])) $query->where('movement_type', $filters['movement']);
        if (! empty($filters['source'])) $query->where('source_module', $filters['source']);
        if (! empty($filters['search'])) {
            $like = '%'.$filters['search'].'%';
            $query->where(fn ($search) => $search->where('reference_number', 'like', $like)
                ->orWhere('invoice_number', 'like', $like)
                ->orWhere('record_id', 'like', $like)
                ->orWhere('remarks', 'like', $like));
        }

        return $query;
    }
}
