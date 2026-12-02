<?php
/**
 * PROYECTOS · actions/cron_export.php — export del plan del cronograma con los
 * MISMOS filtros de la vista (responsable/estado/prioridad/iniciativa/rango).
 * Columnas: iniciativa, lista, tarea (subtareas indentadas), asignado, estado,
 * prioridad, fechas, horas estimadas/reales, % avance y dependencias.
 * Emite CSV/XLS/PDF con pj_export_emit / pj_pdf_shell y return.
 */

require_once __DIR__ . '/_guard.php';
$__g = proyectos_action_bootstrap(__FILE__, ['proyectos_cronograma.ver'], ['POST', 'GET']);
if (!$__g['ok']) {
    return ['ok' => false, 'msg' => (string)($__g['error'] ?? 'Acceso denegado.'), 'type' => 'error'];
}

require_once __DIR__ . '/../includes/export.php';

$pdo = $GLOBALS['pdo'];
$src = array_merge($_GET, $_POST); // los hidden del menú viajan por POST; los filtros por GET o hidden

$pid = (int)($src['pid'] ?? 0);
$proyecto = $pid > 0 ? pj_fetch('pj_proyectos', $pid) : null;
if (!$proyecto) {
    return ['ok' => false, 'msg' => 'Proyecto no válido para exportar.', 'type' => 'error'];
}

$fmt = (string)($src['format'] ?? 'csv');
[$desde, $hasta, $periodo] = pj_export_period($src);

// ── Filtros idénticos a la vista ─────────────────────────────────────────────
$where = 't.proyecto_id = ?';
$params = [$pid];
$filtrosTxt = [];
$resp = (int)($src['resp'] ?? 0);
if ($resp > 0) { $where .= ' AND t.asignado_user_id = ?'; $params[] = $resp; $filtrosTxt[] = 'Responsable: ' . (pj_users_options()[$resp] ?? ('#' . $resp)); }
$est = (string)($src['est'] ?? '');
if (isset(pj_estados_tarea()[$est])) { $where .= ' AND t.estado = ?'; $params[] = $est; $filtrosTxt[] = 'Estado: ' . pj_estados_tarea()[$est]['label']; }
$pri = (string)($src['pri'] ?? '');
if (isset(pj_prioridades()[$pri])) { $where .= ' AND t.prioridad = ?'; $params[] = $pri; $filtrosTxt[] = 'Prioridad: ' . pj_prioridades()[$pri]['label']; }
$ini = (int)($src['ini'] ?? 0);
if ($ini > 0) { $where .= ' AND t.iniciativa_id = ?'; $params[] = $ini; }
$fDesde = (string)($src['desde'] ?? '');
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fDesde)) { $where .= ' AND t.fecha_limite >= ?'; $params[] = $fDesde; $filtrosTxt[] = 'Desde ' . pj_date_es($fDesde); }
$fHasta = (string)($src['hasta'] ?? '');
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fHasta)) { $where .= ' AND t.fecha_limite <= ?'; $params[] = $fHasta; $filtrosTxt[] = 'Hasta ' . pj_date_es($fHasta); }
$q = trim((string)($src['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (t.titulo LIKE ? OR t.descripcion LIKE ?)';
    $like = '%' . $q . '%'; // sin ESCAPE: %/_ del usuario actúan como comodín (búsqueda laxa, portable SQLite/MySQL)
    $params[] = $like; $params[] = $like;
    $filtrosTxt[] = 'Búsqueda: «' . $q . '»';
}
if ($desde !== null) { $where .= ' AND t.fecha_limite >= ?'; $params[] = $desde; }
if ($hasta !== null) { $where .= ' AND t.fecha_limite <= ?'; $params[] = $hasta; }

$iniNombres = [];
try {
    $st = $pdo->prepare('SELECT id, nombre FROM pj_iniciativas WHERE proyecto_id = ?');
    $st->execute([$pid]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { $iniNombres[(int)$r['id']] = (string)$r['nombre']; }
} catch (Throwable $e) {}
if ($ini > 0) { $filtrosTxt[] = 'Iniciativa: ' . ($iniNombres[$ini] ?? ('#' . $ini)); }

$listaNombres = [];
try {
    $st = $pdo->prepare('SELECT id, nombre FROM pj_listas WHERE proyecto_id = ?');
    $st->execute([$pid]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { $listaNombres[(int)$r['id']] = (string)$r['nombre']; }
} catch (Throwable $e) {}

// Dependencias: id → títulos de sus predecesoras
$depTit = [];
try {
    $st = $pdo->prepare('SELECT d.tarea_id, p.titulo FROM pj_dependencias d JOIN pj_tareas p ON p.id = d.depende_de_id WHERE d.proyecto_id = ?');
    $st->execute([$pid]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { $depTit[(int)$r['tarea_id']][] = (string)$r['titulo']; }
} catch (Throwable $e) {}

$st = $pdo->prepare("SELECT t.* FROM pj_tareas t WHERE $where
                     ORDER BY t.iniciativa_id, t.lista_id, COALESCE(t.parent_id, t.id), t.parent_id IS NOT NULL, t.orden, t.id");
$st->execute($params);
$tareas = $st->fetchAll(PDO::FETCH_ASSOC);

$users = pj_users_options();
$rows = [];
foreach ($tareas as $t) {
    $esSub = !empty($t['parent_id']);
    $rows[] = [
        $iniNombres[(int)($t['iniciativa_id'] ?? 0)] ?? '—',
        $listaNombres[(int)($t['lista_id'] ?? 0)] ?? '—',
        ($esSub ? '   └ ' : '') . (string)$t['titulo'],
        $users[(int)($t['asignado_user_id'] ?? 0)] ?? '—',
        pj_estados_tarea()[$t['estado']]['label'] ?? (string)$t['estado'],
        pj_prioridades()[$t['prioridad']]['label'] ?? (string)$t['prioridad'],
        pj_date_es($t['fecha_inicio'] ?? null),
        pj_date_es($t['fecha_limite'] ?? null),
        $t['horas_estimadas'] !== null ? number_format((float)$t['horas_estimadas'], 1, ',', '.') : '—',
        number_format((float)$t['horas_reales'], 1, ',', '.'),
        (int)$t['avance'] . '%',
        !empty($depTit[(int)$t['id']]) ? implode(' · ', $depTit[(int)$t['id']]) : '—',
    ];
}

pj_export_emit($fmt, 'cronograma_' . preg_replace('/[^a-z0-9]+/i', '_', (string)$proyecto['nombre']),
    ['Iniciativa', 'Lista', 'Tarea', 'Asignado', 'Estado', 'Prioridad', 'Inicio', 'Fecha límite',
     'Horas est.', 'Horas reales', 'Avance', 'Depende de'],
    $rows,
    ['title'       => 'Cronograma · ' . (string)$proyecto['nombre'] . ' · ' . $periodo,
     'filters'     => $filtrosTxt ? implode(' · ', $filtrosTxt) : 'Sin filtros (' . $periodo . ')',
     'orientation' => 'landscape']);
return;
