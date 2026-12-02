<?php
require_once __DIR__ . '/_guard.php';
$guard = work_reports_action_bootstrap(__FILE__, ['work_reports_create.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/work_reports/actions/save_report.php
require_once __DIR__ . '/../../../config.php';
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../auth.php';

header('Content-Type: application/json');
global $pdo;

$user = auth_get_current_user($pdo);
if (!$user) {
    echo json_encode(['status' => 'error', 'message' => 'Sesión expirada']);
    exit;
}

$templateId = (int)($_POST['template_id'] ?? 0);
$clientId = (int)($_POST['client_id'] ?? 0);
$planPointId = (int)($_POST['plan_point_id'] ?? 0);
$arrival = !empty($_POST['arrival_time']) ? $_POST['arrival_time'] : null;
$departure = !empty($_POST['departure_time']) ? $_POST['departure_time'] : null;
$break = (int)($_POST['break_minutes'] ?? 0);
$destinationsJson = $_POST['destinations_json'] ?? '[]';
$dataJson = $_POST['data_json'] ?? '[]';

if ($templateId <= 0 || $clientId <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Plantilla y cliente son obligatorios']);
    exit;
}

try {
    $pdo->beginTransaction();

    $hasColumn = static function (PDO $pdo, string $table, string $column): bool {
        static $cache = [];
        $key = $table . '.' . $column;
        if (array_key_exists($key, $cache)) return $cache[$key];
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        try {
            if ($driver === 'sqlite') {
                $rows = $pdo->query("PRAGMA table_info(" . $table . ")")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $row) {
                    if (isset($row['name']) && (string) $row['name'] === $column) {
                        return $cache[$key] = true;
                    }
                }
                return $cache[$key] = false;
            }
            $stmt = $pdo->prepare("SHOW COLUMNS FROM `" . $table . "` LIKE ?");
            $stmt->execute([$column]);
            return $cache[$key] = ((bool) $stmt->fetch(PDO::FETCH_ASSOC));
        } catch (Throwable $e) {
            return $cache[$key] = false;
        }
    };

    $stmtTemplate = $pdo->prepare('SELECT id FROM work_report_templates WHERE id = ? LIMIT 1');
    $stmtTemplate->execute([$templateId]);
    if (!$stmtTemplate->fetchColumn()) {
        throw new RuntimeException('La plantilla seleccionada no existe.');
    }

    $stmtClient = $pdo->prepare('SELECT id FROM clients WHERE id = ? LIMIT 1');
    $stmtClient->execute([$clientId]);
    if (!$stmtClient->fetchColumn()) {
        throw new RuntimeException('El cliente seleccionado no existe.');
    }

    $columns = ['template_id', 'client_id', 'user_id', 'arrival_time', 'departure_time', 'break_minutes', 'data_json', 'status'];
    $values = [$templateId, $clientId, $user['id'], $arrival, $departure, $break, $dataJson, 'submitted'];
    if ($hasColumn($pdo, 'work_reports', 'destinations_json')) {
        array_splice($columns, 6, 0, ['destinations_json']);
        array_splice($values, 6, 0, [$destinationsJson]);
    }
    if ($hasColumn($pdo, 'work_reports', 'plan_point_id')) {
        array_splice($columns, 3, 0, ['plan_point_id']);
        array_splice($values, 3, 0, [$planPointId > 0 ? $planPointId : null]);
    }
    $placeholders = rtrim(str_repeat('?,', count($columns)), ',');
    $sql = "INSERT INTO work_reports (" . implode(', ', $columns) . ") VALUES (" . $placeholders . ")";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($values);
    $reportId = $pdo->lastInsertId();

    // Procesar archivos adjuntos en el JSON para indexarlos
    $fields = json_decode($dataJson, true);
    if (is_array($fields)) {
        $stmtFile = $pdo->prepare("INSERT INTO work_report_files (report_id, file_path, file_type, label) VALUES (?, ?, ?, ?)");
        foreach ($fields as $f) {
            if (!empty($f['files']) && is_array($f['files'])) {
                foreach ($f['files'] as $file) {
                    $stmtFile->execute([$reportId, $file['path'], $f['type'], $f['label']]);
                }
            }
        }
    }

    if ($planPointId > 0 && $hasColumn($pdo, 'work_route_plan_points', 'status')) {
        try {
            $stmtPoint = $pdo->prepare("UPDATE work_route_plan_points SET status = 'completed', completed_at = CURRENT_TIMESTAMP, completed_by = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
            $stmtPoint->execute([(int) $user['id'], $planPointId]);
        } catch (Throwable $ignored) {
        }
    }

    $pdo->commit();
    echo json_encode(['status' => 'success']);
    exit;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    exit;
}
