<?php
/**
 * FLOTA · foto_upload — subida múltiple de fotos a la galería del vehículo.
 * Espera POST vehiculo_id + $_FILES['fotos'] (name[]). Cada fichero pasa por
 * fl_save_upload(…, 'foto'); orden = MAX(orden)+10; si el vehículo no tenía
 * fotos, la primera subida queda como es_principal=1. Historial tipo 'foto'.
 * Respuesta: fl_action_respond(['ok', 'subidas', 'errores'[], 'msg']).
 */
require_once __DIR__ . '/_guard.php';
$guard = flota_action_bootstrap(__FILE__, ['flota_vehiculo.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo   = $GLOBALS['pdo'];
$vehId = (int)($_POST['vehiculo_id'] ?? 0);
$veh   = $vehId > 0 ? fl_vehiculo($vehId) : null;
if (!$veh) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Vehículo no encontrado.']);
}

$files = $_FILES['fotos'] ?? null;
if (!is_array($files) || !isset($files['name']) || !is_array($files['name']) || $files['name'] === []) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No se recibió ninguna foto (campo fotos[]).']);
}

$st = $pdo->prepare('SELECT COALESCE(MAX(orden), 0) AS max_orden, COUNT(*) AS n FROM fl_fotos WHERE vehiculo_id = ?');
$st->execute([$vehId]);
$agg      = $st->fetch(PDO::FETCH_ASSOC) ?: ['max_orden' => 0, 'n' => 0];
$orden    = (int)$agg['max_orden'];
$existen  = (int)$agg['n'];

$subidas = 0;
$errores = [];
$usuario = fl_current_user_name();
$ahora   = fl_now();

$ins = $pdo->prepare('INSERT INTO fl_fotos (vehiculo_id, filename, path, es_principal, orden, size, mime, created_at, created_by)
                      VALUES (?,?,?,?,?,?,?,?,?)');

foreach (array_keys($files['name']) as $i) {
    $file = [
        'name'     => (string)($files['name'][$i] ?? ''),
        'type'     => (string)($files['type'][$i] ?? ''),
        'tmp_name' => (string)($files['tmp_name'][$i] ?? ''),
        'error'    => (int)($files['error'][$i] ?? UPLOAD_ERR_NO_FILE),
        'size'     => (int)($files['size'][$i] ?? 0),
    ];
    if ($file['error'] === UPLOAD_ERR_NO_FILE) continue;

    $r = fl_save_upload($file, 'foto');
    if (!$r['ok']) {
        $errores[] = $file['name'] . ': ' . $r['error'];
        continue;
    }
    $orden += 10;
    $esPrincipal = ($existen === 0 && $subidas === 0) ? 1 : 0;
    $ins->execute([$vehId, $r['filename'], $r['path'], $esPrincipal, $orden, $r['size'], $r['mime'], $ahora, $usuario]);
    fl_historial_log($vehId, 'foto', 'Galería', null, 'Foto subida: ' . $r['filename'] . ($esPrincipal ? ' (principal)' : ''));
    $subidas++;
}

if ($subidas === 0 && !$errores) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'subidas' => 0, 'errores' => [], 'msg' => 'No se recibió ninguna foto válida.']);
}

$msg = $subidas > 0
    ? ($subidas === 1 ? '1 foto subida correctamente.' : $subidas . ' fotos subidas correctamente.')
      . ($errores ? ' ' . count($errores) . ' con errores.' : '')
    : 'No se pudo subir ninguna foto.';

return fl_action_respond([
    'ok'      => $subidas > 0,
    'type'    => $subidas > 0 ? 'success' : 'error',
    'subidas' => $subidas,
    'errores' => $errores,
    'msg'     => $msg,
]);
