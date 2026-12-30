@php
    $hkNodes = \Pterodactyl\Models\Node::query()
        ->select(['id', 'name', 'memory', 'disk', 'maintenance_mode'])
        ->withSum('servers as ram', 'memory')->withSum('servers as storage', 'disk')
        ->orderBy('name')->get();
    $hkUsers = \Pterodactyl\Models\User::query();
    $hkAdminCount = (clone $hkUsers)->where('root_admin', true)->count();
    $hkSuspended = \Pterodactyl\Models\Server::where('status', \Pterodactyl\Models\Server::STATUS_SUSPENDED)->count();
    $hkMounts = \Pterodactyl\Models\Mount::count();
    $hkEvents = \Pterodactyl\Models\ActivityLog::without('subjects')
        ->join('users', 'users.id', '=', 'activity_logs.actor_id')
        ->where('actor_type', (new \Pterodactyl\Models\User())->getMorphClass())
        ->where('users.root_admin', true)->latest('activity_logs.timestamp')->limit(5)
        ->get(['activity_logs.event', 'activity_logs.timestamp', 'users.username']);
    $hkOverview = [
        'nodes' => $hkNodes->map(fn ($node) => [
            'name' => $node->name, 'maintenance' => (bool) $node->maintenance_mode,
            'ram' => (int) $node->ram, 'storage' => (int) $node->storage,
            'memory' => $node->memory, 'disk' => $node->disk,
            'target' => route('admin.nodes.view', $node->id),
        ]),
        'stats' => [
            'servers' => [\Pterodactyl\Models\Server::count(), $hkSuspended . ' suspended'],
            'nodes' => [$hkNodes->count(), $hkNodes->where('maintenance_mode', true)->count() . ' in maintenance'],
            'users' => [$hkUsers->count(), $hkAdminCount . ($hkAdminCount === 1 ? ' root admin' : ' root admins')],
            'nests' => [\Pterodactyl\Models\Nest::count(), $hkMounts . ($hkMounts === 1 ? ' mount' : ' mounts')],
        ],
        'system' => [
            'Panel name' => config('app.name'), 'Latest version' => $version->getPanel(),
            'PHP version' => PHP_VERSION, 'Database' => DB::connection()->getDriverName(), 'Environment' => app()->environment(),
        ],
        'events' => $hkEvents->map(fn ($event) => [
            'event' => $event->event, 'detail' => $event->username, 'at' => $event->timestamp->toIso8601String(),
        ]),
        'routes' => [
            'servers' => route('admin.servers'), 'users' => route('admin.users'),
            'nodes' => route('admin.nodes'), 'nests' => route('admin.nests'),
            'create' => ['servers' => route('admin.servers.new'), 'users' => route('admin.users.new'), 'nodes' => route('admin.nodes.new')],
        ],
    ];
@endphp
<script src="{{ asset('themes/hurakan/src/js/overview.js') }}?v=2"></script>
<script>
    if (window.renderHurakanOverview) {
        const overview = document.createElement('div');
        overview.className = 'hk-overview';
        window.renderHurakanOverview(overview, @json($hkOverview));
        document.getElementById('hk-original-overview').after(overview);
    }
</script>
