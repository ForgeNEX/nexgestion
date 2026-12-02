<?php
/**
 * NEX Obras · gob_seguimientos (Seguimientos comerciales) — PIPELINE de ventas (kanban + tabla).
 * KANBAN por etapas gobs_etapas_pipeline (Contacto → Visita/Medición → Presupuesto
 * → Negociación → Firma; COMPARTIDAS entre los tres pipelines de negocio) con
 * cards draggables (cliente, tipo, importe, agente, tareas pendientes, días en
 * etapa desde etapa_desde; borde ámbar si supera el umbral configurable
 * gob_pipeline_dias_estancado = cuello de botella). El drop hace fetch a
 * opp_move SIN cabecera HX-Request (el router responde JSON) y revierte con
 * alert si !ok — patrón docuinmo. Toggle kanban/tabla/funnel (Alpine), tabs de
 * pipeline por tipo de negocio (obra/reserva/presupuesto, filtra
 * gob_oportunidades.tipo_pipeline), filtros agente/tipo/importe mínimo, KPIs,
 * export y modal de alta/edición (opp_save) con mini-panel CRUD de tareas
 * (gob_opp_tareas). Botón «Revisar oportunidades estancadas» abre un listado
 * bajo demanda (gobs_pipeline_estancadas). Ganada → ofrece crear presupuesto
 * (opp_presupuesto, HX-Redirect al detalle) o preventa; perdida abre un modal
 * que pide MOTIVO del catálogo configurable gobs_motivos_perdida() + detalle
 * libre opcional (opp_estado), y el Funnel incluye el desglose de motivos
 * (gobs_motivos_perdida_stats) para la analítica de conversión.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
gob_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$urlFn = fn(array $over = [], array $remove = []) => gob_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

// Etapas + ensure de esquema (tipo_pipeline, historial, tareas) — cacheado por request.
$etapas = gobs_etapas_pipeline();
gobs_pipeline_v2_ensure($pdo);
$diasEstancado = gobs_pipeline_dias_estancado();

// ── Pipeline por tipo de negocio (obra/reserva/presupuesto) ──────────────────
// DECISIÓN: las etapas del Kanban se comparten entre los tres tipos (ver nota
// en gobs_tipos_pipeline() de lib.php); solo cambia el FILTRO de oportunidades.
$pipelinesCat = gobs_tipos_pipeline();
$pipe = (string)($_GET['pipe'] ?? 'obra');
if (!isset($pipelinesCat[$pipe])) $pipe = array_key_first($pipelinesCat) ?? 'obra';

// ── Filtros → WHERE + chips ───────────────────────────────────────────────────
$where = 'o.tipo_pipeline = ?'; $params = [$pipe]; $chips = [];
$ag = (int)($_GET['ag'] ?? 0);
if ($ag > 0) { $where .= ' AND o.agente_id = ?'; $params[] = $ag; $chips[] = ['k' => 'ag', 'label' => 'Agente: ' . (gob_users_options()[$ag] ?? ('#' . $ag))]; }
$tipo = (string)($_GET['tipo'] ?? '');
if (isset(gob_tipos_obra()[$tipo])) { $where .= ' AND o.tipo_obra = ?'; $params[] = $tipo; $chips[] = ['k' => 'tipo', 'label' => 'Tipo: ' . gob_type_label($tipo)]; }
$imp = gob_dec($_GET['imp'] ?? null);
if ($imp !== null && $imp > 0) { $where .= ' AND o.importe_estimado >= ?'; $params[] = $imp; $chips[] = ['k' => 'imp', 'label' => 'Importe ≥ ' . gob_money($imp)]; }

$st = $pdo->prepare("SELECT o.*, c.name AS cliente, l.nombre AS lead_nombre,
                             (SELECT COUNT(*) FROM gob_opp_tareas t WHERE t.oportunidad_id = o.id AND t.completada = 0) AS tareas_pendientes
                       FROM gob_oportunidades o
                       LEFT JOIN clients c ON c.id = o.client_id
                       LEFT JOIN gob_leads l ON l.id = o.lead_id
                      WHERE $where
                      ORDER BY o.importe_estimado DESC, o.id DESC");
$st->execute($params);
$all = $st->fetchAll();

$usersOpt = gob_users_options();
$hoy      = time();

$abiertas = []; $porEtapa = array_fill_keys(array_keys($etapas), []);
$kValor = 0.0; $kEstancadas = 0; $kGanadas = 0; $kPerdidas = 0;
foreach ($all as &$o) {
    $desde = strtotime((string)$o['etapa_desde']) ?: $hoy;
    $o['dias_etapa'] = max(0, (int)floor(($hoy - $desde) / 86400));
    $o['quien'] = $o['cliente'] ?: ($o['lead_nombre'] ?: '—');
    if ($o['estado'] === 'abierta') {
        $abiertas[] = $o;
        $kValor += (float)$o['importe_estimado'];
        if ($o['dias_etapa'] > $diasEstancado) $kEstancadas++;
        if (isset($porEtapa[$o['etapa']])) $porEtapa[$o['etapa']][] = $o;
    } elseif ($o['estado'] === 'ganada') { $kGanadas++; }
    elseif ($o['estado'] === 'perdida') { $kPerdidas++; }
}
unset($o);
$kRatio = ($kGanadas + $kPerdidas) > 0 ? round($kGanadas / ($kGanadas + $kPerdidas) * 100) : null;

$clientesOpt = gob_clients_options();
$funnel = gobs_funnel($pdo);
// Analítica de pérdidas del pipeline activo (bloque del Funnel)
$motivosPerdida = gobs_motivos_perdida_stats($pdo, $pipe);

// Card del kanban (HTML)
$cardFn = function (array $o) use ($usersOpt, $diasEstancado): string {
    $estancada = $o['dias_etapa'] > $diasEstancado;
    $agName = $usersOpt[(int)$o['agente_id']] ?? null;
    $pendientes = (int)($o['tareas_pendientes'] ?? 0);
    $json = s(json_encode(array_intersect_key($o, array_flip(['id', 'nombre', 'client_id', 'lead_id', 'tipo_obra', 'importe_estimado', 'etapa', 'prob_cierre', 'agente_id', 'tipo_pipeline'])), JSON_UNESCAPED_UNICODE));
    $h  = '<article draggable="true" data-gobs-card="1" data-id="' . (int)$o['id'] . '" data-etapa="' . s((string)$o['etapa']) . '"
             class="bg-white rounded-lg border ' . ($estancada ? 'border-amber-400 ring-1 ring-amber-200' : 'border-slate-200') . ' p-3 shadow-xs cursor-grab active:cursor-grabbing hover:shadow-md transition-shadow">';
    $h .= '<div class="flex items-start justify-between gap-1.5 mb-1.5">'
        . '<p class="text-[12.5px] font-semibold text-primary leading-snug">' . s((string)$o['nombre']) . '</p>'
        . '<button type="button" onclick=\'gobsOppEdit(' . $json . ')\' class="p-1 -m-1 rounded text-slate-400 hover:text-indigo-600 shrink-0" title="Editar"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button></div>';
    $h .= '<p class="text-[11.5px] text-secondary flex items-center gap-1 mb-1.5"><i data-lucide="user-round" class="w-3 h-3"></i>' . s((string)$o['quien']) . '</p>';
    $h .= '<div class="flex flex-wrap items-center gap-1.5 mb-2">' . gob_type_chip($o['tipo_obra'])
        . '<span class="text-[12px] font-bold text-slate-900">' . s(gob_money($o['importe_estimado'])) . '</span>'
        . ($pendientes > 0 ? '<span class="inline-flex items-center gap-1 text-[10.5px] font-semibold px-1.5 py-0.5 rounded-full border bg-indigo-50 text-indigo-700 border-indigo-200" title="Tareas pendientes"><i data-lucide="list-checks" class="w-3 h-3"></i>' . $pendientes . '</span>' : '') . '</div>';
    $h .= '<div class="flex items-center justify-between gap-1">';
    $h .= '<span class="inline-flex items-center gap-1 text-[10.5px] font-semibold px-1.5 py-0.5 rounded-full border '
        . ($estancada ? 'bg-amber-50 text-amber-700 border-amber-300' : 'bg-slate-50 text-slate-500 border-slate-200') . '" title="Días en la etapa actual">'
        . '<i data-lucide="' . ($estancada ? 'alarm-clock' : 'clock') . '" class="w-3 h-3"></i>' . (int)$o['dias_etapa'] . ' d'
        . ($estancada ? ' · cuello de botella' : '') . '</span>';
    $h .= '<div class="flex items-center gap-1">' . ($agName ? gob_avatar($agName, 'w-5 h-5') : '');
    $h .= '<button type="button" onclick="gobsOppGanada(' . (int)$o['id'] . ', ' . (int)($o['client_id'] ?: 0) . ')" class="p-1 rounded text-slate-400 hover:text-emerald-600 hover:bg-emerald-50" title="Marcar ganada"><i data-lucide="trophy" class="w-3.5 h-3.5"></i></button>';
    $h .= '<button type="button" onclick="gobsOppPerdida(' . (int)$o['id'] . ')" class="p-1 rounded text-slate-400 hover:text-red-600 hover:bg-red-50" title="Marcar perdida"><i data-lucide="thumbs-down" class="w-3.5 h-3.5"></i></button>';
    $h .= '<button type="button" onclick="gobsOppTarea(' . (int)$o['id'] . ')" class="p-1 rounded text-slate-400 hover:text-indigo-600 hover:bg-indigo-50" title="Tarea de seguimiento"><i data-lucide="calendar-plus" class="w-3.5 h-3.5"></i></button>';
    $h .= '</div></div></article>';
    return $h;
};

ob_start(); ?>
<div id="gobs-pipe-region" data-url="<?= s($urlFn()) ?>" data-dias-estancado="<?= (int)$diasEstancado ?>" x-data="{ mode: 'kanban' }">
  <!-- Selector de PIPELINE por tipo de negocio: filtra las oportunidades, las etapas se comparten -->
  <div id="gobs-guide-tipos" class="flex flex-wrap items-center gap-1.5 mb-3">
    <?php foreach ($pipelinesCat as $pk => $pv): $isPipe = $pk === $pipe; ?>
    <a href="#" hx-get="<?= s($urlFn(['pipe' => $pk])) ?>" hx-target="#gobs-pipe-region" hx-swap="outerHTML"
       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold transition-colors <?= $isPipe ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-surface text-secondary hover:bg-slate-50 border-slate-300' ?>">
      <i data-lucide="<?= s($pv['icon'] ?? 'circle') ?>" class="w-3.5 h-3.5"></i><?= s($pv['label']) ?>
    </a>
    <?php endforeach; ?>
  </div>

  <div id="gobs-guide-kpis"><?= gob_kpis([
      ['label' => 'Valor pipeline abierto', 'value' => gob_money($kValor), 'color' => 'indigo',  'icon' => 'euro'],
      ['label' => 'Oportunidades abiertas', 'value' => count($abiertas),  'color' => 'blue',    'icon' => 'filter'],
      ['label' => 'Estancadas >' . (int)$diasEstancado . ' días', 'value' => $kEstancadas, 'color' => 'amber', 'icon' => 'alarm-clock', 'sub' => 'Cuellos de botella'],
      ['label' => 'Ratio de conversión',    'value' => $kRatio === null ? '—' : $kRatio . '%', 'color' => 'emerald', 'icon' => 'trophy', 'sub' => $kGanadas . ' ganadas · ' . $kPerdidas . ' perdidas'],
  ], '#gobs-pipe-region', 'outerHTML') ?></div>

  <?= gob_chips($chips, $urlFn, '#gobs-pipe-region', 'router.php?view=gobs_pipeline') ?>

  <div class="flex items-center justify-between mb-3">
    <div id="gobs-guide-modos" class="inline-flex rounded-lg border border-slate-300 overflow-hidden">
      <button type="button" @click="mode='kanban'" :class="mode==='kanban' ? 'bg-slate-900 text-white' : 'bg-surface text-secondary hover:bg-slate-50'"
              class="px-3 py-1.5 text-[12px] font-semibold inline-flex items-center gap-1.5"><i data-lucide="kanban" class="w-3.5 h-3.5"></i>Kanban</button>
      <button type="button" @click="mode='tabla'" :class="mode==='tabla' ? 'bg-slate-900 text-white' : 'bg-surface text-secondary hover:bg-slate-50'"
              class="px-3 py-1.5 text-[12px] font-semibold inline-flex items-center gap-1.5 border-l border-slate-300"><i data-lucide="table" class="w-3.5 h-3.5"></i>Tabla</button>
      <button type="button" @click="mode='funnel'" :class="mode==='funnel' ? 'bg-slate-900 text-white' : 'bg-surface text-secondary hover:bg-slate-50'"
              class="px-3 py-1.5 text-[12px] font-semibold inline-flex items-center gap-1.5 border-l border-slate-300"><i data-lucide="filter" class="w-3.5 h-3.5"></i>Funnel</button>
    </div>
    <div class="flex items-center gap-2">
      <button type="button" id="gobs-guide-estancadas" onclick="gobsEstancadasOpen()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-amber-300 bg-amber-50 text-amber-700 text-[12px] font-semibold hover:bg-amber-100">
        <i data-lucide="alarm-clock" class="w-3.5 h-3.5"></i>Revisar oportunidades estancadas<?= $kEstancadas > 0 ? ' <span class="px-1.5 py-0.5 rounded-full bg-amber-600 text-white text-[10px] font-bold">' . $kEstancadas . '</span>' : '' ?></button>
      <p class="text-[11px] text-secondary hidden md:flex items-center gap-1"><i data-lucide="move" class="w-3 h-3"></i>Arrastra las cards entre etapas para avanzar la venta.</p>
    </div>
  </div>

  <!-- KANBAN -->
  <!-- Layout con estilos inline: el Tailwind compilado del core de producción no incluye
       las utilidades de grid/arbitrarias (grid-flow-col, auto-cols-[…]) y las columnas se apilaban. -->
  <div x-show="mode==='kanban'" id="gobs-kanban" class="pb-2" style="overflow-x:auto">
    <div style="display:flex;gap:12px;align-items:stretch">
      <?php foreach ($etapas as $ek => $em): $cards = $porEtapa[$ek]; $sumCol = array_sum(array_map(fn($c) => (float)$c['importe_estimado'], $cards));
          $col = gob_color_classes($em['color']); ?>
      <section data-gobs-col="1" data-etapa="<?= s($ek) ?>" class="bg-slate-50/80 rounded-xl border border-slate-200"
               style="display:flex;flex-direction:column;min-height:280px;flex:1 1 0;min-width:250px;max-width:340px">
        <header class="px-3 py-2.5 border-b border-slate-200 group">
          <p class="text-[11.5px] font-bold uppercase tracking-wide text-slate-600 flex items-center gap-1.5">
            <i data-lucide="<?= s($em['icon'] ?? 'circle') ?>" class="w-3.5 h-3.5 shrink-0 <?= $col['text'] ?>"></i><span class="leading-tight" style="overflow-wrap:break-word;min-width:0"><?= s($em['label']) ?></span>
            <span data-col-count="1" class="px-1.5 py-0.5 rounded-full bg-white border border-slate-200 text-[10px] font-bold text-slate-500 shrink-0"><?= count($cards) ?></span>
          </p>
          <div style="display:flex;align-items:center;justify-content:space-between;gap:4px;margin-top:4px">
            <span class="text-[10.5px] font-semibold text-slate-400 whitespace-nowrap"><?= s(gob_money($sumCol, ' €')) ?></span>
            <?php if (!empty($em['id'])): ?>
            <div class="flex items-center gap-0.5">
              <button type="button" onclick='gobsEtapaEdit(<?= s(json_encode(['id'=>$em['id'],'label'=>$em['label'],'color'=>$em['color'],'icon'=>$em['icon'],'orden'=>$em['orden'] ?? 0], JSON_UNESCAPED_UNICODE)) ?>)' class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Editar etapa"><i data-lucide="pencil" class="w-3 h-3"></i></button>
              <button type="button" onclick="gobsEtapaDelete(<?= (int)$em['id'] ?>, '<?= s(addslashes((string)$em['label'])) ?>')" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Eliminar etapa"><i data-lucide="trash-2" class="w-3 h-3"></i></button>
            </div>
            <?php endif; ?>
          </div>
        </header>
        <div data-gobs-col-body="1" class="p-2 space-y-2" style="flex:1 1 auto">
          <?php foreach ($cards as $o) echo $cardFn($o); ?>
          <?php if (!$cards): ?><p data-gobs-vacio="1" class="text-[11px] text-slate-400 text-center py-6">Sin oportunidades</p><?php endif; ?>
        </div>
      </section>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- TABLA -->
  <div x-show="mode==='tabla'" x-cloak id="gobs-guide-tabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= gob_th_plain('Oportunidad') ?><?= gob_th_plain('Cliente / lead') ?><?= gob_th_plain('Tipo') ?><?= gob_th_plain('Importe', 'right') ?>
        <?= gob_th_plain('Etapa') ?><?= gob_th_plain('Días', 'right') ?><?= gob_th_plain('Estado') ?><?= gob_th_plain('Agente') ?><?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$all) echo gob_empty(9, 'No hay oportunidades que coincidan con los filtros.', 'filter-x'); ?>
        <?php foreach ($all as $o): $estancada = $o['estado'] === 'abierta' && $o['dias_etapa'] > $diasEstancado;
            $json = s(json_encode(array_intersect_key($o, array_flip(['id', 'nombre', 'client_id', 'lead_id', 'tipo_obra', 'importe_estimado', 'etapa', 'prob_cierre', 'agente_id', 'tipo_pipeline'])), JSON_UNESCAPED_UNICODE)); ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40 <?= $o['estado'] !== 'abierta' ? 'opacity-70' : '' ?>">
          <td class="px-3 py-2 font-semibold text-primary"><?= s((string)$o['nombre']) ?>
            <?php if ($o['estado'] === 'perdida' && $o['motivo_perdida']): ?><div class="text-[11px] font-normal text-red-500" title="<?= s((string)($o['motivo_perdida_detalle'] ?? '')) ?>">Motivo: <?= s(gobs_motivo_perdida_label((string)$o['motivo_perdida'])) ?><?php if (!empty($o['motivo_perdida_detalle'])): ?> <i data-lucide="message-square" class="w-3 h-3 inline"></i><?php endif; ?></div><?php endif; ?></td>
          <td class="px-3 py-2 text-secondary text-[12px]"><?= s((string)$o['quien']) ?></td>
          <td class="px-3 py-2"><?= gob_type_chip($o['tipo_obra']) ?></td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= s(gob_money($o['importe_estimado'])) ?></td>
          <td class="px-3 py-2"><?= gob_badge($etapas, $o['etapa']) ?></td>
          <td class="px-3 py-2 text-right"><span class="<?= $estancada ? 'text-amber-600 font-bold' : 'text-secondary' ?> tabular-nums"><?= (int)$o['dias_etapa'] ?> d</span></td>
          <td class="px-3 py-2"><?= gob_badge(gobs_estados_oportunidad(), $o['estado']) ?></td>
          <td class="px-3 py-2 text-secondary text-[12px]"><?= s($usersOpt[(int)$o['agente_id']] ?? '—') ?></td>
          <td class="px-3 py-2">
            <div class="flex items-center justify-end gap-0.5">
              <button type="button" onclick='gobsOppEdit(<?= $json ?>)' class="p-1.5 rounded-md text-secondary hover:text-indigo-600 hover:bg-indigo-50" title="Editar"><i data-lucide="pencil" class="w-4 h-4"></i></button>
              <?php if ($o['estado'] === 'abierta'): ?>
              <button type="button" onclick="gobsOppGanada(<?= (int)$o['id'] ?>, <?= (int)($o['client_id'] ?: 0) ?>)" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Ganada"><i data-lucide="trophy" class="w-4 h-4"></i></button>
              <button type="button" onclick="gobsOppPerdida(<?= (int)$o['id'] ?>)" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Perdida"><i data-lucide="thumbs-down" class="w-4 h-4"></i></button>
              <?php else: ?>
              <button type="button" onclick="gobsOppReabrir(<?= (int)$o['id'] ?>)" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Reabrir"><i data-lucide="rotate-ccw" class="w-4 h-4"></i></button>
              <?php endif; ?>
              <button type="button" onclick="gobsOppDelete(<?= (int)$o['id'] ?>, '<?= s(addslashes((string)$o['nombre'])) ?>')" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Eliminar"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>

  <!-- FUNNEL: conversión entre etapas -->
  <div x-show="mode==='funnel'" x-cloak id="gobs-guide-funnel" class="bg-surface rounded-xl border border-slate-200 p-4">
    <div class="flex items-center justify-between mb-3">
      <p class="text-[12.5px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="filter" class="w-3.5 h-3.5 text-indigo-500"></i>Funnel de conversión — <?= s($pipelinesCat[$pipe]['label'] ?? $pipe) ?></p>
      <span class="text-[10.5px] text-slate-400"><?= $funnel['fuente'] === 'historial' ? 'Basado en el historial real de movimientos de etapa' : 'Aproximado por el estado actual (aún sin historial de movimientos)' ?></span>
    </div>
    <?php $maxEntradas = max(1, ...array_map(fn($e) => $e['entradas'], $funnel['etapas'] ?: [['entradas' => 0]])); ?>
    <div class="space-y-3">
      <?php foreach ($funnel['etapas'] as $i => $fe): $col = gob_color_classes($fe['color']); $pctBar = round($fe['entradas'] / $maxEntradas * 100); ?>
      <div>
        <div class="flex items-center justify-between mb-1">
          <p class="text-[12px] font-semibold text-slate-700 flex items-center gap-1.5"><i data-lucide="<?= s($fe['icon']) ?>" class="w-3.5 h-3.5 <?= $col['text'] ?>"></i><?= s($fe['label']) ?></p>
          <p class="text-[12px] font-bold text-slate-900 tabular-nums"><?= (int)$fe['entradas'] ?> oportunidades</p>
        </div>
        <div class="w-full h-2.5 rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full <?= $col['dot'] ?>" style="width:<?= max(3, $pctBar) ?>%"></div></div>
        <?php if ($fe['conversion_siguiente'] !== null): ?>
        <p class="text-[10.5px] text-secondary mt-1 flex items-center gap-1"><i data-lucide="arrow-down" class="w-3 h-3"></i>Conversión a «<?= s($funnel['etapas'][$i + 1]['label']) ?>»: <strong class="text-slate-700"><?= s(gob_pct($fe['conversion_siguiente'])) ?></strong></p>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>

    <!-- Desglose de MOTIVOS DE PÉRDIDA: por qué se cae el pipeline -->
    <div class="mt-5 pt-4 border-t border-slate-200">
      <div class="flex items-center justify-between mb-3">
        <p class="text-[12.5px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="thumbs-down" class="w-3.5 h-3.5 text-rose-500"></i>Motivos de pérdida</p>
        <span class="text-[10.5px] text-slate-400"><?= (int)$motivosPerdida['total'] ?> oportunidad(es) perdida(s) · <?= s(gob_money($motivosPerdida['importe'])) ?> no cerrados</span>
      </div>
      <?php if ($motivosPerdida['total'] === 0): ?>
      <p class="text-[11.5px] text-secondary flex items-center gap-1.5"><i data-lucide="info" class="w-3.5 h-3.5 text-slate-300"></i>Todavía no hay oportunidades perdidas en este pipeline: el desglose aparecerá al marcar la primera con su motivo.</p>
      <?php else: ?>
      <div class="space-y-2">
        <?php $maxMotivo = max(1, ...array_map(fn($m) => $m['n'], $motivosPerdida['motivos'])); ?>
        <?php foreach ($motivosPerdida['motivos'] as $mo): if ($mo['n'] === 0) continue; $mc = gob_color_classes($mo['color']); ?>
        <div>
          <div class="flex items-center justify-between mb-1">
            <p class="text-[12px] font-medium text-slate-700 flex items-center gap-1.5"><i data-lucide="<?= s($mo['icon']) ?>" class="w-3.5 h-3.5 <?= $mc['text'] ?>"></i><?= s($mo['label']) ?></p>
            <p class="text-[11.5px] text-slate-600 tabular-nums"><strong class="text-slate-900"><?= (int)$mo['n'] ?></strong> · <?= s(gob_pct($mo["pct"], 1)) ?> · <?= s(gob_money($mo['importe'])) ?></p>
          </div>
          <div class="w-full h-2 rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full <?= $mc['dot'] ?>" style="width:<?= max(3, (int)round($mo['n'] / $maxMotivo * 100)) ?>%"></div></div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php if ($motivosPerdida['libres']): ?>
      <p class="text-[10.5px] text-slate-400 mt-3 flex items-start gap-1"><i data-lucide="info" class="w-3 h-3 mt-0.5 shrink-0"></i><span>Agrupadas en «Otro»: <?= (int)count($motivosPerdida['libres']) ?> registro(s) anteriores al catálogo con motivo en texto libre (<?= s(implode(' · ', array_map(fn($l) => $l['texto'] . ' ×' . $l['n'], array_slice($motivosPerdida['libres'], 0, 5)))) ?>).</span></p>
      <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Seguimientos';
    $moduleHeroDescription = 'Gestión operativa de Seguimientos.';
    $moduleHeroActionsHtml = '';
    $__heroPartial = __DIR__ . '/../../../views/partials/module_hero.php';
    if (is_file($__heroPartial)) { include $__heroPartial; }
    else { echo '<div class="flex flex-wrap items-start justify-between gap-3 mb-4"><div><h1 class="text-xl font-bold text-slate-900">' . htmlspecialchars((string)$moduleHeroTitle, ENT_QUOTES, 'UTF-8') . '</h1>' . (!empty($moduleHeroDescription) ? '<p class="text-sm text-slate-500 mt-0.5">' . htmlspecialchars((string)$moduleHeroDescription, ENT_QUOTES, 'UTF-8') . '</p>' : '') . '</div><div class="flex flex-wrap items-center gap-2">' . ($moduleHeroActionsHtml ?? '') . '</div></div>'; }
?>
<div data-module-root="gob_seguimientos">
  <div id="gobs-guide-gear" class="flex justify-end mb-2"><?= gob_catalog_gear('gob_seguimientos') ?></div>
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <div class="flex flex-wrap items-center justify-end gap-2 mb-4">
    <span id="gobs-guide-export"><?= gob_export_menu('router.php?view=gobs_pipeline&action=gobs_opp_export', array_merge(['pipe' => $pipe], array_intersect_key($_GET, array_flip(['ag', 'tipo', 'imp'])))) ?></span>
    <button type="button" id="gobs-guide-nueva-etapa" onclick="gobsEtapaNew()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 text-[12.5px] font-semibold bg-surface text-secondary hover:bg-slate-50"><i data-lucide="columns-3" class="w-3.5 h-3.5"></i>Nueva etapa</button>
    <button type="button" id="gobs-guide-nueva-opp" onclick="gobsOppNew()" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> inline-flex"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva oportunidad</button>
    <?= gobs_guide_button('pipeline') ?>
  </div>

  <form id="gobs-guide-filtros" hx-get="router.php?view=gobs_pipeline" hx-target="#gobs-pipe-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=imp]"
        class="flex flex-wrap items-center gap-2 mb-4">
    <input type="hidden" name="partial" value="table">
    <select name="ag" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Agente: todos</option>
      <?php foreach ($usersOpt as $uid => $un): ?><option value="<?= (int)$uid ?>" <?= $ag === (int)$uid ? 'selected' : '' ?>><?= s($un) ?></option><?php endforeach; ?>
    </select>
    <select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Tipo de obra: todos</option>
      <?php foreach (gob_tipos_obra() as $k => $v): ?><option value="<?= $k ?>" <?= $tipo === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <div class="relative">
      <i data-lucide="euro" class="w-3.5 h-3.5 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input name="imp" value="<?= s((string)($_GET['imp'] ?? '')) ?>" inputmode="decimal" placeholder="Importe mínimo…"
             class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> w-40 pl-8 pr-2" style="padding-left:32px">
    </div>
  </form>

  <?= $region ?>

  <!-- Modal alta/edición de oportunidad -->
  <div id="gobs-opp-modal" class="hidden fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-2xl w-full my-8">
      <form hx-boost="false" id="gobs-opp-form" class="p-5" onsubmit="return gobsOppSubmit(event)">
        <input type="hidden" name="id">
        <input type="hidden" name="lead_id">
        <div class="flex items-center justify-between mb-4">
          <h3 id="gobs-opp-modal-title" class="text-[15px] font-bold text-slate-900">Nueva oportunidad</h3>
          <button type="button" onclick="gobsOppClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2"><?= gob_label('Nombre de la oportunidad', true) ?><input name="nombre" placeholder="Reforma integral piso Triana…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="nombre" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Cliente') ?><select name="client_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="">Sin cliente (solo lead)</option><?php foreach ($clientesOpt as $cid => $cn): ?><option value="<?= (int)$cid ?>"><?= s($cn) ?></option><?php endforeach; ?></select><p data-err="client_id" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Tipo de obra') ?><select name="tipo_obra" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php foreach (gob_tipos_obra() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select></div>
          <div><?= gob_label('Importe estimado (€)') ?><input name="importe_estimado" inputmode="decimal" placeholder="0,00" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Etapa') ?><select name="etapa" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php foreach ($etapas as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select><p data-err="etapa" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Probabilidad de cierre (%)') ?><input name="prob_cierre" inputmode="decimal" placeholder="0-100" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="prob_cierre" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Agente') ?><select name="agente_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="">Sin asignar</option><?php foreach ($usersOpt as $uid => $un): ?><option value="<?= (int)$uid ?>"><?= s($un) ?></option><?php endforeach; ?></select></div>
          <div><?= gob_label('Pipeline') ?><select name="tipo_pipeline" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php foreach ($pipelinesCat as $pk => $pv): ?><option value="<?= s($pk) ?>" <?= $pk === $pipe ? 'selected' : '' ?>><?= s($pv['label']) ?></option><?php endforeach; ?></select></div>
        </div>

        <!-- Mini-panel de TAREAS de la oportunidad (solo en edición) -->
        <div id="gobs-opp-tareas-panel" class="hidden mt-4 pt-4 border-t border-slate-200">
          <p class="text-[12px] font-semibold text-slate-600 mb-2 flex items-center gap-1.5"><i data-lucide="list-checks" class="w-3.5 h-3.5"></i>Tareas de seguimiento</p>
          <ul id="gobs-opp-tareas-list" class="space-y-1 mb-2"></ul>
          <div class="flex items-center gap-1.5">
            <input id="gobs-opp-tarea-titulo" placeholder="Nueva tarea…" class="flex-1 rounded-lg border border-slate-300 px-2.5 py-1.5 text-[12.5px]">
            <input id="gobs-opp-tarea-fecha" type="date" class="rounded-lg border border-slate-300 px-2.5 py-1.5 text-[12.5px]">
            <button type="button" onclick="gobsTareaAdd()" class="px-2.5 py-1.5 rounded-lg border border-slate-300 text-[12px] font-semibold text-secondary hover:bg-slate-50"><i data-lucide="plus" class="w-3.5 h-3.5"></i></button>
          </div>
        </div>

        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="gobsOppClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar oportunidad</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal de oportunidades ESTANCADAS (revisión bajo demanda) -->
  <div id="gobs-estancadas-modal" class="hidden fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-3xl w-full my-8">
      <div class="p-5">
        <div class="flex items-center justify-between mb-1">
          <h3 class="text-[15px] font-bold text-slate-900 flex items-center gap-1.5"><i data-lucide="alarm-clock" class="w-4 h-4 text-amber-600"></i>Oportunidades estancadas</h3>
          <button type="button" onclick="gobsEstancadasClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="flex items-center gap-2 mb-3">
          <p class="text-[12px] text-secondary">Oportunidades abiertas con más de</p>
          <input id="gobs-umbral-input" type="number" min="1" max="365" value="<?= (int)$diasEstancado ?>" class="w-16 rounded-lg border border-slate-300 px-2 py-1 text-[12px] text-center">
          <p class="text-[12px] text-secondary">días en su etapa actual.</p>
          <button type="button" onclick="gobsUmbralGuardar()" class="text-[11px] text-indigo-600 hover:underline">Guardar umbral</button>
        </div>
        <div class="overflow-x-auto border border-slate-200 rounded-lg">
          <table class="w-full text-[12.5px]">
            <thead class="bg-slate-50 border-b border-slate-200"><tr>
              <?= gob_th_plain('Oportunidad') ?><?= gob_th_plain('Cliente') ?><?= gob_th_plain('Etapa') ?><?= gob_th_plain('Días', 'right') ?><?= gob_th_plain('Agente') ?><?= gob_th_plain('Importe', 'right') ?>
            </tr></thead>
            <tbody id="gobs-estancadas-tbody"></tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <!-- Modal alta/edición de ETAPA del pipeline -->
  <div id="gobs-etapa-modal" class="hidden fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-lg w-full my-8">
      <form hx-boost="false" id="gobs-etapa-form" class="p-5" onsubmit="return gobsEtapaSubmit(event)">
        <input type="hidden" name="id">
        <div class="flex items-center justify-between mb-4">
          <h3 id="gobs-etapa-modal-title" class="text-[15px] font-bold text-slate-900">Nueva etapa</h3>
          <button type="button" onclick="gobsEtapaClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2"><?= gob_label('Nombre de la etapa', true) ?><input name="label" placeholder="Ej.: Cualificación…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="label" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Color') ?>
            <select name="color" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <?php foreach (['slate'=>'Gris','blue'=>'Azul','sky'=>'Celeste','indigo'=>'Índigo','violet'=>'Violeta','purple'=>'Púrpura','fuchsia'=>'Fucsia','teal'=>'Turquesa','emerald'=>'Esmeralda','lime'=>'Lima','yellow'=>'Amarillo','amber'=>'Ámbar','orange'=>'Naranja','red'=>'Rojo','rose'=>'Rosa'] as $ck => $cn): ?>
              <option value="<?= $ck ?>"><?= $cn ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div><?= gob_label('Icono') ?>
            <input name="icon" list="gobs-etapa-iconos" placeholder="phone, map-pin, flag…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
            <datalist id="gobs-etapa-iconos">
              <?php foreach (['phone','map-pin','calculator','handshake','pen-line','flag','star','target','clipboard-list','ruler','file-text','check-circle','users','clock','briefcase','circle'] as $ic): ?><option value="<?= $ic ?>"></option><?php endforeach; ?>
            </datalist>
            <p class="text-[11px] text-slate-400 mt-1">Nombre de icono <a href="https://lucide.dev/icons" target="_blank" hx-boost="false" class="underline">Lucide</a>.</p>
          </div>
          <div><?= gob_label('Orden') ?><input name="orden" type="number" min="0" step="1" placeholder="Auto (al final)" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div class="flex items-end">
            <div id="gobs-etapa-preview" class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border text-[12px] font-bold uppercase tracking-wide bg-slate-100 text-slate-600 border-slate-200">
              <i data-lucide="circle" class="w-3.5 h-3.5"></i><span>Vista previa</span>
            </div>
          </div>
        </div>
        <p class="text-[10.5px] text-slate-400 mt-3">Estas son las columnas del Kanban (etapas del pipeline). El estado ganada/perdida/abierta de cada oportunidad se gestiona aparte, en
          <a<?= gob_nav_attrs('router.php?view=gobc_config&tab=catalogos&tipo=seguimientos.estados_oportunidad') ?> class="text-indigo-600 underline">Configuración › Catálogos y listas › Estados de oportunidad</a>.</p>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="gobsEtapaClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar etapa</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal «marcar como PERDIDA»: motivo del catálogo configurable + detalle
       libre opcional. Sustituye al window.prompt de texto libre, que no se
       podía agregar en la analítica de conversión. -->
  <div id="gobs-perdida-modal" class="hidden fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-md w-full my-8">
      <form hx-boost="false" id="gobs-perdida-form" class="p-5" onsubmit="return gobsOppPerdidaSubmit(event)">
        <input type="hidden" name="id">
        <input type="hidden" name="estado" value="perdida">
        <div class="flex items-center justify-between mb-4">
          <h3 class="text-[15px] font-bold text-slate-900">Marcar oportunidad como perdida</h3>
          <button type="button" onclick="gobsOppPerdidaClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="space-y-3">
          <div>
            <?= gob_label('Motivo de la pérdida', true) ?>
            <select name="motivo_perdida" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <option value="">— Selecciona el motivo —</option>
              <?php foreach (gobs_motivos_perdida() as $mk => $mv): ?><option value="<?= s($mk) ?>"><?= s($mv['label']) ?></option><?php endforeach; ?>
            </select>
            <p data-err="motivo_perdida" class="text-[11px] text-red-600 mt-1 hidden"></p>
          </div>
          <div>
            <?= gob_label('Detalle (opcional)') ?>
            <textarea name="motivo_perdida_detalle" rows="3" placeholder="Contexto: competidor, diferencia de precio, fecha…" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea>
          </div>
        </div>
        <p class="text-[10.5px] text-slate-400 mt-3 flex items-center gap-1"><i data-lucide="pie-chart" class="w-3 h-3"></i>El motivo alimenta el desglose de pérdidas del Funnel. La lista se personaliza en
          <a<?= gob_nav_attrs('router.php?view=gobc_config&tab=catalogos&tipo=seguimientos.motivos_perdida') ?> class="text-indigo-600 underline">Configuración › Catálogos y listas</a>.</p>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="gobsOppPerdidaClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="px-3 py-1.5 rounded-lg text-[12.5px] font-semibold text-white bg-rose-600 hover:bg-rose-700">Marcar perdida</button>
        </div>
      </form>
    </div>
  </div>
</div>
<?= gob_shared_js() ?>
<script data-fragment-script="gobs-pipeline">
(function () {
  var URL = 'router.php?view=gobs_pipeline';
  var GOBS_HAS_PRESU    = <?= gob_module_active('gob_presupuestos') ? 'true' : 'false' ?>; // botón «crear presupuesto»
  var GOBS_HAS_PREVENTA = <?= gob_module_active('gob_reservas') ? 'true' : 'false' ?>;     // botón «registrar preventa»
  var GOBS_PIPE_ACTUAL  = <?= json_encode($pipe, JSON_UNESCAPED_UNICODE) ?>;               // pipeline activo (tab), default para altas nuevas

  // ── Drag & drop del kanban (se re-inicializa por región vía dataset, HTMX-safe) ──
  function initKanban() {
    var wrap = document.getElementById('gobs-kanban');
    if (!wrap || wrap.dataset.gobsInit === '1') return;
    wrap.dataset.gobsInit = '1';
    var dragging = null;
    var ph = document.createElement('div');
    ph.className = 'h-16 rounded-lg border-2 border-dashed border-indigo-300 bg-indigo-50/50';

    wrap.addEventListener('dragstart', function (e) {
      var card = e.target.closest && e.target.closest('[data-gobs-card="1"]');
      if (!card) return;
      dragging = card;
      card.classList.add('opacity-60');
      e.dataTransfer.effectAllowed = 'move';
    });
    wrap.addEventListener('dragend', function () {
      if (dragging) dragging.classList.remove('opacity-60');
      dragging = null;
      if (ph.parentNode) ph.parentNode.removeChild(ph);
    });
    wrap.querySelectorAll('[data-gobs-col="1"]').forEach(function (col) {
      var body = col.querySelector('[data-gobs-col-body="1"]');
      if (!body) return;
      col.addEventListener('dragover', function (e) {
        e.preventDefault();
        if (!dragging) return;
        var after = Array.prototype.find.call(body.querySelectorAll('[data-gobs-card="1"]'), function (el) {
          var r = el.getBoundingClientRect();
          return e.clientY < r.top + r.height / 2;
        });
        if (after) body.insertBefore(ph, after); else body.appendChild(ph);
      });
      col.addEventListener('drop', function (e) {
        e.preventDefault();
        if (!dragging) return;
        var card = dragging;
        var nueva = col.dataset.etapa || '';
        var vieja = card.dataset.etapa || '';
        var origParent = card.parentNode, origNext = card.nextSibling;
        if (ph.parentNode === body) body.insertBefore(card, ph); else body.appendChild(card);
        if (ph.parentNode) ph.parentNode.removeChild(ph);
        if (!nueva || nueva === vieja) return;

        var revert = function () { if (origParent) origParent.insertBefore(card, origNext); actualizarContadores(); };
        var fd = new FormData();
        fd.append('id', card.dataset.id);
        fd.append('etapa', nueva);
        // Fetch SIN cabecera HX-Request: el router emite JSON y revertimos si !ok
        fetch(URL + '&action=gobs_opp_move&ajax=1', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (j) {
            if (!j || !j.ok) { revert(); window.alert(j && j.msg ? j.msg : 'No se pudo mover la oportunidad.'); return; }
            card.dataset.etapa = nueva;
            actualizarContadores();
            if (j.msg) gobToast(j.msg);
          })
          .catch(function () { revert(); window.alert('Error de red: no se pudo mover la oportunidad.'); });
      });
    });
    function actualizarContadores() {
      wrap.querySelectorAll('[data-gobs-col="1"]').forEach(function (c) {
        var badge = c.querySelector('[data-col-count="1"]');
        var n = c.querySelectorAll('[data-gobs-card="1"]').length;
        if (badge) badge.textContent = n;
        var vacio = c.querySelector('[data-gobs-vacio="1"]');
        if (vacio) vacio.style.display = n > 0 ? 'none' : '';
      });
    }
  }
  initKanban();
  if (!window.__gobsPipeKanbanHook) {
    window.__gobsPipeKanbanHook = true;
    document.addEventListener('htmx:afterSwap', initKanban); // re-inicializa tras cada swap de la región
  }

  if (window.__gobsPipeInit) return;
  window.__gobsPipeInit = true;

  function modal() { return document.getElementById('gobs-opp-modal'); }
  function form()  { return document.getElementById('gobs-opp-form'); }
  function clearErrs() { form().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }

  window.gobsOppClose = function () { modal().classList.add('hidden'); };
  window.gobsOppNew = function () {
    var f = form(); f.reset(); f.elements['id'].value = ''; f.elements['lead_id'].value = '';
    if (f.elements['tipo_pipeline']) f.elements['tipo_pipeline'].value = GOBS_PIPE_ACTUAL;
    document.getElementById('gobs-opp-modal-title').textContent = 'Nueva oportunidad';
    var tp = document.getElementById('gobs-opp-tareas-panel'); if (tp) tp.classList.add('hidden');
    clearErrs(); modal().classList.remove('hidden');
    if (window.lucide) lucide.createIcons();
  };
  window.gobsOppEdit = function (d) {
    var f = form(); f.reset(); clearErrs();
    ['id', 'lead_id', 'nombre', 'client_id', 'tipo_obra', 'importe_estimado', 'etapa', 'prob_cierre', 'agente_id', 'tipo_pipeline'].forEach(function (k) {
      if (f.elements[k] && d[k] != null) f.elements[k].value = d[k];
    });
    document.getElementById('gobs-opp-modal-title').textContent = 'Editar oportunidad';
    modal().classList.remove('hidden');
    var tp = document.getElementById('gobs-opp-tareas-panel');
    if (tp && d.id) { tp.classList.remove('hidden'); gobsTareasLoad(d.id); }
    else if (tp) { tp.classList.add('hidden'); }
    if (window.lucide) lucide.createIcons();
  };

  // ── Tareas de la oportunidad (mini-panel del modal) ─────────────────────────
  function tareasListEl() { return document.getElementById('gobs-opp-tareas-list'); }
  window.gobsTareasLoad = function (oppId) {
    var ul = tareasListEl(); if (!ul) return;
    ul.innerHTML = '<li class="text-[11px] text-slate-400">Cargando…</li>';
    gobPost(URL + '&action=gobs_opp_tarea_list', { oportunidad_id: oppId }, function (j) {
      if (!j || !j.ok) { ul.innerHTML = '<li class="text-[11px] text-red-500">No se pudieron cargar las tareas.</li>'; return; }
      ul.innerHTML = '';
      if (!j.rows.length) { ul.innerHTML = '<li class="text-[11px] text-slate-400">Sin tareas.</li>'; return; }
      j.rows.forEach(function (t) {
        var li = document.createElement('li');
        li.className = 'flex items-center gap-2 text-[12px] px-2 py-1 rounded-md ' + (t.completada ? 'bg-slate-50 text-slate-400 line-through' : 'bg-indigo-50/50 text-slate-700');
        li.innerHTML = '<input type="checkbox" ' + (t.completada ? 'checked' : '') + ' class="rounded border-slate-300">'
          + '<span class="flex-1">' + t.titulo.replace(/[<>&]/g, '') + (t.fecha_limite ? ' <span class="text-slate-400">· ' + t.fecha_limite + '</span>' : '') + '</span>'
          + '<button type="button" class="p-0.5 text-slate-400 hover:text-red-600" title="Eliminar"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>';
        li.querySelector('input').onchange = function () { gobsTareaToggle(t.id, oppId); };
        li.querySelector('button').onclick = function () { gobsTareaDel(t.id, oppId); };
        ul.appendChild(li);
      });
      if (window.lucide) lucide.createIcons();
    });
  };
  window.gobsTareaAdd = function () {
    var oppId = form().elements['id'].value;
    if (!oppId) return;
    var titulo = document.getElementById('gobs-opp-tarea-titulo');
    var fecha = document.getElementById('gobs-opp-tarea-fecha');
    if (!titulo.value.trim()) { gobToast('Indica el título de la tarea.', 'error'); return; }
    gobPost(URL + '&action=gobs_opp_tarea_add', { oportunidad_id: oppId, titulo: titulo.value, fecha_limite: fecha.value }, function (j) {
      if (j && j.ok) { titulo.value = ''; fecha.value = ''; gobsTareasLoad(oppId); }
    });
  };
  window.gobsTareaToggle = function (id, oppId) {
    gobPost(URL + '&action=gobs_opp_tarea_toggle', { id: id }, function (j) { if (j && j.ok) gobsTareasLoad(oppId); });
  };
  window.gobsTareaDel = function (id, oppId) {
    gobPost(URL + '&action=gobs_opp_tarea_del', { id: id }, function (j) { if (j && j.ok) gobsTareasLoad(oppId); });
  };

  // ── Revisión bajo demanda de oportunidades ESTANCADAS ───────────────────────
  window.gobsEstancadasClose = function () { document.getElementById('gobs-estancadas-modal').classList.add('hidden'); };
  window.gobsEstancadasOpen = function () {
    var modal = document.getElementById('gobs-estancadas-modal');
    var tbody = document.getElementById('gobs-estancadas-tbody');
    tbody.innerHTML = '<tr><td colspan="6" class="px-3 py-6 text-center text-[12px] text-slate-400">Cargando…</td></tr>';
    modal.classList.remove('hidden');
    if (window.lucide) lucide.createIcons();
    gobPost(URL + '&action=gobs_pipeline_estancadas', { pipe: GOBS_PIPE_ACTUAL }, function (j) {
      if (!j || !j.ok) { tbody.innerHTML = '<tr><td colspan="6" class="px-3 py-6 text-center text-[12px] text-red-500">No se pudo cargar el listado.</td></tr>'; return; }
      var input = document.getElementById('gobs-umbral-input'); if (input) input.value = j.dias;
      if (!j.rows.length) { tbody.innerHTML = '<tr><td colspan="6" class="px-3 py-6 text-center text-[12px] text-slate-400">Ninguna oportunidad abierta supera el umbral. 🎉</td></tr>'; return; }
      tbody.innerHTML = '';
      j.rows.forEach(function (r) {
        var tr = document.createElement('tr');
        tr.className = 'border-b border-slate-100';
        tr.innerHTML = '<td class="px-3 py-2 font-semibold text-primary">' + r.nombre.replace(/[<>&]/g, '') + '</td>'
          + '<td class="px-3 py-2 text-secondary text-[12px]">' + String(r.cliente).replace(/[<>&]/g, '') + '</td>'
          + '<td class="px-3 py-2">' + r.etapa.replace(/[<>&]/g, '') + '</td>'
          + '<td class="px-3 py-2 text-right font-bold text-amber-600">' + r.dias + ' d</td>'
          + '<td class="px-3 py-2 text-secondary text-[12px]">' + r.agente.replace(/[<>&]/g, '') + '</td>'
          + '<td class="px-3 py-2 text-right font-semibold tabular-nums">' + r.importe + '</td>';
        tbody.appendChild(tr);
      });
    });
  };
  window.gobsUmbralGuardar = function () {
    var input = document.getElementById('gobs-umbral-input');
    var dias = parseInt(input.value, 10);
    if (!dias || dias < 1) { gobToast('Indica un número de días válido.', 'error'); return; }
    gobPost(URL + '&action=gobs_pipeline_umbral_save', { dias: dias }, function (j) {
      if (j && j.ok) { gobsEstancadasOpen(); gobReload('#gobs-pipe-region'); }
    });
  };
  window.gobsOppSubmit = function (e) {
    e.preventDefault();
    clearErrs();
    gobPost(URL + '&action=gobs_opp_save', new FormData(form()), function (j) {
      if (j && j.ok) { gobsOppClose(); gobReload('#gobs-pipe-region'); }
      else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
        var p = form().querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
      });
    });
    return false;
  };

  window.gobsOppDelete = function (id, name) {
    gobConfirm('Se eliminará la oportunidad <strong>' + name + '</strong> de forma permanente.', function () {
      gobPost(URL + '&action=gobs_opp_delete', { id: id }, function (j) { if (j && j.ok) gobReload('#gobs-pipe-region'); });
    }, { title: '¿Eliminar oportunidad?' });
  };
  // Perdida → modal con motivo del catálogo (explotable en el Funnel) + detalle
  // libre. El window.prompt anterior guardaba texto libre imposible de agregar.
  function perdidaModal() { return document.getElementById('gobs-perdida-modal'); }
  function perdidaForm()  { return document.getElementById('gobs-perdida-form'); }
  window.gobsOppPerdida = function (id) {
    var f = perdidaForm(); if (!f) return;
    f.reset();
    f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; });
    f.elements['id'].value = id;
    perdidaModal().classList.remove('hidden');
    if (window.lucide) lucide.createIcons();
  };
  window.gobsOppPerdidaClose = function () { perdidaModal().classList.add('hidden'); };
  window.gobsOppPerdidaSubmit = function (e) {
    e.preventDefault();
    // El formulario REAL del evento: nunca se re-busca por id (dos instancias
    // en el DOM devolverían la equivocada y enviarían sus valores por defecto).
    var t = e.target, f = (t && t.tagName === 'FORM') ? t : (t && t.closest ? t.closest('form') : null);
    if (!f) f = perdidaForm();
    f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; });
    gobPost(URL + '&action=gobs_opp_estado', new FormData(f), function (j) {
      if (j && j.ok) { gobsOppPerdidaClose(); gobReload('#gobs-pipe-region'); }
      else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
        var p = f.querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
      });
    });
    return false;
  };
  window.gobsOppReabrir = function (id) {
    gobPost(URL + '&action=gobs_opp_estado', { id: id, estado: 'abierta' }, function (j) { if (j && j.ok) gobReload('#gobs-pipe-region'); });
  };
  window.gobsOppTarea = function (id) {
    var titulo = window.prompt('Título de la tarea de seguimiento:', 'Llamar para seguimiento');
    if (titulo === null || titulo.trim() === '') return;
    var fecha = window.prompt('Fecha (AAAA-MM-DD):', new Date(Date.now() + 3 * 86400000).toISOString().slice(0, 10));
    if (fecha === null) return;
    gobPost(URL + '&action=gobs_opp_tarea', { id: id, titulo: titulo, fecha: fecha }, function (j) { if (j && j.ok) gobReload('#gobs-pipe-region'); });
  };

  // Ganada → marcar + ofrecer presupuesto / preventa (overlay propio)
  window.gobsOppGanada = function (id, clientId) {
    gobConfirm('La oportunidad se marcará como <strong>ganada</strong>. Después podrás generar el presupuesto o registrar la preventa con señal.', function () {
      gobPost(URL + '&action=gobs_opp_estado', { id: id, estado: 'ganada' }, function (j) {
        if (!j || !j.ok) return;
        gobsOppSiguientePaso(id, clientId);
      });
    }, { title: '¿Marcar como ganada?', danger: false, okLabel: 'Sí, ganada' });
  };
  window.gobsOppSiguientePaso = function (id, clientId) {
    var old = document.getElementById('gobs-ganada-overlay');
    if (old) old.remove();
    var ov = document.createElement('div');
    ov.id = 'gobs-ganada-overlay';
    ov.className = 'fixed inset-0 z-[400] bg-slate-900/50 flex items-center justify-center p-4';
    ov.innerHTML =
      '<div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-md w-full p-5">' +
      '<p class="text-[14px] font-bold text-slate-900 mb-1">¡Oportunidad ganada!</p>' +
      '<p class="text-[12.5px] text-slate-500 mb-4">¿Cuál es el siguiente paso comercial?</p>' +
      '<div class="space-y-2">' +
      (GOBS_HAS_PRESU ? '<button type="button" data-gobs-pre class="w-full px-3 py-2.5 rounded-lg bg-slate-900 text-white text-[12.5px] font-semibold hover:bg-slate-700 text-left">Crear presupuesto borrador ligado</button>' : '') +
      (GOBS_HAS_PREVENTA ? '<button type="button" data-gobs-pv class="w-full px-3 py-2.5 rounded-lg border border-slate-300 text-[12.5px] font-semibold text-slate-700 hover:bg-slate-50 text-left">Registrar preventa con señal</button>' : '') +
      '<button type="button" data-gobs-nada class="w-full px-3 py-2 rounded-lg text-[12px] text-slate-400 hover:text-slate-600">Solo marcar como ganada</button>' +
      '</div></div>';
    document.body.appendChild(ov);
    ov.addEventListener('click', function (e) { if (e.target === ov) { ov.remove(); gobReload('#gobs-pipe-region'); } });
    ov.querySelector('[data-gobs-nada]').onclick = function () { ov.remove(); gobReload('#gobs-pipe-region'); };
    var bPre = ov.querySelector('[data-gobs-pre]');
    if (bPre) bPre.onclick = function () {
      ov.remove();
      // hx-post programático: la acción responde HX-Redirect al detalle del presupuesto
      if (window.htmx) htmx.ajax('POST', URL + '&action=gobs_opp_presupuesto', { target: '#main-content', swap: 'innerHTML', values: { id: id } });
    };
    var bPv = ov.querySelector('[data-gobs-pv]');
    if (bPv) bPv.onclick = function () {
      ov.remove();
      var u = 'router.php?view=gobr_preventas&nuevo=1&opp=' + id + (clientId ? '&cliente=' + clientId : '');
      if (window.htmx) htmx.ajax('GET', u, { target: '#main-content', swap: 'innerHTML' });
    };
  };

  // ── Gestión de ETAPAS del pipeline ──────────────────────────────────────────
  var GOBS_COLOR_BADGE = {
    slate:'bg-slate-100 text-slate-600 border-slate-200', blue:'bg-blue-50 text-blue-700 border-blue-200',
    sky:'bg-sky-50 text-sky-700 border-sky-200', indigo:'bg-indigo-50 text-indigo-700 border-indigo-200',
    violet:'bg-violet-50 text-violet-700 border-violet-200', purple:'bg-purple-50 text-purple-700 border-purple-200',
    fuchsia:'bg-fuchsia-50 text-fuchsia-700 border-fuchsia-200', teal:'bg-teal-50 text-teal-700 border-teal-200',
    emerald:'bg-emerald-50 text-emerald-700 border-emerald-200', lime:'bg-lime-50 text-lime-700 border-lime-200',
    yellow:'bg-yellow-50 text-yellow-700 border-yellow-200', amber:'bg-amber-50 text-amber-700 border-amber-200',
    orange:'bg-orange-50 text-orange-700 border-orange-200', red:'bg-red-50 text-red-700 border-red-200',
    rose:'bg-rose-50 text-rose-700 border-rose-200'
  };
  function etModal() { return document.getElementById('gobs-etapa-modal'); }
  function etForm()  { return document.getElementById('gobs-etapa-form'); }
  function etClearErrs() { etForm().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }
  function etPreview() {
    var f = etForm(), box = document.getElementById('gobs-etapa-preview');
    if (!box) return;
    var color = f.elements['color'].value || 'slate';
    var icon = (f.elements['icon'].value || 'circle').trim() || 'circle';
    var label = (f.elements['label'].value || 'Vista previa').trim() || 'Vista previa';
    box.className = 'inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border text-[12px] font-bold uppercase tracking-wide ' + (GOBS_COLOR_BADGE[color] || GOBS_COLOR_BADGE.slate);
    box.innerHTML = '<i data-lucide="' + icon.replace(/[^a-z0-9-]/gi, '') + '" class="w-3.5 h-3.5"></i><span>' + label.replace(/[<>&]/g, '') + '</span>';
    if (window.lucide) lucide.createIcons();
  }
  window.gobsEtapaClose = function () { etModal().classList.add('hidden'); };
  window.gobsEtapaNew = function () {
    var f = etForm(); f.reset(); f.elements['id'].value = '';
    f.elements['color'].value = 'indigo'; f.elements['icon'].value = 'flag';
    document.getElementById('gobs-etapa-modal-title').textContent = 'Nueva etapa';
    etClearErrs(); etModal().classList.remove('hidden'); etPreview();
    if (window.lucide) lucide.createIcons();
  };
  window.gobsEtapaEdit = function (d) {
    var f = etForm(); f.reset(); etClearErrs();
    ['id', 'label', 'color', 'icon', 'orden'].forEach(function (k) {
      if (f.elements[k] && d[k] != null) f.elements[k].value = d[k];
    });
    document.getElementById('gobs-etapa-modal-title').textContent = 'Editar etapa';
    etModal().classList.remove('hidden'); etPreview();
    if (window.lucide) lucide.createIcons();
  };
  window.gobsEtapaSubmit = function (e) {
    e.preventDefault(); etClearErrs();
    gobPost(URL + '&action=gobs_etapa_save', new FormData(etForm()), function (j) {
      if (j && j.ok) { gobsEtapaClose(); gobReload('#gobs-pipe-region'); }
      else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
        var p = etForm().querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
      });
    });
    return false;
  };
  window.gobsEtapaDelete = function (id, label) {
    gobConfirm('Se eliminará la etapa <strong>' + label + '</strong>. Solo es posible si no tiene oportunidades dentro.', function () {
      gobPost(URL + '&action=gobs_etapa_delete', { id: id }, function (j) { if (j && j.ok) gobReload('#gobs-pipe-region'); });
    }, { title: '¿Eliminar etapa?' });
  };
  // Vista previa en vivo del modal de etapa
  document.addEventListener('input', function (e) {
    if (e.target && e.target.closest && e.target.closest('#gobs-etapa-form')) etPreview();
  });
  document.addEventListener('change', function (e) {
    if (e.target && e.target.closest && e.target.closest('#gobs-etapa-form')) etPreview();
  });
})();
</script>
<script data-fragment-script="gobs-guide-steps-pipeline">
window.gobsGuideSteps = window.gobsGuideSteps || {};
window.gobsGuideSteps.pipeline = [
  { sel: null, title: 'Pipeline comercial', text: 'Aquí gestionas leads y oportunidades de venta, desde el primer contacto hasta la firma. Tres pipelines paralelos (Obra/Reforma, Reserva, Presupuesto) comparten las mismas etapas del kanban, pero cada uno filtra sus propias oportunidades.' },
  { sel: '#gobs-guide-tipos', title: 'Tipo de pipeline', text: 'Cambia entre los tres negocios de la suite: obra/reforma, reserva y presupuesto. Las oportunidades de cada uno se contabilizan por separado, aunque avancen por las mismas etapas del kanban.' },
  { sel: '#gobs-guide-kpis', title: 'Indicadores del pipeline', text: 'Valor total del pipeline abierto, número de oportunidades abiertas, cuántas llevan más días de la cuenta sin moverse de etapa (cuello de botella) y el ratio de conversión entre ganadas y perdidas.' },
  { sel: '#gobs-guide-modos', title: 'Kanban / Tabla / Funnel', text: 'Tres formas de ver los mismos datos: el Kanban para el trabajo diario arrastrando tarjetas, la Tabla para revisar y ordenar en detalle, y el Funnel para analizar la conversión entre etapas y los motivos de pérdida.' },
  { sel: '#gobs-guide-estancadas', title: 'Oportunidades estancadas', text: 'Abre un listado de las oportunidades abiertas que llevan más días de los configurados sin cambiar de etapa (por defecto 21, editable desde este mismo panel): son tu cuello de botella de ventas.' },
  { sel: '#gobs-kanban', title: 'Tablero Kanban', text: 'Cada columna es una etapa del pipeline (Contacto → Visita/Medición → Presupuesto → Negociación → Firma). Arrastra una tarjeta a otra columna para avanzarla; el borde ámbar indica que lleva más días de la cuenta sin moverse. Desde cada tarjeta puedes editar, marcar «ganada» 🏆, marcar «perdida» 👎 o añadir una tarea de seguimiento 📅. El lápiz de la cabecera de columna edita la etapa; la papelera la elimina.' },
  { sel: '#gobs-guide-tabla', title: 'Vista de tabla', text: 'Las mismas oportunidades que el Kanban, en formato de lista: ordenable, con el motivo de la pérdida visible en las cerradas y con más contexto (agente, cliente o lead, días en la etapa) en una sola fila.' },
  { sel: '#gobs-guide-funnel', title: 'Funnel de conversión', text: 'Compara cuántas oportunidades han entrado en cada etapa y qué porcentaje pasa a la siguiente. Debajo, el desglose de motivos de pérdida (precio, plazo, competencia…) explica por qué se cae el pipeline; el catálogo de motivos se personaliza desde Configuración.' },
  { sel: '#gobs-guide-filtros', title: 'Filtros', text: 'Filtra las oportunidades por agente comercial, tipo de obra e importe mínimo estimado, sin salir de la vista.' },
  { sel: '#gobs-guide-nueva-etapa', title: 'Nueva etapa', text: 'Añade una columna nueva al Kanban, por ejemplo una fase intermedia propia de tu proceso comercial. Las etapas son compartidas por los tres pipelines de negocio.' },
  { sel: '#gobs-guide-nueva-opp', title: 'Nueva oportunidad', text: 'Da de alta una oportunidad manualmente: nombre, cliente o lead, importe estimado, etapa de partida y agente asignado. Una vez creada puedes añadirle tareas de seguimiento desde el mismo formulario.' },
  { sel: '#gobs-guide-export', title: 'Exportar', text: 'Descarga las oportunidades del pipeline activo, con los filtros aplicados, en Excel o PDF.' },
  { sel: '#gobs-guide-gear', title: 'Configuración del módulo', text: 'Abre los ajustes internos de Seguimientos comerciales: catálogos (canales de captación, clasificaciones de lead, motivos de pérdida…) e integraciones con otros módulos.' }
];
</script>
<?= gobs_guide_engine_js() ?>
