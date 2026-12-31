<?php

namespace Pterodactyl\Http\Middleware;

use Illuminate\Http\Request;
use Pterodactyl\Services\HurakanTheme;
use Pterodactyl\Services\HurakanDevices;

class HurakanMaintenance
{
    public function handle(Request $request, \Closure $next)
    {
        if ($request->hasSession() && !$request->is('api/*')) {
            $login = $request->isMethod('post') && $request->is('auth/login', 'auth/login/checkpoint');
            if ($login) {
                $response = $next($request);
                if ($response->isSuccessful() && $request->user()) {
                    try { app(HurakanDevices::class)->track($request, true); }
                    catch (\Throwable $e) { report($e); }
                }
                return $response;
            }
            try {
                app(HurakanDevices::class)->track($request, false, $request->routeIs('auth.logout'));
            } catch (\Throwable $e) { report($e); }
        }
        if ($request->is('auth/login', 'auth/login/*', 'auth/logout', 'auth/password', 'auth/password/*', 'locales/*')
            || $request->user()?->root_admin || !($maintenance = app(HurakanTheme::class)->maintenance())) {
            return $next($request);
        }
        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['errors' => [['code' => 'Maintenance', 'status' => '503', 'detail' => $maintenance['message']]]], 503);
        }
        return response()->view('hurakan-maintenance', $maintenance, 503)->header('Cache-Control', 'no-store');
    }
}
