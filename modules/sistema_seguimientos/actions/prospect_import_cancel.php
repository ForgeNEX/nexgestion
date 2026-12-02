<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.importar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Cancela una importación en curso: borra el lote temporal asociado al token
 * y devuelve al usuario al asistente de importación (Paso 1).
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

$token = preg_replace('/[^a-f0-9]/', '', (string)gpc_post('token', ''));
if ($token && strlen($token) >= 16) {
    try { $pdo->prepare("DELETE FROM mod_gpc_import_batches WHERE token=?")->execute([$token]); } catch(Throwable $e) {}
    $batchPath = sys_get_temp_dir() . '/gpc_import_' . $token . '.json';
    if (is_file($batchPath)) @unlink($batchPath);
    $progressPath = sys_get_temp_dir() . '/gpc_import_progress_' . $token . '.json';
    if (is_file($progressPath)) @unlink($progressPath);
}

// Render: volver a la pantalla de importación (Paso 1).
$_GET['mode'] = 'import';
return [
    'ok'      => true,
    'message' => 'Importación cancelada. Las filas pendientes se han descartado.',
];
