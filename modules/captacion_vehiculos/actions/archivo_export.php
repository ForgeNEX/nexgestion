<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · archivo_export — exporta el archivo de captaciones.
 *
 * POST desde el menú Exportar de capt_archivo: periodo (cv_export_period,
 * aplicado sobre archivado_en), los MISMOS filtros del listado (q, com, plat,
 * tipo, ep, da, dh, marca, prov, am) que viajan como hidden y una selección
 * opcional de columnas (`cols[]`; sin ella se exportan todas).
 *
 * CSV / XLSX con cv_export_emit y PDF con cv_pdf_shell (vía cv_export_emit).
 * Emite su propio body y hace `return;` (no-array), como exige el contrato.
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_archivo.ver'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';
require_once __DIR__ . '/../includes/export.php';

$pdo = $GLOBALS['pdo'];

// ── Periodo (sobre la fecha de archivado) + filtros del listado ──────────────
[$pFrom, $pTo, $pDesc] = cv_export_period($_POST);
$where = 'c.deleted_at IS NULL AND c.archivado_en IS NOT NULL';
$params = []; $filtrosTxt = [$pDesc];
if ($pFrom !== null) { $where .= ' AND c.archivado_en >= ?'; $params[] = $pFrom . ' 00:00:00'; }
if ($pTo   !== null) { $where .= ' AND c.archivado_en <= ?'; $params[] = $pTo . ' 23:59:59'; }

