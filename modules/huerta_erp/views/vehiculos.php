<?php
/**
 * tec_vehiculos · Vehículos: flota de furgonetas de técnicos (patrón de flota/bloqueos de
 * transfers adaptado), calendario, bloqueos, asignaciones furgoneta↔técnico, partes diarios
 * de km conectados al fichador del core, combustible y gastos.
 */
require_once __DIR__ . '/../includes/tec_ui.php';
require_once __DIR__ . '/../includes/tec_vehiculos.php';
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : $GLOBALS['pdo'];
if (tec_guard_schema($pdo)) {
    return;
}

$tabs = ['flota' => 'Flota', 'calendario' => 'Calendario', 'bloqueos' => 'Bloqueos', 'asignaciones' => 'Asignaciones', 'partes' => 'Partes diarios', 'combustible' => 'Combustible', 'gastos' => 'Gastos'];
$tab = array_key_exists((string) ($_GET['tab'] ?? ''), $tabs) ? (string) $_GET['tab'] : 'flota';
$gestionar = tec_puede('tec_vehiculos.gestionar');
$vehs = tec_veh_lista($pdo);
$vehsActivos = array_filter($vehs, static fn($v) => (string) $v['estado'] !== 'baja');
$tecs = tec_tecnicos($pdo);
$hoy = tec_today();
$ahora = tec_now();
$mesSel = tec_periodo((string) ($_GET['mes'] ?? ''));
[$mesIni, $mesFin] = tec_periodo_rango($mesSel);
$motivos = tec_bloqueo_motivos();
$estadosVeh = tec_veh_estados();

$url = static fn(array $p = []) => tec_url('tec_vehiculos', array_merge(['tab' => $tab], $p));
$act = static fn(string $a, array $p = []) => tec_action_url('tec_vehiculos', $a, $p);
$tecNombre = static fn($id) => isset($tecs[(int) $id]) ? tec_tecnico_nombre($tecs[(int) $id]) : '—';
$optVeh = static function (array $vehs, int $sel = 0, string $vacio = 'Elige furgoneta…'): string {
    $h = '<option value="">' . s($vacio) . '</option>';
    foreach ($vehs as $v) {
        $h .= '<option value="' . (int) $v['id'] . '"' . ((int) $v['id'] === $sel ? ' selected' : '') . '>' . s($v['matricula'] . ($v['nombre'] ? ' · ' . $v['nombre'] : '') . ($v['tecnico_nombre'] ? ' (' . $v['tecnico_nombre'] . ')' : '')) . '</option>';
    }
    return $h;
};
$optTec = static function (array $tecs, int $sel = 0, string $vacio = 'Elige técnico…'): string {
    $h = '<option value="">' . s($vacio) . '</option>';
    foreach ($tecs as $t) {
        $h .= '<option value="' . (int) $t['id'] . '"' . ((int) $t['id'] === $sel ? ' selected' : '') . '>' . s(tec_tecnico_nombre($t)) . '</option>';
    }
    return $h;
};
$lbl = static fn(string $t, string $for = '') => '<label class="' . s(tec_label('sm')) . '"' . ($for !== '' ? ' for="' . s($for) . '"' : '') . '>' . s($t) . '</label>';
$delForm = static function (string $accion, int $id, string $confirm, string $texto = 'Eliminar') use ($act): string {
    return '<form data-tec-ajax hx-boost="false" method="post" action="' . s($act($accion)) . '" data-tec-confirm="' . s($confirm) . '" style="display:inline">'
        . '<input type="hidden" name="id" value="' . $id . '"><button type="submit" class="' . s(tec_btn('ghost', 'sm')) . '" title="' . s($texto) . '">' . tec_icon('trash') . '<span class="sr-only">' . s($texto) . '</span></button></form>';
};

// Exportación del tab actual
$exportTipo = ['flota' => 'flota', 'calendario' => 'asignaciones', 'bloqueos' => 'bloqueos', 'asignaciones' => 'asignaciones', 'partes' => 'jornadas', 'combustible' => 'combustible', 'gastos' => 'gastos'][$tab];
$exportDesde = in_array($tab, ['combustible', 'gastos'], true) ? $mesIni : (tec_date((string) ($_GET['desde'] ?? '')) ?: date('Y-m-d', strtotime('-60 days')));
$exportHasta = in_array($tab, ['combustible', 'gastos'], true) ? $mesFin : (tec_date((string) ($_GET['hasta'] ?? '')) ?: date('Y-m-d', strtotime('+90 days')));
$acciones = '';
if ($gestionar) {
    $acciones .= '<button type="button" class="' . s(tec_btn('primary')) . '" data-veh-nuevo>' . tec_icon('plus') . 'Nuevo vehículo</button>';
}
$acciones .= '<a class="' . s(tec_btn('secondary')) . '" hx-boost="false" target="_blank" rel="noopener" href="' . s($act('vehiculos_export', ['tipo' => $exportTipo, 'desde' => $exportDesde, 'hasta' => $exportHasta])) . '">' . tec_icon('download') . 'Excel</a>';

