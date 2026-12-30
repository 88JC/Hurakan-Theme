@php($favicon = app(\Pterodactyl\Services\HurakanTheme::class)->options()['favicon_url'] ?: asset('themes/hurakan/public/assets/logo/hurakan-delta-color.png'))
<link rel="icon" href="{{ $favicon }}">
<link rel="apple-touch-icon" href="{{ $favicon }}">
<link rel="manifest" href="{{ asset('themes/hurakan/manifest.json') }}">
