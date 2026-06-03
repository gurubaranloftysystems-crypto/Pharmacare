<?php
// app/Core/Config.php

declare(strict_types=1);

namespace App\Core;

/**
 * Config
 *
 * Static accessor for .env values loaded by bootstrap.php.
 * All application configuration MUST be read through Config::get().
 * Never hardcode env values anywhere in the codebase.
 */
final class Config
{
    /** @var array<string,string> */
    private static array $data = [];

    /**
     * Called once by bootstrap.php after .env is parsed into $_ENV.
     *
     * @param array<string,string> $env  Typically $_ENV
     */
    public static function load(array $env): void
    {
        self::$data = $env;
    }

    /**
     * Retrieve a configuration value.
     *
     * @param  string      $key      .env key (e.g. 'DB_HOST')
     * @param  string|null $default  Returned when key is absent
     * @return string|null
     */
    public static function get(string $key, ?string $default = null): ?string
    {
        return self::$data[$key] ?? $default;
    }

    /**
     * Assert a value is present; throws if missing.
     * Use in bootstrap for mandatory keys.
     *
     * @throws \RuntimeException
     */
    public static function require(string $key): string
    {
        $value = self::get($key);

        if ($value === null || $value === '') {
            throw new \RuntimeException(
                "Missing required configuration key: {$key}"
            );
        }

        return $value;
    }

    /**
     * Check whether the application is running in development mode.
     */
    public static function isDev(): bool
    {
        return strtolower(self::get('APP_ENV', 'production')) === 'development';
    }

    /**
     * Check whether offline mode is enabled.
     */
    public static function offlineEnabled(): bool
    {
        return strtolower(self::get('OFFLINE_ENABLED', 'false')) === 'true';
    }
}
