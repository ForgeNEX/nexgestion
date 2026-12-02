<?php
/**
 * gobf_certdoc_save · Alta de documentación justificativa de una certificación
 * (gob_certificacion_documentos): nombre + tipo (+ fichero opcional a
 * ../storage/). Sigue el patrón de gob_obras/actions/gobo_doc_save.php
 * (versionado por nombre: version_de = id de la fila vigente → nueva fila con
 * version+1). Ficheros con nombre saneado y prefijo cert{ID}_{uniqid}_.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_certificaciones.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobf_ensure_schema($pdo);

$certId = (int)($_POST['certificacion_id'] ?? 0);
$cert   = $certId > 0 ? gob_fetch('gob_certificaciones', $certId) : null;
if (!$cert) return ['ok' => false, 'msg' => 'La certificación no existe.', 'type' => 'error'];

$versionDe = (int)($_POST['version_de'] ?? 0);
$base = $versionDe > 0 ? gob_fetch('gob_certificacion_documentos', $versionDe) : null;
if ($versionDe > 0 && (!$base || (int)$base['certificacion_id'] !== $certId)) {
    return ['ok' => false, 'msg' => 'El documento a versionar no existe en esta certificación.', 'type' => 'error'];
}

$nombre = $base ? (string)$base['nombre'] : trim((string)($_POST['nombre'] ?? ''));
$tipo   = (string)($_POST['tipo'] ?? ($base['tipo'] ?? 'foto'));
if (!isset(gobf_tipos_documento_cert()[$tipo])) $tipo = 'foto';
$notas  = trim((string)($_POST['notas'] ?? '')) ?: ($base['notas'] ?? null);

if ($nombre === '') return ['ok' => false, 'errors' => ['nombre' => 'El nombre del documento es obligatorio.'], 'old' => $_POST];

$fileName = null;
if (!empty($_FILES['fichero']['name']) && is_uploaded_file($_FILES['fichero']['tmp_name'] ?? '')) {
    if ((int)($_FILES['fichero']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'msg' => 'Error al recibir el fichero (código ' . (int)$_FILES['fichero']['error'] . ').', 'type' => 'error'];
    }
    $orig = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename((string)$_FILES['fichero']['name']));
    $fileName = 'cert' . $certId . '_' . uniqid() . '_' . $orig;
    $storageDir = app_module_upload_dir('gob_finanzas');
    if (!is_dir($storageDir)) @mkdir($storageDir, 0775, true);
    $dest = $storageDir . '/' . $fileName;
    if (!@move_uploaded_file($_FILES['fichero']['tmp_name'], $dest)) {
        return ['ok' => false, 'msg' => 'No se pudo guardar el fichero en storage/.', 'type' => 'error'];
    }
}
if ($versionDe > 0 && $fileName === null && ($base['file_name'] ?? null) === null && trim((string)($_POST['notas'] ?? '')) === '') {
    return ['ok' => false, 'msg' => 'Para crear una versión nueva adjunta un fichero o añade notas.', 'type' => 'error'];
}

try {
    if ($base) {
        $st = $pdo->prepare('SELECT COALESCE(MAX(version),0) FROM gob_certificacion_documentos WHERE certificacion_id = ? AND nombre = ?');
        $st->execute([$certId, $nombre]);
        $version = (int)$st->fetchColumn() + 1;
    } else {
        $version = 1;
    }
    $pdo->prepare('INSERT INTO gob_certificacion_documentos (certificacion_id, nombre, tipo, version, file_name, notas, uploaded_by) VALUES (?,?,?,?,?,?,?)')
        ->execute([$certId, $nombre, $tipo, $version, $fileName, $notas, gob_current_user_id() ?: 1]);
    $docId = (int)$pdo->lastInsertId();
    gob_audit('finanzas', 'gob_certificacion_documentos', $docId, $base ? 'nueva_version' : 'crear', 'version', $base ? (string)$base['version'] : null, (string)$version);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al registrar el documento: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Documento «' . $nombre . '» registrado (v' . $version . ($fileName ? ', con fichero' : ', solo registro') . ').', 'type' => 'success'];
