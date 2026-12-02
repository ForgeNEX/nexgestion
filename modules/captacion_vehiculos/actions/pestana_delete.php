<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · pestana_delete.
 *
 * Elimina una pestaña personalizada de la ficha. Las de sistema solo se
 * ocultan. Si la pestaña todavía tiene bloques, la primera llamada devuelve
 * `requiere_destino` para que la pantalla pida a qué pestaña moverlos.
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
$row = $id > 0 ? cv_fetch('cv_pestanas', $id) : null;
if (!$row) return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Esa pestaña ya no existe.']);

$clave = (string)$row['clave'];

if ((int)$row['es_sistema'] === 1) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Las pestañas de sistema no se pueden eliminar porque la ficha las usa por nombre. Puedes ocultarlas y dejarán de verse.']);
}

$st = $pdo->prepare('SELECT COUNT(*) FROM cv_bloques WHERE pestana = ?');
$st->execute([$clave]);
$nBloques = (int)$st->fetchColumn();

$destino = trim((string)($_POST['destino'] ?? ''));

if ($nBloques > 0 && $destino === '') {
    return cv_action_respond([
        'ok'               => false,
        'type'             => 'warning',
        'requiere_destino' => true,
        'bloques'          => $nBloques,
        'msg'              => 'La pestaña «' . (string)$row['nombre'] . '» tiene ' . $nBloques . ' bloque(s). Elige a qué pestaña moverlos.',
    ]);
}

if ($nBloques > 0) {
    $st = $pdo->prepare('SELECT COUNT(*) FROM cv_pestanas WHERE clave = ?');
    $st->execute([$destino]);
    if (!(int)$st->fetchColumn() || $destino === $clave) {
        return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La pestaña de destino no es válida.']);
    }
    $st = $pdo->prepare('SELECT MAX(orden) FROM cv_bloques WHERE pestana = ?');
    $st->execute([$destino]);
    $base = (int)($st->fetchColumn() ?: 0);
    $st = $pdo->prepare('SELECT id FROM cv_bloques WHERE pestana = ? ORDER BY orden, id');
    $st->execute([$clave]);
    $upd = $pdo->prepare('UPDATE cv_bloques SET pestana = ?, orden = ? WHERE id = ?');
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) ?: [] as $bid) {
        $base += 10;
        $upd->execute([$destino, $base, (int)$bid]);
    }
}

$pdo->prepare('DELETE FROM cv_pestanas WHERE id = ?')->execute([$id]);

cv_cfg_log('pestana', $clave, 'eliminar',
    $nBloques > 0 ? $nBloques . ' bloque(s) movidos a la pestaña ' . $destino : 'Pestaña vacía', (string)$row['nombre'], null);
cv_campos_reset();

return cv_action_respond(['ok' => true,
    'msg' => 'Pestaña «' . (string)$row['nombre'] . '» eliminada'
           . ($nBloques > 0 ? '. Sus ' . $nBloques . ' bloque(s) están ahora en «' . $destino . '».' : '.')]);
