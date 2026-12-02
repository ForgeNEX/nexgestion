<?php
require_once __DIR__ . '/_guard.php';
$guard = work_reports_action_bootstrap(__FILE__, ['work_reports_free_report.ver_propios'], ['POST']);
if (!$guard['ok']) return $guard;

require_once __DIR__ . '/../lib/template_fields.php';
header('Content-Type: application/json; charset=utf-8');
global $pdo;

$userId = (int) ($GLOBALS['current_user_id'] ?? 0);
$reportId = max(0, (int) ($_POST['report_id'] ?? 0));
$templateId = max(0, (int) ($_POST['template_id'] ?? 0));
$destination = trim((string) ($_POST['manual_destination'] ?? ''));
$contact = trim((string) ($_POST['manual_contact'] ?? ''));
$address = trim((string) ($_POST['manual_address'] ?? ''));
$originType = trim((string) ($_POST['origin_type'] ?? 'other'));
$arrival = trim((string) ($_POST['arrival_time'] ?? '')) ?: null;
$departure = trim((string) ($_POST['departure_time'] ?? '')) ?: null;
$breakMinutes = max(0, (int) ($_POST['break_minutes'] ?? 0));
$travelKm = is_numeric($_POST['travel_km'] ?? null) ? max(0, (float) $_POST['travel_km']) : null;
$latitude = is_numeric($_POST['latitude'] ?? null) ? (float) $_POST['latitude'] : null;
$longitude = is_numeric($_POST['longitude'] ?? null) ? (float) $_POST['longitude'] : null;
$rawData = json_decode((string) ($_POST['data_json'] ?? '[]'), true);
$data = is_array($rawData) ? array_values($rawData) : [];
$allowedOrigins = ['emergency', 'manager_request', 'client_request', 'recurring', 'other'];

if ($userId <= 0 || $templateId <= 0 || $destination === '' || !in_array($originType, $allowedOrigins, true)) {
    echo json_encode(['status' => 'error', 'message' => 'Indica el destino, el origen y el tipo de parte libre.']);
    exit;
}

