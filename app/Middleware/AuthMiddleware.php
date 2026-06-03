<?php
// app/Middleware/AuthMiddleware.php

declare(strict_types=1);

namespace App\Middleware;

class AuthMiddleware
{
    public function handle(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (empty($_SESSION['user_id'])) {
            $this->redirectToLogin();
        }
    }

    private function redirectToLogin(): void
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $base   = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');

        // Get slug from session first, then fall back to URL
        $slug = $_SESSION['tenant_slug'] ?? $this->resolveSlugFromUri();

        if ($slug !== '') {
            $location = $scheme . '://' . $host . $base . '/pharmacy/' . $slug . '/login';
        } else {
            $location = $scheme . '://' . $host . $base . '/login';
        }

        header('Location: ' . $location);
        exit;
    }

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