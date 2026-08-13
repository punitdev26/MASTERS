<?php

namespace App\Http\Controllers;

use App\Models\InventoryTransaction;
use App\Models\InventoryTransactionGroup;
use App\Models\ProductionLine;
use App\Services\AuditService;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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

    public function importTemplate(string $category)
    {
        abort_unless(in_array($category, ['mother-coil', 'baby-coil'], true), 404);
        $headers = $category === 'mother-coil'
            ? ['Coil No', 'Alloy', 'Size', 'OD', 'WT']
            : ['Baby Coil No', 'Mother Coil No', 'Alloy', 'Size', 'OD', 'WT'];
        $sample = $category === 'mother-coil'
            ? ['1260812043', '8011', '250 MM', '1200', '1000']
            : ['1260812043B1', '1260812043', '8011', '250 MM', '1200', '125'];

        return response()->streamDownload(function () use ($headers, $sample) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $headers);
            fputcsv($out, $sample);
            fclose($out);
        }, $category.'-opening-stock-template.csv', ['Content-Type' => 'text/csv']);
    }

    public function importOpeningStock(Request $request)
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(['mother_coil', 'baby_product'])],
            'item_id' => ['required', 'integer'],
            'production_line_id' => ['required', 'integer', 'exists:production_lines,id'],
            'stock_file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);
        $model = StockService::modelFor($data['category']);
        abort_unless($model::whereKey($data['item_id'])->exists(), 422, 'The selected stock item is invalid.');

        $rows = $this->readOpeningStockCsv($request->file('stock_file')->getRealPath());
        if (empty($rows)) {
            throw ValidationException::withMessages(['stock_file' => 'Upload a CSV with at least one stock row.']);
        }

        $result = DB::transaction(function () use ($rows, $data, $request) {
            $count = 0;
            $first = null;
            foreach ($rows as $index => $row) {
                $coilNo = $this->openingStockValue($row, $data['category'] === 'mother_coil' ? ['coil no', 'coilno', 'sr no', 'serial no'] : ['baby coil no', 'coil no', 'coilno', 'sr no']);
                $motherNo = $this->openingStockValue($row, ['mother coil no', 'mother coil', 'mc no']);
                $weight = (float) $this->openingStockValue($row, ['wt', 'weight', 'weight kg', 'net', 'net weight']);
                if ($coilNo === '' || $weight <= 0) {
                    throw ValidationException::withMessages(['stock_file' => 'Row '.($index + 2).' needs Coil No and WT greater than zero.']);
                }
                if ($data['category'] === 'baby_product' && $motherNo === '') {
                    throw ValidationException::withMessages(['stock_file' => 'Row '.($index + 2).' needs Mother Coil No for baby coil opening stock.']);
                }
                if (InventoryTransaction::where('record_id', $coilNo)->exists()) {
                    throw ValidationException::withMessages(['stock_file' => 'Row '.($index + 2).' uses duplicate Coil No '.$coilNo.'.']);
                }
                $transaction = InventoryTransaction::create([
                    'transaction_date' => now()->toDateString(),
                    'reference_number' => 'OPEN-'.$coilNo,
                    'record_id' => $coilNo,
                    'parent_record_id' => $data['category'] === 'baby_product' ? $motherNo : null,
                    'invoice_number' => $this->openingStockRemarks($row),
                    'stock_category' => $data['category'],
                    'item_id' => $data['item_id'],
                    'production_line_id' => $data['production_line_id'],
                    'movement_type' => 'inward',
                    'source_module' => 'admin_inventory',
                    'quantity' => $weight,
                    'gross_weight' => $weight,
                    'tare_weight' => 0,
                    'net_weight' => $weight,
                    'unit' => 'kg',
                    'remarks' => 'Opening stock import',
                    'created_by' => $request->user()->id,
                ]);
                if ($data['category'] === 'mother_coil') {
                    $this->syncImportedMotherCoilSequence($coilNo, (int) $data['production_line_id']);
                }
                $first ??= $transaction;
                $count++;
            }

            return ['count' => $count, 'first' => $first];
        });

        if ($result['first']) {
            AuditService::record('imported', $result['first'], ['rows' => $result['count'], 'category' => $data['category']]);
        }

        return redirect()->route('inventory.index')->with('success', $result['count'].' opening stock rows imported successfully.');
    }

    public function clear(Request $request)
    {
        $data = $request->validate([
            'confirmation' => ['required', 'string', 'in:CLEAR INVENTORY'],
        ]);

        $deleted = DB::transaction(function () {
            $transactions = InventoryTransaction::count();
            InventoryTransaction::query()->delete();
            InventoryTransactionGroup::query()->delete();
            DB::table('coil_identity_reservations')->delete();
            DB::table('coil_id_sequences')->update(['last_serial' => 0, 'updated_at' => now()]);

            return $transactions;
        });

        return redirect()->route('inventory.index')->with('success', 'Inventory cleared. Removed '.$deleted.' ledger rows; master data is unchanged.');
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

    private function readOpeningStockCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        if (! $handle) {
            return [];
        }
        $header = fgetcsv($handle);
        if (! $header) {
            fclose($handle);
            return [];
        }
        $keys = array_map(fn ($value) => str((string) $value)->lower()->trim()->replace(['.', '_'], ' ')->squish()->toString(), $header);
        $rows = [];
        while (($line = fgetcsv($handle)) !== false) {
            if (! collect($line)->filter(fn ($value) => trim((string) $value) !== '')->count()) {
                continue;
            }
            $rows[] = collect($keys)->mapWithKeys(fn ($key, $index) => [$key => trim((string) ($line[$index] ?? ''))])->all();
        }
        fclose($handle);

        return $rows;
    }

    private function openingStockValue(array $row, array $keys): string
    {
        foreach ($keys as $key) {
            $normalized = str($key)->lower()->trim()->replace(['.', '_'], ' ')->squish()->toString();
            if (array_key_exists($normalized, $row) && trim((string) $row[$normalized]) !== '') {
                return trim((string) $row[$normalized]);
            }
        }

        return '';
    }

    private function openingStockRemarks(array $row): string
    {
        return collect(['alloy' => 'Alloy', 'size' => 'Size', 'od' => 'OD'])
            ->map(fn ($label, $key) => ($row[$key] ?? '') !== '' ? $label.': '.$row[$key] : null)
            ->filter()
            ->join(' | ');
    }

    private function syncImportedMotherCoilSequence(string $coilNo, int $lineId): void
    {
        $line = ProductionLine::find($lineId);
        if (! $line?->code) {
            return;
        }
        $pattern = '/^'.preg_quote($line->code, '/').'(\d{6})(\d{3,})$/';
        if (! preg_match($pattern, $coilNo, $match)) {
            return;
        }
        $serial = (int) $match[2];
        if ($serial <= 0) {
            return;
        }

        $keys = ['production_line_id' => $lineId, 'coil_type' => 'mother'];
        $current = (int) (DB::table('coil_id_sequences')->where($keys)->value('last_serial') ?? 0);
        DB::table('coil_id_sequences')->updateOrInsert($keys, [
            'last_serial' => max($current, $serial),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
