<?php
/**
 * CORECONS · Export del listado de incidencias de POSTVENTA (CSV/XLS/PDF)
 * respetando los filtros activos (q/tipo/est/resp/abiertas) y el periodo del
 * menú de export (sobre created_at). Emite con go_export_emit y hace return;.
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_postventa.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';
require_once __DIR__ . '/../includes/export.php';

$src = array_merge($_GET, $_POST);
[$desde, $hasta, $periodo] = go_export_period($src);
$fmt = (string)($src['format'] ?? 'csv');

$where = "i.ambito = 'postventa'"; $params = []; $filtros = [];
$q = trim((string)($src['q'] ?? ''));
if ($q !== '') { $where .= ' AND (i.numero LIKE ? OR i.titulo LIKE ? OR c.name LIKE ? OR o.numero LIKE ? OR o.nombre LIKE ?)'; array_push($params, "%$q%", "%$q%", "%$q%", "%$q%", "%$q%"); $filtros[] = 'búsqueda "' . $q . '"'; }
$tipo = (string)($src['tipo'] ?? '');
if (isset(go_tipos_incidencia()[$tipo])) { $where .= ' AND i.tipo = ?'; $params[] = $tipo; $filtros[] = 'tipo ' . go_tipos_incidencia()[$tipo]['label']; }
$est = (string)($src['est'] ?? '');
if (isset(go_estados_incidencia()[$est])) { $where .= ' AND i.estado = ?'; $params[] = $est; $filtros[] = 'estado ' . go_estados_incidencia()[$est]['label']; }
$resp = (int)($src['resp'] ?? 0);
if ($resp > 0) { $where .= ' AND i.responsable_id = ?'; $params[] = $resp; $filtros[] = 'responsable #' . $resp; }
if ((string)($src['abiertas'] ?? '') === '1') { $where .= " AND i.estado IN ('abierta','en_curso')"; $filtros[] = 'solo abiertas/en curso'; }
if ($desde !== null) { $where .= ' AND date(i.created_at) >= ?'; $params[] = $desde; }
if ($hasta !== null) { $where .= ' AND date(i.created_at) <= ?'; $params[] = $hasta; }

$st = $pdo->prepare("SELECT i.*, c.name AS cliente, o.numero AS obra_numero, o.nombre AS obra_nombre, u.name AS responsable
                       FROM go_incidencias i
                       LEFT JOIN clients c ON c.id = i.client_id
                       LEFT JOIN go_obras o ON o.id = i.obra_id
                       LEFT JOIN users u ON u.id = i.responsable_id
                      WHERE $where ORDER BY i.numero DESC");
$st->execute($params);

$rows = [];
foreach ($st->fetchAll() as $r) {
    $rows[] = [
        $r['numero'], $r['titulo'], $r['cliente'] ?? '—',
        $r['obra_numero'] ? $r['obra_numero'] . ' · ' . $r['obra_nombre'] : '—',
        go_tipos_incidencia()[$r['tipo']]['label'] ?? $r['tipo'],
        go_estados_incidencia()[$r['estado']]['label'] ?? $r['estado'],
        $r['responsable'] ?? '—',
        go_date_es($r['fecha_limite']) ?: '—',
        go_date_es($r['fecha_resolucion']) ?: '—',
        go_date_es($r['created_at']),
    ];
}

go_export_emit($fmt, 'incidencias_postventa_' . date('Ymd'),
    ['Nº', 'Título', 'Cliente', 'Obra origen', 'Tipo', 'Estado', 'Responsable', 'Fecha límite', 'Resolución', 'Alta'],
    $rows,
    ['title' => 'Incidencias de postventa · ' . $periodo, 'orientation' => 'landscape',
     'filters' => $filtros ? implode(' · ', $filtros) : 'sin filtros']);
return;
