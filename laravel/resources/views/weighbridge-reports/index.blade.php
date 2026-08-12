<x-layouts.app title="Weighbridge Reports · Master India">
    @php
        $activeFilters = collect(['from','to','weighbridge','status','posting','search','min_net','max_net'])->filter(fn ($key) => request()->filled($key))->count();
    @endphp
    <div class="weighbridge-report-page">
        <section class="master-hero report-hero">
            <div class="master-hero-copy">
                <p class="eyebrow">Weighbridge control</p>
                <h1>Weighbridge Reports</h1>
                <p>Track every truck entry and exit, monitor live status, and download verified weight receipts.</p>
            </div>
            <div class="master-hero-actions">
                <div class="master-summary"><span>Report records</span><strong>{{ number_format($entries->total()) }}</strong></div>
                <a class="button primary" href="{{ route('weighbridge-reports.export', request()->query()) }}"><span>↓</span> Export report</a>
            </div>
        </section>

        <section class="weighbridge-stats" aria-label="Live truck statistics">
            <article><span class="stat-icon teal">TR</span><div><small>Total entries</small><strong>{{ number_format($stats['total']) }}</strong><p>All recorded trucks</p></div></article>
            <article><span class="stat-icon blue">IN</span><div><small>Currently inside</small><strong>{{ number_format($stats['inside']) }}</strong><p>Entry saved, exit pending</p></div></article>
            <article><span class="stat-icon amber">WT</span><div><small>Weighing pending</small><strong>{{ number_format($stats['weighing']) }}</strong><p>Weight capture incomplete</p></div></article>
            <article><span class="stat-icon green">EX</span><div><small>Exit completed</small><strong>{{ number_format($stats['completed']) }}</strong><p>Completed movements</p></div></article>
            <article><span class="stat-icon {{ $stats['posting_pending'] ? 'amber' : 'green' }}">IP</span><div><small>Inventory posting</small><strong>{{ number_format($stats['posted']) }} posted</strong><p>{{ number_format($stats['posting_pending']) }} awaiting posting</p></div></article>
            <article><span class="stat-icon violet">KG</span><div><small>Total net weight</small><strong>{{ number_format($stats['net_weight'], 3) }}</strong><p>kg across all records</p></div></article>
        </section>

        <section class="inventory-filter-card report-filter-card">
            <div class="inventory-filter-heading">
                <div><span class="filter-icon">⌕</span><p><strong>Detailed report filters</strong><small>Search truck, receipt, party, material, dates, weighbridge, status, or net-weight range.</small></p></div>
                <span class="record-count">{{ $activeFilters ? $activeFilters.' active filters' : 'All records' }}</span>
            </div>
            <form method="GET" class="report-filter-grid">
                <label><span>From date</span><input type="date" name="from" value="{{ request('from') }}"></label>
                <label><span>To date</span><input type="date" name="to" value="{{ request('to') }}"></label>
                <label><span>Weighbridge</span><select name="weighbridge"><option value="">All weighbridges</option>@foreach($weighbridges as $bridge)<option value="{{ $bridge->id }}" @selected(request('weighbridge') == $bridge->id)>{{ $bridge->name }} · {{ $bridge->area }}</option>@endforeach</select></label>
                <label><span>Truck status</span><select name="status"><option value="">All statuses</option>@foreach(\App\Models\WeighbridgeEntry::STATUSES as $key => $label)<option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>@endforeach</select></label>
                <label><span>Inventory posting</span><select name="posting"><option value="">All posting states</option><option value="posted" @selected(request('posting') === 'posted')>Posted</option><option value="pending" @selected(request('posting') === 'pending')>Pending</option><option value="not_ready" @selected(request('posting') === 'not_ready')>Not ready</option><option value="not_required" @selected(request('posting') === 'not_required')>Not required</option></select></label>
                <label><span>Minimum net (kg)</span><input type="number" min="0" step="0.001" name="min_net" value="{{ request('min_net') }}" placeholder="0.000"></label>
                <label><span>Maximum net (kg)</span><input type="number" min="0" step="0.001" name="max_net" value="{{ request('max_net') }}" placeholder="Any weight"></label>
                <label class="report-search"><span>Search all details</span><input type="search" name="search" value="{{ request('search') }}" placeholder="Truck, receipt, driver, phone, party, material or remark"></label>
                <button class="button primary" type="submit">Apply filters</button>
                <a class="button ghost" href="{{ route('weighbridge-reports.index') }}">Reset</a>
            </form>
        </section>

        <section class="panel flush report-table-panel">
            <div class="panel-heading report-table-heading">
                <div><p class="eyebrow">Truck transaction ledger</p><h2>Entry and exit records</h2><span>{{ number_format($entries->total()) }} records match the current filters.</span></div>
                <span class="live-pill"><span></span>Live report</span>
            </div>
            <div class="table-wrap">
                <table class="data-table weighbridge-table">
                    <thead><tr><th class="weighbridge-pdf-column">PDF</th><th>Receipt</th><th>Truck</th><th class="entry-exit-column">Entry & Exit</th><th>Weighbridge</th><th>Party / Material</th><th class="number">Gross</th><th class="number">Tare</th><th class="number">Net weight</th><th>Status</th><th>Inventory</th></tr></thead>
                    <tbody>
                    @forelse($entries as $entry)
                        <tr>
                            <td class="weighbridge-pdf-column"><a class="receipt-download" href="{{ route('weighbridge-reports.receipt', $entry) }}" title="Download PDF receipt" aria-label="Download PDF receipt for {{ $entry->receipt_number }}"><span>PDF</span>↓</a></td>
                            <td><div class="report-primary receipt-value"><strong>{{ $entry->receipt_number }}</strong><span>Receipt number</span></div></td>
                            <td><div class="report-primary truck-value"><strong>{{ $entry->truck_number }}</strong>@if($entry->driver_name)<span>{{ $entry->driver_name }}</span>@endif @if($entry->driver_phone)<small>{{ $entry->driver_phone }}</small>@endif</div></td>
                            <td class="entry-exit-column"><div class="time-stack"><span><b>IN</b>{{ $entry->entry_at->format('d M Y, h:i A') }}</span><span class="{{ $entry->exit_at ? 'done' : 'pending' }}"><b>OUT</b>{{ $entry->exit_at?->format('d M Y, h:i A') ?? 'Exit pending' }}</span></div></td>
                            <td><div class="report-primary"><strong>{{ $entry->weighbridge?->name ?? 'Not assigned' }}</strong><span>{{ $entry->weighbridge?->area ?? '—' }}</span></div></td>
                            <td><div class="report-primary"><strong>{{ $entry->party_name ?: '—' }}</strong><span>{{ $entry->material_name ?: 'Material not specified' }}</span></div></td>
                            <td class="number weight-cell"><strong>{{ $entry->gross_weight === null ? '—' : number_format((float)$entry->gross_weight, 3) }}</strong><small>kg</small></td>
                            <td class="number weight-cell"><strong>{{ $entry->tare_weight === null ? '—' : number_format((float)$entry->tare_weight, 3) }}</strong><small>kg</small></td>
                            <td class="number weight-cell net"><strong>{{ $entry->net_weight === null ? '—' : number_format((float)$entry->net_weight, 3) }}</strong><small>kg</small></td>
                            <td><span class="truck-status {{ $entry->status }}"><i></i>{{ \App\Models\WeighbridgeEntry::STATUSES[$entry->status] ?? ucfirst($entry->status) }}</span></td>
                            <td><span class="truck-status {{ $entry->inventory_posting_status === 'posted' ? 'completed' : ($entry->inventory_posting_status === 'pending' ? 'weighing' : 'inside') }}"><i></i>{{ str($entry->inventory_posting_status)->replace('_', ' ')->title() }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="11"><x-empty-state title="No truck entries found" message="Sync entries from the app or adjust the report filters." /></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $entries->links() }}</div>
        </section>
    </div>
</x-layouts.app>
