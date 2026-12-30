@auth
    @php
        $hkSettings = app(\Pterodactyl\Contracts\Repository\SettingsRepositoryInterface::class);
        $hkMessage = $hkSettings->get('hurakan::alert_text', '');
        $hkTypes = \Pterodactyl\Http\Controllers\Admin\HurakanAdminController::ANNOUNCEMENT_TYPES;
        $hkType = $hkSettings->get('hurakan::alert_type', 'info');
        $hkStart = $hkSettings->get('hurakan::alert_start', '');
        $hkEnd = $hkSettings->get('hurakan::alert_end', '');
        $hkNow = now()->format('Y-m-d\TH:i');
    @endphp
    @if($hkSettings->get('hurakan::alert_enabled', false) && $hkMessage !== '' && (!$hkStart || $hkNow >= $hkStart) && (!$hkEnd || $hkNow < $hkEnd))
        <aside class="hk-announcement" data-type="{{ $hkType }}" role="status">
            <strong>{{ $hkTypes[$hkType] ?? $hkTypes['info'] }}</strong>
            <span>{{ $hkMessage }}</span>
        </aside>
    @endif
@endauth
