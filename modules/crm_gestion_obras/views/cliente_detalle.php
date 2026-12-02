<?php
/**
 * CORECONS · D2 CRM Comercial — CLIENTE · Historial 360°.
 * Cabecera con contacto/NIF/zona + KPIs (obras, presupuestos y PEC, facturado,
 * incidencias postventa abiertas) + alerta de INACTIVIDAD (>180 días sin
 * interacción) con botón de campaña de reactivación (cliente_reactivar).
 * Pestañas (?tab=, patrón docuinmo — las forms conservan &tab=):
 *   interacciones · timeline unificado go_interacciones por client_id
 *                   (llamadas, emails, visitas, whatsapp, campañas) + alta
 *                   manual (cliente_interaccion_save)
 *   obras         · go_obras del cliente con progreso y estado
 *   presupuestos  · go_presupuestos con PEC/estado/versión
 *   incidencias   · go_incidencias ámbito postventa del cliente
 *   facturas      · go_facturas emitidas al cliente
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
go_require('ver');
go_clients_ensure_columns();

$flash = $module_action_result ?? null;
$id    = (int)($_GET['id'] ?? 0);
$tab   = (string)($_GET['tab'] ?? 'interacciones');

$st = $pdo->prepare("SELECT * FROM clients WHERE id = ?");
$st->execute([$id]);
$cli = $st->fetch();

if (!$cli) {
    echo '<div data-module-root="crm_gestion_obras" class="p-8 text-center text-secondary">'
       . go_page_header('user-x', 'Cliente no encontrado', '', '', 'router.php?view=obras_clientes', 'Volver a clientes')
       . '<p class="text-sm">El cliente solicitado no existe.</p></div>' . go_shared_js();
    return;
}

// Contadores por pestaña
$nInter = (int)$pdo->query("SELECT COUNT(*) FROM go_interacciones WHERE client_id = $id")->fetchColumn();
$nObras = (int)$pdo->query("SELECT COUNT(*) FROM go_obras WHERE client_id = $id")->fetchColumn();
$nPres  = (int)$pdo->query("SELECT COUNT(*) FROM go_presupuestos WHERE client_id = $id")->fetchColumn();
$nInc   = (int)$pdo->query("SELECT COUNT(*) FROM go_incidencias WHERE client_id = $id AND ambito = 'postventa'")->fetchColumn();
$nFac   = (int)$pdo->query("SELECT COUNT(*) FROM go_facturas WHERE client_id = $id AND direccion = 'emitida'")->fetchColumn();

// KPIs
$kPec       = (float)$pdo->query("SELECT COALESCE(SUM(pec),0) FROM go_presupuestos WHERE client_id = $id AND estado = 'aceptado'")->fetchColumn();
$kFacturado = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM go_facturas WHERE client_id = $id AND direccion = 'emitida' AND estado != 'rectificada'")->fetchColumn();
$kIncAb     = (int)$pdo->query("SELECT COUNT(*) FROM go_incidencias WHERE client_id = $id AND ambito = 'postventa' AND estado IN ('abierta','en_curso')")->fetchColumn();

// Inactividad (>180 días sin interacción)
$ultima = $pdo->query("SELECT MAX(created_at) FROM go_interacciones WHERE client_id = $id")->fetchColumn() ?: null;
$ts = $ultima ? (strtotime((string)$ultima) ?: null) : null;
$diasInact = $ts !== null ? max(0, (int)floor((time() - $ts) / 86400)) : null;
$inactivo  = $ts === null || $diasInact > 180;

$base = 'router.php?view=obras_cliente_detalle&id=' . $id;
$tabs = [
    'interacciones' => ['label' => 'Interacciones', 'url' => $base . '&tab=interacciones', 'icon' => 'messages-square', 'count' => $nInter],
    'obras'         => ['label' => 'Obras',         'url' => $base . '&tab=obras',         'icon' => 'hard-hat',        'count' => $nObras],
    'presupuestos'  => ['label' => 'Presupuestos',  'url' => $base . '&tab=presupuestos',  'icon' => 'calculator',      'count' => $nPres],
    'incidencias'   => ['label' => 'Postventa',     'url' => $base . '&tab=incidencias',   'icon' => 'shield-alert',    'count' => $nInc],
    'facturas'      => ['label' => 'Facturas',      'url' => $base . '&tab=facturas',      'icon' => 'receipt',         'count' => $nFac],
];
if (!isset($tabs[$tab])) $tab = 'interacciones';

$tiposInter = [
    'llamada'  => ['label' => 'Llamada',  'icon' => 'phone',          'color' => 'blue'],
    'email'    => ['label' => 'Email',    'icon' => 'mail',           'color' => 'indigo'],
    'visita'   => ['label' => 'Visita',   'icon' => 'map-pin',        'color' => 'emerald'],
    'whatsapp' => ['label' => 'WhatsApp', 'icon' => 'message-circle', 'color' => 'teal'],
    'reunion'  => ['label' => 'Reunión',  'icon' => 'users',          'color' => 'violet'],
    'nota'     => ['label' => 'Nota',     'icon' => 'sticky-note',    'color' => 'slate'],
    'tarea'    => ['label' => 'Tarea',    'icon' => 'check-square',   'color' => 'amber'],
    'campana'  => ['label' => 'Campaña',  'icon' => 'megaphone',      'color' => 'fuchsia'],
];
?>
<div data-module-root="crm_gestion_obras" x-data>
  <?= go_flash_toast($flash) ?><?= go_saved_toast() ?>
  <?= go_page_header('user-round', s((string)$cli['name']),
        trim(s((string)($cli['nif'] ?? '')) . (!empty($cli['nif']) && !empty($cli['address']) ? ' · ' : '') . s((string)($cli['address'] ?? '')), ' ·') ?: 'Historial 360° del cliente',
        ($inactivo
            ? '<button type="button" onclick="goCliDetReactivar()" class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="megaphone" class="w-3.5 h-3.5"></i>Campaña de reactivación</button>'
            : '<span class="' . s(ui_badge_classes('success', 'soft', 'sm')) . '"><i data-lucide="activity" class="w-3.5 h-3.5"></i>Cliente activo</span>'),
        'router.php?view=obras_clientes', 'Volver a clientes') ?>

  <?php $goCodPortal = go_portal_codigo($id); ?>
  <div class="mb-4 flex flex-wrap items-center gap-2 text-[12px] text-secondary">
    <span>Código de acceso al portal del cliente:</span>
    <button id="go-client-portal-copy" type="button" aria-label="Copiar código de acceso al portal" class="<?= s(ui_button_classes('secondary', 'sm')) ?> font-mono tracking-[0.15em]"
            title="Copiar el código" onclick="goCliDetCopyCode()"><span id="go-client-portal-code"><?= s($goCodPortal) ?></span></button>
    <span class="text-[11px] text-secondary">Se lo facilitas al cliente junto con su email para entrar en el portal.</span>
  </div>

  <?php if ($inactivo): ?>
  <div data-ds-tone="warning" class="mb-4 flex items-start gap-2 bg-surface border border-secondary/10 rounded-xl px-4 py-3">
    <i data-lucide="moon" data-ds-accent="warning" data-ds-accent-role="text" class="w-4 h-4 mt-0.5 shrink-0"></i>
    <p class="text-[12.5px] text-primary"><strong>Cliente inactivo:</strong>
      <?= $diasInact !== null ? $diasInact . ' días sin interacción (última: ' . s(go_date_es($ultima)) . ').' : 'sin ninguna interacción registrada.' ?>
      Lanza una campaña de reactivación para retomar el contacto.</p>
  </div>
  <?php endif; ?>

  <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3 mb-4">
    <?php
    $kpiCards = [
        ['id' => 'cliente_obras', 'label' => 'Obras contratadas', 'value' => (string)$nObras, 'tab' => 'obras', 'icon' => 'hard-hat'],
        ['id' => 'cliente_pec_aceptado', 'label' => 'PEC aceptado acumulado', 'value' => go_money($kPec), 'tab' => 'presupuestos', 'icon' => 'calculator'],
        ['id' => 'cliente_facturado', 'label' => 'Facturado (emitidas)', 'value' => go_money($kFacturado), 'tab' => 'facturas', 'icon' => 'receipt'],
        ['id' => 'cliente_incidencias_abiertas', 'label' => 'Incidencias PV abiertas', 'value' => (string)$kIncAb, 'tab' => 'incidencias', 'icon' => 'shield-alert', 'tone' => $kIncAb > 0 ? 'warning' : 'neutral', 'emphasis' => $kIncAb > 0],
    ];
    foreach ($kpiCards as $card) {
        $tabUrl = $base . '&tab=' . $card['tab'];
        $coreKpiCard = [
            'id' => $card['id'], 'label' => $card['label'], 'value' => $card['value'],
            'tone' => $card['tone'] ?? 'neutral', 'emphasis' => $card['emphasis'] ?? false,
            'href' => $tabUrl, 'hx' => ['get' => $tabUrl, 'target' => '#main-content', 'swap' => 'innerHTML', 'pushUrl' => 'true'],
            'surface' => true, 'density' => 'compact',
        ];
        include __DIR__ . '/../../../views/partials/core_kpi_card.php';
    }
    unset($card, $coreKpiCard, $kpiCards, $tabUrl);
    ?>
  </div>

  <div class="bg-surface rounded-xl border border-secondary/10 p-3.5 mb-4">
    <div class="grid grid-cols-1 md:grid-cols-4 gap-2 text-[12.5px]">
      <p class="flex items-center gap-1.5 text-secondary"><i data-lucide="phone" class="w-3.5 h-3.5 text-secondary"></i><?= $cli['phone'] ? s((string)$cli['phone']) : '—' ?></p>
      <p class="flex items-center gap-1.5 text-secondary"><i data-lucide="mail" class="w-3.5 h-3.5 text-secondary"></i><?= $cli['email'] ? s((string)$cli['email']) : '—' ?></p>
      <p class="flex items-center gap-1.5 text-secondary"><i data-lucide="map-pin" class="w-3.5 h-3.5 text-secondary"></i><?= $cli['address'] ? s((string)$cli['address']) : '—' ?></p>
      <p class="flex items-center gap-1.5 text-secondary"><i data-lucide="calendar" class="w-3.5 h-3.5 text-secondary"></i>Alta: <?= s(go_date_es($cli['created_at'])) ?></p>
    </div>
  </div>

  <?= go_tabs($tabs, $tab, '#main-content') ?>

  <div id="go-clidet-tab">
  <?php if ($tab === 'interacciones'):
      $st = $pdo->prepare("SELECT i.*, u.name AS user_name FROM go_interacciones i LEFT JOIN users u ON u.id = i.user_id
                           WHERE i.client_id = ? ORDER BY i.created_at DESC, i.id DESC");
      $st->execute([$id]);
      $timeline = $st->fetchAll(); ?>
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
      <div class="lg:col-span-2 bg-surface rounded-xl border border-secondary/10 p-4">
        <p class="text-[12px] font-semibold text-primary mb-4 flex items-center gap-1.5"><i data-lucide="history" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Timeline unificado (llamadas, emails, visitas, whatsapp, campañas)</p>
        <?php if (!$timeline): ?>
          <p class="text-[12.5px] text-secondary text-center py-6"><i data-lucide="message-square-dashed" class="w-5 h-5 mx-auto mb-2 text-secondary"></i>Sin interacciones registradas con este cliente.</p>
        <?php else: ?>
        <ol class="relative border-l border-secondary/15 ml-3 space-y-4">
          <?php foreach ($timeline as $it):
              $m = $tiposInter[$it['tipo']] ?? $tiposInter['nota'];
              $tone = go_badge_tone($m['color']); ?>
          <li class="ml-5">
            <span data-ds-accent="<?= s($tone) ?>" data-ds-accent-role="text" class="absolute -left-3 flex items-center justify-center w-6 h-6 rounded-full border border-current bg-surface"><i data-lucide="<?= s($m['icon']) ?>" class="w-3 h-3"></i></span>
            <div class="flex flex-wrap items-center gap-2">
              <?= go_badge($tiposInter, $it['tipo']) ?>
              <p class="text-[13px] font-semibold text-primary"><?= s((string)$it['titulo']) ?></p>
              <?php if ($it['entity_type'] === 'lead'): ?><span class="<?= htmlspecialchars(ui_badge_classes('info', 'soft', 'xs'), ENT_QUOTES) ?>">etapa lead</span><?php endif; ?>
            </div>
            <?php if (!empty($it['detalle'])): ?><p class="text-[12px] text-secondary mt-1 leading-snug"><?= nl2br(s((string)$it['detalle'])) ?></p><?php endif; ?>
            <p class="text-[10.5px] text-secondary mt-1"><?= s(go_datetime_es($it['created_at'])) ?> · <?= s((string)($it['user_name'] ?? 'Usuario')) ?> · <?= s(go_ago($it['created_at'])) ?></p>
          </li>
          <?php endforeach; ?>
        </ol>
        <?php endif; ?>
      </div>
      <div class="bg-surface rounded-xl border border-secondary/10 p-4 h-fit">
        <p class="text-[12px] font-semibold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="plus-circle" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Registrar interacción manual</p>
        <form onsubmit="return goCliInterSubmit(event)" class="space-y-2.5">
          <input type="hidden" name="client_id" value="<?= $id ?>">
          <div><?= go_label('Tipo') ?>
            <select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <?php foreach ($tiposInter as $k => $m): if ($k === 'campana') continue; ?><option value="<?= s($k) ?>"><?= s($m['label']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div><?= go_label('Título', true) ?><input name="titulo" placeholder="Llamada de cortesía…" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="titulo" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= go_label('Detalle') ?><textarea name="detalle" rows="3" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea></div>
          <div><?= go_label('Fecha programada (tareas)') ?><input name="fecha" type="date" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> w-full">Registrar</button>
        </form>
      </div>
    </div>

  <?php elseif ($tab === 'obras'):
      $st = $pdo->prepare("SELECT * FROM go_obras WHERE client_id = ? ORDER BY id DESC");
      $st->execute([$id]);
      $obras = $st->fetchAll(); ?>
    <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <div class="overflow-x-auto"><table class="w-full text-[13px]">
        <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
          <?= go_th_plain('Obra') ?><?= go_th_plain('Tipo') ?><?= go_th_plain('Estado') ?><?= go_th_plain('Progreso') ?>
          <?= go_th_plain('Inicio') ?><?= go_th_plain('Fin previsto') ?><?= go_th_plain('Contratado', 'right') ?>
        </tr></thead>
        <tbody>
          <?php if (!$obras) echo go_empty(7, 'Este cliente no tiene obras.', 'hard-hat'); ?>
          <?php foreach ($obras as $o): $pct = min(100, max(0, (float)$o['progreso_pct'])); ?>
          <tr class="border-b border-secondary/5 hover:bg-neutral/20">
            <td class="px-3 py-2"><span class="font-semibold text-primary"><?= s((string)$o['numero']) ?></span><div class="text-[11.5px] text-secondary truncate max-w-[220px]"><?= s((string)$o['nombre']) ?></div></td>
            <td class="px-3 py-2"><?= go_type_chip($o['tipo_obra']) ?></td>
            <td class="px-3 py-2"><?= go_badge(go_estados_obra(), $o['estado']) ?></td>
            <td class="px-3 py-2 min-w-[140px]">
              <div class="flex items-center gap-2">
                <div data-ds-component="progress" data-ds-accent="primary" role="progressbar" aria-label="Progreso de obra <?= s((string)$o['numero']) ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int)round($pct) ?>" class="flex-1 h-2 rounded-full bg-neutral overflow-hidden"><div data-ds-accent-role="indicator" class="h-full rounded-full" style="width:<?= number_format($pct, 2, '.', '') ?>%"></div></div>
                <span class="text-[11px] text-secondary tabular-nums"><?= s(go_pct($pct, 0)) ?></span>
              </div>
            </td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s(go_date_es($o['fecha_inicio'])) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s(go_date_es($o['fecha_fin_prevista'])) ?></td>
            <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= s(go_money($o['importe_contratado'])) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>

  <?php elseif ($tab === 'presupuestos'):
      $st = $pdo->prepare("SELECT * FROM go_presupuestos WHERE client_id = ? ORDER BY id DESC");
      $st->execute([$id]);
      $pres = $st->fetchAll(); ?>
    <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <div class="overflow-x-auto"><table class="w-full text-[13px]">
        <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
          <?= go_th_plain('Número') ?><?= go_th_plain('Tipo obra') ?><?= go_th_plain('Estado') ?><?= go_th_plain('PEC', 'right') ?>
          <?= go_th_plain('Versión') ?><?= go_th_plain('Válido hasta') ?><?= go_th_plain('Fecha') ?>
        </tr></thead>
        <tbody>
          <?php if (!$pres) echo go_empty(7, 'Sin presupuestos para este cliente.', 'calculator'); ?>
          <?php foreach ($pres as $p): $pUrl = 'router.php?view=obras_presupuesto_detalle&id=' . (int)$p['id']; ?>
          <tr class="border-b border-secondary/5 hover:bg-neutral/20">
            <td class="px-3 py-2"><a href="<?= s($pUrl) ?>" hx-get="<?= s($pUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="font-semibold text-tertiary hover:text-primary hover:underline"><?= s((string)$p['numero']) ?></a></td>
            <td class="px-3 py-2"><?= go_type_chip($p['tipo_obra']) ?></td>
            <td class="px-3 py-2"><?= go_badge(go_estados_presupuesto(), $p['estado']) ?></td>
            <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= s(go_money($p['pec'])) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]">v<?= (int)$p['version'] ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s(go_date_es($p['valido_hasta'])) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s(go_date_es($p['created_at'])) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>

  <?php elseif ($tab === 'incidencias'):
      $st = $pdo->prepare("SELECT i.*, o.numero AS obra_numero FROM go_incidencias i LEFT JOIN go_obras o ON o.id = i.obra_id
                           WHERE i.client_id = ? AND i.ambito = 'postventa' ORDER BY i.id DESC");
      $st->execute([$id]);
      $incs = $st->fetchAll(); ?>
    <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <div class="overflow-x-auto"><table class="w-full text-[13px]">
        <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
          <?= go_th_plain('Nº') ?><?= go_th_plain('Título') ?><?= go_th_plain('Tipo defecto') ?><?= go_th_plain('Obra origen') ?>
          <?= go_th_plain('Estado') ?><?= go_th_plain('Límite') ?><?= go_th_plain('Resolución') ?>
        </tr></thead>
        <tbody>
          <?php if (!$incs) echo go_empty(7, 'Sin incidencias postventa. Buen síntoma.', 'shield-check'); ?>
          <?php foreach ($incs as $i): ?>
          <tr class="border-b border-secondary/5 hover:bg-neutral/20">
            <td class="px-3 py-2 font-semibold text-primary"><?= s((string)$i['numero']) ?></td>
            <td class="px-3 py-2"><span class="font-medium"><?= s((string)$i['titulo']) ?></span>
              <?php if ($i['descripcion']): ?><div class="text-[11.5px] text-secondary truncate max-w-[240px]"><?= s((string)$i['descripcion']) ?></div><?php endif; ?></td>
            <td class="px-3 py-2"><?= go_badge(go_tipos_incidencia(), $i['tipo']) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s((string)($i['obra_numero'] ?: '—')) ?></td>
            <td class="px-3 py-2"><?= go_badge(go_estados_incidencia(), $i['estado']) ?></td>
            <td class="px-3 py-2"><?= in_array($i['estado'], ['abierta', 'en_curso'], true) ? go_countdown_chip($i['fecha_limite']) : '<span class="text-secondary text-[12px]">' . s(go_date_es($i['fecha_limite'])) . '</span>' ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s(go_date_es($i['fecha_resolucion'])) ?: '—' ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>

  <?php else: // facturas
      $st = $pdo->prepare("SELECT f.*, o.numero AS obra_numero FROM go_facturas f LEFT JOIN go_obras o ON o.id = f.obra_id
                           WHERE f.client_id = ? AND f.direccion = 'emitida' ORDER BY date(f.fecha) DESC, f.id DESC");
      $st->execute([$id]);
      $facs = $st->fetchAll(); ?>
    <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <div class="overflow-x-auto"><table class="w-full text-[13px]">
        <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
          <?= go_th_plain('Número') ?><?= go_th_plain('Concepto') ?><?= go_th_plain('Obra') ?><?= go_th_plain('Base', 'right') ?>
          <?= go_th_plain('IVA', 'right') ?><?= go_th_plain('Total', 'right') ?><?= go_th_plain('Estado') ?><?= go_th_plain('Vencimiento') ?>
        </tr></thead>
        <tbody>
          <?php if (!$facs) echo go_empty(8, 'Sin facturas emitidas a este cliente.', 'receipt'); ?>
          <?php foreach ($facs as $f): ?>
          <tr class="border-b border-secondary/5 hover:bg-neutral/20">
            <td class="px-3 py-2 font-semibold text-primary"><?= s((string)$f['numero']) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px] max-w-[200px] truncate"><?= s((string)($f['concepto'] ?: '—')) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s((string)($f['obra_numero'] ?: '—')) ?></td>
            <td class="px-3 py-2 text-right tabular-nums"><?= s(go_money($f['base'])) ?></td>
            <td class="px-3 py-2 text-right tabular-nums text-secondary"><?= s(go_pct($f['iva_pct'], 0)) ?></td>
            <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= s(go_money($f['total'])) ?></td>
            <td class="px-3 py-2"><?= go_badge(go_estados_factura(), $f['estado']) ?></td>
            <td class="px-3 py-2"><?= $f['estado'] === 'emitida' ? go_countdown_chip($f['vencimiento']) : '<span class="text-secondary text-[12px]">' . s(go_date_es($f['vencimiento'])) . '</span>' ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>
  <?php endif; ?>
  </div>
</div>
<?= go_shared_js() ?>
<script data-fragment-script="go-cliente-detalle">
(function () {
  if (window.__goCliDetInit) return;
  window.__goCliDetInit = true;

  function cliId() {
    var el = document.querySelector('#go-clidet-tab input[name=client_id]');
    if (el) return el.value;
    return new URLSearchParams(window.location.search).get('id');
  }
  function detUrl(tab) { return 'router.php?view=obras_cliente_detalle&id=' + cliId() + '&tab=' + (tab || 'interacciones'); }
  function reload(tab) { if (window.htmx) htmx.ajax('GET', detUrl(tab), { target: '#main-content', swap: 'innerHTML' }); }

  window.goCliDetCopyCode = function () {
    var code = document.getElementById('go-client-portal-code');
    if (code && window.CorePines) window.CorePines.copyText({ value: code.textContent || '', successMessage: 'Código copiado.', errorMessage: 'No se pudo copiar el código.' });
  };

  window.goCliInterSubmit = function (e) {
    e.preventDefault();
    var f = e.target;
    f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); });
    goPost(detUrl('interacciones') + '&action=cliente_interaccion_save', new FormData(f), function (j) {
      if (j && j.ok) reload('interacciones');
      else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
        var p = f.querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
      });
    });
    return false;
  };

  window.goCliDetReactivar = function () {
    goConfirm('Se registrará una interacción de <strong>campaña de reactivación</strong> en el 360 del cliente y se notificará al agente.', function () {
      var id = new URLSearchParams(window.location.search).get('id') || cliId();
      goPost('router.php?view=obras_cliente_detalle&id=' + id + '&action=cliente_reactivar', { id: id }, function (j) {
        if (j && j.ok) reload('interacciones');
      });
    }, { title: '¿Lanzar reactivación?', danger: false, okLabel: 'Lanzar campaña' });
  };
})();
</script>
