<?php
require_once __DIR__ . '/_guard.php';
$guard = work_reports_action_bootstrap(__FILE__, ['work_reports_my_tasks.ver_propios'], ['POST']);
if (!$guard['ok']) return $guard;

require_once __DIR__ . '/../lib/template_fields.php';
header('Content-Type: application/json');
global $pdo;

$userId = (int) ($GLOBALS['current_user_id'] ?? 0);
$planId = max(0, (int) ($_POST['plan_id'] ?? 0));
$assignmentId = max(0, (int) ($_POST['assignment_id'] ?? 0));
$intent = (string) ($_POST['intent'] ?? 'draft');
$rawData = json_decode((string) ($_POST['data_json'] ?? '[]'), true);
$data = is_array($rawData) ? array_values($rawData) : [];
if ($planId <= 0 || $assignmentId <= 0 || !in_array($intent, ['draft', 'submit'], true)) {
    echo json_encode(['status' => 'error', 'message' => 'Datos de entrega no válidos.']); exit;
}

try {
    $stmt = $pdo->prepare('SELECT a.*, d.status AS delivery_status
        FROM work_route_form_assignments a
        INNER JOIN work_route_plans rp ON rp.id = a.plan_id
        LEFT JOIN work_route_form_deliveries d ON d.form_assignment_id = a.id AND d.submitted_by = :delivery_user_id
        WHERE a.id = :assignment_id AND a.plan_id = :plan_id AND (
            EXISTS (SELECT 1 FROM work_route_plan_members m WHERE m.plan_id = rp.id AND m.user_id = :member_user_id)
            OR EXISTS (SELECT 1 FROM work_route_plan_points p WHERE p.plan_id = rp.id AND p.assignee_user_id = :point_user_id)
        ) LIMIT 1');
    $stmt->execute([
        ':delivery_user_id' => $userId,
        ':member_user_id' => $userId,
        ':point_user_id' => $userId,
        ':assignment_id' => $assignmentId,
        ':plan_id' => $planId,
    ]);
    $assignment = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$assignment) throw new RuntimeException('Esta tarea no está asignada a tu usuario.');
    if (in_array((string) ($assignment['delivery_status'] ?? ''), ['submitted', 'approved'], true)) throw new RuntimeException('Este formulario ya fue enviado.');

    $byKey = [];
    foreach ($data as $item) if (is_array($item) && !empty($item['key'])) $byKey[(string) $item['key']] = $item;
    $uploaded = $_FILES['files'] ?? null;
    if (is_array($uploaded) && is_array($uploaded['name'] ?? null)) {
        $allowed = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
            'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        ];
        $directory = app_module_upload_dir('work_reports', 'uploads');
        foreach ($uploaded['name'] as $key => $name) {
            $error = (int) ($uploaded['error'][$key] ?? UPLOAD_ERR_NO_FILE);
            if ($error === UPLOAD_ERR_NO_FILE) continue;
            if ($error !== UPLOAD_ERR_OK) throw new RuntimeException('No se pudo subir el archivo adjunto.');
            $tmpName = (string) ($uploaded['tmp_name'][$key] ?? '');
            $mime = strtolower((string) ($uploaded['type'][$key] ?? ''));
            $size = (int) ($uploaded['size'][$key] ?? 0);
            if (!isset($allowed[$mime]) || $size <= 0 || $size > 8 * 1024 * 1024 || !is_uploaded_file($tmpName)) throw new RuntimeException('El archivo adjunto no es válido.');
            if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) throw new RuntimeException('No se pudo preparar el almacenamiento de archivos.');
            $stored = 'wr_' . bin2hex(random_bytes(12)) . '.' . $allowed[$mime];
            if (!move_uploaded_file($tmpName, $directory . '/' . $stored)) throw new RuntimeException('No se pudo guardar el archivo adjunto.');
            $entry = $byKey[(string) $key] ?? ['key' => (string) $key];
            $entry['files'] = is_array($entry['files'] ?? null) ? $entry['files'] : [];
            $path = app_module_upload_relative_dir('work_reports', 'uploads') . '/' . $stored;
            $entry['files'][] = ['name' => mb_substr((string) $name, 0, 120, 'UTF-8'), 'type' => $mime, 'path' => $path, 'url' => $path];
            $byKey[(string) $key] = $entry;
        }
        $data = array_values($byKey);
    }
    if ($intent === 'submit') {
        foreach (work_reports_normalize_template_fields(json_decode((string) $assignment['structure_json_snapshot'], true)) as $field) {
            if (empty($field['required']) || !work_reports_field_is_visible($field, $byKey)) continue;
            $value = $byKey[(string) $field['key']] ?? [];
            if ((string) $field['type'] === 'check' && empty($value['value'])) throw new RuntimeException('Completa: ' . $field['label']);
            if ((string) $field['type'] === 'text' && trim((string) ($value['value'] ?? '')) === '') throw new RuntimeException('Completa: ' . $field['label']);
            if (in_array((string) $field['type'], ['photo', 'doc'], true) && empty($value['files'])) throw new RuntimeException('Adjunta: ' . $field['label']);
        }
    }
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($json) || strlen($json) > 1000000) throw new RuntimeException('El contenido del parte no es válido.');
    $status = $intent === 'submit' ? 'submitted' : 'draft';
    $sql = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
        ? "INSERT INTO work_route_form_deliveries (form_assignment_id, submitted_by, status, data_json, submitted_at, created_at, updated_at) VALUES (:assignment_id, :user_id, :status, :data_json, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP) ON CONFLICT(form_assignment_id, submitted_by) DO UPDATE SET status = CASE WHEN work_route_form_deliveries.status = 'returned' AND excluded.status = 'draft' THEN 'returned' ELSE excluded.status END, data_json = excluded.data_json, submitted_at = CASE WHEN excluded.status = 'submitted' THEN CURRENT_TIMESTAMP ELSE work_route_form_deliveries.submitted_at END, returned_note = CASE WHEN excluded.status = 'submitted' THEN NULL ELSE work_route_form_deliveries.returned_note END, updated_at = CURRENT_TIMESTAMP"
        : "INSERT INTO work_route_form_deliveries (form_assignment_id, submitted_by, status, data_json, submitted_at, created_at, updated_at) VALUES (:assignment_id, :user_id, :status, :data_json, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP) ON DUPLICATE KEY UPDATE status = IF(status = 'returned' AND VALUES(status) = 'draft', 'returned', VALUES(status)), data_json = VALUES(data_json), submitted_at = IF(VALUES(status) = 'submitted', CURRENT_TIMESTAMP, submitted_at), returned_note = IF(VALUES(status) = 'submitted', NULL, returned_note), updated_at = CURRENT_TIMESTAMP";
    $pdo->prepare($sql)->execute([':assignment_id' => $assignmentId, ':user_id' => $userId, ':status' => $status, ':data_json' => $json]);
    if ($intent === 'submit') $pdo->prepare("UPDATE work_route_plans SET status = 'under_review', updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status NOT IN ('closed','cancelled')")->execute([$planId]);
    echo json_encode(['status' => 'success', 'message' => $intent === 'submit' ? 'Parte enviado para revisión.' : 'Borrador guardado.']);
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
