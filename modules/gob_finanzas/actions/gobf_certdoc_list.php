<?php
/**
 * gobf_certdoc_list · Lista (JSON) la documentación justificativa vigente de
 * una certificación para el panel de documentos del modal en certificaciones.php.
 * Solo la versión más alta por nombre (histórico completo vía gobf_certdoc_save
 * versionado, no se expone aquí para mantener el panel compacto).
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_certificaciones.ver'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobf_ensure_schema($pdo);

$certId = (int)($_POST['certificacion_id'] ?? $_GET['certificacion_id'] ?? 0);
if ($certId <= 0) return ['ok' => false, 'msg' => 'Certificación no indicada.'];

$st = $pdo->prepare('SELECT d.* FROM gob_certificacion_documentos d
                      INNER JOIN (SELECT nombre, MAX(version) AS mv FROM gob_certificacion_documentos WHERE certificacion_id = ? GROUP BY nombre) mx
                        ON mx.nombre = d.nombre AND mx.mv = d.version
                      WHERE d.certificacion_id = ? ORDER BY d.created_at DESC');
$st->execute([$certId, $certId]);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

$tipos = gobf_tipos_documento_cert();
$docs = array_map(function ($d) use ($tipos) {
    return [
        'id' => (int)$d['id'],
        'nombre' => $d['nombre'],
        'tipo' => $d['tipo'],
        'tipo_label' => $tipos[$d['tipo']]['label'] ?? $d['tipo'],
        'version' => (int)$d['version'],
        'file_name' => $d['file_name'],
        'notas' => $d['notas'],
        'fecha_fmt' => gob_date_es(substr((string)$d['created_at'], 0, 10)),
    ];
}, $rows);

return ['ok' => true, 'docs' => $docs];
