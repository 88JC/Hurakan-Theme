<?php

namespace Pterodactyl\Http\Controllers\Base;

use Illuminate\Http\Request;
use Pterodactyl\Contracts\Repository\SettingsRepositoryInterface;
use Pterodactyl\Models\Backup;
use Pterodactyl\Services\HurakanTheme;

class HurakanNotifications
{
    public function __invoke(Request $request, HurakanTheme $theme, SettingsRepositoryInterface $settings)
    {
        $user = $request->user();
        abort_unless($user, 403);
        $values = $theme->snapshot();
        if (!$values['options']['notifications']) return response()->json([]);
        $items = json_decode($settings->get('hurakan::history', '[]'), true);
        if ($notice = $theme->notice($values)) array_unshift($items, $notice);
        if ($maintenance = $theme->maintenance()) {
            array_unshift($items, ['title' => 'Maintenance', 'text' => $maintenance['message'], 'at' => '']);
        }

        $query = Backup::query()->whereNotNull('completed_at')->with([
            'server' => fn ($server) => $server->without('allocation')->with('subusers'),
        ]);
        if (!$user->root_admin) {
            $query->whereHas('server', fn ($q) => $q->where('owner_id', $user->id)
                ->orWhereHas('subusers', fn ($s) => $s->where('user_id', $user->id)));
        }
        foreach ($query->latest('completed_at')->limit(12)->get() as $backup) {
            if (!$backup->server || !$user->can('backup.read', $backup->server)) continue;
            $items[] = ['title' => $backup->is_successful ? 'Backup completed' : 'Backup failed',
                'text' => $backup->server->name . ' · ' . $backup->name,
                'at' => $backup->completed_at->format('Y-m-d\TH:i:s'), 'id' => 'backup-' . $backup->id];
        }
        foreach ($items as &$item) {
            $item['id'] ??= sha1(json_encode($item));
            if ($item['at']) $item['at'] = \Carbon\CarbonImmutable::parse($item['at'])->toIso8601String();
        }
        unset($item);
        return response()->json(collect($items)->sortByDesc(fn ($entry) => $entry['at'] ?: 'z')->values())
            ->header('Cache-Control', 'private, no-store');
    }
}
