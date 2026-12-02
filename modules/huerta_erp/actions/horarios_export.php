<?php
/** Exporta a XLSX el cuadrante (planificado vs. fichador) del periodo mostrado. GET. */
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_horarios.ver', 'tec_horarios.gestionar'], ['GET']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_tecnicos.php';
require_once dirname(__DIR__) . '/includes/export.php';

$modo = (string) ($_GET['modo'] ?? 'semana') === 'mes' ? 'mes' : 'semana';
[$desde, $hasta] = tec_horarios_rango($modo, (string) ($_GET['fecha'] ?? ''));
$linea = in_array((string) ($_GET['linea'] ?? ''), ['fibra', 'reformas'], true) ? (string) $_GET['linea'] : '';
$tecs = tec_tec_filtrar(tec_tecnicos($pdo, true), $linea, (int) ($_GET['zona_id'] ?? 0));
$C = tec_cuadrante($pdo, $tecs, $desde, $hasta);
$tipos = tec_turno_tipos();
$head = ['Técnico', 'Código', 'Fecha', 'Día', 'Turno', 'Inicio', 'Fin', 'Horas planificadas', 'Horas fichadas', 'Extra (h)', 'Retraso (min)', 'Ausencia fichador', 'Incidencia', 'Notas'];
$rows = [];
foreach ($tecs as $tid => $t) {
    foreach ($C['dias'] as $d) {
        $c = $C['celdas'][$tid][$d];
        $tu = $c['turno'];
        $rows[] = [
            tec_tecnico_nombre($t), (string) $t['codigo'], tec_fecha_humana($d), tec_dia_semana($d),
            $tu ? ($tipos[$tu['tipo']]['label'] ?? $tu['tipo']) : '', $tu ? (string) $tu['hora_inicio'] : '', $tu ? (string) $tu['hora_fin'] : '',
            $c['plan'] > 0 ? number_format($c['plan'] / 60, 2, ',', '') : '', $c['real'] !== null ? number_format($c['real'] / 60, 2, ',', '') : '',
            $c['extra'] > 0 ? number_format($c['extra'] / 60, 2, ',', '') : '', $c['tarde'] > 0 ? (string) $c['tarde'] : '',
            $c['ausencia'] ? tec_tec_ausencia_label($c['ausencia']['tipo']) : '', $c['disc'] ? $c['disc']['label'] : '', $tu ? (string) ($tu['notas'] ?? '') : '',
        ];
    }
}
hue_export_emit('xlsx', 'cuadrante_' . $desde . '_' . $hasta, $head, $rows, ['title' => 'Cuadrante']);
exit;
