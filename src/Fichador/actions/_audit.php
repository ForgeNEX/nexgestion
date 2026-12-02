<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

declare(strict_types=1);

function fichador_audit_log(
    PDO $pdo,
    string $entityType,
    ?string $entityId,
    string $action,
    mixed $beforeState,
    mixed $afterState,
    ?string $reason,
    ?int $performedBy
): void {
    $stmt = $pdo->prepare('
        INSERT INTO time_clock_audit_log
        (entity_type, entity_id, action, before_json, after_json, reason, performed_by, performed_at)
        VALUES
        (:entity_type, :entity_id, :action, :before_json, :after_json, :reason, :performed_by, CURRENT_TIMESTAMP)
    ');
    $stmt->execute([
        ':entity_type' => mb_substr(trim($entityType), 0, 80, 'UTF-8'),
        ':entity_id' => $entityId !== null ? mb_substr(trim($entityId), 0, 80, 'UTF-8') : null,
        ':action' => mb_substr(trim($action), 0, 80, 'UTF-8'),
        ':before_json' => $beforeState !== null ? json_encode($beforeState, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
        ':after_json' => $afterState !== null ? json_encode($afterState, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
        ':reason' => $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 500, 'UTF-8') : null,
        ':performed_by' => ($performedBy ?? 0) > 0 ? $performedBy : null,
    ]);
}
