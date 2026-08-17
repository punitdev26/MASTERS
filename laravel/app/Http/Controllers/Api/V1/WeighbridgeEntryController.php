<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\WeighbridgeEntry;
use App\Services\AuditService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WeighbridgeEntryController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'weighbridge_id' => ['nullable', 'integer', 'exists:weighbridges,id'],
            'status' => ['nullable', Rule::in(array_keys(WeighbridgeEntry::STATUSES))],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $query = WeighbridgeEntry::with('weighbridge')->withCount('inventoryTransactions')->latest('entry_at');
        if (! empty($data['from'])) $query->whereDate('entry_at', '>=', $data['from']);
        if (! empty($data['to'])) $query->whereDate('entry_at', '<=', $data['to']);
        if (! empty($data['weighbridge_id'])) $query->where('weighbridge_id', $data['weighbridge_id']);
        if (! empty($data['status'])) $query->where('status', $data['status']);
        if (! empty($data['search'])) {
            $needle = '%'.$data['search'].'%';
            $query->where(function (Builder $q) use ($needle) {
                $q->where('receipt_number', 'like', $needle)
                    ->orWhere('truck_number', 'like', $needle)
                    ->orWhere('party_name', 'like', $needle)
                    ->orWhere('material_name', 'like', $needle);
            });
        }

        $rows = $query->paginate($data['per_page'] ?? 20);
        $rows->through(fn (WeighbridgeEntry $entry) => $this->transform($entry));
        return response()->json($rows);
    }

    public function stats()
    {
        return response()->json(['data' => [
            'total_entries' => WeighbridgeEntry::count(),
            'currently_inside' => WeighbridgeEntry::whereIn('status', ['inside', 'weighing'])->count(),
            'weighing_pending' => WeighbridgeEntry::where('status', 'weighing')->count(),
            'exit_completed' => WeighbridgeEntry::where('status', 'completed')->count(),
            'total_net_weight_kg' => (float) WeighbridgeEntry::sum('net_weight'),
        ]]);
    }

    public function show(WeighbridgeEntry $entry)
    {
        return response()->json(['data' => $this->transform($entry->load('weighbridge')->loadCount('inventoryTransactions'))]);
    }

    public function store(Request $request)
    {
        $existing = null;
        if ($request->filled('external_id')) $existing = WeighbridgeEntry::where('external_id', $request->external_id)->first();
        if (! $existing && $request->filled('receipt_number')) $existing = WeighbridgeEntry::where('receipt_number', $request->receipt_number)->first();

        $data = $this->validateEntry($request, $existing, false);
        $data = $this->prepare($data, $request, $existing);
        $entry = $existing ?: new WeighbridgeEntry();
        $entry->fill($data)->save();
        AuditService::record($existing ? 'updated' : 'created', $entry, ['receipt' => $entry->receipt_number, 'source' => 'api']);

        return response()->json([
            'message' => $existing ? 'Weighbridge entry synced successfully.' : 'Weighbridge entry created successfully.',
            'data' => $this->transform($entry->load('weighbridge')->loadCount('inventoryTransactions')),
        ], $existing ? 200 : 201);
    }

    public function update(Request $request, WeighbridgeEntry $entry)
    {
        $data = $this->validateEntry($request, $entry, true);
        $merged = array_merge($entry->only([
            'external_id', 'weighbridge_id', 'receipt_number', 'truck_number', 'driver_name', 'driver_phone',
            'party_name', 'material_name', 'entry_at', 'exit_at', 'gross_weight', 'tare_weight', 'remarks',
        ]), $data);
        $entry->update($this->prepare($merged, $request, $entry));
        AuditService::record('updated', $entry, ['receipt' => $entry->receipt_number, 'source' => 'api']);

        return response()->json(['message' => 'Weighbridge entry updated successfully.', 'data' => $this->transform($entry->load('weighbridge')->loadCount('inventoryTransactions'))]);
    }

    private function validateEntry(Request $request, ?WeighbridgeEntry $entry, bool $partial): array
    {
        if ($partial && $request->filled('exit_at') && ! $request->has('entry_at')) {
            $request->merge(['entry_at' => $entry?->entry_at?->toIso8601String()]);
        }
        $required = $partial ? 'sometimes' : 'required';
        return $request->validate([
            'external_id' => ['nullable', 'string', 'max:100', Rule::unique('weighbridge_entries')->ignore($entry?->id)],
            'weighbridge_id' => ['nullable', 'integer', 'exists:weighbridges,id'],
            'receipt_number' => [$required, 'string', 'max:100', Rule::unique('weighbridge_entries')->ignore($entry?->id)],
            'truck_number' => [$required, 'string', 'max:50'],
            'driver_name' => ['nullable', 'string', 'max:100'],
            'driver_phone' => ['nullable', 'string', 'max:30'],
            'party_name' => ['nullable', 'string', 'max:150'],
            'material_name' => ['nullable', 'string', 'max:150'],
            'entry_at' => [$required, 'date'],
            'exit_at' => ['nullable', 'date', 'after_or_equal:entry_at'],
            'gross_weight' => ['nullable', 'numeric', 'min:0'],
            'tare_weight' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', Rule::in(['inside', 'weighing', 'completed'])],
            'inventory_posting_required' => ['nullable', 'boolean'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    private function prepare(array $data, Request $request, ?WeighbridgeEntry $existing): array
    {
        $gross = array_key_exists('gross_weight', $data) && $data['gross_weight'] !== null ? (float) $data['gross_weight'] : null;
        $tare = array_key_exists('tare_weight', $data) && $data['tare_weight'] !== null ? (float) $data['tare_weight'] : null;
        if ($gross !== null && $tare !== null && $tare > $gross) {
            throw ValidationException::withMessages(['tare_weight' => 'Tare weight cannot exceed gross weight.']);
        }
        $data['net_weight'] = $gross !== null && $tare !== null ? round($gross - $tare, 3) : null;
        $data['status'] = ! empty($data['exit_at'])
            ? 'completed'
            : (($data['status'] ?? null) === 'weighing' || $gross === null || $tare === null ? 'weighing' : 'inside');
        $data['source'] = 'mobile_api';
        if (! $existing) $data['created_by'] = $request->user()->id;
        return $data;
    }

    private function transform(WeighbridgeEntry $entry): array
    {
        return [
            'id' => $entry->id,
            'external_id' => $entry->external_id,
            'receipt_number' => $entry->receipt_number,
            'truck_number' => $entry->truck_number,
            'weighbridge' => $entry->weighbridge ? ['id' => $entry->weighbridge->id, 'name' => $entry->weighbridge->name, 'area' => $entry->weighbridge->area] : null,
            'entry_at' => $entry->entry_at?->toIso8601String(),
            'exit_at' => $entry->exit_at?->toIso8601String(),
            'status' => ['key' => $entry->status, 'label' => WeighbridgeEntry::STATUSES[$entry->status] ?? ucfirst($entry->status)],
            'inventory_posting' => [
                'required' => (bool) $entry->inventory_posting_required,
                'status' => $entry->inventory_posting_status,
                'transaction_count' => (int) ($entry->inventory_transactions_count ?? $entry->inventoryTransactions()->count()),
            ],
            'weights' => [
                'gross_kg' => $entry->gross_weight === null ? null : (float) $entry->gross_weight,
                'tare_kg' => $entry->tare_weight === null ? null : (float) $entry->tare_weight,
                'net_kg' => $entry->net_weight === null ? null : (float) $entry->net_weight,
            ],
            'driver' => ['name' => $entry->driver_name, 'phone' => $entry->driver_phone],
            'party_name' => $entry->party_name,
            'material_name' => $entry->material_name,
            'remarks' => $entry->remarks,
            'created_at' => $entry->created_at?->toIso8601String(),
            'updated_at' => $entry->updated_at?->toIso8601String(),
        ];
    }
}
