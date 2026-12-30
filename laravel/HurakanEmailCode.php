<?php

namespace Pterodactyl\Mail;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\User;

final class HurakanEmailCode
{
    public static function message(string $code): array
    {
        return [
            'heading' => 'Verify your sign-in',
            'introLines' => ['Enter this code in the panel to finish signing in.'],
            'code' => $code,
            'outroLines' => ['Never share this code. If you did not try to sign in, change your password immediately.'],
        ];
    }

    private static function digest(User $user, string $token, string $code): string
    {
        return hash_hmac('sha256', implode('|', [$user->id, $user->email, $user->password, $token, $code]), config('app.key'));
    }

    public static function issue(User $user, Request $request): JsonResponse
    {
        if (!in_array(config('mail.default'), ['resend', 'smtp'], true)) {
            throw new DisplayException('Email verification requires a delivery mailer.');
        }
        $key = 'hurakan:login:' . $user->id;
        if (!Cache::add($key . ':cooldown', true, 60)) {
            throw new DisplayException('Wait one minute before requesting another code.');
        }
        $token = 'hk-email-' . Str::random(64);
        $code = (string) random_int(100000, 999999);
        $expires = now()->addMinutes(5);
        $digest = self::digest($user, $token, $code);
        try {
            Mail::send(['html' => 'hurakan.mail', 'text' => 'hurakan.mail-text'], self::message($code),
                fn ($message) => $message->to($user->email)->subject('Your sign-in code for ' . config('app.name')));
        } catch (\Throwable) {
            throw new DisplayException('Unable to send your code. Try again in a minute or contact the panel administrator.');
        }
        Cache::put($key, ['token' => $token, 'digest' => $digest, 'remaining' => 5, 'expires' => $expires], $expires);
        $request->session()->put('auth_confirmation_token', [
            'user_id' => $user->id, 'token_value' => $token, 'expires_at' => $expires, 'email_code' => true,
        ]);

        return response()->json(['data' => ['complete' => false, 'confirmation_token' => $token]]);
    }

    // Called only after the native checkpoint verifies session, expiry and confirmation token.
    public static function consume(User $user, Request $request): bool
    {
        $key = 'hurakan:login:' . $user->id;
        return (bool) Cache::lock($key . ':verify', 5)->get(function () use ($user, $request, $key) {
            $state = Cache::get($key);
            $token = $request->input('confirmation_token');
            if (!$state || !hash_equals($state['token'], $token) || $state['expires']->isPast()
                || $user->use_totp || !config('mail.hurakan_otp')) {
                return false;
            }
            $code = (string) $request->input('authentication_code');
            $valid = preg_match('/^[0-9]{6}$/D', $code) && hash_equals($state['digest'], self::digest($user, $token, $code));
            if ($valid || --$state['remaining'] <= 0) {
                Cache::forget($key);
                $request->session()->forget('auth_confirmation_token');
            } else {
                Cache::put($key, $state, $state['expires']);
            }

            return $valid;
        });
    }
}
