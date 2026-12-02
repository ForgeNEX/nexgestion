<?php
/**
 * PROYECTOS · actions/doc_save.php — Adjunta un documento a un proyecto (y
 * opcionalmente a un hito/entrega): media_id de core_media validado si el
 * módulo Medios está disponible, o URL externa en su defecto. Audita el alta.
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_detalle.crear']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/helpers.php';
$pdo = $GLOBALS['pdo'];

$pid     = (int)($_POST['proyecto_id'] ?? 0);
$nombre  = trim((string)($_POST['nombre'] ?? ''));
$mediaId = (int)($_POST['media_id'] ?? 0) ?: null;
$url     = trim((string)($_POST['url'] ?? '')) ?: null;
$hitoId  = (int)($_POST['hito_id'] ?? 0) ?: null;

if (!pj_fetch('pj_proyectos', $pid)) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Proyecto no encontrado.'];
}

$errors = [];
if ($nombre === '') $errors['doc_nombre'] = 'El nombre del documento es obligatorio.';
if ($mediaId !== null) {
    if (!pj_media_available()) {
        $errors['doc_media'] = 'El módulo Medios no está disponible: usa una URL.';
        $mediaId = null;
    } else {
        try {
            $st = $pdo->prepare('SELECT 1 FROM core_media WHERE id = ?');
            $st->execute([$mediaId]);
            if (!$st->fetchColumn()) $errors['doc_media'] = 'El fichero seleccionado no existe en Medios.';
        } catch (Throwable $e) {
            $errors['doc_media'] = 'No se pudo validar el fichero de Medios.';
        }
    }
}
if ($mediaId === null && ($url === null || $url === '')) {
    $errors['doc_url'] = 'Indica un fichero de Medios o una URL.';
}
if ($hitoId !== null) {
    $h = pj_fetch('pj_hitos', $hitoId);
    if (!$h || (int)$h['proyecto_id'] !== $pid) $errors['doc_hito'] = 'Hito no válido para este proyecto.';
}
if ($errors) return ['errors' => $errors, 'old' => $_POST];

try {
    $pdo->prepare('INSERT INTO pj_documentos (proyecto_id, hito_id, nombre, media_id, url, subido_por) VALUES (?,?,?,?,?,?)')
        ->execute([$pid, $hitoId, $nombre, $mediaId, $url, pj_current_user_id()]);
    $docId = (int)$pdo->lastInsertId();
    pj_audit($pid, 'pj_documentos', $docId, 'crear', 'nombre', null, $nombre);
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al adjuntar el documento: ' . $e->getMessage()];
}

return ['ok' => true, 'type' => 'success', 'msg' => 'Documento «' . $nombre . '» adjuntado.'];
