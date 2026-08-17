<?php

namespace App\Http\Controllers;

use App\Models\InventoryTransaction;
use App\Models\InventoryTransactionGroup;
use App\Models\ProductionLine;
use App\Models\User;
use App\Services\ProfessionalExcelService;
use App\Services\ProfessionalReportPdfService;
use App\Services\StockService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InventoryReportController extends Controller
{
    public const REPORTS = [
        'mother-coil' => ['category' => 'mother_coil', 'title' => 'Mother Coil Inventory', 'short' => 'Mother Coil'],
        'baby-coil' => ['category' => 'baby_product', 'title' => 'Baby Coil Inventory', 'short' => 'Baby Coil'],
        'dross' => ['category' => 'dross', 'title' => 'Dross Inventory', 'short' => 'Dross'],
        'scrap' => ['category' => 'scrap', 'title' => 'Scrap Inventory', 'short' => 'Scrap'],
    ];

    public function index(Request $request, string $report)
    {
        $config = $this->config($report);
        $filters = $this->filters($request);
        $items = $this->itemMap($config['category']);
        $query = $this->query($config['category'], $filters, $items);

        $stats = [
            'transactions' => (clone $query)->count(),
            'inward' => (float) (clone $query)->whereIn('movement_type', ['inward', 'produced'])->sum('quantity'),
            'outward' => (float) (clone $query)->whereIn('movement_type', ['outward', 'used'])->sum('quantity'),
            'closing' => (float) (clone $query)->selectRaw("COALESCE(SUM(CASE WHEN movement_type IN ('outward','used') THEN -quantity ELSE quantity END),0) AS balance")->value('balance'),
            'items' => (clone $query)->distinct()->count('item_id'),
        ];
        $listQuery = clone $query;
        if ($config['category'] === 'mother_coil') {
            $this->applyMotherCoilDisplayScope($listQuery);
        }
        $transactions = $listQuery->latest('transaction_date')->latest()->paginate(18)->withQueryString();
        $transactions->getCollection()->transform(fn ($row) => $this->decorate($row, $items));

        $filterOptions = $this->filterOptions($config['category'], $items);
        $lines = ProductionLine::whereIn('id', $filterOptions['line_ids'])->orderBy('name')->get();
        $users = User::orderBy('name')->get(['id', 'name']);

        return view('inventory-reports.index', compact('report', 'config', 'transactions', 'stats', 'items', 'lines', 'users', 'filterOptions'));
    }

    public function export(Request $request, string $report)
    {
        $config = $this->config($report);
        $filters = $this->filters($request);
        $items = $this->itemMap($config['category']);
        $rowsQuery = $this->query($config['category'], $filters, $items);
        if ($config['category'] === 'mother_coil') {
            $this->applyMotherCoilDisplayScope($rowsQuery);
        }
        $rows = $rowsQuery->latest('transaction_date')->get()
            ->map(fn ($row) => $this->decorate($row, $items));

        $data = $rows->map(fn ($row) => $this->reportRow($row))->all();
        $filters = $this->filterSummary($request);

        return response()->streamDownload(function () use ($data, $filters, $rows, $config) {
            ProfessionalExcelService::output($config['title'], 'Detailed stock movement report', $this->excelColumns(), $data, $this->summary($rows), $filters);
        }, str($config['short'])->slug().'-inventory-'.now()->format('Y-m-d-His').'.xls', ['Content-Type' => 'application/vnd.ms-excel; charset=UTF-8']);
    }

    public function pdf(Request $request, string $report)
    {
        $config = $this->config($report);
        $filters = $this->filters($request);
        $items = $this->itemMap($config['category']);
        $rowsQuery = $this->query($config['category'], $filters, $items);
        if ($config['category'] === 'mother_coil') {
            $this->applyMotherCoilDisplayScope($rowsQuery);
        }
        $rows = $rowsQuery->latest('transaction_date')->get()->map(fn ($row) => $this->decorate($row, $items));
        $data = $rows->map(fn ($row) => $this->reportRow($row))->all();
        $pdf = ProfessionalReportPdfService::table($config['title'], 'Detailed stock movement report', $this->pdfColumns(), $data, $this->summary($rows), $this->filterSummary($request));

        return $this->pdfResponse($pdf, str($config['short'])->slug().'-report-'.now()->format('Y-m-d-His').'.pdf');
    }

    public function receipt(string $report, InventoryTransaction $transaction)
    {
        $config = $this->config($report);
        abort_unless($transaction->stock_category === $config['category'], 404);
        $items = $this->itemMap($config['category']);
        $this->decorate($transaction->load(['productionLine', 'creator', 'weighbridgeEntry.weighbridge']), $items);
        $weights = $transaction->report_weights;
        $pdf = ProfessionalReportPdfService::receipt($config['short'].' Inventory Transaction', $transaction->reference_number, [
            'Document identity' => ['Record ID' => $transaction->report_record_id, 'Weighbridge entry' => $transaction->weighbridge_entry_id ?: '-'],
            'Material details' => ['Material' => $transaction->report_item['material'], 'Product' => $transaction->report_item['name'], 'Variant' => $transaction->report_item['variant'], 'Date' => $transaction->transaction_date->format('d M Y')],
            'Stock movement' => ['Movement' => ucfirst($transaction->movement_type), 'Quantity' => number_format((float) $transaction->quantity, 3).' '.$transaction->unit, 'Production line' => $transaction->productionLine?->name ?? 'Not applicable', 'Recorded by' => $transaction->creator?->name ?? '-'],
            'Additional information' => ['Gross weight' => $this->weight($weights['gross_weight']), 'Tare weight' => $this->weight($weights['tare_weight']), 'Net weight' => $this->weight($weights['net_weight']), 'Remarks' => $transaction->report_remarks],
        ]);

        return $this->pdfResponse($pdf, 'inventory-'.$transaction->id.'.pdf');
    }

    public function transactionPdf(string $report, InventoryTransactionGroup $transactionGroup)
    {
        $config = $this->config($report);
        $items = $this->itemMap($config['category']);
        $query = InventoryTransaction::with(['productionLine', 'creator', 'weighbridgeEntry.weighbridge', 'transactionGroup'])
            ->where('stock_category', $config['category'])
            ->where('transaction_group_id', $transactionGroup->id);
        if ($config['category'] === 'mother_coil') {
            $this->applyMotherCoilDisplayScope($query);
        }
        $rows = $query->oldest('transaction_date')->oldest()->get()->map(fn ($row) => $this->decorate($row, $items));
        abort_if($rows->isEmpty(), 404);

        $data = $rows->map(fn ($row) => $this->reportRow($row))->all();
        $filters = [
            'Transaction ID: '.$transactionGroup->transaction_id,
            'Status: '.ucfirst($transactionGroup->status),
            'Started: '.$transactionGroup->started_at?->format('d/m/Y, h:i A'),
        ];
        $pdf = ProfessionalReportPdfService::table(
            $config['short'].' Transaction Report',
            'All '.$config['short'].' entries recorded under this transaction',
            $this->pdfColumns(),
            $data,
            $this->summary($rows),
            $filters,
        );

        return $this->pdfResponse($pdf, str($config['short'])->slug().'-'.$transactionGroup->transaction_id.'.pdf');
    }

    private function config(string $report): array
    {
        abort_unless(isset(self::REPORTS[$report]), 404);

        return self::REPORTS[$report];
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'transaction_id' => ['nullable', 'string', 'max:100', 'exists:inventory_transaction_groups,transaction_id'],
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
            'item' => ['nullable', 'integer'],
            'line' => ['nullable', 'integer', 'exists:production_lines,id'],
            'movement' => ['nullable', Rule::in(['inward', 'produced', 'outward', 'used'])],
            'unit' => ['nullable', 'string', 'max:20'],
            'created_by' => ['nullable', 'integer', 'exists:users,id'],
            'min_quantity' => ['nullable', 'numeric', 'min:0'],
            'max_quantity' => ['nullable', 'numeric', 'gte:min_quantity'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
    }

    private function query(string $category, array $filters, array $items): Builder
    {
        $query = InventoryTransaction::with(['productionLine', 'creator', 'weighbridgeEntry.weighbridge', 'transactionGroup'])->where('stock_category', $category);
        if (! empty($filters['transaction_id'])) {
            $query->whereHas('transactionGroup', fn (Builder $group) => $group->where('transaction_id', $filters['transaction_id']));
        }
        if (! empty($filters['from'])) {
            $query->whereDate('transaction_date', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->whereDate('transaction_date', '<=', $filters['to']);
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
            $ids = collect($items)->filter(fn ($item) => str_contains(strtolower($item['material']), $needle))->keys();
            $query->where(function (Builder $q) use ($ids, $filters) {
                if ($ids->isNotEmpty()) {
                    $q->whereIn('item_id', $ids)->orWhereHas('weighbridgeEntry', fn (Builder $bridge) => $bridge->where('material_name', 'like', '%'.$filters['material'].'%'));
                } else {
                    $q->whereHas('weighbridgeEntry', fn (Builder $bridge) => $bridge->where('material_name', 'like', '%'.$filters['material'].'%'));
                }
            });
        }
        if (! empty($filters['variant'])) {
            $needle = strtolower($filters['variant']);
            $ids = collect($items)->filter(fn ($item) => str_contains(strtolower($item['variant'].' '.$item['details']), $needle))->keys();
            $query->whereIn('item_id', $ids->all() ?: [0]);
        }
        if (! empty($filters['product'])) {
            $needle = strtolower($filters['product']);
            $ids = collect($items)->filter(fn ($item) => str_contains(strtolower($item['name']), $needle))->keys();
            $query->whereIn('item_id', $ids->all() ?: [0]);
        }
        if (! empty($filters['item'])) {
            $query->where('item_id', $filters['item']);
        }
        if (! empty($filters['line'])) {
            $query->where('production_line_id', $filters['line']);
        }
        if (! empty($filters['movement'])) {
            $query->where('movement_type', $filters['movement']);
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
            $matchingItems = collect($items)->filter(fn ($item) => str_contains(strtolower($item['name'].' '.$item['details']), $needle))->keys();
            $query->where(function (Builder $q) use ($filters, $matchingItems) {
                $like = '%'.$filters['search'].'%';
                $q->where('record_id', 'like', $like)->orWhere('reference_number', 'like', $like)->orWhere('invoice_number', 'like', $like)->orWhere('remarks', 'like', $like)
                    ->orWhereHas('transactionGroup', fn (Builder $group) => $group->where('transaction_id', 'like', $like))
                    ->orWhereHas('weighbridgeEntry', fn (Builder $bridge) => $bridge->where('receipt_number', 'like', $like)->orWhere('truck_number', 'like', $like)->orWhere('material_name', 'like', $like));
                if ($matchingItems->isNotEmpty()) {
                    $q->orWhereIn('item_id', $matchingItems);
                }
            });
        }

        return $query;
    }

    private function itemMap(string $category): array
    {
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

        return $query->get()->mapWithKeys(function ($item) use ($category) {
            $info = match ($category) {
                'scrap' => ['name' => $item->rawMaterial?->name.' / '.$item->name, 'material' => $item->rawMaterial?->name ?? 'Archived material', 'variant' => $item->name, 'details' => 'Raw material: '.($item->rawMaterial?->name ?? 'Archived').' · Variant: '.$item->name],
                'dross' => ['name' => $item->drossType?->name.' / '.$item->name, 'material' => $item->drossType?->name ?? 'Archived dross type', 'variant' => $item->name, 'details' => 'Type: '.($item->drossType?->name ?? 'Archived').' · Dross: '.$item->name],
                'baby_product' => ['name' => $item->name, 'material' => 'Baby Coil', 'variant' => $item->name, 'details' => $item->parameters->map(fn ($p) => $p->name.': '.$p->value.($p->unit ? ' '.$p->unit : ''))->join(' · ') ?: 'Baby coil product'],
                default => ['name' => $item->name, 'material' => 'Mother Coil', 'variant' => $item->name, 'details' => 'Mother coil product'],
            };
            $info['active'] = (bool) $item->is_active;

            return [$item->id => $info];
        })->all();
    }

    private function decorate(InventoryTransaction $row, array $items): InventoryTransaction
    {
        $row->report_item = $items[$row->item_id] ?? ['name' => 'Archived item #'.$row->item_id, 'material' => 'Archived', 'variant' => 'Item #'.$row->item_id, 'details' => 'Archived master record', 'active' => false];
        $documents = $this->documentFields($row);
        $row->report_receipt = $documents['receipt'];
        $row->report_invoice = $documents['invoice'];
        $row->report_record_id = $documents['record_id'];
        $row->source_mother_coil_record_id = $row->stock_category === 'baby_product' ? $this->sourceMotherCoilRecordId($row) : null;
        $row->report_remarks = $documents['remarks'];
        $row->report_weights = $this->weightFields($row);

        return $row;
    }

    private function filterOptions(string $category, array $items): array
    {
        $recordsQuery = InventoryTransaction::with(['weighbridgeEntry:id,receipt_number', 'transactionGroup:id,transaction_id'])
            ->where('stock_category', $category);
        if ($category === 'mother_coil') {
            $this->applyMotherCoilDisplayScope($recordsQuery);
        }
        $records = $recordsQuery
            ->latest('transaction_date')
            ->get(['id', 'transaction_group_id', 'item_id', 'weighbridge_entry_id', 'record_id', 'reference_number', 'invoice_number', 'remarks', 'transaction_date', 'production_line_id', 'movement_type']);
        $values = fn (callable $callback) => $records->map($callback)->filter(fn ($value) => filled($value) && $value !== '-')->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all();

        return [
            'transaction_ids' => $values(fn ($row) => $row->transactionGroup?->transaction_id),
            'receipts' => $values(fn ($row) => $this->documentFields($row)['receipt']),
            'invoices' => $values(fn ($row) => $this->documentFields($row)['invoice']),
            'materials' => $values(fn ($row) => $items[$row->item_id]['material'] ?? null),
            'products' => $values(fn ($row) => $items[$row->item_id]['name'] ?? null),
            'variants' => $values(fn ($row) => $items[$row->item_id]['variant'] ?? null),
            'dates' => $values(fn ($row) => $row->transaction_date?->format('Y-m-d')),
            'remarks' => $values(fn ($row) => $this->documentFields($row)['remarks']),
            'line_ids' => $records->pluck('production_line_id')->filter()->unique()->values()->all(),
            'movements' => $records->pluck('movement_type')->filter()->unique()->sort()->values()->all(),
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
            'line' => $row->productionLine?->name ?? '-', 'movement' => ucfirst($row->movement_type), 'quantity' => (float) $row->quantity,
            'movement_display' => ucfirst($row->movement_type)."\n".number_format((float) $row->quantity, 3).' '.$row->unit,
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
        if (! $detectedRecordId && $row->stock_category === 'mother_coil' && $row->invoice_number
            && preg_match('/\bMC-[A-Z0-9]+(?:-[A-Z0-9]+)+\b/i', $row->invoice_number, $match)) {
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
            $mother = InventoryTransaction::query()
                ->where('stock_category', 'mother_coil')
                ->where('reference_number', $baby->reference_number.'-MC')
                ->latest('id')->first();
        } elseif ($mother && str_ends_with($mother->reference_number, '-MC')) {
            $baby = InventoryTransaction::query()
                ->where('stock_category', 'baby_product')
                ->where('reference_number', substr($mother->reference_number, 0, -3))
                ->latest('id')->first();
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

    private function applyMotherCoilDisplayScope(Builder $query): Builder
    {
        $consumedIds = $this->consumedMotherCoilRecordIds();
        $query->where(function (Builder $display) {
            $display->whereNotIn('movement_type', ['outward', 'used'])
                ->orWhereNull('remarks')
                ->orWhere('remarks', 'not like', 'Baby Inward%');
        });
        if ($consumedIds->isNotEmpty()) {
            $query->where(function (Builder $available) use ($consumedIds) {
                $available->whereNull('record_id')->orWhereNotIn('record_id', $consumedIds);
            });
        }

        return $query;
    }

    private function sourceMotherCoilRecordId(InventoryTransaction $row): ?string
    {
        if ($row->parent_record_id) return $row->parent_record_id;
        foreach ([$row->remarks, $row->invoice_number] as $value) {
            if ($value && preg_match('/\bMC-[A-Z0-9]+(?:-[A-Z0-9]+)+\b/i', $value, $match)) return strtoupper($match[0]);
        }

        return null;
    }

    private function consumedMotherCoilRecordIds()
    {
        return InventoryTransaction::query()
            ->where(function (Builder $query) {
                $query->where('stock_category', 'baby_product')
                    ->orWhere(function (Builder $mother) {
                        $mother->where('stock_category', 'mother_coil')->whereIn('movement_type', ['outward', 'used']);
                    });
            })
            ->where('remarks', 'like', 'Baby Inward%')
            ->get(['remarks', 'invoice_number'])
            ->map(fn ($row) => $this->sourceMotherCoilRecordId($row))
            ->filter()->unique()->values();
    }

    private function weight($value): string
    {
        return $value === null ? '-' : number_format((float) $value, 3).' kg';
    }

    private function pdfColumns(): array
    {
        return ['transaction' => ['label' => 'Record ID', 'width' => 88], 'date' => ['label' => 'Date', 'width' => 62], 'material' => ['label' => 'Material', 'width' => 82], 'product' => ['label' => 'Product / Variant', 'width' => 118], 'gross' => ['label' => 'Gross', 'width' => 48], 'tare' => ['label' => 'Tare', 'width' => 48], 'net' => ['label' => 'Net', 'width' => 48], 'line' => ['label' => 'Production Line', 'width' => 82], 'movement_display' => ['label' => 'Movement / Qty', 'width' => 75], 'remarks' => ['label' => 'Remarks', 'width' => 75]];
    }

    private function excelColumns(): array
    {
        return ['transaction' => ['label' => 'Record ID', 'width' => 115], 'date' => ['label' => 'Date', 'width' => 95], 'material' => ['label' => 'Material', 'width' => 105], 'product' => ['label' => 'Product', 'width' => 135], 'variant' => ['label' => 'Variant', 'width' => 115], 'gross' => ['label' => 'Gross (kg)', 'width' => 75, 'type' => 'number'], 'tare' => ['label' => 'Tare (kg)', 'width' => 75, 'type' => 'number'], 'net' => ['label' => 'Net (kg)', 'width' => 75, 'type' => 'number'], 'line' => ['label' => 'Production Line', 'width' => 110], 'movement' => ['label' => 'Movement', 'width' => 75], 'quantity' => ['label' => 'Quantity', 'width' => 85, 'type' => 'number'], 'created_by' => ['label' => 'Created By', 'width' => 95], 'remarks' => ['label' => 'Remarks', 'width' => 150]];
    }

    private function summary($rows): array
    {
        $inward = (float) $rows->whereIn('movement_type', ['inward', 'produced'])->where('unit', 'kg')->sum('quantity');
        $outward = (float) $rows->whereIn('movement_type', ['outward', 'used'])->where('unit', 'kg')->sum('quantity');

        return ['Records' => $rows->count(), 'Inward / Produced' => number_format($inward, 3).' kg', 'Outward / Used' => number_format($outward, 3).' kg', 'Net movement' => number_format($inward - $outward, 3).' kg'];
    }

    private function filterSummary(Request $request): array
    {
        $labels = ['transaction_id' => 'Transaction ID', 'material' => 'Material', 'product' => 'Product', 'variant' => 'Variant', 'from' => 'From', 'to' => 'To', 'line' => 'Production line', 'movement' => 'Movement', 'remarks' => 'Remarks'];

        return collect($labels)->filter(fn ($label, $key) => $request->filled($key))->map(fn ($label, $key) => $label.': '.$request->input($key))->values()->all();
    }

    private function pdfResponse(string $pdf, string $filename)
    {
        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$filename.'"', 'Content-Length' => strlen($pdf)]);
    }
}
