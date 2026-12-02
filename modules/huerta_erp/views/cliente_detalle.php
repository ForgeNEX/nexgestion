<?php
/**
 * Grupo Huerta · Reformas — FICHA DE CLIENTE.
 * Cabecera con contacto/NIF/zona + KPIs (obras, PEC aceptado, cobrado y
 * pendiente de cobro) + alerta de INACTIVIDAD (>180 días sin interacción) con
 * botón de campaña de reactivación (cliente_reactivar).
 * Pestañas (?tab=, patrón docuinmo — las forms conservan &tab=):
 *   interacciones · timeline unificado hue_interacciones por client_id
 *                   (llamadas, emails, visitas, whatsapp, campañas) + alta
 *                   manual (cliente_interaccion_save)
 *   obras         · hue_obras del cliente con progreso y estado
 *   presupuestos  · hue_presupuestos con PEC/estado/versión
 *   cobros        · cobros del cliente (hue_tesoreria) + enlace a sus facturas
 *                   en la facturación del CORE (el módulo no factura)
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
hue_require('ver');
hue_clients_ensure_columns();

$flash = $module_action_result ?? null;
$id    = (int)($_GET['id'] ?? 0);
$tab   = (string)($_GET['tab'] ?? 'interacciones');

$st = $pdo->prepare("SELECT * FROM clients WHERE id = ?");
$st->execute([$id]);
$cli = $st->fetch();

if (!$cli) {
    echo '<div data-module-root="huerta_erp" class="p-8 text-center text-secondary">'
       . hue_page_header('user-x', 'Cliente no encontrado', '', '', 'router.php?view=hue_clientes', 'Volver a clientes')
       . '<p class="text-sm">El cliente solicitado no existe.</p></div>' . hue_shared_js();
    return;
}

// Contadores por pestaña
$nInter = (int)$pdo->query("SELECT COUNT(*) FROM hue_interacciones WHERE client_id = $id")->fetchColumn();
$nObras = (int)$pdo->query("SELECT COUNT(*) FROM hue_obras WHERE client_id = $id")->fetchColumn();
$nPres  = (int)$pdo->query("SELECT COUNT(*) FROM hue_presupuestos WHERE client_id = $id")->fetchColumn();
$stCob  = $pdo->prepare("SELECT t.*, o.numero AS obra_numero, c.numero AS cert_numero
                          FROM hue_tesoreria t
                          LEFT JOIN hue_obras o ON o.id = t.obra_id
                          LEFT JOIN hue_certificaciones c ON c.id = t.certificacion_id
                         WHERE t.tipo = 'cobro' AND (t.client_id = ? OR o.client_id = ?)
                         ORDER BY t.fecha_prevista DESC, t.id DESC");
$stCob->execute([$id, $id]);
$cobros = $stCob->fetchAll();
$nCob   = count($cobros);

// KPIs
$kPec       = (float)$pdo->query("SELECT COALESCE(SUM(pec),0) FROM hue_presupuestos WHERE client_id = $id AND estado = 'aceptado'")->fetchColumn();
$kCobrado   = 0.0; $kPendiente = 0.0; $kVencido = 0.0;
foreach ($cobros as $cb) {
    if ($cb['estado'] === 'realizado') $kCobrado += (float)$cb['importe'];
    else $kPendiente += (float)$cb['importe'];
    if ($cb['estado'] === 'vencido' || ($cb['estado'] === 'previsto' && (string)$cb['fecha_prevista'] < date('Y-m-d'))) $kVencido += (float)$cb['importe'];
}

// Inactividad (>180 días sin interacción)
$ultima = $pdo->query("SELECT MAX(created_at) FROM hue_interacciones WHERE client_id = $id")->fetchColumn() ?: null;
$ts = $ultima ? (strtotime((string)$ultima) ?: null) : null;
$diasInact = $ts !== null ? max(0, (int)floor((time() - $ts) / 86400)) : null;
$inactivo  = $ts === null || $diasInact > 180;

$base = 'router.php?view=hue_cliente_detalle&id=' . $id;
$tabs = [
    'interacciones' => ['label' => 'Interacciones', 'url' => $base . '&tab=interacciones', 'icon' => 'messages-square', 'count' => $nInter],
    'obras'         => ['label' => 'Obras',         'url' => $base . '&tab=obras',         'icon' => 'hard-hat',        'count' => $nObras],
    'presupuestos'  => ['label' => 'Presupuestos',  'url' => $base . '&tab=presupuestos',  'icon' => 'calculator',      'count' => $nPres],
    'cobros'        => ['label' => 'Cobros',        'url' => $base . '&tab=cobros',        'icon' => 'wallet',          'count' => $nCob],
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
<div data-module-root="huerta_erp" x-data>
  <?= hue_flash_toast($flash) ?><?= hue_saved_toast() ?>
  <?= hue_page_header('user-round', s((string)$cli['name']),
        trim(s((string)($cli['nif'] ?? '')) . (!empty($cli['nif']) && !empty($cli['address']) ? ' · ' : '') . s((string)($cli['address'] ?? '')), ' ·') ?: 'Ficha del cliente de reformas',
        ($inactivo
            ? '<button type="button" onclick="hueCliDetReactivar()" class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="megaphone" class="w-3.5 h-3.5"></i>Campaña de reactivación</button>'
            : '<span class="' . s(ui_badge_classes('success', 'soft', 'sm')) . '"><i data-lucide="activity" class="w-3.5 h-3.5"></i>Cliente activo</span>'),
        'router.php?view=hue_clientes', 'Volver a clientes') ?>

  <?php $hueCodPortal = hue_portal_codigo($id); ?>
  <div class="mb-4 flex flex-wrap items-center gap-2 text-[12px] text-secondary">
    <span>Código de acceso al portal del cliente:</span>
    <button id="hue-client-portal-copy" type="button" aria-label="Copiar código de acceso al portal" class="<?= s(ui_button_classes('secondary', 'sm')) ?> font-mono tracking-[0.15em]"
            title="Copiar el código" onclick="hueCliDetCopyCode()"><span id="hue-client-portal-code"><?= s($hueCodPortal) ?></span></button>
    <span class="text-[11px] text-secondary">Se lo facilitas al cliente junto con su email para entrar en el portal.</span>
  </div>

  <?php if ($inactivo): ?>
  <div data-ds-tone="warning" class="mb-4 flex items-start gap-2 bg-surface border border-secondary/10 rounded-xl px-4 py-3">
    <i data-lucide="moon" data-ds-accent="warning" data-ds-accent-role="text" class="w-4 h-4 mt-0.5 shrink-0"></i>
    <p class="text-[12.5px] text-primary"><strong>Cliente inactivo:</strong>
      <?= $diasInact !== null ? $diasInact . ' días sin interacción (última: ' . s(hue_date_es($ultima)) . ').' : 'sin ninguna interacción registrada.' ?>
      Lanza una campaña de reactivación para retomar el contacto.</p>
  </div>
  <?php endif; ?>

  <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3 mb-4">
    <?php
    $kpiCards = [
        ['id' => 'cliente_obras', 'label' => 'Obras contratadas', 'value' => (string)$nObras, 'tab' => 'obras', 'icon' => 'hard-hat'],
        ['id' => 'cliente_pec_aceptado', 'label' => 'PEC aceptado acumulado', 'value' => hue_money($kPec), 'tab' => 'presupuestos', 'icon' => 'calculator'],
        ['id' => 'cliente_cobrado', 'label' => 'Cobrado', 'value' => hue_money($kCobrado), 'tab' => 'cobros', 'icon' => 'wallet'],
        ['id' => 'cliente_pendiente_cobro', 'label' => 'Pendiente de cobro', 'value' => hue_money($kPendiente), 'tab' => 'cobros', 'icon' => 'clock', 'tone' => $kVencido > 0 ? 'warning' : 'neutral', 'emphasis' => $kVencido > 0],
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
      <p class="flex items-center gap-1.5 text-secondary"><i data-lucide="phone" class="w-3.5 h-3.5 text-secondary"></i><?= !empty($cli['phone']) ? s((string)$cli['phone']) : '—' ?></p>
      <p class="flex items-center gap-1.5 text-secondary"><i data-lucide="mail" class="w-3.5 h-3.5 text-secondary"></i><?= !empty($cli['email']) ? s((string)$cli['email']) : '—' ?></p>
      <p class="flex items-center gap-1.5 text-secondary"><i data-lucide="map-pin" class="w-3.5 h-3.5 text-secondary"></i><?= !empty($cli['address']) ? s((string)$cli['address']) : '—' ?></p>
      <p class="flex items-center gap-1.5 text-secondary"><i data-lucide="calendar" class="w-3.5 h-3.5 text-secondary"></i>Alta: <?= s(hue_date_es($cli['created_at'] ?? null) ?: '—') ?></p>
    </div>
  </div>

  <?= hue_tabs($tabs, $tab, '#main-content') ?>

  <div id="hue-clidet-tab">
  <?php if ($tab === 'interacciones'):
      $st = $pdo->prepare("SELECT i.*, u.name AS user_name FROM hue_interacciones i LEFT JOIN users u ON u.id = i.user_id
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
              $tone = hue_badge_tone($m['color']); ?>
          <li class="ml-5">
            <span data-ds-accent="<?= s($tone) ?>" data-ds-accent-role="text" class="absolute -left-3 flex items-center justify-center w-6 h-6 rounded-full border border-current bg-surface"><i data-lucide="<?= s($m['icon']) ?>" class="w-3 h-3"></i></span>
            <div class="flex flex-wrap items-center gap-2">
              <?= hue_badge($tiposInter, $it['tipo']) ?>
              <p class="text-[13px] font-semibold text-primary"><?= s((string)$it['titulo']) ?></p>
            </div>
            <?php if (!empty($it['detalle'])): ?><p class="text-[12px] text-secondary mt-1 leading-snug"><?= nl2br(s((string)$it['detalle'])) ?></p><?php endif; ?>
            <p class="text-[10.5px] text-secondary mt-1"><?= s(hue_datetime_es($it['created_at'])) ?> · <?= s((string)($it['user_name'] ?? 'Usuario')) ?> · <?= s(hue_ago($it['created_at'])) ?></p>
          </li>
          <?php endforeach; ?>
        </ol>
        <?php endif; ?>
      </div>
      <div class="bg-surface rounded-xl border border-secondary/10 p-4 h-fit">
        <p class="text-[12px] font-semibold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="plus-circle" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Registrar interacción manual</p>
        <form onsubmit="return hueCliInterSubmit(event)" class="space-y-2.5">
          <input type="hidden" name="client_id" value="<?= $id ?>">
          <div><?= hue_label('Tipo') ?>
            <select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <?php foreach ($tiposInter as $k => $m): if ($k === 'campana') continue; ?><option value="<?= s($k) ?>"><?= s($m['label']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div><?= hue_label('Título', true) ?><input name="titulo" placeholder="Llamada de cortesía…" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="titulo" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Detalle') ?><textarea name="detalle" rows="3" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea></div>
          <div><?= hue_label('Fecha programada (tareas)') ?><input name="fecha" type="date" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> w-full">Registrar</button>
        </form>
      </div>
    </div>

  <?php elseif ($tab === 'obras'):
      $st = $pdo->prepare("SELECT * FROM hue_obras WHERE client_id = ? ORDER BY id DESC");
      $st->execute([$id]);
      $obras = $st->fetchAll(); ?>
    <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <div class="overflow-x-auto"><table class="w-full text-[13px]">
        <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
          <?= hue_th_plain('Obra') ?><?= hue_th_plain('Tipo') ?><?= hue_th_plain('Estado') ?><?= hue_th_plain('Progreso') ?>
          <?= hue_th_plain('Inicio') ?><?= hue_th_plain('Fin previsto') ?><?= hue_th_plain('Contratado', 'right') ?>
        </tr></thead>
        <tbody>
          <?php if (!$obras) echo hue_empty(7, 'Este cliente no tiene obras.', 'hard-hat'); ?>
          <?php foreach ($obras as $o): $pct = min(100, max(0, (float)$o['progreso_pct'])); ?>
          <tr class="border-b border-secondary/5 hover:bg-neutral/20">
            <td class="px-3 py-2"><span class="font-semibold text-primary"><?= s((string)$o['numero']) ?></span><div class="text-[11.5px] text-secondary truncate max-w-[220px]"><?= s((string)$o['nombre']) ?></div></td>
            <td class="px-3 py-2"><?= hue_type_chip($o['tipo_obra']) ?></td>
            <td class="px-3 py-2"><?= hue_badge(hue_estados_obra(), $o['estado']) ?></td>
            <td class="px-3 py-2 min-w-[140px]">
              <div class="flex items-center gap-2">
                <div data-ds-component="progress" data-ds-accent="primary" role="progressbar" aria-label="Progreso de obra <?= s((string)$o['numero']) ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int)round($pct) ?>" class="flex-1 h-2 rounded-full bg-neutral overflow-hidden"><div data-ds-accent-role="indicator" class="h-full rounded-full" style="width:<?= number_format($pct, 2, '.', '') ?>%"></div></div>
                <span class="text-[11px] text-secondary tabular-nums"><?= s(hue_pct($pct, 0)) ?></span>
              </div>
            </td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s(hue_date_es($o['fecha_inicio'])) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s(hue_date_es($o['fecha_fin_prevista'])) ?></td>
            <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= s(hue_money($o['importe_contratado'])) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>

  <?php elseif ($tab === 'presupuestos'):
      $st = $pdo->prepare("SELECT * FROM hue_presupuestos WHERE client_id = ? ORDER BY id DESC");
      $st->execute([$id]);
      $pres = $st->fetchAll(); ?>
    <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <div class="overflow-x-auto"><table class="w-full text-[13px]">
        <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
          <?= hue_th_plain('Número') ?><?= hue_th_plain('Tipo obra') ?><?= hue_th_plain('Estado') ?><?= hue_th_plain('PEC', 'right') ?>
          <?= hue_th_plain('Versión') ?><?= hue_th_plain('Válido hasta') ?><?= hue_th_plain('Fecha') ?>
        </tr></thead>
        <tbody>
          <?php if (!$pres) echo hue_empty(7, 'Sin presupuestos para este cliente.', 'calculator'); ?>
          <?php foreach ($pres as $p): $pUrl = 'router.php?view=hue_presupuesto_detalle&id=' . (int)$p['id']; ?>
          <tr class="border-b border-secondary/5 hover:bg-neutral/20">
            <td class="px-3 py-2"><a href="<?= s($pUrl) ?>" hx-get="<?= s($pUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="font-semibold text-tertiary hover:text-primary hover:underline"><?= s((string)$p['numero']) ?></a></td>
            <td class="px-3 py-2"><?= hue_type_chip($p['tipo_obra']) ?></td>
            <td class="px-3 py-2"><?= hue_badge(hue_estados_presupuesto(), $p['estado']) ?></td>
            <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= s(hue_money($p['pec'])) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]">v<?= (int)$p['version'] ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s(hue_date_es($p['valido_hasta'])) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s(hue_date_es($p['created_at'])) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>

  <?php else: // cobros
      $facUrl = hue_core_facturacion_url(['client_id' => $id]); ?>
    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
      <p class="text-[12px] text-secondary">Las facturas a este cliente se emiten en la facturación del core; aquí se sigue su cobro.</p>
      <a href="<?= s($facUrl) ?>" hx-get="<?= s($facUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="<?= s(ui_button_classes('secondary', 'sm')) ?>"><i data-lucide="receipt" class="w-3.5 h-3.5"></i>Ver facturas en la facturación del core</a>
    </div>
    <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <div class="overflow-x-auto"><table class="w-full text-[13px]">
        <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
          <?= hue_th_plain('Concepto') ?><?= hue_th_plain('Obra') ?><?= hue_th_plain('Certificación') ?><?= hue_th_plain('Factura (core)') ?>
          <?= hue_th_plain('Importe', 'right') ?><?= hue_th_plain('Estado') ?><?= hue_th_plain('Prevista') ?><?= hue_th_plain('Cobrado el') ?>
        </tr></thead>
        <tbody>
          <?php if (!$cobros) echo hue_empty(8, 'Sin cobros registrados para este cliente.', 'wallet'); ?>
          <?php foreach ($cobros as $cb): ?>
          <tr class="border-b border-secondary/5 hover:bg-neutral/20">
            <td class="px-3 py-2 font-medium"><?= s((string)$cb['concepto']) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s((string)($cb['obra_numero'] ?: '—')) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s((string)($cb['cert_numero'] ?: '—')) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px] font-mono"><?= s((string)(($cb['factura_ref'] ?? '') ?: '—')) ?></td>
            <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= s(hue_money($cb['importe'])) ?></td>
            <td class="px-3 py-2"><?= hue_badge(hue_estados_tesoreria(), $cb['estado']) ?></td>
            <td class="px-3 py-2"><?= $cb['estado'] === 'realizado' ? '<span class="text-secondary text-[12px]">' . s(hue_date_es($cb['fecha_prevista'])) . '</span>' : hue_countdown_chip($cb['fecha_prevista']) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s(hue_date_es($cb['fecha_real']) ?: '—') ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>
  <?php endif; ?>
  </div>
</div>
<?= hue_shared_js() ?>
<script data-fragment-script="hue-cliente-detalle">
(function () {
  if (window.__goCliDetInit) return;
  window.__goCliDetInit = true;

  function cliId() {
    var el = document.querySelector('#hue-clidet-tab input[name=client_id]');
    if (el) return el.value;
    return new URLSearchParams(window.location.search).get('id');
  }
  function detUrl(tab) { return 'router.php?view=hue_cliente_detalle&id=' + cliId() + '&tab=' + (tab || 'interacciones'); }
  function reload(tab) { if (window.htmx) htmx.ajax('GET', detUrl(tab), { target: '#main-content', swap: 'innerHTML' }); }

  window.hueCliDetCopyCode = function () {
    var code = document.getElementById('hue-client-portal-code');
    if (code && window.CorePines) window.CorePines.copyText({ value: code.textContent || '', successMessage: 'Código copiado.', errorMessage: 'No se pudo copiar el código.' });
  };

  window.hueCliInterSubmit = function (e) {
    e.preventDefault();
    var f = e.target;
    f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); });
    huePost(detUrl('interacciones') + '&action=cliente_interaccion_save', new FormData(f), function (j) {
      if (j && j.ok) reload('interacciones');
      else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
        var p = f.querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
      });
    });
    return false;
  };

  window.hueCliDetReactivar = function () {
    hueConfirm('Se registrará una interacción de <strong>campaña de reactivación</strong> en la ficha del cliente y quedará un aviso de seguimiento.', function () {
      var id = new URLSearchParams(window.location.search).get('id') || cliId();
      huePost('router.php?view=hue_cliente_detalle&id=' + id + '&action=cliente_reactivar', { id: id }, function (j) {
        if (j && j.ok) reload('interacciones');
      });
    }, { title: '¿Lanzar reactivación?', danger: false, okLabel: 'Lanzar campaña' });
  };
})();
</script>
