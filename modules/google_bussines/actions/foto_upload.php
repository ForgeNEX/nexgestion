<?php
/**
 * GOOGLE BUSINESS · foto_upload — subida múltiple de fotos a la galería de la
 * ficha. Espera POST listing_id + categoria + $_FILES['fotos'] (name[]) y
 * opcionalmente fecha_programada (fecha futura → estado 'programada';
 * simulación del subidor: la vista las pasa a 'subida' al vencer). Cada
 * fichero pasa por gb_save_upload(…, 'foto'). Historial tipo 'foto' por foto,
 * refresco de completitud y, si la ficha es de cuenta manual, gb_tarea_crear
 * con el checklist de subirlas a mano en Google (regla dura 11).
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_fotos.crear'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo       = $GLOBALS['pdo'];
$listingId = (int)($_POST['listing_id'] ?? 0);
$listing   = $listingId > 0 ? gb_listing($listingId) : null;
if (!$listing) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Ficha no encontrada.']);
}

$cats      = gb_categorias_foto();
$categoria = (string)($_POST['categoria'] ?? 'interior');
if (!isset($cats[$categoria])) $categoria = 'interior';

// Programación opcional: fecha futura → estado 'programada'
$fechaProg = trim((string)($_POST['fecha_programada'] ?? ''));
$programar = false;
if ($fechaProg !== '') {
    $t = strtotime($fechaProg . ' 00:00:00');
    if ($t === false) {
        return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La fecha de programación no es válida.']);
    }
    if ($t <= strtotime(date('Y-m-d') . ' 00:00:00')) {
        return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La fecha de programación debe ser futura.']);
    }
    $fechaProg = date('Y-m-d', $t);
    $programar = true;
}

$files = $_FILES['fotos'] ?? null;
if (!is_array($files) || !isset($files['name']) || !is_array($files['name']) || $files['name'] === []) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No se recibió ninguna foto (campo fotos[]).']);
}

$ahora    = date('Y-m-d H:i:s');
$estado   = $programar ? 'programada' : 'subida';
$subidas  = 0;
$errores  = [];
$nombres  = [];

$ins = $pdo->prepare('INSERT INTO gb_fotos (listing_id, categoria, path, filename, mime, size, estado, fecha_programada, fecha_subida, origen, created_at)
                      VALUES (?,?,?,?,?,?,?,?,?,?,?)');

foreach (array_keys($files['name']) as $i) {
    $file = [
        'name'     => (string)($files['name'][$i] ?? ''),
        'type'     => (string)($files['type'][$i] ?? ''),
        'tmp_name' => (string)($files['tmp_name'][$i] ?? ''),
        'error'    => (int)($files['error'][$i] ?? UPLOAD_ERR_NO_FILE),
        'size'     => (int)($files['size'][$i] ?? 0),
    ];
    if ($file['error'] === UPLOAD_ERR_NO_FILE) continue;

    $r = gb_save_upload($file, 'foto');
    if (!$r['ok']) {
        $errores[] = $file['name'] . ': ' . $r['error'];
        continue;
    }
    $ins->execute([
        $listingId, $categoria, $r['path'], $r['filename'], $r['mime'], $r['size'],
        $estado, $programar ? $fechaProg : null, $programar ? null : $ahora, 'manual', $ahora,
    ]);
    gb_historial_log($listingId, 'foto', 'Galería · ' . ($cats[$categoria]['label'] ?? $categoria), null,
        ($programar ? 'Foto programada para el ' . gb_date_es($fechaProg) . ': ' : 'Foto subida: ') . $r['filename']);
    $nombres[] = (string)$r['filename'];
    $subidas++;
}

if ($subidas === 0 && !$errores) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'subidas' => 0, 'errores' => [], 'msg' => 'No se recibió ninguna foto válida.']);
}

$tareaCreada = false;
if ($subidas > 0) {
    gb_completitud_refresh($listingId);
    // Regla dura 11: cuenta manual → tarea "aplicar en Google"
    if (gb_listing_es_manual($listingId)) {
        gb_tarea_crear($listingId,
            'Subir ' . $subidas . ' foto' . ($subidas === 1 ? '' : 's') . ' a Google (' . ($cats[$categoria]['label'] ?? $categoria) . ')',
            'Ficha «' . (string)$listing['nombre'] . '»: subir a Google Business Profile las fotos ' . implode(', ', $nombres)
            . ($programar ? ' (programadas para el ' . gb_date_es($fechaProg) . ')' : '') . '.',
            'cambio');
        $tareaCreada = true;
    }
}

$msg = $subidas > 0
    ? ($subidas === 1 ? '1 foto ' : $subidas . ' fotos ') . ($programar ? 'programada' . ($subidas === 1 ? '' : 's') . ' para el ' . gb_date_es($fechaProg) : 'subida' . ($subidas === 1 ? '' : 's') . ' correctamente')
      . ($errores ? ' · ' . count($errores) . ' con errores' : '') . '.'
      . ($tareaCreada ? ' Añadido a tareas pendientes (cuenta manual).' : '')
    : 'No se pudo subir ninguna foto. ' . implode(' ', $errores);

return gb_action_respond([
    'ok'      => $subidas > 0,
    'type'    => $subidas > 0 ? 'success' : 'error',
    'subidas' => $subidas,
    'errores' => $errores,
    'msg'     => $msg,
]);
