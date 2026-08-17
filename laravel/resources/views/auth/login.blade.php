<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in · Master India</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="login-page">
    <a class="login-apk-button" href="{{ route('downloads.latest-apk', ['v' => @filemtime(public_path('downloads/master-india-latest.apk')) ?: time()]) }}" download>
        <span>↓</span> Latest APK
    </a>
    <div class="login-grid">
        <section class="login-story">
            <div class="login-brand"><span>MI</span>Punit ERP × Masters India Pvt. Ltd.</div>
            <div class="max-w-xl">
                <p class="eyebrow light">Inventory control, made clear</p>
                <h1>Know what is in stock.<br><em>Act with confidence.</em></h1>
                <p class="login-copy">A single operational workspace for scrap, dross, mother coils, baby products and production-line visibility.</p>
            </div>
            <div class="login-metrics"><div><strong>4</strong><span>Live stock buckets</span></div><div><strong>10</strong><span>Connected master screens</span></div><div><strong>1</strong><span>Reliable source of truth</span></div></div>
        </section>
        <section class="login-panel">
            <form class="login-card" method="POST" action="{{ route('login.submit') }}">
                @csrf
                <div class="brand-mark large">MI</div>
                <p class="eyebrow">Secure workspace</p>
                <h2>Welcome back</h2>
                <p class="login-partnership">Punit ERP <strong>×</strong> Masters India Pvt. Ltd.</p>
                <p class="text-slate-500">Sign in to manage Masters India operations.</p>
                @if($errors->any())<div class="form-alert">{{ $errors->first() }}</div>@endif
                <label class="field"><span>Email address</span><input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required autofocus placeholder="admin@masterindia.in"></label>
                <label class="field"><span>Password</span><input type="password" name="password" autocomplete="current-password" required placeholder="Enter your password"></label>
                <label class="check-row"><input type="checkbox" name="remember" value="1"><span>Keep me signed in on this device</span></label>
                <button class="button primary wide" type="submit">Sign in securely <span>→</span></button>
                <p class="login-help">Need access? Contact your system administrator.</p>
            </form>
        </section>
    </div>
</body>
</html>
