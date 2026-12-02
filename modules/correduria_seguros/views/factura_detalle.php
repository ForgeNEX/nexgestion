<?php
/**
 * MOD-12 · FACTURACIÓN — ficha de factura.
 * Cabecera con badges · importes destacados · acciones contextuales por
 * estado (pendiente → pagar/fraccionar/anular · fraccionada → cobrar plazos ·
 * vencida → cobrar/anular) · panel de fraccionamiento (2-12 plazos mensuales,
 * solo sin plazos cobrados) · historial de auditoría · PDF.
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/mod_facturacion.php';

$flash = $module_action_result ?? null;
$id  = (int)($_GET['id'] ?? 0);
$fac = cs_fetch('cs_facturas', $id);
if (!$fac) { echo '<div data-ds-accent="danger" data-ds-accent-role="text" class="p-4 text-sm">Factura no encontrada (quizá está en la papelera).</div>'; return; }
cs_require('ver');

$stp = $pdo->prepare('SELECT * FROM cs_factura_pagos WHERE factura_id = ? ORDER BY installment_number');
$stp->execute([$id]);
$plazos = $stp->fetchAll();
$paidCount   = count(array_filter($plazos, fn($p) => $p['status'] === 'pagado'));
$paidAmount  = array_sum(array_map(fn($p) => $p['status'] === 'pagado' ? (float)$p['amount'] : 0, $plazos));
$pendAmount  = array_sum(array_map(fn($p) => $p['status'] !== 'pagado' ? (float)$p['amount'] : 0, $plazos));

$sta = $pdo->prepare("SELECT * FROM cs_audit_log WHERE module = 'facturacion' AND record_id = ? ORDER BY id DESC LIMIT 40");
$sta->execute([$id]);
$audit = $sta->fetchAll();

$status   = (string)$fac['status'];
$editable = in_array($status, ['pendiente', 'vencida'], true);
$canFraccionar = cs_can('editar') && ($editable || ($status === 'fraccionada' && $paidCount === 0));
$plazoStatuses = [
    'pendiente' => ['label' => 'Pendiente', 'color' => 'orange'],
    'pagado'    => ['label' => 'Pagado',    'color' => 'emerald'],
    'vencido'   => ['label' => 'Vencido',   'color' => 'red'],
];
$auditIcons = ['crear' => 'plus-circle', 'editar' => 'pencil', 'cambiar_estado' => 'arrow-right-left',
               'anular' => 'ban', 'fraccionar' => 'calendar-range', 'cobrar_plazo' => 'circle-check-big',
               'eliminar' => 'trash-2'];

$detUrl  = cs_url('factura_detalle', ['id' => $id]);
$pdfUrl  = 'router.php?view=correduria_facturacion&action=fac_pdf&id=' . $id;
$numJs   = s(addslashes((string)$fac['invoice_number']));
$rateTxt = rtrim(rtrim(number_format((float)$fac['tax_rate'], 2, ',', '.'), '0'), ',');
$fraccDefault = ($fac['due_date'] && $fac['due_date'] >= date('Y-m-d')) ? $fac['due_date'] : date('Y-m-d');
?>
<?php echo cs_flash_toast($flash); echo cs_saved_toast(); ?>
<div data-module-root="correduria_seguros" id="cs-facd-root" data-url="<?php echo s($detUrl); ?>">
  <?php
  $hdrActions = '';
  if (cs_can('editar') && $editable) $hdrActions .= cs_btn(cs_url('factura_form', ['id' => $id]), 'pencil', 'Editar', 'secondary');
  $hdrActions .= '<a href="' . s($pdfUrl) . '" target="_blank" class="' . s(ui_button_classes('secondary', 'sm')) . '">'
      . '<i data-lucide="file-text" class="w-3.5 h-3.5"></i>PDF de la factura</a>';
  echo cs_page_header('receipt',
      '<span class="font-mono">' . s((string)$fac['invoice_number']) . '</span> ' . cs_badge(cs_invoice_statuses(), $status) . ' ' . cs_badge(cs_invoice_types(), $fac['invoice_type']),
      s((string)($fac['client_name_cache'] ?: '—')) . ' · emitida el ' . cs_date_es($fac['issue_date']),
      $hdrActions, cs_url('facturacion'), 'Volver a facturación');
  ?>

  <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
    <!-- Columna izquierda -->
    <div class="xl:col-span-2 space-y-4">

      <!-- Importes destacados -->
      <div class="grid grid-cols-3 gap-3">
        <div class="bg-surface rounded-xl border border-secondary/15 p-3.5">
          <p class="text-[11px] text-secondary">Base imponible</p>
          <p class="text-xl font-bold text-primary mt-0.5"><?php echo cs_money($fac['subtotal']); ?></p>
        </div>
        <div class="bg-surface rounded-xl border border-secondary/15 p-3.5">
          <p class="text-[11px] text-secondary">Cuota IVA (<?php echo s($rateTxt); ?> %)</p>
          <p class="text-xl font-bold text-primary mt-0.5"><?php echo cs_money($fac['tax_amount']); ?></p>
        </div>
        <div class="bg-tertiary/10 rounded-xl border border-tertiary/20 p-3.5">
          <p class="text-[11px] text-tertiary font-medium">Total factura</p>
          <p class="text-2xl font-bold text-tertiary mt-0.5"><?php echo cs_money($fac['total']); ?></p>
        </div>
      </div>

      <!-- Datos de la factura -->
      <div class="bg-surface rounded-xl border border-secondary/15 p-4">
        <p class="text-[12px] font-semibold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="id-card" class="w-3.5 h-3.5 text-tertiary"></i>Datos de la factura</p>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-2.5">
          <div class="flex justify-between gap-3 border-b border-dotted border-secondary/15 pb-1.5">
            <span class="text-[12px] text-secondary">Asegurado</span>
            <?php if (!empty($fac['client_id'])): $cu = cs_url('cliente_detalle', ['id' => (int)$fac['client_id']]); ?>
            <a href="<?php echo s($cu); ?>" hx-get="<?php echo s($cu); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               class="text-[12.5px] font-medium text-tertiary hover:underline text-right"><?php echo s((string)($fac['client_name_cache'] ?: '—')); ?></a>
            <?php else: ?><span class="text-[12.5px] font-medium text-primary text-right"><?php echo s((string)($fac['client_name_cache'] ?: '—')); ?></span><?php endif; ?>
          </div>
          <div class="flex justify-between gap-3 border-b border-dotted border-secondary/15 pb-1.5">
            <span class="text-[12px] text-secondary">Póliza asociada</span>
            <?php if (!empty($fac['policy_id'])): $pu = cs_url('poliza_detalle', ['id' => (int)$fac['policy_id']]); ?>
            <a href="<?php echo s($pu); ?>" hx-get="<?php echo s($pu); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               class="text-[12.5px] font-medium text-tertiary hover:underline font-mono text-right"><?php echo s((string)($fac['policy_number_cache'] ?: '#' . (int)$fac['policy_id'])); ?></a>
            <?php else: ?><span class="text-[12.5px] font-medium text-primary text-right">—</span><?php endif; ?>
          </div>
          <?php
          $agente = !empty($fac['agent_id']) ? cs_fetch('cs_agents', (int)$fac['agent_id'], true) : null;
          $kv = [
              'Concepto'          => s((string)($fac['concept'] ?: '—')),
              'Agente'            => s($agente ? cs_agent_name($agente) : '—'),
              'Fecha de emisión'  => s(cs_date_es($fac['issue_date'])),
              'Vencimiento'       => in_array($status, ['pendiente', 'fraccionada', 'vencida'], true)
                                       ? cs_countdown_chip($fac['due_date'])
                                       : s(cs_date_es($fac['due_date'])),
              'Método de pago'    => s($fac['payment_method'] ? (cs_payment_methods()[$fac['payment_method']] ?? $fac['payment_method']) : '—'),
              'Fecha de cobro'    => s(cs_date_es($fac['paid_at'])),
          ];
          foreach ($kv as $label => $value): ?>
          <div class="flex justify-between gap-3 border-b border-dotted border-secondary/15 pb-1.5">
            <span class="text-[12px] text-secondary"><?php echo s($label); ?></span>
            <span class="text-[12.5px] font-medium text-primary text-right"><?php echo $value; ?></span>
          </div>
          <?php endforeach; ?>
        </div>
        <?php if (!empty($fac['notes'])): ?>
        <div class="mt-3"><p class="text-[11px] font-semibold text-secondary uppercase mb-1">Notas</p>
          <p class="text-[12.5px] text-primary whitespace-pre-line bg-neutral rounded-lg p-3 border border-secondary/10"><?php echo s((string)$fac['notes']); ?></p></div>
        <?php endif; ?>
      </div>

      <!-- Plazos del fraccionamiento -->
      <?php if ($plazos): ?>
      <div class="bg-surface rounded-xl border border-secondary/15 overflow-hidden">
        <div class="flex items-center justify-between px-3.5 py-2.5 border-b border-secondary/10 bg-neutral/20">
          <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5">
            <i data-lucide="calendar-range" class="w-3.5 h-3.5 text-tertiary"></i>Plan de pagos · <?php echo $paidCount; ?>/<?php echo count($plazos); ?> plazos cobrados</p>
          <p class="text-[11.5px] text-secondary">Cobrado <strong data-ds-accent="success" data-ds-accent-role="text"><?php echo cs_money($paidAmount); ?></strong> · Pendiente <strong data-ds-accent="warning" data-ds-accent-role="text"><?php echo cs_money($pendAmount); ?></strong></p>
        </div>
        <div class="overflow-x-auto"><table class="w-full text-[13px]">
          <thead class="bg-neutral/40 border-b border-secondary/10"><tr>
            <?php echo cs_th_plain('Plazo') . cs_th_plain('Vencimiento') . cs_th_plain('Importe') . cs_th_plain('Estado') . cs_th_plain('Cobrado el') . cs_th_plain('', 'right'); ?>
          </tr></thead><tbody>
          <?php foreach ($plazos as $p): ?>
          <tr class="border-b border-secondary/10 <?php echo $p['status'] === 'pagado' ? 'bg-emerald-50/30' : ''; ?>">
            <td class="px-3 py-2 font-semibold"><?php echo (int)$p['installment_number']; ?> / <?php echo count($plazos); ?></td>
            <td class="px-3 py-2 whitespace-nowrap">
              <?php echo $status === 'fraccionada' && $p['status'] !== 'pagado' ? cs_countdown_chip($p['due_date']) : '<span class="text-secondary text-[12px]">' . cs_date_es($p['due_date']) . '</span>'; ?>
            </td>
            <td class="px-3 py-2 font-medium whitespace-nowrap"><?php echo cs_money($p['amount']); ?></td>
            <td class="px-3 py-2"><?php echo cs_badge($plazoStatuses, $p['status']); ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?php echo cs_date_es($p['paid_at']); ?></td>
            <td class="px-3 py-2 text-right">
              <?php if (cs_can('editar') && $status === 'fraccionada' && $p['status'] !== 'pagado'): ?>
              <button type="button" onclick="csFacDetPayInstallment(<?php echo (int)$p['id']; ?>, <?php echo (int)$p['installment_number']; ?>, '<?php echo s(addslashes(cs_money($p['amount']))); ?>')"
                      class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">
                <i data-lucide="circle-check-big" class="w-3.5 h-3.5"></i>Cobrar plazo</button>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
          </tbody></table></div>
      </div>
      <?php endif; ?>

      <!-- Historial de auditoría -->
      <div class="bg-surface rounded-xl border border-secondary/15 p-4">
        <p class="text-[12px] font-semibold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="history" class="w-3.5 h-3.5 text-tertiary"></i>Historial de cambios</p>
        <?php if (!$audit): ?><p class="text-[12px] text-secondary">Sin cambios registrados.</p><?php endif; ?>
        <div class="space-y-2">
          <?php foreach ($audit as $a): ?>
          <div class="flex items-start gap-2.5 text-[12px]">
            <i data-lucide="<?php echo s($auditIcons[$a['action']] ?? 'pencil'); ?>" class="w-3.5 h-3.5 text-tertiary mt-0.5 shrink-0"></i>
            <div class="flex-1">
              <span class="font-medium text-primary"><?php echo s(ucfirst(str_replace('_', ' ', (string)$a['action']))); ?></span>
              <?php if ($a['field_name']): ?>
                <span class="text-secondary"> · <?php echo s((string)$a['field_name']); ?>:</span>
                <?php if ($a['old_value'] !== null && $a['old_value'] !== ''): ?>
                <span data-ds-accent="danger" data-ds-accent-role="text" class="line-through"><?php echo s((string)$a['old_value']); ?></span> →
                <?php endif; ?>
                <span data-ds-accent="success" data-ds-accent-role="text" class="font-medium"><?php echo s((string)$a['new_value']); ?></span>
              <?php elseif ($a['new_value'] !== null && $a['new_value'] !== ''): ?>
                <span class="text-secondary"> · <?php echo s((string)$a['new_value']); ?></span>
              <?php endif; ?>
            </div>
            <span class="text-[10.5px] text-secondary shrink-0"><?php echo cs_datetime_es($a['created_at']); ?></span>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <!-- Columna derecha: acciones contextuales -->
    <div class="space-y-4">
      <div class="bg-surface rounded-xl border border-secondary/15 p-4">
        <p class="text-[12px] font-semibold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="zap" class="w-3.5 h-3.5 text-tertiary"></i>Acciones</p>

        <?php if ($status === 'vencida'): ?>
        <div data-ds-tone="danger" class="mb-3 flex items-start gap-2 rounded-lg border px-3 py-2.5">
          <i data-lucide="alarm-clock-off" class="w-4 h-4 mt-0.5 shrink-0"></i>
          <p class="text-[11.5px]">Factura <strong>vencida</strong> el <?php echo cs_date_es($fac['due_date']); ?> (<?php echo abs((int)cs_days_until($fac['due_date'])); ?> días de impago). Cóbrala o anúlala.</p>
        </div>
        <?php elseif ($status === 'fraccionada'): ?>
        <div data-ds-tone="info" class="mb-3 flex items-start gap-2 rounded-lg border px-3 py-2.5">
          <i data-lucide="calendar-range" class="w-4 h-4 mt-0.5 shrink-0"></i>
          <p class="text-[11.5px]">Pago fraccionado en <?php echo count($plazos); ?> plazos: <?php echo $paidCount; ?> cobrados, quedan <strong><?php echo cs_money($pendAmount); ?></strong>. Cobra los plazos desde el plan de pagos; al cobrar el último la factura quedará pagada.</p>
        </div>
        <?php elseif ($status === 'pagada'): ?>
        <div data-ds-tone="success" class="flex items-start gap-2 rounded-lg border px-3 py-2.5">
          <i data-lucide="circle-check-big" class="w-4 h-4 shrink-0"></i>
          <p class="text-[11.5px]">Factura <strong>pagada</strong> el <?php echo cs_date_es($fac['paid_at']); ?><?php echo $fac['payment_method'] ? ' por ' . s(cs_payment_methods()[$fac['payment_method']] ?? $fac['payment_method']) : ''; ?>. No admite más cambios.</p>
        </div>
        <?php elseif ($status === 'anulada'): ?>
        <div data-ds-tone="neutral" class="flex items-start gap-2 rounded-lg border px-3 py-2.5">
          <i data-lucide="ban" class="w-4 h-4 shrink-0"></i>
          <p class="text-[11.5px]">Factura <strong>anulada</strong>: no computa en la facturación. El motivo queda registrado en las notas y en el historial.</p>
        </div>
        <?php endif; ?>

        <div class="space-y-2">
          <?php if (cs_can('editar') && in_array($status, ['pendiente', 'vencida'], true)): ?>
          <button type="button" onclick="csFacDetPay()"
                  class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?> w-full">
            <i data-lucide="circle-check-big" class="w-4 h-4"></i>Marcar pagada</button>
          <?php endif; ?>
          <?php if ($canFraccionar && $status !== 'fraccionada'): ?>
          <button type="button" onclick="var p=document.getElementById('cs-facd-fracc'); if(p){p.classList.remove('hidden'); p.scrollIntoView({behavior:'smooth',block:'center'});}"
                  class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?> w-full">
            <i data-lucide="calendar-range" class="w-4 h-4"></i>Fraccionar el pago</button>
          <?php endif; ?>
          <?php if (cs_can('anular') && in_array($status, ['pendiente', 'vencida', 'fraccionada'], true)): ?>
          <button type="button" onclick="csFacDetAnular()"
                  class="<?= htmlspecialchars(ui_button_classes('danger', 'md'), ENT_QUOTES) ?> w-full">
            <i data-lucide="ban" class="w-4 h-4"></i>Anular factura</button>
          <?php endif; ?>
          <?php if (!cs_can('editar')): ?>
          <p class="text-[11px] text-secondary">Tu rol solo permite consultar esta factura.</p>
          <?php endif; ?>
        </div>
      </div>

      <!-- Panel de fraccionamiento -->
      <?php if ($canFraccionar): ?>
      <div id="cs-facd-fracc" class="bg-surface rounded-xl border border-secondary/15 p-4 <?php echo $status === 'fraccionada' ? '' : 'hidden'; ?>">
        <p class="text-[12px] font-semibold text-primary mb-1 flex items-center gap-1.5">
          <i data-lucide="calendar-range" class="w-3.5 h-3.5 text-tertiary"></i><?php echo $status === 'fraccionada' ? 'Refraccionar el pago' : 'Fraccionar el pago'; ?></p>
        <p class="text-[11px] text-secondary mb-3">Reparte los <?php echo cs_money($fac['total']); ?> en plazos mensuales (redondeo al céntimo con ajuste en el último).<?php echo $status === 'fraccionada' ? ' Se sustituirán los plazos actuales (ninguno está cobrado).' : ''; ?></p>
        <div data-fac-fracc-form data-total="<?php echo (float)$fac['total']; ?>">
          <div class="grid grid-cols-2 gap-3">
            <div><?php echo cs_label('Nº de plazos', true); ?>
              <select name="n_plazos" data-core-select data-core-select-engine="native" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
                <?php foreach (range(2, 12) as $n): ?><option value="<?php echo $n; ?>" <?php echo $n === 3 ? 'selected' : ''; ?>><?php echo $n; ?> plazos</option><?php endforeach; ?>
              </select>
            </div>
            <div><?php echo cs_label('Primer vencimiento', true); ?>
              <input type="date" name="first_due" value="<?php echo s($fraccDefault); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
            </div>
          </div>
          <p class="text-[11.5px] text-secondary mt-2">Cuota estimada: <strong class="text-tertiary" data-fac-cuota>—</strong>/mes</p>
          <button type="button" onclick="csFacDetFraccionar()"
                  class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?> mt-3 w-full">
            <i data-lucide="calendar-plus" class="w-4 h-4"></i>Generar plazos</button>
        </div>
      </div>
      <?php endif; ?>

      <!-- Resumen del documento -->
      <div class="bg-surface rounded-xl border border-secondary/15 p-4">
        <p class="text-[12px] font-semibold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="file-text" class="w-3.5 h-3.5 text-tertiary"></i>Documento</p>
        <a href="<?php echo s($pdfUrl); ?>" target="_blank"
           class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?> w-full">
          <i data-lucide="printer" class="w-4 h-4"></i>Ver factura en PDF</a>
        <p class="text-[10.5px] text-secondary mt-2">Con la identidad de la correduría (Ajustes → Marca) y sello según el estado.</p>
      </div>
    </div>
  </div>

  <!-- Modal: marcar pagada (método + fecha) -->
  <div id="cs-facd-pay-modal" class="hidden fixed inset-0 z-[400] bg-slate-900/50 items-center justify-center p-4">
    <div class="bg-surface rounded-xl shadow-2xl border border-secondary/15 max-w-md w-full p-5">
      <p class="text-[13.5px] font-semibold text-primary flex items-center gap-2">
        <i data-lucide="circle-check-big" data-ds-accent="success" data-ds-accent-role="text" class="w-4 h-4"></i>Marcar factura como pagada</p>
      <p class="text-[12px] text-secondary mt-1">Factura <strong class="font-mono"><?php echo s((string)$fac['invoice_number']); ?></strong> · se registrará el cobro completo de <strong><?php echo cs_money($fac['total']); ?></strong>.</p>
      <div class="grid grid-cols-2 gap-3 mt-3.5">
        <div><?php echo cs_label('Método de pago', true); ?>
          <select name="payment_method" data-core-select data-core-select-engine="native" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <option value="">— Selecciona —</option>
            <?php foreach (cs_payment_methods() as $k => $l): ?><option value="<?php echo s($k); ?>" <?php echo ($fac['payment_method'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($l); ?></option><?php endforeach; ?>
          </select>
        </div>
        <div><?php echo cs_label('Fecha de cobro', true); ?>
          <input type="date" name="paid_at" value="<?php echo date('Y-m-d'); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
        </div>
      </div>
      <div class="flex justify-end gap-2 mt-4">
        <button type="button" onclick="csFacDetModalClose('cs-facd-pay-modal')" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
        <button type="button" onclick="csFacDetPaySubmit()" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Confirmar cobro</button>
      </div>
    </div>
  </div>

  <!-- Modal: anular con motivo -->
  <div id="cs-facd-anular-modal" class="hidden fixed inset-0 z-[400] bg-slate-900/50 items-center justify-center p-4">
    <div class="bg-surface rounded-xl shadow-2xl border border-secondary/15 max-w-md w-full p-5">
      <p class="text-[13.5px] font-semibold text-primary flex items-center gap-2">
        <i data-lucide="ban" data-ds-accent="danger" data-ds-accent-role="text" class="w-4 h-4"></i>Anular factura</p>
      <p class="text-[12px] text-secondary mt-1">La factura <strong class="font-mono"><?php echo s((string)$fac['invoice_number']); ?></strong> quedará anulada y no computará en la facturación. Esta acción no se puede deshacer.</p>
      <div class="mt-3.5"><?php echo cs_label('Motivo de la anulación', true); ?>
        <textarea name="motivo" rows="2" placeholder="P. ej.: recibo duplicado, póliza cancelada…" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea>
      </div>
      <div class="flex justify-end gap-2 mt-4">
        <button type="button" onclick="csFacDetModalClose('cs-facd-anular-modal')" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
        <button type="button" onclick="csFacDetAnularSubmit()" class="<?= htmlspecialchars(ui_button_classes('danger', 'sm'), ENT_QUOTES) ?>">Anular factura</button>
      </div>
    </div>
  </div>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-factura-detalle">
(function () {
  if (window.__csFacDetInit) return;
  window.__csFacDetInit = true;

  function facId() {
    var r = document.getElementById('cs-facd-root');
    if (!r) return 0;
    var m = (r.getAttribute('data-url') || '').match(/[?&]id=(\d+)/);
    return m ? m[1] : 0;
  }
  function reload() {
    var r = document.getElementById('cs-facd-root');
    if (r && window.htmx) htmx.ajax('GET', r.getAttribute('data-url'), { target: '#main-content', swap: 'innerHTML' });
  }
  function openModal(id) {
    var m = document.getElementById(id);
    if (m) { m.classList.remove('hidden'); m.classList.add('flex'); }
  }
  window.csFacDetModalClose = function (id) {
    var m = document.getElementById(id);
    if (m) { m.classList.add('hidden'); m.classList.remove('flex'); }
  };
  window.csFacDetPay    = function () { openModal('cs-facd-pay-modal'); };
  window.csFacDetAnular = function () { openModal('cs-facd-anular-modal'); };

  window.csFacDetPaySubmit = function () {
    var m = document.getElementById('cs-facd-pay-modal');
    if (!m) return;
    var method = m.querySelector('[name=payment_method]').value;
    var paidAt = m.querySelector('[name=paid_at]').value;
    if (!method) return csToast('Selecciona el método de pago.', 'error');
    if (!paidAt) return csToast('Indica la fecha de cobro.', 'error');
    csPost('router.php?view=correduria_facturacion&action=fac_status',
      { id: facId(), status: 'pagada', payment_method: method, paid_at: paidAt },
      function (j) { if (j && j.ok) { csFacDetModalClose('cs-facd-pay-modal'); reload(); } });
  };

  window.csFacDetAnularSubmit = function () {
    var m = document.getElementById('cs-facd-anular-modal');
    if (!m) return;
    var motivo = m.querySelector('[name=motivo]').value.trim();
    if (!motivo) return csToast('Indica el motivo de la anulación.', 'error');
    csPost('router.php?view=correduria_facturacion&action=fac_status',
      { id: facId(), status: 'anulada', motivo: motivo },
      function (j) { if (j && j.ok) { csFacDetModalClose('cs-facd-anular-modal'); reload(); } });
  };

  window.csFacDetFraccionar = function () {
    var p = document.querySelector('[data-fac-fracc-form]');
    if (!p) return;
    var n = p.querySelector('[name=n_plazos]').value;
    var first = p.querySelector('[name=first_due]').value;
    if (!first) return csToast('Indica la fecha del primer plazo.', 'error');
    csPost('router.php?view=correduria_facturacion&action=fac_installments',
      { id: facId(), n_plazos: n, first_due: first },
      function (j) { if (j && j.ok) reload(); });
  };

  window.csFacDetPayInstallment = function (plazoId, num, importe) {
    csConfirm('Se registrará hoy el cobro del plazo <strong>' + num + '</strong> por <strong>' + importe + '</strong>. Si es el último pendiente, la factura quedará pagada.',
      function () {
        csPost('router.php?view=correduria_facturacion&action=fac_installment_pay', { id: plazoId },
          function (j) { if (j && j.ok) reload(); });
      }, { title: '¿Cobrar este plazo?', danger: false, okLabel: 'Sí, cobrar' });
  };

  // Cuota estimada del fraccionamiento (delegado: sobrevive a swaps HTMX)
  function updateCuota() {
    var p = document.querySelector('[data-fac-fracc-form]');
    if (!p) return;
    var total = parseFloat(p.getAttribute('data-total') || '0');
    var n = parseInt(p.querySelector('[name=n_plazos]').value, 10) || 1;
    var out = p.querySelector('[data-fac-cuota]');
    if (out) out.textContent = (Math.round(total / n * 100) / 100).toFixed(2).replace('.', ',') + ' €';
  }
  document.addEventListener('change', function (e) {
    if (e.target.matches && e.target.matches('[data-fac-fracc-form] [name=n_plazos]')) updateCuota();
  });
  document.addEventListener('htmx:afterSettle', updateCuota);
  updateCuota();

  // Cerrar modales al pulsar el fondo
  document.addEventListener('click', function (e) {
    if (e.target.id === 'cs-facd-pay-modal' || e.target.id === 'cs-facd-anular-modal') csFacDetModalClose(e.target.id);
  });
})();
</script>
