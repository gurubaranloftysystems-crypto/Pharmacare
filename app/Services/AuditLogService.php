<?php
// app/Services/AuditLogService.php

declare(strict_types=1);

namespace App\Services;

/**
 * AuditLogService
 *
 * Phase 1: No-op stub — all method calls succeed silently.
 * Phase 2 (PM-11): Replace the body of log() with real DB writes.
 * No other files need to change; the signature is frozen.
 */
class AuditLogService
{
    /**
     * Record an audit event.
     *
     * @param int    $userId     Who performed the action
     * @param int    $clinicId   Tenant/clinic scope
     * @param string $entity     Table / domain (e.g. 'supplier', 'drug')
     * @param int    $entityId   Primary key of the affected row
     * @param string $action     Verb: 'created' | 'updated' | 'deleted' | 'status_changed'
     * @param array  $oldValues  Snapshot before the change (empty on create)
     * @param array  $newValues  Snapshot after the change  (empty on delete)
     */
    public function log(
        int    $userId,
        int    $clinicId,
        string $entity,
        int    $entityId,
        string $action,
        array  $oldValues = [],
        array  $newValues = []
    ): void {
        // Phase 1 — stub: intentionally no-op.
        // Phase 2 — uncomment and implement:
        //
        // $db = \App\Core\Database::getInstance();
        // $db->execute(
        //     "INSERT INTO tbl_audit_log
        //         (nUserId, nClinicId, vEntity, nEntityId, vAction, jOldValues, jNewValues, dCreatedAt)
        //      VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
        //     [
        //         $userId,
        //         $clinicId,
        //         $entity,
        //         $entityId,
        //         $action,
        //         json_encode($oldValues),
        //         json_encode($newValues),
        //     ]
        // );
    }
}
