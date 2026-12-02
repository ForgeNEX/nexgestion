<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · campo_orden.
 *
 * Reordena los campos de un bloque y, si el arrastre cruzó de contenedor,
 * los mueve al bloque destino. Recibe el bloque destino y la lista COMPLETA de
 * claves en su nuevo orden (`claves[]`), tal y como queda el contenedor tras
 * soltar la tarjeta.
 *
 * Los campos protegidos se pueden reordenar y mover de bloque sin problema: la
 * protección afecta a ocultarlos y eliminarlos, no a su colocación.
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

$pdo    = $GLOBALS['pdo'];
$bloque = trim((string)($_POST['bloque'] ?? ''));
$claves = $_POST['claves'] ?? [];
if (!is_array($claves)) $claves = array_filter(array_map('trim', explode(',', (string)$claves)));

if ($bloque === '' || !$claves) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No se recibió el nuevo orden de los campos.']);
}

$st = $pdo->prepare('SELECT COUNT(*) FROM cv_bloques WHERE clave = ?');
$st->execute([$bloque]);
if (!(int)$st->fetchColumn()) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El bloque de destino ya no existe. Recarga la pantalla.']);
}

$upd    = $pdo->prepare('UPDATE cv_campos SET bloque = ?, orden = ? WHERE clave = ?');
$sel    = $pdo->prepare('SELECT bloque FROM cv_campos WHERE clave = ?');
$orden  = 0;
$n      = 0;
$movidos = [];
foreach ($claves as $clave) {
    $clave = trim((string)$clave);
    if ($clave === '') continue;
    $sel->execute([$clave]);
    $bloqueActual = $sel->fetchColumn();
    if ($bloqueActual === false) continue;              // clave inexistente: se ignora
    $orden += 10;
    $upd->execute([$bloque, $orden, $clave]);
    if ((string)$bloqueActual !== $bloque) $movidos[] = $clave;
    $n++;
}

if ($n === 0) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Ninguna de las claves recibidas existe ya.']);
}

cv_cfg_log('campo', $bloque, 'reordenar',
    $n . ' campo(s) ordenados en el bloque ' . $bloque
    . ($movidos ? ' · movidos desde otro bloque: ' . implode(', ', $movidos) : ''));
cv_campos_reset();

return cv_action_respond(['ok' => true, 'campos' => $n,
    'msg' => $movidos
        ? 'Campo movido al bloque ' . $bloque . ' y orden actualizado.'
        : 'Nuevo orden de los campos guardado.']);
