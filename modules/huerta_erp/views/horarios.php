<?php
/**
 * Horarios y guardias (tec_horarios): cuadrante semanal/mensual técnicos × días con el
 * turno planificado, superpuesto a lo REAL del fichador del core (minutos trabajados/extra,
 * estado de hoy y ausencias), discrepancias, resumen de horas/coste y guardias de fin de semana.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/tec_ui.php';
require_once __DIR__ . '/../includes/tec_tecnicos.php';

$pdo = ($pdo ?? null) instanceof PDO ? $pdo : $GLOBALS['pdo'];
if (tec_guard_schema($pdo)) {
    return;
}

$puede = tec_puede('tec_horarios.gestionar');
$hoy = tec_today();
$modo = (string) ($_GET['modo'] ?? 'semana') === 'mes' ? 'mes' : 'semana';
$fecha = tec_date((string) ($_GET['fecha'] ?? '')) ?: $hoy;
$linea = in_array((string) ($_GET['linea'] ?? ''), ['fibra', 'reformas'], true) ? (string) $_GET['linea'] : '';
$zonaId = max(0, (int) ($_GET['zona_id'] ?? 0));
[$desde, $hasta] = tec_horarios_rango($modo, $fecha);
$zonas = tec_zonas($pdo, false);
$todos = tec_tecnicos($pdo, true);
$tecs = tec_tec_filtrar($todos, $linea, $zonaId);
$C = tec_cuadrante($pdo, $tecs, $desde, $hasta);
$tipos = tec_turno_tipos();
$cortos = ['manana' => 'M', 'tarde' => 'T', 'partido' => 'P', 'guardia_sab' => 'GS', 'guardia_dom' => 'GD', 'libre' => 'L', 'vacaciones' => 'V', 'baja' => 'B', 'festivo' => 'F'];

$d0 = new DateTimeImmutable($desde, tec_tz());
$prev = $modo === 'mes' ? $d0->modify('-1 month')->format('Y-m-d') : $d0->modify('-7 days')->format('Y-m-d');
$next = $modo === 'mes' ? $d0->modify('+1 month')->format('Y-m-d') : $d0->modify('+7 days')->format('Y-m-d');
$base = array_filter(['modo' => $modo, 'linea' => $linea, 'zona_id' => $zonaId ?: '']);
$meses = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
$tituloPeriodo = $modo === 'mes'
    ? ucfirst($meses[(int) $d0->format('n')]) . ' ' . $d0->format('Y')
    : 'Semana del ' . tec_fecha_humana($desde) . ' al ' . tec_fecha_humana($hasta);

$ico = static fn(string $n): string => str_replace('<svg ', '<svg width="16" height="16" ', tec_icon($n));
$acc = '';
if ($puede) {
    $acc .= '<button type="button" class="' . s(tec_btn('primary')) . '" data-tec-open="m-bloque">' . $ico('calendar') . ' Asignar en bloque</button>';
    if ($modo === 'semana') {
        $acc .= '<button type="button" class="' . s(tec_btn('secondary')) . '" data-tec-open="m-copiar">' . $ico('swap') . ' Copiar semana anterior</button>';
    }
}
$acc .= '<a href="' . s(tec_action_url('tec_horarios', 'horarios_export', array_merge($base, ['fecha' => $desde]))) . '" target="_blank" rel="noopener" hx-boost="false" class="' . s(tec_btn('secondary')) . '">' . $ico('download') . ' Exportar Excel</a>';

tec_shell_open('tec_horarios', 'Horarios y guardias', 'Cuadrante de turnos y guardias frente a lo fichado en el fichador del CRM: detecta turnos sin fichar, guardias sin fichaje y ausencias.', $acc, $module_action_result ?? null);

$totPlan = 0;
$totReal = 0;
$totExtra = 0;
$totDisc = 0;
$totCostePlan = 0;
$totCosteReal = 0;
foreach ($C['resumen'] as $r) {
    $totPlan += $r['plan_min'];
    $totReal += $r['real_min'];
    $totExtra += $r['extra_min'];
    $totDisc += $r['discrepancias'];
    $totCostePlan += $r['coste_plan'];
    $totCosteReal += $r['coste_real'];
}
$sinUsuario = count(array_filter($tecs, static fn($t) => (int) $t['user_id'] <= 0));
$segCls = function_exists('ui_selectable_classes') ? (string) ui_selectable_classes('segment') : 'tec-seg';
?>
<style>
[data-module-root="huerta_erp"] .tec-cuad-wrap{overflow:auto;border:1px solid rgba(100,116,139,.18);border-radius:12px;background:var(--color-surface,#fff);max-height:75vh}
[data-module-root="huerta_erp"] table.tec-cuad{border-collapse:separate;border-spacing:0;font-size:12px;width:100%}
[data-module-root="huerta_erp"] table.tec-cuad th,[data-module-root="huerta_erp"] table.tec-cuad td{border-bottom:1px solid rgba(100,116,139,.14);border-right:1px solid rgba(100,116,139,.1);padding:3px;text-align:center;vertical-align:top}
[data-module-root="huerta_erp"] table.tec-cuad thead th{position:sticky;top:0;z-index:2;background:#f8fafc;font-size:11px;font-weight:700;padding:6px 3px;white-space:nowrap}
[data-module-root="huerta_erp"] table.tec-cuad .tec-cuad__tec{position:sticky;left:0;z-index:1;background:var(--color-surface,#fff);text-align:left;padding:6px 10px;min-width:170px;white-space:nowrap}
[data-module-root="huerta_erp"] table.tec-cuad thead .tec-cuad__tec{z-index:3;background:#f8fafc}
[data-module-root="huerta_erp"] table.tec-cuad .is-finde{background:rgba(124,58,237,.04)}
[data-module-root="huerta_erp"] table.tec-cuad thead th.is-hoy{background:#dbeafe;color:#1e3a8a}
[data-module-root="huerta_erp"] table.tec-cuad td.is-hoy{background:rgba(37,99,235,.05)}
[data-module-root="huerta_erp"] .tec-celda{display:flex;flex-direction:column;align-items:stretch;gap:2px;width:100%;min-height:52px;border:1px dashed transparent;border-radius:8px;padding:3px;background:transparent;font:inherit;color:inherit;text-align:center}
[data-module-root="huerta_erp"] button.tec-celda{cursor:pointer}
[data-module-root="huerta_erp"] button.tec-celda:hover{border-color:rgba(37,99,235,.45);background:rgba(37,99,235,.04)}
[data-module-root="huerta_erp"] .tec-celda--disc{border:2px solid #dc2626!important;background:rgba(220,38,38,.05)}
[data-module-root="huerta_erp"] .tec-celda--warn{border:2px solid #d97706!important}
[data-module-root="huerta_erp"] .tec-turno{display:block;border-radius:6px;padding:2px 4px;font-weight:800;font-size:11px;line-height:1.3;white-space:nowrap}
[data-module-root="huerta_erp"] .tec-turno small{display:block;font-weight:600;font-size:10px;opacity:.85}
[data-module-root="huerta_erp"] .tec-turno--manana{background:#dbeafe;color:#1e40af}
[data-module-root="huerta_erp"] .tec-turno--tarde{background:#e0e7ff;color:#3730a3}
[data-module-root="huerta_erp"] .tec-turno--partido{background:#cffafe;color:#155e75}
[data-module-root="huerta_erp"] .tec-turno--guardia_sab,[data-module-root="huerta_erp"] .tec-turno--guardia_dom{background:#ede9fe;color:#6d28d9}
[data-module-root="huerta_erp"] .tec-turno--libre{background:#f1f5f9;color:#64748b}
[data-module-root="huerta_erp"] .tec-turno--vacaciones{background:#dcfce7;color:#166534}
[data-module-root="huerta_erp"] .tec-turno--baja{background:#fee2e2;color:#991b1b}
[data-module-root="huerta_erp"] .tec-turno--festivo{background:#fef3c7;color:#92400e}
[data-module-root="huerta_erp"] .tec-turno--vacio{color:#94a3b8;font-weight:600}
[data-module-root="huerta_erp"] .tec-real{font-size:11px;font-weight:700;font-variant-numeric:tabular-nums;color:#0f172a}
[data-module-root="huerta_erp"] .tec-real--extra{color:#b45309}
[data-module-root="huerta_erp"] .tec-real--none{color:#94a3b8;font-weight:500}
[data-module-root="huerta_erp"] .tec-aus{font-size:10px;font-weight:700;color:#7c3aed}
[data-module-root="huerta_erp"] .tec-mes table.tec-cuad .tec-turno small{display:none}
[data-module-root="huerta_erp"] .tec-mes .tec-celda{min-height:40px;min-width:38px}
[data-module-root="huerta_erp"] .tec-sem .tec-celda{min-width:92px}
[data-module-root="huerta_erp"] .tec-leyenda{display:flex;flex-wrap:wrap;gap:6px 12px;font-size:12px;align-items:center}
[data-module-root="huerta_erp"] .tec-guardias{display:grid;gap:10px;grid-template-columns:repeat(auto-fill,minmax(230px,1fr))}
[data-module-root="huerta_erp"] .tec-guardia{border:1px solid rgba(124,58,237,.25);border-left:4px solid #7c3aed;border-radius:10px;padding:10px 12px;background:rgba(124,58,237,.03)}
[data-module-root="huerta_erp"] .tec-avatar{display:inline-flex;align-items:center;justify-content:center;border-radius:999px;background:var(--tec-av);color:#fff;font-weight:800;flex:none;width:26px;height:26px;font-size:10px}
</style>

<div class="tec-kpis">
  <div class="tec-kpi"><div class="tec-kpi__label">Horas planificadas</div><div class="tec-kpi__value"><?= s(tec_tec_horas_txt($totPlan)) ?></div><div class="tec-kpi__sub"><?= count($tecs) ?> técnicos</div></div>
  <div class="tec-kpi"><div class="tec-kpi__label">Horas fichadas</div><div class="tec-kpi__value"><?= s(tec_tec_horas_txt($totReal)) ?></div><div class="tec-kpi__sub"><?= $totPlan > 0 ? s(tec_fmt_num($totReal * 100 / $totPlan, 0)) . ' % de lo planificado' : 'fichador del CRM' ?></div></div>
  <div class="tec-kpi"><div class="tec-kpi__label">Horas extra</div><div class="tec-kpi__value" style="color:<?= $totExtra ? '#b45309' : 'inherit' ?>"><?= s(tec_tec_horas_txt($totExtra)) ?></div><div class="tec-kpi__sub">según el fichador</div></div>
  <div class="tec-kpi"><div class="tec-kpi__label">Coste horas</div><div class="tec-kpi__value"><?= s(tec_money($totCosteReal)) ?></div><div class="tec-kpi__sub">planificado <?= s(tec_money($totCostePlan)) ?></div></div>
  <div class="tec-kpi"><div class="tec-kpi__label">Incidencias</div><div class="tec-kpi__value" style="color:<?= $totDisc ? '#b91c1c' : '#15803d' ?>"><?= (int) $totDisc ?></div><div class="tec-kpi__sub">turnos sin fichar / ausencias</div></div>
</div>

<div class="tec-card tec-toolbar">
  <div class="inline-flex items-center gap-1">
    <a <?= tec_nav_attrs(tec_url('tec_horarios', array_merge($base, ['fecha' => $prev]))) ?> class="<?= s(tec_btn('secondary', 'sm')) ?>" aria-label="Periodo anterior">‹</a>
    <a <?= tec_nav_attrs(tec_url('tec_horarios', array_merge($base, ['fecha' => $hoy]))) ?> class="<?= s(tec_btn('secondary', 'sm')) ?>">Hoy</a>
    <a <?= tec_nav_attrs(tec_url('tec_horarios', array_merge($base, ['fecha' => $next]))) ?> class="<?= s(tec_btn('secondary', 'sm')) ?>" aria-label="Periodo siguiente">›</a>
  </div>
  <strong class="text-sm" style="align-self:center;min-width:220px"><?= s($tituloPeriodo) ?></strong>
  <div class="ui-selectable-track inline-flex items-center gap-1 rounded-md p-1" role="group" aria-label="Vista">
    <?php foreach (['semana' => 'Semana', 'mes' => 'Mes'] as $k => $v):
        $sel = function_exists('ui_selected_attribute') ? (string) ui_selected_attribute($modo === $k, 'pressed') : ''; ?>
      <a <?= tec_nav_attrs(tec_url('tec_horarios', array_merge($base, ['modo' => $k, 'fecha' => $fecha]))) ?> <?= $sel ?> class="<?= s($segCls) ?> inline-flex h-8 items-center rounded-md px-3 text-xs font-semibold"><?= s($v) ?></a>
    <?php endforeach; ?>
  </div>
  <form class="inline-flex flex-wrap items-end gap-2" style="margin-left:auto" method="get" action="router.php" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" hx-trigger="change, submit">
    <input type="hidden" name="view" value="tec_horarios"><input type="hidden" name="modo" value="<?= s($modo) ?>"><input type="hidden" name="fecha" value="<?= s($fecha) ?>">
    <div><label class="<?= s(tec_label('sm')) ?>" for="hf-linea">Línea</label><select id="hf-linea" name="linea" class="<?= s(tec_field('select', 'sm', 'auto')) ?>"><option value="">Todas</option>
      <option value="fibra" <?= $linea === 'fibra' ? 'selected' : '' ?>>Fibra</option><option value="reformas" <?= $linea === 'reformas' ? 'selected' : '' ?>>Reformas / averías</option></select></div>
    <div><label class="<?= s(tec_label('sm')) ?>" for="hf-zona">Zona</label><select id="hf-zona" name="zona_id" class="<?= s(tec_field('select', 'sm', 'auto')) ?>"><option value="">Todas</option>
      <?php foreach ($zonas as $zid => $z): ?><option value="<?= (int) $zid ?>" <?= $zonaId === (int) $zid ? 'selected' : '' ?>><?= s($z['nombre']) ?></option><?php endforeach; ?></select></div>
    <div><label class="<?= s(tec_label('sm')) ?>" for="hf-fecha">Ir a</label><input id="hf-fecha" type="date" value="<?= s($fecha) ?>" class="<?= s(tec_field('text', 'sm', 'auto')) ?>" data-tec-ir-fecha></div>
  </form>
</div>

<?php if ($sinUsuario > 0): ?>
  <p class="tec-muted"><?= tec_icon('alert') ?> <?= (int) $sinUsuario ?> técnico(s) sin usuario del CRM: no se puede cruzar su cuadrante con el fichador. Vincúlalos en Técnicos.</p>
<?php endif; ?>

<?php if ($tecs === []): ?>
  <div class="tec-card tec-empty">No hay técnicos activos con estos filtros.</div>
<?php else: ?>
<div class="tec-cuad-wrap <?= $modo === 'mes' ? 'tec-mes' : 'tec-sem' ?>">
  <table class="tec-cuad">
    <thead><tr>
      <th class="tec-cuad__tec">Técnico</th>
      <?php foreach ($C['dias'] as $d):
          $finde = (int) (new DateTimeImmutable($d, tec_tz()))->format('N') >= 6; ?>
        <th class="<?= $finde ? 'is-finde' : '' ?> <?= $d === $hoy ? 'is-hoy' : '' ?>"><?= s(tec_dia_semana($d)) ?><br><?= s($modo === 'mes' ? substr($d, 8, 2) : substr(tec_fecha_humana($d), 0, 5)) ?></th>
      <?php endforeach; ?>
      <th>Plan.</th><th>Fichado</th>
    </tr></thead>
    <tbody>
    <?php foreach ($tecs as $tid => $t):
        $r = $C['resumen'][$tid]; ?>
      <tr>
        <td class="tec-cuad__tec">
          <a <?= tec_nav_attrs(tec_url('tec_tecnicos', ['id' => $tid, 'tab' => 'jornadas'])) ?> class="inline-flex items-center gap-2 font-semibold hover:underline">
            <span class="tec-avatar" style="--tec-av:<?= s(tec_tec_color((string) $t['color'])) ?>"><?= s(tec_tec_iniciales($t)) ?></span><?= s(tec_tecnico_nombre($t)) ?></a>
          <div class="tec-muted" style="padding-left:34px"><?= s((string) $t['codigo']) ?><?= isset($zonas[(int) $t['zona_id']]) ? ' · ' . s($zonas[(int) $t['zona_id']]['nombre']) : '' ?><?= (int) $t['user_id'] <= 0 ? ' · sin usuario' : '' ?></div>
        </td>
        <?php foreach ($C['dias'] as $d):
            $c = $C['celdas'][$tid][$d];
            $tu = $c['turno'];
            $tipo = $tu ? (string) $tu['tipo'] : '';
            $finde = (int) (new DateTimeImmutable($d, tec_tz()))->format('N') >= 6;
            $cls = 'tec-celda' . ($c['disc'] && $c['disc']['tone'] === 'danger' ? ' tec-celda--disc' : ($c['disc'] && $c['disc']['tone'] === 'warning' ? ' tec-celda--warn' : ''));
            $tit = tec_tecnico_nombre($t) . ' · ' . tec_dia_semana($d) . ' ' . tec_fecha_humana($d);
            if ($tu) {
                $tit .= "\n" . ($tipos[$tipo]['label'] ?? $tipo) . ($tu['hora_inicio'] ? ' ' . tec_time((string) $tu['hora_inicio']) . '–' . tec_time((string) $tu['hora_fin']) : '');
            }
            if ($c['real'] !== null) {
                $tit .= "\nFichado: " . tec_tec_horas_txt((int) $c['real']) . ($c['extra'] ? ' (+' . tec_tec_horas_txt($c['extra']) . ' extra)' : '');
            }
            if ($c['hoy'] && $c['hoy']['estado'] !== 'sin_fichar') {
                $tit .= "\nAhora: " . $c['hoy']['label'];
            }
            if ($c['ausencia']) {
                $tit .= "\nFichador: " . tec_tec_ausencia_label($c['ausencia']['tipo']);
            }
            if ($c['disc']) {
                $tit .= "\n⚠ " . $c['disc']['label'];
            }
            if ($tu && trim((string) $tu['notas']) !== '') {
                $tit .= "\nNotas: " . $tu['notas'];
            }
            $datos = tec_json(['id' => $tu ? (int) $tu['id'] : 0, 'tecnico_id' => (int) $tid, 'tecnico' => tec_tecnico_nombre($t), 'fecha' => $d,
                'fecha_txt' => tec_dia_semana($d) . ' ' . tec_fecha_humana($d), 'tipo' => $tipo ?: ($finde ? 'libre' : 'manana'),
                'hora_inicio' => $tu ? tec_time((string) $tu['hora_inicio']) : '', 'hora_fin' => $tu ? tec_time((string) $tu['hora_fin']) : '',
                'notas' => $tu ? (string) $tu['notas'] : '', 'info' => trim(str_replace(tec_tecnico_nombre($t) . ' · ' . tec_dia_semana($d) . ' ' . tec_fecha_humana($d), '', $tit))]);
            $tag = $puede ? 'button' : 'div';
            ?>
          <td class="<?= $finde ? 'is-finde' : '' ?> <?= $d === $hoy ? 'is-hoy' : '' ?>">
            <<?= $tag ?> <?= $puede ? 'type="button" data-tec-celda="' . s($datos) . '"' : '' ?> class="<?= $cls ?>" title="<?= s($tit) ?>" aria-label="<?= s(str_replace("\n", '. ', $tit)) ?>">
              <?php if ($tu): ?>
                <span class="tec-turno tec-turno--<?= s($tipo) ?>"><?= s($modo === 'mes' ? ($cortos[$tipo] ?? '?') : ($tipos[$tipo]['label'] ?? $tipo)) ?>
                  <?php if ($tu['hora_inicio']): ?><small><?= s(tec_time((string) $tu['hora_inicio']) . '–' . tec_time((string) $tu['hora_fin'])) ?></small><?php endif; ?></span>
              <?php else: ?>
                <span class="tec-turno tec-turno--vacio"><?= $modo === 'mes' ? '&nbsp;' : '·' ?></span>
              <?php endif; ?>
              <?php if ($c['real'] !== null && $c['real'] > 0): ?>
                <?php $ex = round($c['extra'] / 60, 1); ?>
                <span class="tec-real<?= $ex > 0 ? ' tec-real--extra' : '' ?>"><?= s(tec_fmt_num($c['real'] / 60, 1)) ?><?= $modo === 'mes' ? '' : ' h' ?><?= $ex > 0 && $modo === 'semana' ? ' +' . s(tec_fmt_num($ex, 1)) : '' ?></span>
              <?php elseif ($c['hoy'] && $c['hoy']['estado'] !== 'sin_fichar'): ?>
                <span class="tec-real"><?= s($c['hoy']['label']) ?></span>
              <?php elseif ($tu && tec_turno_trabaja($tipo) && $d <= $hoy && (int) $t['user_id'] > 0): ?>
                <span class="tec-real tec-real--none"><?= $modo === 'mes' ? '—' : 'sin fichar' ?></span>
              <?php endif; ?>
              <?php if ($c['ausencia']): ?><span class="tec-aus"><?= s($modo === 'mes' ? 'Aus.' : tec_tec_ausencia_label($c['ausencia']['tipo'])) ?></span><?php endif; ?>
            </<?= $tag ?>>
          </td>
        <?php endforeach; ?>
        <td class="num" style="padding:6px;font-weight:700"><?= s(tec_fmt_num($r['plan_min'] / 60, 1)) ?></td>
        <td class="num" style="padding:6px;font-weight:700;color:<?= $r['real_min'] < $r['plan_min'] * 0.9 ? '#b45309' : '#15803d' ?>"><?= s(tec_fmt_num($r['real_min'] / 60, 1)) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<div class="tec-leyenda">
  <?php foreach ($tipos as $k => $v): ?><span class="inline-flex items-center gap-1"><span class="tec-turno tec-turno--<?= s($k) ?>"><?= s($cortos[$k]) ?></span> <?= s($v['label']) ?></span><?php endforeach; ?>
  <span class="inline-flex items-center gap-1"><span class="tec-celda tec-celda--disc" style="min-height:14px;width:22px;padding:0"></span> Turno/guardia sin fichar</span>
  <span class="inline-flex items-center gap-1"><span class="tec-celda tec-celda--warn" style="min-height:14px;width:22px;padding:0"></span> Ausencia en el fichador con turno</span>
  <span class="tec-muted">Debajo del turno: horas fichadas (en naranja si hay extra).<?= $puede ? ' Pulsa una celda para cambiarla.' : '' ?></span>
</div>

<div class="space-y-4">
  <div class="tec-card">
    <h3 class="tec-card__title"><?= tec_icon('clock') ?> Planificado vs. fichado · <?= s($tituloPeriodo) ?></h3>
    <div class="tec-table-wrap"><table class="tec-table">
      <thead><tr><th>Técnico</th><th class="num">Turnos</th><th class="num">Plan.</th><th class="num">Fichado</th><th class="num">Dif.</th><th class="num">Extra</th><th class="num">Guardias</th><th class="num">Coste real</th><th class="num">Incid.</th></tr></thead>
      <tbody>
      <?php foreach ($tecs as $tid => $t):
          $r = $C['resumen'][$tid];
          $dif = $r['real_min'] - $r['plan_min']; ?>
        <tr>
          <td><?= s(tec_tecnico_nombre($t)) ?></td>
          <td class="num"><?= (int) $r['dias_plan'] ?></td>
          <td class="num"><?= s(tec_fmt_num($r['plan_min'] / 60, 1)) ?> h</td>
          <td class="num"><?= (int) $t['user_id'] > 0 ? s(tec_fmt_num($r['real_min'] / 60, 1)) . ' h' : '<span class="tec-muted">sin usuario</span>' ?></td>
          <td class="num" style="color:<?= $dif < 0 ? '#b45309' : '#15803d' ?>"><?= $dif > 0 ? '+' : '' ?><?= s(tec_fmt_num($dif / 60, 1)) ?> h</td>
          <td class="num"><?= $r['extra_min'] ? s(tec_fmt_num($r['extra_min'] / 60, 1)) . ' h' : '—' ?></td>
          <td class="num"><?= (int) $r['guardias'] ?: '—' ?></td>
          <td class="num" title="Planificado: <?= s(tec_money($r['coste_plan'])) ?> · <?= s(tec_money((int) $t['coste_hora_cents'])) ?>/h"><?= s(tec_money($r['coste_real'])) ?></td>
          <td class="num"><?= $r['discrepancias'] ? tec_badge((string) $r['discrepancias'], 'danger') : '—' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
  <div class="tec-card">
    <h3 class="tec-card__title"><?= tec_icon('alert') ?> Guardias de fin de semana</h3>
    <?php
    $fines = [];
    foreach ($C['dias'] as $d) {
        $n = (int) (new DateTimeImmutable($d, tec_tz()))->format('N');
        if ($n >= 6) {
            $fines[$d] = $C['guardias'][$d] ?? [];
        }
    }
    ?>
    <?php if ($fines === []): ?>
      <div class="tec-empty">El periodo no incluye fines de semana.</div>
    <?php else: ?>
      <div class="tec-guardias">
        <?php foreach ($fines as $d => $ids): ?>
          <div class="tec-guardia">
            <div class="font-bold text-sm"><?= s(tec_dia_semana($d) === 'Sáb' ? 'Sábado' : 'Domingo') ?> <?= s(tec_fecha_humana($d)) ?><?= $d === $hoy ? ' ' . tec_badge('Hoy', 'info') : '' ?></div>
            <?php if ($ids === []): ?>
              <div class="mt-1"><?= tec_badge('Sin guardia asignada', 'warning') ?></div>
            <?php else: ?>
              <ul class="mt-1 space-y-1">
                <?php foreach ($ids as $gid):
                    $gt = $tecs[$gid];
                    $gc = $C['celdas'][$gid][$d]; ?>
                  <li class="flex items-center gap-2 text-sm">
                    <span class="tec-avatar" style="--tec-av:<?= s(tec_tec_color((string) $gt['color'])) ?>"><?= s(tec_tec_iniciales($gt)) ?></span>
                    <span><?= s(tec_tecnico_nombre($gt)) ?> <span class="tec-muted"><?= s(tec_time((string) $gc['turno']['hora_inicio']) . '–' . tec_time((string) $gc['turno']['hora_fin'])) ?></span></span>
                    <?php if ($gc['disc']): ?><?= tec_badge($gc['disc']['label'], $gc['disc']['tone']) ?><?php elseif ($gc['real']): ?><?= tec_badge(tec_tec_horas_txt((int) $gc['real']), 'success') ?><?php endif; ?>
                    <?php if ($gt['telefono']): ?><a href="tel:<?= s(preg_replace('/[^0-9+]/', '', (string) $gt['telefono'])) ?>" hx-boost="false" class="tec-muted" style="margin-left:auto"><?= s($gt['telefono']) ?></a><?php endif; ?>
                  </li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<?php if ($puede):
    $L = s(tec_label('sm'));
    $F = s(tec_field('text'));
    $S = s(tec_field('select'));
    $optTipos = '';
    foreach ($tipos as $k => $v) {
        $optTipos .= '<option value="' . s($k) . '" data-ini="' . s($v['ini']) . '" data-fin="' . s($v['fin']) . '">' . s($v['label']) . '</option>';
    }
    ?>
<div class="tec-modal" id="m-celda" hidden>
  <div class="tec-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="m-celda-title" style="max-width:480px">
    <form data-tec-ajax hx-boost="false" method="post" action="<?= s(tec_action_url('tec_horarios', 'turno_guardar')) ?>" data-tec-form-celda>
      <input type="hidden" name="modo" value="celda"><input type="hidden" name="tecnico_id" value=""><input type="hidden" name="fecha" value="">
      <div class="tec-modal__head"><div><h2 id="m-celda-title" class="text-base font-bold" data-tec-celda-tec></h2><div class="tec-muted" data-tec-celda-fecha></div></div>
        <button type="button" data-tec-close class="<?= s(tec_btn('ghost', 'sm', true)) ?>" aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
      <div class="tec-modal__body space-y-3">
        <div><label class="<?= $L ?>" for="mc-tipo">Turno</label><select id="mc-tipo" name="tipo" class="<?= $S ?>" data-tec-tipo><?= $optTipos ?></select></div>
        <div class="tec-form-grid" data-tec-horas>
          <div><label class="<?= $L ?>" for="mc-ini">Entrada</label><input id="mc-ini" name="hora_inicio" type="time" class="<?= $F ?>"></div>
          <div><label class="<?= $L ?>" for="mc-fin">Salida</label><input id="mc-fin" name="hora_fin" type="time" class="<?= $F ?>"></div>
        </div>
        <div><label class="<?= $L ?>" for="mc-notas">Notas</label><input id="mc-notas" name="notas" maxlength="255" class="<?= $F ?>" placeholder="Zona, cobertura, cambio con compañero…"></div>
        <p class="tec-muted" style="white-space:pre-line" data-tec-celda-info></p>
      </div>
      <div class="tec-modal__foot">
        <button type="button" class="<?= s(tec_btn('danger')) ?>" style="margin-right:auto" data-tec-celda-borrar hidden>Quitar turno</button>
        <button type="button" data-tec-close class="<?= s(tec_btn('secondary')) ?>">Cancelar</button>
        <button type="submit" class="<?= s(tec_btn('primary')) ?>"><?= tec_icon('check') ?> Guardar</button></div>
    </form>
  </div>
</div>

<div class="tec-modal" id="m-bloque" hidden>
  <div class="tec-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="m-bloque-title">
    <form data-tec-ajax hx-boost="false" method="post" action="<?= s(tec_action_url('tec_horarios', 'turno_guardar')) ?>" data-tec-form-bloque>
      <input type="hidden" name="modo" value="bloque">
      <div class="tec-modal__head"><h2 id="m-bloque-title" class="text-base font-bold">Asignar turnos en bloque</h2>
        <button type="button" data-tec-close class="<?= s(tec_btn('ghost', 'sm', true)) ?>" aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
      <div class="tec-modal__body space-y-4">
        <div class="tec-form-grid">
          <div><label class="<?= $L ?>" for="mb-desde">Desde</label><input id="mb-desde" name="desde" type="date" required value="<?= s($desde) ?>" class="<?= $F ?>"></div>
          <div><label class="<?= $L ?>" for="mb-hasta">Hasta</label><input id="mb-hasta" name="hasta" type="date" required value="<?= s($hasta) ?>" class="<?= $F ?>"></div>
          <div><label class="<?= $L ?>" for="mb-tipo">Turno</label><select id="mb-tipo" name="tipo" class="<?= $S ?>" data-tec-tipo><?= $optTipos ?></select></div>
        </div>
        <div class="tec-form-grid" data-tec-horas>
          <div><label class="<?= $L ?>" for="mb-ini">Entrada</label><input id="mb-ini" name="hora_inicio" type="time" value="08:00" class="<?= $F ?>"></div>
          <div><label class="<?= $L ?>" for="mb-fin">Salida</label><input id="mb-fin" name="hora_fin" type="time" value="15:00" class="<?= $F ?>"></div>
          <div><label class="<?= $L ?>" for="mb-notas">Notas</label><input id="mb-notas" name="notas" maxlength="255" class="<?= $F ?>"></div>
        </div>
        <div><span class="<?= $L ?>">Días de la semana</span>
          <div class="flex flex-wrap gap-x-4 gap-y-1">
            <?php foreach ([1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'] as $n => $dn): ?>
              <label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="dias[]" value="<?= $n ?>" <?= $n <= 5 ? 'checked' : '' ?> class="<?= s(tec_field('choice')) ?>"> <?= s($dn) ?></label>
            <?php endforeach; ?>
          </div>
          <p class="<?= s(tec_help('sm')) ?>">Para guardias marca solo sábado o domingo.</p></div>
        <div><div class="flex items-center justify-between"><span class="<?= $L ?>">Técnicos</span>
            <label class="flex items-center gap-1.5 text-xs"><input type="checkbox" data-tec-todos class="<?= s(tec_field('choice')) ?>"> Todos</label></div>
          <div class="grid gap-1" style="grid-template-columns:repeat(auto-fill,minmax(200px,1fr));max-height:220px;overflow:auto">
            <?php foreach ($todos as $tid => $t): ?>
              <label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="tecnico_ids[]" value="<?= (int) $tid ?>" class="<?= s(tec_field('choice')) ?>"> <?= s(tec_tecnico_nombre($t)) ?> <span class="tec-muted"><?= s((string) $t['codigo']) ?></span></label>
            <?php endforeach; ?>
          </div></div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="sobrescribir" value="1" class="<?= s(tec_field('choice')) ?>"> Sobrescribir los turnos que ya existan</label>
      </div>
      <div class="tec-modal__foot">
        <button type="button" class="<?= s(tec_btn('danger')) ?>" style="margin-right:auto" data-tec-bloque-vaciar>Quitar turnos del rango</button>
        <button type="button" data-tec-close class="<?= s(tec_btn('secondary')) ?>">Cancelar</button>
        <button type="submit" class="<?= s(tec_btn('primary')) ?>"><?= tec_icon('check') ?> Asignar</button></div>
    </form>
  </div>
</div>

  <?php if ($modo === 'semana'):
      $pl = (new DateTimeImmutable($desde, tec_tz()))->modify('-7 days'); ?>
<div class="tec-modal" id="m-copiar" hidden>
  <div class="tec-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="m-copiar-title" style="max-width:480px">
    <form data-tec-ajax hx-boost="false" method="post" action="<?= s(tec_action_url('tec_horarios', 'cuadrante_copiar')) ?>">
      <input type="hidden" name="semana" value="<?= s($desde) ?>">
      <?php foreach (array_keys($tecs) as $tid): ?><input type="hidden" name="tecnico_ids[]" value="<?= (int) $tid ?>"><?php endforeach; ?>
      <div class="tec-modal__head"><h2 id="m-copiar-title" class="text-base font-bold">Copiar semana anterior</h2>
        <button type="button" data-tec-close class="<?= s(tec_btn('ghost', 'sm', true)) ?>" aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
      <div class="tec-modal__body space-y-3">
        <p class="text-sm">Copia los turnos del <strong><?= s(tec_fecha_humana($pl->format('Y-m-d'))) ?> – <?= s(tec_fecha_humana($pl->modify('+6 days')->format('Y-m-d'))) ?></strong> a esta semana (<?= s(tec_fecha_humana($desde)) ?> – <?= s(tec_fecha_humana($hasta)) ?>) para los <?= count($tecs) ?> técnicos mostrados.</p>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="sobrescribir" value="1" class="<?= s(tec_field('choice')) ?>"> Sobrescribir los turnos que ya tenga esta semana</label>
      </div>
      <div class="tec-modal__foot"><button type="button" data-tec-close class="<?= s(tec_btn('secondary')) ?>">Cancelar</button>
        <button type="submit" class="<?= s(tec_btn('primary')) ?>">Copiar</button></div>
    </form>
  </div>
</div>
  <?php endif; ?>
<?php endif; ?>

<script data-fragment-script="huerta-tec-horarios">
(function () {
    var V = 'th-1';
    if (window.__hueTecHorarios === V) { return; }
    window.__hueTecHorarios = V;
    function root() { return document.querySelector('[data-module-root="huerta_erp"][data-tec-view="tec_horarios"]'); }
    function sinHoras(sel) {
        var o = sel.options[sel.selectedIndex];
        return !o || !o.getAttribute('data-ini');
    }
    function syncHoras(sel, rellenar) {
        var f = sel.form; var box = f.querySelector('[data-tec-horas]'); if (!box) { return; }
        var o = sel.options[sel.selectedIndex];
        var ini = f.querySelector('[name=hora_inicio]'), fin = f.querySelector('[name=hora_fin]');
        var off = sinHoras(sel);
        ini.disabled = off; fin.disabled = off;
        box.style.opacity = off ? '.45' : '';
        if (rellenar && !off) { ini.value = o.getAttribute('data-ini'); fin.value = o.getAttribute('data-fin'); }
    }
    document.addEventListener('change', function (e) {
        var t = e.target;
        if (t.matches && t.matches('[data-module-root="huerta_erp"] [data-tec-tipo]')) { syncHoras(t, true); return; }
        if (t.matches && t.matches('[data-module-root="huerta_erp"] [data-tec-todos]')) {
            Array.prototype.forEach.call(t.form.querySelectorAll('[name="tecnico_ids[]"]'), function (c) { c.checked = t.checked; });
            return;
        }
        if (t.matches && t.matches('[data-module-root="huerta_erp"] [data-tec-ir-fecha]') && t.value) {
            e.stopPropagation();
            var r = root(); var u = (r && r.getAttribute('data-tec-url')) || 'router.php?view=tec_horarios';
            u = /[?&]fecha=/.test(u) ? u.replace(/([?&]fecha=)[0-9-]*/, '$1' + t.value) : u + '&fecha=' + t.value;
            window.tecGo(u);
        }
    }, true);
    document.addEventListener('click', function (e) {
        var r = root(); if (!r || !e.target.closest) { return; }
        var b = e.target.closest('[data-tec-celda]');
        if (b && r.contains(b)) {
            e.preventDefault();
            var d; try { d = JSON.parse(b.getAttribute('data-tec-celda')); } catch (x) { return; }
            var m = document.getElementById('m-celda'); if (!m) { return; }
            var f = m.querySelector('form'); f.reset();
            f.querySelector('[name=tecnico_id]').value = d.tecnico_id; f.querySelector('[name=fecha]').value = d.fecha;
            var sel = f.querySelector('[name=tipo]'); sel.value = d.tipo;
            syncHoras(sel, !d.id);
            if (d.id) { f.querySelector('[name=hora_inicio]').value = d.hora_inicio || ''; f.querySelector('[name=hora_fin]').value = d.hora_fin || ''; if (!d.hora_inicio) { syncHoras(sel, true); } }
            f.querySelector('[name=notas]').value = d.notas || '';
            m.querySelector('[data-tec-celda-tec]').textContent = d.tecnico;
            m.querySelector('[data-tec-celda-fecha]').textContent = d.fecha_txt + (d.id ? '' : ' · sin turno');
            m.querySelector('[data-tec-celda-info]').textContent = d.info || '';
            var del = m.querySelector('[data-tec-celda-borrar]'); del.hidden = !d.id; del.setAttribute('data-id', d.id || '');
            window.tecModal.open('m-celda');
            return;
        }
        var del2 = e.target.closest('[data-tec-celda-borrar]');
        if (del2) {
            e.preventDefault();
            window.tecConfirm('¿Quitar el turno de este día?', { tone: 'danger' }).then(function (ok) {
                if (!ok) { return; }
                window.tecPost('router.php?view=tec_horarios&action=turno_eliminar', { id: del2.getAttribute('data-id') }).then(function (res) {
                    if (res && res.ok) { window.tecToast(res.message || 'Turno eliminado.'); window.tecModal.close('m-celda'); window.tecReload(); }
                    else { window.tecToast((res && res.error) || 'No se pudo eliminar.', 'error'); }
                });
            });
            return;
        }
        var vac = e.target.closest('[data-tec-bloque-vaciar]');
        if (vac) {
            e.preventDefault();
            var f2 = vac.closest('form'); var fd = new FormData(f2);
            if (!fd.getAll('tecnico_ids[]').length) { window.tecToast('Selecciona al menos un técnico.', 'error'); return; }
            window.tecConfirm('¿Quitar todos los turnos de los técnicos marcados entre ' + fd.get('desde') + ' y ' + fd.get('hasta') + '?', { tone: 'danger' }).then(function (ok) {
                if (!ok) { return; }
                var env = new FormData(); env.append('desde', fd.get('desde')); env.append('hasta', fd.get('hasta'));
                fd.getAll('tecnico_ids[]').forEach(function (x) { env.append('tecnico_ids[]', x); });
                window.tecPost('router.php?view=tec_horarios&action=turno_eliminar', env).then(function (res) {
                    if (res && res.ok) { window.tecToast(res.message); window.tecModal.close('m-bloque'); window.tecReload(); }
                    else { window.tecToast((res && res.error) || 'No se pudo eliminar.', 'error'); }
                });
            });
        }
    });
})();
</script>
<?php
tec_shell_close();
