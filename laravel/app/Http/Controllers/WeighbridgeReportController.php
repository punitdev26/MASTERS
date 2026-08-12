<?php

namespace App\Http\Controllers;

use App\Models\Weighbridge;
use App\Models\WeighbridgeEntry;
use App\Services\ProfessionalReportPdfService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WeighbridgeReportController extends Controller
{
    public function index(Request $request)
    {
        $filters = $this->validatedFilters($request);
        $query = $this->applyFilters(WeighbridgeEntry::with('weighbridge')->withCount('inventoryTransactions'), $filters);
        $entries = $query->latest('entry_at')->paginate(15)->withQueryString();

        $stats = [
            'total' => WeighbridgeEntry::count(),
            'inside' => WeighbridgeEntry::whereIn('status', ['inside', 'weighing'])->count(),
            'weighing' => WeighbridgeEntry::where('status', 'weighing')->count(),
            'completed' => WeighbridgeEntry::where('status', 'completed')->count(),
            'net_weight' => (float) WeighbridgeEntry::sum('net_weight'),
            'posted' => WeighbridgeEntry::where('status', 'completed')->where('inventory_posting_required', true)->whereHas('inventoryTransactions')->count(),
            'posting_pending' => WeighbridgeEntry::where('status', 'completed')->where('inventory_posting_required', true)->whereDoesntHave('inventoryTransactions')->count(),
        ];
        $weighbridges = Weighbridge::orderBy('name')->get();

        return view('weighbridge-reports.index', compact('entries', 'stats', 'weighbridges'));
    }

    public function export(Request $request)
    {
        $filters = $this->validatedFilters($request);
        $rows = $this->applyFilters(WeighbridgeEntry::with('weighbridge')->withCount('inventoryTransactions'), $filters)->latest('entry_at')->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Receipt', 'Truck', 'Weighbridge', 'Entry time', 'Exit time', 'Status', 'Inventory posting', 'Gross (kg)', 'Tare (kg)', 'Net (kg)', 'Driver', 'Phone', 'Party', 'Material', 'Remarks']);
            foreach ($rows as $row) {
                fputcsv($out, [
                    $row->receipt_number, $row->truck_number, $row->weighbridge?->name,
                    $row->entry_at?->format('Y-m-d H:i:s'), $row->exit_at?->format('Y-m-d H:i:s'),
                    WeighbridgeEntry::STATUSES[$row->status] ?? ucfirst($row->status),
                    str($row->inventory_posting_status)->replace('_', ' ')->title(),
                    $row->gross_weight, $row->tare_weight, $row->net_weight,
                    $row->driver_name, $row->driver_phone, $row->party_name, $row->material_name, $row->remarks,
                ]);
            }
            fclose($out);
        }, 'weighbridge-report-'.now()->format('Y-m-d-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function receipt(WeighbridgeEntry $entry)
    {
        $entry->load('weighbridge');
        $pdf = ProfessionalReportPdfService::weighbridgeReceipt([
            'receipt_number' => $entry->receipt_number,
            'truck_number' => $entry->truck_number,
            'weighbridge' => $entry->weighbridge?->name ?? 'Not specified',
            'area' => $entry->weighbridge?->area ?? 'Not specified',
            'entry_time' => $entry->entry_at?->format('d M Y, h:i A') ?? '-',
            'exit_time' => $entry->exit_at?->format('d M Y, h:i A') ?? 'Exit pending',
            'driver' => $entry->driver_name ?: '-',
            'phone' => $entry->driver_phone ?: '-',
            'party' => $entry->party_name ?: '-',
            'material' => $entry->material_name ?: '-',
            'gross_weight' => $this->weight($entry->gross_weight),
            'tare_weight' => $this->weight($entry->tare_weight),
            'net_weight' => $this->weight($entry->net_weight),
            'status' => WeighbridgeEntry::STATUSES[$entry->status] ?? ucfirst($entry->status),
            'remarks' => $entry->remarks ?: 'No remarks recorded',
        ]);
        $filename = 'weighbridge-'.$this->safeFilename($entry->receipt_number).'.pdf';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Content-Length' => strlen($pdf),
        ]);
    }

    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'weighbridge' => ['nullable', 'integer', 'exists:weighbridges,id'],
            'status' => ['nullable', Rule::in(array_keys(WeighbridgeEntry::STATUSES))],
            'posting' => ['nullable', Rule::in(['not_ready', 'pending', 'posted', 'not_required'])],
            'search' => ['nullable', 'string', 'max:100'],
            'min_net' => ['nullable', 'numeric', 'min:0'],
            'max_net' => ['nullable', 'numeric', 'gte:min_net'],
        ]);
    }

    private function applyFilters(Builder $query, array $filters): Builder
    {
        if (! empty($filters['from'])) $query->whereDate('entry_at', '>=', $filters['from']);
        if (! empty($filters['to'])) $query->whereDate('entry_at', '<=', $filters['to']);
        if (! empty($filters['weighbridge'])) $query->where('weighbridge_id', $filters['weighbridge']);
        if (! empty($filters['status'])) $query->where('status', $filters['status']);
        if (! empty($filters['posting'])) {
            match ($filters['posting']) {
                'not_ready' => $query->where('inventory_posting_required', true)->where('status', '!=', 'completed'),
                'pending' => $query->where('inventory_posting_required', true)->where('status', 'completed')->whereDoesntHave('inventoryTransactions'),
                'posted' => $query->where('inventory_posting_required', true)->where('status', 'completed')->whereHas('inventoryTransactions'),
                'not_required' => $query->where('inventory_posting_required', false),
            };
        }
        if (isset($filters['min_net'])) $query->where('net_weight', '>=', $filters['min_net']);
        if (isset($filters['max_net'])) $query->where('net_weight', '<=', $filters['max_net']);
        if (! empty($filters['search'])) {
            $needle = '%'.$filters['search'].'%';
            $query->where(function (Builder $q) use ($needle) {
                $q->where('receipt_number', 'like', $needle)
                    ->orWhere('truck_number', 'like', $needle)
                    ->orWhere('driver_name', 'like', $needle)
                    ->orWhere('driver_phone', 'like', $needle)
                    ->orWhere('party_name', 'like', $needle)
                    ->orWhere('material_name', 'like', $needle)
                    ->orWhere('remarks', 'like', $needle);
            });
        }
        return $query;
    }

    private function weight($value): string
    {
        return $value === null ? '-' : number_format((float) $value, 3).' kg';
    }

    private function safeFilename(string $value): string
    {
        return preg_replace('/[^A-Za-z0-9_-]+/', '-', $value) ?: 'receipt';
    }

}
