<x-layouts.app title="Dashboard · Master India">
    @php
        $cards = [
            'scrap' => ['label' => 'Total Scrap Stock', 'code' => 'SC', 'tone' => 'teal', 'note' => 'Raw material + variant + line'],
            'dross' => ['label' => 'Total Dross Stock', 'code' => 'DR', 'tone' => 'amber', 'note' => 'Grouped by dross type'],
            'mother_coil' => ['label' => 'Mother Coil Stock', 'code' => 'MC', 'tone' => 'blue', 'note' => 'Available mother coil products'],
            'baby_product' => ['label' => 'Baby Product Stock', 'code' => 'BC', 'tone' => 'violet', 'note' => 'Available baby coil products'],
        ];
        $grandTotal = collect($totals)->sum();
    @endphp

    <section class="dashboard-intro">
        <div class="dashboard-heading">
            <div><p class="eyebrow">Operations command centre</p><h1>Stock overview</h1><p>Live inventory position across materials, by-products and finished coils.</p></div>
            <div class="dashboard-actions"><a href="{{ route('inventory.index') }}" class="button primary">Open inventory <span>→</span></a><a href="{{ route('baby-products.index') }}" class="button secondary">Manage products</a></div>
        </div>
        <div class="operations-strip">
            <div><span class="metric-mark">Σ</span><p>Total tracked stock<strong>{{ number_format($grandTotal, 3) }} kg</strong></p></div>
            <div><span class="metric-mark blue">PL</span><p>Production lines<strong>{{ $lineSummary->count() }} active lines</strong></p></div>
            <div><span class="metric-mark green">↗</span><p>Latest ledger activity<strong>{{ $recent->count() }} recent movements</strong></p></div>
            <div class="operations-live"><span></span><p>Inventory service<strong>Live and operational</strong></p></div>
        </div>
    </section>

    @if($pendingWeighbridgePostings > 0)
        <div class="toast error" role="alert"><span>!</span><div><p class="font-semibold">{{ $pendingWeighbridgePostings }} completed weighbridge {{ Str::plural('entry', $pendingWeighbridgePostings) }} awaiting inventory posting</p><p>Review the posting status before relying on Scrap stock.</p></div><a class="button ghost small" href="{{ route('weighbridge-reports.index', ['posting' => 'pending']) }}">Review entries</a></div>
    @endif

    <div class="stock-grid">
        @foreach($cards as $key => $card)
            <a href="{{ route('inventory.index', ['category' => $key]) }}" class="stock-card {{ $card['tone'] }}" aria-label="View {{ $card['label'] }} inventory">
                <div class="stock-card-top"><span class="stock-icon">{{ $card['code'] }}</span><span class="trend-pill">Live</span></div>
                <p>{{ $card['label'] }}</p><h2 data-counter="{{ $totals[$key] }}">{{ number_format($totals[$key], 3) }} <small>kg</small></h2>
                <div class="stock-card-footer"><span>{{ $card['note'] }}</span><strong>Explore <i>→</i></strong></div>
            </a>
        @endforeach
    </div>

    <div class="dashboard-grid">
        <section class="panel production-panel">
            <div class="panel-heading"><div><p class="eyebrow">Production visibility</p><h2>Stock by production line</h2></div><a href="{{ route('inventory.index') }}" class="text-link">Full report →</a></div>
            <div class="bar-list">
                @php $maxLine = max(1, $lineSummary->max('total') ?? 1); @endphp
                @forelse($lineSummary as $line)
                    <div class="bar-row"><div class="bar-meta"><span>{{ $line['name'] }}</span><strong>{{ number_format($line['total'], 3) }} kg</strong></div><div class="bar-track"><span style="width: {{ max(4, ($line['total'] / $maxLine) * 100) }}%"></span></div></div>
                @empty<p class="text-slate-500">No production-line stock has been recorded.</p>@endforelse
            </div>
        </section>
        <section class="panel activity-panel">
            <div class="panel-heading activity-heading"><div><p class="eyebrow">Latest activity</p><h2>Recent movements</h2></div><span class="status-badge active">Updated {{ now()->format('H:i') }}</span></div>
            <div class="activity-filters" role="group" aria-label="Filter recent movements"><button type="button" class="active" data-activity-filter="all">All</button><button type="button" data-activity-filter="in">Inbound</button><button type="button" data-activity-filter="out">Outbound</button></div>
            <div class="activity-list">
                @forelse($recent as $row)
                    @php $movementKind = in_array($row->movement_type, ['outward','used']) ? 'out' : 'in'; @endphp
                    <div class="activity-row" data-movement-kind="{{ $movementKind }}"><span class="movement-mark {{ $movementKind }}">{{ $movementKind === 'out' ? '−' : '+' }}</span><div><strong>{{ $row->item_name }}</strong><p>{{ $row->reference_number }} · {{ $row->productionLine?->name ?? 'General stock' }}</p></div><div class="activity-quantity"><strong>{{ $movementKind === 'out' ? '−' : '+' }}{{ number_format($row->quantity, 3) }}</strong><span>{{ $row->unit }}</span></div></div>
                @empty<x-empty-state title="No stock movements" message="Record your first inward or production movement." />@endforelse
            </div>
        </section>
    </div>
</x-layouts.app>