try {
    $templateStmt = $pdo->prepare("SELECT id, name, structure_json FROM work_report_templates WHERE id = ? AND is_active = 1 AND usage_scope = 'free' LIMIT 1");
    $templateStmt->execute([$templateId]);
    $template = $templateStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$template) throw new RuntimeException('El tipo de parte libre seleccionado no está disponible.');

    $byKey = [];
    foreach ($data as $item) {
        if (is_array($item) && !empty($item['key'])) $byKey[(string) $item['key']] = $item;
    }
    $newFilePaths = [];
    $files = $_FILES['files'] ?? null;
    if (is_array($files) && is_array($files['name'] ?? null)) {
        $allowedFiles = [
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
            'application/pdf' => 'pdf', 'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        ];
        $directory = app_module_upload_dir('work_reports', 'uploads');
        foreach ($files['name'] as $key => $name) {
            $error = (int) ($files['error'][$key] ?? UPLOAD_ERR_NO_FILE);
            if ($error === UPLOAD_ERR_NO_FILE) continue;
            if ($error !== UPLOAD_ERR_OK) throw new RuntimeException('No se pudo subir un archivo adjunto.');
            $temporary = (string) ($files['tmp_name'][$key] ?? '');
            $mime = strtolower((string) ($files['type'][$key] ?? ''));
            $size = (int) ($files['size'][$key] ?? 0);
            if (!isset($allowedFiles[$mime]) || $size <= 0 || $size > 8 * 1024 * 1024 || !is_uploaded_file($temporary)) {
                throw new RuntimeException('Uno de los adjuntos no es válido.');
            }
            if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) throw new RuntimeException('No se pudo preparar el almacenamiento de adjuntos.');
            $stored = 'wrf_' . bin2hex(random_bytes(12)) . '.' . $allowedFiles[$mime];
            if (!move_uploaded_file($temporary, $directory . '/' . $stored)) throw new RuntimeException('No se pudo guardar un adjunto.');
            $entry = $byKey[(string) $key] ?? ['key' => (string) $key];
            $entry['files'] = is_array($entry['files'] ?? null) ? $entry['files'] : [];
            $path = app_module_upload_relative_dir('work_reports', 'uploads') . '/' . $stored;
            $entry['files'][] = ['name' => mb_substr((string) $name, 0, 120, 'UTF-8'), 'type' => $mime, 'path' => $path, 'url' => $path];
            $newFilePaths[] = $path;
            $byKey[(string) $key] = $entry;
        }
        $data = array_values($byKey);
    }

    foreach (work_reports_normalize_template_fields(json_decode((string) $template['structure_json'], true)) as $field) {
        if (empty($field['required']) || !work_reports_field_is_visible($field, $byKey)) continue;
        $value = $byKey[(string) $field['key']] ?? [];
        $type = (string) ($field['type'] ?? 'text');
        if ($type === 'check' && empty($value['value'])) throw new RuntimeException('Completa: ' . $field['label']);
        if ($type === 'text' && trim((string) ($value['value'] ?? '')) === '') throw new RuntimeException('Completa: ' . $field['label']);
        if (in_array($type, ['photo', 'doc'], true) && empty($value['files'])) throw new RuntimeException('Adjunta: ' . $field['label']);
    }
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($json) || strlen($json) > 1000000) throw new RuntimeException('El contenido del parte no es válido.');

    $pdo->beginTransaction();
    $params = [':template_id' => $templateId, ':user_id' => $userId, ':arrival_time' => $arrival, ':departure_time' => $departure, ':break_minutes' => $breakMinutes, ':data_json' => $json, ':destination' => $destination, ':contact' => $contact ?: null, ':address' => $address ?: null, ':origin_type' => $originType, ':latitude' => $latitude, ':longitude' => $longitude, ':travel_km' => $travelKm];
    if ($reportId > 0) {
        $update = $pdo->prepare("UPDATE work_reports SET template_id = :template_id, arrival_time = :arrival_time, departure_time = :departure_time, break_minutes = :break_minutes, data_json = :data_json, status = 'submitted', manual_destination = :destination, manual_contact = :contact, manual_address = :address, origin_type = :origin_type, latitude = :latitude, longitude = :longitude, travel_km = :travel_km, review_note = NULL, reviewed_by = NULL, reviewed_at = NULL WHERE id = :report_id AND user_id = :user_id AND report_kind = 'free' AND status = 'returned'");
        $update->execute($params + [':report_id' => $reportId]);
        if ($update->rowCount() === 0) throw new RuntimeException('Este parte libre ya no está disponible para corregir.');
    } else {
        $insert = $pdo->prepare("INSERT INTO work_reports (template_id, client_id, user_id, arrival_time, departure_time, break_minutes, data_json, status, report_kind, manual_destination, manual_contact, manual_address, origin_type, latitude, longitude, travel_km) VALUES (:template_id, NULL, :user_id, :arrival_time, :departure_time, :break_minutes, :data_json, 'submitted', 'free', :destination, :contact, :address, :origin_type, :latitude, :longitude, :travel_km)");
        $insert->execute($params);
        $reportId = (int) $pdo->lastInsertId();
    }
    $fileStmt = $pdo->prepare('INSERT INTO work_report_files (report_id, file_path, file_type, label) VALUES (?, ?, ?, ?)');
    foreach ($data as $item) {
        foreach (is_array($item['files'] ?? null) ? $item['files'] : [] as $file) {
            if (!is_array($file) || empty($file['path']) || !in_array((string) $file['path'], $newFilePaths, true)) continue;
            $fileStmt->execute([$reportId, (string) $file['path'], (string) ($file['type'] ?? 'file'), (string) ($item['label'] ?? $item['key'] ?? 'Adjunto')]);
        }
    }
    $pdo->commit();
    echo json_encode(['status' => 'success', 'message' => 'Parte libre enviado para revisión.', 'report_id' => $reportId]);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['status' => 'error', 'message' => $exception->getMessage()]);
}
