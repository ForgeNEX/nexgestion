<?php
/**
 * ia_mercado_export · Exporta las zonas de mercado (go_mercado, fuente externa
 * SIMULADA en demo) con los filtros región/demanda a CSV/Excel/PDF.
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

$fmt = (string)($_POST['format'] ?? $_GET['format'] ?? 'csv');
$demandas = go_demandas_mercado();

$where = '1=1'; $params = []; $filtros = [];
$reg = trim((string)($_POST['reg'] ?? $_GET['reg'] ?? ''));
if ($reg !== '') { $where .= ' AND region = ?'; $params[] = $reg; $filtros[] = 'Región: ' . $reg; }
$dem = (string)($_POST['dem'] ?? $_GET['dem'] ?? '');
if (isset($demandas[$dem])) { $where .= ' AND demanda = ?'; $params[] = $dem; $filtros[] = 'Demanda: ' . $demandas[$dem]['label']; }

$st = $pdo->prepare("SELECT * FROM go_mercado WHERE $where ORDER BY region, precio_m2 DESC");
$st->execute($params);

$rows = [];
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $t = (float)$r['tendencia_pct'];
    $rows[] = [
        $r['region'],
        $r['zona'],
        number_format((float)$r['precio_m2'], 2, ',', '.'),
        ($t >= 0 ? '+' : '') . number_format($t, 1, ',', '.') . '%',
        $demandas[$r['demanda']]['label'] ?? $r['demanda'],
        go_date_es($r['fecha']),
    ];
}

go_export_emit($fmt, 'mercado_zonas_' . date('Ymd'),
    ['Región', 'Zona', 'Precio €/m²', 'Tendencia anual', 'Demanda', 'Dato a fecha'],
    $rows,
    ['title'   => 'Datos de mercado por zona (fuente externa simulada en demo)',
     'filters' => $filtros ? implode(' · ', $filtros) : 'Todas las zonas']);
return;
