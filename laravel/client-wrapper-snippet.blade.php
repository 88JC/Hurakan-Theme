@include('layouts.hurakan-icons')
@php
    $hk = app(\Pterodactyl\Contracts\Repository\SettingsRepositoryInterface::class);
    $ui = app(\Pterodactyl\Services\HurakanTheme::class)->options();
    unset($ui['maintenance'], $ui['message'], $ui['until']);
    $ui['layout'] = $hk->get('hurakan::server_list', 'cards');
    $ui['user'] = auth()->id();
    if (!$ui['user']) {
        $ui['links'] = [];
        $ui['notifications'] = '0';
    }
    $wallpaper = $hk->get('hurakan::background_url', '');
    if (request()->is('auth/*') && $ui['login_url']) $wallpaper = $ui['login_url'];
@endphp
<script id="hk-options" type="application/json">@json($ui)</script>
<meta name="hurakan-background" content="{{ $wallpaper }}">
{{-- Set the palette before the first paint, including while React is loading. --}}
<style>
    html { background-color:#080a14; color-scheme:dark; }
    html body { background-color:var(--hk-bg-ground, #080a14) !important; color:var(--hk-text, #eef0f8); }
</style>
<script>
    @include('layouts.hurakan-init')
</script>
@if(auth()->guest() && (string) $hk->get('hurakan::registration', '0') === '1')
    <meta name="hurakan-registration" content="{{ route('auth.hurakan.register') }}">
@endif
<link rel="preload" as="image" href="{{ asset('themes/hurakan/public/assets/logo/hurakan-delta-color.png') }}">
<script defer src="{{ asset('themes/hurakan/src/js/background.js') }}?v=3"></script>
<script defer src="{{ asset('themes/hurakan/src/js/theme.js') }}?v=6"></script>
@if(request()->is('server/*') && $ui['font_family'] !== 'mono')
    <link rel="preload" as="font" type="font/woff2" crossorigin href="{{ asset('themes/hurakan/fonts/'.($ui['font_family'] === 'fira' ? 'fira-code' : 'jetbrains-mono').'.woff2') }}">
@endif
<link rel="stylesheet" href="{{ asset('themes/hurakan/src/css/tokens.css') }}?v=6">
<link rel="stylesheet" href="{{ asset('themes/hurakan/src/css/pterodactyl.css') }}?v=12">
@if(request()->is('admin', 'admin/*'))
    <link rel="stylesheet" href="{{ asset('themes/hurakan/font-awesome/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('themes/hurakan/src/css/admin-panel.css') }}?v=34">
    <script defer src="{{ asset('themes/hurakan/src/js/admin-navigation.js') }}?v=5"></script>
@else
    <link rel="stylesheet" href="{{ asset('themes/hurakan/src/css/shared.css') }}?v=3">
    <link rel="stylesheet" href="{{ asset('themes/hurakan/src/css/editor.css') }}?v=7">
    <link rel="stylesheet" href="{{ asset('themes/hurakan/src/css/client.css') }}?v=34">
@endif
<link rel="stylesheet" href="{{ asset('themes/hurakan/src/css/preferences.css') }}?v=10">
<style>
    :root {
        @auth
            --hk-mobile-user: @json(Auth::user()->username);
        @endauth
        --hk-radius: {{ max(4, min(18, (int) $hk->get('hurakan::border_radius', 10))) }}px;
        --hk-nav-width: {{ $hk->get('hurakan::wide_rail', false) ? '1440px' : '1200px' }};
    }
    @if($hk->get('hurakan::server_list', 'cards') === 'list')
        #app .hk-card { padding-block: 10px; margin-block: 4px; }
        @media(min-width:1100px){#app .hk-card {grid-template-columns:minmax(0,1fr) minmax(0,2fr);align-items:center;}}
    @endif
    @if(!$hk->get('hurakan::colored_power', true))
        #app .hk-live .self-end button[data-signal] {
            background: var(--hk-btn-bg);
            border-color: var(--hk-border-subtle);
            color: var(--hk-text);
        }
        #app .hk-live .self-end button[data-signal]:hover:enabled { background: var(--hk-btn-hover); }
    @endif
    @if(!$hk->get('hurakan::show_graphs', true))
        #app .hk-live .hk-detail-graphs, #app .hk-live .hk-terminal-bar .hk-chart-toggle { display: none; }
    @endif
</style>
