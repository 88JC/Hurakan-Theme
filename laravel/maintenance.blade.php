<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Maintenance · {{ config('app.name') }}</title>
    @include('layouts.hurakan-head')
</head>
<body class="hk-maintenance-page">
    <main>
        <svg aria-hidden="true"><use href="/themes/hurakan/icons.svg#i-wrench"></use></svg>
        <strong>{{ config('app.name') }}</strong>
        <h1>Under maintenance</h1>
        <p>{{ $message }}</p>
        @if($end)
            <time data-end="{{ $end }}">{{ date('Y-m-d H:i T', $end) }}</time>
            <script>
                const timer = document.querySelector('time');
                const deadline = Date.now() + (@json($end) - @json(now()->timestamp)) * 1000;
                function tick() {
                    const s = Math.ceil((deadline - Date.now()) / 1000);
                    if (s <= 0) return location.replace('/');
                    timer.textContent = [Math.floor(s / 3600), Math.floor(s / 60) % 60, s % 60].map(n => String(n).padStart(2, '0')).join(':');
                }
                tick();
                setInterval(tick, 1000);
            </script>
        @endif
        @guest
            <a href="{{ route('auth.login') }}">Administrator sign in</a>
        @else
            <form action="{{ route('auth.logout') }}" method="post">@csrf<button>Sign out</button></form>
        @endguest
    </main>
</body>
</html>
