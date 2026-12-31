<?php

// Run from the theme directory with the same PHP CLI used by the Panel.
if (PHP_SAPI !== 'cli') {
    exit;
}

function readSource(string $path): string
{
    $source = file_get_contents($path);
    if ($source === false) {
        throw new RuntimeException("Cannot read $path");
    }
    return $source;
}

function insertOnce(string $source, string $anchor, string $addition): string
{
    if (substr_count($source, $addition) === 1) {
        return $source;
    }
    if (substr_count($source, $anchor) !== 1 || strpos($source, $addition) !== false) {
        throw new RuntimeException("Unexpected Panel layout near $anchor");
    }
    return str_replace($anchor, $addition . "\n" . $anchor, $source);
}

function putFile(string $path, string $data): void
{
    $dir = dirname($path);
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        throw new RuntimeException("Cannot create $dir");
    }
    if (file_put_contents($path, $data, LOCK_EX) !== strlen($data)) {
        throw new RuntimeException("Cannot write $path");
    }
}

$root = realpath($argv[1] ?? '/var/www/pterodactyl');
if (!$root || !is_file("$root/artisan") || !is_dir("$root/public") || !is_file("$root/composer.json")) {
    fwrite(STDERR, "Expected a Pterodactyl Panel installation.\n");
    exit(1);
}

$client = 'resources/views/templates/wrapper.blade.php';
$admin = 'resources/views/layouts/admin.blade.php';
// Release archives may report "canary" and share an outdated changelog.
$composer = json_decode(readSource("$root/composer.json"), true, 512, JSON_THROW_ON_ERROR);
if (($composer['name'] ?? '') !== 'pterodactyl/panel' || !is_file("$root/$client")) {
    throw new RuntimeException('Unrecognized Panel source.');
}
$framework = $composer['require']['laravel/framework'] ?? '';
$wrapper = readSource("$root/$client");
if (strpos($wrapper, '$theme->htmlAttributes()') !== false && strpos($wrapper, '$asset::STYLESHEET_ENTRY') !== false) {
    $mode = 'palette-v2';
} elseif (is_file("$root/$admin") && preg_match('/^[~^][78]\./', $framework)) {
    $mode = 'palette-legacy';
} elseif (is_file("$root/$admin") && is_file("$root/webpack.config.js") && is_file("$root/yarn.lock")
    && preg_match('/^[~^](9|10|11|12)\./', $framework)) {
    $mode = 'react';
} else {
    throw new RuntimeException('Unsupported Panel architecture. No changes made.');
}
if (($argv[2] ?? '') === '--mode') {
    echo $mode . PHP_EOL;
    exit;
}
if ($mode !== 'react') {
    echo "Hurakan $mode: appearance only. No custom admin controls, mail or authentication changes.\n";
    $css = readSource(__DIR__ . "/production/$mode.css");
    $changes = ["public/themes/hurakan/$mode.css" => $css];
    foreach ($mode === 'palette-v2' ? [$client] : [$client, $admin] as $layout) {
        $html = readSource("$root/$layout");
        $tag = '<link rel="stylesheet" href="{{ asset(\'themes/hurakan/' . $mode . '.css\') }}">';
        $changes[$layout] = insertOnce($html, '</head>', $tag);
    }
    require __DIR__ . '/production/write-install.php';
    if (($argv[2] ?? '') !== '--managed') {
        echo "Run php artisan view:clear in the Panel directory.\n";
    }
    exit;
}
$routes = 'routes/admin.php';
$head = "        @include('layouts.hurakan-head')";
$body = "        @include('layouts.hurakan-announcement')";
$menu = <<<'BLADE'
                        <li class="{{ request()->routeIs('admin.hurakan.*') ? 'active' : '' }}">
                            <a href="{{ route('admin.hurakan.index') }}"><i class="fa fa-paint-brush"></i> <span>Hurakan Theme</span></a>
                        </li>
BLADE;
$actions = <<<'PHP'
Route::get('/hurakan', [Admin\HurakanAdminController::class, 'index'])->name('admin.hurakan.index');
Route::patch('/hurakan', [Admin\HurakanAdminController::class, 'update'])->name('admin.hurakan.update');
PHP;

