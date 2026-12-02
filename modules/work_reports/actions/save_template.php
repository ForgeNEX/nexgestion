<?php
require_once __DIR__ . '/_guard.php';
$guard = work_reports_action_bootstrap(__FILE__, ['work_reports_admin.gestionar_plantillas'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/work_reports/actions/save_template.php
require_once __DIR__ . '/../../../config.php';
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/template_fields.php';

header('Content-Type: application/json');
global $pdo;

$id = !empty($_POST['id']) ? (int)$_POST['id'] : null;
$name = trim($_POST['name'] ?? '');
$structure = $_POST['structure'] ?? '[]';

if (empty($name)) {
    echo json_encode(['status' => 'error', 'message' => 'El nombre es obligatorio']);
    exit;
}

try {
    $decodedStructure = json_decode((string) $structure, true);
    $normalizedFields = work_reports_normalize_template_fields($decodedStructure);
    if ($normalizedFields === []) {
        throw new RuntimeException('La plantilla debe incluir al menos un campo valido.');
    }
    $structure = json_encode($normalizedFields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($structure)) {
        throw new RuntimeException('No se pudo serializar la estructura de la plantilla.');
    }

    if ($id) {
        $stmt = $pdo->prepare("UPDATE work_report_templates SET name = ?, structure_json = ? WHERE id = ?");
        $stmt->execute([$name, $structure, $id]);
    } else {
        $stmt = $pdo->prepare("INSERT INTO work_report_templates (name, structure_json) VALUES (?, ?)");
        $stmt->execute([$name, $structure]);
    }
    echo json_encode(['status' => 'success']);
    exit;
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    exit;
}
