<?php

namespace LeadMax\TrackYourStats\User;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class SignupProtection
{
    public static function enabled(): bool
    {
        return (bool) config('signup.enabled', false);
    }

    public static function ready(): bool
    {
        return self::enabled() && (string) config('signup.site_key', '') !== ''
            && (string) config('signup.secret_key', '') !== '';
    }

    public static function formToken(): string
    {
        $forms = $_SESSION['signup_forms'] ?? [];
        $forms = is_array($forms) ? $forms : [];
        $forms = array_filter($forms, static fn ($created) => is_int($created) && $created > time() - 3600);
        $forms = array_slice($forms, -2, null, true);
        $token = bin2hex(random_bytes(32));
        $forms[$token] = time();
        $_SESSION['signup_forms'] = $forms;
        return $token;
    }

    public static function authorize(): string
    {
        if (!self::enabled()) {
            return 'REGISTRATION_CLOSED';
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return 'INVALID_REQUEST';
        }
        if (!self::ready()) {
            return 'SIGNUP_UNAVAILABLE';
        }
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $host = strtolower(explode(':', $_SERVER['HTTP_HOST'] ?? '')[0]);
        if (!filter_var($ip, FILTER_VALIDATE_IP)
            || !in_array($host, config('signup.hostnames', []), true)) {
            return 'INVALID_REQUEST';
        }
        try {
            if (!self::reserve('ip:' . hash('sha256', $ip), 10, 900)) {
                return 'RATE_LIMITED';
            }
            $token = $_POST['signup_token'] ?? null;
            $created = is_string($token) ? ($_SESSION['signup_forms'][$token] ?? null) : null;
            if (!is_string($token) || strlen($token) !== 64 || !is_int($created)
                || time() - $created < 2 || time() - $created > 3600) {
                return 'INVALID_REQUEST';
            }
            // Native PHP session locking makes this form nonce single-use, including concurrent requests.
            unset($_SESSION['signup_forms'][$token]);
            if (!is_string($_POST['website'] ?? '') || ($_POST['website'] ?? '') !== '') {
                return 'HUMAN_CHECK_FAILED';
            }
            foreach (['tys_first_name' => 128, 'tys_last_name' => 128, 'tys_username' => 64,
                      'tys_email' => 254, 'tys_password' => 72, 'tys_confirm_password' => 72,
                      'tys_skype' => 128, 'tys_telegram' => 128, 'tys_company_name' => 128] as $field => $max) {
                $value = $_POST[$field] ?? '';
                if (!is_string($value) || strlen($value) > $max || preg_match('//u', $value) !== 1) {
                    return 'INVALID_REQUEST';
                }
                if (!in_array($field, ['tys_password', 'tys_confirm_password'], true)
                    && preg_match('/[<>"`\x00-\x1f\x7f]/u', $value)) {
                    return 'INVALID_REQUEST';
                }
            }
            $human = $_POST['cf-turnstile-response'] ?? null;
            if (!is_string($human) || $human === '' || strlen($human) > 2048) {
                return 'HUMAN_CHECK_FAILED';
            }
            $response = Http::asForm()->timeout(8)->post(
                'https://challenges.cloudflare.com/turnstile/v0/siteverify',
                ['secret' => config('signup.secret_key'), 'response' => $human, 'remoteip' => $ip]
            );
            $result = $response->successful() ? $response->json() : null;
            if (!is_array($result) || ($result['success'] ?? false) !== true
                || ($result['hostname'] ?? '') !== $host
                || ($result['action'] ?? '') !== 'affiliate_signup') {
                return 'HUMAN_CHECK_FAILED';
            }
            // Also reject local replays while Cloudflare's redemption state propagates.
            if (!Cache::store('file')->add('signup:used:' . hash('sha256', $human), true, 600)) {
                return 'HUMAN_CHECK_FAILED';
            }
            if (!self::reserve('verified-applications', 60, 3600)) {
                return 'RATE_LIMITED';
            }
        } catch (\Throwable $exception) {
            // Cache/verification outages must never fall back to unprotected registration.
            return 'SIGNUP_UNAVAILABLE';
        }
        return 'AUTHORIZED';
    }

    private static function reserve(string $scope, int $limit, int $seconds): bool
    {
        $cache = Cache::store('file');
        $key = 'signup:rate:' . $scope;
        return $cache->lock($key . ':lock', 10)->block(3, static function () use ($cache, $key, $limit, $seconds) {
            $window = $cache->get($key);
            if (!is_array($window) || ($window['until'] ?? 0) <= time()) {
                $window = ['count' => 0, 'until' => time() + $seconds];
            }
            if ($window['count'] >= $limit) {
                return false;
            }
            $window['count']++;
            $cache->put($key, $window, max(1, $window['until'] - time()));
            return true;
        });
    }
}