$changes = [];
$navIcons = [];
foreach ([
    'home'=>'home', 'wrench'=>'sliders', 'gamepad'=>'code', 'database'=>'database',
    'globe'=>'globe', 'sitemap'=>'node', 'server'=>'servers', 'users'=>'users',
    'magic'=>'mount', 'th-large'=>'layers', 'paint-brush'=>'palette',
] as $originalIcon => $glyph) {
    $navIcons['<i class="fa fa-' . $originalIcon . '"></i> <span>'] =
        '<svg class="hk-nav-icon" aria-hidden="true"><use href="/themes/hurakan/icons.svg#i-' . $glyph . '"></use></svg> <span>';
}
$navIcons['<span class="sr-only">Toggle navigation</span>'] =
    '<svg class="hk-nav-icon" aria-hidden="true"><use href="/themes/hurakan/icons.svg#i-columns"></use></svg> <span class="sr-only">Toggle navigation</span>';
$legacyNavHeading = <<<'BLADE'
<div class="hk-nav-heading">
                        <span>NAVIGATION</span>
                        <button type="button" data-toggle="push-menu" aria-label="Toggle navigation">
                            <svg aria-hidden="true"><use href="/themes/hurakan/icons.svg#i-columns"></use></svg>
                        </button>
                    </div>
                    <ul class="sidebar-menu">
BLADE;
$navIcons['<li class="header">BASIC ADMINISTRATION</li>'] = <<<'BLADE'
<li class="hk-nav-heading">
                            <span>BASIC ADMINISTRATION</span>
                            <button type="button" aria-label="Toggle navigation">
                                <svg aria-hidden="true"><use href="/themes/hurakan/icons.svg#i-columns"></use></svg>
                            </button>
                        </li>
