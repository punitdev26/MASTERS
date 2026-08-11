<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Master India Inventory' }}</title>
    <meta name="description" content="Master India inventory and stock management system">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script type="speculationrules">{"prefetch":[{"source":"document","where":{"selector_matches":"a.nav-item"},"eagerness":"moderate"}]}</script>
</head>
<body class="bg-slate-50 text-slate-900 antialiased" data-reopen="{{ session('reopen_create') ? '1' : '0' }}" data-has-errors="{{ $errors->any() ? '1' : '0' }}">
    <div class="app-shell">
        <div id="sidebar-overlay" class="sidebar-overlay" data-sidebar-close></div>
        <aside id="sidebar" class="sidebar" aria-label="Main navigation">
            <div class="brand-lockup">
                <div class="brand-mark">MI</div>
                <div><p class="brand-name">Master India</p><p class="brand-subtitle">Stock Control</p></div>
                <button type="button" class="sidebar-collapse" data-sidebar-collapse aria-label="Collapse navigation" title="Collapse navigation">‹</button>
            </div>
            <nav class="sidebar-nav">
                <p class="nav-label">Overview</p>
                <a href="{{ route('dashboard') }}" class="nav-item {{ request()->routeIs('dashboard') ? 'active' : '' }}"><span class="nav-dot">D</span>Dashboard</a>
                <a href="{{ route('inventory.index') }}" class="nav-item {{ request()->routeIs('inventory.*') ? 'active' : '' }}"><span class="nav-dot">I</span>Inventory</a>
                <p class="nav-label">Inventory Reports</p>
                <a href="{{ route('inventory-reports.index', 'mother-coil') }}" class="nav-item {{ request()->is('inventory-reports/mother-coil*') ? 'active' : '' }}"><span class="nav-dot">MC</span>Mother Coil Inventory</a>
                <a href="{{ route('inventory-reports.index', 'baby-coil') }}" class="nav-item {{ request()->is('inventory-reports/baby-coil*') ? 'active' : '' }}"><span class="nav-dot">BC</span>Baby Coil Inventory</a>
                <a href="{{ route('inventory-reports.index', 'dross') }}" class="nav-item {{ request()->is('inventory-reports/dross*') ? 'active' : '' }}"><span class="nav-dot">DR</span>Dross Inventory</a>
                <a href="{{ route('inventory-reports.index', 'scrap') }}" class="nav-item {{ request()->is('inventory-reports/scrap*') ? 'active' : '' }}"><span class="nav-dot">SC</span>Scrap Inventory</a>
                <a href="{{ route('dispatch-reports.index') }}" class="nav-item {{ request()->routeIs('dispatch-reports.*') ? 'active' : '' }}"><span class="nav-dot">DP</span>Dispatch Reports</a>
                <p class="nav-label">Products & Operations</p>
                <a href="{{ route('baby-products.index') }}" class="nav-item {{ request()->routeIs('baby-products.*') ? 'active' : '' }}"><span class="nav-dot">B</span>Baby Coil Products</a>
                <a href="{{ route('masters.index', 'mother-coils') }}" class="nav-item {{ request()->is('masters/mother-coils*') ? 'active' : '' }}"><span class="nav-dot">M</span>Mother Coil Products</a>
                <a href="{{ route('production-lines.index') }}" class="nav-item {{ request()->routeIs('production-lines.*') ? 'active' : '' }}"><span class="nav-dot">P</span>Production Lines</a>
                <a href="{{ route('raw-materials.index') }}" class="nav-item {{ request()->routeIs('raw-materials.*') ? 'active' : '' }}"><span class="nav-dot">R</span>Raw Materials</a>
                <a href="{{ route('masters.index', 'dross') }}" class="nav-item {{ request()->is('masters/dross') ? 'active' : '' }}"><span class="nav-dot">D</span>Dross</a>
                <a href="{{ route('masters.index', 'dross-types') }}" class="nav-item {{ request()->is('masters/dross-types*') ? 'active' : '' }}"><span class="nav-dot">T</span>Dross Types</a>
                <a href="{{ route('masters.index', 'weighbridges') }}" class="nav-item {{ request()->is('masters/weighbridges*') ? 'active' : '' }}"><span class="nav-dot">W</span>Create Weighbridge</a>
                <a href="{{ route('weighbridge-reports.index') }}" class="nav-item {{ request()->routeIs('weighbridge-reports.*') ? 'active' : '' }}"><span class="nav-dot">WR</span>Weighbridge Reports</a>
                <a href="{{ route('masters.index', 'metal-alloys') }}" class="nav-item {{ request()->is('masters/metal-alloys*') ? 'active' : '' }}"><span class="nav-dot">A</span>Metal Alloys</a>
                <p class="nav-label">Business Directory</p>
                <a href="{{ route('masters.index', 'customers') }}" class="nav-item {{ request()->is('masters/customers*') ? 'active' : '' }}"><span class="nav-dot">C</span>Customers</a>
                <a href="{{ route('masters.index', 'suppliers') }}" class="nav-item {{ request()->is('masters/suppliers*') ? 'active' : '' }}"><span class="nav-dot">S</span>Suppliers</a>
                <a href="{{ route('masters.index', 'staff') }}" class="nav-item {{ request()->is('masters/staff*') ? 'active' : '' }}"><span class="nav-dot">S</span>Staff</a>
                @if(auth()->user()->role !== 'staff')
                    <p class="nav-label">Administration</p>
                    <a href="{{ route('custom-labels.index') }}" class="nav-item {{ request()->routeIs('custom-labels.*') ? 'active' : '' }}"><span class="nav-dot">L</span>Custom Labels</a>
                @endif
            </nav>
            <div class="sidebar-user">
                <div class="avatar">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</div>
                <div class="min-w-0 flex-1"><p class="truncate text-sm font-semibold text-white">{{ auth()->user()->name }}</p><p class="truncate text-xs text-slate-400">Administrator</p></div>
                <form method="POST" action="{{ route('logout') }}">@csrf<button class="icon-button dark" title="Sign out" aria-label="Sign out">↗</button></form>
            </div>
        </aside>

        <main class="main-content">
            <header class="topbar">
                <button class="mobile-menu-button" data-sidebar-open aria-label="Open navigation">☰</button>
                <div><p class="topbar-kicker">Master India Operations</p><p class="topbar-date">{{ now()->format('l, d F Y') }}</p></div>
                <div class="topbar-actions"><span class="live-pill"><span></span>System live</span><div class="avatar light">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</div></div>
            </header>
            <div class="content-wrap">
                @if(session('success'))<div class="toast success" role="status"><span>✓</span><p>{{ session('success') }}</p><button data-dismiss>×</button></div>@endif
                @if($errors->any())<div class="toast error" role="alert"><span>!</span><div><p class="font-semibold">Please check the form</p><p>{{ $errors->first() }}</p></div><button data-dismiss>×</button></div>@endif
                {{ $slot }}
            </div>
        </main>
    </div>
</body>
</html>
