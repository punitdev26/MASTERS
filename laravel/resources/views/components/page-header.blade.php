@props(['eyebrow' => 'Operations', 'title', 'description' => null, 'button' => null])
<div class="page-header">
    <div><p class="eyebrow">{{ $eyebrow }}</p><h1>{{ $title }}</h1>@if($description)<p>{{ $description }}</p>@endif</div>
    @if($button)<button class="button primary" data-drawer-open="create-drawer"><span>＋</span>{{ $button }}</button>@endif
</div>
