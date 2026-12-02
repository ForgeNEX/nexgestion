<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · bloque_save.
 *
 * Crea o edita un bloque de campos (cv_bloques): nombre, icono Lucide, pestaña
 * en la que se pinta, orden y visibilidad.
 *
 * Los bloques de sistema se pueden renombrar, recolorear de icono, reordenar,
 * mover de pestaña y ocultar, pero conservan su clave (los campos de sistema la
 * referencian) y no se pueden eliminar (ver bloque_delete).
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
$id      = (int)($_POST['id'] ?? 0);
$nombre  = trim((string)($_POST['nombre'] ?? ''));
$icono   = trim((string)($_POST['icono'] ?? ''));
$pestana = trim((string)($_POST['pestana'] ?? ''));
$oculto  = (int)!empty($_POST['oculto']);
$orden   = isset($_POST['orden']) && $_POST['orden'] !== '' ? (int)$_POST['orden'] : null;

if ($nombre === '') {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El nombre del bloque no puede estar vacío.']);
}
if ($pestana !== '') {
    $st = $pdo->prepare('SELECT COUNT(*) FROM cv_pestanas WHERE clave = ?');
    $st->execute([$pestana]);
    if (!(int)$st->fetchColumn()) {
        return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La pestaña indicada ya no existe. Recarga la pantalla.']);
    }
}

// ── Edición ────────────────────────────────────────────────────────────────
if ($id > 0) {
    $row = cv_fetch('cv_bloques', $id);
    if (!$row) return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Ese bloque ya no existe.']);

    $pdo->prepare('UPDATE cv_bloques SET nombre = ?, icono = ?, pestana = ?, orden = ?, oculto = ? WHERE id = ?')
        ->execute([
            $nombre, $icono !== '' ? $icono : null,
            $pestana !== '' ? $pestana : (string)$row['pestana'],
            $orden !== null ? $orden : (int)$row['orden'], $oculto, $id,
        ]);

    $accion = ($oculto === 1 && (int)$row['oculto'] === 0) ? 'ocultar'
            : (($oculto === 0 && (int)$row['oculto'] === 1) ? 'mostrar' : 'editar');
    cv_cfg_log('bloque', (string)$row['clave'], $accion,
        'Pestaña ' . ($pestana !== '' ? $pestana : (string)$row['pestana']), (string)$row['nombre'], $nombre);

    return cv_action_respond(['ok' => true, 'id' => $id, 'clave' => (string)$row['clave'],
        'msg' => 'Bloque «' . $nombre . '» guardado.']);
}

// ── Alta ───────────────────────────────────────────────────────────────────
$clave = strtolower(trim((string)($_POST['clave'] ?? '')));
if ($clave === '') {
    $clave = preg_replace('/[^a-z0-9]+/', '_', cv_sin_acentos($nombre));
    $clave = substr(trim((string)$clave, '_'), 0, 40);
    if ($clave !== '' && !preg_match('/^[a-z]/', $clave)) $clave = 'b_' . $clave;
}
if (!preg_match('/^[a-z][a-z0-9_]{1,39}$/', $clave)) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'La clave interna del bloque solo admite letras minúsculas, números y guiones bajos, y tiene que empezar por letra.']);
}
$st = $pdo->prepare('SELECT COUNT(*) FROM cv_bloques WHERE clave = ?');
$st->execute([$clave]);
if ((int)$st->fetchColumn()) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Ya existe un bloque con la clave «' . $clave . '».']);
}
if ($pestana === '') {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Elige la pestaña de la ficha en la que se verá el bloque nuevo.']);
}

if ($orden === null) {
    $st = $pdo->prepare('SELECT MAX(orden) FROM cv_bloques WHERE pestana = ?');
    $st->execute([$pestana]);
    $orden = ((int)($st->fetchColumn() ?: 0)) + 10;
}

$pdo->prepare('INSERT INTO cv_bloques (clave, nombre, icono, pestana, orden, oculto, es_sistema, created_at)
               VALUES (?,?,?,?,?,?,0,?)')
    ->execute([$clave, $nombre, $icono !== '' ? $icono : 'square-dashed', $pestana, $orden, $oculto, cv_now()]);

cv_cfg_log('bloque', $clave, 'crear', 'Nuevo bloque en la pestaña ' . $pestana, null, $nombre);

return cv_action_respond(['ok' => true, 'id' => (int)$pdo->lastInsertId(), 'clave' => $clave,
    'msg' => 'Bloque «' . $nombre . '» creado.']);