BLADE;
$navIcons['<i class="fa fa-server"></i></a>'] = '<svg class="hk-header-icon" aria-hidden="true"><use href="/themes/hurakan/icons.svg#i-servers"></use></svg></a>';
$navIcons['<i class="fa fa-sign-out"></i></a>'] = '<svg class="hk-header-icon" aria-hidden="true"><use href="/themes/hurakan/icons.svg#i-logout"></use></svg></a>';
$navIcons['title="Exit Admin Control"'] = 'title="Dashboard" aria-label="Dashboard"';
$navIcons['title="Logout"'] = 'title="Sign Out" aria-label="Sign Out"';
$navIcons['<a href="{{ route(\'account\') }}">'] = '<a href="{{ route(\'account\') }}" data-toggle="tooltip" data-placement="bottom" title="Account Settings">';
foreach ([$admin, $client, $routes] as $file) {
    $source = readSource("$root/$file");
    $lf = str_replace("\r\n", "\n", $source);
    // Normalize our own markup before checking for manual edits or moving menu entries.
    if ($file === $admin) {
        $lf = str_replace($legacyNavHeading, '<ul class="sidebar-menu">', $lf);
        $lf = strtr($lf, array_flip($navIcons));
    }
    $manualCheck = $file === $admin ? str_replace('src="/themes/hurakan/avatar.svg"', '', $lf) : $lf;
    if (str_contains($manualCheck, 'themes/hurakan/') || str_contains($lf, 'hurakan::') ||
        (str_contains($lf, 'admin.hurakan.') && !str_contains($lf, $file === $routes ? $actions : $menu))) {
        throw new RuntimeException("Existing manual Hurakan integration in $file. Review it before installing.");
    }
    if ($file === $routes) {
        if (!str_contains($lf, 'use Pterodactyl\Http\Controllers\Admin;')) {
            throw new RuntimeException('Missing admin controller import');
        }
        $lf = insertOnce($lf, "Route::get('/', [Admin\BaseController::class", $actions);
        $lf = preg_replace('~^Route::(?:get|post)\(\'/hurakan/(?:search|tools/\{page\})\', \[Admin\\\\HurakanToolsController::class,[^\n]*\n~m', '', $lf);
        $lf = insertOnce($lf, "Route::get('/', [Admin\BaseController::class", <<<'PHP'
Route::post('/hurakan/mail', [Admin\HurakanAdminController::class, 'mail'])->middleware('throttle:10,1')->name('admin.hurakan.mail');
PHP);
    } else {
        // Both stock layouts declare multiple icons. Keep the originals on disk for rollback.
        $lf = preg_replace('~^\h*<(?:link rel="(?:apple-touch-icon|icon|manifest|mask-icon|shortcut icon)"|meta name="msapplication-config")[^>]*"/favicons/[^"]+"[^>]*>\h*\n~m', '', $lf);
        $lf = str_replace('<meta name="theme-color" content="#0e4688">', '<meta name="theme-color" content="#131729">', $lf);
        $lf = insertOnce($lf, '    </head>', $head);
        if ($file === $client) {
            $lf = insertOnce($lf, "        @section('content')", $body);
        } else {
            $lf = insertOnce($lf, '            <aside class="main-sidebar">', "            @include('layouts.hurakan-dock')");
            $group = '                        <li class="header">HURAKAN</li>' . "\n" . $menu;
            // Move the theme entry from Basic Administration on existing installs.
            if (!str_contains($lf, $group)) {
                $lf = str_replace($menu . "\n", '', $lf);
                $lf = insertOnce($lf, "                    </ul>\n                </section>\n            </aside>", $group);
            }
            $lf = str_replace("                        @include('admin.hurakan-tool-links')\n", '', $lf);
            $lf = str_replace('<span class="hidden-xs">{{ Auth::user()->name_first }} {{ Auth::user()->name_last }}</span>',
                '<span class="hidden-xs">{{ Auth::user()->username }}</span>', $lf);
        }
    }
    if ($file === $client) {
        // The two stock font imports block first paint even when the theme uses system fonts.
        $lf = str_replace([
            "            @import url('//fonts.googleapis.com/css?family=Rubik:300,400,500&display=swap');\n",
            "            @import url('//fonts.googleapis.com/css?family=IBM+Plex+Mono|IBM+Plex+Sans:500&display=swap');\n",
        ], '', $lf);
        $lf = str_replace("        <style>\n        </style>\n", '', $lf);
    }
    if ($file === $admin) {
        $lf = str_replace('https://www.gravatar.com/avatar/{{ md5(strtolower(Auth::user()->email)) }}?s=160', '/themes/hurakan/avatar.svg', $lf);
        $lf = str_replace('            <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">' . "\n", '', $lf);
        $credit = "                @include('layouts.hurakan-footer')";
        $original = '                Copyright &copy; 2015 - {{ date(\'Y\') }} <a href="https://pterodactyl.io/">Pterodactyl Software</a>.';
        $lf = str_replace($original . "\n" . $credit, $original, $lf);
        if (!str_contains($lf, $credit) && substr_count($lf, $original) !== 1) {
            throw new RuntimeException('Unexpected admin footer');
        }
        $lf = str_replace($original, $credit, $lf);
    }
    if ($file === $admin && !str_contains($lf, 'hk-original-overview')) {
        $slot = "                    @yield('content')";
        if (substr_count($lf, $slot) !== 1) {
            throw new RuntimeException('Unexpected admin content slot');
        }
        $lf = str_replace($slot, <<<'BLADE'
                    @if(request()->routeIs('admin.index'))
                        <div id="hk-original-overview">@yield('content')</div>
                        @include('admin.hurakan-overview')
                    @else
                        @yield('content')
                    @endif
BLADE, $lf);
    }
    if ($file === $admin) $lf = strtr($lf, $navIcons);
    $changes[$file] = str_contains($source, "\r\n") ? str_replace("\n", "\r\n", $lf) : $lf;
}

// Retire the optional admin tools on upgrades, using the regular backup plan.
if (is_file("$root/app/Services/HurakanTools.php")) {
    $console = 'app/Console/Kernel.php';
    $changes[$console] = preg_replace('~^\h*\$schedule->command\(\'hurakan:check\'\)->everyMinute\(\)->withoutOverlapping\(15\)->runInBackground\(\);\R~m', '', readSource("$root/$console"));
    foreach ([
        'app/Services/HurakanTools.php',
        'app/Console/Commands/HurakanCheck.php',
        'app/Http/Controllers/Admin/HurakanToolsController.php',
        'resources/views/admin/hurakan-tools.blade.php',
        'resources/views/admin/hurakan-tool-links.blade.php',
        'resources/views/admin/hurakan-extensions.blade.php',
        'public/themes/hurakan/src/js/tools.js',
        'public/themes/hurakan/src/css/tools.css',
    ] as $retired) {
        $changes[$retired] = null;
    }
}
$kernel = 'app/Http/Kernel.php';
$changes[$kernel] = insertOnce(readSource("$root/$kernel"), '            LanguageMiddleware::class,',
    '            \Pterodactyl\Http\Middleware\HurakanMaintenance::class, // Web');
