<?php
/** NEX Obras · gob_rrhh · Export de fichajes (CSV/XLS/PDF) respetando filtros. */
require_once __DIR__ . '/_guard.php';
$__guard = gob_rrhh_action_bootstrap(__FILE__, ['gobh_fichajes.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobh_ensure_schema($pdo);

$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');

$where = '1=1'; $params = [];
$trab = (int)($_POST['trab'] ?? $_GET['trab'] ?? 0);
if ($trab > 0) { $where .= ' AND f.trabajador_id = ?'; $params[] = $trab; }
$obra = (int)($_POST['obra'] ?? $_GET['obra'] ?? 0);
if ($obra > 0) { $where .= ' AND f.obra_id = ?'; $params[] = $obra; }
$tipo = (string)($_POST['tipo'] ?? $_GET['tipo'] ?? '');
if ($tipo !== '') { $where .= ' AND f.tipo = ?'; $params[] = $tipo; }
$desde = (string)($_POST['desde'] ?? $_GET['desde'] ?? '');
if ($desde !== '') { $where .= ' AND date(f.fecha) >= date(?)'; $params[] = $desde; }
$hasta = (string)($_POST['hasta'] ?? $_GET['hasta'] ?? '');
if ($hasta !== '') { $where .= ' AND date(f.fecha) <= date(?)'; $params[] = $hasta; }
// Verificación por geolocalización (mismo criterio que la vista)
$radioM = gobh_radio_fichaje_m();
$geo = (string)($_POST['geo'] ?? $_GET['geo'] ?? '');
if ($geo === 'fuera')       { $where .= ' AND f.dist_obra_m IS NOT NULL AND f.dist_obra_m > ?'; $params[] = $radioM; }
elseif ($geo === 'dentro')  { $where .= ' AND f.dist_obra_m IS NOT NULL AND f.dist_obra_m <= ?'; $params[] = $radioM; }
$obrasGeo = gobh_obras_geo_map($pdo);

$st = $pdo->prepare("SELECT f.*, t.nombre AS trab_nombre, t.coste_hora
                       FROM gob_fichajes f
                       LEFT JOIN gob_trabajadores t ON t.id = f.trabajador_id
                      WHERE $where ORDER BY date(f.fecha) DESC, f.id DESC");
$st->execute($params);
$rows = array_map(function ($r) use ($pdo, $obrasGeo, $radioM) {
    $g = gobh_fichaje_geo_estado($r, $obrasGeo, $radioM);
    $ubic = ['dentro' => 'En obra', 'fuera' => 'FUERA de radio', 'sin_ref' => 'Sin referencia', 'sin_geo' => ''][$g['estado']] ?? '';
    if ($g['dist'] !== null) $ubic .= ' (' . number_format((float)$g['dist'], 0, ',', '.') . ' m)';
    $costeHora = gobh_coste_hora_trabajador($pdo, (int)$r['trabajador_id'], (float)($r['coste_hora'] ?? 0));
    return [
        gob_date_es($r['fecha']),
        $r['trab_nombre'] ?? '',
        gob_obra_label((int)$r['obra_id']) ?: ($r['obra_id'] ? '#' . $r['obra_id'] : ''), // degrada a '' sin Obras
        gobh_tipos_fichaje()[$r['tipo']]['label'] ?? $r['tipo'],
        number_format((float)$r['horas'], 2, ',', '.'),
        number_format((float)($r['horas_extra'] ?? 0), 2, ',', '.'),
        number_format((float)($r['horas_nocturnas'] ?? 0), 2, ',', '.'),
        number_format((float)$r['horas'] * $costeHora, 2, ',', '.') . ' €',
        $ubic,
        $r['origen'] === 'parte' ? 'Parte' : 'Manual',
    ];
}, $st->fetchAll());

gob_export_emit($fmt, 'fichajes', ['Fecha', 'Trabajador', 'Obra', 'Tipo', 'Horas', 'Extra', 'Nocturnas', 'Coste imputado', 'Ubicación', 'Origen'], $rows, ['title' => 'Fichajes de horas']);
return;