tec_shell_open('tec_vehiculos', 'Vehículos', 'Furgonetas de los técnicos: flota, taller e ITV, quién lleva cada una, partes de km cruzados con el fichador, combustible y gastos.', $acciones, $module_action_result ?? null);
?>
<style>
[data-module-root="huerta_erp"] .tec-veh-grid{display:grid;gap:12px;grid-template-columns:repeat(auto-fill,minmax(290px,1fr))}
[data-module-root="huerta_erp"] .tec-veh{border:1px solid rgba(100,116,139,.18);border-left:4px solid var(--tec-veh-color,#64748b);border-radius:12px;padding:12px 14px;background:var(--color-surface,#fff);display:flex;flex-direction:column;gap:8px}
[data-module-root="huerta_erp"] .tec-veh__top{display:flex;justify-content:space-between;gap:8px;align-items:flex-start}
[data-module-root="huerta_erp"] .tec-veh__mat{font-weight:800;font-size:15px;letter-spacing:.03em;font-family:ui-monospace,SFMono-Regular,Menlo,monospace}
[data-module-root="huerta_erp"] .tec-veh__sub{font-size:12px;opacity:.7}
[data-module-root="huerta_erp"] .tec-veh__stats{display:grid;grid-template-columns:repeat(3,1fr);gap:6px;font-size:12px}
[data-module-root="huerta_erp"] .tec-veh__stats b{display:block;font-size:13px}
[data-module-root="huerta_erp"] .tec-veh__alerts{display:flex;flex-wrap:wrap;gap:4px}
[data-module-root="huerta_erp"] .tec-veh__actions{margin-top:auto;display:flex;flex-wrap:wrap;gap:6px;border-top:1px dashed rgba(100,116,139,.2);padding-top:8px}
[data-module-root="huerta_erp"] .tec-veh-tabs{display:flex;flex-wrap:wrap;gap:4px}
[data-module-root="huerta_erp"] .tec-cal{min-height:640px}
[data-module-root="huerta_erp"] .tec-cal .fc-event{cursor:pointer}
[data-module-root="huerta_erp"] .tec-legend{display:flex;flex-wrap:wrap;gap:14px;font-size:12px;opacity:.85}
[data-module-root="huerta_erp"] .tec-legend span{display:inline-flex;align-items:center;gap:6px}
[data-module-root="huerta_erp"] table.tec-table td.num{white-space:nowrap}
[data-module-root="huerta_erp"] .tec-row-warn td{background:rgba(245,158,11,.06)}
[data-module-root="huerta_erp"] .tec-row-err td{background:rgba(220,38,38,.05)}
[data-module-root="huerta_erp"] .tec-split{display:grid;gap:16px;grid-template-columns:minmax(0,2fr) minmax(0,1fr)}
@media (max-width:1100px){[data-module-root="huerta_erp"] .tec-split{grid-template-columns:minmax(0,1fr)}}
</style>

<nav class="tec-veh-tabs" aria-label="Pestañas de vehículos">
  <div class="ui-selectable-track inline-flex max-w-full flex-wrap items-center gap-1 rounded-md p-1">
  <?php foreach ($tabs as $k => $t): $u = tec_url('tec_vehiculos', ['tab' => $k]); ?>
    <a <?php echo tec_nav_attrs($u); ?> <?php echo function_exists('ui_selected_attribute') ? ui_selected_attribute($k === $tab, 'current') : ($k === $tab ? 'aria-current="page"' : ''); ?> class="<?php echo s(function_exists('ui_selectable_classes') ? ui_selectable_classes('segment') : 'tec-seg'); ?> inline-flex h-8 items-center rounded-md px-3 text-xs font-semibold"><?php echo s($t); ?></a>
  <?php endforeach; ?>
  </div>
</nav>

<?php
/* ═════════════════════════════ FLOTA ═════════════════════════════ */
if ($tab === 'flota'):
    $nAlert = 0;
    $nBloq = 0;
    $costeFlota = 0;
    foreach ($vehsActivos as $v) {
        $nAlert += count(tec_veh_alertas($v)) > 0 ? 1 : 0;
        $nBloq += ($v['bloqueo_hoy'] || (string) $v['estado'] === 'taller') ? 1 : 0;
        $costeFlota += (int) $v['coste_mes_cents'];
    }
    $modo = ($_GET['modo'] ?? '') === 'tabla' ? 'tabla' : 'tarjetas';
    $sinFurgo = array_filter($tecs, static fn($t) => (int) $t['vehiculo_id'] <= 0);
?>
<section class="tec-kpis">
  <div class="tec-kpi"><div class="tec-kpi__label">Furgonetas operativas</div><div class="tec-kpi__value"><?php echo count($vehsActivos) - $nBloq; ?> / <?php echo count($vehsActivos); ?></div><div class="tec-kpi__sub"><?php echo $nBloq; ?> en taller o bloqueadas hoy</div></div>
  <div class="tec-kpi"><div class="tec-kpi__label">Con avisos</div><div class="tec-kpi__value"><?php echo $nAlert; ?></div><div class="tec-kpi__sub">ITV, seguro o revisión en ≤ 30 días o vencidos</div></div>
  <div class="tec-kpi"><div class="tec-kpi__label">Coste flota este mes</div><div class="tec-kpi__value"><?php echo s(tec_money($costeFlota)); ?></div><div class="tec-kpi__sub">renting + combustible</div></div>
  <div class="tec-kpi"><div class="tec-kpi__label">Técnicos sin furgoneta</div><div class="tec-kpi__value"><?php echo count($sinFurgo); ?></div><div class="tec-kpi__sub"><?php echo s(implode(', ', array_map(static fn($t) => (string) $t['nombre'], array_slice($sinFurgo, 0, 3)))) ?: 'todos cubiertos'; ?></div></div>
</section>

<section class="tec-card">
  <div class="tec-toolbar" style="justify-content:space-between;margin-bottom:12px">
    <h2 class="tec-card__title" style="margin:0"><?php echo tec_icon('truck'); ?> Flota (<?php echo count($vehs); ?>)</h2>
    <div class="ui-selectable-track inline-flex items-center gap-1 rounded-md p-1">
      <?php foreach (['tarjetas' => 'Tarjetas', 'tabla' => 'Tabla'] as $m => $ml): $u = $url(['modo' => $m === 'tabla' ? 'tabla' : null]); ?>
        <a <?php echo tec_nav_attrs($u); ?> <?php echo function_exists('ui_selected_attribute') ? ui_selected_attribute($m === $modo, 'current') : ''; ?> class="<?php echo s(function_exists('ui_selectable_classes') ? ui_selectable_classes('segment') : ''); ?> inline-flex h-7 items-center rounded-md px-3 text-xs font-semibold"><?php echo s($ml); ?></a>
      <?php endforeach; ?>
    </div>
  </div>
  <?php if (!$vehs): ?>
    <div class="tec-empty">Aún no hay vehículos. <?php if ($gestionar): ?>Da de alta la primera furgoneta con «Nuevo vehículo»: se crea también su almacén.<?php endif; ?></div>
  <?php elseif ($modo === 'tarjetas'): ?>
    <div class="tec-veh-grid">
    <?php foreach ($vehs as $v):
        $al = tec_veh_alertas($v);
        $est = $estadosVeh[(string) $v['estado']] ?? ['label' => (string) $v['estado'], 'tone' => 'neutral'];
        $json = tec_json(array_intersect_key($v, array_flip(['id', 'matricula', 'nombre', 'marca', 'modelo', 'anio', 'combustible', 'km_actual', 'itv_fecha', 'seguro_fecha', 'revision_fecha', 'revision_km', 'estado', 'notas'])) + ['renting_mensual' => number_format((int) $v['renting_mensual_cents'] / 100, 2, ',', '')]);
    ?>
      <article class="tec-veh" style="--tec-veh-color:<?php echo s($v['tec_color'] ?: '#64748b'); ?>">
        <div class="tec-veh__top">
          <div>
            <div class="tec-veh__mat"><?php echo s($v['matricula']); ?></div>
            <div class="tec-veh__sub"><?php echo s(trim(($v['nombre'] ? $v['nombre'] . ' · ' : '') . $v['marca'] . ' ' . $v['modelo'] . ($v['anio'] ? ' (' . $v['anio'] . ')' : ''))); ?></div>
          </div>
          <div style="text-align:right;display:flex;flex-direction:column;gap:4px;align-items:flex-end">
            <?php echo tec_badge($est['label'], $est['tone']); ?>
            <?php if ($v['bloqueo_hoy']): ?><?php echo tec_badge(($motivos[(string) $v['bloqueo_hoy']['motivo']] ?? 'Bloqueo') . ' hasta ' . tec_fecha_humana(substr((string) $v['bloqueo_hoy']['end_at'], 0, 10)), 'warning'); ?><?php endif; ?>
          </div>
        </div>
        <div style="font-size:13px;display:flex;align-items:center;gap:6px"><?php echo tec_icon('user'); ?> <?php echo $v['tecnico_nombre'] !== '' ? '<strong>' . s($v['tecnico_nombre']) . '</strong>' : '<span class="tec-muted">Sin técnico asignado</span>'; ?></div>
        <div class="tec-veh__stats">
          <div><span class="tec-muted">Km</span><b><?php echo s(tec_fmt_num((int) $v['km_actual'], 0)); ?></b></div>
          <div><span class="tec-muted">Renting</span><b><?php echo s(tec_money((int) $v['renting_mensual_cents'])); ?></b></div>
          <div><span class="tec-muted">Combust. mes</span><b><?php echo s(tec_money((int) $v['comb_mes_cents'])); ?></b></div>
        </div>
        <div class="tec-veh__sub">Coste mensual: <strong><?php echo s(tec_money((int) $v['coste_mes_cents'])); ?></strong> · ITV <?php echo s(tec_fecha_humana((string) $v['itv_fecha']) ?: '—'); ?> · Seguro <?php echo s(tec_fecha_humana((string) $v['seguro_fecha']) ?: '—'); ?></div>
        <?php if ($al): ?><div class="tec-veh__alerts"><?php foreach ($al as $a) { echo tec_badge($a['label'], $a['tone']); } ?></div><?php endif; ?>
        <?php if ($gestionar): ?>
        <div class="tec-veh__actions">
          <button type="button" class="<?php echo s(tec_btn('secondary', 'sm')); ?>" data-veh-edit='<?php echo s($json); ?>'><?php echo tec_icon('edit'); ?>Editar</button>
          <button type="button" class="<?php echo s(tec_btn('secondary', 'sm')); ?>" data-tec-open="m-bloq" data-tec-prefill='<?php echo s(tec_json(['vehiculo_id' => (int) $v['id']])); ?>'><?php echo tec_icon('wrench'); ?>Bloquear</button>
          <button type="button" class="<?php echo s(tec_btn('secondary', 'sm')); ?>" data-tec-open="m-asig" data-tec-prefill='<?php echo s(tec_json(['vehiculo_id' => (int) $v['id'], 'km_salida' => (int) $v['km_actual']])); ?>'><?php echo tec_icon('swap'); ?>Asignar</button>
          <button type="button" class="<?php echo s(tec_btn('ghost', 'sm')); ?>" data-tec-open="m-comb" data-tec-prefill='<?php echo s(tec_json(['vehiculo_id' => (int) $v['id'], 'tecnico_id' => (int) $v['tecnico_id']])); ?>'><?php echo tec_icon('fuel'); ?>Repostaje</button>
        </div>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="tec-table-wrap"><table class="tec-table">
      <thead><tr><th>Matrícula</th><th>Vehículo</th><th>Técnico</th><th class="num">Km</th><th>Estado</th><th>Avisos</th><th class="num">Renting</th><th class="num">Combust. mes</th><th class="num">Coste mes</th><?php if ($gestionar): ?><th></th><?php endif; ?></tr></thead>
      <tbody>
      <?php foreach ($vehs as $v):
          $al = tec_veh_alertas($v);
          $est = $estadosVeh[(string) $v['estado']] ?? ['label' => (string) $v['estado'], 'tone' => 'neutral'];
          $json = tec_json(array_intersect_key($v, array_flip(['id', 'matricula', 'nombre', 'marca', 'modelo', 'anio', 'combustible', 'km_actual', 'itv_fecha', 'seguro_fecha', 'revision_fecha', 'revision_km', 'estado', 'notas'])) + ['renting_mensual' => number_format((int) $v['renting_mensual_cents'] / 100, 2, ',', '')]);
      ?>
        <tr>
          <td><strong style="font-family:ui-monospace,monospace"><?php echo s($v['matricula']); ?></strong></td>
          <td><?php echo s(trim(($v['nombre'] ? $v['nombre'] . ' · ' : '') . $v['marca'] . ' ' . $v['modelo'])); ?></td>
          <td><?php if ($v['tecnico_nombre'] !== ''): ?><span class="tec-dot" style="background:<?php echo s($v['tec_color'] ?: '#64748b'); ?>"></span> <?php echo s($v['tecnico_nombre']); ?><?php else: ?><span class="tec-muted">—</span><?php endif; ?></td>
          <td class="num"><?php echo s(tec_fmt_num((int) $v['km_actual'], 0)); ?></td>
          <td><?php echo tec_badge($est['label'], $est['tone']); ?> <?php if ($v['bloqueo_hoy']) { echo tec_badge($motivos[(string) $v['bloqueo_hoy']['motivo']] ?? 'Bloqueo', 'warning'); } ?></td>
          <td><?php foreach ($al as $a) { echo tec_badge($a['label'], $a['tone']) . ' '; } ?></td>
          <td class="num"><?php echo s(tec_money((int) $v['renting_mensual_cents'])); ?></td>
          <td class="num"><?php echo s(tec_money((int) $v['comb_mes_cents'])); ?></td>
          <td class="num"><strong><?php echo s(tec_money((int) $v['coste_mes_cents'])); ?></strong></td>
          <?php if ($gestionar): ?><td style="white-space:nowrap">
            <button type="button" class="<?php echo s(tec_btn('ghost', 'sm')); ?>" data-veh-edit='<?php echo s($json); ?>' title="Editar"><?php echo tec_icon('edit'); ?><span class="sr-only">Editar</span></button>
            <button type="button" class="<?php echo s(tec_btn('ghost', 'sm')); ?>" data-tec-open="m-bloq" data-tec-prefill='<?php echo s(tec_json(['vehiculo_id' => (int) $v['id']])); ?>' title="Bloquear"><?php echo tec_icon('wrench'); ?><span class="sr-only">Bloquear</span></button>
            <button type="button" class="<?php echo s(tec_btn('ghost', 'sm')); ?>" data-tec-open="m-asig" data-tec-prefill='<?php echo s(tec_json(['vehiculo_id' => (int) $v['id'], 'km_salida' => (int) $v['km_actual']])); ?>' title="Asignar"><?php echo tec_icon('swap'); ?><span class="sr-only">Asignar</span></button>
          </td><?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</section>

<?php
/* ═════════════════════════════ CALENDARIO ═════════════════════════════ */
elseif ($tab === 'calendario'):
?>
<section class="tec-card">
  <div class="tec-toolbar" style="justify-content:space-between;margin-bottom:10px">
    <div class="tec-toolbar">
      <div><?php echo $lbl('Furgoneta', 'tec-cal-veh'); ?><select id="tec-cal-veh" class="<?php echo s(tec_field('select', 'sm', 'inline')); ?>"><?php echo $optVeh($vehs, 0, 'Todas las furgonetas'); ?></select></div>
      <label class="<?php echo s(tec_label('sm')); ?>" style="display:inline-flex;align-items:center;gap:6px;margin-bottom:6px"><input type="checkbox" id="tec-cal-todas" class="<?php echo s(tec_field('choice')); ?>"> Ver también asignaciones habituales (&gt; 1 mes)</label>
    </div>
    <?php if ($gestionar): ?>
    <div class="tec-toolbar">
      <button type="button" class="<?php echo s(tec_btn('secondary', 'sm')); ?>" data-tec-open="m-bloq"><?php echo tec_icon('wrench'); ?>Nuevo bloqueo</button>
      <button type="button" class="<?php echo s(tec_btn('secondary', 'sm')); ?>" data-tec-open="m-asig"><?php echo tec_icon('swap'); ?>Nueva asignación</button>
    </div>
    <?php endif; ?>
  </div>
  <div class="tec-legend" style="margin-bottom:10px">
    <span><i class="tec-dot" style="background:#d97706"></i>Taller / ITV / revisión</span>
    <span><i class="tec-dot" style="background:#dc2626"></i>Avería / siniestro</span>
    <span><i class="tec-dot" style="background:#7c3aed"></i>Vencimiento ITV, seguro o revisión</span>
    <span><i class="tec-dot" style="background:#0f766e"></i>Asignación (color del técnico)</span>
  </div>
  <div id="tec-veh-cal" class="tec-cal" data-feed="<?php echo s($act('vehiculos_feed')); ?>"><div class="tec-empty">Cargando calendario…</div></div>
</section>

<?php
/* ═════════════════════════════ BLOQUEOS ═════════════════════════════ */
elseif ($tab === 'bloqueos'):
    $verTodos = ($_GET['todos'] ?? '') === '1';
    $sql = 'SELECT b.*, v.matricula, v.nombre AS veh_nombre, v.tecnico_id FROM tec_vehiculo_bloqueos b LEFT JOIN tec_vehiculos v ON v.id = b.vehiculo_id';
    $p = [];
    if (!$verTodos) {
        $sql .= " WHERE b.estado = 'activo' AND b.end_at >= :a";
        $p[':a'] = $ahora;
    }
    $st = $pdo->prepare($sql . ' ORDER BY b.start_at ' . ($verTodos ? 'DESC' : 'ASC') . ' LIMIT 300');
    $st->execute($p);
    $bloqs = $st->fetchAll(PDO::FETCH_ASSOC);
?>
<section class="tec-card">
  <div class="tec-toolbar" style="justify-content:space-between;margin-bottom:10px">
    <h2 class="tec-card__title" style="margin:0"><?php echo tec_icon('wrench'); ?> <?php echo $verTodos ? 'Todos los bloqueos' : 'Bloqueos vigentes y próximos'; ?></h2>
    <div class="tec-toolbar">
      <a class="<?php echo s(tec_btn('ghost', 'sm')); ?>" <?php echo tec_nav_attrs($url(['todos' => $verTodos ? null : '1'])); ?>><?php echo $verTodos ? 'Solo vigentes' : 'Ver histórico y anulados'; ?></a>
      <?php if ($gestionar): ?><button type="button" class="<?php echo s(tec_btn('primary', 'sm')); ?>" data-tec-open="m-bloq"><?php echo tec_icon('plus'); ?>Nuevo bloqueo</button><?php endif; ?>
    </div>
  </div>
  <p class="tec-muted" style="margin:0 0 10px">Una furgoneta bloqueada no se puede asignar en esas fechas y dos bloqueos de la misma furgoneta no pueden solaparse. Si quien la lleva necesita otra, créale una asignación con una furgoneta libre.</p>
  <?php if (!$bloqs): ?><div class="tec-empty">No hay bloqueos <?php echo $verTodos ? '' : 'vigentes ni próximos'; ?>.</div><?php else: ?>
  <div class="tec-table-wrap"><table class="tec-table">
    <thead><tr><th>Furgoneta</th><th>Motivo</th><th>Descripción</th><th>Desde</th><th>Hasta</th><th>Técnico afectado</th><th>Estado</th><?php if ($gestionar): ?><th></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($bloqs as $b):
        $vig = (string) $b['estado'] === 'activo' && (string) $b['start_at'] <= $ahora && (string) $b['end_at'] > $ahora;
        $estTone = (string) $b['estado'] !== 'activo' ? ['Anulado', 'neutral'] : ($vig ? ['En curso', 'warning'] : ((string) $b['end_at'] < $ahora ? ['Finalizado', 'neutral'] : ['Programado', 'info']));
    ?>
      <tr>
        <td><strong style="font-family:ui-monospace,monospace"><?php echo s($b['matricula'] ?? 'Toda la flota'); ?></strong></td>
        <td><?php echo tec_badge($motivos[(string) $b['motivo']] ?? (string) $b['motivo'], in_array((string) $b['motivo'], ['averia', 'siniestro'], true) ? 'danger' : 'warning'); ?></td>
        <td><?php echo s((string) $b['descripcion']); ?></td>
        <td><?php echo s(tec_fecha_humana((string) $b['start_at'])); ?></td>
        <td><?php echo s(tec_fecha_humana((string) $b['end_at'])); ?></td>
        <td><?php echo s($tecNombre($b['tecnico_id'])); ?></td>
        <td><?php echo tec_badge($estTone[0], $estTone[1]); ?></td>
        <?php if ($gestionar): ?><td style="white-space:nowrap"><?php if ((string) $b['estado'] === 'activo' && (string) $b['end_at'] > $ahora): ?>
          <form data-tec-ajax hx-boost="false" method="post" action="<?php echo s($act('vehiculo_bloqueo_anular')); ?>" data-tec-confirm="¿Anular el bloqueo de <?php echo s($b['matricula'] ?? 'la flota'); ?>?" style="display:inline"><input type="hidden" name="id" value="<?php echo (int) $b['id']; ?>"><button type="submit" class="<?php echo s(tec_btn('ghost', 'sm')); ?>"><?php echo tec_icon('x'); ?>Anular</button></form>
        <?php endif; ?></td><?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<?php
/* ═════════════════════════════ ASIGNACIONES ═════════════════════════════ */
elseif ($tab === 'asignaciones'):
    $st = $pdo->prepare("SELECT a.*, v.matricula, v.nombre AS veh_nombre, t.nombre, t.apellidos, t.color FROM tec_vehiculo_asignaciones a
        JOIN tec_vehiculos v ON v.id = a.vehiculo_id LEFT JOIN tec_tecnicos t ON t.id = a.tecnico_id
        WHERE (a.estado = 'activa' AND a.end_at >= :a1) OR (a.estado <> 'activa' AND a.end_at >= :a2)
        ORDER BY CASE WHEN a.estado = 'activa' THEN 0 ELSE 1 END, a.start_at DESC LIMIT 300");
    $st->execute([':a1' => $ahora, ':a2' => date('Y-m-d H:i:s', strtotime('-30 days'))]);
    $asigs = $st->fetchAll(PDO::FETCH_ASSOC);
    // Furgonetas libres ahora (sin asignación vigente ni bloqueo) y técnicos sin furgoneta hoy.
    $libres = [];
    foreach ($vehsActivos as $v) {
        if (tec_veh_disponible($pdo, (int) $v['id'], $ahora, date('Y-m-d H:i:s', strtotime('+1 minute'))) === null) {
            $libres[] = $v;
        }
    }
    $conFurgo = [];
    foreach ($asigs as $a) {
        if ((string) $a['estado'] === 'activa' && (string) $a['start_at'] <= $ahora && (string) $a['end_at'] > $ahora) {
            $conFurgo[(int) $a['tecnico_id']] = true;
        }
    }
    $bloqueadasHoy = array_filter($vehsActivos, static fn($v) => $v['bloqueo_hoy'] !== null);
?>
<div class="tec-split">
<section class="tec-card">
  <div class="tec-toolbar" style="justify-content:space-between;margin-bottom:10px">
    <h2 class="tec-card__title" style="margin:0"><?php echo tec_icon('swap'); ?> Asignaciones furgoneta ↔ técnico</h2>
    <?php if ($gestionar): ?><button type="button" class="<?php echo s(tec_btn('primary', 'sm')); ?>" data-tec-open="m-asig"><?php echo tec_icon('plus'); ?>Nueva asignación</button><?php endif; ?>
  </div>
  <?php if (!$asigs): ?><div class="tec-empty">No hay asignaciones vigentes.</div><?php else: ?>
  <div class="tec-table-wrap"><table class="tec-table">
    <thead><tr><th>Furgoneta</th><th>Técnico</th><th>Desde</th><th>Hasta</th><th class="num">Km salida</th><th>Motivo</th><th>Estado</th><?php if ($gestionar): ?><th></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($asigs as $a):
        $activa = (string) $a['estado'] === 'activa';
        $vig = $activa && (string) $a['start_at'] <= $ahora && (string) $a['end_at'] > $ahora;
        $eb = !$activa ? [(string) $a['estado'] === 'anulada' ? 'Anulada' : 'Cerrada', 'neutral'] : ($vig ? ['Vigente hoy', 'success'] : ['Programada', 'info']);
    ?>
      <tr>
        <td><strong style="font-family:ui-monospace,monospace"><?php echo s($a['matricula']); ?></strong></td>
        <td><span class="tec-dot" style="background:<?php echo s($a['color'] ?: '#64748b'); ?>"></span> <?php echo s(trim($a['nombre'] . ' ' . $a['apellidos'])); ?></td>
        <td><?php echo s(tec_fecha_humana((string) $a['start_at'])); ?></td>
        <td><?php echo s(tec_fecha_humana((string) $a['end_at'])); ?></td>
        <td class="num"><?php echo $a['km_salida'] !== null ? s(tec_fmt_num((int) $a['km_salida'], 0)) : '—'; ?><?php echo $a['km_llegada'] !== null ? '<br><span class="tec-muted">→ ' . s(tec_fmt_num((int) $a['km_llegada'], 0)) . '</span>' : ''; ?></td>
        <td><?php echo s((string) $a['motivo']); ?></td>
        <td><?php echo tec_badge($eb[0], $eb[1]); ?></td>
        <?php if ($gestionar): ?><td><?php if ($activa): ?>
          <button type="button" class="<?php echo s(tec_btn('ghost', 'sm')); ?>" data-tec-open="m-cerrar" data-tec-prefill='<?php echo s(tec_json(['id' => (int) $a['id'], '_titulo' => $a['matricula'] . ' · ' . trim($a['nombre'] . ' ' . $a['apellidos']), '_futura' => !$vig && (string) $a['start_at'] > $ahora ? 1 : 0])); ?>'><?php echo tec_icon('check'); ?><?php echo $vig ? 'Cerrar' : 'Anular'; ?></button>
        <?php endif; ?></td><?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
<aside class="tec-grid" style="align-content:start">
  <section class="tec-card">
    <h3 class="tec-card__title"><?php echo tec_icon('truck'); ?> Furgonetas libres ahora</h3>
    <?php if (!$libres): ?><p class="tec-muted" style="margin:0">Todas las furgonetas están asignadas o bloqueadas. Para una sustitución, cierra antes otra asignación.</p><?php else: ?>
    <ul style="margin:0;padding:0;list-style:none;display:grid;gap:6px">
      <?php foreach ($libres as $v): ?><li style="display:flex;justify-content:space-between;gap:8px;align-items:center"><span><strong style="font-family:ui-monospace,monospace"><?php echo s($v['matricula']); ?></strong> <span class="tec-muted"><?php echo s($v['nombre']); ?></span></span>
        <?php if ($gestionar): ?><button type="button" class="<?php echo s(tec_btn('secondary', 'sm')); ?>" data-tec-open="m-asig" data-tec-prefill='<?php echo s(tec_json(['vehiculo_id' => (int) $v['id'], 'km_salida' => (int) $v['km_actual']])); ?>'>Asignar</button><?php endif; ?></li><?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </section>
  <section class="tec-card">
    <h3 class="tec-card__title"><?php echo tec_icon('alert'); ?> Furgonetas paradas hoy</h3>
    <?php if (!$bloqueadasHoy): ?><p class="tec-muted" style="margin:0">Ninguna furgoneta bloqueada hoy.</p><?php else: ?>
    <ul style="margin:0;padding:0;list-style:none;display:grid;gap:6px;font-size:13px">
      <?php foreach ($bloqueadasHoy as $v): ?><li><strong style="font-family:ui-monospace,monospace"><?php echo s($v['matricula']); ?></strong> · <?php echo s($motivos[(string) $v['bloqueo_hoy']['motivo']] ?? 'Bloqueo'); ?> hasta <?php echo s(tec_fecha_humana((string) $v['bloqueo_hoy']['end_at'])); ?><?php if ($v['tecnico_nombre'] !== ''): ?><br><span class="tec-muted"><?php echo s($v['tecnico_nombre']); ?> necesita sustituta</span><?php endif; ?></li><?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </section>
  <section class="tec-card">
    <h3 class="tec-card__title"><?php echo tec_icon('users'); ?> Técnicos sin furgoneta hoy</h3>
    <?php $sin = array_filter($tecs, static fn($t) => !isset($conFurgo[(int) $t['id']]) && (string) $t['estado'] === 'activo'); ?>
    <?php if (!$sin): ?><p class="tec-muted" style="margin:0">Todos los técnicos activos tienen furgoneta.</p><?php else: ?>
      <p style="margin:0;font-size:13px"><?php echo s(implode(', ', array_map('tec_tecnico_nombre', $sin))); ?></p>
    <?php endif; ?>
  </section>
</aside>
</div>

<?php
/* ═════════════════════════════ PARTES DIARIOS ═════════════════════════════ */
elseif ($tab === 'partes'):
    $pd = tec_date((string) ($_GET['desde'] ?? '')) ?: date('Y-m-d', strtotime('-6 days'));
    $ph = tec_date((string) ($_GET['hasta'] ?? '')) ?: $hoy;
    if ($ph < $pd) {
        [$pd, $ph] = [$ph, $pd];
    }
    if ((strtotime($ph) - strtotime($pd)) > 62 * 86400) {
        $pd = date('Y-m-d', strtotime($ph . ' -62 days'));
    }
    $ptec = (int) ($_GET['tecnico_id'] ?? 0);
    $sql = 'SELECT j.*, v.matricula FROM tec_vehiculo_jornadas j LEFT JOIN tec_vehiculos v ON v.id = j.vehiculo_id WHERE j.fecha BETWEEN :d1 AND :d2';
    $p = [':d1' => $pd, ':d2' => $ph];
    if ($ptec > 0) {
        $sql .= ' AND j.tecnico_id = :t';
        $p[':t'] = $ptec;
    }
    $st = $pdo->prepare($sql);
    $st->execute($p);
    $filas = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $j) {
        $filas[(string) $j['fecha'] . '|' . (int) $j['tecnico_id']]['parte'] = $j;
    }
    $uids = [];
    foreach ($tecs as $t) {
        if ((int) $t['user_id'] > 0 && ($ptec <= 0 || (int) $t['id'] === $ptec)) {
            $uids[(int) $t['user_id']] = (int) $t['id'];
        }
    }
    $fich = tec_veh_fichajes($pdo, array_keys($uids), $pd, $ph);
    foreach ($fich as $uid => $dias) {
        foreach ($dias as $dia => $f) {
            if ($f['entrada'] !== null || (int) $f['minutos'] > 0) {
                $filas[$dia . '|' . $uids[$uid]]['fich'] = $f;
            }
        }
    }
    krsort($filas);
    $kpi = ['partes' => 0, 'km' => 0, 'sin_parte' => 0, 'sin_fich' => 0];
    foreach ($filas as $k => $f) {
        [$dia, $tid] = explode('|', $k);
        $j = $f['parte'] ?? null;
        $fc = $f['fich'] ?? null;
        $tieneUser = isset($tecs[(int) $tid]) && (int) $tecs[(int) $tid]['user_id'] > 0;
        if ($j) {
            $kpi['partes']++;
            if ($j['km_inicio'] !== null && $j['km_fin'] !== null) {
                $kpi['km'] += (int) $j['km_fin'] - (int) $j['km_inicio'];
            }
        }
        if ($fc && !$j) {
            $filas[$k]['estado'] = $dia === $hoy ? ['Fichado · parte pendiente', 'info', ''] : ['Fichó sin parte', 'warning', 'tec-row-warn'];
            $kpi['sin_parte'] += $dia === $hoy ? 0 : 1;
        } elseif ($j && !$fc) {
            $filas[$k]['estado'] = $tieneUser ? ['Parte sin fichaje', 'danger', 'tec-row-err'] : ['Sin usuario de fichador', 'neutral', ''];
            $kpi['sin_fich'] += $tieneUser ? 1 : 0;
        } elseif ($j && $j['km_fin'] === null) {
            $filas[$k]['estado'] = ['Falta km final', 'warning', 'tec-row-warn'];
        } else {
            $filas[$k]['estado'] = ['Correcto', 'success', ''];
        }
    }
?>
<section class="tec-kpis">
  <div class="tec-kpi"><div class="tec-kpi__label">Partes en el rango</div><div class="tec-kpi__value"><?php echo $kpi['partes']; ?></div><div class="tec-kpi__sub"><?php echo s(tec_fecha_humana($pd) . ' – ' . tec_fecha_humana($ph)); ?></div></div>
  <div class="tec-kpi"><div class="tec-kpi__label">Km recorridos</div><div class="tec-kpi__value"><?php echo s(tec_fmt_num($kpi['km'], 0)); ?></div><div class="tec-kpi__sub">según partes completos</div></div>
  <div class="tec-kpi"><div class="tec-kpi__label">Fichó sin parte</div><div class="tec-kpi__value"><?php echo $kpi['sin_parte']; ?></div><div class="tec-kpi__sub">días con jornada fichada sin km</div></div>
  <div class="tec-kpi"><div class="tec-kpi__label">Parte sin fichaje</div><div class="tec-kpi__value"><?php echo $kpi['sin_fich']; ?></div><div class="tec-kpi__sub">km registrados sin fichar ese día</div></div>
</section>
<section class="tec-card">
  <form class="tec-toolbar" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" style="margin-bottom:10px;justify-content:space-between">
    <div class="tec-toolbar">
      <input type="hidden" name="view" value="tec_vehiculos"><input type="hidden" name="tab" value="partes">
      <div><?php echo $lbl('Desde', 'p-desde'); ?><input id="p-desde" type="date" name="desde" value="<?php echo s($pd); ?>" class="<?php echo s(tec_field('text', 'sm', 'inline')); ?>"></div>
      <div><?php echo $lbl('Hasta', 'p-hasta'); ?><input id="p-hasta" type="date" name="hasta" value="<?php echo s($ph); ?>" class="<?php echo s(tec_field('text', 'sm', 'inline')); ?>"></div>
      <div><?php echo $lbl('Técnico', 'p-tec'); ?><select id="p-tec" name="tecnico_id" class="<?php echo s(tec_field('select', 'sm', 'inline')); ?>"><?php echo $optTec($tecs, $ptec, 'Todos'); ?></select></div>
      <button type="submit" class="<?php echo s(tec_btn('secondary', 'sm')); ?>"><?php echo tec_icon('search'); ?>Filtrar</button>
    </div>
    <?php if ($gestionar): ?><button type="button" class="<?php echo s(tec_btn('primary', 'sm')); ?>" data-tec-open="m-jornada"><?php echo tec_icon('plus'); ?>Registrar parte</button><?php endif; ?>
  </form>
  <p class="tec-muted" style="margin:0 0 10px">La entrada y la salida salen del <strong>fichador del CRM</strong> (solo lectura). Se marca en ámbar el día que el técnico fichó pero no dio los km, y en rojo el parte de km sin fichaje ese día.</p>
  <?php if (!$filas): ?><div class="tec-empty">Sin partes ni fichajes en el rango.</div><?php else: ?>
  <div class="tec-table-wrap"><table class="tec-table">
    <thead><tr><th>Fecha</th><th>Técnico</th><th>Furgoneta</th><th class="num">Km inicio</th><th class="num">Km fin</th><th class="num">Recorridos</th><th>Fichaje (entrada – salida)</th><th class="num">Horas fichadas</th><th>Estado</th><?php if ($gestionar): ?><th></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($filas as $k => $f):
        [$dia, $tid] = explode('|', $k);
        $j = $f['parte'] ?? null;
        $fc = $f['fich'] ?? null;
        $t = $tecs[(int) $tid] ?? null;
        $vehDef = $j ? (int) $j['vehiculo_id'] : (int) ($t['vehiculo_id'] ?? 0);
        $rec = $j && $j['km_inicio'] !== null && $j['km_fin'] !== null ? (int) $j['km_fin'] - (int) $j['km_inicio'] : null;
        $e = $f['estado'];
        $pref = ['tecnico_id' => (int) $tid, 'fecha' => $dia, 'vehiculo_id' => $vehDef, 'km_inicio' => $j['km_inicio'] ?? '', 'km_fin' => $j['km_fin'] ?? '', 'incidencias' => $j['incidencias'] ?? ''];
    ?>
      <tr class="<?php echo s($e[2]); ?>">
        <td style="white-space:nowrap"><?php echo s(tec_dia_semana($dia) . ' ' . tec_fecha_humana($dia)); ?></td>
        <td><?php echo s($t ? tec_tecnico_nombre($t) : '#' . $tid); ?></td>
        <td><?php echo s($j['matricula'] ?? ($vehs[$vehDef]['matricula'] ?? '—')); ?></td>
        <td class="num"><?php echo $j && $j['km_inicio'] !== null ? s(tec_fmt_num((int) $j['km_inicio'], 0)) : '—'; ?></td>
        <td class="num"><?php echo $j && $j['km_fin'] !== null ? s(tec_fmt_num((int) $j['km_fin'], 0)) : '—'; ?></td>
        <td class="num"><?php echo $rec !== null ? '<strong>' . s(tec_fmt_num($rec, 0)) . '</strong>' : '—'; ?></td>
        <td><?php
            if ($fc && ($fc['entrada'] || $fc['salida'])) {
                echo s(($fc['entrada'] ? substr($fc['entrada'], 11, 5) : '¿?') . ' – ' . ($fc['salida'] ? substr($fc['salida'], 11, 5) : ($dia === $hoy ? 'trabajando' : '¿?')));
            } elseif ($fc) {
                echo '<span class="tec-muted">resumen diario</span>';
            } elseif ($j && ($j['entrada_at'] || $j['salida_at'])) {
                echo '<span class="tec-muted" title="Copiado en el parte">' . s(substr((string) $j['entrada_at'], 11, 5) . ' – ' . substr((string) $j['salida_at'], 11, 5)) . '</span>';
            } else {
                echo '<span class="tec-muted">—</span>';
            }
        ?></td>
        <td class="num"><?php echo $fc && $fc['minutos'] !== null ? s(tec_fmt_num($fc['minutos'] / 60, 1)) . ' h' : '—'; ?></td>
        <td><?php echo tec_badge($e[0], $e[1]); ?></td>
        <?php if ($gestionar): ?><td><button type="button" class="<?php echo s(tec_btn('ghost', 'sm')); ?>" data-tec-open="m-jornada" data-tec-prefill='<?php echo s(tec_json($pref)); ?>'><?php echo tec_icon($j ? 'edit' : 'plus'); ?><?php echo $j ? 'Editar' : 'Parte'; ?></button></td><?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<?php
/* ═════════════════════════════ COMBUSTIBLE ═════════════════════════════ */
elseif ($tab === 'combustible'):
    $cveh = (int) ($_GET['vehiculo_id'] ?? 0);
    $sql = 'SELECT c.*, v.matricula FROM tec_combustible c JOIN tec_vehiculos v ON v.id = c.vehiculo_id WHERE c.fecha BETWEEN :d1 AND :d2';
    $p = [':d1' => $mesIni, ':d2' => $mesFin];
    if ($cveh > 0) {
        $sql .= ' AND c.vehiculo_id = :v';
        $p[':v'] = $cveh;
    }
    $st = $pdo->prepare($sql . ' ORDER BY c.fecha DESC, c.id DESC');
    $st->execute($p);
    $reps = $st->fetchAll(PDO::FETCH_ASSOC);
    $tl = array_sum(array_map(static fn($r) => (float) $r['litros'], $reps));
    $ti = array_sum(array_map(static fn($r) => (int) $r['importe_cents'], $reps));
    $consumoIni = date('Y-m-01', strtotime($mesIni . ' -2 months'));
    $consumo = tec_veh_consumo($pdo, $consumoIni, $mesFin, $cveh);
    $cm = array_values(array_filter($consumo, static fn($r) => $r['mes'] === $mesSel && $r['l100'] !== null));
    $l100 = $cm ? array_sum(array_column($cm, 'l100')) / count($cm) : null;
?>
<section class="tec-kpis">
  <div class="tec-kpi"><div class="tec-kpi__label">Litros <?php echo s($mesSel); ?></div><div class="tec-kpi__value"><?php echo s(tec_fmt_num($tl, 1)); ?> l</div><div class="tec-kpi__sub"><?php echo count($reps); ?> repostajes</div></div>
  <div class="tec-kpi"><div class="tec-kpi__label">Importe</div><div class="tec-kpi__value"><?php echo s(tec_money($ti)); ?></div><div class="tec-kpi__sub"><?php echo $tl > 0 ? s(tec_fmt_num($ti / 100 / $tl, 3)) . ' €/l medio' : '—'; ?></div></div>
  <div class="tec-kpi"><div class="tec-kpi__label">Consumo medio flota</div><div class="tec-kpi__value"><?php echo $l100 !== null ? s(tec_fmt_num($l100, 1)) . ' l/100' : '—'; ?></div><div class="tec-kpi__sub">media de furgonetas con km informados</div></div>
</section>
<section class="tec-card">
  <form class="tec-toolbar" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" style="margin-bottom:10px;justify-content:space-between">
    <div class="tec-toolbar">
      <input type="hidden" name="view" value="tec_vehiculos"><input type="hidden" name="tab" value="combustible">
      <div><?php echo $lbl('Mes', 'c-mes'); ?><input id="c-mes" type="month" name="mes" value="<?php echo s($mesSel); ?>" class="<?php echo s(tec_field('text', 'sm', 'inline')); ?>"></div>
      <div><?php echo $lbl('Furgoneta', 'c-veh'); ?><select id="c-veh" name="vehiculo_id" class="<?php echo s(tec_field('select', 'sm', 'inline')); ?>"><?php echo $optVeh($vehs, $cveh, 'Todas'); ?></select></div>
      <button type="submit" class="<?php echo s(tec_btn('secondary', 'sm')); ?>"><?php echo tec_icon('search'); ?>Filtrar</button>
    </div>
    <div class="tec-toolbar">
      <a class="<?php echo s(tec_btn('ghost', 'sm')); ?>" hx-boost="false" target="_blank" rel="noopener" href="<?php echo s($act('vehiculos_export', ['tipo' => 'consumo', 'desde' => $consumoIni, 'hasta' => $mesFin])); ?>"><?php echo tec_icon('download'); ?>Excel consumo</a>
      <?php if ($gestionar): ?><button type="button" class="<?php echo s(tec_btn('primary', 'sm')); ?>" data-tec-open="m-comb"><?php echo tec_icon('plus'); ?>Nuevo repostaje</button><?php endif; ?>
    </div>
  </form>
  <?php if (!$reps): ?><div class="tec-empty">Sin repostajes en <?php echo s($mesSel); ?>.</div><?php else: ?>
  <div class="tec-table-wrap"><table class="tec-table">
    <thead><tr><th>Fecha</th><th>Furgoneta</th><th>Técnico</th><th class="num">Litros</th><th class="num">Importe</th><th class="num">€/l</th><th class="num">Km</th><th>Estación</th><th>Tarjeta</th><th>Ticket</th><?php if ($gestionar): ?><th></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($reps as $r): $l = (float) $r['litros']; ?>
      <tr>
        <td><?php echo s(tec_fecha_humana((string) $r['fecha'])); ?></td>
        <td><strong style="font-family:ui-monospace,monospace"><?php echo s($r['matricula']); ?></strong></td>
        <td><?php echo s($tecNombre($r['tecnico_id'])); ?></td>
        <td class="num"><?php echo s(tec_fmt_num($l)); ?></td>
        <td class="num"><?php echo s(tec_money((int) $r['importe_cents'])); ?></td>
        <td class="num"><?php echo $l > 0 ? s(tec_fmt_num((int) $r['importe_cents'] / 100 / $l, 3)) : '—'; ?></td>
        <td class="num"><?php echo $r['km'] !== null ? s(tec_fmt_num((int) $r['km'], 0)) : '—'; ?></td>
        <td><?php echo s((string) $r['estacion']); ?></td>
        <td><?php echo s((string) $r['tarjeta']); ?></td>
        <td><?php if (!empty($r['ticket_path'])): ?><a class="<?php echo s(tec_btn('ghost', 'sm')); ?>" hx-boost="false" target="_blank" rel="noopener" href="<?php echo s($act('combustible_ticket', ['id' => (int) $r['id']])); ?>"><?php echo tec_icon('camera'); ?>Ver</a><?php else: ?><span class="tec-muted">—</span><?php endif; ?></td>
        <?php if ($gestionar): ?><td><?php echo $delForm('combustible_eliminar', (int) $r['id'], '¿Eliminar el repostaje de ' . $r['matricula'] . ' del ' . tec_fecha_humana((string) $r['fecha']) . '?'); ?></td><?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr><th colspan="3">Total</th><th class="num"><?php echo s(tec_fmt_num($tl)); ?></th><th class="num"><?php echo s(tec_money($ti)); ?></th><th colspan="<?php echo $gestionar ? 6 : 5; ?>"></th></tr></tfoot>
  </table></div>
  <?php endif; ?>
</section>
<section class="tec-card">
  <h2 class="tec-card__title"><?php echo tec_icon('fuel'); ?> Consumo por furgoneta y mes</h2>
  <p class="tec-muted" style="margin:0 0 10px">Km recorridos = km del último repostaje del mes − km del último repostaje anterior. Si no hay repostaje anterior, se usa el primero del mes y no se cuentan sus litros (llenado inicial). €/km = importe / km.</p>
  <?php if (!$consumo): ?><div class="tec-empty">Sin datos de consumo.</div><?php else: ?>
  <div class="tec-table-wrap"><table class="tec-table">
    <thead><tr><th>Mes</th><th>Furgoneta</th><th class="num">Repostajes</th><th class="num">Litros</th><th class="num">Importe</th><th class="num">Km</th><th class="num">l/100 km</th><th class="num">€/km</th></tr></thead>
    <tbody>
    <?php foreach ($consumo as $r): ?>
      <tr>
        <td><?php echo s($r['mes']); ?></td>
        <td><strong style="font-family:ui-monospace,monospace"><?php echo s($r['matricula']); ?></strong> <span class="tec-muted"><?php echo s($r['nombre']); ?></span></td>
        <td class="num"><?php echo (int) $r['repostajes']; ?></td>
        <td class="num"><?php echo s(tec_fmt_num($r['litros'])); ?></td>
        <td class="num"><?php echo s(tec_money($r['importe_cents'])); ?></td>
        <td class="num"><?php echo s(tec_fmt_num($r['km'], 0)); ?></td>
        <td class="num"><?php echo $r['l100'] !== null ? '<strong>' . s(tec_fmt_num($r['l100'], 1)) . '</strong>' : '—'; ?></td>
        <td class="num"><?php echo $r['eur_km'] !== null ? s(tec_fmt_num($r['eur_km'], 3)) . ' €' : '—'; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<?php
/* ═════════════════════════════ GASTOS ═════════════════════════════ */
else:
    $gtec = (int) ($_GET['tecnico_id'] ?? 0);
    $sql = 'SELECT g.*, v.matricula FROM tec_gastos g LEFT JOIN tec_vehiculos v ON v.id = g.vehiculo_id WHERE g.fecha BETWEEN :d1 AND :d2';
    $p = [':d1' => $mesIni, ':d2' => $mesFin];
    if ($gtec > 0) {
        $sql .= ' AND g.tecnico_id = :t';
        $p[':t'] = $gtec;
    }
    $st = $pdo->prepare($sql . ' ORDER BY g.fecha DESC, g.id DESC');
    $st->execute($p);
    $gastos = $st->fetchAll(PDO::FETCH_ASSOC);
    $conceptos = tec_gasto_conceptos();
    $porConcepto = [];
    foreach ($gastos as $g) {
        $porConcepto[(string) $g['concepto']] = ($porConcepto[(string) $g['concepto']] ?? 0) + (int) $g['importe_cents'];
    }
    arsort($porConcepto);
    $totG = array_sum($porConcepto);
?>
<section class="tec-kpis">
  <div class="tec-kpi"><div class="tec-kpi__label">Gastos <?php echo s($mesSel); ?></div><div class="tec-kpi__value"><?php echo s(tec_money($totG)); ?></div><div class="tec-kpi__sub"><?php echo count($gastos); ?> apuntes</div></div>
  <?php foreach (array_slice($porConcepto, 0, 3, true) as $c => $imp): ?>
  <div class="tec-kpi"><div class="tec-kpi__label"><?php echo s($conceptos[$c] ?? $c); ?></div><div class="tec-kpi__value"><?php echo s(tec_money($imp)); ?></div><div class="tec-kpi__sub"><?php echo $totG > 0 ? (int) round($imp / $totG * 100) : 0; ?> % del mes</div></div>
  <?php endforeach; ?>
</section>
<section class="tec-card">
  <form class="tec-toolbar" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" style="margin-bottom:10px;justify-content:space-between">
    <div class="tec-toolbar">
      <input type="hidden" name="view" value="tec_vehiculos"><input type="hidden" name="tab" value="gastos">
      <div><?php echo $lbl('Mes', 'g-mes'); ?><input id="g-mes" type="month" name="mes" value="<?php echo s($mesSel); ?>" class="<?php echo s(tec_field('text', 'sm', 'inline')); ?>"></div>
      <div><?php echo $lbl('Técnico', 'g-tec'); ?><select id="g-tec" name="tecnico_id" class="<?php echo s(tec_field('select', 'sm', 'inline')); ?>"><?php echo $optTec($tecs, $gtec, 'Todos'); ?></select></div>
      <button type="submit" class="<?php echo s(tec_btn('secondary', 'sm')); ?>"><?php echo tec_icon('search'); ?>Filtrar</button>
    </div>
    <?php if ($gestionar): ?><button type="button" class="<?php echo s(tec_btn('primary', 'sm')); ?>" data-tec-open="m-gasto"><?php echo tec_icon('plus'); ?>Nuevo gasto</button><?php endif; ?>
  </form>
  <?php if (!$gastos): ?><div class="tec-empty">Sin gastos en <?php echo s($mesSel); ?>.</div><?php else: ?>
  <div class="tec-table-wrap"><table class="tec-table">
    <thead><tr><th>Fecha</th><th>Concepto</th><th>Técnico</th><th>Furgoneta</th><th class="num">Importe</th><th>Notas</th><?php if ($gestionar): ?><th></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($gastos as $g): ?>
      <tr>
        <td><?php echo s(tec_fecha_humana((string) $g['fecha'])); ?></td>
        <td><?php echo tec_badge($conceptos[(string) $g['concepto']] ?? (string) $g['concepto'], in_array((string) $g['concepto'], ['reparacion', 'multa'], true) ? 'warning' : 'neutral'); ?></td>
        <td><?php echo s($tecNombre($g['tecnico_id'])); ?></td>
        <td><?php echo s((string) ($g['matricula'] ?? '—')); ?></td>
        <td class="num"><?php echo s(tec_money((int) $g['importe_cents'])); ?></td>
        <td><?php echo s((string) $g['notas']); ?></td>
        <?php if ($gestionar): ?><td><?php echo $delForm('gasto_eliminar', (int) $g['id'], '¿Eliminar este gasto de ' . tec_money((int) $g['importe_cents']) . '?'); ?></td><?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr><th colspan="4">Total</th><th class="num"><?php echo s(tec_money($totG)); ?></th><th colspan="<?php echo $gestionar ? 2 : 1; ?>"></th></tr></tfoot>
  </table></div>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($gestionar):
    $dtIni = $hoy . 'T08:00';
    $dtFin = $hoy . 'T18:00';
?>
<!-- ───── Modal vehículo ───── -->
<div class="tec-modal" id="m-veh" hidden role="dialog" aria-modal="true" aria-labelledby="m-veh-t">
  <div class="tec-modal__dialog">
    <form data-tec-ajax hx-boost="false" method="post" action="<?php echo s($act('vehiculo_guardar')); ?>" id="f-veh">
      <div class="tec-modal__head"><h2 id="m-veh-t" style="margin:0;font-size:16px;font-weight:700">Nuevo vehículo</h2><button type="button" class="<?php echo s(tec_btn('ghost', 'sm', true)); ?>" data-tec-close aria-label="Cerrar"><?php echo tec_icon('x'); ?></button></div>
      <div class="tec-modal__body">
        <input type="hidden" name="id" value="">
        <div class="tec-form-grid">
          <div><?php echo $lbl('Matrícula *', 'fv-mat'); ?><input id="fv-mat" name="matricula" required maxlength="20" class="<?php echo s(tec_field('text', 'md', 'block', 'mono')); ?>" placeholder="1234 ABC"></div>
          <div><?php echo $lbl('Nombre interno', 'fv-nom'); ?><input id="fv-nom" name="nombre" maxlength="80" class="<?php echo s(tec_field()); ?>" placeholder="Furgo 16"></div>
          <div><?php echo $lbl('Marca', 'fv-mar'); ?><input id="fv-mar" name="marca" maxlength="80" class="<?php echo s(tec_field()); ?>"></div>
          <div><?php echo $lbl('Modelo', 'fv-mod'); ?><input id="fv-mod" name="modelo" maxlength="80" class="<?php echo s(tec_field()); ?>"></div>
          <div><?php echo $lbl('Año', 'fv-anio'); ?><input id="fv-anio" name="anio" type="number" min="1980" max="2100" class="<?php echo s(tec_field()); ?>"></div>
          <div><?php echo $lbl('Combustible', 'fv-comb'); ?><select id="fv-comb" name="combustible" class="<?php echo s(tec_field('select')); ?>"><?php foreach (tec_combustibles() as $k => $c): ?><option value="<?php echo s($k); ?>"><?php echo s($c); ?></option><?php endforeach; ?></select></div>
          <div><?php echo $lbl('Km actuales', 'fv-km'); ?><input id="fv-km" name="km_actual" inputmode="numeric" class="<?php echo s(tec_field()); ?>"></div>
          <div><?php echo $lbl('Renting mensual (€)', 'fv-rent'); ?><input id="fv-rent" name="renting_mensual" inputmode="decimal" class="<?php echo s(tec_field()); ?>" placeholder="0,00"></div>
          <div><?php echo $lbl('Próxima ITV', 'fv-itv'); ?><input id="fv-itv" name="itv_fecha" type="date" class="<?php echo s(tec_field()); ?>"></div>
          <div><?php echo $lbl('Vencimiento seguro', 'fv-seg'); ?><input id="fv-seg" name="seguro_fecha" type="date" class="<?php echo s(tec_field()); ?>"></div>
          <div><?php echo $lbl('Próxima revisión', 'fv-rev'); ?><input id="fv-rev" name="revision_fecha" type="date" class="<?php echo s(tec_field()); ?>"></div>
          <div><?php echo $lbl('Revisión a los km', 'fv-revkm'); ?><input id="fv-revkm" name="revision_km" inputmode="numeric" class="<?php echo s(tec_field()); ?>"></div>
          <div><?php echo $lbl('Estado', 'fv-est'); ?><select id="fv-est" name="estado" class="<?php echo s(tec_field('select')); ?>"><?php foreach ($estadosVeh as $k => $e): ?><option value="<?php echo s($k); ?>"><?php echo s($e['label']); ?></option><?php endforeach; ?></select></div>
          <div data-veh-solo-alta><?php echo $lbl('Asignar a técnico desde hoy', 'fv-tec'); ?><select id="fv-tec" name="tecnico_inicial" class="<?php echo s(tec_field('select')); ?>"><?php echo $optTec($tecs, 0, 'Sin asignar'); ?></select><p class="<?php echo s(tec_help('sm')); ?>">Crea su asignación habitual. Después, en «Asignaciones».</p></div>
        </div>
        <div style="margin-top:12px"><?php echo $lbl('Notas', 'fv-notas'); ?><textarea id="fv-notas" name="notas" rows="2" class="<?php echo s(tec_field('textarea')); ?>"></textarea></div>
        <p class="<?php echo s(tec_help('sm')); ?>">Al dar de alta el vehículo se crea su almacén de furgoneta (subalmacén del principal).</p>
      </div>
      <div class="tec-modal__foot"><button type="button" class="<?php echo s(tec_btn('secondary')); ?>" data-tec-close>Cancelar</button><button type="submit" class="<?php echo s(tec_btn('primary')); ?>">Guardar</button></div>
    </form>
  </div>
</div>

<!-- ───── Modal bloqueo ───── -->
<div class="tec-modal" id="m-bloq" hidden role="dialog" aria-modal="true" aria-labelledby="m-bloq-t">
  <div class="tec-modal__dialog">
    <form data-tec-ajax hx-boost="false" method="post" action="<?php echo s($act('vehiculo_bloqueo')); ?>">
      <div class="tec-modal__head"><h2 id="m-bloq-t" style="margin:0;font-size:16px;font-weight:700">Bloquear furgoneta</h2><button type="button" class="<?php echo s(tec_btn('ghost', 'sm', true)); ?>" data-tec-close aria-label="Cerrar"><?php echo tec_icon('x'); ?></button></div>
      <div class="tec-modal__body"><div class="tec-form-grid">
        <div><?php echo $lbl('Furgoneta *', 'fb-veh'); ?><select id="fb-veh" name="vehiculo_id" required class="<?php echo s(tec_field('select')); ?>"><?php echo $optVeh($vehsActivos); ?></select></div>
        <div><?php echo $lbl('Motivo *', 'fb-mot'); ?><select id="fb-mot" name="motivo" class="<?php echo s(tec_field('select')); ?>"><?php foreach ($motivos as $k => $m): ?><option value="<?php echo s($k); ?>"><?php echo s($m); ?></option><?php endforeach; ?></select></div>
        <div><?php echo $lbl('Desde *', 'fb-ini'); ?><input id="fb-ini" name="start_at" type="datetime-local" required value="<?php echo s($dtIni); ?>" class="<?php echo s(tec_field()); ?>"></div>
        <div><?php echo $lbl('Hasta *', 'fb-fin'); ?><input id="fb-fin" name="end_at" type="datetime-local" required value="<?php echo s($dtFin); ?>" class="<?php echo s(tec_field()); ?>"></div>
      </div>
      <div style="margin-top:12px"><?php echo $lbl('Descripción', 'fb-desc'); ?><input id="fb-desc" name="descripcion" maxlength="190" class="<?php echo s(tec_field()); ?>" placeholder="Cambio de embrague, ITV periódica…"></div></div>
      <div class="tec-modal__foot"><button type="button" class="<?php echo s(tec_btn('secondary')); ?>" data-tec-close>Cancelar</button><button type="submit" class="<?php echo s(tec_btn('primary')); ?>">Bloquear</button></div>
    </form>
  </div>
</div>

<!-- ───── Modal asignación ───── -->
<div class="tec-modal" id="m-asig" hidden role="dialog" aria-modal="true" aria-labelledby="m-asig-t">
  <div class="tec-modal__dialog">
    <form data-tec-ajax hx-boost="false" method="post" action="<?php echo s($act('vehiculo_asignar')); ?>">
      <div class="tec-modal__head"><h2 id="m-asig-t" style="margin:0;font-size:16px;font-weight:700">Asignar furgoneta a técnico</h2><button type="button" class="<?php echo s(tec_btn('ghost', 'sm', true)); ?>" data-tec-close aria-label="Cerrar"><?php echo tec_icon('x'); ?></button></div>
      <div class="tec-modal__body"><div class="tec-form-grid">
        <div><?php echo $lbl('Furgoneta *', 'fa-veh'); ?><select id="fa-veh" name="vehiculo_id" required class="<?php echo s(tec_field('select')); ?>"><?php echo $optVeh($vehsActivos); ?></select></div>
        <div><?php echo $lbl('Técnico *', 'fa-tec'); ?><select id="fa-tec" name="tecnico_id" required class="<?php echo s(tec_field('select')); ?>"><?php echo $optTec($tecs); ?></select></div>
        <div><?php echo $lbl('Desde *', 'fa-ini'); ?><input id="fa-ini" name="start_at" type="datetime-local" required value="<?php echo s($hoy . 'T07:00'); ?>" class="<?php echo s(tec_field()); ?>"></div>
        <div><?php echo $lbl('Hasta *', 'fa-fin'); ?><input id="fa-fin" name="end_at" type="datetime-local" required value="<?php echo s($hoy . 'T20:00'); ?>" class="<?php echo s(tec_field()); ?>"></div>
        <div><?php echo $lbl('Km de salida', 'fa-km'); ?><input id="fa-km" name="km_salida" inputmode="numeric" class="<?php echo s(tec_field()); ?>"></div>
        <div><?php echo $lbl('Motivo', 'fa-mot'); ?><input id="fa-mot" name="motivo" maxlength="190" class="<?php echo s(tec_field()); ?>" placeholder="Sustituta mientras la suya está en taller"></div>
      </div>
      <p class="<?php echo s(tec_help('sm')); ?>">No se puede asignar una furgoneta bloqueada ni solapar dos asignaciones de la misma furgoneta. Si la asignación está vigente hoy, se actualiza la furgoneta del técnico y el responsable de su almacén.</p></div>
      <div class="tec-modal__foot"><button type="button" class="<?php echo s(tec_btn('secondary')); ?>" data-tec-close>Cancelar</button><button type="submit" class="<?php echo s(tec_btn('primary')); ?>">Asignar</button></div>
    </form>
  </div>
</div>

<!-- ───── Modal cerrar asignación ───── -->
<div class="tec-modal" id="m-cerrar" hidden role="dialog" aria-modal="true" aria-labelledby="m-cerrar-t">
  <div class="tec-modal__dialog" style="max-width:460px">
    <form data-tec-ajax hx-boost="false" method="post" action="<?php echo s($act('vehiculo_asignacion_cerrar')); ?>">
      <div class="tec-modal__head"><h2 id="m-cerrar-t" style="margin:0;font-size:16px;font-weight:700">Cerrar asignación</h2><button type="button" class="<?php echo s(tec_btn('ghost', 'sm', true)); ?>" data-tec-close aria-label="Cerrar"><?php echo tec_icon('x'); ?></button></div>
      <div class="tec-modal__body">
        <input type="hidden" name="id" value="">
        <p style="margin:0 0 10px;font-weight:600" data-prefill-text="_titulo"></p>
        <div><?php echo $lbl('Km de llegada', 'fc-km'); ?><input id="fc-km" name="km_llegada" inputmode="numeric" class="<?php echo s(tec_field()); ?>"></div>
        <p class="<?php echo s(tec_help('sm')); ?>">Si la asignación ya empezó, termina ahora; si es futura, se anula.</p>
      </div>
      <div class="tec-modal__foot"><button type="button" class="<?php echo s(tec_btn('secondary')); ?>" data-tec-close>Cancelar</button><button type="submit" class="<?php echo s(tec_btn('primary')); ?>">Cerrar asignación</button></div>
    </form>
  </div>
</div>

<!-- ───── Modal parte diario ───── -->
<div class="tec-modal" id="m-jornada" hidden role="dialog" aria-modal="true" aria-labelledby="m-jornada-t">
  <div class="tec-modal__dialog">
    <form data-tec-ajax hx-boost="false" method="post" action="<?php echo s($act('vehiculo_jornada_guardar')); ?>">
      <div class="tec-modal__head"><h2 id="m-jornada-t" style="margin:0;font-size:16px;font-weight:700">Parte diario de furgoneta</h2><button type="button" class="<?php echo s(tec_btn('ghost', 'sm', true)); ?>" data-tec-close aria-label="Cerrar"><?php echo tec_icon('x'); ?></button></div>
      <div class="tec-modal__body"><div class="tec-form-grid">
        <div><?php echo $lbl('Técnico *', 'fj-tec'); ?><select id="fj-tec" name="tecnico_id" required class="<?php echo s(tec_field('select')); ?>"><?php echo $optTec($tecs); ?></select></div>
        <div><?php echo $lbl('Fecha *', 'fj-f'); ?><input id="fj-f" name="fecha" type="date" required max="<?php echo s($hoy); ?>" value="<?php echo s($hoy); ?>" class="<?php echo s(tec_field()); ?>"></div>
        <div><?php echo $lbl('Furgoneta', 'fj-veh'); ?><select id="fj-veh" name="vehiculo_id" class="<?php echo s(tec_field('select')); ?>"><?php echo $optVeh($vehs, 0, 'La que tenga asignada'); ?></select></div>
        <div><?php echo $lbl('Km inicio *', 'fj-ki'); ?><input id="fj-ki" name="km_inicio" inputmode="numeric" class="<?php echo s(tec_field()); ?>"></div>
        <div><?php echo $lbl('Km fin', 'fj-kf'); ?><input id="fj-kf" name="km_fin" inputmode="numeric" class="<?php echo s(tec_field()); ?>"></div>
      </div>
      <div style="margin-top:12px"><?php echo $lbl('Incidencias', 'fj-inc'); ?><textarea id="fj-inc" name="incidencias" rows="2" class="<?php echo s(tec_field('textarea')); ?>"></textarea></div>
      <p class="<?php echo s(tec_help('sm')); ?>">La entrada y la salida se copian del fichador del CRM si el técnico fichó ese día.</p></div>
      <div class="tec-modal__foot"><button type="button" class="<?php echo s(tec_btn('secondary')); ?>" data-tec-close>Cancelar</button><button type="submit" class="<?php echo s(tec_btn('primary')); ?>">Guardar parte</button></div>
    </form>
  </div>
</div>

<!-- ───── Modal repostaje ───── -->
<div class="tec-modal" id="m-comb" hidden role="dialog" aria-modal="true" aria-labelledby="m-comb-t">
  <div class="tec-modal__dialog">
    <form data-tec-ajax hx-boost="false" method="post" enctype="multipart/form-data" action="<?php echo s($act('combustible_guardar')); ?>">
      <div class="tec-modal__head"><h2 id="m-comb-t" style="margin:0;font-size:16px;font-weight:700">Nuevo repostaje</h2><button type="button" class="<?php echo s(tec_btn('ghost', 'sm', true)); ?>" data-tec-close aria-label="Cerrar"><?php echo tec_icon('x'); ?></button></div>
      <div class="tec-modal__body"><div class="tec-form-grid">
        <div><?php echo $lbl('Furgoneta *', 'fk-veh'); ?><select id="fk-veh" name="vehiculo_id" required class="<?php echo s(tec_field('select')); ?>"><?php echo $optVeh($vehs); ?></select></div>
        <div><?php echo $lbl('Técnico', 'fk-tec'); ?><select id="fk-tec" name="tecnico_id" class="<?php echo s(tec_field('select')); ?>"><?php echo $optTec($tecs, 0, 'El de la furgoneta'); ?></select></div>
        <div><?php echo $lbl('Fecha *', 'fk-f'); ?><input id="fk-f" name="fecha" type="date" required value="<?php echo s($hoy); ?>" class="<?php echo s(tec_field()); ?>"></div>
        <div><?php echo $lbl('Litros', 'fk-l'); ?><input id="fk-l" name="litros" inputmode="decimal" class="<?php echo s(tec_field()); ?>" placeholder="45,30"></div>
        <div><?php echo $lbl('Importe (€) *', 'fk-i'); ?><input id="fk-i" name="importe" inputmode="decimal" required class="<?php echo s(tec_field()); ?>" placeholder="68,90"></div>
        <div><?php echo $lbl('Km del cuentakilómetros', 'fk-km'); ?><input id="fk-km" name="km" inputmode="numeric" class="<?php echo s(tec_field()); ?>"></div>
        <div><?php echo $lbl('Estación', 'fk-e'); ?><input id="fk-e" name="estacion" maxlength="120" class="<?php echo s(tec_field()); ?>"></div>
        <div><?php echo $lbl('Tarjeta', 'fk-t'); ?><input id="fk-t" name="tarjeta" maxlength="40" class="<?php echo s(tec_field()); ?>" placeholder="SOLRED-…"></div>
        <div><?php echo $lbl('Foto del ticket', 'fk-tk'); ?><input id="fk-tk" name="ticket" type="file" accept="image/*,application/pdf" capture="environment" class="<?php echo s(tec_field()); ?>"></div>
      </div>
      <div style="margin-top:12px"><?php echo $lbl('Notas', 'fk-n'); ?><input id="fk-n" name="notas" maxlength="255" class="<?php echo s(tec_field()); ?>"></div></div>
      <div class="tec-modal__foot"><button type="button" class="<?php echo s(tec_btn('secondary')); ?>" data-tec-close>Cancelar</button><button type="submit" class="<?php echo s(tec_btn('primary')); ?>">Guardar repostaje</button></div>
    </form>
  </div>
</div>

<!-- ───── Modal gasto ───── -->
<div class="tec-modal" id="m-gasto" hidden role="dialog" aria-modal="true" aria-labelledby="m-gasto-t">
  <div class="tec-modal__dialog">
    <form data-tec-ajax hx-boost="false" method="post" action="<?php echo s($act('gasto_guardar')); ?>">
      <div class="tec-modal__head"><h2 id="m-gasto-t" style="margin:0;font-size:16px;font-weight:700">Nuevo gasto</h2><button type="button" class="<?php echo s(tec_btn('ghost', 'sm', true)); ?>" data-tec-close aria-label="Cerrar"><?php echo tec_icon('x'); ?></button></div>
      <div class="tec-modal__body"><div class="tec-form-grid">
        <div><?php echo $lbl('Concepto *', 'fg-c'); ?><select id="fg-c" name="concepto" required class="<?php echo s(tec_field('select')); ?>"><?php foreach (tec_gasto_conceptos() as $k => $c): ?><option value="<?php echo s($k); ?>"><?php echo s($c); ?></option><?php endforeach; ?></select></div>
        <div><?php echo $lbl('Fecha *', 'fg-f'); ?><input id="fg-f" name="fecha" type="date" required value="<?php echo s($hoy); ?>" class="<?php echo s(tec_field()); ?>"></div>
        <div><?php echo $lbl('Importe (€) *', 'fg-i'); ?><input id="fg-i" name="importe" inputmode="decimal" required class="<?php echo s(tec_field()); ?>"></div>
        <div><?php echo $lbl('Técnico', 'fg-t'); ?><select id="fg-t" name="tecnico_id" class="<?php echo s(tec_field('select')); ?>"><?php echo $optTec($tecs, 0, '—'); ?></select></div>
        <div><?php echo $lbl('Furgoneta', 'fg-v'); ?><select id="fg-v" name="vehiculo_id" class="<?php echo s(tec_field('select')); ?>"><?php echo $optVeh($vehs, 0, '—'); ?></select></div>
      </div>
      <div style="margin-top:12px"><?php echo $lbl('Notas', 'fg-n'); ?><input id="fg-n" name="notas" maxlength="255" class="<?php echo s(tec_field()); ?>"></div>
      <p class="<?php echo s(tec_help('sm')); ?>">Indica técnico, furgoneta o ambos: el gasto se imputa al técnico en el Dashboard de rentabilidad.</p></div>
      <div class="tec-modal__foot"><button type="button" class="<?php echo s(tec_btn('secondary')); ?>" data-tec-close>Cancelar</button><button type="submit" class="<?php echo s(tec_btn('primary')); ?>">Guardar gasto</button></div>
    </form>
  </div>
</div>
<?php endif; ?>

<script data-fragment-script="huerta-tec-vehiculos">
(function () {
    var root = document.querySelector('[data-module-root="huerta_erp"][data-tec-view="tec_vehiculos"]');
    if (!root || root.dataset.vehInit === '1') { return; }
    root.dataset.vehInit = '1';

    function fill(form, data) {
        Object.keys(data || {}).forEach(function (k) {
            var el = form.querySelector('[name="' + k + '"]');
            if (el && el.type !== 'file') { el.value = data[k] === null || data[k] === undefined ? '' : String(data[k]); }
            var txt = form.querySelector('[data-prefill-text="' + k + '"]');
            if (txt) { txt.textContent = String(data[k] || ''); }
        });
    }
    // Rellena el modal ANTES de que el kit lo abra (fase de captura).
    if (!window.__tecVehPrefill) {
        window.__tecVehPrefill = true;
        document.addEventListener('click', function (e) {
            var b = e.target.closest && e.target.closest('[data-module-root="huerta_erp"] [data-tec-prefill][data-tec-open]');
            if (!b) { return; }
            var m = document.getElementById(b.getAttribute('data-tec-open'));
            var f = m && m.querySelector('form');
            if (!f) { return; }
            f.reset();
            try { fill(f, JSON.parse(b.getAttribute('data-tec-prefill') || '{}')); } catch (err) {}
        }, true);
        document.addEventListener('click', function (e) {
            var nuevo = e.target.closest && e.target.closest('[data-module-root="huerta_erp"] [data-veh-nuevo]');
            var edit = e.target.closest && e.target.closest('[data-module-root="huerta_erp"] [data-veh-edit]');
            if (!nuevo && !edit) { return; }
            var m = document.getElementById('m-veh'); var f = m && m.querySelector('form');
            if (!f) { return; }
            f.reset(); f.querySelector('[name="id"]').value = '';
            var soloAlta = f.querySelector('[data-veh-solo-alta]');
            if (edit) {
                var d = {}; try { d = JSON.parse(edit.getAttribute('data-veh-edit') || '{}'); } catch (err) {}
                fill(f, d);
                m.querySelector('h2').textContent = 'Editar ' + (d.matricula || 'vehículo');
                if (soloAlta) { soloAlta.hidden = true; }
            } else {
                m.querySelector('h2').textContent = 'Nuevo vehículo';
                if (soloAlta) { soloAlta.hidden = false; }
            }
            window.tecModal.open('m-veh');
        });
    }

    // Calendario (FullCalendar del core)
    var cal = document.getElementById('tec-veh-cal');
    if (cal && cal.dataset.init !== '1') {
        cal.dataset.init = '1';
        var feed = cal.getAttribute('data-feed');
        var selVeh = document.getElementById('tec-cal-veh');
        var chk = document.getElementById('tec-cal-todas');
        var extra = function () { return (selVeh && selVeh.value ? '&vehiculo_id=' + encodeURIComponent(selVeh.value) : '') + (chk && chk.checked ? '&todas=1' : ''); };
        var fail = function (msg) { cal.innerHTML = '<div class="tec-empty" role="alert">' + msg + '</div>'; };
        var load = (window.FullCalendar && window.FullCalendar.Calendar) ? Promise.resolve() : (window.CRMAssetLoader && window.CRMAssetLoader.load ? window.CRMAssetLoader.load('fullCalendar') : Promise.reject(new Error('sin loader')));
        load.then(function () {
            if (!window.FullCalendar || !window.FullCalendar.Calendar) { fail('El calendario no está disponible.'); return; }
            cal.innerHTML = '';
            var movil = window.matchMedia('(max-width: 767px)').matches;
            var fc = new window.FullCalendar.Calendar(cal, {
                locale: 'es', firstDay: 1, height: 'auto', dayMaxEvents: 4, nowIndicator: true,
                initialView: movil ? 'listWeek' : 'dayGridMonth',
                headerToolbar: { left: 'prev,next today', center: 'title', right: movil ? 'listWeek,dayGridMonth' : 'dayGridMonth,timeGridWeek,listWeek' },
                buttonText: { today: 'Hoy', month: 'Mes', week: 'Semana', list: 'Lista' },
                allDayText: 'Todo el día', noEventsText: 'Sin eventos',
                eventTimeFormat: { hour: '2-digit', minute: '2-digit', hour12: false },
                events: function (info, ok, ko) {
                    window.tecGet(feed + '&start=' + info.startStr.slice(0, 10) + '&end=' + info.endStr.slice(0, 10) + extra()).then(function (r) {
                        if (r && r.ok === false && r.error) { window.tecToast(r.error, 'error'); }
                        ok((r && r.events) || []);
                    }).catch(ko);
                },
                eventDidMount: function (i) { var p = i.event.extendedProps || {}; i.el.title = i.event.title + (p.motivo ? ' — ' + p.motivo : ''); },
                eventClick: function (i) { var p = i.event.extendedProps || {}; if (p.url) { i.jsEvent.preventDefault(); window.tecGo(p.url); } }
            });
            fc.render();
            [selVeh, chk].forEach(function (n) { if (n) { n.addEventListener('change', function () { fc.refetchEvents(); }); } });
        }).catch(function () { fail('No se pudo cargar el calendario del CRM.'); });
    }
})();
</script>
<?php
tec_shell_close();
