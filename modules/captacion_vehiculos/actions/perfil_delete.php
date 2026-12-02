<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · perfil_delete.
 *
 * Borra un perfil de configuración guardado. No afecta a la configuración
 * activa: solo desaparece la copia con nombre.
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
$row = $id > 0 ? cv_fetch('cv_perfiles', $id) : null;
if (!$row) return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Ese perfil ya no existe.']);

$pdo->prepare('DELETE FROM cv_perfiles WHERE id = ?')->execute([$id]);

cv_cfg_log('perfil', (string)$row['nombre'], 'eliminar', 'Guardado el ' . cv_datetime_es((string)$row['created_at']),
    (string)$row['nombre'], null);

return cv_action_respond(['ok' => true,
    'msg' => 'Perfil «' . (string)$row['nombre'] . '» eliminado. La configuración activa no ha cambiado.']);
