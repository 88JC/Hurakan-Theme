<?php

namespace Pterodactyl\Mail;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

final class HurakanMailSettings
{
    public static function apply(?string $stored): void
    {
        config([
            'mail.hurakan_default' => config('mail.default'),
            'mail.hurakan_from' => config('mail.from'),
            'mail.hurakan_env_key' => filled(config('mail.mailers.resend.key')),
        ]);
        $settings = json_decode($stored ?? '', true);
        if (!$settings) {
            return;
        }
        config(['mail.hurakan_otp' => (bool) $settings['otp']]);
        if ($settings['provider'] !== 'resend') {
            return;
        }
        config([
            'mail.default' => 'resend',
            'mail.from.address' => $settings['address'],
            'mail.from.name' => $settings['name'],
        ]);
        if (!empty($settings['key'])) {
            try {
                config(['mail.mailers.resend.key' => Crypt::decryptString($settings['key'])]);
            } catch (DecryptException) {
                // Permit an administrator to replace an unreadable key after a migration.
                config(['mail.mailers.resend.key' => null]);
            }
        }
    }
}
