<?php
// app/Core/Database.php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;

/**
 * Database
 *
 * PDO singleton manager.
 * Maintains one connection per database name.
 * Database names are ALWAYS read from Config — never hardcoded.
 *
 * Usage:
 *   $db = Database::tenant();   // tenant DB (pharmacare_{slug})
 *   $db = Database::master();   // master DB (pharmacare)
 */
final class Database
{
    /** @var array<string, PDO> */
    private static array $connections = [];

    /** PDO connection options applied to every connection */
    private static array $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
    ];

    // ── Public factories ──────────────────────────────────────────────────────

    /**
     * Return the tenant database connection.
     * Database name is read from Config (TENANT_DB).
     */
    public static function tenant(): PDO
    {
        $dbName = Config::require('TENANT_DB');

        return self::connection($dbName);
    }

    /**
     * Return the master database connection.
     * Database name is read from Config (MASTER_DB).
     */
    public static function master(): PDO
    {
        $dbName = Config::require('MASTER_DB');

        return self::connection($dbName);
    }

    // ── Internal ──────────────────────────────────────────────────────────────

    /**
     * Return (or create) a singleton PDO connection for a given database name.
     *
     * @throws \RuntimeException on connection failure
     */
    private static function connection(string $dbName): PDO
    {
        if (isset(self::$connections[$dbName])) {
            return self::$connections[$dbName];
        }

        $host = Config::require('DB_HOST');
        $port = Config::get('DB_PORT', '3306');
        $user = Config::require('DB_USERNAME');
        $pass = Config::get('DB_PASSWORD', '');

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $host,
            $port,
            $dbName
        );

        try {
            $pdo = new PDO($dsn, $user, $pass, self::$options);
        } catch (PDOException $e) {
            // Never expose credentials or stack trace to the client.
            $message = Config::isDev()
                ? 'Database connection failed: ' . $e->getMessage()
                : 'Database connection failed.';

            throw new \RuntimeException($message, (int) $e->getCode(), $e);
        }

        self::$connections[$dbName] = $pdo;

        return $pdo;
    }

    /**
     * Close all connections (useful in CLI scripts / tests).
     */
    public static function closeAll(): void
    {
        self::$connections = [];
    }

    // ── Prevent instantiation ─────────────────────────────────────────────────
    private function __construct() {}
    private function __clone() {}
}
