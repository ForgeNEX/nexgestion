<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · bloque_delete.
 *
 * Elimina un bloque personalizado. Los bloques de sistema NO se borran (los
 * campos de sistema los referencian por clave): para ellos la respuesta explica
 * que la opción es ocultarlos.
 *
 * Si el bloque todavía tiene campos, la primera llamada devuelve
 * `requiere_destino` con el recuento para que la pantalla pida a qué bloque
 * moverlos; con `destino` los campos se trasladan y luego se elimina el bloque.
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
$row = $id > 0 ? cv_fetch('cv_bloques', $id) : null;
if (!$row) return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Ese bloque ya no existe.']);

$clave = (string)$row['clave'];

if ((int)$row['es_sistema'] === 1) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Los bloques de sistema no se pueden eliminar porque los campos de la ficha los referencian. Puedes ocultarlos y quedarán fuera del formulario.']);
}

$st = $pdo->prepare('SELECT COUNT(*) FROM cv_campos WHERE bloque = ?');
$st->execute([$clave]);
$nCampos = (int)$st->fetchColumn();

$destino = trim((string)($_POST['destino'] ?? ''));

if ($nCampos > 0 && $destino === '') {
    return cv_action_respond([
        'ok'               => false,
        'type'             => 'warning',
        'requiere_destino' => true,
        'campos'           => $nCampos,
        'msg'              => 'El bloque «' . (string)$row['nombre'] . '» tiene ' . $nCampos . ' campo(s). Elige a qué bloque moverlos.',
    ]);
}

if ($nCampos > 0) {
    $st = $pdo->prepare('SELECT COUNT(*) FROM cv_bloques WHERE clave = ?');
    $st->execute([$destino]);
    if (!(int)$st->fetchColumn() || $destino === $clave) {
        return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El bloque de destino no es válido.']);
    }
    $st = $pdo->prepare('SELECT MAX(orden) FROM cv_campos WHERE bloque = ?');
    $st->execute([$destino]);
    $base = (int)($st->fetchColumn() ?: 0);
    $st = $pdo->prepare('SELECT id FROM cv_campos WHERE bloque = ? ORDER BY orden, id');
    $st->execute([$clave]);
    $upd = $pdo->prepare('UPDATE cv_campos SET bloque = ?, orden = ? WHERE id = ?');
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) ?: [] as $campoId) {
        $base += 10;
        $upd->execute([$destino, $base, (int)$campoId]);
    }
}

$pdo->prepare('DELETE FROM cv_bloques WHERE id = ?')->execute([$id]);

cv_cfg_log('bloque', $clave, 'eliminar',
    $nCampos > 0 ? $nCampos . ' campo(s) movidos al bloque ' . $destino : 'Bloque vacío', (string)$row['nombre'], null);
cv_campos_reset();

return cv_action_respond(['ok' => true,
    'msg' => 'Bloque «' . (string)$row['nombre'] . '» eliminado'
           . ($nCampos > 0 ? '. Sus ' . $nCampos . ' campo(s) están ahora en «' . $destino . '».' : '.')]);
