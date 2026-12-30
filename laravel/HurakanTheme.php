<?php

namespace Pterodactyl\Services;

use Illuminate\Support\Facades\Validator;
use Pterodactyl\Contracts\Repository\SettingsRepositoryInterface;

class HurakanTheme
{
    public const DEFAULTS = [
        'logo_url' => '', 'favicon_url' => '', 'login_url' => '', 'accent' => '#7b8cff',
        'opacity' => '42', 'blur' => '10', 'sidebar' => 'auto', 'indicator' => 'border',
        'graphs' => 'area', 'quick_actions' => '1', 'terminal' => 'linux', 'font_size' => '14',
        'font_family' => 'jetbrains', 'console_bg' => 'default', 'console_url' => '',
        'timestamp' => '1', 'animation' => '0', 'notifications' => '1', 'performance' => '0',
        'maintenance' => '0', 'message' => '', 'until' => '', 'links' => [],
    ];

    public const BASE = [
        'background_url' => '', 'border_radius' => '10', 'wide_rail' => '0', 'server_list' => 'cards',
        'colored_power' => '1', 'show_graphs' => '1', 'registration' => '0', 'alert_enabled' => '0',
        'alert_type' => 'info', 'alert_text' => '', 'alert_start' => '', 'alert_end' => '',
    ];

    public function __construct(private SettingsRepositoryInterface $settings) {}

    public function options(): array
    {
        return array_replace(self::DEFAULTS, json_decode($this->settings->get('hurakan::options', '{}'), true) ?: []);
    }

    public function snapshot(): array
    {
        $values = self::BASE;
        foreach ($values as $key => $default) {
            $values[$key] = $this->settings->get("hurakan::$key", $default);
        }
        return $values + ['options' => $this->options()];
    }

    public function validate(array $input): array
    {
        $url = ['nullable', 'string', 'max:2048', 'url:https', 'regex:~^https://[^/@?#\\\\]+(?:[/?#]|$)~i'];
        $rules = [
            'accent' => ['required', 'regex:/^#[a-fA-F0-9]{6}$/D'],
            'opacity' => 'required|integer|between:0,100', 'blur' => 'required|integer|between:0,24',
            'sidebar' => 'required|in:auto,expanded,compact', 'indicator' => 'required|in:border,dot,badge',
            'graphs' => 'required|in:line,area,bar', 'terminal' => 'required|in:linux,classic,hurakan,minimal',
            'font_size' => 'required|integer|between:12,18', 'font_family' => 'required|in:jetbrains,fira,mono',
            'console_bg' => 'required|in:default,custom,solid',
            'message' => 'nullable|string|max:500', 'until' => 'nullable|date_format:Y-m-d\TH:i',
            'links' => 'array|max:6', 'links.*' => 'array:label,url,icon',
            'links.*.label' => 'required|string|max:40', 'links.*.url' => array_merge(['required'], $url),
            'links.*.icon' => 'required|in:chat,external,heart,book,activity,globe,servers,branch',
        ];
        foreach (['logo_url','favicon_url','login_url','console_url'] as $key) $rules[$key] = $url;
        $rules['console_url'][] = 'required_if:console_bg,custom';
        foreach (['quick_actions','timestamp','animation','notifications','performance','maintenance'] as $key) {
            $rules[$key] = 'required|boolean';
        }
        $input = array_replace(self::DEFAULTS, $input);
        if (is_array($input['links'])) {
            $input['links'] = array_values(array_filter($input['links'], fn ($link) =>
                !is_array($link) || filled($link['label'] ?? null) || filled($link['url'] ?? null)));
        }
        $data = Validator::make($input, $rules)->validate();
        foreach ($data as $key => $value) {
            if ($key !== 'links') $data[$key] = (string) ($value ?? '');
        }
        return $data;
    }

    public function maintenance(): ?array
    {
        $o = $this->options();
        if (!$o['maintenance']) return null;
        $end = $o['until'] ? \Carbon\CarbonImmutable::parse($o['until'], config('app.timezone')) : null;
        if ($end && $end->isPast()) return null;
        return ['message' => $o['message'] ?: 'We are performing scheduled maintenance. Please check back soon.',
            'end' => $end?->getTimestamp()];
    }

    public function notice(array $values): ?array
    {
        if (!$values['alert_enabled'] || $values['alert_text'] === '') return null;
        $now = now()->format('Y-m-d\TH:i');
        if ($values['alert_start'] && $values['alert_start'] > $now) return null;
        return ['title' => ucfirst($values['alert_type']), 'text' => $values['alert_text'],
            'at' => $values['alert_start'] ?: $this->settings->get('hurakan::notice_time', '')];
    }
}
