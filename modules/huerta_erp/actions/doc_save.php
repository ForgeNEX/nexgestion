<?php
/**
 * Grupo Huerta · Registro/subida de documento de obra (hue_documentos).
 *  - Alta: nombre + tipo (+fichero opcional en app_module_upload_dir(huerta_erp, obras)).
 *  - Nueva versión: version_de = id de la fila vigente → inserta fila nueva
 *    con version+1 conservando nombre/tipo (historial visible en la vista).
 * Ficheros: nombre saneado y prefijado obra{ID}_{uniqid}_ para evitar
 * colisiones y traversal.
 */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_proyecto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$obraId = (int)($_POST['obra_id'] ?? 0);
$obra   = $obraId > 0 ? hue_fetch('hue_obras', $obraId) : null;
if (!$obra) return ['ok' => false, 'msg' => 'La obra no existe.', 'type' => 'error'];

$versionDe = (int)($_POST['version_de'] ?? 0);
$base      = $versionDe > 0 ? hue_fetch('hue_documentos', $versionDe) : null;
if ($versionDe > 0 && (!$base || (int)$base['obra_id'] !== $obraId))
    return ['ok' => false, 'msg' => 'El documento a versionar no existe en esta obra.', 'type' => 'error'];

$nombre = $base ? (string)$base['nombre'] : trim((string)($_POST['nombre'] ?? ''));
$tipo   = (string)($_POST['tipo'] ?? ($base['tipo'] ?? 'otro'));
if (!isset(hue_tipos_documento()[$tipo])) $tipo = 'otro';
$notas  = trim((string)($_POST['notas'] ?? '')) ?: ($base['notas'] ?? null);
$visible = $base ? (int)$base['visible_cliente'] : (!empty($_POST['visible_cliente']) ? 1 : 0);

if ($nombre === '') return ['ok' => false, 'errors' => ['nombre' => 'El nombre del documento es obligatorio.'], 'old' => $_POST];

// Subida opcional del fichero al almacén de subidas del core (area obras)
$fileName = null;
if (!empty($_FILES['fichero']['name']) && is_uploaded_file($_FILES['fichero']['tmp_name'] ?? '')) {
    if ((int)($_FILES['fichero']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK)
        return ['ok' => false, 'msg' => 'Error al recibir el fichero (código ' . (int)$_FILES['fichero']['error'] . ').', 'type' => 'error'];
    $orig = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename((string)$_FILES['fichero']['name']));
    $fileName = 'obra' . $obraId . '_' . uniqid() . '_' . $orig;
    $dest = app_module_upload_dir('huerta_erp', 'obras') . '/' . $fileName;
    if (!@move_uploaded_file($_FILES['fichero']['tmp_name'], $dest))
        return ['ok' => false, 'msg' => 'No se pudo guardar el fichero subido.', 'type' => 'error'];
}
if ($versionDe > 0 && $fileName === null && $base['file_name'] === null && trim((string)($_POST['notas'] ?? '')) === '')
    return ['ok' => false, 'msg' => 'Para crear una versión nueva adjunta un fichero o añade notas.', 'type' => 'error'];

try {
    if ($base) {
        // Versión siguiente = máxima versión existente del mismo nombre + 1
        $st = $pdo->prepare('SELECT COALESCE(MAX(version),0) FROM hue_documentos WHERE obra_id = ? AND nombre = ?');
        $st->execute([$obraId, $nombre]);
        $version = (int)$st->fetchColumn() + 1;
    } else {
        $version = 1;
    }
    $pdo->prepare('INSERT INTO hue_documentos (obra_id, nombre, tipo, version, file_name, notas, visible_cliente, uploaded_by) VALUES (?,?,?,?,?,?,?,?)')
        ->execute([$obraId, $nombre, $tipo, $version, $fileName, $notas, $visible, hue_current_user_id() ?: 1]);
    $docId = (int)$pdo->lastInsertId();
    hue_audit('obras', 'hue_documentos', $docId, $base ? 'nueva_version' : 'crear', 'version', $base ? (string)$base['version'] : null, (string)$version);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al registrar el documento: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Documento «' . $nombre . '» registrado (v' . $version . ($fileName ? ', con fichero' : ', solo registro') . ').', 'type' => 'success'];