$changes[$kernel] = insertOnce($changes[$kernel], '            SubstituteClientBindings::class,',
    '            \Pterodactyl\Http\Middleware\HurakanMaintenance::class, // Client API');
$base = 'routes/base.php';
$changes[$base] = insertOnce(readSource("$root/$base"), "Route::get('/{react}'",
    "Route::get('/hurakan/notifications', Base\\HurakanNotifications::class)->name('hurakan.notifications');");
$changes[$base] = insertOnce($changes[$base], "Route::get('/{react}'", <<<'PHP'
Route::match(['get','post'], '/hurakan/devices', [\Pterodactyl\Services\HurakanDevices::class, 'manage'])->middleware('throttle:30,1')->name('hurakan.devices');
Route::post('/hurakan/markdown', [Base\HurakanNotifications::class, 'markdown'])->middleware('throttle:30,1')->name('hurakan.markdown');
PHP);

// Keep the Panel's owner/node bindings and links, replacing only their presentation.
$about = 'resources/views/admin/servers/view/index.blade.php';
$cardIcon = static fn (string $name): string =>
    '<svg aria-hidden="true"><use href="/themes/hurakan/icons.svg#i-' . $name . '"></use></svg>';
$changes[$about] = strtr(readSource("$root/$about"), [
    'class="small-box bg-gray"' => 'class="hk-server-info"',
    '<div class="icon"><i class="fa fa-user"></i></div>' => $cardIcon('user'),
    '<div class="icon"><i class="fa fa-codepen"></i></div>' => $cardIcon('cube'),
    'More info <i class="fa fa-arrow-circle-right"></i>' => 'More info ' . $cardIcon('arrow-right'),
]);

$nodeAbout = 'resources/views/admin/nodes/view/index.blade.php';
$changes[$nodeAbout] = strtr(readSource("$root/$nodeAbout"), [
    'class="info-box bg-' => 'class="info-box node-stat bg-',
    '<span class="info-box-icon"><i class="ion ion-wrench"></i></span>' => $cardIcon('wrench'),
    '<span class="info-box-icon"><i class="ion ion-ios-folder-outline"></i></span>' => $cardIcon('folder'),
    '<span class="info-box-icon"><i class="ion ion-ios-barcode-outline"></i></span>' => $cardIcon('memory'),
    '<span class="info-box-icon"><i class="ion ion-social-buffer-outline"></i></span>' => $cardIcon('layers'),
]);

// Use the same local avatar in the selected owner and the Select2 results.
$details = 'resources/views/admin/servers/view/details.blade.php';
$changes[$details] = str_replace(
    "https://www.gravatar.com/avatar/' + escapeHtml(data.md5) + '?s=120",
    '/themes/hurakan/avatar.svg',
    readSource("$root/$details")
);

$auth = readSource("$root/routes/auth.php");
$registration = <<<'PHP'
Route::get('/register', [Auth\HurakanRegistrationController::class, 'index'])->name('auth.hurakan.register');
Route::post('/register', [Auth\HurakanRegistrationController::class, 'store'])
    ->middleware(['throttle:2,1', 'recaptcha'])->name('auth.hurakan.store');
PHP;
$lf = str_replace("\r\n", "\n", $auth);
if (str_contains($lf, "'/register'") && !str_contains($lf, $registration)) {
    throw new RuntimeException('Existing registration routes detected in routes/auth.php.');
}
$lf = insertOnce($lf, "Route::fallback(", $registration);
$changes['routes/auth.php'] = str_contains($auth, "\r\n") ? str_replace("\n", "\r\n", $lf) : $lf;

