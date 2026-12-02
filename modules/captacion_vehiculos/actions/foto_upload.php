<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · foto_upload — subida múltiple de fotos a la galería
 * de la captación. Cada fichero pasa por cv_save_upload(…, 'foto'); el orden es
 * MAX(orden)+10 y, si la captación no tenía ninguna foto, la primera subida
 * queda marcada como es_principal = 1. Acepta la categoría de destino
 * (cv_opciones 'foto_categoria'). Audita y marca actividad (cv_touch).
 *
 * POST: captacion_id, [categoria], $_FILES['fotos'] (name[]).
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_ficha.editar', 'capt_panel.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$pdo    = $GLOBALS['pdo'];
$captId = (int)($_POST['captacion_id'] ?? 0);
$c      = $captId > 0 ? cv_captacion($captId) : null;
if (!$c) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Captación no encontrada.']);
}
if (!cv_puede_editar($c)) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Esta captación la lleva ' . ((string)($c['comercial_nombre'] ?: 'otro comercial')) . '. Puedes consultarla pero no editarla.']);
}

$categoria = trim((string)($_POST['categoria'] ?? ''));
if ($categoria === '' || !isset(cv_opciones('foto_categoria', true)[$categoria])) {
    $categoria = (string)(cv_opt_defecto('foto_categoria') ?: 'exterior');
}

$files = $_FILES['fotos'] ?? null;
if (!is_array($files) || !isset($files['name']) || !is_array($files['name']) || $files['name'] === []) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No se recibió ninguna foto (campo fotos[]).']);
}

$st = $pdo->prepare('SELECT COALESCE(MAX(orden), 0) AS max_orden, COUNT(*) AS n FROM cv_fotos WHERE captacion_id = ?');
$st->execute([$captId]);
$agg     = $st->fetch(PDO::FETCH_ASSOC) ?: ['max_orden' => 0, 'n' => 0];
$orden   = (int)$agg['max_orden'];
$existen = (int)$agg['n'];

$ins = $pdo->prepare('INSERT INTO cv_fotos (captacion_id, categoria, path, filename, mime, size, es_principal, orden, usuario, created_at)
                      VALUES (?,?,?,?,?,?,?,?,?,?)');

$usuario = cv_current_user_name();
$ahora   = cv_now();
$subidas = 0;
$errores = [];

foreach (array_keys($files['name']) as $i) {
    $file = [
        'name'     => (string)($files['name'][$i] ?? ''),
        'type'     => (string)($files['type'][$i] ?? ''),
        'tmp_name' => (string)($files['tmp_name'][$i] ?? ''),
        'error'    => (int)($files['error'][$i] ?? UPLOAD_ERR_NO_FILE),
        'size'     => (int)($files['size'][$i] ?? 0),
    ];
    if ($file['error'] === UPLOAD_ERR_NO_FILE) continue;

    $r = cv_save_upload($file, 'foto');
    if (empty($r['ok'])) {
        $errores[] = $file['name'] . ': ' . (string)$r['error'];
        continue;
    }
    $orden += 10;
    $esPrincipal = ($existen === 0 && $subidas === 0) ? 1 : 0;
    $ins->execute([$captId, $categoria, $r['path'], $r['filename'], $r['mime'], $r['size'], $esPrincipal, $orden, $usuario, $ahora]);
    cv_audit($captId, 'foto', cv_opt_label('foto_categoria', $categoria), null,
             'Foto subida: ' . (string)$r['filename'] . ($esPrincipal ? ' (principal)' : ''));
    $subidas++;
}

if ($subidas === 0 && !$errores) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'subidas' => 0, 'errores' => [],
        'msg' => 'No se recibió ninguna foto válida.']);
}

if ($subidas > 0) cv_touch($captId, 'foto');

$msg = $subidas > 0
    ? ($subidas === 1 ? '1 foto subida correctamente.' : $subidas . ' fotos subidas correctamente.')
      . ($errores ? ' ' . count($errores) . ' con errores.' : '')
    : 'No se pudo subir ninguna foto.';

return cv_action_respond([
    'ok'      => $subidas > 0,
    'type'    => $subidas > 0 ? 'success' : 'error',
    'subidas' => $subidas,
    'errores' => $errores,
    'msg'     => $msg,
]);
