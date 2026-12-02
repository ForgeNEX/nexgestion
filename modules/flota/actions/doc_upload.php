<?php
/**
 * FLOTA · doc_upload — sube un documento del vehículo a la mediateca del
 * core (uploads/media/flota_vehiculo/<id>/, README_MEDIOS.md §4) e indexa en
 * core_media (best-effort: nunca rompe la subida si esa tabla no existe o
 * tiene otro esquema — ver fl_save_documento_upload).
 * POST vehiculo_id + tipo (clave de fl_tipos_documento) + $_FILES['documento'].
 * Inserta fl_documentos (con media_id si la indexación tuvo éxito) e
 * historial tipo 'documento'.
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

$tipo = (string)($_POST['tipo'] ?? '');
if (!isset(fl_tipos_documento()[$tipo])) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Tipo de documento no válido.']);
}

$file = $_FILES['documento'] ?? null;
if (!is_array($file) || !isset($file['tmp_name'])) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No se recibió el fichero (campo documento).']);
}

$r = fl_save_documento_upload($file, $vehId);
if (!$r['ok']) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => $r['error']]);
}

// Indexar en la mediateca del core (core_media) — best-effort: el esquema
// real puede tener más columnas que el preview; si el INSERT amplio falla se
// reintenta con el mínimo común, y si la tabla no existe se sigue sin media_id.
$mediaId = null;
try {
    try {
        $pdo->prepare('INSERT INTO core_media (entity_type, entity_id, file_name, path, mime_type, access_scope) VALUES (?,?,?,?,?,?)')
            ->execute(['flota_vehiculo', $vehId, $r['filename'], $r['path'], $r['mime'], 'flota']);
    } catch (Throwable $eWide) {
        $pdo->prepare('INSERT INTO core_media (entity_type, entity_id, file_name) VALUES (?,?,?)')
            ->execute(['flota_vehiculo', $vehId, $r['filename']]);
    }
    $mediaId = (int)$pdo->lastInsertId();
} catch (Throwable $eMedia) {}

$usuario = fl_current_user_name();
try {
    $pdo->prepare('INSERT INTO fl_documentos (vehiculo_id, tipo, filename, path, size, mime, created_at, created_by, media_id)
                   VALUES (?,?,?,?,?,?,?,?,?)')
        ->execute([$vehId, $tipo, $r['filename'], $r['path'], $r['size'], $r['mime'], fl_now(), $usuario, $mediaId]);
} catch (Throwable $e) {
    // Instalación aún sin migrar (sin columna media_id) — ver db/migrate-2026-07-27-medios.*.sql.
    $pdo->prepare('INSERT INTO fl_documentos (vehiculo_id, tipo, filename, path, size, mime, created_at, created_by)
                   VALUES (?,?,?,?,?,?,?,?)')
        ->execute([$vehId, $tipo, $r['filename'], $r['path'], $r['size'], $r['mime'], fl_now(), $usuario]);
}
$docId = (int)$pdo->lastInsertId();

$tipoLabel = fl_tipos_documento()[$tipo]['label'];
fl_historial_log($vehId, 'documento', $tipoLabel, null, 'Documento subido: ' . $r['filename']);

return fl_action_respond(['ok' => true, 'type' => 'success', 'id' => $docId, 'msg' => 'Documento «' . $r['filename'] . '» subido correctamente.']);