foreach ([
    'resources/views/layouts/hurakan-icons.blade.php' => 'laravel/icons.blade.php',
    'public/themes/hurakan/manifest.json' => 'production/manifest.json',
    'resources/views/layouts/hurakan-footer.blade.php' => 'laravel/footer.blade.php',
    'app/Http/Controllers/Auth/HurakanRegistrationController.php' => 'laravel/HurakanRegistrationController.php',
    'resources/views/auth/hurakan-register.blade.php' => 'laravel/register.blade.php',
    'app/Http/Controllers/Admin/HurakanAdminController.php' => 'laravel/HurakanAdminController.php',
    'resources/views/admin/hurakan-overview.blade.php' => 'laravel/overview.blade.php',
    'public/themes/hurakan/src/js/background.js' => 'src/js/background.js',
    'public/themes/hurakan/src/js/admin-navigation.js' => 'src/js/admin-navigation.js',
    'resources/views/layouts/hurakan-dock.blade.php' => 'laravel/admin-dock.blade.php',
    'public/themes/hurakan/src/js/overview.js' => 'src/js/overview.js',
    'resources/views/admin/hurakan.blade.php' => 'laravel/hurakan.blade.php',
    'app/Services/HurakanTheme.php' => 'laravel/HurakanTheme.php',
    'app/Http/Middleware/HurakanMaintenance.php' => 'laravel/HurakanMaintenance.php',
    'app/Http/Controllers/Base/HurakanNotifications.php' => 'laravel/HurakanNotifications.php',
    'app/Services/HurakanDevices.php' => 'laravel/HurakanDevices.php',
    'resources/views/hurakan-maintenance.blade.php' => 'laravel/maintenance.blade.php',
    'resources/views/admin/hurakan-options.blade.php' => 'laravel/options.blade.php',
    'public/themes/hurakan/src/js/theme.js' => 'production/theme-runtime.js',
    'public/themes/hurakan/src/js/preferences.js' => 'src/js/preferences.js',
    'public/themes/hurakan/src/css/preferences.css' => 'src/css/preferences.css',
    'resources/views/layouts/hurakan-head.blade.php' => 'laravel/client-wrapper-snippet.blade.php',
    'resources/views/layouts/hurakan-init.blade.php' => 'production/theme-init.js',
    'resources/views/layouts/hurakan-announcement.blade.php' => 'laravel/announcement.blade.php',
    'public/themes/hurakan/src/css/admin-panel.css' => 'src/css/admin-panel.css',
    'public/themes/hurakan/src/css/tokens.css' => 'src/css/tokens.css',
    'public/themes/hurakan/src/css/pterodactyl.css' => 'src/css/pterodactyl.css',
    'public/themes/hurakan/src/css/shared.css' => 'src/css/shared.css',
    'public/themes/hurakan/public/assets/logo/auth-rack.svg' => 'public/assets/logo/auth-rack.svg',
    'public/themes/hurakan/public/assets/logo/auth-orbits.svg' => 'public/assets/logo/auth-orbits.svg',
    'public/themes/hurakan/public/assets/logo/avatar.svg' => 'public/assets/logo/avatar.svg',
    'public/themes/hurakan/public/assets/logo/hurakan-delta-color.png' => 'public/assets/logo/hurakan-delta-color.png',
    'public/themes/hurakan/src/css/editor.css' => 'src/css/editor.css',
    'public/themes/hurakan/public/assets/logo/hurakan-mark.png' => 'public/assets/logo/hurakan-mark.png',
] as $file => $local) {
    $changes[$file] = readSource(__DIR__ . '/' . $local);
}

foreach (['css/font-awesome.min.css', 'fonts/fontawesome-webfont.woff2', 'OFL.txt', 'MIT.txt', 'README.md'] as $asset) {
    $changes["public/themes/hurakan/font-awesome/$asset"] = readSource(__DIR__ . "/public/vendor/font-awesome/$asset");
}
foreach (['jetbrains-mono', 'fira-code'] as $font) {
    foreach (['.woff2', '-LICENSE.txt'] as $suffix) {
        $changes["public/themes/hurakan/fonts/$font$suffix"] = readSource(__DIR__ . "/public/vendor/console-fonts/$font$suffix");
    }
}
require __DIR__ . '/production/install-react.php';
require __DIR__ . '/production/install-mail.php';

require __DIR__ . '/production/write-install.php';
if (($argv[2] ?? '') !== '--managed') {
    echo "Rebuild the React assets with yarn build:production. From the Panel directory run php artisan route:clear and php artisan view:clear. Open /admin/hurakan.\n";
}
