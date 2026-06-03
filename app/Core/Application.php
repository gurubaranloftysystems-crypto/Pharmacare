<?php
// app/Core/App.php

declare(strict_types=1);

namespace App\Core;

use App\Core\Exceptions\ForbiddenException;
use App\Core\Exceptions\HttpException;
use App\Core\Exceptions\NotFoundException;

/**
 * Application kernel.
 *
 * Single responsibility: wire Router → load routes → dispatch.
 * Router is created here and exposed to routes.php as $router.
 * bootstrap.php creates App() and calls run() — nothing else.
 */
final class Application
{
    private Router $router;

    public function __construct()
    {
        $this->router = new Router();
    }

    public function run(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        try {
            $this->loadRoutes();
            $this->router->dispatch();   // no args — Router reads $_SERVER internally

        } catch (ForbiddenException $e) {
            $this->handleException($e, 403);
        } catch (NotFoundException $e) {
            $this->handleException($e, 404);
        } catch (HttpException $e) {
            $this->handleException($e, $e->getCode() ?: 500);
        } catch (\Throwable $e) {
            $this->handleException($e, 500);
        }
    }

    // ── Route loading ─────────────────────────────────────────────────────────

    private function loadRoutes(): void
    {
        $routesFile = APP_PATH . '/Config/routes.php';

        if (!is_file($routesFile)) {
            return;
        }

        $router = $this->router;   // routes.php uses $router->register(...)
        require $routesFile;
    }

    // ── Exception handling ────────────────────────────────────────────────────

    private function handleException(\Throwable $e, int $status): void
    {
        http_response_code($status);

        $isAjax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest'
               || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');

        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'message' => Config::isDev() ? $e->getMessage() : $this->genericMessage($status),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $viewFile = APP_PATH . '/Views/errors/' . $status . '.php';

        if (is_file($viewFile)) {
            $message = Config::isDev() ? $e->getMessage() : $this->genericMessage($status);
            require $viewFile;
        } else {
            // Temporary inline fallback until error views are built
            echo '<h1>' . $status . '</h1>';
            if (Config::isDev()) {
                echo '<pre>' . htmlspecialchars($e->getMessage()) . "\n\n"
                    . htmlspecialchars($e->getFile()) . ':' . $e->getLine()
                    . "\n\n" . htmlspecialchars($e->getTraceAsString()) . '</pre>';
            } else {
                echo '<p>' . htmlspecialchars($this->genericMessage($status)) . '</p>';
            }
        }

        exit;
    }

    private function genericMessage(int $status): string
    {
        return match ($status) {
            403     => 'Access denied.',
            404     => 'Page not found.',
            default => 'An unexpected error occurred.',
        };
    }
}
