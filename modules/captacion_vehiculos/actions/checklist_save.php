<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · checklist_save.
 *
 * Crea, renombra y configura los ítems del checklist de documentación
 * (cv_doc_items): si son obligatorios para pasar el vehículo a Inventario, si
 * aceptan adjunto y si ese adjunto es obligatorio.
 *
 * Modo reordenar: si llega `ids[]` se guarda solo el nuevo orden (arrastre) y
 * se responde sin tocar nada más — no hay una acción checklist_orden aparte.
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

// ── Reordenar (arrastre) ───────────────────────────────────────────────────
if (!empty($_POST['ids']) && is_array($_POST['ids'])) {
    $upd = $pdo->prepare('UPDATE cv_doc_items SET orden = ? WHERE id = ?');
    $orden = 0;
    foreach ($_POST['ids'] as $id) {
        $id = (int)$id;
        if ($id <= 0) continue;
        $orden += 10;
        $upd->execute([$orden, $id]);
    }
    cv_cfg_log('checklist', 'documentacion', 'reordenar', count($_POST['ids']) . ' ítem(s) reordenados');
    return cv_action_respond(['ok' => true, 'msg' => 'Nuevo orden del checklist guardado.']);
}

$id     = (int)($_POST['id'] ?? 0);
$nombre = trim((string)($_POST['nombre'] ?? ''));
if ($nombre === '') {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El nombre del documento no puede estar vacío.']);
}

$acepta  = (int)!empty($_POST['acepta_adjunto']);
$adjObl  = (int)!empty($_POST['adjunto_obligatorio']);
$invObl  = (int)!empty($_POST['obligatorio_inventario']);
$oculto  = (int)!empty($_POST['oculto']);
$orden   = isset($_POST['orden']) && $_POST['orden'] !== '' ? (int)$_POST['orden'] : null;

if ($adjObl === 1 && $acepta === 0) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'No puedes exigir un adjunto obligatorio en un documento que no admite adjuntos.']);
}

// ── Edición ────────────────────────────────────────────────────────────────
if ($id > 0) {
    $row = cv_fetch('cv_doc_items', $id);
    if (!$row) return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Ese documento del checklist ya no existe.']);

    $pdo->prepare('UPDATE cv_doc_items SET nombre = ?, orden = ?, acepta_adjunto = ?, adjunto_obligatorio = ?,
                       obligatorio_inventario = ?, oculto = ? WHERE id = ?')
        ->execute([$nombre, $orden !== null ? $orden : (int)$row['orden'], $acepta, $adjObl, $invObl, $oculto, $id]);

    $accion = ($oculto === 1 && (int)$row['oculto'] === 0) ? 'ocultar'
            : (($oculto === 0 && (int)$row['oculto'] === 1) ? 'mostrar' : 'editar');
    cv_cfg_log('checklist', (string)$row['clave'], $accion,
        ($invObl ? 'Obligatorio para Inventario' : 'No obligatorio para Inventario')
        . ($acepta ? ' · acepta adjunto' : ' · sin adjunto') . ($adjObl ? ' (obligatorio)' : ''),
        (string)$row['nombre'], $nombre);

    return cv_action_respond(['ok' => true, 'id' => $id, 'msg' => 'Documento «' . $nombre . '» guardado.']);
}

// ── Alta ───────────────────────────────────────────────────────────────────
$clave = strtolower(trim((string)($_POST['clave'] ?? '')));
if ($clave === '') {
    $clave = preg_replace('/[^a-z0-9]+/', '_', cv_sin_acentos($nombre));
    $clave = substr(trim((string)$clave, '_'), 0, 60);
}
if (!preg_match('/^[a-z][a-z0-9_]{1,59}$/', $clave)) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'La clave interna del documento solo admite letras minúsculas, números y guiones bajos, y tiene que empezar por letra.']);
}
$st = $pdo->prepare('SELECT COUNT(*) FROM cv_doc_items WHERE clave = ?');
$st->execute([$clave]);
if ((int)$st->fetchColumn()) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Ya existe un documento con la clave «' . $clave . '».']);
}

if ($orden === null) {
    $orden = ((int)($pdo->query('SELECT MAX(orden) FROM cv_doc_items')->fetchColumn() ?: 0)) + 10;
}

$pdo->prepare('INSERT INTO cv_doc_items (clave, nombre, orden, acepta_adjunto, adjunto_obligatorio,
                   obligatorio_inventario, es_sistema, oculto, created_at) VALUES (?,?,?,?,?,?,0,?,?)')
    ->execute([$clave, $nombre, $orden, $acepta, $adjObl, $invObl, $oculto, cv_now()]);

cv_cfg_log('checklist', $clave, 'crear', $invObl ? 'Obligatorio para pasar a Inventario' : 'Documento opcional', null, $nombre);

return cv_action_respond(['ok' => true, 'id' => (int)$pdo->lastInsertId(),
    'msg' => 'Documento «' . $nombre . '» añadido al checklist.']);
