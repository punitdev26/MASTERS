<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\InventoryTransaction;
use App\Models\InventoryTransactionGroup;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class InventoryTransactionGroupController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(['active', 'completed'])],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'category' => ['nullable', Rule::in(array_keys(InventoryTransaction::CATEGORIES))],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $query = InventoryTransactionGroup::query()->withCount('entries')->latest('started_at');
        if (! empty($data['status'])) $query->where('status', $data['status']);
        if (! empty($data['from'])) $query->whereDate('started_at', '>=', $data['from']);
        if (! empty($data['to'])) $query->whereDate('started_at', '<=', $data['to']);
        if (! empty($data['category'])) {
            $query->whereHas('entries', fn ($entries) => $entries->where('stock_category', $data['category']));
        }
        if (! empty($data['search'])) {
            $like = '%'.$data['search'].'%';
            $query->where(fn ($search) => $search->where('transaction_id', 'like', $like)->orWhere('remarks', 'like', $like));
        }

        $groups = $query->paginate($data['per_page'] ?? 20);
        $groups->through(fn ($group) => $this->transform($group));

        return response()->json($groups);
    }

    public function start(Request $request)
    {
        $data = $request->validate([
            'transaction_id' => ['nullable', 'string', 'max:100', 'unique:inventory_transaction_groups,transaction_id'],
            'started_at' => ['nullable', 'date'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $group = InventoryTransactionGroup::create([
            'transaction_id' => $data['transaction_id'] ?? $this->newTransactionId(),
            'status' => 'active',
            'remarks' => $data['remarks'] ?? null,
            'started_at' => $data['started_at'] ?? now(),
            'created_by' => $request->user()->id,
        ]);

        return response()->json([
            'message' => 'Transaction started successfully.',
            'data' => $this->transform($group->loadCount('entries')),
        ], 201);
    }

    public function show(InventoryTransactionGroup $transactionGroup)
    {
        $transactionGroup->loadCount('entries');

        return response()->json(['data' => $this->transform($transactionGroup, true)]);
    }

    public function entries(Request $request, InventoryTransactionGroup $transactionGroup, InventoryController $inventoryController)
    {
        $data = $request->validate([
            'category' => ['nullable', Rule::in(array_keys(InventoryTransaction::CATEGORIES))],
            'movement' => ['nullable', Rule::in(['inward', 'produced', 'outward', 'used'])],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);
        $query = $transactionGroup->entries()->with(['productionLine', 'weighbridgeEntry.weighbridge', 'transactionGroup'])
            ->latest('transaction_date')->latest();
        if (! empty($data['category'])) $query->where('stock_category', $data['category']);
        if (! empty($data['movement'])) $query->where('movement_type', $data['movement']);

        $rows = $query->paginate($data['per_page'] ?? 50);
        $rows->through(fn ($row) => $inventoryController->transform($row));

        return response()->json($rows);
    }

    public function storeEntry(Request $request, InventoryTransactionGroup $transactionGroup, InventoryController $inventoryController)
    {
        if ($transactionGroup->status !== 'active') {
            return response()->json(['message' => 'This transaction is already completed. New entries cannot be added.'], 409);
        }

        $request->merge(['transaction_id' => $transactionGroup->transaction_id]);

        return $inventoryController->store($request);
    }

    public function stop(Request $request, InventoryTransactionGroup $transactionGroup)
    {
        $data = $request->validate([
            'completed_at' => ['nullable', 'date', 'after_or_equal:'.$transactionGroup->started_at->toIso8601String()],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($transactionGroup->status === 'completed') {
            return response()->json([
                'message' => 'Transaction was already completed.',
                'data' => $this->transform($transactionGroup->loadCount('entries')),
            ]);
        }

        $transactionGroup->update([
            'status' => 'completed',
            'completed_at' => $data['completed_at'] ?? now(),
            'remarks' => $data['remarks'] ?? $transactionGroup->remarks,
        ]);

        return response()->json([
            'message' => 'Transaction completed successfully.',
            'data' => $this->transform($transactionGroup->fresh()->loadCount('entries')),
        ]);
    }

    private function transform(InventoryTransactionGroup $group, bool $withSummary = false): array
    {
        $data = [
            'transaction_id' => $group->transaction_id,
            'status' => $group->status,
            'remarks' => $group->remarks,
            'started_at' => $group->started_at?->toIso8601String(),
            'completed_at' => $group->completed_at?->toIso8601String(),
            'entry_count' => (int) ($group->entries_count ?? $group->entries()->count()),
        ];

        if ($withSummary) {
            $data['summary'] = $group->entries()->selectRaw('stock_category, movement_type, unit, COUNT(*) as entry_count, SUM(quantity) as quantity')
                ->groupBy('stock_category', 'movement_type', 'unit')->get()->map(fn ($row) => [
                    'category' => $row->stock_category,
                    'category_label' => InventoryTransaction::CATEGORIES[$row->stock_category],
                    'movement_type' => $row->movement_type,
                    'entry_count' => (int) $row->entry_count,
                    'quantity' => (float) $row->quantity,
                    'unit' => $row->unit,
                ])->values();
        }

        return $data;
    }

    private function newTransactionId(): string
    {
        do {
            $id = 'TXN-'.now()->format('Ymd-His').'-'.Str::upper(Str::random(4));
        } while (InventoryTransactionGroup::where('transaction_id', $id)->exists());

        return $id;
    }
}
