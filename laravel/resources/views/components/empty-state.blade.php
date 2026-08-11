@props(['title' => 'No records yet', 'message' => 'Create the first record to get started.'])
<div class="empty-state"><div class="empty-icon">＋</div><h3>{{ $title }}</h3><p>{{ $message }}</p><button class="button secondary" data-drawer-open="create-drawer">Create record</button></div>
