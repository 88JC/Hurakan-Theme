<?php

namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;
use Pterodactyl\Services\HurakanTheme;
use Pterodactyl\Mail\HurakanEmailCode;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Notifications;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Contracts\Repository\SettingsRepositoryInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class HurakanAdminController extends Controller
{
    public const ANNOUNCEMENT_TYPES = [
        'info' => 'Information',
        'maintenance' => 'Maintenance',
        'warning' => 'Warning',
        'incident' => 'Incident',
        'resolved' => 'Resolved',
    ];

    public function __construct(private SettingsRepositoryInterface $settings)
    {
    }

    private function assertRootAdmin(Request $request): void
    {
        $user = $request->user();
        if (!$user || (int) $user->root_admin !== 1) {
            throw new AccessDeniedHttpException('403 Forbidden: Only Root Administrators (root_admin = 1) may modify Hurakan theme settings.');
        }
    }

    private function mailPreviews(): array
    {
        $sample = (new User())->forceFill([
            'name_first' => 'Alex', 'name_last' => 'Morgan', 'username' => 'alex', 'email' => 'alex@example.com',
        ]);
        $server = ['name' => 'Survival 01', 'user' => $sample->name, 'uuidShort' => 'a1b2c3d4'];
        $installed = new Notifications\ServerInstalled();
        $installed->server = (new Server())->forceFill(['name' => $server['name']]);
        $installed->user = $sample;
        $examples = [
            'Sign-in code (OTP)' => HurakanEmailCode::message('482619'),
            'Password reset' => (new Notifications\SendPasswordReset('preview'))->toMail($sample)->data(),
            'Account setup' => (new Notifications\AccountCreated($sample, 'preview'))->toMail()->data(),
            'Server invitation' => (new Notifications\AddedToServer($server))->toMail()->data(),
            'Server access removed' => (new Notifications\RemovedFromServer($server))->toMail()->data(),
            'Server installed' => $installed->toMail()->data(),
            'Test email' => (new Notifications\MailTested($sample))->toMail()->data(),
        ];

        return array_map(fn ($data) => view('hurakan.mail', $data + ['preview' => true])->render(), $examples);
    }

    public function index(Request $request): View
    {
        $this->assertRootAdmin($request);

        $mail = json_decode($this->settings->get('hurakan::mail', ''), true);
        return view('admin.hurakan', [
            'mailProvider' => $mail['provider'] ?? (config('mail.default') === 'resend' ? 'resend' : 'default'),
            'mailAddress' => $mail['address'] ?? config('mail.from.address'),
            'mailName' => $mail['name'] ?? (config('mail.default') === 'resend' ? config('mail.from.name') : config('app.name')),
            'mailKeySaved' => !empty($mail['key']),
            'mailPreviews' => $this->mailPreviews(),
            'options' => app(HurakanTheme::class)->options(),
            'previous' => json_decode($this->settings->get('hurakan::previous', 'null'), true),
            'background_url' => $this->settings->get('hurakan::background_url', ''),
            'border_radius' => (int) $this->settings->get('hurakan::border_radius', 10),
            'wide_rail' => (bool) $this->settings->get('hurakan::wide_rail', false),
            'server_list' => $this->settings->get('hurakan::server_list', 'cards'),
            'colored_power' => (bool) $this->settings->get('hurakan::colored_power', true),
            'show_graphs' => (bool) $this->settings->get('hurakan::show_graphs', true),
            'registration' => (string) $this->settings->get('hurakan::registration', '0') === '1',
            'alert_enabled' => (bool) $this->settings->get('hurakan::alert_enabled', false),
            'alert_types' => self::ANNOUNCEMENT_TYPES,
            'alert_type' => $this->settings->get('hurakan::alert_type', 'info'),
            'alert_start' => $this->settings->get('hurakan::alert_start', ''),
            'alert_end' => $this->settings->get('hurakan::alert_end', ''),
            'alert_text' => $this->settings->get('hurakan::alert_text', ''),
        ]);
    }

    public function mail(Request $request): JsonResponse
    {
        $this->assertRootAdmin($request);
        if (config('pterodactyl.load_environment_only')) {
            return response()->json(['message' => 'Panel database settings are disabled by the server.'], 422);
        }
        $data = $request->validate([
            'provider' => 'required|in:default,resend',
            'address' => 'required_if:provider,resend|nullable|email:rfc|max:254',
            'name' => ['required_if:provider,resend', 'nullable', 'string', 'max:100', 'not_regex:/[\r\n]/'],
            'password' => ['nullable', 'string', 'max:512', 'regex:/^re_[A-Za-z0-9_-]+$/D'],
            'remove_key' => 'sometimes|boolean',
            'otp' => 'required|boolean',
        ]);
        $saved = json_decode($this->settings->get('hurakan::mail', ''), true);
        $key = $request->boolean('remove_key') ? null : ($saved['key'] ?? null);
        if ($request->filled('password')) {
            $key = Crypt::encryptString($data['password']);
        }
        if ($data['provider'] === 'resend' && !$key && !config('mail.hurakan_env_key')) {
            return response()->json(['message' => 'Enter a Resend API key before enabling Resend.'], 422);
        }
        if ($data['provider'] === 'default' && $data['otp'] && !in_array(config('mail.hurakan_default'), ['smtp', 'resend'], true)) {
            return response()->json(['message' => 'Select Resend or configure SMTP before enabling email codes.'], 422);
        }
        $this->settings->set('hurakan::mail', json_encode([
            'provider' => $data['provider'], 'address' => $data['address'] ?? $saved['address'] ?? null,
            'name' => $data['name'] ?? $saved['name'] ?? null,
            'otp' => (bool) $data['otp'], 'key' => $key,
        ], JSON_THROW_ON_ERROR));
        Artisan::call('queue:restart');

        return response()->json(['message' => 'Mail settings saved.', 'key_saved' => filled($key)]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->assertRootAdmin($request);

        if (is_string($request->input('alert_text'))) {
            $request->merge(['alert_text' => trim(str_replace("\r\n", "\n", $request->input('alert_text')))]);
        }
        $validated = $request->validate([
            'background_url' => ['nullable', 'string', 'max:2048', 'url:https', 'regex:~^https://[^/@?#]+(?:[/?#]|$)~i'],
            'border_radius' => 'required|integer|min:4|max:18',
            'wide_rail' => 'required|boolean',
            'server_list' => 'required|string|in:cards,list,compact',
            'options' => 'sometimes|array',
            'colored_power' => 'required|boolean',
            'show_graphs' => 'required|boolean',
            'registration' => 'required|boolean',
            'alert_enabled' => 'required|boolean',
            'alert_type' => ['sometimes', 'required', 'string', Rule::in(array_keys(self::ANNOUNCEMENT_TYPES))],
            'alert_start' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'alert_end' => array_filter(['nullable', 'date_format:Y-m-d\TH:i', $request->filled('alert_start') ? 'after:alert_start' : null]),
            'alert_text' => 'required_if:alert_enabled,1|nullable|string|max:280',
        ]);

        $validated['background_url'] ??= '';
        $validated['alert_text'] ??= '';

        $theme = app(HurakanTheme::class);
        $previous = $theme->snapshot();
        if (isset($validated['options'])) {
            $validated['options'] = json_encode($theme->validate($validated['options']), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        DB::transaction(function () use ($validated, $previous, $theme): void {
            $this->settings->set('hurakan::previous', json_encode($previous, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            $changed = collect(['alert_enabled','alert_text','alert_type','alert_start'])
                ->contains(fn ($key) => array_key_exists($key, $validated) && (string) $validated[$key] !== (string) $previous[$key]);
            if ($changed) {
                if ($notice = $theme->notice($previous)) {
                    $history = json_decode($this->settings->get('hurakan::history', '[]'), true);
                    array_unshift($history, $notice);
                    $this->settings->set('hurakan::history', json_encode(array_slice($history, 0, 10), JSON_THROW_ON_ERROR));
                }
                $this->settings->set('hurakan::notice_time', now()->format('Y-m-d\TH:i:s'));
            }
            foreach ($validated as $key => $value) {
                $this->settings->set('hurakan::' . $key, (string) $value);
            }
        });

        return redirect()->route('admin.hurakan.index')->with('hurakan_saved', true);
    }
}
