<?php
// app/Middleware/TenantMiddleware.php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Config;
use App\Core\Database;
use App\Core\Exceptions\HttpException;

/**
 * TenantMiddleware — SaaS two-database pattern
 *
 * Flow:
 *   1. Extract slug from URL (e.g. 'medistore')
 *   2. Verify slug matches TENANT_SLUG in .env (or look up pharmacare.tenants)
 *   3. Confirm tenant DB is reachable via Database::tenant()
 *   4. Store tenant metadata in session
 *
 * Session keys set:
 *   $_SESSION['tenant_slug']  = 'medistore'
 *   $_SESSION['tenant_db']    = 'pharmacare_medistore'
 *   $_SESSION['tenant_name']  = 'Medistore'
 */
class TenantMiddleware
{
    public function handle(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        // 1. Extract slug from URL
        $slug = $this->resolveSlugFromUri();

		if ($slug === '') {
			// No slug in URL — skip tenant resolution silently
			// This allows bare /login to still work
			return;
		}

        /*if ($slug === '') {
            throw new HttpException('Tenant slug missing from URL.', 400);
        }*/

        // 2. Already resolved for this slug in session? Skip DB lookup.
        if (
            !empty($_SESSION['tenant_slug']) &&
            $_SESSION['tenant_slug'] === $slug &&
            !empty($_SESSION['tenant_db'])
        ) {
            return; // Already resolved — Database::tenant() still works via .env
        }

        // 3. Look up tenant in master DB (pharmacare.tenants)
        $master = Database::master();
        $stmt   = $master->prepare(
            'SELECT id, slug, name, db_name, status FROM tenants WHERE slug = ? LIMIT 1'
        );
        $stmt->execute([$slug]);
        $tenant = $stmt->fetch();

        if (!$tenant|| (int)$tenant['status'] !== 1) {
            throw new HttpException( "Tenant '{$slug}' not found.",404);
        }

        if ((int) $tenant['status'] !== 1) {
            throw new HttpException( "Tenant '{$slug}' is inactive.",403);
        }

        // 4. Verify tenant DB name matches what's configured
        //    (guards against slug/env mismatch in multi-tenant future)
        $expectedDb = Config::require('TENANT_DB');
        if ($tenant['db_name'] !== $expectedDb) {
            // Future: dynamically switch DB here when supporting multiple tenants
            // For now: flag a configuration mismatch clearly
            throw new HttpException(
                "Tenant DB mismatch: expected '{$expectedDb}', tenant record says '{$tenant['db_name']}'."
           ,500 );
        }

        // 5. Touch tenant DB to confirm connection works
        Database::tenant(); // throws RuntimeException if DB unreachable

        // 6. Store in session
        $_SESSION['tenant_slug'] = $tenant['slug'];
        $_SESSION['tenant_id']   = (int) $tenant['id'];
        $_SESSION['tenant_db']   = $tenant['db_name'];
        $_SESSION['tenant_name'] = $tenant['name'];
    }

    // ── Resolve slug from REQUEST_URI ──────────────────────────────────────────
    // URL pattern after normalisation: /pharmacy/{slug}/...
    // e.g. /pharmacare/public/pharmacy/medistore/login → slug = 'medistore'
    private function resolveSlugFromUri(): string
    {
        $uri  = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
        $base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');

        if ($base !== '' && $base !== '/' && str_starts_with($uri, $base)) {
            $uri = substr($uri, strlen($base));
        }

        $segments = explode('/', trim($uri, '/'));
        $idx      = array_search('pharmacy', $segments, true);

        if ($idx !== false && isset($segments[$idx + 1]) && $segments[$idx + 1] !== 'api') {
            return $segments[$idx + 1];
        }

        return '';
    }
}
