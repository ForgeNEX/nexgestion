<?php
/**
 * gobf_facdoc_save · Adjunta el justificante / factura original de una factura
 * RECIBIDA (gob_factura_documentos): nombre + tipo (+ fichero a ../storage/).
 * Mismo patrón de documentos VERSIONADOS que gob_obras/actions/gobo_doc_save.php
 * y que gobf_certdoc_save (gob_certificacion_documentos): version_de = id de la
 * fila vigente → nueva fila con version+1 conservando el nombre, así el
 * histórico del justificante queda completo y nunca se pisa un adjunto.
 * Ficheros con nombre saneado y prefijo fac{ID}_{uniqid}_ (evita colisiones y
 * path traversal).
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_facturas.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobf_ensure_schema($pdo);

$facId = (int)($_POST['factura_id'] ?? 0);
$fac   = $facId > 0 ? gob_fetch('gob_facturas', $facId) : null;
if (!$fac) return ['ok' => false, 'msg' => 'La factura no existe.', 'type' => 'error'];

$versionDe = (int)($_POST['version_de'] ?? 0);
$base = $versionDe > 0 ? gob_fetch('gob_factura_documentos', $versionDe) : null;
if ($versionDe > 0 && (!$base || (int)$base['factura_id'] !== $facId)) {
    return ['ok' => false, 'msg' => 'El documento a versionar no existe en esta factura.', 'type' => 'error'];
}

$nombre = $base ? (string)$base['nombre'] : trim((string)($_POST['nombre'] ?? ''));
$tipo   = (string)($_POST['tipo'] ?? ($base['tipo'] ?? 'factura'));
if (!isset(gobf_tipos_documento_factura()[$tipo])) $tipo = 'factura';
$notas  = trim((string)($_POST['notas'] ?? '')) ?: ($base['notas'] ?? null);

if ($nombre === '') return ['ok' => false, 'errors' => ['nombre' => 'El nombre del documento es obligatorio.'], 'old' => $_POST];

$fileName = null;
if (!empty($_FILES['fichero']['name']) && is_uploaded_file($_FILES['fichero']['tmp_name'] ?? '')) {
    if ((int)($_FILES['fichero']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'msg' => 'Error al recibir el fichero (código ' . (int)$_FILES['fichero']['error'] . ').', 'type' => 'error'];
    }
    $orig = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename((string)$_FILES['fichero']['name']));
    $fileName = 'fac' . $facId . '_' . uniqid() . '_' . $orig;
    $storageDir = app_module_upload_dir('gob_finanzas');
    if (!is_dir($storageDir)) @mkdir($storageDir, 0775, true);
    if (!@move_uploaded_file($_FILES['fichero']['tmp_name'], $storageDir . '/' . $fileName)) {
        return ['ok' => false, 'msg' => 'No se pudo guardar el fichero en storage/.', 'type' => 'error'];
    }
}
if ($versionDe > 0 && $fileName === null && trim((string)($_POST['notas'] ?? '')) === '') {
    return ['ok' => false, 'msg' => 'Para crear una versión nueva adjunta un fichero o añade notas.', 'type' => 'error'];
}

try {
    if ($base) {
        $st = $pdo->prepare('SELECT COALESCE(MAX(version),0) FROM gob_factura_documentos WHERE factura_id = ? AND nombre = ?');
        $st->execute([$facId, $nombre]);
        $version = (int)$st->fetchColumn() + 1;
    } else {
        $version = 1;
    }
    // created_at explícito con la hora de PHP (zona de la suite): las columnas
    // DEFAULT CURRENT_TIMESTAMP las rellena el motor con SU zona (UTC en el
    // MySQL de producción) y el adjunto se veía ~2 h desfasado.
    $pdo->prepare('INSERT INTO gob_factura_documentos (factura_id, nombre, tipo, version, file_name, notas, uploaded_by, created_at) VALUES (?,?,?,?,?,?,?,?)')
        ->execute([$facId, $nombre, $tipo, $version, $fileName, $notas, gob_current_user_id() ?: 1, date('Y-m-d H:i:s')]);
    $docId = (int)$pdo->lastInsertId();
    gob_audit('finanzas', 'gob_factura_documentos', $docId, $base ? 'nueva_version' : 'crear', 'version', $base ? (string)$base['version'] : null, (string)$version);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al registrar el documento: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Justificante «' . $nombre . '» adjuntado (v' . $version . ($fileName ? ', con fichero' : ', solo registro') . ').', 'type' => 'success'];
