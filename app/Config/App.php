<?php
// app/Config/App.php

declare(strict_types=1);

namespace App\Config;    // ← add this

/**
 * PharmaCare — Application Constants & Configuration
 *
 * All runtime values come from .env via Config::get().
 * Never hardcode tenant names, database names, or URLs here.
 */
final class AppConfig
{
    // -------------------------------------------------------
    // Application Identity
    // -------------------------------------------------------
    public const NAME        = 'PharmaCare';
    public const VERSION     = '1.0.0';
    public const PHASE       = 'Phase 1';

    // -------------------------------------------------------
    // Timezone  (used in date/time operations across the app)
    // -------------------------------------------------------
    public const TIMEZONE    = 'Asia/Kolkata';

    // -------------------------------------------------------
    // Environment  (read from .env; default: production)
    // -------------------------------------------------------
    public static function env(): string
    {
        return Config::get('APP_ENV') ?: 'production';
    }

    public static function isDebug(): bool
    {
        return self::env() === 'development';
    }

    // -------------------------------------------------------
    // Multi-tenancy
    // -------------------------------------------------------
    public const TENANT_URL_PATTERN = '{domain}/pharmacy/{tenant_slug}/';

    // -------------------------------------------------------
    // nStatus — row lifecycle values (used across all tables)
    // -------------------------------------------------------
    public const STATUS_ACTIVE   = 1;
    public const STATUS_INACTIVE = 2;
    public const STATUS_DELETED  = 3;   // never returned in queries

    // -------------------------------------------------------
    // Pagination defaults
    // -------------------------------------------------------
    public const PAGE_SIZE         = 25;
    public const PAGE_SIZE_OPTIONS = [10, 25, 50, 100];

    // -------------------------------------------------------
    // API
    // -------------------------------------------------------
    public const API_VERSION       = 'v1';
    public const API_TOKEN_TYPE    = 'Bearer';
    public const API_RATE_LIMIT    = 120;   // requests per minute

    // -------------------------------------------------------
    // Session
    // -------------------------------------------------------
    public const SESSION_LIFETIME  = 480;   // minutes (8 hours)
    public const OFFLINE_SESSION_LIFETIME = 1440; // minutes (24 hours)

    // -------------------------------------------------------
    // Offline / PWA
    // -------------------------------------------------------
    public const PWA_CACHE_VERSION = 'pharmacare-v1';

    // -------------------------------------------------------
    // Audit
    // -------------------------------------------------------
    public const AUDIT_NEVER_DELETE = true;

    // -------------------------------------------------------
    // Prevent instantiation — static config class only
    // -------------------------------------------------------
    private function __construct() {}
}

// Set timezone globally as early as possible
date_default_timezone_set(App::TIMEZONE);
