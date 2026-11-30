<?php

namespace App\Support;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rules\Password;
use Throwable;

/**
 * Applies the superadmin "security" settings: password policy, login attempt
 * limit and session lifetime. Values are cached and refreshed when saved.
 */
final class SecurityPolicy
{
    public const CACHE_KEY = 'platform-settings:security';

    /**
     * @var array{password_min_length: int, session_lifetime_minutes: int, max_login_attempts: int, require_strong_passwords: bool}
     */
    public const DEFAULTS = [
        'password_min_length' => 8,
        'session_lifetime_minutes' => 120,
        'max_login_attempts' => 5,
        'require_strong_passwords' => true,
    ];

    /**
     * @return array{password_min_length: int, session_lifetime_minutes: int, max_login_attempts: int, require_strong_passwords: bool}
     */
    public static function settings(): array
    {
        try {
            return Cache::remember(self::CACHE_KEY, 300, fn () => PlatformSetting::getGroup('security', self::DEFAULTS));
        } catch (Throwable) {
            // Before migrations (or without a database) the safe defaults apply.
            return self::DEFAULTS;
        }
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public static function passwordRule(): Password
    {
        $settings = self::settings();
        $rule = Password::min(max(8, (int) $settings['password_min_length']));

        return $settings['require_strong_passwords'] ? $rule->letters()->mixedCase()->numbers() : $rule;
    }
}
