<?php
/**
 * PROYECTOS · actions/roadmap_export.php — export del roadmap de proyectos con
 * los MISMOS filtros de la vista (q/cliente/salud/resp/fase, hidden del menú
 * Exportar) + período pj_export_period (solapamiento del rango del proyecto
 * con el período elegido). Columnas: proyecto, cliente, responsable, fase,
 * salud, fechas, % avance, nº iniciativas, nº hitos y próximo hito.
 * Emite CSV/XLS/PDF con pj_export_emit (PDF vía pj_pdf_shell) y hace return.
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_roadmap.ver'], ['POST', 'GET']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/plan.php';
$pdo = $GLOBALS['pdo'];

$src = array_merge($_GET, $_POST); // hidden del menú por POST; filtros por hidden/GET
$fmt = (string)($src['format'] ?? 'csv');
[$desde, $hasta, $periodo] = pj_export_period($src);

// ── Filtros idénticos a la vista roadmap ────────────────────────────────────
$where = '1=1'; $params = []; $filtrosTxt = [];
$q = trim((string)($src['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (p.nombre LIKE ? OR p.cliente_nombre LIKE ? OR p.objetivo LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%";
    $filtrosTxt[] = 'Búsqueda: «' . $q . '»';
}
$fCliente = (int)($src['cliente'] ?? 0);
if ($fCliente > 0) { $where .= ' AND p.client_id = ?'; $params[] = $fCliente; $filtrosTxt[] = 'Cliente: ' . pj_client_name($fCliente); }
$fSalud = (string)($src['salud'] ?? '');
if (isset(pj_saludes()[$fSalud])) { $where .= ' AND p.salud = ?'; $params[] = $fSalud; $filtrosTxt[] = 'Salud: ' . pj_saludes()[$fSalud]['label']; }
$fResp = (int)($src['resp'] ?? 0);
if ($fResp > 0) { $where .= ' AND p.responsable_user_id = ?'; $params[] = $fResp; $filtrosTxt[] = 'Responsable: ' . (pj_users_options()[$fResp] ?? ('#' . $fResp)); }
$fFase = (string)($src['fase'] ?? '');
if (isset(pj_fases()[$fFase])) { $where .= ' AND p.fase = ?'; $params[] = $fFase; $filtrosTxt[] = 'Fase: ' . pj_fases()[$fFase]['label']; }

// Período: proyectos cuyo rango SOLAPA el período (los sin fechas no se excluyen)
if ($desde !== null) { $where .= ' AND (p.fecha_fin >= ? OR p.fecha_fin IS NULL)'; $params[] = $desde; }
if ($hasta !== null) { $where .= ' AND (p.fecha_inicio <= ? OR p.fecha_inicio IS NULL)'; $params[] = $hasta; }

$st = $pdo->prepare("SELECT p.* FROM pj_proyectos p WHERE $where ORDER BY p.fecha_inicio DESC, p.id DESC");
$st->execute($params);
$proyectos = $st->fetchAll(PDO::FETCH_ASSOC);

// Agregados por proyecto (iniciativas, hitos y próximo hito pendiente)
$nInis = []; $nHitos = []; $proxHito = [];
try {
    foreach ($pdo->query('SELECT proyecto_id, COUNT(*) AS n FROM pj_iniciativas GROUP BY proyecto_id') as $r) {
        $nInis[(int)$r['proyecto_id']] = (int)$r['n'];
    }
    $hoy = date('Y-m-d'); // fecha en PHP: portabilidad
    $stH = $pdo->prepare("SELECT proyecto_id, nombre, fecha_objetivo, estado FROM pj_hitos ORDER BY fecha_objetivo, id");
    $stH->execute();
    foreach ($stH->fetchAll(PDO::FETCH_ASSOC) as $h) {
        $hp = (int)$h['proyecto_id'];
        $nHitos[$hp] = ($nHitos[$hp] ?? 0) + 1;
        if (!isset($proxHito[$hp]) && !in_array((string)$h['estado'], ['entregado', 'aprobado'], true)
            && (string)$h['fecha_objetivo'] >= $hoy) {
            $proxHito[$hp] = (string)$h['nombre'] . ' (' . pj_date_es($h['fecha_objetivo']) . ')';
        }
    }
} catch (Throwable $e) {}

$users = pj_users_options();
$rows = [];
foreach ($proyectos as $p) {
    $pid = (int)$p['id'];
    $rows[] = [
        (string)$p['nombre'],
        (string)($p['cliente_nombre'] ?: pj_client_name((int)$p['client_id'])),
        $users[(int)($p['responsable_user_id'] ?? 0)] ?? '—',
        pj_fases()[$p['fase']]['label'] ?? (string)$p['fase'],
        pj_saludes()[$p['salud']]['label'] ?? (string)$p['salud'],
        pj_date_es($p['fecha_inicio'] ?? null),
        pj_date_es($p['fecha_fin'] ?? null),
        number_format(pj_avance_proyecto($pdo, $pid), 0, ',', '.') . '%',
        (string)($nInis[$pid] ?? 0),
        (string)($nHitos[$pid] ?? 0),
        $proxHito[$pid] ?? '—',
    ];
}

pj_export_emit($fmt, 'roadmap_proyectos',
    ['Proyecto', 'Cliente', 'Responsable', 'Fase', 'Salud', 'Inicio', 'Fin',
     'Avance', 'Iniciativas', 'Hitos', 'Próximo hito'],
    $rows,
    ['title'       => 'Roadmap de proyectos · ' . $periodo,
     'filters'     => $filtrosTxt ? implode(' · ', $filtrosTxt) . ' · ' . $periodo : 'Sin filtros (' . $periodo . ')',
     'orientation' => 'landscape']);
return;
