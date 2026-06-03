<?php
// app/Core/Request.php

declare(strict_types=1);

namespace App\Core;

/**
 * Request
 *
 * Wraps the current HTTP request.
 * All input is sanitized before being returned to callers.
 *
 * No raw $_GET / $_POST / php://input should be accessed outside this class.
 */
final class Request
{
    private string $method;
    private string $uri;

    /** @var array<string,mixed> Merged GET + POST, sanitized strings */
    private array $input;

    /** @var array<string,mixed> Decoded JSON body (API requests) */
    private array $json;

    /** @var array<string,string> HTTP request headers */
    private array $headers;

    public function __construct()
    {
        $this->method  = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $this->uri     = $_SERVER['REQUEST_URI'] ?? '/';
        $this->headers = $this->parseHeaders();
        $this->input   = $this->sanitizeArray(array_merge($_GET, $_POST));
        $this->json    = $this->parseJsonBody();
    }

    // ── HTTP Method ───────────────────────────────────────────────────────────

    public function method(): string
    {
        return $this->method;
    }

    public function isGet(): bool
    {
        return $this->method === 'GET';
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    public function isAjax(): bool
    {
        return strtolower($this->header('X-Requested-With')) === 'xmlhttprequest';
    }

    // ── URI ───────────────────────────────────────────────────────────────────

    public function uri(): string
    {
        return $this->uri;
    }

    // ── Input ─────────────────────────────────────────────────────────────────

    /**
     * Get a sanitized string value from GET or POST.
     *
     * @param  string      $key
     * @param  string|null $default
     * @return string|null
     */
    public function input(string $key, ?string $default = null): ?string
    {
        $value = $this->input[$key] ?? null;

        if ($value === null) {
            return $default;
        }

        return (string) $value;
    }

    /**
     * Get a sanitized integer value from GET or POST.
     */
    public function inputInt(string $key, int $default = 0): int
    {
        $value = $this->input[$key] ?? null;

        if ($value === null || $value === '') {
            return $default;
        }

        return (int) filter_var($value, FILTER_SANITIZE_NUMBER_INT);
    }

    /**
     * Return all sanitized GET/POST input as an associative array.
     *
     * @return array<string,mixed>
     */
    public function all(): array
    {
        return $this->input;
    }

    /**
     * Return a subset of input keys.
     *
     * @param  string[] $keys
     * @return array<string,mixed>
     */
    public function only(array $keys): array
    {
        return array_intersect_key($this->input, array_flip($keys));
    }

    // ── JSON body ─────────────────────────────────────────────────────────────

    /**
     * Get a value from the decoded JSON request body (API endpoints).
     *
     * @param  string      $key
     * @param  mixed       $default
     * @return mixed
     */
    public function json(string $key, mixed $default = null): mixed
    {
        return $this->json[$key] ?? $default;
    }

    /**
     * Return the full decoded JSON body.
     *
     * @return array<string,mixed>
     */
    public function jsonAll(): array
    {
        return $this->json;
    }

    // ── Headers ───────────────────────────────────────────────────────────────

    /**
     * Get a request header value (case-insensitive lookup).
     */
    public function header(string $name, string $default = ''): string
    {
        $key = strtolower($name);

        return $this->headers[$key] ?? $default;
    }

    /**
     * Return the Bearer token from the Authorization header, if present.
     */
    public function bearerToken(): ?string
    {
        $auth = $this->header('Authorization');

        if (str_starts_with($auth, 'Bearer ')) {
            return substr($auth, 7);
        }

        return null;
    }

    /**
     * Return the X-Tenant-Slug header value.
     */
    public function tenantSlugHeader(): ?string
    {
        $slug = $this->header('X-Tenant-Slug');

        return $slug !== '' ? $slug : null;
    }

    // ── Pagination helpers ────────────────────────────────────────────────────

    /** Current page (≥ 1). */
    public function page(): int
    {
        return max(1, $this->inputInt('page', 1));
    }

    /** Records per page (10–100, default 25). */
    public function perPage(int $default = 25): int
    {
        $value = $this->inputInt('per_page', $default);

        return max(10, min(100, $value));
    }

    // ── Internal ──────────────────────────────────────────────────────────────

    /**
     * Recursively sanitize an input array.
     * Strings are stripped of tags; non-strings are cast to string or left as-is.
     *
     * @param  array<mixed,mixed> $data
     * @return array<mixed,mixed>
     */
    private function sanitizeArray(array $data): array
    {
        $clean = [];

        foreach ($data as $key => $value) {
            $cleanKey = is_string($key) ? strip_tags($key) : $key;

            if (is_array($value)) {
                $clean[$cleanKey] = $this->sanitizeArray($value);
            } elseif (is_string($value)) {
                $clean[$cleanKey] = strip_tags(trim($value));
            } else {
                $clean[$cleanKey] = $value;
            }
        }

        return $clean;
    }

    /**
     * Decode the raw JSON body when Content-Type is application/json.
     *
     * @return array<string,mixed>
     */
    private function parseJsonBody(): array
    {
        $contentType = strtolower($this->header('Content-Type'));

        if (!str_contains($contentType, 'application/json')) {
            return [];
        }

        $raw = file_get_contents('php://input');

        if ($raw === false || $raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        if (!is_array($decoded)) {
            return [];
        }

        return $decoded;
    }

    /**
     * Build a lowercase-keyed header map from $_SERVER.
     *
     * @return array<string,string>
     */
    private function parseHeaders(): array
    {
        $headers = [];

        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name           = str_replace('_', '-', strtolower(substr($key, 5)));
                $headers[$name] = (string) $value;
            } elseif (in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
                $name           = str_replace('_', '-', strtolower($key));
                $headers[$name] = (string) $value;
            }
        }

        return $headers;
    }
}
