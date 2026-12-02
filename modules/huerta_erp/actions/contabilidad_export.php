<?php
/**
 * Contabilidad · exporta a Excel (XLSX real) la cuenta de resultados del año
 * (?anio=AAAA) o, con ?hoja=gastos, el libro de gastos generales del año.
 */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['hue_contabilidad.ver'], ['GET']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) {
    return ['ok' => false, 'error' => 'Base de datos no disponible.'];
}
require_once dirname(__DIR__) . '/includes/hue_contabilidad.php';
require_once dirname(__DIR__) . '/includes/export.php';

$anio = (int) ($_GET['anio'] ?? 0);
$actual = (int) substr(tec_today(), 0, 4);
if ($anio < 2000 || $anio > $actual + 1) {
    $anio = $actual;
}
$eur = static fn(int $c): float => round($c / 100, 2);

if (($_GET['hoja'] ?? '') === 'gastos') {
    $cats = hue_gg_categorias();
    $filas = [];
    try {
        $st = $pdo->prepare('SELECT * FROM hue_gastos_generales WHERE fecha BETWEEN ? AND ? ORDER BY fecha, id');
        $st->execute([$anio . '-01-01', $anio . '-12-31']);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $filas[] = [tec_fecha_humana((string) $r['fecha']), $cats[$r['categoria']] ?? $r['categoria'], (string) ($r['proveedor'] ?? ''), (string) $r['concepto'],
                (string) ($r['num_factura'] ?? ''), $eur((int) $r['base_cents']), (float) $r['iva_pct'], $eur((int) $r['iva_cents']), $eur((int) $r['total_cents']),
                (int) $r['pagado'] ? 'Sí' : 'No', $r['fecha_pago'] ? tec_fecha_humana((string) $r['fecha_pago']) : ''];
        }
    } catch (Throwable $e) {
        $filas = [];
    }
    hue_export_emit('xlsx', 'gastos_generales_' . $anio, ['Fecha', 'Categoría', 'Proveedor', 'Concepto', 'Nº factura', 'Base €', 'IVA %', 'IVA €', 'Total €', 'Pagado', 'Fecha pago'], $filas,
        ['title' => 'Gastos generales ' . $anio]);
    exit;
}

$c = hue_conta_anual($pdo, $anio);
$mn = hue_conta_meses_nombre();
$cab = ['Concepto', 'Grupo'];
foreach ($c['meses'] as $i => $m) {
    $cab[] = $mn[$i + 1] . ' ' . $anio;
}
$cab[] = 'Total ' . $anio;
$filas = [];
$linea = static function (string $label, string $grupo, array $porMes, int $total) use ($c, $eur): array {
    $f = [$label, $grupo];
    foreach ($c['meses'] as $m) {
        $f[] = $eur((int) ($porMes[$m] ?? 0));
    }
    $f[] = $eur($total);
    return $f;
};
$filas[] = array_merge(['INGRESOS', ''], array_fill(0, 13, ''));
foreach ($c['ingresos'] as $l) {
    $filas[] = $linea($l['label'], $l['grupo'], $l['m'], $l['total']);
}
$filas[] = $linea('Total ingresos', '', $c['tot_ingresos'], $c['total_ingresos']);
$filas[] = array_merge(['GASTOS', ''], array_fill(0, 13, ''));
foreach ($c['gastos'] as $l) {
    $filas[] = $linea($l['label'], $l['grupo'], $l['m'], $l['total']);
}
$filas[] = $linea('Total gastos', '', $c['tot_gastos'], $c['total_gastos']);
$filas[] = $linea('RESULTADO', '', $c['resultado'], $c['total_resultado']);
$fm = ['Margen %', ''];
foreach ($c['meses'] as $m) {
    $fm[] = $c['margen'][$m] === null ? '' : $c['margen'][$m];
}
$fm[] = $c['total_margen'] === null ? '' : $c['total_margen'];
$filas[] = $fm;

hue_export_emit('xlsx', 'cuenta_resultados_' . $anio, $cab, $filas, ['title' => 'Resultados ' . $anio]);
exit;
