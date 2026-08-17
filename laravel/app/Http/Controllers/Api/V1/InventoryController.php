<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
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
    public function options()
    {
        $items = collect(array_keys(InventoryTransaction::CATEGORIES))->mapWithKeys(fn ($category) => [
            $category => StockService::items($category)->values(),
        ]);

        return response()->json(['data' => [
            'categories' => collect(InventoryTransaction::CATEGORIES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
            'production_lines' => ProductionLine::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']),
            'items_by_category' => $items,
            'movement_types' => ['inward', 'produced', 'outward', 'used'],
        ]]);
    }

    public function index(Request $request)
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'],
            'line' => ['nullable', 'integer', 'exists:production_lines,id'],
            'category' => ['nullable', Rule::in(array_keys(InventoryTransaction::CATEGORIES))],
            'search' => ['nullable', 'string', 'max:100'], 'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);
        $query = InventoryTransaction::with(['productionLine', 'weighbridgeEntry.weighbridge', 'transactionGroup'])->latest('transaction_date')->latest();
        if (! empty($data['from'])) {
            $query->whereDate('transaction_date', '>=', $data['from']);
        }
        if (! empty($data['to'])) {
            $query->whereDate('transaction_date', '<=', $data['to']);
        }
        if (! empty($data['line'])) {
            $query->where('production_line_id', $data['line']);
        }
        if (! empty($data['category'])) {
            $query->where('stock_category', $data['category']);
        }
        if (! empty($data['search'])) {
            $query->where(function ($search) use ($data) {
                $like = '%'.$data['search'].'%';
                $search->where('record_id', 'like', $like)->orWhere('reference_number', 'like', $like);
            });
        }

        $rows = $query->paginate($data['per_page'] ?? 20);
        $rows->through(fn ($row) => $this->transform($row));

        return response()->json($rows);
    }

    public function availableMotherCoils(Request $request)
    {
        $data = $request->validate([
            'production_line_id' => ['nullable', 'integer', 'exists:production_lines,id'],
            'item_id' => ['nullable', 'integer', 'exists:mother_coil_products,id'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);
        $query = InventoryTransaction::with(['productionLine', 'transactionGroup'])
            ->where('stock_category', 'mother_coil')
            ->whereIn('movement_type', ['inward', 'produced'])
            ->whereNotNull('record_id')
            ->where('record_id', '!=', '');
        if (! empty($data['production_line_id'])) {
            $query->where('production_line_id', $data['production_line_id']);
        }
        if (! empty($data['item_id'])) {
            $query->where('item_id', $data['item_id']);
        }

        $rows = $query->latest('transaction_date')->latest()->paginate($data['per_page'] ?? 100);
        $rows->through(function ($row) {
            $transformed = $this->transform($row);
            $transformed['remaining_quantity'] = StockService::currentStockForRecord('mother_coil', $row->record_id);

            return $transformed;
        });
        $rows->setCollection($rows->getCollection()->filter(fn ($row) => ($row['remaining_quantity'] ?? 0) > 0)->values());

        return response()->json($rows);
    }

    public function show(InventoryTransaction $transaction)
    {
        return response()->json(['data' => $this->transform($transaction->load(['productionLine', 'weighbridgeEntry.weighbridge', 'transactionGroup']))]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'transaction_date' => ['required', 'date'],
            'transaction_id' => ['nullable', 'string', 'max:100', 'exists:inventory_transaction_groups,transaction_id'],
            'reference_number' => ['required', 'string', 'max:100', 'unique:inventory_transactions,reference_number'],
            'record_id' => ['nullable', 'string', 'max:100', 'unique:inventory_transactions,record_id'],
            'parent_record_id' => ['nullable', 'string', 'max:100'],
            'weighbridge_entry_id' => ['nullable', 'integer', 'exists:weighbridge_entries,id'],
            'invoice_number' => ['nullable', 'string', 'max:100'],
            'stock_category' => ['required', Rule::in(array_keys(InventoryTransaction::CATEGORIES))],
            'item_id' => ['required', 'integer'], 'production_line_id' => ['nullable', 'exists:production_lines,id'],
            'movement_type' => ['required', Rule::in(['inward', 'produced', 'outward', 'used'])],
            'source_module' => ['nullable', 'string', 'max:50'],
            'quantity' => ['required', 'numeric', 'gt:0'], 'unit' => ['required', 'string', 'max:20'],
            'gross_weight' => ['nullable', 'numeric', 'min:0'],
            'tare_weight' => ['nullable', 'numeric', 'min:0'],
            'net_weight' => ['nullable', 'numeric', 'min:0'],
            'gross_weight_kg' => ['nullable', 'numeric', 'min:0'],
            'tare_weight_kg' => ['nullable', 'numeric', 'min:0'],
            'net_weight_kg' => ['nullable', 'numeric', 'min:0'],
            'gross' => ['nullable', 'numeric', 'min:0'],
            'tare' => ['nullable', 'numeric', 'min:0'],
            'net' => ['nullable', 'numeric', 'min:0'],
            'grossWeight' => ['nullable', 'numeric', 'min:0'],
            'tareWeight' => ['nullable', 'numeric', 'min:0'],
            'netWeight' => ['nullable', 'numeric', 'min:0'],
            'weights' => ['nullable', 'array'],
            'weights.gross' => ['nullable', 'numeric', 'min:0'],
            'weights.tare' => ['nullable', 'numeric', 'min:0'],
            'weights.net' => ['nullable', 'numeric', 'min:0'],
            'weights.gross_weight_kg' => ['nullable', 'numeric', 'min:0'],
            'weights.tare_weight_kg' => ['nullable', 'numeric', 'min:0'],
            'weights.net_weight_kg' => ['nullable', 'numeric', 'min:0'],
            '_transaction' => ['nullable', 'array'],
            '_transaction.id' => ['nullable', 'string', 'max:100', 'unique:inventory_transactions,record_id'],
            '_transaction.gross' => ['nullable', 'numeric', 'min:0'],
            '_transaction.tare' => ['nullable', 'numeric', 'min:0'],
            '_transaction.net' => ['nullable', 'numeric', 'min:0'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);
        if (! empty($data['transaction_id'])) {
            $group = InventoryTransactionGroup::where('transaction_id', $data['transaction_id'])->firstOrFail();
            if ($group->status !== 'active') {
                return response()->json(['message' => 'This transaction is already completed. New entries cannot be added.'], 409);
            }
            $data['transaction_group_id'] = $group->id;
        }
        unset($data['transaction_id']);
        $transactionData = $data['_transaction'] ?? [];
        $weightsData = $data['weights'] ?? [];
        $data['record_id'] = $data['record_id'] ?? $transactionData['id'] ?? null;
        foreach (['gross_weight', 'tare_weight', 'net_weight'] as $weightField) {
            $nestedField = match ($weightField) {
                'gross_weight' => 'gross',
                'tare_weight' => 'tare',
                'net_weight' => 'net',
            };
            $camelField = $nestedField.'Weight';
            $data[$weightField] = $data[$weightField]
                ?? $data[$weightField.'_kg']
                ?? $data[$nestedField]
                ?? $data[$camelField]
                ?? $weightsData[$nestedField]
                ?? $weightsData[$weightField.'_kg']
                ?? $transactionData[$nestedField]
                ?? null;
            unset($data[$weightField.'_kg']);
            unset($data[$nestedField], $data[$camelField]);
        }
        unset($data['_transaction'], $data['weights']);
        $model = StockService::modelFor($data['stock_category']);
        if (! $model::whereKey($data['item_id'])->exists()) {
            return response()->json(['message' => 'Validation failed.', 'errors' => ['item_id' => ['The selected stock item is invalid.']]], 422);
        }
        if (in_array($data['movement_type'], ['outward', 'used'], true)) {
            // Phase 1 treats Scrap Yard as the aggregate scrap bucket. The
            // selected production line is destination metadata until physical
            // inventory locations are introduced in Phase 2.
            $stockLineId = $data['stock_category'] === 'scrap' && ($data['source_module'] ?? null) === 'scrap_yard_to_line'
                ? null
                : ($data['production_line_id'] ?? null);
            $available = StockService::currentStock($data['stock_category'], $data['item_id'], $stockLineId);
            if ((float) $data['quantity'] > $available) {
                return response()->json(['message' => 'Validation failed.', 'errors' => ['quantity' => ['Not enough stock. Available: '.number_format($available, 3).' '.$data['unit']]]], 422);
            }
        }
        if (($data['source_module'] ?? null) === 'line_to_scrap_yard' && ! empty($data['parent_record_id'])) {
            $mother = InventoryTransaction::query()
                ->where('stock_category', 'mother_coil')
                ->where('record_id', $data['parent_record_id'])
                ->whereIn('movement_type', ['inward', 'produced'])
                ->first();
            if (! $mother) {
                return response()->json(['message' => 'Validation failed.', 'errors' => ['parent_record_id' => ['Select a valid Mother Coil ID for scrap generation.']]], 422);
            }
            if (! empty($data['production_line_id']) && (int) $mother->production_line_id !== (int) $data['production_line_id']) {
                return response()->json(['message' => 'Validation failed.', 'errors' => ['parent_record_id' => ['The selected Mother Coil does not belong to this production line.']]], 422);
            }
            $remaining = StockService::currentStockForRecord('mother_coil', $data['parent_record_id']);
            if ((float) $data['quantity'] > $remaining) {
                return response()->json(['message' => 'Validation failed.', 'errors' => ['quantity' => ['Mother Coil balance is only '.number_format($remaining, 3).' '.$data['unit'].'.']]], 422);
            }
            $data['mother_consumption'] = [
                'item_id' => $mother->item_id,
                'production_line_id' => $mother->production_line_id,
            ];
        }
        $data['created_by'] = $request->user()->id;
        $row = DB::transaction(function () use ($data) {
            $motherConsumption = $data['mother_consumption'] ?? null;
            unset($data['mother_consumption']);
            $expectedType = match ($data['source_module'] ?? null) {
                'line_output' => 'mother',
                'baby_inward' => 'baby',
                default => null,
            };
            $reservation = null;
            if ($expectedType) {
                if (empty($data['record_id'])) {
                    throw ValidationException::withMessages(['record_id' => 'A server-generated Coil ID is required.']);
                }
                $reservation = DB::table('coil_identity_reservations')->where('record_id', $data['record_id'])->lockForUpdate()->first();
                if (! $reservation || $reservation->consumed_at
                    || $reservation->coil_type !== $expectedType
                    || (int) $reservation->production_line_id !== (int) ($data['production_line_id'] ?? 0)
                    || ($expectedType === 'baby' && $reservation->parent_record_id !== ($data['parent_record_id'] ?? null))) {
                    throw ValidationException::withMessages(['record_id' => 'This Coil ID reservation is invalid, already used, or belongs to another production line.']);
                }
            }

            $created = InventoryTransaction::create($data);
            if ($motherConsumption) {
                InventoryTransaction::create([
                    'transaction_group_id' => $data['transaction_group_id'] ?? null,
                    'transaction_date' => $data['transaction_date'],
                    'reference_number' => $data['reference_number'].'-MC-SCRAP',
                    'record_id' => $data['record_id'].'-MC-SCRAP',
                    'parent_record_id' => $data['parent_record_id'],
                    'invoice_number' => $data['invoice_number'] ?? null,
                    'stock_category' => 'mother_coil',
                    'item_id' => $motherConsumption['item_id'],
                    'production_line_id' => $motherConsumption['production_line_id'],
                    'movement_type' => 'used',
                    'source_module' => 'line_to_scrap_yard_mother_consumption',
                    'quantity' => $data['quantity'],
                    'gross_weight' => $data['gross_weight'] ?? null,
                    'tare_weight' => $data['tare_weight'] ?? null,
                    'net_weight' => $data['net_weight'] ?? null,
                    'unit' => $data['unit'],
                    'remarks' => 'Production scrap generated from Mother Coil '.$data['parent_record_id'],
                    'created_by' => $data['created_by'],
                ]);
            }
            if ($reservation) {
                DB::table('coil_identity_reservations')->where('id', $reservation->id)->update(['consumed_at' => now(), 'updated_at' => now()]);
            }

            return $created;
        });
        AuditService::record('created', $row, ['reference' => $row->reference_number, 'source' => 'api']);

        return response()->json(['message' => 'Inventory movement recorded successfully.', 'data' => $this->transform($row->load(['productionLine', 'weighbridgeEntry.weighbridge', 'transactionGroup']))], 201);
    }

    public function transform(InventoryTransaction $row): array
    {
        $weights = $this->weightFields($row);

        return [
            'id' => $row->id, 'transaction_id' => $row->transactionGroup?->transaction_id,
            'record_id' => $row->record_id, 'parent_record_id' => $row->parent_record_id, 'date' => $row->transaction_date->format('Y-m-d'), 'reference' => $row->reference_number,
            'source_mother_coil_record_id' => $row->stock_category === 'baby_product' ? $this->sourceMotherCoilRecordId($row) : null,
            'invoice_number' => $row->invoice_number,
            'weighbridge_entry' => $row->weighbridgeEntry ? [
                'id' => $row->weighbridgeEntry->id,
                'receipt_number' => $row->weighbridgeEntry->receipt_number,
                'truck_number' => $row->weighbridgeEntry->truck_number,
                'gross_weight_kg' => $row->weighbridgeEntry->gross_weight === null ? null : (float) $row->weighbridgeEntry->gross_weight,
                'tare_weight_kg' => $row->weighbridgeEntry->tare_weight === null ? null : (float) $row->weighbridgeEntry->tare_weight,
                'net_weight_kg' => $row->weighbridgeEntry->net_weight === null ? null : (float) $row->weighbridgeEntry->net_weight,
                'weighbridge' => $row->weighbridgeEntry->weighbridge?->name,
            ] : null,
            'category' => ['key' => $row->stock_category, 'label' => InventoryTransaction::CATEGORIES[$row->stock_category]],
            'item' => ['id' => $row->item_id, 'name' => StockService::itemName($row->stock_category, $row->item_id)],
            'production_line' => $row->productionLine ? ['id' => $row->productionLine->id, 'name' => $row->productionLine->name, 'code' => $row->productionLine->code] : null,
            'movement_type' => $row->movement_type,
            'source_module' => $row->source_module,
            'source_module_label' => $row->source_module_label,
            'signed_quantity' => $row->signed_quantity,
            'quantity' => (float) $row->quantity, 'unit' => $row->unit,
            'weights' => [
                'gross_weight_kg' => $weights['gross_weight'] === null ? null : (float) $weights['gross_weight'],
                'tare_weight_kg' => $weights['tare_weight'] === null ? null : (float) $weights['tare_weight'],
                'net_weight_kg' => $weights['net_weight'] === null ? null : (float) $weights['net_weight'],
            ],
            'remarks' => $row->remarks, 'created_at' => $row->created_at?->toIso8601String(),
        ];
    }

    private function weightFields(InventoryTransaction $row): array
    {
        $fields = ['gross_weight', 'tare_weight', 'net_weight'];
        $weights = collect($fields)->mapWithKeys(fn ($field) => [$field => $row->{$field} ?? $row->weighbridgeEntry?->{$field}])->all();
        if (collect($weights)->contains(fn ($value) => $value !== null)) {
            return $weights;
        }
        if (! str_starts_with((string) $row->remarks, 'Baby Inward')) {
            return array_fill_keys($fields, null);
        }

        $baby = $row->stock_category === 'baby_product' ? $row : null;
        $mother = $row->stock_category === 'mother_coil' ? $row : null;
        if ($baby) {
            $mother = InventoryTransaction::query()->where('stock_category', 'mother_coil')
                ->where('reference_number', $baby->reference_number.'-MC')->latest('id')->first();
        } elseif ($mother && str_ends_with($mother->reference_number, '-MC')) {
            $baby = InventoryTransaction::query()->where('stock_category', 'baby_product')
                ->where('reference_number', substr($mother->reference_number, 0, -3))->latest('id')->first();
        }
        if (! $baby || ! $mother) {
            return array_fill_keys($fields, null);
        }

        foreach ([$baby, $mother] as $pairedRow) {
            $direct = collect($fields)->mapWithKeys(fn ($field) => [$field => $pairedRow->{$field}])->all();
            if (collect($direct)->contains(fn ($value) => $value !== null)) {
                return $direct;
            }
        }
        $gross = (float) $mother->quantity;
        $net = (float) $baby->quantity;

        return ['gross_weight' => $gross, 'tare_weight' => max(0, $gross - $net), 'net_weight' => $net];
    }

    private function sourceMotherCoilRecordId(InventoryTransaction $row): ?string
    {
        if ($row->parent_record_id) {
            return $row->parent_record_id;
        }
        foreach ([$row->remarks, $row->invoice_number] as $value) {
            if ($value && preg_match('/\bMC-[A-Z0-9]+(?:-[A-Z0-9]+)+\b/i', $value, $match)) {
                return strtoupper($match[0]);
            }
        }

        return null;
    }

    private function consumedMotherCoilRecordIds()
    {
        return InventoryTransaction::query()
            ->where(function ($query) {
                $query->where('stock_category', 'baby_product')
                    ->orWhere(function ($mother) {
                        $mother->where('stock_category', 'mother_coil')->whereIn('movement_type', ['outward', 'used']);
                    });
            })
            ->where('remarks', 'like', 'Baby Inward%')
            ->get(['remarks', 'invoice_number'])
            ->map(fn ($row) => $this->sourceMotherCoilRecordId($row))
            ->filter()->unique()->values();
    }
}
