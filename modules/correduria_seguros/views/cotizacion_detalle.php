<?php
/**
 * MOD-05 · MULTICOTIZACIÓN — detalle con tabla comparativa de opciones.
 * Botones: enviar propuesta, convertir en póliza (modal de selección),
 * generar PDF, duplicar, marcar rechazada, eliminar.
 * Paneles laterales: cliente, prospecto origen, póliza a renovar.
 * ?convertir=1 abre directamente el modal de conversión.
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/mod_cotizaciones.php';

$flash = $module_action_result ?? null;
$id = (int)($_GET['id'] ?? 0);
$quote = cs_fetch('cs_cotizaciones', $id);
if (!$quote) { echo '<div data-ds-accent="danger" data-ds-accent-role="text" class="p-4 text-sm">Cotización no encontrada.</div>'; return; }
cs_require('ver');

$options  = cs_cot_options($pdo, $id);
$agente   = $quote['agent_id'] ? cs_fetch('cs_agents', (int)$quote['agent_id'], true) : null;
$cliente  = $quote['client_id'] ? cs_fetch('cs_clients', (int)$quote['client_id'], true) : null;
$prospect = $quote['prospect_id'] ? cs_fetch('cs_prospectos', (int)$quote['prospect_id'], true) : null;
$renewPol = $quote['renewal_policy_id'] ? cs_fetch('cs_polizas', (int)$quote['renewal_policy_id'], true) : null;
$target   = cs_cot_target_name($quote);
$openConvert = !empty($_GET['convertir']) ? 'true' : 'false';
$isClosed = in_array($quote['status'], ['aceptada'], true);
$wonPolicy = null;
if ($isClosed) {
    $st = $pdo->prepare('SELECT * FROM cs_polizas WHERE source_quote_id = ? AND deleted_at IS NULL LIMIT 1');
    $st->execute([$id]);
    $wonPolicy = $st->fetch() ?: null;
}
?>
<?php echo cs_flash_toast($flash); echo cs_saved_toast(); ?>
<div data-module-root="correduria_seguros">
  <?php
  $hdr = '';
  if (cs_can('editar') && !$isClosed) $hdr .= cs_btn(cs_url('cotizacion_form', ['id' => $id]), 'pencil', 'Editar', 'secondary');
  if (cs_can('editar') && in_array($quote['status'], ['borrador', 'enviada'], true)) {
      $hdr .= '<button type="button" onclick="csCotSendD(' . $id . ')" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="send" class="w-3.5 h-3.5"></i>Enviar propuesta</button>';
  }
  if (cs_can('editar') && !$isClosed && $options) {
      $hdr .= '<button type="button" onclick="csCotConvertOpen()" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="shield-plus" class="w-3.5 h-3.5"></i>Convertir en póliza</button>';
  }
  $hdr .= '<form method="POST" action="router.php?view=correduria_cotizaciones&action=cot_pdf" target="_blank" class="inline">
             <input type="hidden" name="id" value="' . $id . '">
             <button class="' . s(ui_button_classes('secondary', 'sm')) . '">
             <i data-lucide="file-down" class="w-3.5 h-3.5"></i>Generar PDF</button></form>';
  if (cs_can('crear')) $hdr .= '<button type="button" onclick="csCotDuplicateD(' . $id . ')" class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="copy" class="w-3.5 h-3.5"></i>Duplicar</button>';
  if (cs_can('editar') && $quote['status'] === 'enviada') {
      $hdr .= '<button type="button" onclick="csCotReject(' . $id . ', \'' . s(addslashes($quote['quote_number'])) . '\')" class="' . s(ui_button_classes('danger', 'sm')) . '"><i data-lucide="x-circle" class="w-3.5 h-3.5"></i>Marcar rechazada</button>';
  }
  echo cs_page_header('clipboard-list', s($quote['quote_number']) . ' ' . cs_badge(cs_quote_statuses(), $quote['status']),
      s($target) . ' · ' . s(cs_type_label($quote['insurance_type'])) . ' · válida hasta ' . cs_date_es($quote['valid_until']),
      $hdr, cs_url('cotizaciones'), 'Volver a cotizaciones');
  ?>

  <?php if ($wonPolicy): ?>
  <div data-ds-tone="success" class="mb-4 flex items-center gap-2.5 rounded-xl px-4 py-3">
    <i data-lucide="check-circle-2" class="w-4 h-4 shrink-0"></i>
    <p class="text-[12.5px] flex-1">Cotización aceptada y convertida en la póliza
      <a href="<?php echo s(cs_url('poliza_detalle', ['id' => (int)$wonPolicy['id']])); ?>" hx-get="<?php echo s(cs_url('poliza_detalle', ['id' => (int)$wonPolicy['id']])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="font-bold underline"><?php echo s($wonPolicy['policy_number']); ?></a>.</p>
  </div>
  <?php endif; ?>

  <div class="grid grid-cols-1 xl:grid-cols-4 gap-4">
    <!-- Comparativa -->
    <div class="xl:col-span-3">
      <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
        <div class="px-4 py-3 border-b border-secondary/10 bg-neutral/20">
          <p class="text-[12.5px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="layers" class="w-4 h-4 text-tertiary"></i>Comparativa de opciones (<?php echo count($options); ?>)</p>
          <p class="text-[11.5px] text-secondary mt-0.5"><?php echo s((string)$quote['risk_description']); ?></p>
        </div>
        <?php if (!$options): ?>
          <div class="p-8 text-center text-secondary text-sm"><i data-lucide="layers" class="w-6 h-6 mx-auto mb-2 text-secondary"></i>Sin opciones. Edita la cotización para añadirlas.</div>
        <?php else: ?>
        <div class="overflow-x-auto">
          <table class="w-full text-[12.5px]">
            <thead>
              <tr class="border-b border-secondary/10">
                <th class="px-3.5 py-2.5 text-left text-[11px] font-semibold uppercase tracking-wide text-secondary w-36 bg-neutral/40">Concepto</th>
                <?php foreach ($options as $o): ?>
                <th class="px-3.5 py-2.5 text-left align-top min-w-[180px] <?php echo $o['is_recommended'] ? 'bg-tertiary/10' : ''; ?>">
                  <p class="text-[13px] font-bold text-primary"><?php echo s((string)$o['company_name_cache']); ?></p>
                  <div class="flex flex-wrap gap-1 mt-1">
                    <?php if ($o['is_recommended']): ?><span class="<?= htmlspecialchars(ui_badge_classes('warning', 'soft', 'xs'), ENT_QUOTES) ?>">★ Recomendada</span><?php endif; ?>
                    <?php if ($o['is_selected']): ?><span class="<?= htmlspecialchars(ui_badge_classes('success', 'soft', 'xs'), ENT_QUOTES) ?>">✓ Seleccionada</span><?php endif; ?>
                  </div>
                </th>
                <?php endforeach; ?>
              </tr>
            </thead>
            <tbody>
              <tr class="border-b border-secondary/10">
                <td class="px-3.5 py-2 text-[11.5px] font-semibold text-secondary bg-neutral/40">Producto</td>
                <?php foreach ($options as $o): ?><td class="px-3.5 py-2 <?php echo $o['is_recommended'] ? 'bg-tertiary/10' : ''; ?>"><?php echo s((string)($o['product_name'] ?: '—')); ?></td><?php endforeach; ?>
              </tr>
              <tr class="border-b border-secondary/10">
                <td class="px-3.5 py-2 text-[11.5px] font-semibold text-secondary bg-neutral/40">Prima anual</td>
                <?php $minPremium = min(array_map(fn($x) => (float)$x['premium_annual'], $options));
                foreach ($options as $o): ?>
                <td class="px-3.5 py-2 <?php echo $o['is_recommended'] ? 'bg-tertiary/10' : ''; ?>">
                  <span data-ds-accent="<?php echo (float)$o['premium_annual'] === $minPremium ? 'success' : 'neutral'; ?>" data-ds-accent-role="value" class="text-[15px] font-bold"><?php echo cs_money($o['premium_annual']); ?></span>
                  <?php if ((float)$o['premium_annual'] === $minPremium && count($options) > 1): ?><span data-ds-accent="success" data-ds-accent-role="text" class="text-[10px] font-bold block">mejor precio</span><?php endif; ?>
                </td>
                <?php endforeach; ?>
              </tr>
              <tr class="border-b border-secondary/10">
                <td class="px-3.5 py-2 text-[11.5px] font-semibold text-secondary bg-neutral/40">Prima mensual</td>
                <?php foreach ($options as $o): ?><td class="px-3.5 py-2 text-secondary <?php echo $o['is_recommended'] ? 'bg-tertiary/10' : ''; ?>"><?php echo cs_money($o['premium_monthly']); ?></td><?php endforeach; ?>
              </tr>
              <tr class="border-b border-secondary/10 align-top">
                <td class="px-3.5 py-2 text-[11.5px] font-semibold text-secondary bg-neutral/40">Coberturas</td>
                <?php foreach ($options as $o): $cov = json_decode((string)$o['coverages'], true) ?: []; ?>
                <td class="px-3.5 py-2 <?php echo $o['is_recommended'] ? 'bg-tertiary/10' : ''; ?>">
                  <?php if (!$cov): ?><span class="text-secondary">—</span><?php endif; ?>
                  <?php foreach ($cov as $cv): ?><p class="flex items-start gap-1 text-[12px] py-0.5"><span data-ds-accent="success" data-ds-accent-role="text" class="shrink-0">✅</span><?php echo s($cv); ?></p><?php endforeach; ?>
                </td>
                <?php endforeach; ?>
              </tr>
              <tr class="border-b border-secondary/10 align-top">
                <td class="px-3.5 py-2 text-[11.5px] font-semibold text-secondary bg-neutral/40">Exclusiones</td>
                <?php foreach ($options as $o): $exc = json_decode((string)$o['exclusions'], true) ?: []; ?>
                <td class="px-3.5 py-2 <?php echo $o['is_recommended'] ? 'bg-tertiary/10' : ''; ?>">
                  <?php if (!$exc): ?><span class="text-secondary">—</span><?php endif; ?>
                  <?php foreach ($exc as $ex): ?><p class="flex items-start gap-1 text-[12px] py-0.5"><span data-ds-accent="danger" data-ds-accent-role="text" class="shrink-0">❌</span><?php echo s($ex); ?></p><?php endforeach; ?>
                </td>
                <?php endforeach; ?>
              </tr>
              <tr class="border-b border-secondary/10">
                <td class="px-3.5 py-2 text-[11.5px] font-semibold text-secondary bg-neutral/40">Franquicia</td>
                <?php foreach ($options as $o): ?><td class="px-3.5 py-2 <?php echo $o['is_recommended'] ? 'bg-tertiary/10' : ''; ?>"><?php echo $o['deductible'] !== null ? cs_money($o['deductible']) : 'Sin franquicia'; ?></td><?php endforeach; ?>
              </tr>
              <tr>
                <td class="px-3.5 py-2 text-[11.5px] font-semibold text-secondary bg-neutral/40">Notas</td>
                <?php foreach ($options as $o): ?><td class="px-3.5 py-2 text-[11.5px] text-secondary <?php echo $o['is_recommended'] ? 'bg-tertiary/10' : ''; ?>"><?php echo s((string)($o['notes'] ?: '—')); ?></td><?php endforeach; ?>
              </tr>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Paneles laterales -->
    <div class="space-y-4">
      <div class="bg-surface rounded-xl border border-secondary/10 p-4">
        <p class="text-[12px] font-semibold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="info" class="w-3.5 h-3.5 text-tertiary"></i>Datos de la cotización</p>
        <?php foreach ([
            'Nº' => $quote['quote_number'], 'Estado' => cs_quote_statuses()[$quote['status']]['label'] ?? $quote['status'],
            'Tipo' => cs_type_label($quote['insurance_type']),
            'Objeto' => $quote['insured_object'] ?: '—',
            'Capital' => $quote['insured_capital'] !== null ? cs_money($quote['insured_capital']) : '—',
            'Creada' => cs_date_es($quote['created_at']), 'Enviada' => $quote['sent_at'] ? cs_datetime_es($quote['sent_at']) : '—',
            'Válida hasta' => cs_date_es($quote['valid_until']),
            'Agente' => $agente ? cs_agent_name($agente) : '—',
        ] as $k => $vv): ?>
        <div class="flex justify-between gap-3 border-b border-dotted border-secondary/10 py-1.5">
          <span class="text-[12px] text-secondary"><?php echo s($k); ?></span>
          <span class="text-[12.5px] font-medium text-primary text-right"><?php echo s((string)$vv); ?></span>
        </div>
        <?php endforeach; ?>
        <?php if ($quote['notes']): ?><p class="text-[11.5px] text-secondary mt-2 bg-neutral/40 rounded-lg p-2 border border-secondary/10"><?php echo s($quote['notes']); ?></p><?php endif; ?>
      </div>

      <?php
      if ($cliente) {
          echo cs_integration_panel('CLIENTES', 'user', 'Asegurado', (function () use ($cliente) {
              $cn = cs_client_name($cliente);
              $cu = cs_url('cliente_detalle', ['id' => (int)$cliente['id']]);
              return '<div class="flex items-center gap-2.5">' . cs_avatar($cn, 'w-9 h-9')
                   . '<div class="flex-1"><a href="' . s($cu) . '" hx-get="' . s($cu) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-[13px] font-semibold text-primary hover:text-tertiary">' . s($cn) . '</a>'
                   . '<p class="text-[11.5px] text-secondary">' . s((string)$cliente['nif']) . ' · ' . s((string)$cliente['email']) . '</p></div></div>';
          })());
      }
      if ($prospect) {
          echo cs_integration_panel('PROSPECTOS', 'trending-up', 'Prospecto origen', (function () use ($prospect) {
              $pn = trim(($prospect['first_name'] ?? '') . ' ' . ($prospect['last_name'] ?? '')) ?: (string)$prospect['company_name'];
              $pu = cs_url('prospecto_detalle', ['id' => (int)$prospect['id']]);
              return '<a href="' . s($pu) . '" hx-get="' . s($pu) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-[13px] font-semibold text-primary hover:text-tertiary">' . s($pn) . '</a>'
                   . '<p class="text-[11.5px] text-secondary mt-0.5">' . s($prospect['lead_number']) . ' · ' . cs_badge(cs_prospect_stages(), $prospect['stage']) . '</p>';
          })());
      }
      if ($renewPol) {
          echo cs_integration_panel('POLIZAS', 'refresh-ccw', 'Póliza a renovar', (function () use ($renewPol) {
              $pu = cs_url('poliza_detalle', ['id' => (int)$renewPol['id']]);
              return '<a href="' . s($pu) . '" hx-get="' . s($pu) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-[13px] font-semibold text-primary hover:text-tertiary">' . s($renewPol['policy_number']) . '</a>'
                   . '<p class="text-[11.5px] text-secondary mt-0.5">' . s((string)$renewPol['company_name_cache']) . ' · prima actual ' . cs_money($renewPol['premium_annual']) . ' · vence ' . cs_date_es($renewPol['end_date']) . '</p>';
          })());
      }
      ?>
    </div>
  </div>

  <!-- Modal convertir en póliza: foco, portal y cierre explícito de CorePines. -->
  <div id="cs-cot-convert-modal" data-core-pines-modal-root="1" hidden aria-hidden="true" class="core-pines-modal"
       x-data="{ convertOption: <?php echo (int)($options[0]['id'] ?? 0); ?> }"
       x-init="if (<?php echo $openConvert; ?> && window.CorePines) $nextTick(() => window.CorePines.openModal($el, { initialFocus: '[name=\"convert_option\"]' }))">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
      <section role="dialog" aria-modal="true" aria-labelledby="cs-cot-convert-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
        <header class="core-pines-modal__header">
          <p id="cs-cot-convert-title" class="text-[14px] font-bold text-primary flex items-center gap-1.5"><i data-lucide="shield-plus" class="w-4 h-4 text-tertiary"></i>Convertir en póliza</p>
          <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar"><i data-lucide="x" class="w-4 h-4"></i></button>
        </header>
        <div class="core-pines-modal__body p-5">
          <p class="text-[12px] text-secondary mb-3">¿Qué opción ha elegido el cliente? Se creará la póliza con los datos de la opción seleccionada<?php echo !$cliente && $prospect ? ' y se dará de alta el prospecto como cliente' : ''; ?>.</p>
          <div class="space-y-2 mb-4">
            <?php foreach ($options as $o): ?>
            <label class="flex items-center gap-2.5 p-3 rounded-lg border border-secondary/10 cursor-pointer transition-colors"
                   :class="parseInt(convertOption) === <?php echo (int)$o['id']; ?> ? 'border-tertiary/40 bg-tertiary/10' : 'border-secondary/10 hover:bg-neutral'">
              <input type="radio" name="convert_option" value="<?php echo (int)$o['id']; ?>" x-model="convertOption" class="<?= htmlspecialchars(ui_field_classes('choice'), ENT_QUOTES) ?>">
              <span class="flex-1">
                <span class="block text-[13px] font-semibold text-primary"><?php echo s((string)$o['company_name_cache']); ?> · <?php echo s((string)($o['product_name'] ?: 'Sin producto')); ?></span>
                <span class="block text-[11.5px] text-secondary"><?php echo cs_money($o['premium_annual']); ?>/año<?php echo $o['is_recommended'] ? ' · ★ recomendada' : ''; ?></span>
              </span>
            </label>
            <?php endforeach; ?>
          </div>
        </div>
        <footer class="flex justify-end gap-2 border-t border-secondary/10 px-5 py-4">
          <button type="button" data-core-pines-modal-close="1" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="button" @click="csCotConvert(<?php echo $id; ?>, convertOption); window.CorePines.closeModal('cs-cot-convert-modal')"
                  class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">
            <i data-lucide="shield-plus" class="w-3.5 h-3.5"></i>Crear póliza</button>
        </footer>
      </section>
    </div>
  </div>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-cotizacion-detalle">
(function () {
  if (window.__csCotDetalleInit) return;
  window.__csCotDetalleInit = true;

  window.csCotConvertOpen = function () {
    var modal = document.getElementById('cs-cot-convert-modal');
    if (modal && window.CorePines) window.CorePines.openModal(modal, { initialFocus: '[name="convert_option"]' });
  };

  window.csCotSendD = function (id) {
    csConfirm('Se enviará la propuesta comparativa por email y la cotización pasará a «Enviada».', function () {
      csPost('router.php?view=correduria_cotizaciones&action=cot_send', { id: id }, function (j) {
        if (j && j.ok && window.htmx) htmx.ajax('GET', 'router.php?view=correduria_cotizacion_detalle&id=' + id, { target: '#main-content', swap: 'innerHTML' });
      });
    }, { title: 'Enviar propuesta al cliente', danger: false, okLabel: 'Enviar' });
  };
  window.csCotDuplicateD = function (id) {
    csPost('router.php?view=correduria_cotizaciones&action=cot_duplicate', { id: id }, function (j) {
      if (j && j.ok && j.id && window.htmx) htmx.ajax('GET', 'router.php?view=correduria_cotizacion_detalle&id=' + j.id, { target: '#main-content', swap: 'innerHTML' });
    });
  };
  window.csCotReject = function (id, num) {
    csConfirm('La cotización <strong>' + num + '</strong> se marcará como rechazada por el cliente.', function () {
      csPost('router.php?view=correduria_cotizaciones&action=cot_send', { id: id, op: 'reject' }, function (j) {
        if (j && j.ok && window.htmx) htmx.ajax('GET', 'router.php?view=correduria_cotizacion_detalle&id=' + id, { target: '#main-content', swap: 'innerHTML' });
      });
    }, { title: '¿Marcar como rechazada?' });
  };
  window.csCotConvert = function (id, optionId) {
    csPost('router.php?view=correduria_cotizaciones&action=cot_convert', { id: id, option_id: optionId }, function (j) {
      if (j && j.ok && j.link && window.htmx) htmx.ajax('GET', j.link, { target: '#main-content', swap: 'innerHTML' });
    });
  };
})();
</script>
