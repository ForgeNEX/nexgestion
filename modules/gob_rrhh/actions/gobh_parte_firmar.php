<?php
/**
 * NEX Obras · gob_rrhh · FIRMA DIGITAL del parte diario por el jefe de obra.
 *
 * Recibe la firma trazada en un canvas HTML5 como data URL PNG (campo `firma`),
 * la decodifica y la guarda como fichero en storage/ del módulo — igual que las
 * fotos del parte (gobh_parte_save) — junto con el NOMBRE de quien firma, su
 * users.id y la fecha/hora. Sin dependencias externas: la conversión
 * canvas→PNG la hace el navegador con toDataURL().
 *
 * Se firma sobre el parte tal cual está (pendiente o validado): la firma es la
 * conformidad del jefe de obra, no sustituye a la validación (que es la que
 * genera fichaje y coste). Volver a firmar SUSTITUYE la firma anterior y borra
 * su fichero, para no dejar huérfanos en storage/.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_rrhh_action_bootstrap(__FILE__, ['gobh_partes.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobh_ensure_schema($pdo);

$id     = (int)($_POST['id'] ?? 0);
$nombre = trim((string)($_POST['firma_nombre'] ?? ''));
$data   = (string)($_POST['firma'] ?? '');

$errors = [];
if ($id <= 0) $errors['id'] = 'Parte no indicado.';
if ($nombre === '') $errors['firma_nombre'] = 'Indica el nombre de quien firma.';
if ($data === '') $errors['firma'] = 'Traza la firma antes de guardar.';

// data:image/png;base64,…  — solo PNG: es lo que produce canvas.toDataURL()
$bin = null;
if ($data !== '') {
    if (!preg_match('#^data:image/png;base64,([A-Za-z0-9+/=\s]+)$#', $data, $m)) {
        $errors['firma'] = 'Formato de firma no válido (se espera PNG del canvas).';
    } else {
        $bin = base64_decode(preg_replace('/\s+/', '', $m[1]), true);
        if ($bin === false || strlen($bin) < 100) {
            $errors['firma'] = 'La firma está vacía o corrupta.';
        } elseif (strlen($bin) > 2 * 1024 * 1024) {
            $errors['firma'] = 'La firma es demasiado grande (máx. 2 MB).';
        } elseif (substr($bin, 0, 8) !== "\x89PNG\r\n\x1a\n") {
            $errors['firma'] = 'El contenido no es un PNG.'; // cinturón: cabecera real, no solo el prefijo del data URL
        }
    }
}
if ($errors) return ['ok' => false, 'errors' => $errors, 'msg' => reset($errors), 'type' => 'error'];

try {
    $st = $pdo->prepare("SELECT id, firma_file FROM gob_partes WHERE id = ?");
    $st->execute([$id]);
    $parte = $st->fetch();
    if (!$parte) return ['ok' => false, 'msg' => 'El parte no existe.', 'type' => 'error'];

    $dir = app_module_upload_dir('gob_rrhh');
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $file = 'parte' . $id . '_firma_' . uniqid() . '.png';
    if (@file_put_contents($dir . '/' . $file, $bin) === false) {
        return ['ok' => false, 'msg' => 'No se pudo guardar el fichero de la firma en storage/.', 'type' => 'error'];
    }

    // Firma anterior: se sustituye y se borra el fichero (sin dejar huérfanos).
    $anterior = (string)($parte['firma_file'] ?? '');
    if ($anterior !== '' && $anterior !== $file && is_file($dir . '/' . basename($anterior))) {
        @unlink($dir . '/' . basename($anterior));
    }

    $ahora = date('Y-m-d H:i:s');
    $pdo->prepare("UPDATE gob_partes SET firma_file=?, firma_nombre=?, firma_at=?, firma_user_id=? WHERE id=?")
        ->execute([$file, $nombre, $ahora, gob_current_user_id(), $id]);
    gob_audit('rrhh', 'gob_partes', $id, 'firmar', 'firma_nombre', $parte['firma_nombre'] ?? null, $nombre);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar la firma: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'type' => 'success', 'id' => $id,
        'msg' => 'Parte firmado por ' . $nombre . ' el ' . gob_datetime_es($ahora) . '.',
        'firma_nombre' => $nombre, 'firma_at' => $ahora];
