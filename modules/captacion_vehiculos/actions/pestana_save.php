<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · pestana_save.
 *
 * Crea o edita una pestaña de la ficha (cv_pestanas): nombre, icono Lucide,
 * orden y visibilidad. Las pestañas de sistema conservan su clave (la ficha las
 * resuelve por nombre) pero se pueden renombrar, reordenar y ocultar.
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
$id     = (int)($_POST['id'] ?? 0);
$nombre = trim((string)($_POST['nombre'] ?? ''));
$icono  = trim((string)($_POST['icono'] ?? ''));
$oculto = (int)!empty($_POST['oculto']);
$orden  = isset($_POST['orden']) && $_POST['orden'] !== '' ? (int)$_POST['orden'] : null;

if ($nombre === '') {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El nombre de la pestaña no puede estar vacío.']);
}

if ($id > 0) {
    $row = cv_fetch('cv_pestanas', $id);
    if (!$row) return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Esa pestaña ya no existe.']);

    $pdo->prepare('UPDATE cv_pestanas SET nombre = ?, icono = ?, orden = ?, oculto = ? WHERE id = ?')
        ->execute([$nombre, $icono !== '' ? $icono : null, $orden !== null ? $orden : (int)$row['orden'], $oculto, $id]);

    $accion = ($oculto === 1 && (int)$row['oculto'] === 0) ? 'ocultar'
            : (($oculto === 0 && (int)$row['oculto'] === 1) ? 'mostrar' : 'editar');
    cv_cfg_log('pestana', (string)$row['clave'], $accion, 'Orden ' . ($orden !== null ? $orden : (int)$row['orden']),
        (string)$row['nombre'], $nombre);

    return cv_action_respond(['ok' => true, 'id' => $id, 'clave' => (string)$row['clave'],
        'msg' => 'Pestaña «' . $nombre . '» guardada.']);
}

$clave = strtolower(trim((string)($_POST['clave'] ?? '')));
if ($clave === '') {
    $clave = preg_replace('/[^a-z0-9]+/', '_', cv_sin_acentos($nombre));
    $clave = substr(trim((string)$clave, '_'), 0, 40);
    if ($clave !== '' && !preg_match('/^[a-z]/', $clave)) $clave = 'p_' . $clave;
}
if (!preg_match('/^[a-z][a-z0-9_]{1,39}$/', $clave)) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'La clave interna de la pestaña solo admite letras minúsculas, números y guiones bajos, y tiene que empezar por letra.']);
}
$st = $pdo->prepare('SELECT COUNT(*) FROM cv_pestanas WHERE clave = ?');
$st->execute([$clave]);
if ((int)$st->fetchColumn()) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Ya existe una pestaña con la clave «' . $clave . '».']);
}

if ($orden === null) {
    $orden = ((int)($pdo->query('SELECT MAX(orden) FROM cv_pestanas')->fetchColumn() ?: 0)) + 10;
}

$pdo->prepare('INSERT INTO cv_pestanas (clave, nombre, icono, orden, oculto, es_sistema, created_at) VALUES (?,?,?,?,?,0,?)')
    ->execute([$clave, $nombre, $icono !== '' ? $icono : 'square-dashed', $orden, $oculto, cv_now()]);

cv_cfg_log('pestana', $clave, 'crear', 'Nueva pestaña de la ficha', null, $nombre);

return cv_action_respond(['ok' => true, 'id' => (int)$pdo->lastInsertId(), 'clave' => $clave,
    'msg' => 'Pestaña «' . $nombre . '» creada.']);
