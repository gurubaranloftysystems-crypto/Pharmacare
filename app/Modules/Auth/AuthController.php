<?php
// app/Auth/AuthController.php

declare(strict_types=1);

namespace App\Modules\Auth;

use App\Modules\Auth\AuthService;
use App\Core\Config;

class AuthController
{
    private AuthService $auth;

    public function __construct()
    {
        if (session_status() === PHP_SESSION_NONE) session_start();
        $this->auth = new AuthService();
    }

    // GET / → redirect to login
    public function redirectToLogin(): void
    {
        $slug = $this->resolveSlugFromUri();
        if ($slug !== '') {
            $this->redirect('/pharmacy/' . $slug . '/login');
        }
        $this->redirect('/login');
    }

    // GET /login
    public function showLogin(): void { $this->loginForm(); }

    public function loginForm(): void
    {
        if (!empty($_SESSION['user_id'])) {
            $slug = $_SESSION['tenant_slug'] ?? $this->resolveSlugFromUri();
            $this->redirect('/pharmacy/' . $slug . '/dashboard');
        }
        $error = $_SESSION['login_error'] ?? '';
        unset($_SESSION['login_error']);
        require ROOT_PATH . '/Views/auth/login.php';
    }

    // POST /login
    public function login(): void
    {
		
		error_log('LOGIN POST HIT - email: ' . ($_POST['email'] ?? 'MISSING'));
		error_log('LOGIN POST - slug from URI: ' . $this->resolveSlugFromUri());
	
        $email    = trim($_POST['email']    ?? '');
        $password = trim($_POST['password'] ?? '');
        $clinicId = (int)(Config::get('CLINIC_ID') ?? 1);

        // Get slug from URL BEFORE session is set
        $slug = $this->resolveSlugFromUri();

        if ($email === '' || $password === '') {
            $_SESSION['login_error'] = 'Email and password are required.';
            $this->redirect('/pharmacy/' . $slug . '/login');
        }

        $result = $this->auth->attempt($email, $password, $clinicId);

        if ($result === true) {
            $_SESSION['tenant_slug'] = $slug;

            // ── Counter selection logic ──────────────────────────────────────
            // Roles that need a counter assigned: biller, cashier
            // All other roles: skip counter picker, proceed to dashboard
            $userRole = $_SESSION['role'] ?? $_SESSION['user_role'] ?? '';
            $needsCounter = in_array($userRole, ['biller', 'cashier', 'billing_staff'], true);

            if ($needsCounter && empty($_SESSION['counter_id'])) {
                // Check how many active counters exist for this clinic
                try {
                    $db = \App\Core\Database::tenant();
                    $clinicId = (int)(\App\Core\Config::get('CLINIC_ID') ?? $_SESSION['clinic_id'] ?? 1);
                    $stmt = $db->prepare(
                        "SELECT nId, vCounterName FROM tbl_counters
                         WHERE nClinicId = ? AND nStatus = 1
                         ORDER BY nId ASC"
                    );
                    $stmt->execute([$clinicId]);
                    $counters = $stmt->fetchAll(\PDO::FETCH_ASSOC);

                    if (count($counters) === 1) {
                        // Single counter — auto-assign, no picker needed
                        $_SESSION['counter_id']   = (int)$counters[0]['nId'];
                        $_SESSION['counter_name'] = $counters[0]['vCounterName'];
                    } elseif (count($counters) > 1) {
                        // Multiple counters — show picker page
                        // Store counters temporarily for the picker view
                        $_SESSION['_pending_counters'] = $counters;
                        $this->redirect('/pharmacy/' . $slug . '/select-counter');
                    }
                    // If 0 counters (table empty) → fall through to dashboard without counter
                } catch (\Exception $e) {
                    // tbl_counters may not exist yet — fall through gracefully
                }
            }
            // ── End counter logic ────────────────────────────────────────────

            $this->redirect('/pharmacy/' . $slug . '/dashboard');
        }

        if (is_array($result) && ($result['error'] ?? '') === 'locked') {
            $until = date('d-M-Y H:i', strtotime($result['until'] ?? 'now'));
            $_SESSION['login_error'] = "Account locked until {$until}.";
        } else {
            $_SESSION['login_error'] = 'Invalid email or password.';
        }

        $this->redirect('/pharmacy/' . $slug . '/login');
    }

    // POST /logout
    public function logout(): void
    {
        $slug = $_SESSION['tenant_slug'] ?? $this->resolveSlugFromUri();
        $this->auth->logout();
        $this->redirect('/pharmacy/' . $slug . '/login');
    }

    // GET /dashboard
    public function dashboard(): void
    {
        if (empty($_SESSION['user_id'])) {
            $slug = $_SESSION['tenant_slug'] ?? '';
            $this->redirect('/pharmacy/' . $slug . '/login');
        }

        $ctrl = new \App\Modules\Dashboard\DashboardController();
        $ctrl->index();
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Redirect to a full path. If path already starts with /pharmacy/ use as-is.
     */
    private function redirect(string $path): never
    {
        $base   = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        header('Location: ' . $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $base . $path);
        exit;
    }

    /**
     * Extract tenant slug from current REQUEST_URI.
     * Works even before session is established (e.g. during login POST).
     */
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
    // GET /select-counter — show counter picker (billing roles only)
    public function selectCounter(): void
    {
        if (empty($_SESSION['user_id'])) {
            $slug = $_SESSION['tenant_slug'] ?? '';
            $this->redirect('/pharmacy/' . $slug . '/login');
        }

        $slug     = $_SESSION['tenant_slug'] ?? $this->resolveSlugFromUri();
        $counters = $_SESSION['_pending_counters'] ?? [];
        $error    = $_SESSION['counter_error'] ?? '';
        unset($_SESSION['counter_error']);

        // If no counters pending (e.g. direct URL hit) → go to dashboard
        if (empty($counters)) {
            $this->redirect('/pharmacy/' . $slug . '/dashboard');
        }

        $actionUrl = ($_SERVER['HTTPS'] ?? 'off') !== 'off'
            ? 'https://' : 'http://';
        $actionUrl .= ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $actionUrl .= rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
        $actionUrl .= '/pharmacy/' . $slug . '/select-counter';

        require ROOT_PATH . '/Views/auth/select_counter.php';
    }

    // POST /select-counter — save chosen counter to session
    public function postSelectCounter(): void
    {
        if (empty($_SESSION['user_id'])) {
            $slug = $_SESSION['tenant_slug'] ?? '';
            $this->redirect('/pharmacy/' . $slug . '/login');
        }

        $slug       = $_SESSION['tenant_slug'] ?? $this->resolveSlugFromUri();
        $counters   = $_SESSION['_pending_counters'] ?? [];
        $counterId  = (int)($_POST['counter_id'] ?? 0);

        if ($counterId === 0) {
            $_SESSION['counter_error'] = 'Please select a counter.';
            $this->redirect('/pharmacy/' . $slug . '/select-counter');
        }

        // Validate the selected counter is in the allowed list
        $valid = array_filter($counters, fn($c) => (int)$c['nId'] === $counterId);
        if (empty($valid)) {
            $_SESSION['counter_error'] = 'Invalid counter selection.';
            $this->redirect('/pharmacy/' . $slug . '/select-counter');
        }

        $chosen = array_values($valid)[0];
        $_SESSION['counter_id']   = (int)$chosen['nId'];
        $_SESSION['counter_name'] = $chosen['vCounterName'];
        unset($_SESSION['_pending_counters']);

        $this->redirect('/pharmacy/' . $slug . '/dashboard');
    }


}