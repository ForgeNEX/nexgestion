<?php
/**
 * CORECONS · D2 CRM Comercial — PIPELINE de ventas (kanban + tabla).
 * KANBAN por etapas go_etapas_pipeline (Contacto → Visita/Medición → Presupuesto
 * → Negociación → Firma) con cards draggables (cliente, tipo, importe, agente,
 * días en etapa desde etapa_desde; borde ámbar si >21 días = cuello de botella).
 * El drop hace fetch a opp_move SIN cabecera HX-Request (el router responde
 * JSON) y revierte con alert si !ok — patrón docuinmo. Toggle kanban/tabla
 * (Alpine), filtros agente/tipo/importe mínimo, KPIs, export y modal de
 * alta/edición (opp_save). Ganada → ofrece crear presupuesto (opp_presupuesto,
 * HX-Redirect al detalle) o preventa; perdida pide motivo (opp_estado).
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
go_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$urlFn = fn(array $over = [], array $remove = []) => go_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

// ── Filtros → WHERE + chips ───────────────────────────────────────────────────
$where = '1=1'; $params = []; $chips = [];
$ag = (int)($_GET['ag'] ?? 0);
if ($ag > 0) { $where .= ' AND o.agente_id = ?'; $params[] = $ag; $chips[] = ['k' => 'ag', 'label' => 'Agente: ' . (go_users_options()[$ag] ?? ('#' . $ag))]; }
$tipo = (string)($_GET['tipo'] ?? '');
if (isset(go_tipos_obra()[$tipo])) { $where .= ' AND o.tipo_obra = ?'; $params[] = $tipo; $chips[] = ['k' => 'tipo', 'label' => 'Tipo: ' . go_type_label($tipo)]; }
$imp = go_dec($_GET['imp'] ?? null);
if ($imp !== null && $imp > 0) { $where .= ' AND o.importe_estimado >= ?'; $params[] = $imp; $chips[] = ['k' => 'imp', 'label' => 'Importe ≥ ' . go_money($imp)]; }

$st = $pdo->prepare("SELECT o.*, c.name AS cliente, l.nombre AS lead_nombre
                       FROM go_oportunidades o
                       LEFT JOIN clients c ON c.id = o.client_id
                       LEFT JOIN go_leads l ON l.id = o.lead_id
                      WHERE $where
                      ORDER BY o.importe_estimado DESC, o.id DESC");
$st->execute($params);
$all = $st->fetchAll();

$etapas   = go_etapas_pipeline();
$usersOpt = go_users_options();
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
        if ($o['dias_etapa'] > 21) $kEstancadas++;
        if (isset($porEtapa[$o['etapa']])) $porEtapa[$o['etapa']][] = $o;
    } elseif ($o['estado'] === 'ganada') { $kGanadas++; }
    elseif ($o['estado'] === 'perdida') { $kPerdidas++; }
}
unset($o);
$kRatio = ($kGanadas + $kPerdidas) > 0 ? round($kGanadas / ($kGanadas + $kPerdidas) * 100) : null;

$clientesOpt = go_clients_options();

// Card del kanban (HTML)
$cardFn = function (array $o) use ($usersOpt): string {
    $estancada = $o['dias_etapa'] > 21;
    $agName = $usersOpt[(int)$o['agente_id']] ?? null;
    $json = s(json_encode(array_intersect_key($o, array_flip(['id', 'nombre', 'client_id', 'lead_id', 'tipo_obra', 'importe_estimado', 'etapa', 'prob_cierre', 'agente_id'])), JSON_UNESCAPED_UNICODE));
    $h  = '<article draggable="true" data-go-card="1" data-id="' . (int)$o['id'] . '" data-etapa="' . s((string)$o['etapa']) . '"
             class="bg-surface rounded-lg border border-secondary/10 p-3 shadow-xs cursor-grab active:cursor-grabbing hover:shadow-md transition-shadow">';
    $h .= '<div class="flex items-start justify-between gap-1.5 mb-1.5">'
        . '<p class="text-[12.5px] font-semibold text-primary leading-snug">' . s((string)$o['nombre']) . '</p>'
        . '<button type="button" onclick=\'goOppEdit(' . $json . ')\' class="' . s(ui_button_classes('ghost', 'sm', true)) . ' -m-1 shrink-0" title="Editar"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button></div>';
    $h .= '<p class="text-[11.5px] text-secondary flex items-center gap-1 mb-1.5"><i data-lucide="user-round" class="w-3 h-3"></i>' . s((string)$o['quien']) . '</p>';
    $h .= '<div class="flex flex-wrap items-center gap-1.5 mb-2">' . go_type_chip($o['tipo_obra'])
        . '<span class="text-[12px] font-bold text-primary">' . s(go_money($o['importe_estimado'])) . '</span></div>';
    $h .= '<div class="flex items-center justify-between gap-1">';
    $h .= '<span class="' . s(ui_badge_classes($estancada ? 'warning' : 'neutral', 'soft', 'xs')) . ' gap-1" title="Días en la etapa actual">'
        . '<i data-lucide="' . ($estancada ? 'alarm-clock' : 'clock') . '" class="w-3 h-3"></i>' . (int)$o['dias_etapa'] . ' d'
        . ($estancada ? ' · cuello de botella' : '') . '</span>';
    $h .= '<div class="flex items-center gap-1">' . ($agName ? go_avatar($agName, 'w-5 h-5') : '');
    $h .= '<button type="button" onclick="goOppGanada(' . (int)$o['id'] . ', ' . (int)($o['client_id'] ?: 0) . ')" data-ds-accent="success" data-ds-accent-role="text" class="' . s(ui_button_classes('ghost', 'sm', true)) . '" title="Marcar ganada"><i data-lucide="trophy" class="w-3.5 h-3.5"></i></button>';
    $h .= '<button type="button" onclick="goOppPerdida(' . (int)$o['id'] . ')" data-ds-accent="danger" data-ds-accent-role="text" class="' . s(ui_button_classes('ghost', 'sm', true)) . '" title="Marcar perdida"><i data-lucide="thumbs-down" class="w-3.5 h-3.5"></i></button>';
    $h .= '<button type="button" onclick="goOppTarea(' . (int)$o['id'] . ')" class="' . s(ui_button_classes('ghost', 'sm', true)) . '" title="Tarea de seguimiento"><i data-lucide="calendar-plus" class="w-3.5 h-3.5"></i></button>';
    $h .= '</div></div></article>';
    return $h;
};

ob_start(); ?>
<div id="go-pipe-region" data-url="<?= s($urlFn()) ?>" x-data="{ mode: 'kanban' }">
  <?= go_kpis([
      ['label' => 'Valor pipeline abierto', 'value' => go_money($kValor), 'color' => 'indigo',  'icon' => 'euro'],
      ['label' => 'Oportunidades abiertas', 'value' => count($abiertas),  'color' => 'blue',    'icon' => 'filter'],
      ['label' => 'Estancadas >21 días',    'value' => $kEstancadas,      'color' => 'amber',   'icon' => 'alarm-clock', 'sub' => 'Cuellos de botella'],
      ['label' => 'Ratio de conversión',    'value' => $kRatio === null ? '—' : $kRatio . '%', 'color' => 'emerald', 'icon' => 'trophy', 'sub' => $kGanadas . ' ganadas · ' . $kPerdidas . ' perdidas'],
  ], '#go-pipe-region', 'outerHTML') ?>

  <?= go_chips($chips, $urlFn, '#go-pipe-region', 'router.php?view=obras_pipeline') ?>

  <div class="flex items-center justify-between mb-3">
    <div class="inline-flex rounded-lg border border-secondary/10 overflow-hidden">
      <button type="button" @click="mode='kanban'" :aria-pressed="mode==='kanban'"
              class="<?= s(ui_button_classes('secondary', 'sm')) ?> <?= s(ui_selectable_classes('toggle')) ?>"><i data-lucide="kanban" class="w-3.5 h-3.5"></i>Kanban</button>
      <button type="button" @click="mode='tabla'" :aria-pressed="mode==='tabla'"
              class="<?= s(ui_button_classes('secondary', 'sm')) ?> <?= s(ui_selectable_classes('toggle')) ?> border-l border-secondary/10"><i data-lucide="table" class="w-3.5 h-3.5"></i>Tabla</button>
    </div>
    <p class="text-[11px] text-secondary hidden md:flex items-center gap-1"><i data-lucide="move" class="w-3 h-3"></i>Arrastra las cards entre etapas para avanzar la venta.</p>
  </div>

  <!-- KANBAN -->
  <!-- Layout con estilos inline: el Tailwind compilado del core de producción no incluye
       las utilidades de grid/arbitrarias (grid-flow-col, auto-cols-[…]) y las columnas se apilaban. -->
  <div x-show="mode==='kanban'" id="go-kanban" class="pb-2" style="overflow-x:auto">
    <div style="display:flex;gap:12px;align-items:stretch">
      <?php foreach ($etapas as $ek => $em): $cards = $porEtapa[$ek]; $sumCol = array_sum(array_map(fn($c) => (float)$c['importe_estimado'], $cards));
          $col = go_color_classes($em['color']); ?>
      <section data-go-col="1" data-etapa="<?= s($ek) ?>" class="bg-neutral/50 rounded-xl border border-secondary/10"
               style="display:flex;flex-direction:column;min-height:280px;flex:1 1 0;min-width:250px;max-width:340px">
        <header class="px-3 py-2.5 border-b border-secondary/10 group">
          <p class="text-[11.5px] font-bold uppercase tracking-wide text-secondary flex items-center gap-1.5">
            <i data-lucide="<?= s($em['icon'] ?? 'circle') ?>" class="w-3.5 h-3.5 shrink-0 <?= $col['text'] ?>"></i><span class="leading-tight" style="overflow-wrap:break-word;min-width:0"><?= s($em['label']) ?></span>
            <span data-col-count="1" class="<?= s(ui_badge_classes('neutral', 'soft', 'xs')) ?> shrink-0"><?= count($cards) ?></span>
          </p>
          <div style="display:flex;align-items:center;justify-content:space-between;gap:4px;margin-top:4px">
            <span class="text-[10.5px] font-semibold text-tertiary whitespace-nowrap"><?= s(go_money($sumCol, ' €')) ?></span>
            <?php if (!empty($em['id'])): ?>
            <div class="flex items-center gap-0.5">
              <button type="button" onclick='goEtapaEdit(<?= s(json_encode(['id'=>$em['id'],'label'=>$em['label'],'color'=>$em['color'],'icon'=>$em['icon'],'orden'=>$em['orden'] ?? 0], JSON_UNESCAPED_UNICODE)) ?>)' class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Editar etapa"><i data-lucide="pencil" class="w-3 h-3"></i></button>
              <button type="button" onclick="goEtapaDelete(<?= (int)$em['id'] ?>, '<?= s(addslashes((string)$em['label'])) ?>')" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Eliminar etapa"><i data-lucide="trash-2" class="w-3 h-3"></i></button>
            </div>
            <?php endif; ?>
          </div>
        </header>
        <div data-go-col-body="1" class="p-2 space-y-2" style="flex:1 1 auto">
          <?php foreach ($cards as $o) echo $cardFn($o); ?>
          <?php if (!$cards): ?><p data-go-vacio="1" class="text-[11px] text-tertiary text-center py-6">Sin oportunidades</p><?php endif; ?>
        </div>
      </section>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- TABLA -->
  <div x-show="mode==='tabla'" x-cloak class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-neutral/50 border-b border-secondary/10"><tr>
        <?= go_th_plain('Oportunidad') ?><?= go_th_plain('Cliente / lead') ?><?= go_th_plain('Tipo') ?><?= go_th_plain('Importe', 'right') ?>
        <?= go_th_plain('Etapa') ?><?= go_th_plain('Días', 'right') ?><?= go_th_plain('Estado') ?><?= go_th_plain('Agente') ?><?= go_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$all) echo go_empty(9, 'No hay oportunidades que coincidan con los filtros.', 'filter-x'); ?>
        <?php foreach ($all as $o): $estancada = $o['estado'] === 'abierta' && $o['dias_etapa'] > 21;
            $json = s(json_encode(array_intersect_key($o, array_flip(['id', 'nombre', 'client_id', 'lead_id', 'tipo_obra', 'importe_estimado', 'etapa', 'prob_cierre', 'agente_id'])), JSON_UNESCAPED_UNICODE)); ?>
        <tr class="border-b border-secondary/10 hover:bg-neutral/50 <?= $o['estado'] !== 'abierta' ? 'opacity-70' : '' ?>">
          <td class="px-3 py-2 font-semibold text-primary"><?= s((string)$o['nombre']) ?>
            <?php if ($o['estado'] === 'perdida' && $o['motivo_perdida']): ?><div data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] font-normal">Motivo: <?= s((string)$o['motivo_perdida']) ?></div><?php endif; ?></td>
          <td class="px-3 py-2 text-secondary text-[12px]"><?= s((string)$o['quien']) ?></td>
          <td class="px-3 py-2"><?= go_type_chip($o['tipo_obra']) ?></td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= s(go_money($o['importe_estimado'])) ?></td>
          <td class="px-3 py-2"><?= go_badge($etapas, $o['etapa']) ?></td>
          <td class="px-3 py-2 text-right"><span <?= $estancada ? 'data-ds-accent="warning" data-ds-accent-role="value"' : '' ?> class="<?= $estancada ? 'font-bold' : 'text-secondary' ?> tabular-nums"><?= (int)$o['dias_etapa'] ?> d</span></td>
          <td class="px-3 py-2"><?= go_badge(go_estados_oportunidad(), $o['estado']) ?></td>
          <td class="px-3 py-2 text-secondary text-[12px]"><?= s($usersOpt[(int)$o['agente_id']] ?? '—') ?></td>
          <td class="px-3 py-2">
            <div class="flex items-center justify-end gap-0.5">
              <button type="button" onclick='goOppEdit(<?= $json ?>)' class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>" title="Editar"><i data-lucide="pencil" class="w-4 h-4"></i></button>
              <?php if ($o['estado'] === 'abierta'): ?>
              <button type="button" onclick="goOppGanada(<?= (int)$o['id'] ?>, <?= (int)($o['client_id'] ?: 0) ?>)" data-ds-accent="success" data-ds-accent-role="text" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>" title="Ganada"><i data-lucide="trophy" class="w-4 h-4"></i></button>
              <button type="button" onclick="goOppPerdida(<?= (int)$o['id'] ?>)" data-ds-accent="danger" data-ds-accent-role="text" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>" title="Perdida"><i data-lucide="thumbs-down" class="w-4 h-4"></i></button>
              <?php else: ?>
              <button type="button" onclick="goOppReabrir(<?= (int)$o['id'] ?>)" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Reabrir"><i data-lucide="rotate-ccw" class="w-4 h-4"></i></button>
              <?php endif; ?>
              <button type="button" onclick="goOppDelete(<?= (int)$o['id'] ?>, '<?= s(addslashes((string)$o['nombre'])) ?>')" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Eliminar"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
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
    // Esta vista pinta el hero del core directamente (no pasa por
    // go_page_header), así que el «← Volver al mosaico» se añade aquí a mano.
    [$goHubUrl, $goHubTitle] = go_hub_back('obras_pipeline');
    $moduleHeroActionsHtml = $goHubUrl === null ? '' :
        '<a href="' . s($goHubUrl) . '" hx-get="' . s($goHubUrl) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"'
        . ' data-ds-accent="primary" data-ds-accent-role="text" class="inline-flex items-center gap-1 text-[12px]">'
        . '<i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Volver a ' . s($goHubTitle) . '</a>';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div data-module-root="crm_gestion_obras">
  <?= go_flash_toast($flash) ?><?= go_saved_toast() ?>
  <div class="flex flex-wrap items-center justify-end gap-2 mb-4">
    <?= go_export_menu('router.php?view=obras_pipeline&action=opp_export', array_intersect_key($_GET, array_flip(['ag', 'tipo', 'imp']))) ?>
    <button type="button" onclick="goEtapaNew()" class="<?= s(ui_button_classes('secondary', 'sm')) ?>"><i data-lucide="columns-3" class="w-3.5 h-3.5"></i>Nueva etapa</button>
    <button type="button" onclick="goOppNew()" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> inline-flex"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva oportunidad</button>
  </div>

  <form hx-get="router.php?view=obras_pipeline" hx-target="#go-pipe-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=imp]"
        class="flex flex-wrap items-center gap-2 mb-4">
    <input type="hidden" name="partial" value="table">
    <select name="ag" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Agente: todos</option>
      <?php foreach ($usersOpt as $uid => $un): ?><option value="<?= (int)$uid ?>" <?= $ag === (int)$uid ? 'selected' : '' ?>><?= s($un) ?></option><?php endforeach; ?>
    </select>
    <select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Tipo de obra: todos</option>
      <?php foreach (go_tipos_obra() as $k => $v): ?><option value="<?= $k ?>" <?= $tipo === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <div class="relative">
      <i data-lucide="euro" class="w-3.5 h-3.5 absolute left-2.5 top-1/2 -translate-y-1/2 text-tertiary"></i>
      <input name="imp" value="<?= s((string)($_GET['imp'] ?? '')) ?>" inputmode="decimal" placeholder="Importe mínimo…"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?> w-40 pl-8 pr-2" style="padding-left:32px">
    </div>
  </form>

  <?= $region ?>

  <!-- Modal alta/edición de oportunidad -->
  <div id="go-opp-modal" class="hidden fixed inset-0 z-[300] flex items-start justify-center p-4 overflow-y-auto" style="background-color:color-mix(in srgb, var(--ds-component-modal-backdrop, var(--ds-semantic-navigation-background, #0f172a)) 52%, transparent)">
      <div class="bg-surface rounded-xl shadow-2xl border border-secondary/10 max-w-2xl w-full my-8">
      <form id="go-opp-form" class="p-5" onsubmit="return goOppSubmit(event)">
        <input type="hidden" name="id">
        <input type="hidden" name="lead_id">
        <div class="flex items-center justify-between mb-4">
          <h3 id="go-opp-modal-title" class="text-[15px] font-bold text-primary">Nueva oportunidad</h3>
          <button type="button" onclick="goOppClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2"><?= go_label('Nombre de la oportunidad', true) ?><input name="nombre" placeholder="Reforma integral piso Triana…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="nombre" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= go_label('Cliente') ?><select name="client_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="">Sin cliente (solo lead)</option><?php foreach ($clientesOpt as $cid => $cn): ?><option value="<?= (int)$cid ?>"><?= s($cn) ?></option><?php endforeach; ?></select><p data-err="client_id" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= go_label('Tipo de obra') ?><select name="tipo_obra" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php foreach (go_tipos_obra() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select></div>
          <div><?= go_label('Importe estimado (€)') ?><input name="importe_estimado" inputmode="decimal" placeholder="0,00" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= go_label('Etapa') ?><select name="etapa" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php foreach ($etapas as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select><p data-err="etapa" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= go_label('Probabilidad de cierre (%)') ?><input name="prob_cierre" inputmode="decimal" placeholder="0-100" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="prob_cierre" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= go_label('Agente') ?><select name="agente_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="">Sin asignar</option><?php foreach ($usersOpt as $uid => $un): ?><option value="<?= (int)$uid ?>"><?= s($un) ?></option><?php endforeach; ?></select></div>
        </div>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="goOppClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar oportunidad</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal alta/edición de ETAPA del pipeline -->
  <div id="go-etapa-modal" class="hidden fixed inset-0 z-[300] flex items-start justify-center p-4 overflow-y-auto" style="background-color:color-mix(in srgb, var(--ds-component-modal-backdrop, var(--ds-semantic-navigation-background, #0f172a)) 52%, transparent)">
      <div class="bg-surface rounded-xl shadow-2xl border border-secondary/10 max-w-lg w-full my-8">
      <form id="go-etapa-form" class="p-5" onsubmit="return goEtapaSubmit(event)">
        <input type="hidden" name="id">
        <div class="flex items-center justify-between mb-4">
          <h3 id="go-etapa-modal-title" class="text-[15px] font-bold text-primary">Nueva etapa</h3>
          <button type="button" onclick="goEtapaClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2"><?= go_label('Nombre de la etapa', true) ?><input name="label" placeholder="Ej.: Cualificación…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="label" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= go_label('Color') ?>
            <select name="color" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <?php foreach (['slate'=>'Gris','blue'=>'Azul','sky'=>'Celeste','indigo'=>'Índigo','violet'=>'Violeta','purple'=>'Púrpura','fuchsia'=>'Fucsia','teal'=>'Turquesa','emerald'=>'Esmeralda','lime'=>'Lima','yellow'=>'Amarillo','amber'=>'Ámbar','orange'=>'Naranja','red'=>'Rojo','rose'=>'Rosa'] as $ck => $cn): ?>
              <option value="<?= $ck ?>"><?= $cn ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div><?= go_label('Icono') ?>
            <input name="icon" list="go-etapa-iconos" placeholder="phone, map-pin, flag…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
            <datalist id="go-etapa-iconos">
              <?php foreach (['phone','map-pin','calculator','handshake','pen-line','flag','star','target','clipboard-list','ruler','file-text','check-circle','users','clock','briefcase','circle'] as $ic): ?><option value="<?= $ic ?>"></option><?php endforeach; ?>
            </datalist>
            <p class="text-[11px] text-tertiary mt-1">Nombre de icono <a href="https://lucide.dev/icons" target="_blank" class="underline">Lucide</a>.</p>
          </div>
          <div><?= go_label('Orden') ?><input name="orden" type="number" min="0" step="1" placeholder="Auto (al final)" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div class="flex items-end">
            <div id="go-etapa-preview" class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border text-[12px] font-bold uppercase tracking-wide bg-neutral/50 text-secondary border-secondary/10">
              <i data-lucide="circle" class="w-3.5 h-3.5"></i><span>Vista previa</span>
            </div>
          </div>
        </div>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="goEtapaClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar etapa</button>
        </div>
      </form>
    </div>
  </div>
</div>
<?= go_shared_js() ?>
<script data-fragment-script="go-pipeline">
(function () {
  var URL = 'router.php?view=obras_pipeline';
  var GO_BUTTON_PRIMARY = <?= json_encode(ui_button_classes('primary', 'sm'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var GO_BUTTON_SECONDARY = <?= json_encode(ui_button_classes('secondary', 'sm'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var GO_BUTTON_GHOST = <?= json_encode(ui_button_classes('ghost', 'sm'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

  // ── Drag & drop del kanban (se re-inicializa por región vía dataset, HTMX-safe) ──
  function initKanban() {
    var wrap = document.getElementById('go-kanban');
    if (!wrap || wrap.dataset.goInit === '1') return;
    wrap.dataset.goInit = '1';
    var dragging = null;
    var ph = document.createElement('div');
    ph.className = 'h-16 rounded-lg border-2 border-dashed border-secondary/20 bg-neutral/50';

    wrap.addEventListener('dragstart', function (e) {
      var card = e.target.closest && e.target.closest('[data-go-card="1"]');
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
    wrap.querySelectorAll('[data-go-col="1"]').forEach(function (col) {
      var body = col.querySelector('[data-go-col-body="1"]');
      if (!body) return;
      col.addEventListener('dragover', function (e) {
        e.preventDefault();
        if (!dragging) return;
        var after = Array.prototype.find.call(body.querySelectorAll('[data-go-card="1"]'), function (el) {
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
        fetch(URL + '&action=opp_move&ajax=1', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (j) {
            if (!j || !j.ok) { revert(); window.alert(j && j.msg ? j.msg : 'No se pudo mover la oportunidad.'); return; }
            card.dataset.etapa = nueva;
            actualizarContadores();
            if (j.msg) goToast(j.msg);
          })
          .catch(function () { revert(); window.alert('Error de red: no se pudo mover la oportunidad.'); });
      });
    });
    function actualizarContadores() {
      wrap.querySelectorAll('[data-go-col="1"]').forEach(function (c) {
        var badge = c.querySelector('[data-col-count="1"]');
        var n = c.querySelectorAll('[data-go-card="1"]').length;
        if (badge) badge.textContent = n;
        var vacio = c.querySelector('[data-go-vacio="1"]');
        if (vacio) vacio.style.display = n > 0 ? 'none' : '';
      });
    }
  }
  initKanban();
  if (!window.__goPipeKanbanHook) {
    window.__goPipeKanbanHook = true;
    document.addEventListener('htmx:afterSwap', initKanban); // re-inicializa tras cada swap de la región
  }

  if (window.__goPipeInit) return;
  window.__goPipeInit = true;

  function modal() { return document.getElementById('go-opp-modal'); }
  function form()  { return document.getElementById('go-opp-form'); }
  function clearErrs() { form().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }

  window.goOppClose = function () { modal().classList.add('hidden'); };
  window.goOppNew = function () {
    var f = form(); f.reset(); f.elements['id'].value = ''; f.elements['lead_id'].value = '';
    document.getElementById('go-opp-modal-title').textContent = 'Nueva oportunidad';
    clearErrs(); modal().classList.remove('hidden');
    if (window.lucide) lucide.createIcons();
  };
  window.goOppEdit = function (d) {
    var f = form(); f.reset(); clearErrs();
    ['id', 'lead_id', 'nombre', 'client_id', 'tipo_obra', 'importe_estimado', 'etapa', 'prob_cierre', 'agente_id'].forEach(function (k) {
      if (f.elements[k] && d[k] != null) f.elements[k].value = d[k];
    });
    document.getElementById('go-opp-modal-title').textContent = 'Editar oportunidad';
    modal().classList.remove('hidden');
    if (window.lucide) lucide.createIcons();
  };
  window.goOppSubmit = function (e) {
    e.preventDefault();
    clearErrs();
    goPost(URL + '&action=opp_save', new FormData(form()), function (j) {
      if (j && j.ok) { goOppClose(); goReload('#go-pipe-region'); }
      else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
        var p = form().querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
      });
    });
    return false;
  };

  window.goOppDelete = function (id, name) {
    goConfirm('Se eliminará la oportunidad <strong>' + name + '</strong> de forma permanente.', function () {
      goPost(URL + '&action=opp_delete', { id: id }, function (j) { if (j && j.ok) goReload('#go-pipe-region'); });
    }, { title: '¿Eliminar oportunidad?' });
  };
  window.goOppPerdida = function (id) {
    var motivo = window.prompt('Motivo de la pérdida (obligatorio):', '');
    if (motivo === null) return;
    goPost(URL + '&action=opp_estado', { id: id, estado: 'perdida', motivo_perdida: motivo }, function (j) { if (j && j.ok) goReload('#go-pipe-region'); });
  };
  window.goOppReabrir = function (id) {
    goPost(URL + '&action=opp_estado', { id: id, estado: 'abierta' }, function (j) { if (j && j.ok) goReload('#go-pipe-region'); });
  };
  window.goOppTarea = function (id) {
    var titulo = window.prompt('Título de la tarea de seguimiento:', 'Llamar para seguimiento');
    if (titulo === null || titulo.trim() === '') return;
    var fecha = window.prompt('Fecha (AAAA-MM-DD):', new Date(Date.now() + 3 * 86400000).toISOString().slice(0, 10));
    if (fecha === null) return;
    goPost(URL + '&action=opp_tarea', { id: id, titulo: titulo, fecha: fecha }, function (j) { if (j && j.ok) goReload('#go-pipe-region'); });
  };

  // Ganada → marcar + ofrecer presupuesto / preventa (overlay propio)
  window.goOppGanada = function (id, clientId) {
    goConfirm('La oportunidad se marcará como <strong>ganada</strong>. Después podrás generar el presupuesto o registrar la preventa con señal.', function () {
      goPost(URL + '&action=opp_estado', { id: id, estado: 'ganada' }, function (j) {
        if (!j || !j.ok) return;
        goOppSiguientePaso(id, clientId);
      });
    }, { title: '¿Marcar como ganada?', danger: false, okLabel: 'Sí, ganada' });
  };
  window.goOppSiguientePaso = function (id, clientId) {
    var old = document.getElementById('go-ganada-overlay');
    if (old) old.remove();
    var ov = document.createElement('div');
    ov.id = 'go-ganada-overlay';
    ov.className = 'fixed inset-0 z-[400] flex items-center justify-center p-4';
    ov.style.backgroundColor = 'color-mix(in srgb, var(--ds-component-modal-backdrop, var(--ds-semantic-navigation-background, #0f172a)) 52%, transparent)';
    ov.innerHTML =
      '<div class="bg-surface rounded-xl shadow-2xl border border-secondary/10 max-w-md w-full p-5">' +
      '<p class="text-[14px] font-bold text-primary mb-1">¡Oportunidad ganada!</p>' +
      '<p class="text-[12.5px] text-secondary mb-4">¿Cuál es el siguiente paso comercial?</p>' +
      '<div class="space-y-2">' +
      '<button type="button" data-go-pre class="' + GO_BUTTON_PRIMARY + ' w-full justify-start">Crear presupuesto borrador ligado</button>' +
      '<button type="button" data-go-pv class="' + GO_BUTTON_SECONDARY + ' w-full justify-start">Registrar preventa con señal</button>' +
      '<button type="button" data-go-nada class="' + GO_BUTTON_GHOST + ' w-full justify-start">Solo marcar como ganada</button>' +
      '</div></div>';
    document.body.appendChild(ov);
    ov.addEventListener('click', function (e) { if (e.target === ov) { ov.remove(); goReload('#go-pipe-region'); } });
    ov.querySelector('[data-go-nada]').onclick = function () { ov.remove(); goReload('#go-pipe-region'); };
    ov.querySelector('[data-go-pre]').onclick = function () {
      ov.remove();
      // hx-post programático: la acción responde HX-Redirect al detalle del presupuesto
      if (window.htmx) htmx.ajax('POST', URL + '&action=opp_presupuesto', { target: '#main-content', swap: 'innerHTML', values: { id: id } });
    };
    ov.querySelector('[data-go-pv]').onclick = function () {
      ov.remove();
      var u = 'router.php?view=obras_preventas&nuevo=1&opp=' + id + (clientId ? '&cliente=' + clientId : '');
      if (window.htmx) htmx.ajax('GET', u, { target: '#main-content', swap: 'innerHTML' });
    };
  };

  // ── Gestión de ETAPAS del pipeline ──────────────────────────────────────────
  var GO_COLOR_BADGE = {
    slate:'bg-slate-100 text-slate-600 border-slate-200', blue:'bg-blue-50 text-blue-700 border-blue-200',
    sky:'bg-sky-50 text-sky-700 border-sky-200', indigo:'bg-indigo-50 text-indigo-700 border-indigo-200',
    violet:'bg-violet-50 text-violet-700 border-violet-200', purple:'bg-purple-50 text-purple-700 border-purple-200',
    fuchsia:'bg-fuchsia-50 text-fuchsia-700 border-fuchsia-200', teal:'bg-teal-50 text-teal-700 border-teal-200',
    emerald:'bg-emerald-50 text-emerald-700 border-emerald-200', lime:'bg-lime-50 text-lime-700 border-lime-200',
    yellow:'bg-yellow-50 text-yellow-700 border-yellow-200', amber:'bg-amber-50 text-amber-700 border-amber-200',
    orange:'bg-orange-50 text-orange-700 border-orange-200', red:'bg-red-50 text-red-700 border-red-200',
    rose:'bg-rose-50 text-rose-700 border-rose-200'
  };
  function etModal() { return document.getElementById('go-etapa-modal'); }
  function etForm()  { return document.getElementById('go-etapa-form'); }
  function etClearErrs() { etForm().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }
  function etPreview() {
    var f = etForm(), box = document.getElementById('go-etapa-preview');
    if (!box) return;
    var color = f.elements['color'].value || 'slate';
    var icon = (f.elements['icon'].value || 'circle').trim() || 'circle';
    var label = (f.elements['label'].value || 'Vista previa').trim() || 'Vista previa';
    box.className = 'inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border text-[12px] font-bold uppercase tracking-wide ' + (GO_COLOR_BADGE[color] || GO_COLOR_BADGE.slate);
    box.innerHTML = '<i data-lucide="' + icon.replace(/[^a-z0-9-]/gi, '') + '" class="w-3.5 h-3.5"></i><span>' + label.replace(/[<>&]/g, '') + '</span>';
    if (window.lucide) lucide.createIcons();
  }
  window.goEtapaClose = function () { etModal().classList.add('hidden'); };
  window.goEtapaNew = function () {
    var f = etForm(); f.reset(); f.elements['id'].value = '';
    f.elements['color'].value = 'indigo'; f.elements['icon'].value = 'flag';
    document.getElementById('go-etapa-modal-title').textContent = 'Nueva etapa';
    etClearErrs(); etModal().classList.remove('hidden'); etPreview();
    if (window.lucide) lucide.createIcons();
  };
  window.goEtapaEdit = function (d) {
    var f = etForm(); f.reset(); etClearErrs();
    ['id', 'label', 'color', 'icon', 'orden'].forEach(function (k) {
      if (f.elements[k] && d[k] != null) f.elements[k].value = d[k];
    });
    document.getElementById('go-etapa-modal-title').textContent = 'Editar etapa';
    etModal().classList.remove('hidden'); etPreview();
    if (window.lucide) lucide.createIcons();
  };
  window.goEtapaSubmit = function (e) {
    e.preventDefault(); etClearErrs();
    goPost(URL + '&action=etapa_save', new FormData(etForm()), function (j) {
      if (j && j.ok) { goEtapaClose(); goReload('#go-pipe-region'); }
      else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
        var p = etForm().querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
      });
    });
    return false;
  };
  window.goEtapaDelete = function (id, label) {
    goConfirm('Se eliminará la etapa <strong>' + label + '</strong>. Solo es posible si no tiene oportunidades dentro.', function () {
      goPost(URL + '&action=etapa_delete', { id: id }, function (j) { if (j && j.ok) goReload('#go-pipe-region'); });
    }, { title: '¿Eliminar etapa?' });
  };
  // Vista previa en vivo del modal de etapa
  document.addEventListener('input', function (e) {
    if (e.target && e.target.closest && e.target.closest('#go-etapa-form')) etPreview();
  });
  document.addEventListener('change', function (e) {
    if (e.target && e.target.closest && e.target.closest('#go-etapa-form')) etPreview();
  });
})();
</script>
