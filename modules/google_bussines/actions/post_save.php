<?php
/**
 * GOOGLE BUSINESS · post_save — crea o actualiza una publicación (gb_posts).
 * Enviado por gbPost desde el modal editor de la vista gb_posts:
 *  - tipo/título/texto (máx 1500)/botón CTA + URL/rango de fechas (oferta,
 *    evento)/programación (fecha+hora futura → estado 'programado').
 *  - Imagen: path elegido de la galería o generado por IA (imagen_path) o
 *    fichero subido (imagen_file → gb_save_upload; se registra además en
 *    gb_fotos para poder servir la miniatura vía foto_ver).
 *  - Estados: publicado se conserva al editar; programar → 'programado';
 *    resto → 'borrador'.
 *  - Regla dura 11: si la ficha es de cuenta manual y el post queda programado,
 *    se crea gb_tarea con el contenido a copiar en Google.
 *  - Historial tipo 'post' + gb_completitud_refresh.
 * Errores de validación → {ok:false, errors:{campo:msg}} para pintado inline.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_posts.crear', 'gb_posts.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];
$now = date('Y-m-d H:i:s');

$id         = (int)($_POST['id'] ?? 0);
$listingId  = (int)($_POST['listing_id'] ?? 0);
$tipo       = trim((string)($_POST['tipo'] ?? 'novedad'));
$titulo     = trim((string)($_POST['titulo'] ?? ''));
$texto      = trim((string)($_POST['texto'] ?? ''));
$imagenPath = trim((string)($_POST['imagen_path'] ?? ''));
$boton      = trim((string)($_POST['boton'] ?? 'ninguno'));
$botonUrl   = trim((string)($_POST['boton_url'] ?? ''));
$fIni       = trim((string)($_POST['fecha_inicio'] ?? ''));
$fFin       = trim((string)($_POST['fecha_fin'] ?? ''));
$programar  = !empty($_POST['programar']);
$fProg      = str_replace('T', ' ', trim((string)($_POST['fecha_programada'] ?? '')));
if ($fProg !== '' && strlen($fProg) === 16) $fProg .= ':00';
$origenIa   = (int)!empty($_POST['origen_ia']);

// ── Validación ───────────────────────────────────────────────────────────────
$errors = [];
$listing = $listingId ? gb_listing($listingId) : null;
if (!$listing) $errors['listing_id'] = 'La ficha no existe o fue eliminada.';
if (!isset(gb_tipos_post()[$tipo])) $errors['tipo'] = 'Tipo de publicación no válido.';
if ($titulo === '') {
    $errors['titulo'] = 'El título es obligatorio.';
} elseif (mb_strlen($titulo) > 120) {
    $errors['titulo'] = 'Título demasiado largo (máx. 120 caracteres).';
}
if ($texto === '') {
    $errors['texto'] = 'El texto de la publicación es obligatorio.';
} elseif (mb_strlen($texto) > 1500) {
    $errors['texto'] = 'El texto supera los 1.500 caracteres de Google (' . mb_strlen($texto) . ').';
}
if (!isset(gb_botones_post()[$boton])) $boton = 'ninguno';
if ($boton !== 'ninguno') {
    if ($botonUrl === '') {
        $errors['boton_url'] = 'Indica la URL del botón (o un tel:… para «Llamar»).';
    } elseif (!preg_match('#^(https?://|tel:)#i', $botonUrl)) {
        $errors['boton_url'] = 'La URL debe empezar por http(s):// o tel:.';
    }
} else {
    $botonUrl = '';
}
foreach ([['fecha_inicio', $fIni], ['fecha_fin', $fFin]] as [$fk, $fv]) {
    if ($fv !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fv)) $errors[$fk] = 'Fecha no válida.';
}
if ($fIni !== '' && $fFin !== '' && $fFin < $fIni) {
    $errors['fecha_fin'] = 'La fecha de fin no puede ser anterior a la de inicio.';
}
if ($tipo === 'novedad') { $fIni = ''; $fFin = ''; }
if ($programar) {
    if ($fProg === '' || strtotime($fProg) === false) {
        $errors['fecha_programada'] = 'Indica fecha y hora de publicación.';
    } elseif ($fProg <= $now) {
        $errors['fecha_programada'] = 'La programación debe ser una fecha futura (para publicar ya, usa «Publicar ahora»).';
    }
} else {
    $fProg = '';
}
// Imagen elegida/generada: validar que no escapa del storage del módulo
if ($imagenPath !== '' && gb_storage_path($imagenPath) === null) {
    $errors['imagen_path'] = 'Ruta de imagen no válida.';
}
if ($errors) {
    return gb_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Revisa los campos marcados del formulario.', 'errors' => $errors, 'old' => $_POST]);
}

// ── Imagen subida (opcional): guarda el fichero y lo registra en gb_fotos ────
if (!empty($_FILES['imagen_file']['name'])) {
    $up = gb_save_upload($_FILES['imagen_file'], 'foto');
    if (!$up['ok']) {
        return gb_action_respond(['ok' => false, 'type' => 'error',
            'msg' => $up['error'], 'errors' => ['imagen_path' => $up['error']]]);
    }
    $imagenPath = (string)$up['path'];
    $pdo->prepare("INSERT INTO gb_fotos (listing_id, categoria, path, filename, mime, size, estado, fecha_subida, origen, created_at)
                   VALUES (?,?,?,?,?,?,'subida',?,?,?)")
        ->execute([$listingId, 'productos', $imagenPath, $up['filename'], $up['mime'], $up['size'], $now, 'manual', $now]);
}

// ── Actualizar ───────────────────────────────────────────────────────────────
if ($id > 0) {
    $post = gb_fetch('gb_posts', $id);
    if (!$post) {
        return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La publicación no existe.']);
    }
    // Un post ya publicado sigue publicado; el resto pasa a programado/borrador.
    $estado = $post['estado'] === 'publicado' ? 'publicado' : ($programar ? 'programado' : 'borrador');
    $pdo->prepare('UPDATE gb_posts SET tipo = ?, titulo = ?, texto = ?, imagen_path = ?, boton = ?, boton_url = ?,
                       fecha_inicio = ?, fecha_fin = ?, fecha_programada = ?, estado = ?, error_msg = NULL,
                       origen_ia = ?, updated_at = ? WHERE id = ?')
        ->execute([$tipo, $titulo, $texto, $imagenPath !== '' ? $imagenPath : null,
                   $boton, $botonUrl !== '' ? $botonUrl : null,
                   $fIni !== '' ? $fIni : null, $fFin !== '' ? $fFin : null,
                   $fProg !== '' ? $fProg : null, $estado,
                   $origenIa ?: (int)$post['origen_ia'], $now, $id]);
    gb_historial_diff((int)$post['listing_id'], $post,
        ['tipo' => $tipo, 'titulo' => $titulo, 'estado' => $estado, 'fecha_programada' => $fProg !== '' ? $fProg : null],
        ['titulo' => 'Título del post', 'tipo' => 'Tipo de post', 'estado' => 'Estado del post', 'fecha_programada' => 'Programación del post'],
        'post');
    $msg = 'Publicación «' . $titulo . '» actualizada' . ($estado === 'programado' ? ' y programada para el ' . gb_datetime_es($fProg) : '') . '.';
    if ($estado === 'programado' && gb_listing_es_manual((int)$post['listing_id'])) {
        gb_tarea_crear((int)$post['listing_id'], 'Programar publicación en Google: «' . $titulo . '»',
            "Tipo: " . (gb_tipos_post()[$tipo]['label'] ?? $tipo) . "\nPublicar el: " . gb_datetime_es($fProg)
            . "\nTexto:\n" . $texto
            . ($boton !== 'ninguno' ? "\nBotón: " . (gb_botones_post()[$boton]['label'] ?? $boton) . ' → ' . $botonUrl : ''),
            'cambio');
        $msg .= ' Añadida a tareas pendientes (cuenta manual).';
    }
    gb_completitud_refresh((int)$post['listing_id']);
    return gb_action_respond(['ok' => true, 'id' => $id, 'estado' => $estado, 'msg' => $msg]);
}

// ── Crear ────────────────────────────────────────────────────────────────────
$estado = $programar ? 'programado' : 'borrador';
$pdo->prepare('INSERT INTO gb_posts (listing_id, tipo, titulo, texto, imagen_path, boton, boton_url,
                   fecha_inicio, fecha_fin, fecha_programada, estado, origen_ia, created_at, updated_at)
               VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
    ->execute([$listingId, $tipo, $titulo, $texto, $imagenPath !== '' ? $imagenPath : null,
               $boton, $botonUrl !== '' ? $botonUrl : null,
               $fIni !== '' ? $fIni : null, $fFin !== '' ? $fFin : null,
               $fProg !== '' ? $fProg : null, $estado, $origenIa, $now, $now]);
$nuevoId = (int)$pdo->lastInsertId();

gb_historial_log($listingId, 'post', 'Nueva publicación', null,
    '«' . $titulo . '» (' . (gb_tipos_post()[$tipo]['label'] ?? $tipo) . ' · ' . $estado . ')');

$msg = $estado === 'programado'
    ? 'Publicación «' . $titulo . '» programada para el ' . gb_datetime_es($fProg) . '.'
    : 'Borrador «' . $titulo . '» guardado.';

if ($estado === 'programado' && gb_listing_es_manual($listingId)) {
    gb_tarea_crear($listingId, 'Programar publicación en Google: «' . $titulo . '»',
        "Tipo: " . (gb_tipos_post()[$tipo]['label'] ?? $tipo) . "\nPublicar el: " . gb_datetime_es($fProg)
        . "\nTexto:\n" . $texto
        . ($boton !== 'ninguno' ? "\nBotón: " . (gb_botones_post()[$boton]['label'] ?? $boton) . ' → ' . $botonUrl : ''),
        'cambio');
    $msg .= ' Añadida a tareas pendientes (cuenta manual).';
}
gb_completitud_refresh($listingId);

return gb_action_respond(['ok' => true, 'id' => $nuevoId, 'estado' => $estado, 'msg' => $msg]);