$q = trim((string)($_POST['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (c.matricula LIKE ? OR c.prop_tel1 LIKE ? OR c.prop_tel2 LIKE ? OR c.prop_nombre LIKE ?
                     OR c.marca LIKE ? OR c.modelo LIKE ?)';
    $like = "%$q%";
    array_push($params, $like, $like, $like, $like, $like, $like);
    $filtrosTxt[] = 'Búsqueda «' . $q . '»';
}
$com = trim((string)($_POST['com'] ?? ''));
if ($com !== '' && ctype_digit($com)) {
    $where .= ' AND c.comercial_id = ?'; $params[] = (int)$com;
    $filtrosTxt[] = 'Comercial: ' . cv_user_name((int)$com);
}
$plat = trim((string)($_POST['plat'] ?? ''));
if ($plat !== '') {
    $where .= ' AND c.plataforma = ?'; $params[] = $plat;
    $filtrosTxt[] = 'Plataforma: ' . cv_opt_label('plataforma', $plat);
}
$tipo = trim((string)($_POST['tipo'] ?? ''));
if ($tipo === 'auto' || $tipo === 'manual') {
    $where .= ' AND c.archivado_tipo = ?'; $params[] = $tipo;
    $filtrosTxt[] = 'Archivado ' . ($tipo === 'auto' ? 'automático' : 'manual');
}
$ep = trim((string)($_POST['ep'] ?? ''));
if ($ep !== '') {
    $where .= ' AND c.estado_previo = ?'; $params[] = $ep;
    $filtrosTxt[] = 'Estado previo: ' . cv_opt_label('estado', $ep);
}
$da = trim((string)($_POST['da'] ?? ''));
if ($da !== '') {
    $where .= ' AND c.archivado_en >= ?'; $params[] = $da . ' 00:00:00';
    $filtrosTxt[] = 'Archivada desde ' . cv_date_es($da);
}
$dh = trim((string)($_POST['dh'] ?? ''));
if ($dh !== '') {
    $where .= ' AND c.archivado_en <= ?'; $params[] = $dh . ' 23:59:59';
    $filtrosTxt[] = 'Archivada hasta ' . cv_date_es($dh);
}
$marca = trim((string)($_POST['marca'] ?? ''));
if ($marca !== '') { $where .= ' AND c.marca = ?'; $params[] = $marca; $filtrosTxt[] = 'Marca: ' . $marca; }
$prov = trim((string)($_POST['prov'] ?? ''));
if ($prov !== '') { $where .= ' AND c.provincia = ?'; $params[] = $prov; $filtrosTxt[] = 'Provincia: ' . $prov; }
$am = trim((string)($_POST['am'] ?? ''));
if (preg_match('/^\d{4}-\d{2}$/', $am)) {
    $where .= ' AND ' . cv_sql_month_expr($pdo, 'c.archivado_en') . ' = ?'; $params[] = $am;
    $filtrosTxt[] = 'Archivada en ' . date('m/Y', strtotime($am . '-01'));
}

// ── Datos ───────────────────────────────────────────────────────────────────
$diasExpr = cv_sql_datediff($pdo, 'c.archivado_en', 'c.created_at');
$st = $pdo->prepare("SELECT c.*, $diasExpr AS dias_activa
                       FROM cv_captaciones c
                      WHERE $where ORDER BY c.archivado_en DESC, c.id DESC");
$st->execute($params);
$filas = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

// ── Selección de columnas (clave => [etiqueta, callable]) ────────────────────
$columnas = [
    'matricula'   => ['Matrícula',         fn(array $r) => (string)($r['matricula'] ?? '')],
    'marca'       => ['Marca',             fn(array $r) => (string)($r['marca'] ?? '')],
    'modelo'      => ['Modelo',            fn(array $r) => (string)($r['modelo'] ?? '')],
    'version'     => ['Versión',           fn(array $r) => (string)($r['version'] ?? '')],
    'anio'        => ['Año',               fn(array $r) => $r['anio'] ? (string)(int)$r['anio'] : ''],
    'km'          => ['Km',                fn(array $r) => $r['km'] === null || $r['km'] === '' ? '' : cv_km($r['km'])],
    'pedido'      => ['Precio pedido',     fn(array $r) => ($r['precio_pedido'] === null || $r['precio_pedido'] === '') ? '' : cv_money($r['precio_pedido'])],
    'acordado'    => ['Precio acordado',   fn(array $r) => ($r['precio_final'] === null || $r['precio_final'] === '') ? '' : cv_money($r['precio_final'])],
    'plataforma'  => ['Plataforma',        fn(array $r) => cv_opt_label('plataforma', (string)($r['plataforma'] ?? ''), '')],
    'comercial'   => ['Comercial',         fn(array $r) => (string)($r['comercial_nombre'] ?? '')],
    'propietario' => ['Propietario',       fn(array $r) => (string)($r['prop_nombre'] ?? '')],
    'telefono'    => ['Teléfono',          fn(array $r) => (string)($r['prop_tel1'] ?? '')],
    'provincia'   => ['Provincia',         fn(array $r) => (string)($r['provincia'] ?? '')],
    'poblacion'   => ['Población',         fn(array $r) => (string)($r['poblacion'] ?? '')],
    'previo'      => ['Estado previo',     fn(array $r) => cv_opt_label('estado', (string)($r['estado_previo'] ?? ''), '')],
    'captada'     => ['Fecha de captación', fn(array $r) => cv_date_es($r['created_at'])],
    'archivada'   => ['Fecha de archivado', fn(array $r) => cv_datetime_es($r['archivado_en'])],
    'tipo'        => ['Tipo de archivado', fn(array $r) => (string)($r['archivado_tipo'] ?? '') === 'auto' ? 'Automático por inactividad' : 'Manual'],
    'motivo'      => ['Motivo del archivado', fn(array $r) => (string)($r['archivado_motivo'] ?? '')],
    'dias'        => ['Días activa',       fn(array $r) => (string)max(0, (int)($r['dias_activa'] ?? 0))],
    'contacto'    => ['Último contacto',   fn(array $r) => cv_date_es($r['ultimo_contacto_at'])],
    'modificada'  => ['Última modificación', fn(array $r) => cv_datetime_es($r['updated_at'])],
];

$sel = [];
foreach ((array)($_POST['cols'] ?? []) as $k) {
    $k = (string)$k;
    if (isset($columnas[$k])) $sel[] = $k;
}
if (!$sel) $sel = array_keys($columnas);
else $filtrosTxt[] = 'Columnas: ' . count($sel);

$header = [];
foreach ($sel as $k) $header[] = $columnas[$k][0];
$rows = [];
foreach ($filas as $f) {
    $fila = [];
    foreach ($sel as $k) $fila[] = (string)$columnas[$k][1]($f);
    $rows[] = $fila;
}

$format = in_array((string)($_POST['format'] ?? 'csv'), ['csv', 'xls', 'pdf'], true) ? (string)$_POST['format'] : 'csv';
cv_export_emit($format, 'captaciones_archivadas_' . cv_now('Ymd_His'), $header, $rows, [
    'title'       => 'Captaciones archivadas (' . count($rows) . ')',
    'filters'     => implode(' · ', $filtrosTxt),
    'orientation' => 'landscape',
]);
return;
