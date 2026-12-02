<?php
/** Export XLSX del Dashboard gerencial (GET tabla=cliente|tecnico|actividad|obra|mes + parámetros de periodo). */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_dashboard.ver'], ['GET']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once __DIR__ . '/../includes/tec_rentabilidad.php';
require_once __DIR__ . '/../includes/export.php';

try {
    $per = tec_rent_periodo($_GET);
    $d1 = $per['desde'];
    $d2 = $per['hasta'];
    $eur = static fn($c) => round(((int) $c) / 100, 2);
    $pct = static fn($p) => $p === null ? '' : $p;
    $tabla = (string) ($_GET['tabla'] ?? 'cliente');
    $header = [];
    $rows = [];
    switch ($tabla) {
        case 'tecnico':
            $header = ['Técnico', 'Producción (€)', 'Fibra (€)', 'Reformas (€)', 'Puntos', 'Mano de obra (€)', 'Fuente mano de obra', 'Combustible (€)', 'Renting (€)', 'Gastos (€)', 'Material empresa (€)', 'Partidas reformas (€)', 'Coste total (€)', 'Margen (€)', 'Margen %'];
            foreach (tec_rent_por_tecnico($pdo, $d1, $d2) as $r) {
                $rows[] = [$r['nombre'], $eur($r['produccion']), $eur($r['fibra']), $eur($r['reformas']), $r['puntos'], $eur($r['mano_obra']), $r['mano_obra_fuente'], $eur($r['combustible']), $eur($r['renting']), $eur($r['gastos']), $eur($r['material']), $eur($r['partidas']), $eur($r['coste']), $eur($r['margen']), $pct($r['pct'])];
            }
            break;
        case 'actividad':
            $header = ['Línea', 'Código', 'Actividad', 'Nº', 'Importe (€)', 'Importe medio (€)', 'Puntos', 'Coste directo (€)'];
            foreach (tec_rent_por_actividad($pdo, $d1, $d2) as $r) {
                $rows[] = [$r['linea'] === 'fibra' ? 'Fibra' : 'Reformas', $r['codigo'], $r['descripcion'], $r['n'], $eur($r['importe']), $eur($r['medio']), $r['puntos'], $eur($r['coste'])];
            }
            break;
        case 'obra':
            $header = ['Obra', 'Nombre', 'Cliente', 'Estado', 'Presupuestado (€)', 'Certificado periodo (€)', 'Coste periodo (€)', 'Margen periodo (€)', 'Margen %', 'Certificado acumulado (€)', 'Coste real acumulado (€)', 'Desviación %', 'Estado desviación'];
            foreach (tec_rent_por_obra($pdo, $d1, $d2) as $r) {
                $rows[] = [$r['numero'], $r['nombre'], $r['cliente'], $r['estado'], $eur($r['presupuestado']), $eur($r['certificado']), $eur($r['coste']), $eur($r['margen']), $pct($r['pct']), $eur($r['certificado_acum']), $eur($r['coste_acum']), $r['desviacion_pct'], $r['desviacion_estado']];
            }
            break;
        case 'mes':
            $header = ['Mes', 'Ingresos (€)', 'Fibra (€)', 'Reformas (€)', 'Obras (€)', 'Costes (€)', 'Margen (€)', 'Margen %'];
            foreach (tec_rent_por_mes($pdo, substr($d2, 0, 7), 12) as $r) {
                $rows[] = [$r['mes'], $eur($r['ingresos']), $eur($r['fibra']), $eur($r['reformas']), $eur($r['obras']), $eur($r['costes']), $eur($r['margen']), $pct($r['pct'])];
            }
            break;
        default:
            $tabla = 'cliente';
            $header = ['Cliente / operadora', 'Tipo', 'Facturación (€)', 'Costes (€)', 'Margen (€)', 'Margen %'];
            $tipos = ['operadora' => 'Operadora', 'obras' => 'Reformas-obras (total)', 'obra_cliente' => 'Cliente de obra', 'sin_imputar' => 'Sin imputar'];
            foreach (tec_rent_por_cliente($pdo, $d1, $d2) as $r) {
                $rows[] = [($r['nivel'] ? '   ' : '') . $r['nombre'], $tipos[$r['tipo']] ?? $r['tipo'], $eur($r['facturacion']), $eur($r['costes']), $eur($r['margen']), $pct($r['pct'])];
            }
    }
    $titulos = ['cliente' => 'Por cliente', 'tecnico' => 'Por técnico', 'actividad' => 'Por actividad', 'obra' => 'Por obra', 'mes' => 'Por mes'];
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    hue_export_emit('xlsx', 'rentabilidad_' . $tabla . '_' . $d1 . '_' . $d2, $header, $rows, ['title' => $titulos[$tabla] ?? 'Rentabilidad']);
    exit;
} catch (Throwable $e) {
    error_log('[huerta_erp] dashboard_export: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo generar el Excel.'];
}
