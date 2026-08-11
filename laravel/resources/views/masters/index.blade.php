<x-layouts.app :title="$definition['title'].' · Master India'">
    @php
        $tableFields = collect($definition['fields'])->filter(fn ($field) => $field['show_in_table'] ?? true);
        $payloadFields = collect($definition['fields'])->filter(fn ($field) => $field['show_in_payload'] ?? true)->keys()->all();
    @endphp
    <div class="master-page">
        <section class="master-hero">
            <div class="master-hero-copy"><p class="eyebrow">Master data</p><h1>{{ $definition['title'] }}</h1><p>{{ $definition['subtitle'] }}</p></div>
            <div class="master-hero-actions">
                <div class="master-summary"><span>Total records</span><strong>{{ number_format($records->total()) }}</strong></div>
                <button class="button primary master-create-button" data-drawer-open="create-drawer"><span>＋</span>Create {{ $definition['singular'] }}</button>
            </div>
        </section>

        <div class="master-toolbar">
            <form method="GET" class="master-search" data-master-search>
                <span class="master-search-icon">⌕</span>
                <input type="search" name="search" value="{{ request('search') }}" placeholder="Search {{ strtolower($definition['title']) }}" aria-label="Search {{ strtolower($definition['title']) }}" data-master-search-input>
                @if(request('search'))<a href="{{ route('masters.index', $type) }}" class="master-search-clear" aria-label="Clear search">×</a>@endif
                <button>Search</button>
            </form>
            <div class="master-toolbar-note"><span class="status-dot"></span>{{ $records->count() }} shown <kbd>/</kbd> Search</div>
        </div>

        <section class="panel flush master-record-panel">
            <div class="master-panel-top"><div><span>Directory</span><strong>{{ $definition['title'] }}</strong></div><p>Manage active records and details</p></div>
            <div class="table-wrap"><table class="data-table master-table"><thead><tr>
                @foreach($tableFields as $field)<th>{{ $field['label'] }}</th>@endforeach<th>Status</th><th>Created</th><th class="actions">Actions</th>
            </tr></thead><tbody>
                @forelse($records as $record)
                    @php
                        $payload = $record->only($payloadFields);
                        $payload['id'] = $record->id;
                        $payload['is_active'] = $record->is_active;
                    @endphp
                    <tr>
                        @foreach($tableFields as $name => $field)
                            <td>
                                @if($name === 'dross_type_id')
                                    <strong>{{ $record->drossType?->name }}</strong>
                                @elseif($name === 'address')
                                    <span class="line-clamp-2">{{ $record->$name ?: '—' }}</span>
                                @elseif($name === 'name')
                                    <div class="name-cell"><span class="mini-avatar">{{ strtoupper(substr($record->$name, 0, 2)) }}</span><div><strong>{{ $record->$name }}</strong><small>{{ $definition['singular'] }} record</small></div></div>
                                @else
                                    {{ $record->$name ?: '—' }}
                                @endif
                            </td>
                        @endforeach
                        <td><span class="status-badge {{ $record->is_active ? 'active' : 'inactive' }}"><i></i>{{ $record->is_active ? 'Active' : 'Inactive' }}</span></td>
                        <td><span class="master-date">{{ $record->created_at->format('d M Y') }}</span></td>
                        <td class="actions"><div class="row-actions"><button class="icon-button edit" title="Edit {{ $record->name }}" aria-label="Edit {{ $record->name }}" data-edit-record data-record="{{ json_encode($payload) }}" data-action="{{ route('masters.update', [$type, $record->id]) }}">✎</button><form method="POST" action="{{ route('masters.destroy', [$type, $record->id]) }}" class="inline" data-confirm-form>@csrf @method('DELETE')<button class="icon-button danger" title="Delete {{ $record->name }}" aria-label="Delete {{ $record->name }}">×</button></form></div></td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $tableFields->count() + 3 }}"><x-empty-state :title="'No '.$definition['title'].' yet'" :message="'Create the first '.$definition['singular'].' to get started.'" /></td></tr>
                @endforelse
            </tbody></table></div>
            <div class="pagination-wrap">{{ $records->links() }}</div>
        </section>
    </div>

    <div class="drawer-backdrop" data-drawer-close></div>
    <aside id="create-drawer" class="drawer" aria-hidden="true">
        <form method="POST" action="{{ route('masters.store', $type) }}" class="drawer-form" data-master-form data-create-action="{{ route('masters.store', $type) }}">@csrf
            <div data-method-slot></div>
            <div class="drawer-header"><div><p class="eyebrow">Master data</p><h2 data-form-title>Create {{ $definition['singular'] }}</h2><p>Complete the details below. Fields marked * are required.</p></div><button type="button" class="icon-button" data-drawer-close>×</button></div>
            <div class="drawer-body grid-form">
                @foreach($definition['fields'] as $name => $field)
                    <label class="field {{ $field['type'] === 'textarea' ? 'full' : '' }}"><span>{{ $field['label'] }} @if($field['required'])*@endif</span>
                        @if($field['type'] === 'select')
                            <select name="{{ $name }}" @required($field['required'])><option value="">Select {{ strtolower($field['label']) }}</option>@foreach($field['options'] as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach</select>
                        @elseif($field['type'] === 'textarea')
                            <textarea name="{{ $name }}" rows="4"></textarea>
                        @else
                            <input type="{{ $field['type'] }}" name="{{ $name }}" @required($field['required']) maxlength="{{ $field['type'] === 'password' ? 72 : 120 }}" @if($field['type'] === 'password') minlength="8" autocomplete="new-password" placeholder="Minimum 8 characters; leave blank to keep current" @endif>
                        @endif
                    </label>
                @endforeach
                <label class="switch-row full"><div><strong>{{ $type === 'staff' ? 'Login enabled' : 'Active record' }}</strong><span>{{ $type === 'staff' ? 'Allows this staff member to sign in to the application' : 'Available for new transactions and selections' }}</span></div><input type="checkbox" name="is_active" value="1" checked><i></i></label>
            </div>
            <div class="drawer-footer"><button type="button" class="button ghost" data-drawer-close>Cancel</button><button class="button secondary" name="save_mode" value="another" data-another-button>Create & create another</button><button class="button primary" name="save_mode" value="close" data-submit-label>Create {{ $definition['singular'] }}</button></div>
        </form>
    </aside>
</x-layouts.app>
