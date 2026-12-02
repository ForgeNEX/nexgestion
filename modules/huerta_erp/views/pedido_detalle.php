<?php
/**
 * Grupo Huerta · D6 Compras — DETALLE de pedido de compra (OC-…).
 * Cabecera con proveedor/obra/estado + stepper del flujo borrador → enviado →
 * recibido → facturado. Botones de transición (ped_estado valida el paso):
 *  · Recibir → fija recibido_at, marca líneas recibidas e IMPUTA el coste de
 *    materiales a la obra (hue_coste_add origen 'pedido', IDEMPOTENTE: repetir
 *    no duplica el coste).
 *  · Facturar NO imputa coste: si el pedido nunca se recibió, el coste real lo
 *    imputará la factura recibida al pagarse (evita la doble imputación).
 * Líneas editables en modal (ped_linea_save/ped_linea_delete, recalculan el
 * importe del pedido; bloqueadas en recibido/facturado). PDF con hue_pdf_shell.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
hue_require('ver');

$flash = $module_action_result ?? null;
$id    = (int)($_GET['id'] ?? 0);

$st = $pdo->prepare("SELECT pe.*, p.nombre AS proveedor, p.condiciones_pago
                       FROM hue_pedidos pe LEFT JOIN hue_proveedores p ON p.id = pe.proveedor_id
                      WHERE pe.id = ?");
$st->execute([$id]);
$ped = $st->fetch();

if (!$ped) {
    echo '<div data-module-root="huerta_erp" class="p-8 text-center text-secondary">'
       . hue_page_header('shopping-cart', 'Pedido no encontrado', '', '', 'router.php?view=hue_pedidos', 'Volver a pedidos')
       . '<p class="text-sm">El pedido solicitado no existe.</p></div>' . hue_shared_js();
    return;
}

$stl = $pdo->prepare("SELECT l.*, m.codigo AS mat_codigo FROM hue_pedido_lineas l LEFT JOIN hue_materiales m ON m.id = l.material_id WHERE l.pedido_id = ? ORDER BY l.id");
$stl->execute([$id]);
$lineas = $stl->fetchAll();
$totalLineas = 0.0;
foreach ($lineas as $l) $totalLineas += (float)$l['importe'];

$mats = $pdo->query("SELECT id, " . hue_sql_concat($pdo, 'codigo', "' · '", 'nombre') . " FROM hue_materiales ORDER BY codigo")->fetchAll(PDO::FETCH_KEY_PAIR);

// Factura recibida ligada (si existe) y coste imputado en el libro mayor
$stf = $pdo->prepare("SELECT * FROM hue_facturas WHERE direccion='recibida' AND pedido_id = ? ORDER BY id DESC LIMIT 1");
$stf->execute([$id]);
$factura = $stf->fetch();
$stcx = $pdo->prepare("SELECT * FROM hue_costes WHERE origen = 'pedido' AND origen_id = ? LIMIT 1");
$stcx->execute([$id]);
$coste = $stcx->fetch();

$editable = in_array($ped['estado'], ['borrador', 'enviado'], true);
$flujo = ['borrador' => 0, 'enviado' => 1, 'recibido' => 2, 'facturado' => 3];
$pos = $flujo[$ped['estado']] ?? 0;
$pasos = [
    ['key' => 'borrador',  'label' => 'Borrador',  'icon' => 'file-pen'],
    ['key' => 'enviado',   'label' => 'Enviado',   'icon' => 'send'],
    ['key' => 'recibido',  'label' => 'Recibido',  'icon' => 'package-check'],
    ['key' => 'facturado', 'label' => 'Facturado', 'icon' => 'receipt'],
];

// Botones de transición disponibles según el estado actual
$acciones = '';
if ($ped['estado'] === 'borrador') {
    $acciones .= '<button type="button" onclick="huePedEstado(\'enviado\', \'Se marcará el pedido como ENVIADO al proveedor.\', false)" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="send" class="w-3.5 h-3.5"></i>Marcar enviado</button>';
} elseif ($ped['estado'] === 'enviado') {
    $acciones .= '<button type="button" onclick="huePedEstado(\'recibido\', \'Se marcará como RECIBIDO' . ($ped['obra_id'] ? ' y se imputará el coste de materiales (' . s(hue_money($totalLineas ?: (float)$ped['importe'])) . ') a la obra en el libro mayor hue_costes (idempotente: repetir no duplica).' : '. Sin obra asociada no se imputa coste.') . '\', false)" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="package-check" class="w-3.5 h-3.5"></i>Marcar recibido</button>';
    $acciones .= '<button type="button" onclick="huePedEstado(\'facturado\', \'Se marcará como FACTURADO sin recepción. NO se imputa coste ahora: lo imputará la factura recibida al pagarse.\', false)" class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="receipt" class="w-3.5 h-3.5"></i>Facturar sin recibir</button>';
} elseif ($ped['estado'] === 'recibido') {
    $acciones .= '<button type="button" onclick="huePedEstado(\'facturado\', \'Se marcará como FACTURADO. El coste ya quedó imputado al recibir: la factura recibida NO volverá a imputarlo.\', false)" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="receipt" class="w-3.5 h-3.5"></i>Marcar facturado</button>';
}
$acciones .= '<a href="router.php?view=hue_pedidos&action=ped_pdf&id=' . $id . '" hx-boost="false" target="_blank" class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="printer" class="w-3.5 h-3.5"></i>PDF</a>';
?>
<div data-module-root="huerta_erp">
  <?= hue_flash_toast($flash) ?><?= hue_saved_toast() ?>
  <?= hue_page_header('shopping-cart', s((string)$ped['numero']),
        s((string)($ped['proveedor'] ?: 'Sin proveedor')) . ' · ' . s(hue_date_es($ped['fecha']))
        . ($ped['obra_id'] ? ' · ' . s(hue_obra_label((int)$ped['obra_id'])) : ' · Sin obra asociada'),
        hue_badge(hue_estados_pedido(), $ped['estado']) . $acciones,
        'router.php?view=hue_pedidos', 'Volver a pedidos') ?>

  <!-- Stepper del flujo -->
  <div class="bg-surface rounded-xl border border-secondary/15 px-4 py-3 mb-4">
    <div class="flex items-center gap-1">
      <?php foreach ($pasos as $i => $paso):
          $tone = $i < $pos ? 'success' : ($i === $pos ? 'info' : 'neutral'); ?>
      <div class="flex items-center gap-1.5 <?= $i > 0 ? 'flex-1' : '' ?>">
        <?php if ($i > 0): ?><div class="flex-1 h-0.5 rounded <?= $i <= $pos ? 'bg-tertiary' : 'bg-neutral' ?>"></div><?php endif; ?>
        <span data-ds-component="badge" data-ds-accent="<?= s($tone) ?>" data-ds-accent-role="badge" class="<?= s(ui_badge_classes($tone, 'soft', 'sm')) ?> gap-1.5">
          <i data-lucide="<?= s($paso['icon']) ?>" class="w-3 h-3"></i><?= s($paso['label']) ?>
        </span>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

  <?= hue_kpis([
      ['label' => 'Importe del pedido', 'value' => hue_money((float)$ped['importe']), 'color' => 'indigo', 'icon' => 'euro'],
      ['label' => 'Líneas', 'value' => count($lineas), 'color' => 'blue', 'icon' => 'list'],
      ['label' => 'Recibido', 'value' => $ped['recibido_at'] ? hue_date_es(substr((string)$ped['recibido_at'], 0, 10)) : '—', 'sub' => $ped['recibido_at'] ? 'coste imputado a obra' : 'pendiente de recepción', 'color' => $ped['recibido_at'] ? 'emerald' : 'slate', 'icon' => 'package-check'],
      ['label' => 'Coste imputado', 'value' => $coste ? hue_money((float)$coste['importe']) : '—', 'sub' => $coste ? 'hue_costes · origen pedido' : ($factura ? 'vía factura ' . s((string)$factura['numero']) : 'sin imputación todavía'), 'color' => $coste ? 'emerald' : 'slate', 'icon' => 'book-open-check'],
  ]) ?>

  <?php if ($ped['estado'] === 'facturado' && !$ped['recibido_at']): ?>
  <div data-ds-accent="warning" class="flex items-start gap-2.5 bg-neutral/50 border border-secondary/15 rounded-xl px-4 py-3 mb-4">
    <i data-lucide="triangle-alert" data-ds-accent-role="text" class="w-4 h-4 mt-0.5 shrink-0"></i>
    <p class="text-[12.5px] text-primary leading-snug"><strong>Facturado sin recepción.</strong> Este pedido nunca se marcó recibido,
      así que su coste NO entró por el pedido: lo imputa (o imputó) la <strong>factura recibida al pagarse</strong>
      <?= $factura ? '(' . s((string)$factura['numero']) . ')' : '' ?> — así se evita la doble imputación en hue_costes.</p>
  </div>
  <?php endif; ?>

  <!-- Líneas -->
  <div class="bg-surface rounded-xl border border-secondary/15 overflow-hidden mb-4">
    <div class="flex items-center justify-between px-3.5 py-2.5 border-b border-secondary/10 bg-neutral/60">
      <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="list" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Líneas del pedido</p>
      <?php if ($editable): ?>
      <button type="button" aria-haspopup="dialog" aria-controls="hue-lin-modal" onclick="hueLinNew()" class="<?= s(ui_button_classes('secondary', 'sm')) ?>"><i data-lucide="plus" class="w-3 h-3"></i>Añadir línea</button>
      <?php else: ?>
      <span class="text-[11px] text-secondary">Líneas bloqueadas (pedido <?= s(hue_estados_pedido()[$ped['estado']]['label'] ?? $ped['estado']) ?>)</span>
      <?php endif; ?>
    </div>
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-neutral/70 border-b border-secondary/15"><tr>
        <?= hue_th_plain('Material') ?><?= hue_th_plain('Descripción') ?><?= hue_th_plain('Cantidad', 'right') ?><?= hue_th_plain('Precio', 'right') ?><?= hue_th_plain('Importe', 'right') ?><?= hue_th_plain('Recibida') ?><?php if ($editable) echo hue_th_plain('Acciones', 'right'); ?>
      </tr></thead>
      <tbody>
        <?php if (!$lineas) echo hue_empty($editable ? 7 : 6, 'Sin líneas todavía. Añade materiales al pedido.', 'list'); ?>
        <?php foreach ($lineas as $l):
            $jl = s(json_encode(['id' => $l['id'], 'material_id' => $l['material_id'], 'descripcion' => $l['descripcion'],
                                 'cantidad' => $l['cantidad'], 'precio' => $l['precio']], JSON_UNESCAPED_UNICODE)); ?>
        <tr class="border-b border-secondary/10 hover:bg-neutral/30">
          <td class="px-3 py-2 font-mono text-[12px] text-secondary"><?= s((string)($l['mat_codigo'] ?: '—')) ?></td>
          <td class="px-3 py-2"><?= s((string)$l['descripcion']) ?></td>
          <td class="px-3 py-2 text-right tabular-nums"><?= number_format((float)$l['cantidad'], 2, ',', '.') ?></td>
          <td class="px-3 py-2 text-right tabular-nums"><?= hue_money((float)$l['precio']) ?></td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= hue_money((float)$l['importe']) ?></td>
          <td class="px-3 py-2"><?= (int)$l['recibido'] === 1 ? '<span data-ds-accent="success" data-ds-accent-role="text" class="inline-flex items-center gap-1 text-[11.5px] font-semibold"><i data-lucide="check" class="w-3 h-3"></i>Sí</span>' : '<span class="text-secondary text-[11px]">No</span>' ?></td>
          <?php if ($editable): ?>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <button type="button" aria-haspopup="dialog" aria-controls="hue-lin-modal" onclick='hueLinEdit(<?= $jl ?>)' aria-label="Editar línea" title="Editar" class="<?= s(ui_button_classes('secondary', 'sm', true)) ?> w-7 h-7"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
            <button type="button" onclick="hueLinDelete(<?= (int)$l['id'] ?>)" aria-label="Eliminar línea" title="Eliminar" class="<?= s(ui_button_classes('danger', 'sm', true)) ?> w-7 h-7"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          </td>
          <?php endif; ?>
        </tr>
        <?php endforeach; ?>
        <?php if ($lineas): ?>
        <tr class="bg-neutral/50">
          <td colspan="4" class="px-3 py-2 text-right font-bold text-[12.5px]">Total pedido</td>
          <td class="px-3 py-2 text-right font-bold tabular-nums"><?= hue_money($totalLineas) ?></td>
          <td colspan="<?= $editable ? 2 : 1 ?>"></td>
        </tr>
        <?php endif; ?>
      </tbody>
    </table></div>
  </div>

  <!-- Nota de integración con costes -->
  <div class="flex items-start gap-2.5 bg-neutral/50 border border-secondary/15 rounded-xl px-4 py-3 mb-4">
    <i data-lucide="book-open-check" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4 mt-0.5 shrink-0"></i>
    <p class="text-[12px] text-secondary leading-snug"><strong>Integración con el libro mayor de costes:</strong>
      al pasar a <strong>recibido</strong> se imputa el coste de materiales a la obra (origen «pedido», idempotente por origen_id).
      Pasar a <strong>facturado</strong> nunca imputa: si el pedido se facturó sin recibirse, el coste lo imputará la
      <strong>factura de proveedor al marcarse pagada</strong> (facp_estado comprueba antes que el pedido no haya imputado ya).</p>
  </div>

  <?php if ($editable): ?>
  <!-- Modal línea -->
  <div id="hue-lin-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" class="core-pines-modal core-pines-modal--settings" hidden aria-hidden="true">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
      <section role="dialog" aria-modal="true" aria-labelledby="hue-lin-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <form id="hue-lin-form" class="core-pines-modal__form" onsubmit="return hueLinSubmit(event)">
        <input type="hidden" name="id">
        <input type="hidden" name="pedido_id" value="<?= $id ?>">
        <header class="core-pines-modal__header">
          <div><h3 id="hue-lin-modal-title" class="core-pines-modal__title">Nueva línea</h3></div>
          <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar" class="core-pines-modal__close"><i data-lucide="x" class="w-4 h-4"></i></button>
        </header>
        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2"><?= hue_label('Material del catálogo (opcional)') ?><select name="material_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="">— Línea libre —</option><?php foreach ($mats as $k => $lbl): ?><option value="<?= (int)$k ?>"><?= s($lbl) ?></option><?php endforeach; ?></select></div>
          <div class="md:col-span-2"><?= hue_label('Descripción') ?><input name="descripcion" placeholder="Se rellena con el material si se deja vacía" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="descripcion" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Cantidad', true) ?><input name="cantidad" inputmode="decimal" placeholder="1" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="cantidad" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Precio unitario (€)') ?><input name="precio" inputmode="decimal" placeholder="Vacío = tarifa vigente del motor" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="precio" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
        </div>
        <p class="text-[11px] text-secondary mt-3 flex items-center gap-1"><i data-lucide="info" class="w-3 h-3"></i>Si eliges material y dejas el precio vacío se usa el precio consolidado del motor (tarifa → catálogo → histórico → banco).</p>
        <footer class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">Guardar línea</button>
        </footer>
      </form>
      </section>
    </div>
  </div>
  <?php endif; ?>
</div>
<?= hue_shared_js() ?>
<script data-fragment-script="hue-peddet">
(function () {
  if (window.__goPedDetInit) return; window.__goPedDetInit = true;
  function reloadDet(pid) {
    if (window.htmx) htmx.ajax('GET', 'router.php?view=hue_pedido_detalle&id=' + pid, { target: '#main-content', swap: 'innerHTML' });
  }
  window.huePedEstado = function (estado, msg, danger) {
    hueConfirm(msg, function () {
      huePost('router.php?view=hue_pedidos&action=ped_estado', { id: window.__goPedId, estado: estado }, function (j) {
        if (j && j.ok !== false) reloadDet(window.__goPedId);
      });
    }, { title: 'Cambio de estado', danger: !!danger, okLabel: 'Sí, continuar' });
  };
  function clearErrs(f) { f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }
  window.hueLinClose = function () { if (window.CorePines) window.CorePines.closeModal('hue-lin-modal'); };
  function openLineModal() {
    var modal = document.getElementById('hue-lin-modal');
    if (modal && window.CorePines) window.CorePines.openModal(modal, { initialFocus: '[name="material_id"]' });
  }
  window.hueLinNew = function () {
    var f = document.getElementById('hue-lin-form'); f.reset(); clearErrs(f); f.elements['id'].value = '';
    document.getElementById('hue-lin-modal-title').textContent = 'Nueva línea';
    openLineModal(); if (window.lucide) lucide.createIcons();
  };
  window.hueLinEdit = function (d) {
    var f = document.getElementById('hue-lin-form'); f.reset(); clearErrs(f);
    f.elements['id'].value = d.id;
    f.elements['material_id'].value = d.material_id || '';
    f.elements['descripcion'].value = d.descripcion || '';
    f.elements['cantidad'].value = String(d.cantidad).replace('.', ',');
    f.elements['precio'].value = String(d.precio).replace('.', ',');
    document.getElementById('hue-lin-modal-title').textContent = 'Editar línea';
    openLineModal(); if (window.lucide) lucide.createIcons();
  };
  window.hueLinSubmit = function (e) {
    e.preventDefault();
    var f = document.getElementById('hue-lin-form'); clearErrs(f);
    huePost('router.php?view=hue_pedido_detalle&action=ped_linea_save', new FormData(f), function (j) {
      if (j && j.ok) { hueLinClose(); reloadDet(f.elements['pedido_id'].value); }
      else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
        var p = f.querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
      });
    });
    return false;
  };
  window.hueLinDelete = function (lid) {
    hueConfirm('Se eliminará la línea y se recalculará el importe del pedido.', function () {
      huePost('router.php?view=hue_pedido_detalle&action=ped_linea_delete', { id: lid }, function (j) {
        if (j && j.ok !== false) reloadDet(window.__goPedId);
      });
    }, { title: '¿Eliminar línea?' });
  };
})();
window.__goPedId = <?= $id ?>;
</script>
