<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · campo_delete.
 *
 * Elimina un campo personalizado y TODOS sus valores (cv_valores).
 *
 * Protecciones (BUILD_SPEC §4 · config.php):
 *  - Los 5 campos protegidos devuelven el mensaje literal del pedido.
 *  - Los campos de sistema NO se eliminan: describen columnas reales de
 *    cv_captaciones y cv_campos_sync() los volvería a sembrar en la siguiente
 *    petición. Para ellos la opción correcta es ocultarlos.
 *  - Doble confirmación: la primera llamada (sin `confirmar=1`) responde
 *    cuántas captaciones tienen el campo relleno (cv_campo_uso) para que la
 *    pantalla ofrezca exportar esos datos antes de borrar.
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

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);
$row = $id > 0 ? cv_fetch('cv_campos', $id) : null;
if (!$row) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Ese campo ya no existe.']);
}

$clave = (string)$row['clave'];

if ((int)$row['protegido'] === 1) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Este campo es necesario para el control de duplicados y no se puede eliminar. Puedes renombrarlo.']);
}
if ((int)$row['es_sistema'] === 1) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Los campos de sistema describen columnas reales de la ficha y no se pueden eliminar: se volverían a crear solos. '
               . 'Si no quieres que se vean, ocúltalos con el interruptor de la fila.']);
}

$uso = cv_campo_uso($clave);

if (empty($_POST['confirmar'])) {
    return cv_action_respond([
        'ok'                    => false,
        'type'                  => 'warning',
        'requiere_confirmacion' => true,
        'uso'                   => $uso,
        'clave'                 => $clave,
        'etiqueta'              => (string)$row['etiqueta'],
        'msg'                   => $uso > 0
            ? 'Hay ' . $uso . ' captación(es) con el campo «' . (string)$row['etiqueta'] . '» relleno. '
              . 'Puedes exportar esos datos a Excel antes de borrarlo.'
            : 'Ninguna captación tiene relleno el campo «' . (string)$row['etiqueta'] . '».',
    ]);
}

$borrados = cv_valores_borrar_campo($id);
$pdo->prepare('DELETE FROM cv_campos WHERE id = ?')->execute([$id]);

cv_cfg_log('campo', $clave, 'eliminar',
    'Campo personalizado eliminado con ' . $borrados . ' valor(es) guardado(s)', (string)$row['etiqueta'], null);
cv_campos_reset();

return cv_action_respond(['ok' => true,
    'msg' => 'Campo «' . (string)$row['etiqueta'] . '» eliminado'
           . ($borrados > 0 ? ' junto con ' . $borrados . ' valor(es) guardado(s).' : '.')]);
