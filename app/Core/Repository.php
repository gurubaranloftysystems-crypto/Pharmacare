<?php
// app/Core/Repository.php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOStatement;

/**
 * Repository — Base
 *
 * All module repositories extend this class.
 *
 * Provides:
 *   $this->db        — PDO connection to the tenant database
 *   $this->tenantId  — integer tenant ID, injected by the service layer
 *
 * Mandatory rules (per AI_CONTEXT):
 *   - Every query MUST include: WHERE nTenantId = ?
 *   - Every query MUST include: AND nStatus != 3
 *   - Always use prepared statements: $this->db->prepare()
 *   - Never use SELECT *
 *   - Never concatenate values into SQL strings
 *   - Always specify selected columns explicitly
 *
 * Forbidden:
 *   - No business logic
 *   - No HTML
 *   - No service calls
 */
abstract class Repository
{
    protected PDO $db;
    protected int $tenantId;

    /**
     * @param int $tenantId  Resolved tenant ID from the controller/service layer.
     */
    public function __construct(int $tenantId)
    {
        $this->tenantId = $tenantId;
        $this->db       = Database::tenant();
    }

    // ── Prepared statement helpers ────────────────────────────────────────────

    /**
     * Prepare and execute a statement, returning the PDOStatement.
     *
     * @param  string  $sql
     * @param  mixed[] $bindings
     */
    protected function execute(string $sql, array $bindings = []): PDOStatement
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($bindings);

        return $stmt;
    }

    /**
     * Fetch a single row as an associative array.
     * Returns null when no row matches.
     *
     * @param  string  $sql
     * @param  mixed[] $bindings
     * @return array<string,mixed>|null
     */
    protected function fetchOne(string $sql, array $bindings = []): ?array
    {
        $result = $this->execute($sql, $bindings)->fetch(PDO::FETCH_ASSOC);

        return $result !== false ? $result : null;
    }

    /**
     * Fetch all matching rows.
     *
     * @param  string  $sql
     * @param  mixed[] $bindings
     * @return array<int, array<string,mixed>>
     */
    protected function fetchAll(string $sql, array $bindings = []): array
    {
        return $this->execute($sql, $bindings)->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Execute an INSERT and return the last inserted ID.
     *
     * @param  string  $sql
     * @param  mixed[] $bindings
     */
    protected function insert(string $sql, array $bindings = []): int
    {
        $this->execute($sql, $bindings);

        return (int) $this->db->lastInsertId();
    }

    /**
     * Execute an UPDATE or DELETE and return the number of affected rows.
     *
     * @param  string  $sql
     * @param  mixed[] $bindings
     */
    protected function update(string $sql, array $bindings = []): int
    {
        return $this->execute($sql, $bindings)->rowCount();
    }

    // ── Pagination helpers ────────────────────────────────────────────────────

    /**
     * Calculate LIMIT offset from page and per_page.
     *
     * @param  int $page    1-based page number
     * @param  int $perPage Records per page (default 25)
     */
    protected function offset(int $page, int $perPage = 25): int
    {
        return ($page - 1) * $perPage;
    }

    /**
     * Count total matching rows for a given WHERE clause.
     * The caller provides everything after FROM, including WHERE with
     * nTenantId and nStatus bindings.
     *
     * @param  string  $fromClause  e.g. "FROM tbl_drugs WHERE nTenantId=? AND nStatus!=3"
     * @param  mixed[] $bindings
     */
    protected function countRows(string $fromClause, array $bindings = []): int
    {
        $sql    = "SELECT COUNT(*) {$fromClause}";
        $stmt   = $this->db->prepare($sql);
        $stmt->execute($bindings);

        return (int) $stmt->fetchColumn();
    }

    // ── Transaction helpers ───────────────────────────────────────────────────

    protected function beginTransaction(): void
    {
        $this->db->beginTransaction();
    }

    protected function commit(): void
    {
        $this->db->commit();
    }

    protected function rollback(): void
    {
        if ($this->db->inTransaction()) {
            $this->db->rollBack();
        }
    }
}
