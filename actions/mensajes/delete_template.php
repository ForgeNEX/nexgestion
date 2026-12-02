<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$templateId = (int) ($_POST['template_id'] ?? 0);
if ($templateId <= 0) {
    return ['ok' => false, 'error' => 'Plantilla inválida.'];
}

try {
    $stmt = $pdo->prepare('DELETE FROM email_campaign_templates WHERE id = :id');
    $stmt->execute([':id' => $templateId]);
    return ['ok' => true, 'error' => null, 'result_type' => 'template_deleted'];
} catch (Throwable $e) {
    error_log('Error al eliminar plantilla de campaña: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la plantilla.'];
}

