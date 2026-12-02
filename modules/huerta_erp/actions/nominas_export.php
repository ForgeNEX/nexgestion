<?php
/**
 * Nóminas · Exportación XLSX (GET). modo = matriz (trabajadores × meses del año con coste empresa, subtotales
 * por línea y total) | detalle (una fila por nómina con todos los importes). anio=YYYY, linea=fibra|reformas|ambas|oficina,
 * format = xlsx (defecto) | csv | pdf.
 */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['hue_nominas.ver', 'hue_nominas.gestionar'], ['GET']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/hue_admin.php';
require_once dirname(__DIR__) . '/includes/export.php';
if (!$pdo instanceof PDO || !hue_admin_schema_ready($pdo)) {
    return hue_admin_err('El esquema de Administración no está instalado.');
}

$anio = (int) ($_GET['anio'] ?? substr(tec_today(), 0, 4));
if ($anio < 2000 || $anio > 2100) {
    $anio = (int) substr(tec_today(), 0, 4);
}
$linea = (string) ($_GET['linea'] ?? '');
if (!isset(hue_admin_lineas()[$linea])) {
    $linea = '';
}
$modo = ($_GET['modo'] ?? 'matriz') === 'detalle' ? 'detalle' : 'matriz';
$fmt = (string) ($_GET['format'] ?? 'xlsx');
if (!in_array($fmt, ['xlsx', 'csv', 'pdf'], true)) {
    $fmt = 'xlsx';
}
$trab = hue_admin_trabajadores($pdo);
$lineas = hue_admin_lineas();
$eur = static fn(int $c): string => number_format($c / 100, 2, ',', '');
$sufijo = $anio . ($linea !== '' ? '_' . $linea : '');

if ($modo === 'detalle') {
    $st = $pdo->prepare('SELECT * FROM hue_nominas WHERE periodo >= :d1 AND periodo <= :h1 ORDER BY periodo, trabajador_id, tipo');
    $st->execute([':d1' => $anio . '-01', ':h1' => $anio . '-12']);
    $rows = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $n) {
        $t = $trab[(int) $n['trabajador_id']] ?? null;
        $lt = $t['linea'] ?? 'oficina';
        if ($linea !== '' && $lt !== $linea) {
            continue;
        }
        $rows[] = [(string) $n['periodo'], $t['nombre'] ?? ('#' . $n['trabajador_id']), $t['dni'] ?? '', $lineas[$lt]['label'] ?? $lt,
            hue_admin_tipos_nomina()[$n['tipo']]['label'] ?? $n['tipo'], $eur((int) $n['bruto_cents']), $eur((int) $n['ss_trabajador_cents']),
            $eur((int) $n['irpf_cents']), $eur((int) $n['neto_cents']), $eur((int) $n['ss_empresa_cents']), $eur((int) $n['otros_costes_cents']),
            $eur((int) $n['coste_empresa_cents']), number_format((float) $n['horas_extra'], 2, ',', ''), $eur((int) $n['horas_extra_cents']),
            $eur((int) $n['dietas_cents']), $n['origen'] === 'importacion' ? 'Importación' : 'Manual', $n['pdf_ruta'] ? 'Sí' : 'No'];
    }
    hue_export_emit($fmt, 'nominas_detalle_' . $sufijo, ['Periodo', 'Trabajador', 'DNI/NIE', 'Línea', 'Tipo', 'Bruto', 'SS trabajador', 'IRPF', 'Neto',
        'SS empresa', 'Otros costes', 'Coste empresa', 'Horas extra', 'Importe horas extra', 'Dietas', 'Origen', 'PDF'], $rows, ['title' => 'Nóminas ' . $anio]);
    exit;
}

// Matriz trabajadores × meses (coste empresa)
$meses = hue_admin_meses($anio . '-01', $anio . '-12');
$coste = hue_nominas_coste($pdo, $anio . '-01', $anio . '-12');
$cab = array_merge(['Línea', 'Trabajador', 'DNI/NIE'], array_map(static fn($m) => hue_admin_mes_label($m), $meses), ['Total año']);
$rows = [];
$totMes = [];
foreach ($lineas as $lk => $lv) {
    if ($linea !== '' && $lk !== $linea) {
        continue;
    }
    $subMes = [];
    $hay = false;
    foreach ($trab as $t) {
        if ($t['linea'] !== $lk || (!isset($coste[$t['id']]) && $t['estado'] !== 'activo')) {
            continue;
        }
        $hay = true;
        $fila = [$lv['label'], $t['nombre'], $t['dni']];
        $tot = 0;
        foreach ($meses as $m) {
            $c = (int) ($coste[$t['id']][$m] ?? 0);
            $fila[] = $c ? $eur($c) : '';
            $tot += $c;
            $subMes[$m] = ($subMes[$m] ?? 0) + $c;
        }
        $fila[] = $eur($tot);
        $rows[] = $fila;
    }
    if ($hay) {
        $fila = [$lv['label'], 'Subtotal ' . $lv['label'], ''];
        foreach ($meses as $m) {
            $fila[] = $eur((int) ($subMes[$m] ?? 0));
            $totMes[$m] = ($totMes[$m] ?? 0) + (int) ($subMes[$m] ?? 0);
        }
        $fila[] = $eur(array_sum($subMes));
        $rows[] = $fila;
    }
}
$fila = ['', 'TOTAL COSTE EMPRESA', ''];
foreach ($meses as $m) {
    $fila[] = $eur((int) ($totMes[$m] ?? 0));
}
$fila[] = $eur(array_sum($totMes));
$rows[] = $fila;
hue_export_emit($fmt, 'nominas_coste_' . $sufijo, $cab, $rows, ['title' => 'Coste empresa ' . $anio, 'orientation' => 'landscape']);
exit;
