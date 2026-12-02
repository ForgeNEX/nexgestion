<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · bloque_orden.
 *
 * Reordena los bloques de una pestaña y, si el arrastre cruzó de columna, los
 * mueve a la pestaña destino. Recibe la pestaña y la lista COMPLETA de claves
 * de bloque en su nuevo orden (`claves[]`).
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

$pdo     = $GLOBALS['pdo'];
$pestana = trim((string)($_POST['pestana'] ?? ''));
$claves  = $_POST['claves'] ?? [];
if (!is_array($claves)) $claves = array_filter(array_map('trim', explode(',', (string)$claves)));

if ($pestana === '' || !$claves) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No se recibió el nuevo orden de los bloques.']);
}

$st = $pdo->prepare('SELECT COUNT(*) FROM cv_pestanas WHERE clave = ?');
$st->execute([$pestana]);
if (!(int)$st->fetchColumn()) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La pestaña de destino ya no existe. Recarga la pantalla.']);
}

$sel = $pdo->prepare('SELECT pestana FROM cv_bloques WHERE clave = ?');
$upd = $pdo->prepare('UPDATE cv_bloques SET pestana = ?, orden = ? WHERE clave = ?');
$orden = 0; $n = 0; $movidos = [];
foreach ($claves as $clave) {
    $clave = trim((string)$clave);
    if ($clave === '') continue;
    $sel->execute([$clave]);
    $actual = $sel->fetchColumn();
    if ($actual === false) continue;
    $orden += 10;
    $upd->execute([$pestana, $orden, $clave]);
    if ((string)$actual !== $pestana) $movidos[] = $clave;
    $n++;
}

if ($n === 0) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Ninguna de las claves de bloque recibidas existe ya.']);
}

cv_cfg_log('bloque', $pestana, 'reordenar',
    $n . ' bloque(s) ordenados en la pestaña ' . $pestana
    . ($movidos ? ' · movidos desde otra pestaña: ' . implode(', ', $movidos) : ''));
cv_campos_reset();

return cv_action_respond(['ok' => true, 'bloques' => $n,
    'msg' => $movidos ? 'Bloque movido a la pestaña ' . $pestana . '.' : 'Nuevo orden de los bloques guardado.']);
