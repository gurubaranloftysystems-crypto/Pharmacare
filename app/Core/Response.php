<?php
// app/Core/Response.php

declare(strict_types=1);

namespace App\Core;

/**
 * Response
 *
 * Sends HTTP responses.
 *
 * JSON format (mandatory per AI_CONTEXT):
 *   Success : { "success": true,  "message": "...", "data": {...} }
 *   Error   : { "success": false, "message": "...", "errors": {...} }
 *   List    : { "success": true,  "data": [...], "total": n, "page": n, "per_page": n }
 */
final class Response
{
    // ── JSON ──────────────────────────────────────────────────────────────────

    /**
     * Send a success JSON response.
     *
     * @param  string       $message
     * @param  mixed        $data
     * @param  int          $status  HTTP status code
     */
    public function json(
        string $message,
        mixed  $data   = null,
        int    $status = 200
    ): void {
        $payload = [
            'success' => true,
            'message' => $message,
        ];

        if ($data !== null) {
            $payload['data'] = $data;
        }

        $this->sendJson($payload, $status);
    }

    /**
     * Send an error JSON response.
     *
     * @param  string               $message
     * @param  array<string,string> $errors  Field-level validation errors
     * @param  int                  $status  HTTP status code (default 422)
     */
    public function jsonError(
        string $message,
        array  $errors = [],
        int    $status = 422
    ): void {
        $payload = [
            'success' => false,
            'message' => $message,
        ];

        if (!empty($errors)) {
            $payload['errors'] = $errors;
        }

        $this->sendJson($payload, $status);
    }

    /**
     * Send a paginated list JSON response.
     *
     * @param  array<mixed> $data
     */
    public function jsonList(
        array $data,
        int   $total,
        int   $page,
        int   $perPage
    ): void {
        $this->sendJson([
            'success'  => true,
            'data'     => $data,
            'total'    => $total,
            'page'     => $page,
            'per_page' => $perPage,
        ], 200);
    }

    /**
     * Send a 403 Forbidden JSON response.
     */
    public function jsonForbidden(string $message = 'Access denied.'): void
    {
        $this->jsonError($message, [], 403);
    }

    /**
     * Send a 404 Not Found JSON response.
     */
    public function jsonNotFound(string $message = 'Resource not found.'): void
    {
        $this->jsonError($message, [], 404);
    }

    // ── Redirect ──────────────────────────────────────────────────────────────

    /**
     * HTTP redirect.
     *
     * @param string $url    Must be an internal path built with $baseUrl — never hardcoded.
     * @param int    $status 301 | 302 | 303
     */
    public function redirect(string $url, int $status = 302): void
    {
        http_response_code($status);
        header('Location: ' . $url);
        exit;
    }

    // ── View ──────────────────────────────────────────────────────────────────

    /**
     * Render a PHP view file.
     *
     * Looks for the template at:
     *   APP_PATH/Views/{template}.php
     *
     * @param  string              $template  e.g. 'drug/index'
     * @param  array<string,mixed> $data      Variables extracted into view scope
     * @throws \RuntimeException   when the view file does not exist
     */
    public function view(string $template, array $data = []): void
    {
        $file = ROOT_PATH . '/Views/' . ltrim($template, '/') . '.php';

        if (!is_file($file)) {
            throw new \RuntimeException("View not found: {$file}");
        }

        // Make $data keys available as variables inside the view.
        extract($data, EXTR_SKIP);

        // $baseUrl available in every view — never hardcode URLs.
        $baseUrl = rtrim(
            (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
            . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
            . '/' . Config::get('TENANT_SLUG', ''),
            '/'
        );

        require $file;
    }

    // ── Internal ──────────────────────────────────────────────────────────────

    /**
     * Encode payload as JSON and send with correct headers.
     *
     * @param  array<string,mixed> $payload
     */
    private function sendJson(array $payload, int $status): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');

        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

        if (Config::isDev()) {
            $flags |= JSON_PRETTY_PRINT;
        }

        echo json_encode($payload, $flags);
        exit;
    }
}
