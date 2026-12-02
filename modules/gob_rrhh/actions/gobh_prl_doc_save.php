<?php
/**
 * NEX Obras · gob_rrhh · Adjuntar documento/certificado a una formación PRL
 * concreta del trabajador (gob_rrhh_documentos.prl_id). Mismo patrón que
 * gob_obras/actions/gobo_doc_save.php: registro versionado + fichero físico
 * opcional en storage/. version_de = id de la fila vigente para crear v+1.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_rrhh_action_bootstrap(__FILE__, ['gobh_trabajador_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobh_ensure_schema($pdo);

$trabId = (int)($_POST['trabajador_id'] ?? 0);
$prlId  = (int)($_POST['prl_id'] ?? 0) ?: null;
$trab   = $trabId > 0 ? gob_fetch('gob_trabajadores', $trabId) : null;
if (!$trab) return ['ok' => false, 'msg' => 'El trabajador no existe.', 'type' => 'error'];

if ($prlId) {
    $stP = $pdo->prepare("SELECT id FROM gob_prl WHERE id = ? AND trabajador_id = ?");
    $stP->execute([$prlId, $trabId]);
    if (!$stP->fetchColumn()) return ['ok' => false, 'msg' => 'La formación PRL no existe para este trabajador.', 'type' => 'error'];
}

$versionDe = (int)($_POST['version_de'] ?? 0);
$base      = $versionDe > 0 ? gob_fetch('gob_rrhh_documentos', $versionDe) : null;
if ($versionDe > 0 && (!$base || (int)$base['trabajador_id'] !== $trabId))
    return ['ok' => false, 'msg' => 'El documento a versionar no existe para este trabajador.', 'type' => 'error'];

$nombre = $base ? (string)$base['nombre'] : trim((string)($_POST['nombre'] ?? ''));
$tipo   = (string)($_POST['tipo'] ?? ($base['tipo'] ?? 'formacion'));
$notas  = trim((string)($_POST['notas'] ?? '')) ?: ($base['notas'] ?? null);

if ($nombre === '') return ['ok' => false, 'errors' => ['nombre' => 'El nombre del documento es obligatorio.'], 'old' => $_POST];

// Subida opcional del fichero a storage/ (nombre saneado + prefijo antitraversal).
$fileName = null;
if (!empty($_FILES['fichero']['name']) && is_uploaded_file($_FILES['fichero']['tmp_name'] ?? '')) {
    if ((int)($_FILES['fichero']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK)
        return ['ok' => false, 'msg' => 'Error al recibir el fichero (código ' . (int)$_FILES['fichero']['error'] . ').', 'type' => 'error'];
    $orig = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename((string)$_FILES['fichero']['name']));
    $fileName = 'trab' . $trabId . '_' . uniqid() . '_' . $orig;
    $dir = app_module_upload_dir('gob_rrhh');
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $dest = $dir . '/' . $fileName;
    if (!@move_uploaded_file($_FILES['fichero']['tmp_name'], $dest))
        return ['ok' => false, 'msg' => 'No se pudo guardar el fichero en storage/.', 'type' => 'error'];
}
if ($versionDe > 0 && $fileName === null && ($base['file_name'] ?? null) === null && trim((string)($_POST['notas'] ?? '')) === '')
    return ['ok' => false, 'msg' => 'Para crear una versión nueva adjunta un fichero o añade notas.', 'type' => 'error'];

try {
    if ($base) {
        $st = $pdo->prepare('SELECT COALESCE(MAX(version),0) FROM gob_rrhh_documentos WHERE trabajador_id = ? AND nombre = ?');
        $st->execute([$trabId, $nombre]);
        $version = (int)$st->fetchColumn() + 1;
    } else {
        $version = 1;
    }
    $pdo->prepare('INSERT INTO gob_rrhh_documentos (trabajador_id, prl_id, nombre, tipo, version, file_name, notas, uploaded_by) VALUES (?,?,?,?,?,?,?,?)')
        ->execute([$trabId, $prlId, $nombre, $tipo, $version, $fileName, $notas, gob_current_user_id() ?: 1]);
    $docId = (int)$pdo->lastInsertId();
    gob_audit('rrhh', 'gob_rrhh_documentos', $docId, $base ? 'nueva_version' : 'crear', 'version', $base ? (string)$base['version'] : null, (string)$version);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al registrar el documento: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Documento «' . $nombre . '» registrado (v' . $version . ($fileName ? ', con fichero' : ', solo registro') . ').', 'type' => 'success'];
