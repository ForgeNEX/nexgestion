<?php
/**
 * gobf_facdoc_list · Lista (JSON) los justificantes adjuntos de una factura para
 * el panel del modal de facturas.php. Devuelve TODAS las versiones agrupadas por
 * nombre (la vigente marcada con `vigente`), igual que la pestaña «documentos»
 * de gob_obras/views/proyecto_detalle.php: en una factura recibida el histórico
 * del justificante es parte de la evidencia contable, no ruido.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_facturas.ver'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobf_ensure_schema($pdo);

$facId = (int)($_POST['factura_id'] ?? $_GET['factura_id'] ?? 0);
if ($facId <= 0) return ['ok' => false, 'msg' => 'Factura no indicada.'];

$st = $pdo->prepare('SELECT * FROM gob_factura_documentos WHERE factura_id = ? ORDER BY nombre, version DESC');
$st->execute([$facId]);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

// Versión vigente = mayor version por nombre.
$maxPorNombre = [];
foreach ($rows as $d) {
    $n = (string)$d['nombre'];
    $maxPorNombre[$n] = max($maxPorNombre[$n] ?? 0, (int)$d['version']);
}

$tipos = gobf_tipos_documento_factura();
$docs = array_map(function ($d) use ($tipos, $maxPorNombre) {
    return [
        'id'         => (int)$d['id'],
        'nombre'     => (string)$d['nombre'],
        'tipo'       => (string)$d['tipo'],
        'tipo_label' => $tipos[$d['tipo']]['label'] ?? (string)$d['tipo'],
        'version'    => (int)$d['version'],
        'vigente'    => (int)$d['version'] === ($maxPorNombre[(string)$d['nombre']] ?? 0),
        'file_name'  => $d['file_name'],
        'notas'      => $d['notas'],
        'fecha_fmt'  => gob_datetime_es((string)$d['created_at']),
    ];
}, $rows);

return ['ok' => true, 'docs' => $docs];
