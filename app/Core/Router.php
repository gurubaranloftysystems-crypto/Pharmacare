<?php
// app/Core/Router.php

declare(strict_types=1);

namespace App\Core;
/**
 * PharmaCare Router
 *
 * Registration (app/Config/routes.php):
 *   $router->register('GET',  '/login',  'AuthController', 'showLogin', ['csrf']);
 *   $router->register('POST', '/login',  'AuthController', 'login',     ['csrf', 'rate_limit']);
 *
 * URI convention:
 *   Web : /pharmacy/{slug}/{module}/{action}/{id?}
 *   API : /pharmacy/api/v1/{endpoint}
 *
 * Middleware keys: auth | api_auth | csrf | tenant | rbac | rate_limit | audit
 *
 * Dispatch flow:
 *   Request → match route → run middleware stack → call Controller::action($id?)
 */
final class Router
{
	/** @var array<int, array{method:string, uri:string, controller:string, action:string, middleware:string[]}> */
    private array $routes = [];

    /** Tenant slug resolved from URL during dispatch */
    private string $tenantSlug = '';

    // ── Middleware class map ───────────────────────────────────────────────────
    /** @var array<string, class-string> */
    private array $middlewareMap = [
        'auth'       => \App\Middleware\AuthMiddleware::class,
        'tenant'     => \App\Middleware\TenantMiddleware::class,
        // 'api_auth'   => \App\Middleware\ApiAuthMiddleware::class,   // add when built
        // 'csrf'       => \App\Middleware\CsrfMiddleware::class,      // add when built
        // 'rbac'       => \App\Middleware\RbacMiddleware::class,       // add when built
        // 'rate_limit' => \App\Middleware\RateLimitMiddleware::class,  // add when built
        // 'audit'      => \App\Middleware\AuditMiddleware::class,      // add when built
    ];

    // ── Registration ──────────────────────────────────────────────────────────

    /**
     * Register a route.
     *
     * @param string   $method      HTTP verb: GET | POST | PUT | DELETE
     * @param string   $uri         Path starting with /  e.g. /login  or  /drugs/{id}/edit
     * @param string   $controller  Short class name, e.g. 'AuthController'
     *                              Fully-qualified lookup: App\Modules\{Name}\{Controller}
     *                              Auth/Error controllers resolved from App\Core\Controllers\
     * @param string   $action      Public method on the controller
     * @param string[] $middleware  Ordered middleware keys to run before the action
     */
    public function register(
        string $method,
        string $uri,
        string $controller,
        string $action,
        array  $middleware = []
    ): void {
        $this->routes[] = [
            'method'     => strtoupper($method),
            'uri'        => $uri,
            'controller' => $controller,
            'action'     => $action,
            'middleware' => $middleware,
        ];
    }

    // ── Dispatch ──────────────────────────────────────────────────────────────

    /**
     * Match the current request to a registered route and dispatch.
     * Called once from bootstrap.php / public/index.php.
     */
    public function dispatch(): void
    {
        $method    = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $rawUri    = $_SERVER['REQUEST_URI'] ?? '/';
        $routePath = $this->normaliseUri($rawUri);   // always returns /something or /
        $segments  = explode('/', trim($routePath, '/'));

        $this->tenantSlug = $this->resolveTenantSlug($segments);
        $routePath        = $this->buildRoutePath($routePath, $segments);
/*/ ── TEMPORARY DEBUG — remove after fixing ──
    echo '<pre>';
    echo 'RAW URI   : ' . $rawUri . "\n";
    echo 'ROUTE PATH: ' . $routePath . "\n";
    echo 'SLUG      : ' . $this->tenantSlug . "\n";
    echo 'METHOD    : ' . $method . "\n";
    echo "\nREGISTERED ROUTES:\n";
    foreach ($this->routes as $r) {
        echo $r['method'] . ' ' . $r['uri'] . "\n";
    }
    echo '</pre>';
    // ── END DEBUG ── /*/
        foreach ($this->routes as $route) {	
            if ($route['method'] !== $method) {
                continue;
            }

            $params = $this->matchUri($route['uri'], $routePath);
            if ($params === null) {
                continue;
            }

            // Route matched — run middleware then dispatch
            $this->runMiddleware($route['middleware']);
            $this->callAction($route['controller'], $route['action'], $params);
            return;
        }

        // No route matched
        $this->handleNotFound();
       
    }

    /** The tenant slug resolved during the last dispatch. */
    public function tenantSlug(): string
    {
        return $this->tenantSlug;
    }

    // ── Middleware ─────────────────────────────────────────────────────────────

    /**
     * Run each middleware in order.
     * Each middleware must implement handle(): void  (throws or redirects on failure).
     *
     * @param string[] $keys
     */
    private function runMiddleware(array $keys): void
    {
        foreach ($keys as $key) {
            if (!isset($this->middlewareMap[$key])) {
                // Middleware not yet wired up — skip silently in development.
                // In production: throw new \RuntimeException("Unknown middleware: {$key}");
                continue;
            }

            $class = $this->middlewareMap[$key];

            if (!class_exists($class)) {
                continue;
            }

            (new $class())->handle();
        }
    }

    // ── Controller Dispatch ───────────────────────────────────────────────────

