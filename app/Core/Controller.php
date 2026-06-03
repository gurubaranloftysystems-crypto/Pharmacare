<?php
// app/Core/Controller.php

declare(strict_types=1);

namespace App\Core;

use App\Core\Exceptions\ForbiddenException;
use App\RBAC\RBACService;

/**
 * Controller — Base
 *
 * All module controllers extend this class.
 *
 * Provides:
 *   $this->request    — current Request object
 *   $this->response   — Response helper
 *   $this->tenantId   — resolved integer tenant ID (from session / tenant manager)
 *   $this->tenantSlug — slug from URL
 *   $this->rbac       — RBACService instance for permission checks
 *
 * Forbidden:
 *   - No SQL here
 *   - No DB prepare() here
 *   - No business logic here
 */
abstract class Controller
{
    protected Request     $request;
    protected Response    $response;
    protected RBACService $rbac;

    /** Resolved integer tenant ID — MUST be set before any controller action runs */
    protected int $tenantId;

    /** Tenant slug resolved from the URL by the Router */
    protected string $tenantSlug;

    /**
     * @param Request $request
     * @param string  $tenantSlug  URL slug resolved by Router
     */
    public function __construct(Request $request, string $tenantSlug)
    {
        $this->request    = $request;
        $this->response   = new Response();
        $this->tenantSlug = $tenantSlug;
        $this->tenantId   = $this->resolveTenantId();
        $this->rbac       = new RBACService($this->tenantId);

        $this->boot();
    }

    /**
     * Optional hook for child controllers to run initialisation logic
     * (e.g. load common view data) without overriding __construct.
     */
    protected function boot(): void {}

    // ── Permission check ──────────────────────────────────────────────────────

    /**
     * Assert the current user has a permission.
     * Throws ForbiddenException (→ 403) if denied.
     *
     * Usage:
     *   $this->can(Permissions::DRUG_EDIT);
     *
     * @throws ForbiddenException
     */
    protected function can(string $permission): void
    {
        if (!$this->rbac->can($permission)) {
            throw new ForbiddenException(
                "Permission denied: {$permission}"
            );
        }
    }

    // ── Response shortcuts ────────────────────────────────────────────────────

    /**
     * Render a view template.
     *
     * @param  string              $template  e.g. 'drug/index'
     * @param  array<string,mixed> $data
     */
    protected function view(string $template, array $data = []): void
    {
        $this->response->view($template, array_merge([
            'tenantSlug' => $this->tenantSlug,
            'tenantId'   => $this->tenantId,
        ], $data));
    }

    /**
     * Send a success JSON response.
     *
     * @param  string $message
     * @param  mixed  $data
     */
    protected function json(string $message, mixed $data = null, int $status = 200): void
    {
        $this->response->json($message, $data, $status);
    }

    /**
     * Send an error JSON response.
     *
     * @param  string               $message
     * @param  array<string,string> $errors
     */
    protected function jsonError(string $message, array $errors = [], int $status = 422): void
    {
        $this->response->jsonError($message, $errors, $status);
    }

    /**
     * Send a paginated list JSON response.
     *
     * @param array<mixed> $data
     */
    protected function jsonList(array $data, int $total, int $page, int $perPage): void
    {
        $this->response->jsonList($data, $total, $page, $perPage);
    }

    /**
     * HTTP redirect.
     */
    protected function redirect(string $url, int $status = 302): void
    {
        $this->response->redirect($url, $status);
    }

    // ── Tenant resolution ─────────────────────────────────────────────────────

    /**
     * Resolve the integer tenant ID.
     *
     * The slug is already extracted from the URL by the Router.
     * The tenant record is looked up via the session (set during login)
     * or from the TenantManager on first resolution.
     *
     * This base implementation reads from the session.
     * The Auth middleware sets $_SESSION['tenant_id'] after login.
     *
     * @throws \RuntimeException when tenant cannot be resolved.
     */
    private function resolveTenantId(): int
    {
        // Prefer authenticated session value (set by AuthMiddleware).
        if (isset($_SESSION['tenant_id']) && (int) $_SESSION['tenant_id'] > 0) {
            return (int) $_SESSION['tenant_id'];
        }

        // Fallback: the TenantManager will be called by the Auth middleware
        // before any controller is constructed. If we reach here without a
        // session, the request is unauthenticated — controllers that require
        // auth are protected by AuthMiddleware upstream.
        // Return 0 as a sentinel; modules will never reach DB with tenantId=0
        // because AuthMiddleware redirects first.
        return 0;
    }
}
