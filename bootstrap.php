<?php
// bootstrap.php

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '1');

set_exception_handler(function (\Throwable $e): void {
    echo '<pre>';
    echo 'ERROR: ' . $e->getMessage() . "\n\n";
    echo 'FILE: '  . $e->getFile()    . "\n";
    echo 'LINE: '  . $e->getLine()    . "\n\n";
    echo $e->getTraceAsString();
    echo '</pre>';
    exit;
});

// ── 1. PSR-4 Autoloader ───────────────────────────────────────────────────────
spl_autoload_register(function (string $class): void {
    $prefixes = ['App\\' => APP_PATH . '/'];

    foreach ($prefixes as $prefix => $baseDir) {
        $len = strlen($prefix);
        if (strncmp($class, $prefix, $len) !== 0) {
            continue;
        }
        $file = $baseDir . str_replace('\\', '/', substr($class, $len)) . '.php';
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});

// ── 2. Load .env ──────────────────────────────────────────────────────────────
$envFile = ROOT_PATH . '/.env';

if (!is_file($envFile)) {
    http_response_code(500);
    exit('Configuration error: .env file not found.');
}

foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    $line = trim($line);
    if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
        continue;
    }
    [$key, $value] = explode('=', $line, 2);
    $key   = trim($key);
    $value = trim($value);
    if ($key === '') continue;
    $_ENV[$key] = $_SERVER[$key] = $value;
    putenv("{$key}={$value}");
}

// ── 3. Boot ───────────────────────────────────────────────────────────────────
use App\Core\Config;
use App\Core\Application;

Config::load($_ENV);

// App owns the Router — single instance, no passing needed
$app = new Application();
$app->run();
