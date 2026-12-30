<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Create account | {{ config('app.name') }}</title>
    @include('layouts.hurakan-head')
    <style>
        * { box-sizing: border-box; }
        body { margin:0; padding:20px; min-height:100vh; display:grid; place-items:center; background:var(--hk-bg-ground); color:var(--hk-text); font:15px/1.5 var(--hk-font-sans); }
        h1 { margin:0; font-size:26px; }
        p { color:var(--hk-text-muted); }
        label,input,button { display:block; width:100%; }
        label { margin-bottom:14px; }
        input,button { padding:12px; margin-top:5px; border-radius:var(--hk-radius-sm); font:inherit; }
        input { color:inherit; background:var(--hk-bg-ground); border:1px solid var(--hk-border); }
        button { cursor:pointer; font-weight:bold; border:0; background:var(--hk-accent); color:var(--hk-bg-ground); }
        a { display:block; margin-top:16px; color:var(--hk-accent-text); }
        [role=alert] { color:var(--hk-danger); }
    </style>
</head>
<body>
<main class="hk-auth-box">
    <div class="auth-visual">
        <div class="hk-auth-brand"><img src="{{ app(\Pterodactyl\Services\HurakanTheme::class)->options()['logo_url'] ?: asset('themes/hurakan/public/assets/logo/hurakan-delta-color.png') }}" alt="">{{ config('app.name') }}</div>
        <img class="auth-illustration" src="{{ asset('themes/hurakan/public/assets/logo/auth-rack.svg') }}" alt="">
    </div>
    <div class="auth-content">
    <h1>Create account</h1>
    @if(session('registration_requested'))
        <p role="status">If the username and email are available, check your inbox for a link to set your password. For an existing account, use Forgot password.</p>
        <a href="{{ route('auth.forgot-password') }}">Forgot password?</a>
    @else
        <p>We'll email you a link to set your password.</p>
        @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
        <form id="register" method="post" action="{{ route('auth.hurakan.store') }}">
            @csrf
            @foreach(['name_first' => 'First name', 'name_last' => 'Last name', 'username' => 'Username', 'email' => 'Email'] as $key => $label)
                <label>{{ $label }}<input name="{{ $key }}" type="{{ $key === 'email' ? 'email' : 'text' }}" value="{{ old($key) }}" maxlength="191" required></label>
            @endforeach
            @if(config('recaptcha.enabled'))
                <script>function submitRegistration() { document.getElementById('register').submit(); }</script>
                <button class="g-recaptcha" data-sitekey="{{ config('recaptcha.website_key') }}" data-callback="submitRegistration" data-size="invisible">Create account</button>
                <script src="https://www.google.com/recaptcha/api.js" async defer></script>
            @else
                <button type="submit">Create account</button>
            @endif
        </form>
    @endif
    <a href="{{ route('auth.login') }}">Back to sign in</a>
    </div>
</main>
</body>
</html>
