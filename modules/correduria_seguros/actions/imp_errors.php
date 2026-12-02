<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_importacion.importar'], ['POST', 'GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * IMPORTACIÓN · descarga en CSV las filas rechazadas (errores + duplicados) de
 * un lote, con el motivo, para corregir y reimportar. Emite el fichero.
 */
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_importacion.php';

cs_require('importar');

$token = (string)($_GET['token'] ?? $_POST['token'] ?? '');
$path  = $token !== '' ? cs_import_tmp_path($token) : '';

// Alternativa: por id de log (lee el token guardado en el report).
if (($path === '' || !is_file($path)) && !empty($_GET['log_id'] ?? $_POST['log_id'] ?? null)) {
    $logId = (int)($_GET['log_id'] ?? $_POST['log_id']);
    $st = $pdo->prepare('SELECT report FROM cs_import_logs WHERE id = ?');
    $st->execute([$logId]);
    $rep = json_decode((string)$st->fetchColumn(), true) ?: [];
    if (!empty($rep['token'])) { $token = (string)$rep['token']; $path = cs_import_tmp_path($token); }
}

if ($path === '' || !is_file($path)) { http_response_code(404); echo 'Lote no encontrado o caducado.'; return; }

$payload  = json_decode((string)file_get_contents($path), true) ?: [];
$colKeys  = $payload['col_keys'] ?? [];
$colLabels= $payload['col_labels'] ?? [];
$rejected = $payload['rejected'] ?? [];

$header = array_merge(['Línea', 'Tipo', 'Motivo'], $colLabels);
$rows = [];
foreach ($rejected as $r) {
    $line = array_merge(
        [(int)($r['line'] ?? 0), $r['kind'] === 'duplicate' ? 'Duplicado' : 'Error', (string)($r['reason'] ?? '')],
        array_map(fn($k) => (string)($r['data'][$k] ?? ''), $colKeys)
    );
    $rows[] = $line;
}

cs_export_emit('csv', 'errores_importacion_' . ($payload['entity'] ?? 'lote'), $header, $rows,
    ['title' => 'Filas rechazadas']);
return;
