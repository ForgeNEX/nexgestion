<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · opcion_orden.
 *
 * Guarda el nuevo orden de las opciones de una lista tras arrastrarlas.
 * Recibe la lista y los ids en su nuevo orden (`ids[]`).
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_config.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/campos.php';

if (!function_exists('cv_cfg_log')) {
    function cv_cfg_log(string $ambito, string $objeto, string $accion, string $detalle = '', $old = null, $new = null): void {
        try {
            $st = $GLOBALS['pdo']->prepare('INSERT INTO cv_config_log
                (ambito, objeto, accion, detalle, usuario_id, usuario, created_at) VALUES (?,?,?,?,?,?,?)');
            $st->execute([$ambito, $objeto, $accion, $detalle, cv_current_user_id(), cv_current_user_name(), cv_now()]);
        } catch (Throwable $e) { error_log('[captacion config_log] ' . $e->getMessage()); }
        cv_audit(null, 'config', $ambito . ' · ' . $objeto, $old, $new, $accion . ($detalle !== '' ? ' — ' . $detalle : ''));
    }
}

if (!cv_es_admin()) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Solo un administrador puede cambiar la configuración del módulo.']);
}

$pdo   = $GLOBALS['pdo'];
$lista = trim((string)($_POST['lista'] ?? ''));
$ids   = $_POST['ids'] ?? [];
if (!is_array($ids)) $ids = array_filter(array_map('trim', explode(',', (string)$ids)));

if ($lista === '' || !$ids) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No se recibió el nuevo orden de las opciones.']);
}

$upd   = $pdo->prepare('UPDATE cv_opciones SET orden = ? WHERE id = ? AND lista = ?');
$orden = 0;
$n     = 0;
foreach ($ids as $id) {
    $id = (int)$id;
    if ($id <= 0) continue;
    $orden += 10;
    $upd->execute([$orden, $id, $lista]);
    $n += $upd->rowCount() > 0 ? 1 : 0;
}

cv_cfg_log('opcion', $lista, 'reordenar', count($ids) . ' opción(es) reordenadas');

return cv_action_respond(['ok' => true, 'opciones' => $n, 'msg' => 'Nuevo orden de la lista ' . $lista . ' guardado.']);
