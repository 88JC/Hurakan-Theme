<?php

function hurakanMailEdit(string $file, string $before, string $after): void
{
    global $root, $changes;
    $source = $changes[$file] ?? readSource("$root/$file");
    $body = str_replace("\r\n", "\n", $source);
    if (str_contains($body, $after)) return;
    if (substr_count($body, $before) !== 1) {
        throw new RuntimeException("Unsupported mail integration in $file");
    }
    $body = str_replace($before, $after, $body);
    $changes[$file] = str_contains($source, "\r\n") ? str_replace("\n", "\r\n", $body) : $body;
}

foreach (['ResendTransport', 'HurakanEmailCode', 'HurakanMailSettings'] as $class) {
    $changes["app/Mail/$class.php"] = readSource(__DIR__ . "/../laravel/$class.php");
}
foreach (['mail', 'mail-text', 'mail-settings'] as $view) {
    $changes["resources/views/hurakan/$view.blade.php"] = readSource(__DIR__ . "/../laravel/$view.blade.php");
}

hurakanMailEdit('config/mail.php', "\n    'mailers' => [", <<<'CODE'

    'hurakan_otp' => env('HURAKAN_EMAIL_OTP', false),
    'mailers' => [
        'resend' => ['transport' => 'resend', 'key' => env('RESEND_API_KEY')],
CODE);
$settingsEnd = <<<'CODE'
            $config->set(str_replace(':', '.', $key), $value);
        }
CODE;
hurakanMailEdit('app/Providers/SettingsServiceProvider.php', $settingsEnd, <<<'CODE'
            $config->set(str_replace(':', '.', $key), $value);
        }

        \Pterodactyl\Mail\HurakanMailSettings::apply($values['hurakan::mail'] ?? null);
CODE);
hurakanMailEdit('app/Providers/AppServiceProvider.php', 'Schema::defaultStringLength(191);', <<<'CODE'
Schema::defaultStringLength(191);
        $this->app['mail.manager']->extend('resend', fn () => new \Pterodactyl\Mail\ResendTransport());
CODE);

foreach ([
    'AccountCreated' => 'Welcome to your panel',
    'AddedToServer' => 'You have server access',
    'RemovedFromServer' => 'Server access removed',
    'ServerInstalled' => 'Your server is ready',
    'SendPasswordReset' => 'Reset your password',
    'MailTested' => 'Mail delivery test',
] as $class => $heading) {
    $file = "app/Notifications/$class.php";
    $view = "(new MailMessage())\n            ->view(['html' => 'hurakan.mail', 'text' => 'hurakan.mail-text'], ";
    $old = $view . "['heading' => '$heading'])";
    $source = str_replace("\r\n", "\n", readSource("$root/$file"));
    hurakanMailEdit($file, str_contains($source, $old) ? $old : '(new MailMessage())',
        $view . "['heading' => '$heading', 'kind' => '$class'])");
}

hurakanMailEdit('app/Http/Controllers/Auth/LoginController.php', 'if (!$user->use_totp) {', <<<'CODE'
if (!$user->use_totp) {
            if (config('mail.hurakan_otp')) {
                return \Pterodactyl\Mail\HurakanEmailCode::issue($user, $request);
            }

CODE);
$checkpoint = 'app/Http/Controllers/Auth/LoginCheckpointController.php';
hurakanMailEdit($checkpoint, 'if (!$this->hasValidSessionData($details))', 'if (!is_array($details) || !$this->hasValidSessionData($details))');
hurakanMailEdit($checkpoint, '// Recovery tokens go through a slightly different pathway for usage.', <<<'CODE'
if (!empty($details['email_code'])) {
            if (\Pterodactyl\Mail\HurakanEmailCode::consume($user, $request)) {
                return $this->sendLoginResponse($user, $request);
            }
            $this->sendFailedLoginResponse($request, $user, 'The email code is invalid or expired.');
        }

        // Recovery tokens go through a slightly different pathway for usage.
CODE);

$mailView = 'resources/views/admin/settings/mail.blade.php';
if (!str_contains(readSource("$root/$mailView"), "config('mail.default') === 'resend'")) {
    hurakanMailEdit($mailView, '@if($disabled)', <<<'BLADE'
@if(config('mail.default') === 'resend')
                    <div class="box-body">
                        <h4>Resend API</h4>
                        <p>Sender &nbsp; <strong>{{ config('mail.from.name') }} &lt;{{ config('mail.from.address') }}&gt;</strong></p>
                        <p>API key &nbsp; {{ filled(config('mail.mailers.resend.key')) ? 'Configured' : 'Missing' }}</p>
                        <p>Email sign-in codes &nbsp; {{ config('mail.hurakan_otp') ? 'Enabled for accounts without an authenticator' : 'Off' }}</p>
                        <p class="text-muted">Configure the sender and API key in the panel .env file. Verify your sender domain in Resend before testing.</p>
                    </div>
                    <div class="box-footer">
                        @csrf
                        <button type="button" class="btn btn-primary pull-right" id="resendTest" @disabled(blank(config('mail.mailers.resend.key')))>Send test email</button>
                    </div>
                @elseif($disabled)
BLADE);
}
hurakanMailEdit($mailView, 'Configure the sender and API key in the panel .env file. Verify your sender domain in Resend before testing.', <<<'BLADE'
Manage your sender, API key and sign-in codes in <a href="{{ url('/admin/hurakan') }}#Mail">Hurakan Theme → Mail</a>.
BLADE);
hurakanMailEdit($mailView, "$('#testButton').on('click', saveAndTestSettings);", <<<'JS'
$('#testButton').on('click', saveAndTestSettings);
            $('#resendTest').on('click', testSettings);
JS);
