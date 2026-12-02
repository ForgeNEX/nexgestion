<?php
/**
 * NEX Obras · gob_clientes360 — CLIENTE · Historial 360°.
 * Deriva de gestion_obras/views/cliente_detalle.php (obras_cliente_detalle).
 * Es la vista MÁS transversal de la suite en lecturas: cada pestaña/KPI de
 * tabla ajena (gob_obras, gob_presupuestos, gob_incidencias, gob_facturas) va
 * detrás de gob_table_exists + try/catch y se OCULTA entera si falta el
 * hermano. El timeline (gob_interacciones, tabla propia) se muestra siempre.
 * Cabecera con contacto/NIF/zona + KPIs (obras, presupuestos y PEC, facturado,
 * incidencias postventa abiertas) + alerta de INACTIVIDAD (>180 días sin
 * interacción) con botón de campaña de reactivación (gob360_cliente_reactivar).
 * Pestañas (?tab=, patrón docuinmo — las forms conservan &tab=):
 *   interacciones · timeline unificado gob_interacciones por client_id
 *                   (llamadas, emails, visitas, whatsapp, campañas) + alta
 *                   manual (gob360_cliente_interaccion_save)
 *   obras         · gob_obras del cliente con progreso y estado
 *   presupuestos  · gob_presupuestos con PEC/estado/versión
 *   incidencias   · gob_incidencias ámbito postventa del cliente
 *   facturas      · gob_facturas emitidas al cliente
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
gob_require('ver');
gob_clients_ensure_columns();

$flash = $module_action_result ?? null;
$id    = (int)($_GET['id'] ?? 0);
$tab   = (string)($_GET['tab'] ?? 'interacciones');

$st = $pdo->prepare("SELECT * FROM clients WHERE id = ?");
$st->execute([$id]);
$cli = $st->fetch();

if (!$cli) {
    echo '<div data-module-root="gob_clientes360" class="p-8 text-center text-secondary">'
       . gob_page_header('user-x', 'Cliente no encontrado', '', '', 'router.php?view=gobcl_clientes', 'Volver a clientes')
       . '<p class="text-sm">El cliente solicitado no existe.</p></div>' . gob_shared_js();
    return;
}

// Probes de módulos hermanos (degradación: sin tabla → pestaña/KPI ocultos)
$hasObras = gob_table_exists($pdo, 'gob_obras');
$hasPres  = gob_table_exists($pdo, 'gob_presupuestos');
$hasInc   = gob_table_exists($pdo, 'gob_incidencias');
$hasFac   = gob_table_exists($pdo, 'gob_facturas');

// Contadores por pestaña (los de tabla ajena, solo si el hermano está)
$nInter = (int)$pdo->query("SELECT COUNT(*) FROM gob_interacciones WHERE client_id = $id")->fetchColumn();
$nObras = $nPres = $nInc = $nFac = 0;
$kPec = $kFacturado = 0.0; $kIncAb = 0;
try {
    if ($hasObras) $nObras = (int)$pdo->query("SELECT COUNT(*) FROM gob_obras WHERE client_id = $id")->fetchColumn();
} catch (Throwable $e) { $hasObras = false; }
try {
    if ($hasPres) {
        $nPres = (int)$pdo->query("SELECT COUNT(*) FROM gob_presupuestos WHERE client_id = $id")->fetchColumn();
        $kPec  = (float)$pdo->query("SELECT COALESCE(SUM(pec),0) FROM gob_presupuestos WHERE client_id = $id AND estado = 'aceptado'")->fetchColumn();
    }
} catch (Throwable $e) { $hasPres = false; }
try {
    if ($hasInc) {
        $nInc   = (int)$pdo->query("SELECT COUNT(*) FROM gob_incidencias WHERE client_id = $id AND ambito = 'postventa'")->fetchColumn();
        $kIncAb = (int)$pdo->query("SELECT COUNT(*) FROM gob_incidencias WHERE client_id = $id AND ambito = 'postventa' AND estado IN ('abierta','en_curso')")->fetchColumn();
    }
} catch (Throwable $e) { $hasInc = false; }
try {
    if ($hasFac) {
        $nFac       = (int)$pdo->query("SELECT COUNT(*) FROM gob_facturas WHERE client_id = $id AND direccion = 'emitida'")->fetchColumn();
        $kFacturado = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM gob_facturas WHERE client_id = $id AND direccion = 'emitida' AND estado != 'rectificada'")->fetchColumn();
    }
} catch (Throwable $e) { $hasFac = false; }

// Inactividad (>180 días sin interacción)
$ultima = $pdo->query("SELECT MAX(created_at) FROM gob_interacciones WHERE client_id = $id")->fetchColumn() ?: null;
$ts = $ultima ? (strtotime((string)$ultima) ?: null) : null;
$diasInact = $ts !== null ? max(0, (int)floor((time() - $ts) / 86400)) : null;
$inactivo  = $ts === null || $diasInact > 180;

$base = 'router.php?view=gobcl_cliente_detalle&id=' . $id;
$tabs = ['interacciones' => ['label' => 'Interacciones', 'url' => $base . '&tab=interacciones', 'icon' => 'messages-square', 'count' => $nInter]];
if ($hasObras) $tabs['obras']        = ['label' => 'Obras',        'url' => $base . '&tab=obras',        'icon' => 'hard-hat',     'count' => $nObras];
if ($hasPres)  $tabs['presupuestos'] = ['label' => 'Presupuestos', 'url' => $base . '&tab=presupuestos', 'icon' => 'calculator',   'count' => $nPres];
if ($hasInc)   $tabs['incidencias']  = ['label' => 'Postventa',    'url' => $base . '&tab=incidencias',  'icon' => 'shield-alert', 'count' => $nInc];
if ($hasFac)   $tabs['facturas']     = ['label' => 'Facturas',     'url' => $base . '&tab=facturas',     'icon' => 'receipt',      'count' => $nFac];
if (!isset($tabs[$tab])) $tab = 'interacciones';

$tiposInter = gob360_tipos_interaccion();
?>
<div data-module-root="gob_clientes360" x-data>
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('user-round', s((string)$cli['name']),
        trim(s((string)($cli['nif'] ?? '')) . (!empty($cli['nif']) && !empty($cli['address']) ? ' · ' : '') . s((string)($cli['address'] ?? '')), ' ·') ?: 'Historial 360° del cliente',
        ($inactivo
            ? '<button type="button" id="gob360-guide-reactivar" onclick="gob360CliDetReactivar()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-amber-300 bg-amber-50 text-amber-700 text-[12.5px] font-semibold hover:bg-amber-100"><i data-lucide="megaphone" class="w-3.5 h-3.5"></i>Campaña de reactivación</button>'
            : '<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-700 text-[11.5px] font-semibold"><i data-lucide="activity" class="w-3.5 h-3.5"></i>Cliente activo</span>')
        . gob360_guide_button('cliente_detalle'),
        'router.php?view=gobcl_clientes', 'Volver a clientes') ?>

  <?php if ($inactivo): ?>
  <div class="mb-4 flex items-start gap-2 bg-amber-50 border border-amber-200 rounded-xl px-4 py-3">
    <i data-lucide="moon" class="w-4 h-4 text-amber-600 mt-0.5 shrink-0"></i>
    <p class="text-[12.5px] text-amber-800"><strong>Cliente inactivo:</strong>
      <?= $diasInact !== null ? $diasInact . ' días sin interacción (última: ' . s(gob_date_es($ultima)) . ').' : 'sin ninguna interacción registrada.' ?>
      Lanza una campaña de reactivación para retomar el contacto.</p>
  </div>
  <?php endif; ?>

  <?php
  // KPIs solo de los hermanos presentes; el de interacciones (tabla propia) ancla la fila
  $kpis = [['label' => 'Interacciones registradas', 'value' => $nInter, 'color' => 'indigo', 'icon' => 'messages-square', 'url' => $base . '&tab=interacciones']];
  if ($hasObras) $kpis[] = ['label' => 'Obras contratadas',       'value' => $nObras,               'color' => 'blue',    'icon' => 'hard-hat',   'url' => $base . '&tab=obras'];
  if ($hasPres)  $kpis[] = ['label' => 'PEC aceptado acumulado',  'value' => gob_money($kPec),      'color' => 'indigo',  'icon' => 'calculator', 'url' => $base . '&tab=presupuestos'];
  if ($hasFac)   $kpis[] = ['label' => 'Facturado (emitidas)',    'value' => gob_money($kFacturado), 'color' => 'emerald', 'icon' => 'receipt',    'url' => $base . '&tab=facturas'];
  if ($hasInc)   $kpis[] = ['label' => 'Incidencias PV abiertas', 'value' => $kIncAb, 'color' => $kIncAb > 0 ? 'rose' : 'slate', 'icon' => 'shield-alert', 'url' => $base . '&tab=incidencias'];
  ?>
  <div id="gob360-guide-kpis"><?= gob_kpis($kpis) ?></div>

  <div id="gob360-guide-ficha" class="bg-surface rounded-xl border border-slate-200 p-3.5 mb-4">
    <div class="grid grid-cols-1 md:grid-cols-4 gap-2 text-[12.5px]">
      <p class="flex items-center gap-1.5 text-secondary"><i data-lucide="phone" class="w-3.5 h-3.5 text-slate-400"></i><?= $cli['phone'] ? s((string)$cli['phone']) : '—' ?></p>
      <p class="flex items-center gap-1.5 text-secondary"><i data-lucide="mail" class="w-3.5 h-3.5 text-slate-400"></i><?= $cli['email'] ? s((string)$cli['email']) : '—' ?></p>
      <p class="flex items-center gap-1.5 text-secondary"><i data-lucide="map-pin" class="w-3.5 h-3.5 text-slate-400"></i><?= !empty($cli['address']) ? s((string)$cli['address']) : '—' ?></p>
      <p class="flex items-center gap-1.5 text-secondary"><i data-lucide="calendar" class="w-3.5 h-3.5 text-slate-400"></i>Alta: <?= s(gob_date_es($cli['created_at'])) ?></p>
    </div>
  </div>

  <div id="gob360-guide-tabs"><?= gob_tabs($tabs, $tab, '#main-content') ?></div>

  <div id="gob360-clidet-tab">
  <?php if ($tab === 'interacciones'):
      $st = $pdo->prepare("SELECT i.*, u.name AS user_name FROM gob_interacciones i LEFT JOIN users u ON u.id = i.user_id
                           WHERE i.client_id = ? ORDER BY i.created_at DESC, i.id DESC");
      $st->execute([$id]);
      $timeline = $st->fetchAll(); ?>
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
      <div class="lg:col-span-2 bg-surface rounded-xl border border-slate-200 p-4">
        <p class="text-[12px] font-semibold text-primary mb-4 flex items-center gap-1.5"><i data-lucide="history" class="w-3.5 h-3.5 text-indigo-500"></i>Timeline unificado (llamadas, emails, visitas, whatsapp, campañas)</p>
        <?php if (!$timeline): ?>
          <p class="text-[12.5px] text-secondary text-center py-6"><i data-lucide="message-square-dashed" class="w-5 h-5 mx-auto mb-2 text-slate-300"></i>Sin interacciones registradas con este cliente.</p>
        <?php else: ?>
        <ol class="relative border-l border-slate-200 ml-3 space-y-4">
          <?php foreach ($timeline as $it):
              $m = $tiposInter[$it['tipo']] ?? $tiposInter['nota'];
              $c = gob_color_classes($m['color']); ?>
          <li class="ml-5">
            <span class="absolute -left-3 flex items-center justify-center w-6 h-6 rounded-full border <?= $c['badge'] ?>"><i data-lucide="<?= s($m['icon']) ?>" class="w-3 h-3"></i></span>
            <div class="flex flex-wrap items-center gap-2">
              <?= gob_badge($tiposInter, $it['tipo']) ?>
              <p class="text-[13px] font-semibold text-primary"><?= s((string)$it['titulo']) ?></p>
              <?php if ($it['entity_type'] === 'lead'): ?><span class="<?= htmlspecialchars(ui_badge_classes('info', 'soft', 'xs'), ENT_QUOTES) ?>">etapa lead</span><?php endif; ?>
            </div>
            <?php if (!empty($it['detalle'])): ?><p class="text-[12px] text-secondary mt-1 leading-snug"><?= nl2br(s((string)$it['detalle'])) ?></p><?php endif; ?>
            <p class="text-[10.5px] text-slate-400 mt-1"><?= s(gob_datetime_es($it['created_at'])) ?> · <?= s((string)($it['user_name'] ?? 'Usuario')) ?> · <?= s(gob_ago($it['created_at'])) ?></p>
          </li>
          <?php endforeach; ?>
        </ol>
        <?php endif; ?>
      </div>
      <div class="bg-surface rounded-xl border border-slate-200 p-4 h-fit">
        <p class="text-[12px] font-semibold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="plus-circle" class="w-3.5 h-3.5 text-indigo-500"></i>Registrar interacción manual</p>
        <form hx-boost="false" onsubmit="return gob360CliInterSubmit(event)" class="space-y-2.5">
          <input type="hidden" name="client_id" value="<?= $id ?>">
          <div><?= gob_label('Tipo') ?>
            <select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <?php foreach ($tiposInter as $k => $m): if ($k === 'campana') continue; ?><option value="<?= s($k) ?>"><?= s($m['label']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div><?= gob_label('Título', true) ?><input name="titulo" placeholder="Llamada de cortesía…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="titulo" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Detalle') ?><textarea name="detalle" rows="3" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea></div>
          <div><?= gob_label('Fecha programada (tareas)') ?><input name="fecha" type="date" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> w-full">Registrar</button>
        </form>
      </div>
    </div>

  <?php elseif ($tab === 'obras'):
      $st = $pdo->prepare("SELECT * FROM gob_obras WHERE client_id = ? ORDER BY id DESC");
      $st->execute([$id]);
      $obras = $st->fetchAll(); ?>
    <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
      <div class="overflow-x-auto"><table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200"><tr>
          <?= gob_th_plain('Obra') ?><?= gob_th_plain('Tipo') ?><?= gob_th_plain('Estado') ?><?= gob_th_plain('Progreso') ?>
          <?= gob_th_plain('Inicio') ?><?= gob_th_plain('Fin previsto') ?><?= gob_th_plain('Contratado', 'right') ?>
        </tr></thead>
        <tbody>
          <?php if (!$obras) echo gob_empty(7, 'Este cliente no tiene obras.', 'hard-hat'); ?>
          <?php foreach ($obras as $o): $pct = min(100, max(0, (float)$o['progreso_pct'])); ?>
          <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
            <td class="px-3 py-2"><span class="font-semibold text-indigo-700"><?= s((string)$o['numero']) ?></span><div class="text-[11.5px] text-secondary truncate max-w-[220px]"><?= s((string)$o['nombre']) ?></div></td>
            <td class="px-3 py-2"><?= gob_type_chip($o['tipo_obra']) ?></td>
            <td class="px-3 py-2"><?= gob_badge(gob360_estados_obra(), $o['estado']) ?></td>
            <td class="px-3 py-2 min-w-[140px]">
              <div class="flex items-center gap-2">
                <div class="flex-1 h-2 rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full bg-indigo-500" style="width:<?= $pct ?>%"></div></div>
                <span class="text-[11px] text-secondary tabular-nums"><?= s(gob_pct($pct, 0)) ?></span>
              </div>
            </td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s(gob_date_es($o['fecha_inicio'])) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s(gob_date_es($o['fecha_fin_prevista'])) ?></td>
            <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= s(gob_money($o['importe_contratado'])) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>

  <?php elseif ($tab === 'presupuestos'):
      $st = $pdo->prepare("SELECT * FROM gob_presupuestos WHERE client_id = ? ORDER BY id DESC");
      $st->execute([$id]);
      $pres = $st->fetchAll(); ?>
    <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
      <div class="overflow-x-auto"><table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200"><tr>
          <?= gob_th_plain('Número') ?><?= gob_th_plain('Tipo obra') ?><?= gob_th_plain('Estado') ?><?= gob_th_plain('PEC', 'right') ?>
          <?= gob_th_plain('Versión') ?><?= gob_th_plain('Válido hasta') ?><?= gob_th_plain('Fecha') ?>
        </tr></thead>
        <tbody>
          <?php if (!$pres) echo gob_empty(7, 'Sin presupuestos para este cliente.', 'calculator'); ?>
          <?php $presActivo = gob_module_active('gob_presupuestos'); ?>
          <?php foreach ($pres as $p): $pUrl = 'router.php?view=gobp_presupuesto_detalle&id=' . (int)$p['id']; ?>
          <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
            <td class="px-3 py-2"><?php if ($presActivo): ?><a href="<?= s($pUrl) ?>" hx-get="<?= s($pUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="font-semibold text-indigo-700 hover:underline"><?= s((string)$p['numero']) ?></a><?php else: ?><span class="font-semibold text-indigo-700"><?= s((string)$p['numero']) ?></span><?php endif; ?></td>
            <td class="px-3 py-2"><?= gob_type_chip($p['tipo_obra']) ?></td>
            <td class="px-3 py-2"><?= gob_badge(gob360_estados_presupuesto(), $p['estado']) ?></td>
            <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= s(gob_money($p['pec'])) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]">v<?= (int)$p['version'] ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s(gob_date_es($p['valido_hasta'])) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s(gob_date_es($p['created_at'])) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>

  <?php elseif ($tab === 'incidencias'):
      $st = $pdo->prepare("SELECT i.*, o.numero AS obra_numero FROM gob_incidencias i LEFT JOIN gob_obras o ON o.id = i.obra_id
                           WHERE i.client_id = ? AND i.ambito = 'postventa' ORDER BY i.id DESC");
      $st->execute([$id]);
      $incs = $st->fetchAll(); ?>
    <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
      <div class="overflow-x-auto"><table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200"><tr>
          <?= gob_th_plain('Nº') ?><?= gob_th_plain('Título') ?><?= gob_th_plain('Tipo defecto') ?><?= gob_th_plain('Obra origen') ?>
          <?= gob_th_plain('Estado') ?><?= gob_th_plain('Límite') ?><?= gob_th_plain('Resolución') ?>
        </tr></thead>
        <tbody>
          <?php if (!$incs) echo gob_empty(7, 'Sin incidencias postventa. Buen síntoma.', 'shield-check'); ?>
          <?php foreach ($incs as $i): ?>
          <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
            <td class="px-3 py-2 font-semibold text-indigo-700"><?= s((string)$i['numero']) ?></td>
            <td class="px-3 py-2"><span class="font-medium"><?= s((string)$i['titulo']) ?></span>
              <?php if ($i['descripcion']): ?><div class="text-[11.5px] text-secondary truncate max-w-[240px]"><?= s((string)$i['descripcion']) ?></div><?php endif; ?></td>
            <td class="px-3 py-2"><?= gob_badge(gob360_tipos_incidencia(), $i['tipo']) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s((string)($i['obra_numero'] ?: '—')) ?></td>
            <td class="px-3 py-2"><?= gob_badge(gob360_estados_incidencia(), $i['estado']) ?></td>
            <td class="px-3 py-2"><?= in_array($i['estado'], ['abierta', 'en_curso'], true) ? gob_countdown_chip($i['fecha_limite']) : '<span class="text-secondary text-[12px]">' . s(gob_date_es($i['fecha_limite'])) . '</span>' ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s(gob_date_es($i['fecha_resolucion'])) ?: '—' ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>

  <?php else: // facturas — el JOIN a gob_obras (módulo Obras) solo si su tabla está
      $joinObra = $hasObras ? "LEFT JOIN gob_obras o ON o.id = f.obra_id" : "";
      $colObra  = $hasObras ? "o.numero" : "NULL";
      $st = $pdo->prepare("SELECT f.*, $colObra AS obra_numero FROM gob_facturas f $joinObra
                           WHERE f.client_id = ? AND f.direccion = 'emitida' ORDER BY date(f.fecha) DESC, f.id DESC");
      $st->execute([$id]);
      $facs = $st->fetchAll(); ?>
    <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
      <div class="overflow-x-auto"><table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200"><tr>
          <?= gob_th_plain('Número') ?><?= gob_th_plain('Concepto') ?><?= gob_th_plain('Obra') ?><?= gob_th_plain('Base', 'right') ?>
          <?= gob_th_plain('IVA', 'right') ?><?= gob_th_plain('Total', 'right') ?><?= gob_th_plain('Estado') ?><?= gob_th_plain('Vencimiento') ?>
        </tr></thead>
        <tbody>
          <?php if (!$facs) echo gob_empty(8, 'Sin facturas emitidas a este cliente.', 'receipt'); ?>
          <?php foreach ($facs as $f): ?>
          <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
            <td class="px-3 py-2 font-semibold text-indigo-700"><?= s((string)$f['numero']) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px] max-w-[200px] truncate"><?= s((string)($f['concepto'] ?: '—')) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s((string)($f['obra_numero'] ?: '—')) ?></td>
            <td class="px-3 py-2 text-right tabular-nums"><?= s(gob_money($f['base'])) ?></td>
            <td class="px-3 py-2 text-right tabular-nums text-secondary"><?= s(gob_pct($f['iva_pct'], 0)) ?></td>
            <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= s(gob_money($f['total'])) ?></td>
            <td class="px-3 py-2"><?= gob_badge(gob360_estados_factura(), $f['estado']) ?></td>
            <td class="px-3 py-2"><?= $f['estado'] === 'emitida' ? gob_countdown_chip($f['vencimiento']) : '<span class="text-secondary text-[12px]">' . s(gob_date_es($f['vencimiento'])) . '</span>' ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>
  <?php endif; ?>
  </div>
</div>
<?php
$gob360GuideDet = [
    ['sel' => null, 'title' => 'Historial 360° del cliente', 'text' => 'Toda la relación con el cliente en un solo sitio: interacciones (llamadas, emails, visitas, whatsapp…), y si tienes los módulos hermanos instalados, también sus obras, presupuestos, incidencias postventa y facturas.'],
];
if ($inactivo) {
    $gob360GuideDet[] = ['sel' => '#gob360-guide-reactivar', 'title' => 'Campaña de reactivación', 'text' => 'Este cliente lleva más de 180 días sin ninguna interacción registrada. El botón lanza una campaña: registra una interacción de tipo «campaña» en el timeline y notifica al agente asignado.'];
}
$gob360GuideDet[] = ['sel' => '#gob360-guide-kpis', 'title' => 'Indicadores del cliente', 'text' => 'Resumen numérico según los módulos instalados: interacciones registradas, obras contratadas, PEC aceptado acumulado, facturado (emitidas) e incidencias postventa abiertas. Cada tarjeta lleva a su pestaña correspondiente.'];
$gob360GuideDet[] = ['sel' => '#gob360-guide-ficha', 'title' => 'Datos de contacto', 'text' => 'Teléfono, email, dirección y fecha de alta del cliente en el CRM.'];
$gob360GuideDet[] = ['sel' => '#gob360-guide-tabs', 'title' => 'Pestañas del historial', 'text' => 'Cambian según los módulos que tengas instalados: siempre está «Interacciones» (timeline propio de este módulo); con Obras, Presupuestos, Postventa o Facturas activos aparecen sus pestañas correspondientes con los datos de ese cliente.'];
$gob360GuideDet[] = ['sel' => 'a[href*="tab=interacciones"]', 'title' => 'Pestaña Interacciones', 'text' => 'Timeline unificado de todo el contacto con el cliente (llamadas, emails, visitas, whatsapp, reuniones, campañas de reactivación). El formulario de la derecha registra una interacción manual con tipo, título, detalle y una fecha programada opcional.'];
if ($hasObras) $gob360GuideDet[] = ['sel' => 'a[href*="tab=obras"]', 'title' => 'Pestaña Obras', 'text' => 'Obras contratadas por este cliente, con su tipo, estado, progreso, fechas e importe contratado. Viene del módulo de Obras y proyectos.'];
if ($hasPres) $gob360GuideDet[] = ['sel' => 'a[href*="tab=presupuestos"]', 'title' => 'Pestaña Presupuestos', 'text' => 'Presupuestos emitidos a este cliente: número, tipo de obra, estado (borrador, enviado, aceptado…), importe PEC, versión y validez. Si el módulo de Presupuestos está activo, el número enlaza a su ficha completa.'];
if ($hasInc) $gob360GuideDet[] = ['sel' => 'a[href*="tab=incidencias"]', 'title' => 'Pestaña Postventa', 'text' => 'Incidencias de postventa de este cliente: tipo de defecto, obra de origen, estado y fecha límite de resolución (con cuenta atrás si sigue abierta).'];
if ($hasFac) $gob360GuideDet[] = ['sel' => 'a[href*="tab=facturas"]', 'title' => 'Pestaña Facturas', 'text' => 'Facturas emitidas a este cliente: base, IVA, total, estado (emitida, pagada, vencida, rectificada) y vencimiento con cuenta atrás si sigue pendiente de cobro.'];
?>
<script data-fragment-script="gob360-guide-steps-cliente-detalle">
window.gob360GuideSteps = window.gob360GuideSteps || {};
window.gob360GuideSteps.cliente_detalle = <?= json_encode($gob360GuideDet, JSON_UNESCAPED_UNICODE) ?>;
</script>
<?= gob360_guide_engine_js() ?>
<?= gob_shared_js() ?>
<script data-fragment-script="gob360-cliente-detalle">
(function () {
  if (window.__gob360CliDetInit) return;
  window.__gob360CliDetInit = true;

  function cliId() {
    var el = document.querySelector('#gob360-clidet-tab input[name=client_id]');
    if (el) return el.value;
    return new URLSearchParams(window.location.search).get('id');
  }
  function detUrl(tab) { return 'router.php?view=gobcl_cliente_detalle&id=' + cliId() + '&tab=' + (tab || 'interacciones'); }
  function reload(tab) { if (window.htmx) htmx.ajax('GET', detUrl(tab), { target: '#main-content', swap: 'innerHTML' }); }

  window.gob360CliInterSubmit = function (e) {
    e.preventDefault();
    var f = e.target;
    f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); });
    gobPost(detUrl('interacciones') + '&action=gob360_cliente_interaccion_save', new FormData(f), function (j) {
      if (j && j.ok) reload('interacciones');
      else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
        var p = f.querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
      });
    });
    return false;
  };

  window.gob360CliDetReactivar = function () {
    gobConfirm('Se registrará una interacción de <strong>campaña de reactivación</strong> en el 360 del cliente y se notificará al agente.', function () {
      var id = new URLSearchParams(window.location.search).get('id') || cliId();
      gobPost('router.php?view=gobcl_cliente_detalle&id=' + id + '&action=gob360_cliente_reactivar', { id: id }, function (j) {
        if (j && j.ok) reload('interacciones');
      });
    }, { title: '¿Lanzar reactivación?', danger: false, okLabel: 'Lanzar campaña' });
  };
})();
</script>
