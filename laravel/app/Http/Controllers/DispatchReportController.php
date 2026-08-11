<?php

namespace App\Http\Controllers;

use App\Models\InventoryTransaction;
use App\Models\ProductionLine;
use App\Models\User;
use App\Services\ProfessionalExcelService;
use App\Services\ProfessionalReportPdfService;
use App\Services\StockService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DispatchReportController extends Controller
{
    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $items = $this->itemMap();
        $query = $this->query($filters, $items);
        $stats = [
            'transactions' => (clone $query)->count(),
            'quantity' => (float) (clone $query)->where('unit', 'kg')->sum('quantity'),
            'categories' => (clone $query)->distinct()->count('stock_category'),
            'lines' => (clone $query)->whereNotNull('production_line_id')->distinct()->count('production_line_id'),
        ];
        $transactions = $query->latest('transaction_date')->latest()->paginate(18)->withQueryString();
        $transactions->getCollection()->transform(fn ($row) => $this->decorate($row, $items));
        $filterOptions = $this->filterOptions($items);
        $lines = ProductionLine::whereIn('id', $filterOptions['line_ids'])->orderBy('name')->get();
        $users = User::orderBy('name')->get(['id', 'name']);

        return view('dispatch-reports.index', compact('transactions', 'stats', 'items', 'lines', 'users', 'filterOptions'));
    }

    public function excel(Request $request)
    {
        $rows = $this->filteredRows($request);
        $data = $rows->map(fn ($row) => $this->reportRow($row))->all();
        $filters = $this->filterSummary($request);

        return response()->streamDownload(function () use ($data, $filters, $rows) {
            ProfessionalExcelService::output('Dispatch Report', 'Transaction-wise outward movement report', $this->excelColumns(), $data, [
                'Records' => $rows->count(),
                'Dispatched' => number_format((float) $rows->where('unit', 'kg')->sum('quantity'), 3).' kg',
            ], $filters);
        }, 'dispatch-report-'.now()->format('Y-m-d-His').'.xls', ['Content-Type' => 'application/vnd.ms-excel; charset=UTF-8']);
    }

    public function pdf(Request $request)
    {
        $rows = $this->filteredRows($request);
        $data = $rows->map(fn ($row) => $this->reportRow($row))->all();
        $pdf = ProfessionalReportPdfService::table('Dispatch Report', 'Transaction-wise outward movement report', $this->pdfColumns(), $data, [
            'Records' => $rows->count(),
            'Dispatched' => number_format((float) $rows->where('unit', 'kg')->sum('quantity'), 3).' kg',
        ], $this->filterSummary($request));

        return $this->pdfResponse($pdf, 'dispatch-report-'.now()->format('Y-m-d-His').'.pdf');
    }

    public function receipt(InventoryTransaction $transaction)
    {
        abort_unless($transaction->movement_type === 'outward', 404);
        $transaction->load(['productionLine', 'creator', 'weighbridgeEntry.weighbridge']);
        $items = $this->itemMap();
        $this->decorate($transaction, $items);
        $weights = $transaction->report_weights;
        $pdf = ProfessionalReportPdfService::receipt('Dispatch Transaction Receipt', $transaction->reference_number, [
            'Document identity' => ['Record ID' => $transaction->report_record_id],
            'Material and movement' => ['Material' => $transaction->report_item['material'], 'Product / variant' => $transaction->report_item['variant'], 'Dispatch date' => $transaction->transaction_date->format('d M Y'), 'Quantity' => number_format((float) $transaction->quantity, 3).' '.$transaction->unit],
            'Weights' => ['Gross weight' => $this->weight($weights['gross_weight']), 'Tare weight' => $this->weight($weights['tare_weight']), 'Net weight' => $this->weight($weights['net_weight'])],
            'Operations' => ['Production line' => $transaction->productionLine?->name ?? 'Not applicable', 'Recorded by' => $transaction->creator?->name ?? '-', 'Remarks' => $transaction->report_remarks],
        ]);

        return $this->pdfResponse($pdf, 'dispatch-'.$this->safeFilename($transaction->reference_number).'.pdf');
    }

    private function filteredRows(Request $request)
    {
        $filters = $this->filters($request);
        $items = $this->itemMap();

        return $this->query($filters, $items)->latest('transaction_date')->get()->map(fn ($row) => $this->decorate($row, $items));
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'entry_id' => ['nullable', 'integer', 'min:1'],
            'receipt' => ['nullable', 'string', 'max:100'],
            'reference' => ['nullable', 'string', 'max:100'],
            'invoice' => ['nullable', 'string', 'max:100'],
            'material' => ['nullable', 'string', 'max:100'],
            'variant' => ['nullable', 'string', 'max:100'],
            'product' => ['nullable', 'string', 'max:100'],
            'truck' => ['nullable', 'string', 'max:50'],
            'gross_min' => ['nullable', 'numeric', 'min:0'],
            'gross_max' => ['nullable', 'numeric', 'gte:gross_min'],
            'tare_min' => ['nullable', 'numeric', 'min:0'],
            'tare_max' => ['nullable', 'numeric', 'gte:tare_min'],
            'net_min' => ['nullable', 'numeric', 'min:0'],
            'net_max' => ['nullable', 'numeric', 'gte:net_min'],
            'remarks' => ['nullable', 'string', 'max:100'],
            'movement' => ['nullable', Rule::in(['outward'])],
            'category' => ['nullable', Rule::in(array_keys(InventoryTransaction::CATEGORIES))],
            'item' => ['nullable', 'string', 'regex:/^(scrap|dross|mother_coil|baby_product)\|[0-9]+$/'],
            'line' => ['nullable', 'integer', 'exists:production_lines,id'],
            'unit' => ['nullable', 'string', 'max:20'],
            'created_by' => ['nullable', 'integer', 'exists:users,id'],
            'min_quantity' => ['nullable', 'numeric', 'min:0'],
            'max_quantity' => ['nullable', 'numeric', 'gte:min_quantity'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
    }

    private function query(array $filters, array $items): Builder
    {
        $query = InventoryTransaction::with(['productionLine', 'creator', 'weighbridgeEntry.weighbridge'])->where('movement_type', 'outward');
        if (! empty($filters['from'])) {
            $query->whereDate('transaction_date', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->whereDate('transaction_date', '<=', $filters['to']);
        }
        if (! empty($filters['movement'])) {
            $query->where('movement_type', $filters['movement']);
        }
        if (! empty($filters['entry_id'])) {
            $query->where('weighbridge_entry_id', $filters['entry_id']);
        }
        if (! empty($filters['receipt'])) {
            $query->where(function (Builder $q) use ($filters) {
                $q->where('reference_number', 'like', '%'.$filters['receipt'].'%')
                    ->orWhereHas('weighbridgeEntry', fn (Builder $bridge) => $bridge->where('receipt_number', 'like', '%'.$filters['receipt'].'%'));
            });
        }
        if (! empty($filters['reference'])) {
            $query->where('reference_number', 'like', '%'.$filters['reference'].'%');
        }
        if (! empty($filters['invoice'])) {
            $query->where(fn (Builder $q) => $q->where('invoice_number', 'like', '%'.$filters['invoice'].'%')->orWhere('remarks', 'like', '%'.$filters['invoice'].'%'));
        }
        if (! empty($filters['truck'])) {
            $query->whereHas('weighbridgeEntry', fn (Builder $q) => $q->where('truck_number', 'like', '%'.$filters['truck'].'%'));
        }
        if (isset($filters['gross_min'])) {
            $query->whereHas('weighbridgeEntry', fn (Builder $q) => $q->where('gross_weight', '>=', $filters['gross_min']));
        }
        if (isset($filters['gross_max'])) {
            $query->whereHas('weighbridgeEntry', fn (Builder $q) => $q->where('gross_weight', '<=', $filters['gross_max']));
        }
        if (isset($filters['tare_min'])) {
            $query->whereHas('weighbridgeEntry', fn (Builder $q) => $q->where('tare_weight', '>=', $filters['tare_min']));
        }
        if (isset($filters['tare_max'])) {
            $query->whereHas('weighbridgeEntry', fn (Builder $q) => $q->where('tare_weight', '<=', $filters['tare_max']));
        }
        if (isset($filters['net_min'])) {
            $query->whereHas('weighbridgeEntry', fn (Builder $q) => $q->where('net_weight', '>=', $filters['net_min']));
        }
        if (isset($filters['net_max'])) {
            $query->whereHas('weighbridgeEntry', fn (Builder $q) => $q->where('net_weight', '<=', $filters['net_max']));
        }
        if (! empty($filters['material'])) {
            $needle = strtolower($filters['material']);
            $matches = collect($items)->filter(fn ($item) => str_contains(strtolower($item['material']), $needle));
            $query->where(function (Builder $q) use ($matches, $filters) {
                foreach ($matches as $key => $item) {
                    [$category, $itemId] = explode('|', $key);
                    $q->orWhere(fn (Builder $itemQuery) => $itemQuery->where('stock_category', $category)->where('item_id', $itemId));
                }
                $q->orWhereHas('weighbridgeEntry', fn (Builder $bridge) => $bridge->where('material_name', 'like', '%'.$filters['material'].'%'));
            });
        }
        if (! empty($filters['variant'])) {
            $needle = strtolower($filters['variant']);
            $matches = collect($items)->filter(fn ($item) => str_contains(strtolower($item['variant'].' '.$item['details']), $needle));
            $query->where(function (Builder $q) use ($matches) {
                foreach ($matches as $key => $item) {
                    [$category, $itemId] = explode('|', $key);
                    $q->orWhere(fn (Builder $itemQuery) => $itemQuery->where('stock_category', $category)->where('item_id', $itemId));
                }
                if ($matches->isEmpty()) {
                    $q->whereRaw('1 = 0');
                }
            });
        }
        if (! empty($filters['product'])) {
            $needle = strtolower($filters['product']);
            $matches = collect($items)->filter(fn ($item) => str_contains(strtolower($item['name']), $needle));
            $query->where(function (Builder $q) use ($matches) {
                foreach ($matches as $key => $item) {
                    [$category,$itemId] = explode('|', $key);
                    $q->orWhere(fn (Builder $itemQuery) => $itemQuery->where('stock_category', $category)->where('item_id', $itemId));
                }
                if ($matches->isEmpty()) {
                    $q->whereRaw('1 = 0');
                }
            });
        }
        if (! empty($filters['category'])) {
            $query->where('stock_category', $filters['category']);
        }
        if (! empty($filters['item'])) {
            [$category, $itemId] = explode('|', $filters['item']);
            $query->where('stock_category', $category)->where('item_id', $itemId);
        }
        if (! empty($filters['line'])) {
            $query->where('production_line_id', $filters['line']);
        }
        if (! empty($filters['unit'])) {
            $query->where('unit', $filters['unit']);
        }
        if (! empty($filters['created_by'])) {
            $query->where('created_by', $filters['created_by']);
        }
        if (isset($filters['min_quantity'])) {
            $query->where('quantity', '>=', $filters['min_quantity']);
        }
        if (isset($filters['max_quantity'])) {
            $query->where('quantity', '<=', $filters['max_quantity']);
        }
        if (! empty($filters['remarks'])) {
            $query->where('remarks', 'like', '%'.$filters['remarks'].'%');
        }
        if (! empty($filters['search'])) {
            $needle = strtolower($filters['search']);
            $matches = collect($items)->filter(fn ($item) => str_contains(strtolower($item['name'].' '.$item['details']), $needle));
            $query->where(function (Builder $q) use ($filters, $matches) {
                $like = '%'.$filters['search'].'%';
                $q->where('record_id', 'like', $like)->orWhere('reference_number', 'like', $like)->orWhere('invoice_number', 'like', $like)->orWhere('remarks', 'like', $like)
                    ->orWhereHas('weighbridgeEntry', fn (Builder $bridge) => $bridge->where('receipt_number', 'like', $like)->orWhere('truck_number', 'like', $like)->orWhere('material_name', 'like', $like));
                foreach ($matches as $key => $item) {
                    [$category, $itemId] = explode('|', $key);
                    $q->orWhere(fn (Builder $itemQuery) => $itemQuery->where('stock_category', $category)->where('item_id', $itemId));
                }
            });
        }

        return $query;
    }

    private function itemMap(): array
    {
        $map = [];
        foreach (array_keys(InventoryTransaction::CATEGORIES) as $category) {
            $model = StockService::modelFor($category);
            $query = $model::query()->orderBy('name');
            if ($category === 'scrap') {
                $query->with('rawMaterial');
            }
            if ($category === 'dross') {
                $query->with('drossType');
            }
            if ($category === 'baby_product') {
                $query->with('parameters');
            }
            foreach ($query->get() as $item) {
                $map[$category.'|'.$item->id] = match ($category) {
                    'scrap' => ['name' => $item->rawMaterial?->name.' / '.$item->name, 'material' => $item->rawMaterial?->name ?? 'Archived material', 'variant' => $item->name, 'details' => 'Raw material: '.($item->rawMaterial?->name ?? 'Archived').' · Variant: '.$item->name],
                    'dross' => ['name' => $item->drossType?->name.' / '.$item->name, 'material' => $item->drossType?->name ?? 'Archived dross type', 'variant' => $item->name, 'details' => 'Type: '.($item->drossType?->name ?? 'Archived').' · Dross: '.$item->name],
                    'baby_product' => ['name' => $item->name, 'material' => 'Baby Coil', 'variant' => $item->name, 'details' => $item->parameters->map(fn ($p) => $p->name.': '.$p->value.($p->unit ? ' '.$p->unit : ''))->join(' · ') ?: 'Baby coil product'],
                    default => ['name' => $item->name, 'material' => 'Mother Coil', 'variant' => $item->name, 'details' => 'Mother coil product'],
                };
            }
        }

        return $map;
    }

    private function decorate(InventoryTransaction $row, array $items): InventoryTransaction
    {
        $row->report_item = $items[$row->stock_category.'|'.$row->item_id] ?? ['name' => 'Archived item #'.$row->item_id, 'material' => 'Archived', 'variant' => 'Item #'.$row->item_id, 'details' => 'Archived master record'];
        $documents = $this->documentFields($row);
        $row->report_receipt = $documents['receipt'];
        $row->report_invoice = $documents['invoice'];
        $row->report_record_id = $documents['record_id'];
        $row->report_remarks = $documents['remarks'];
        $row->report_weights = $this->weightFields($row);

        return $row;
    }

    private function filterOptions(array $items): array
    {
        $records = InventoryTransaction::with('weighbridgeEntry:id,receipt_number')
            ->where('movement_type', 'outward')
            ->latest('transaction_date')
            ->get(['id', 'stock_category', 'item_id', 'weighbridge_entry_id', 'record_id', 'reference_number', 'invoice_number', 'remarks', 'transaction_date', 'production_line_id', 'movement_type']);
        $item = fn ($row) => $items[$row->stock_category.'|'.$row->item_id] ?? null;
        $values = fn (callable $callback) => $records->map($callback)->filter(fn ($value) => filled($value) && $value !== '-')->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all();

        return [
            'receipts' => $values(fn ($row) => $this->documentFields($row)['receipt']),
            'invoices' => $values(fn ($row) => $this->documentFields($row)['invoice']),
            'materials' => $values(fn ($row) => $item($row)['material'] ?? null),
            'products' => $values(fn ($row) => $item($row)['name'] ?? null),
            'variants' => $values(fn ($row) => $item($row)['variant'] ?? null),
            'dates' => $values(fn ($row) => $row->transaction_date?->format('Y-m-d')),
            'remarks' => $values(fn ($row) => $this->documentFields($row)['remarks']),
            'line_ids' => $records->pluck('production_line_id')->filter()->unique()->values()->all(),
            'movements' => ['outward'],
        ];
    }

    private function reportRow(InventoryTransaction $row): array
    {
        $bridge = $row->weighbridgeEntry;

        return [
            'transaction' => $row->report_record_id, 'date' => $row->transaction_date->format('d M Y'),
            'receipt' => $row->report_receipt, 'invoice' => $row->report_invoice,
            'material' => $row->report_item['material'], 'product' => $row->report_item['name'], 'variant' => $row->report_item['variant'],
            'truck' => $bridge?->truck_number ?: '-', 'gross' => $row->report_weights['gross_weight'], 'tare' => $row->report_weights['tare_weight'], 'net' => $row->report_weights['net_weight'],
            'line' => $row->productionLine?->name ?? '-', 'movement' => 'Outward', 'quantity' => (float) $row->quantity,
            'movement_display' => 'Outward'."\n".number_format((float) $row->quantity, 3).' '.$row->unit,
            'quantity_display' => number_format((float) $row->quantity, 3).' '.$row->unit, 'created_by' => $row->creator?->name ?? '-', 'remarks' => $row->report_remarks,
        ];
    }

    private function documentFields(InventoryTransaction $row): array
    {
        $detectedInvoice = null;
        $detectedRecordId = null;
        if ($row->remarks && preg_match('/\b(?:DSP|INV)[-\/][A-Z0-9-]+\b/i', $row->remarks, $match)) {
            $detectedInvoice = $match[0];
        }
        if ($row->remarks && preg_match('/\b(?:MC|BC|DR|SC)-[A-Z0-9]+(?:-[A-Z0-9]+)+\b/i', $row->remarks, $match)) {
            $detectedRecordId = $match[0];
        }
        $remarks = (string) ($row->remarks ?: '');
        foreach (array_filter([$detectedInvoice, $detectedRecordId]) as $documentCode) {
            $remarks = str_ireplace($documentCode, '', $remarks);
        }
        $remarks = trim((string) preg_replace('/^\s*[·|:]\s*|\s*[·|:]\s*$/u', '', $remarks));

        return [
            'record_id' => $row->record_id ?: $detectedRecordId ?: ($row->reference_number ?: '#'.$row->id),
            'receipt' => $row->weighbridgeEntry?->receipt_number ?: $row->reference_number ?: '-',
            'invoice' => $row->invoice_number ?: $detectedInvoice ?: '-',
            'remarks' => $remarks ?: '-',
        ];
    }

    private function weightFields(InventoryTransaction $row): array
    {
        return collect(['gross_weight', 'tare_weight', 'net_weight'])
            ->mapWithKeys(fn ($field) => [$field => $row->{$field} ?? $row->weighbridgeEntry?->{$field}])
            ->all();
    }

    private function pdfColumns(): array
    {
        return ['transaction' => ['label' => 'Record ID', 'width' => 92], 'date' => ['label' => 'Date', 'width' => 68], 'material' => ['label' => 'Material', 'width' => 92], 'product' => ['label' => 'Product / Variant', 'width' => 130], 'line' => ['label' => 'Production Line', 'width' => 92], 'movement_display' => ['label' => 'Movement / Qty', 'width' => 88], 'remarks' => ['label' => 'Remarks', 'width' => 98]];
    }

    private function excelColumns(): array
    {
        return ['transaction' => ['label' => 'Record ID', 'width' => 115], 'date' => ['label' => 'Date', 'width' => 95], 'material' => ['label' => 'Material', 'width' => 105], 'product' => ['label' => 'Product', 'width' => 135], 'variant' => ['label' => 'Variant', 'width' => 115], 'gross' => ['label' => 'Gross (kg)', 'width' => 75, 'type' => 'number'], 'tare' => ['label' => 'Tare (kg)', 'width' => 75, 'type' => 'number'], 'net' => ['label' => 'Net (kg)', 'width' => 75, 'type' => 'number'], 'line' => ['label' => 'Production Line', 'width' => 110], 'movement' => ['label' => 'Movement', 'width' => 75], 'quantity' => ['label' => 'Dispatched Qty', 'width' => 90, 'type' => 'number'], 'created_by' => ['label' => 'Created By', 'width' => 95], 'remarks' => ['label' => 'Remarks', 'width' => 150]];
    }

    private function filterSummary(Request $request): array
    {
        $labels = ['material' => 'Material', 'product' => 'Product', 'variant' => 'Variant', 'from' => 'From', 'to' => 'To', 'line' => 'Production line', 'movement' => 'Movement', 'remarks' => 'Remarks'];

        return collect($labels)->filter(fn ($label, $key) => $request->filled($key))->map(fn ($label, $key) => $label.': '.$request->input($key))->values()->all();
    }

    private function pdfResponse(string $pdf, string $filename)
    {
        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$filename.'"', 'Content-Length' => strlen($pdf)]);
    }

    private function safeFilename(string $value): string
    {
        return preg_replace('/[^A-Za-z0-9_-]+/', '-', $value) ?: 'receipt';
    }

    private function weight($value): string
    {
        return $value === null ? '-' : number_format((float) $value, 3).' kg';
    }
}
