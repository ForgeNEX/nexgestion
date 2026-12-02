<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · contacto_save — alta y edición de un contacto con el
 * propietario (cv_contactos). Además de guardar la fila, actualiza en la
 * captación `ultimo_contacto_at` / `ultimo_contacto_resultado` con el contacto
 * más reciente, audita el movimiento y marca actividad (cv_touch) para que la
 * captación no se archive por inactividad.
 *
 * v1.5.0 — registro de llamada completo: duración, objeción, interés,
 * disponibilidad, precio esperado, estado del coche, próximo seguimiento
 * (crea el cv_seguimiento vinculado al contacto) y grabación de audio.
 * Si el resultado es `cita_agendada`, la respuesta incluye `sugerir_cita`
 * para que la ficha ofrezca cambiar el estado a Cita agendada.
 *
 * POST: captacion_id, [contacto_id], fecha (datetime-local o Y-m-d H:i:s),
 *       tipo, resultado, notas, [duracion_min], [duracion_seg], [duracion mm:ss],
 *       [objecion], [interes], [disponibilidad], [precio_esperado],
 *       [estado_coche], [proximo_seguimiento], [seguimiento_motivo].
 * FILES: [audio] (audio/*, máx. 20 MB).
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_ficha.editar', 'capt_panel.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

// ── Subida de la grabación de la llamada ────────────────────────────────────
// cv_save_upload() solo admite extensiones de foto/documento, así que el audio
// se guarda aquí con el MISMO patrón (validación de extensión y tamaño, nombre
// aleatorio, storage/docs/ para que cv_storage_path() lo resuelva y valide).
if (!function_exists('cv_contacto_audio_guardar')) {
    function cv_contacto_audio_guardar(array $file): array {
        if (!isset($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'No se recibió el fichero de audio (error ' . ($file['error'] ?? '?') . ').'];
        }
        $mimes = [
            'mp3' => 'audio/mpeg', 'mpga' => 'audio/mpeg', 'wav' => 'audio/wav', 'm4a' => 'audio/mp4',
            'mp4' => 'audio/mp4', 'aac' => 'audio/aac', 'ogg' => 'audio/ogg', 'oga' => 'audio/ogg',
            'opus' => 'audio/opus', 'webm' => 'audio/webm', 'flac' => 'audio/flac', 'amr' => 'audio/amr',
            '3gp' => 'audio/3gpp', 'wma' => 'audio/x-ms-wma',
        ];
        $name = (string)$file['name'];
        $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!isset($mimes[$ext])) {
            return ['ok' => false, 'error' => 'Formato de audio no permitido (.' . $ext . '). Permitidos: ' . implode(', ', array_keys($mimes)) . '.'];
        }
        if ((int)$file['size'] > 20 * 1024 * 1024) {
            return ['ok' => false, 'error' => 'La grabación supera el máximo de 20 MB.'];
        }
        $dir  = cv_storage_dir('docs');
        $slug = date('Ymd_His') . '_' . substr(bin2hex(random_bytes(6)), 0, 10) . '.' . $ext;
        $dest = $dir . '/' . $slug;
        $moved = is_uploaded_file($file['tmp_name']) ? move_uploaded_file($file['tmp_name'], $dest) : @rename($file['tmp_name'], $dest);
        if (!$moved) return ['ok' => false, 'error' => 'No se pudo guardar la grabación en el servidor.'];
        return ['ok' => true, 'filename' => $name, 'path' => 'storage/docs/' . $slug,
                'size' => (int)$file['size'], 'mime' => $mimes[$ext]];
    }
}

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

// Id del CONTACTO (0 = alta nueva). Se admite `contacto_id` además de `id`, y se
// ignora un `id` que coincida con la captación: en el resto del módulo `id` es
// siempre la captación (así lo llevan las URLs de la ficha), y confundirlos
// hacía fallar el alta con «este contacto no pertenece a esta captación».
$id        = (int)($_POST['contacto_id'] ?? $_POST['id'] ?? 0);
if ($id === $captId) $id = 0;
$tipo      = trim((string)($_POST['tipo'] ?? ''));
$resultado = trim((string)($_POST['resultado'] ?? ''));
$notas     = trim((string)($_POST['notas'] ?? ''));
$fechaRaw  = trim((string)($_POST['fecha'] ?? ''));

// datetime-local llega como "Y-m-d\TH:i"
$fecha = cv_now();
if ($fechaRaw !== '') {
    $t = strtotime(str_replace('T', ' ', $fechaRaw));
    if ($t) $fecha = date('Y-m-d H:i:s', $t);
}

// ── Campos nuevos v1.5.0 (todos opcionales) ────────────────────────────────
// Duración: minutos+segundos por separado, o «mm:ss» / minutos sueltos.
$durSeg = null;
$durMin = trim((string)($_POST['duracion_min'] ?? ''));
$durSs  = trim((string)($_POST['duracion_seg'] ?? ''));
$durTxt = trim((string)($_POST['duracion'] ?? ''));
if ($durMin !== '' || $durSs !== '') {
    $durSeg = max(0, (int)$durMin) * 60 + max(0, (int)$durSs);
} elseif ($durTxt !== '') {
    if (preg_match('/^(\d+):([0-5]?\d)$/', $durTxt, $m)) $durSeg = (int)$m[1] * 60 + (int)$m[2];
    elseif (is_numeric($durTxt)) $durSeg = (int)round((float)str_replace(',', '.', $durTxt) * 60);
}
if ($durSeg === 0 && $durMin === '' && $durSs === '') $durSeg = null;

$objecion       = trim((string)($_POST['objecion'] ?? ''));
$interes        = trim((string)($_POST['interes'] ?? ''));
$disponibilidad = mb_substr(trim((string)($_POST['disponibilidad'] ?? '')), 0, 190);
$estadoCoche    = mb_substr(trim((string)($_POST['estado_coche'] ?? '')), 0, 255);
$precioEsperado = cv_dec($_POST['precio_esperado'] ?? '');

$proxRaw   = trim((string)($_POST['proximo_seguimiento'] ?? ''));
$proxMotivo = mb_substr(trim((string)($_POST['seguimiento_motivo'] ?? '')), 0, 255);
$proxFecha  = null;
if ($proxRaw !== '') {
    $t = strtotime(str_replace('T', ' ', $proxRaw));
    if ($t) $proxFecha = date('Y-m-d H:i:s', $t);
}

$errors = [];
if ($tipo === '' || !isset(cv_opciones('contacto_tipo', true)[$tipo])) {
    $errors['tipo'] = 'Elige el tipo de contacto.';
}
if ($resultado === '' || !isset(cv_opciones('contacto_resultado', true)[$resultado])) {
    $errors['resultado'] = 'Elige el resultado del contacto.';
}
if ($fechaRaw !== '' && !strtotime(str_replace('T', ' ', $fechaRaw))) {
    $errors['fecha'] = 'La fecha no es válida.';
}
if ($objecion !== '' && !isset(cv_opciones('objecion', true)[$objecion])) {
    $errors['objecion'] = 'La objeción elegida no existe en la lista.';
}
if ($interes !== '' && !isset(cv_opciones('interes', true)[$interes])) {
    $errors['interes'] = 'El nivel de interés elegido no existe en la lista.';
}
if ($proxRaw !== '' && $proxFecha === null) {
    $errors['proximo_seguimiento'] = 'La fecha del próximo seguimiento no es válida.';
}
if ($errors) {
    return cv_action_respond([
        'ok' => false, 'type' => 'error', 'errors' => $errors, 'old' => $_POST,
        'msg' => 'Revisa los datos del contacto: ' . implode(' ', $errors),
    ]);
}

// Audio (opcional). Se procesa DESPUÉS de validar para no dejar ficheros
// huérfanos de un guardado que falla.
$audio = null;
if (!empty($_FILES['audio']) && (int)($_FILES['audio']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
    $audio = cv_contacto_audio_guardar($_FILES['audio']);
    if (!$audio['ok']) {
        return cv_action_respond(['ok' => false, 'type' => 'error',
            'errors' => ['audio' => (string)$audio['error']], 'old' => $_POST,
            'msg' => (string)$audio['error']]);
    }
}

$usuario   = cv_current_user_name();
$usuarioId = cv_current_user_id();

if ($id > 0) {
    $prev = cv_fetch('cv_contactos', $id);
    if (!$prev || (int)$prev['captacion_id'] !== $captId) {
        return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El contacto que intentas editar no pertenece a esta captación.']);
    }
    $sql = 'UPDATE cv_contactos SET fecha = ?, tipo = ?, resultado = ?, notas = ?,
                duracion_seg = ?, objecion = ?, interes = ?, disponibilidad = ?,
                precio_esperado = ?, estado_coche = ?, proximo_seguimiento = ?';
    $par = [$fecha, $tipo, $resultado, $notas,
            $durSeg, $objecion !== '' ? $objecion : null, $interes !== '' ? $interes : null,
            $disponibilidad !== '' ? $disponibilidad : null,
            $precioEsperado, $estadoCoche !== '' ? $estadoCoche : null, $proxFecha];
    if ($audio) {   // solo se sustituye la grabación si llega una nueva
        $sql .= ', audio_path = ?, audio_nombre = ?, audio_mime = ?, audio_size = ?';
        array_push($par, $audio['path'], $audio['filename'], $audio['mime'], $audio['size']);
    }
    $sql .= ' WHERE id = ?';
    $par[] = $id;
    $pdo->prepare($sql)->execute($par);
    cv_audit($captId, 'contacto', 'Contacto editado',
             cv_opt_label('contacto_resultado', (string)$prev['resultado']),
             cv_opt_label('contacto_tipo', $tipo) . ' · ' . cv_opt_label('contacto_resultado', $resultado));
    $msg = 'Contacto actualizado.';
} else {
    $pdo->prepare('INSERT INTO cv_contactos (captacion_id, fecha, usuario_id, usuario, tipo, resultado, notas,
                       duracion_seg, objecion, interes, disponibilidad, precio_esperado, estado_coche,
                       proximo_seguimiento, audio_path, audio_nombre, audio_mime, audio_size, created_at)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$captId, $fecha, $usuarioId, $usuario, $tipo, $resultado, $notas,
                   $durSeg, $objecion !== '' ? $objecion : null, $interes !== '' ? $interes : null,
                   $disponibilidad !== '' ? $disponibilidad : null, $precioEsperado,
                   $estadoCoche !== '' ? $estadoCoche : null, $proxFecha,
                   $audio['path'] ?? null, $audio['filename'] ?? null, $audio['mime'] ?? null, $audio['size'] ?? null,
                   cv_now()]);
    $id = (int)$pdo->lastInsertId();
    $detalle = cv_opt_label('contacto_resultado', $resultado);
    if ($objecion !== '') $detalle .= ' · Objeción: ' . cv_opt_label('objecion', $objecion);
    if ($interes  !== '') $detalle .= ' · Interés: ' . cv_opt_label('interes', $interes);
    if ($notas    !== '') $detalle .= ' — ' . $notas;
    cv_audit($captId, 'contacto', cv_opt_label('contacto_tipo', $tipo), null, $detalle);
    $msg = 'Contacto registrado.';
}

// Próximo seguimiento programado desde la propia llamada, vinculado al contacto.
$seguimientoId = 0;
if ($proxFecha !== null) {
    $seguimientoId = cv_seguimiento_crear(
        $captId, $proxFecha,
        $proxMotivo !== '' ? $proxMotivo : 'Seguimiento tras llamada',
        'media', $id
    );
    if ($seguimientoId > 0) $msg .= ' Seguimiento programado para el ' . cv_datetime_es($proxFecha) . '.';
}

// El último contacto de la captación es siempre el más reciente que quede.
$ult = cv_ultimo_contacto($captId);
$pdo->prepare('UPDATE cv_captaciones SET ultimo_contacto_at = ?, ultimo_contacto_resultado = ? WHERE id = ?')
    ->execute([$ult ? (string)$ult['fecha'] : null, $ult ? (string)$ult['resultado'] : null, $captId]);

cv_touch($captId, 'contacto');

return cv_action_respond([
    'ok' => true, 'type' => 'success', 'id' => $id, 'msg' => $msg,
    'seguimiento_id' => $seguimientoId ?: null,
    // Cita agendada como resultado → la ficha ofrece alinear el estado del
    // pipeline (cvConfirm → captacion_estado con estado `cita`).
    'sugerir_cita' => ($resultado === 'cita_agendada' && (string)($c['estado'] ?? '') !== 'cita'),
]);
