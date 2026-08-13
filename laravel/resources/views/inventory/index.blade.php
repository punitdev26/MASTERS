<x-layouts.app title="Inventory · Master India">
    @php
        $activeFilters = collect(['from','to','line','category','movement','source','search'])->filter(fn ($key) => request()->filled($key))->count();
    @endphp
    <div class="inventory-page">
        <section class="master-hero inventory-hero">
            <div class="master-hero-copy"><p class="eyebrow">Stock control</p><h1>Inventory</h1><p>Filter movements, review bucket summaries and record stock activity.</p><div class="inventory-jump-links"><a href="#bucket-summary">Bucket summary</a><a href="#movement-ledger">Movement ledger</a></div></div>
            <div class="master-hero-actions"><div class="master-summary"><span>Ledger records</span><strong>{{ number_format($transactions->total()) }}</strong></div><button class="button ghost master-create-button" data-drawer-open="import-drawer"><span>⇧</span>Import opening stock</button><button class="button primary master-create-button" data-drawer-open="create-drawer"><span>＋</span>Record movement</button></div>
        </section>

        <div class="operations-strip inventory-metrics">
            <div><span class="metric-mark">BK</span><p>Stock buckets<strong>{{ $summary->count() }} grouped positions</strong></p></div>
            <div><span class="metric-mark blue">TX</span><p>Movement ledger<strong>{{ $transactions->total() }} transaction records</strong></p></div>
            <div><span class="metric-mark green">PL</span><p>Production network<strong>{{ $lines->count() }} active lines</strong></p></div>
            <div><span class="metric-mark amber">FT</span><p>Current view<strong>{{ $activeFilters ? $activeFilters.' active filters' : 'All inventory data' }}</strong></p></div>
        </div>

        <section class="inventory-filter-card">
            <div class="inventory-filter-heading"><div><span class="filter-icon">⌕</span><p><strong>Filter inventory</strong><small>Narrow the summary and ledger by date, line, category, or reference.</small></p></div><button type="button" class="filter-toggle" data-filter-toggle aria-expanded="true"><span>{{ $activeFilters ? $activeFilters.' active' : 'All records' }}</span><i>⌃</i></button></div>
            <form class="filter-bar inventory-filters" method="GET" data-filter-panel>
                <label><span>From date</span><input type="date" name="from" value="{{ request('from') }}"></label>
                <label><span>To date</span><input type="date" name="to" value="{{ request('to') }}"></label>
                <label><span>Production line</span><select name="line"><option value="">All lines</option>@foreach($lines as $line)<option value="{{ $line->id }}" @selected(request('line') == $line->id)>{{ $line->name }}</option>@endforeach</select></label>
                <label><span>Stock category</span><select name="category"><option value="">All categories</option>@foreach(\App\Models\InventoryTransaction::CATEGORIES as $key => $label)<option value="{{ $key }}" @selected(request('category') === $key)>{{ $label }}</option>@endforeach</select></label>
                <label><span>Movement</span><select name="movement"><option value="">All movements</option>@foreach(['inward' => 'Inward (+)', 'produced' => 'Produced (+)', 'outward' => 'Outward (−)', 'used' => 'Used (−)'] as $key => $label)<option value="{{ $key }}" @selected(request('movement') === $key)>{{ $label }}</option>@endforeach</select></label>
                <label><span>Source module</span><select name="source"><option value="">All modules</option>@foreach($sourceModules as $source)<option value="{{ $source }}" @selected(request('source') === $source)>{{ \App\Models\InventoryTransaction::SOURCE_MODULES[$source] ?? str($source)->replace('_',' ')->title() }}</option>@endforeach</select></label>
                <label class="search-field"><span>Search</span><input type="search" name="search" value="{{ request('search') }}" placeholder="Reference or item"></label>
                <button class="button primary filter-submit" type="submit">Apply filters</button><a href="{{ route('inventory.index') }}" class="button ghost">Reset</a>
            </form>
        </section>

        <section class="panel inventory-data-panel" id="bucket-summary">
            <div class="panel-heading inventory-panel-heading"><div><p class="eyebrow">Grouped position</p><h2>Bucket summary</h2><span>{{ $summary->count() }} stock positions in the current view</span></div><a class="button ghost small export-button" href="{{ route('inventory.export', request()->query()) }}"><b>↓</b> Export CSV</a></div>
            <div class="table-wrap"><table class="data-table inventory-table"><thead><tr><th>Stock bucket</th><th>Item / Type</th><th>Production line</th><th class="number">Inward</th><th class="number">Outward</th><th class="number">Closing stock</th></tr></thead><tbody>
                @forelse($summary as $row)<tr><td><span class="category-tag" data-category="{{ Str::slug($row['category']) }}"><i></i>{{ $row['category'] }}</span></td><td><div class="inventory-item"><strong>{{ $row['item'] }}</strong><small>Stock item</small></div></td><td><span class="line-label">{{ $row['line'] }}</span></td><td class="number positive"><span>+{{ number_format($row['inward'], 3) }}</span></td><td class="number negative"><span>−{{ number_format($row['outward'], 3) }}</span></td><td class="number closing-stock"><strong>{{ number_format($row['closing'], 3) }}</strong><small>{{ $row['unit'] }}</small></td></tr>
                @empty<tr><td colspan="6"><x-empty-state title="No matching stock" message="Adjust the filters or record a stock movement." /></td></tr>@endforelse
            </tbody></table></div>
        </section>

        <section class="panel inventory-data-panel ledger-panel" id="movement-ledger">
            <div class="panel-heading inventory-panel-heading"><div><p class="eyebrow">Transaction ledger</p><h2>Inventory movements</h2><span>Every inward, production, outward, and usage entry.</span></div><span class="record-count ledger-count">{{ $transactions->total() }} records</span></div>
            <div class="table-wrap"><table class="data-table inventory-table ledger-table"><thead><tr><th>Date</th><th>Reference</th><th>Category / Item</th><th>Production line</th><th>Source module</th><th>Movement</th><th class="number">Inventory effect</th><th>Remarks</th></tr></thead><tbody>
                @forelse($transactions as $row)@php($isMinus = in_array($row->movement_type, ['outward','used']))<tr><td><span class="transaction-date">{{ $row->transaction_date->format('d') }}<small>{{ $row->transaction_date->format('M Y') }}</small></span></td><td><strong class="reference-code">{{ $row->reference_number }}</strong></td><td><div class="inventory-item"><small>{{ \App\Models\InventoryTransaction::CATEGORIES[$row->stock_category] }}</small><strong>{{ $row->item_name }}</strong></div></td><td><span class="line-label">{{ $row->productionLine?->name ?? '—' }}</span></td><td><span class="line-label">{{ $row->source_module_label }}</span></td><td><span class="movement-badge {{ $isMinus ? 'out' : 'in' }}"><i></i>{{ ucfirst($row->movement_type) }}</span></td><td class="number {{ $isMinus ? 'negative' : 'positive' }}"><strong>{{ $isMinus ? '−' : '+' }}{{ number_format($row->quantity, 3) }}</strong><small>{{ $row->unit }}</small></td><td class="max-w-xs"><span class="remarks-text">{{ $row->remarks ?: '—' }}</span></td></tr>
                @empty<tr><td colspan="8"><x-empty-state title="No transactions found" /></td></tr>@endforelse
            </tbody></table></div>
            <div class="pagination-wrap">{{ $transactions->links() }}</div>
        </section>
    </div>

    <div class="drawer-backdrop" data-drawer-close></div>
    <aside id="import-drawer" class="drawer" aria-hidden="true">
        <form method="POST" action="{{ route('inventory.import-opening-stock') }}" class="drawer-form" enctype="multipart/form-data" data-stock-form>
            @csrf
            <div class="drawer-header"><div><p class="eyebrow">Opening stock</p><h2>Import coil stock</h2><p>Upload CSV from Excel. Mother Coil: Coil No, Alloy, Size, OD, WT. Baby Coil: Baby Coil No, Mother Coil No, Alloy, Size, OD, WT.</p></div><button type="button" class="icon-button" data-drawer-close>×</button></div>
            <div class="drawer-body grid-form">
                <label class="field full"><span>Import type *</span><select name="category" required data-stock-category><option value="mother_coil">Mother Coil opening stock</option><option value="baby_product">Baby Coil opening stock</option></select></label>
                <label class="field full"><span>Item / Product *</span><select name="item_id" required data-stock-item><option value="">Select item / type</option></select></label>
                <label class="field full"><span>Production line *</span><select name="production_line_id" required><option value="">Select production line</option>@foreach($lines as $line)<option value="{{ $line->id }}">{{ $line->name }}{{ $line->code ? ' · '.$line->code : '' }}</option>@endforeach</select></label>
                <label class="field full"><span>CSV file *</span><input type="file" name="stock_file" accept=".csv,text/csv" required></label>
                <div class="field full"><span>Templates</span><div class="drawer-actions-inline"><a class="button ghost small" href="{{ route('inventory.import-template','mother-coil') }}">Mother Coil CSV</a><a class="button ghost small" href="{{ route('inventory.import-template','baby-coil') }}">Baby Coil CSV</a></div></div>
            </div>
            <div class="drawer-footer"><button type="button" class="button ghost" data-drawer-close>Cancel</button><button class="button primary">Import stock</button></div>
        </form>
    </aside>

    @if(auth()->user()?->role !== 'staff')
        <section class="panel inventory-data-panel">
            <div class="panel-heading inventory-panel-heading"><div><p class="eyebrow">Admin reset</p><h2>Clear inventory ledger</h2><span>Deletes inventory rows and coil ID reservations. Master data stays unchanged.</span></div></div>
            <form method="POST" action="{{ route('inventory.clear') }}" class="filter-bar inventory-filters" data-danger-clear-form>
                @csrf
                @method('DELETE')
                <label class="search-field"><span>Type CLEAR INVENTORY</span><input name="confirmation" placeholder="CLEAR INVENTORY" autocomplete="off" required></label>
                <button class="button danger filter-submit" type="submit">Clear inventory</button>
            </form>
        </section>
    @endif

    <aside id="create-drawer" class="drawer" aria-hidden="true">
        <form method="POST" action="{{ route('inventory.store') }}" class="drawer-form" data-stock-form>
            @csrf
            <div class="drawer-header"><div><p class="eyebrow">Inventory ledger</p><h2>Record stock movement</h2><p>Add an inward, production, outward or usage entry.</p></div><button type="button" class="icon-button" data-drawer-close>×</button></div>
            <div class="drawer-body grid-form">
                <label class="field"><span>Transaction date *</span><input type="date" name="transaction_date" value="{{ old('transaction_date', now()->format('Y-m-d')) }}" required></label>
                <label class="field"><span>Reference number *</span><input type="text" name="reference_number" value="{{ old('reference_number', 'MI-'.now()->format('Ymd').'-'.str_pad(random_int(1,999),3,'0',STR_PAD_LEFT)) }}" required></label>
                <label class="field full"><span>Stock category *</span><select name="stock_category" required data-stock-category><option value="">Select category</option>@foreach(\App\Models\InventoryTransaction::CATEGORIES as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
                <label class="field full"><span>Item / Type *</span><select name="item_id" required data-stock-item><option value="">Choose category first</option></select></label>
                <label class="field"><span>Production line</span><select name="production_line_id"><option value="">Not applicable</option>@foreach($lines as $line)<option value="{{ $line->id }}">{{ $line->name }}</option>@endforeach</select></label>
                <label class="field"><span>Movement *</span><select name="movement_type" required><option value="inward">Inward</option><option value="produced">Produced</option><option value="outward">Outward</option><option value="used">Used</option></select></label>
                <label class="field"><span>Quantity *</span><input type="number" name="quantity" min="0.001" step="0.001" required placeholder="0.000"></label>
                <label class="field"><span>Unit *</span><select name="unit" required><option value="kg">kg</option><option value="tonne">tonne</option><option value="piece">piece</option></select></label>
                <label class="field full"><span>Remarks</span><textarea name="remarks" rows="3" placeholder="Optional operational note"></textarea></label>
            </div>
            <div class="drawer-footer"><button type="button" class="button ghost" data-drawer-close>Cancel</button><button class="button secondary" name="save_mode" value="another">Create & create another</button><button class="button primary" name="save_mode" value="close">Create movement</button></div>
        </form>
        <script type="application/json" id="stock-items-json">{!! json_encode($itemsByCategory, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) !!}</script>
    </aside>
</x-layouts.app>
