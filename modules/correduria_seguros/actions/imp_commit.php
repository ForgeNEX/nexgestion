<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_importacion.importar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * IMPORTACIÓN · confirma un lote previamente validado (imp_preview) e inserta
 * las filas válidas, registrando el resultado en cs_import_logs.
 * Llamado por fetch (Accept json) → devuelve array que el router emite como JSON.
 */
require_once __DIR__ . '/../includes/mod_importacion.php';

cs_require('importar');

$token = (string)($_POST['token'] ?? '');
$path  = $token !== '' ? cs_import_tmp_path($token) : '';
if ($path === '' || !is_file($path)) return ['ok' => false, 'msg' => 'El lote de importación ha caducado. Vuelve a subir el archivo.', 'type' => 'error'];

$payload = json_decode((string)file_get_contents($path), true);
if (!is_array($payload) || empty($payload['entity'])) return ['ok' => false, 'msg' => 'Lote de importación corrupto.', 'type' => 'error'];

$entity = (string)$payload['entity'];
$entities = cs_import_entities();
if (!isset($entities[$entity])) return ['ok' => false, 'msg' => 'Entidad no válida.', 'type' => 'error'];

$valid = $payload['valid'] ?? [];
$imported = 0;
$pdo->beginTransaction();
try {
    foreach ($valid as $d) {
        cs_import_insert($pdo, $entity, $d);
        $imported++;
    }
    $counts = $payload['counts'] ?? ['total' => $imported, 'duplicates' => 0, 'errors' => 0];
    $pdo->prepare('INSERT INTO cs_import_logs (import_type, user_id, file_name, total_rows, imported_rows, error_rows, duplicate_rows, status, report)
                   VALUES (?,?,?,?,?,?,?,?,?)')
        ->execute([$entity, (int)($_SESSION['user_id'] ?? 1), (string)($payload['file_name'] ?? ''),
                   (int)($counts['total'] ?? $imported), $imported, (int)($counts['errors'] ?? 0),
                   (int)($counts['duplicates'] ?? 0), 'completado',
                   json_encode(['rejected' => $payload['rejected'] ?? [], 'token' => $token], JSON_UNESCAPED_UNICODE)]);
    $logId = (int)$pdo->lastInsertId();
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al importar: ' . $e->getMessage(), 'type' => 'error'];
}

cs_notify(1, 'importacion', 'Importación completada',
    $imported . ' ' . $entities[$entity]['label'] . ' importados.', cs_url('importacion', ['tab' => 'historial']));

return ['ok' => true, 'imported' => $imported, 'log_id' => $logId,
        'msg' => $imported . ' ' . strtolower($entities[$entity]['label']) . ' importados correctamente.'];
