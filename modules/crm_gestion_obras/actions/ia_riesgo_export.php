<?php
/**
 * ia_riesgo_export · Exporta los riesgos IA (con filtro de estado y periodo
 * sobre la fecha de detección) a CSV/Excel/PDF vía go_export_emit.
 * Emite el fichero y hace return; (no array).
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_ia_paneles.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/export.php';

[$desde, $hasta, $periodo] = go_export_period($_POST + $_GET);
$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');

$tipos = go_tipos_riesgo(); $niveles = go_niveles_riesgo(); $estados = go_estados_riesgo();

$where = '1=1'; $params = [];
$est = (string)($_POST['est'] ?? $_GET['est'] ?? '');
if (isset($estados[$est])) { $where .= ' AND r.estado = ?'; $params[] = $est; }
if ($desde) { $where .= ' AND date(r.created_at) >= ?'; $params[] = $desde; }
if ($hasta) { $where .= ' AND date(r.created_at) <= ?'; $params[] = $hasta; }

$st = $pdo->prepare("SELECT r.*, o.numero obra_numero, o.nombre obra_nombre FROM go_riesgos r
                     LEFT JOIN go_obras o ON o.id = r.obra_id
                     WHERE $where ORDER BY r.estado, r.probabilidad DESC, r.id DESC");
$st->execute($params);

$rows = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $rows[] = [
        trim(($r['obra_numero'] ?? '') . ' ' . ($r['obra_nombre'] ?? '')) ?: ('Obra #' . $r['obra_id']),
        $tipos[$r['tipo']]['label'] ?? $r['tipo'],
        $niveles[$r['nivel']]['label'] ?? $r['nivel'],
        number_format((float)$r['probabilidad'], 0) . '%',
        (string)$r['descripcion'],
        (string)$r['recomendacion'],
        $estados[$r['estado']]['label'] ?? $r['estado'],
        go_date_es($r['created_at']),
        $r['gestionado_at'] ? go_date_es($r['gestionado_at']) : '',
    ];
}

go_export_emit($fmt, 'riesgos_ia_' . date('Ymd'),
    ['Obra', 'Tipo', 'Nivel', 'Probabilidad', 'Descripción', 'Recomendación', 'Estado', 'Detectado', 'Gestionado'],
    $rows,
    ['title' => 'Riesgos IA · ' . $periodo, 'filters' => isset($estados[$est]) ? 'Estado: ' . $estados[$est]['label'] : 'Todos los estados', 'orientation' => 'landscape']);
return;