    /**
     * Resolve controller FQCN, instantiate, call action with extracted params.
     *
     * @param array<string, string> $params  URI params e.g. ['id' => '42']
     */
    private function callAction(string $controllerName, string $action, array $params): void
    {
        // Ensure session is available before any controller __construct() reads it
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        // Sync the resolved tenant slug into session so controllers can use it
        if ($this->tenantSlug !== '' && empty($_SESSION['tenant_slug'])) {
            $_SESSION['tenant_slug'] = $this->tenantSlug;
        }

        $fqcn = $this->resolveControllerClass($controllerName);

        if (!class_exists($fqcn)) {
            $this->handleNotFound("Controller not found: {$fqcn}");
            return;
        }

        $controller = new $fqcn();

        if (!method_exists($controller, $action)) {
            $this->handleNotFound("Action '{$action}' not found on {$fqcn}");
            return;
        }

        // Pass {id} param if present, otherwise call with no args
        if (isset($params['id'])) {
            $controller->$action((int) $params['id']);
        } else {
            $controller->$action();
        }
    }

    /**
     * Resolve short controller name → FQCN.
     *
     * Resolution order:
     *  1. App\Controllers\{Name}          — Auth, Error, core controllers
     *  2. App\Modules\{ModuleName}\{Name} — module controllers
     *     (strips 'Controller' suffix to derive module folder name)
     * below code is commented to include the core controller while creating user module/
    private function resolveControllerClass(string $name): string
    {
        // 1. Core controllers namespace
        $core = "App\\Controllers\\{$name}";
        if (class_exists($core)) {
            return $core;
        }

        // 2. Module namespace — e.g. DrugMasterController → App\Modules\DrugMaster\DrugMasterController
        $module = str_replace('Controller', '', $name);
        $modNs  = "App\\Modules\\{$module}\\{$name}";
        if (class_exists($modNs)) {
            return $modNs;
        }

        // Return core guess so callAction() can report the error clearly
        return $core;
    }*/
private function resolveControllerClass(string $name): string
{
   $candidates = [
    "App\\Auth\\{$name}",                                               // Auth module
    "App\\Controllers\\{$name}",                                        // Core controllers
    "App\\Modules\\Admin\\{$name}",                                     // ← ADD THIS
    "App\\Modules\\" . str_replace('Controller','',$name) . "\\{$name}", // Module controllers
];

    foreach ($candidates as $fqcn) {
        if (class_exists($fqcn)) {
            return $fqcn;
        }
    }

    // Return first guess so callAction() gives a clear error
    return $candidates[0];
}
    // ── URI Matching ──────────────────────────────────────────────────────────

    /**
     * Match a route pattern against the request path.
     * Supports {param} placeholders.
     *
     * Returns array of extracted params on match, null on no match.
     *
     * @return array<string, string>|null
     */
    private function matchUri(string $pattern, string $path): ?array
    {
        // Exact match fast path
        if ($pattern === $path) {
            return [];
        }

        $patternParts = explode('/', trim($pattern, '/'));
        $pathParts    = explode('/', trim($path, '/'));

        if (count($patternParts) !== count($pathParts)) {
            return null;
        }

        $params = [];
        foreach ($patternParts as $i => $part) {
            if (str_starts_with($part, '{') && str_ends_with($part, '}')) {
                $key          = trim($part, '{}');
                $params[$key] = $pathParts[$i];
            } elseif ($part !== $pathParts[$i]) {
                return null;
            }
        }

        return $params;
    }

    // ── URL Helpers ───────────────────────────────────────────────────────────

    /**
     * Strip query string, decode, trim trailing slash.
     * /pharmacare/public/pharmacy/apollo/drug/index → pharmacy/apollo/drug/index
     */
    private function normaliseUri(string $uri): string
    {
        $path = parse_url($uri, PHP_URL_PATH) ?? '/';
        $path = urldecode($path);

        // Strip web subfolder prefix e.g. /pharmacare/public
        // SCRIPT_NAME = /pharmacare/public/index.php → dir = /pharmacare/public
        $webRoot = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
        if ($webRoot !== '' && $webRoot !== '/' && str_starts_with($path, $webRoot)) {
            $path = substr($path, strlen($webRoot));
        }

        // Always return at least '/'
        $path = '/' . ltrim($path, '/');

        // Remove trailing slash (except root /)
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        return $path;
    }

    /**
     * Extract tenant slug from URL segments.
     * Expects: [..., 'pharmacy', '{slug}', ...]
     *
     * @param string[] $segments
     */
    private function resolveTenantSlug(array $segments): string
    {
        $idx = array_search('pharmacy', $segments, true);
        if ($idx !== false && isset($segments[$idx + 1])) {
            $candidate = $segments[$idx + 1];
            // 'api' is not a tenant slug
            return ($candidate !== 'api') ? $candidate : '';
        }
        return '';
    }

    /**
     * Build the route-matchable path by stripping /pharmacy/{slug} prefix.
     * /pharmacy/apollo/drug/edit/42  →  /drug/edit/42
     * /  →  /
     *
     * @param string[] $segments
     */
    private function buildRoutePath(string $fullPath, array $segments): string
    {
        $idx = array_search('pharmacy', $segments, true);

        if ($idx === false) {
            // No /pharmacy/ prefix — use path as-is (/login, /logout, /, etc.)
            return $fullPath;
        }

        // Skip 'pharmacy' + slug (2 segments)
        $rest = array_slice($segments, $idx + 2);
        return '/' . implode('/', $rest);
    }

    // ── Error Handling ────────────────────────────────────────────────────────

    private function handleNotFound(string $message = ''): void
    {
        http_response_code(404);
        if ($message && (defined('APP_DEBUG') && APP_DEBUG)) {
            echo htmlspecialchars($message);
        } else {
            echo '<h1>404 — Page Not Found</h1>';
        }
        exit;
    }
}
