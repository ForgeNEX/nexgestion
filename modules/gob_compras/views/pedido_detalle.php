<?php
/**
 * NEX Obras · gob_compras — DETALLE de pedido de compra (OC-…).
 * Cabecera con proveedor/obra/estado + stepper del flujo borrador → enviado →
 * recibido → facturado. Botones de transición (ped_estado valida el paso):
 *  · Recibir → fija recibido_at, marca líneas recibidas e IMPUTA el coste de
 *    materiales a la obra (gob_coste_add origen 'pedido', IDEMPOTENTE: repetir
 *    no duplica el coste).
 *  · Facturar NO imputa coste: si el pedido nunca se recibió, el coste real lo
 *    imputará la factura recibida al pagarse (evita la doble imputación).
 * Líneas editables en modal (ped_linea_save/ped_linea_delete, recalculan el
 * importe del pedido; bloqueadas en recibido/facturado). PDF con gob_pdf_shell.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
gob_require('ver');

$flash = $module_action_result ?? null;
$id    = (int)($_GET['id'] ?? 0);

$st = $pdo->prepare("SELECT pe.*, p.nombre AS proveedor, p.condiciones_pago
                       FROM gob_pedidos pe LEFT JOIN gob_proveedores p ON p.id = pe.proveedor_id
                      WHERE pe.id = ?");
$st->execute([$id]);
$ped = $st->fetch();

if (!$ped) {
    echo '<div data-module-root="gob_compras" class="p-8 text-center text-secondary">'
       . gob_page_header('shopping-cart', 'Pedido no encontrado', '', '', 'router.php?view=gobk_pedidos', 'Volver a pedidos')
       . '<p class="text-sm">El pedido solicitado no existe.</p></div>' . gob_shared_js();
    return;
}

$stl = $pdo->prepare("SELECT l.*, m.codigo AS mat_codigo FROM gob_pedido_lineas l LEFT JOIN gob_materiales m ON m.id = l.material_id WHERE l.pedido_id = ? ORDER BY l.id");
$stl->execute([$id]);
$lineas = $stl->fetchAll();
$totalLineas = 0.0;
foreach ($lineas as $l) $totalLineas += (float)$l['importe'];

$mats = $pdo->query("SELECT id, " . gob_sql_concat($pdo, 'codigo', "' · '", 'nombre') . " FROM gob_materiales ORDER BY codigo")->fetchAll(PDO::FETCH_KEY_PAIR);

// Factura recibida ligada (gob_facturas es de gob_finanzas) y coste imputado
// (gob_costes es de gob_obras): probes — sin el hermano, el bloque degrada.
$factura = false;
if (gob_table_exists($pdo, 'gob_facturas')) {
    try {
        $stf = $pdo->prepare("SELECT * FROM gob_facturas WHERE direccion='recibida' AND pedido_id = ? ORDER BY id DESC LIMIT 1");
        $stf->execute([$id]);
        $factura = $stf->fetch();
    } catch (Throwable $e) { $factura = false; }
}
$coste = false;
if (gob_table_exists($pdo, 'gob_costes')) {
    try {
        $stcx = $pdo->prepare("SELECT * FROM gob_costes WHERE origen = 'pedido' AND origen_id = ? LIMIT 1");
        $stcx->execute([$id]);
        $coste = $stcx->fetch();
    } catch (Throwable $e) { $coste = false; }
}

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
    $acciones .= '<button type="button" onclick="gobkPedEstado(\'enviado\', \'Se marcará el pedido como ENVIADO al proveedor.\', false)" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold bg-slate-900 text-white hover:bg-slate-700 border-slate-900"><i data-lucide="send" class="w-3.5 h-3.5"></i>Marcar enviado</button>';
} elseif ($ped['estado'] === 'enviado') {
    $acciones .= '<button type="button" onclick="gobkPedEstado(\'recibido\', \'Se marcará como RECIBIDO' . ($ped['obra_id'] ? ' y se imputará el coste de materiales (' . s(gob_money($totalLineas ?: (float)$ped['importe'])) . ') a la obra en el libro mayor gob_costes (idempotente: repetir no duplica).' : '. Sin obra asociada no se imputa coste.') . '\', false)" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold bg-emerald-600 text-white hover:bg-emerald-500 border-emerald-600"><i data-lucide="package-check" class="w-3.5 h-3.5"></i>Marcar recibido</button>';
    $acciones .= '<button type="button" onclick="gobkPedEstado(\'facturado\', \'Se marcará como FACTURADO sin recepción. NO se imputa coste ahora: lo imputará la factura recibida al pagarse.\', false)" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-surface text-[12.5px] font-semibold text-primary hover:bg-slate-50"><i data-lucide="receipt" class="w-3.5 h-3.5"></i>Facturar sin recibir</button>';
} elseif ($ped['estado'] === 'recibido') {
    $acciones .= '<button type="button" onclick="gobkPedEstado(\'facturado\', \'Se marcará como FACTURADO. El coste ya quedó imputado al recibir: la factura recibida NO volverá a imputarlo.\', false)" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold bg-indigo-600 text-white hover:bg-indigo-500 border-indigo-600"><i data-lucide="receipt" class="w-3.5 h-3.5"></i>Marcar facturado</button>';
}
$acciones .= '<a href="router.php?view=gobk_pedidos&action=gobk_ped_pdf&id=' . $id . '" hx-boost="false" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-surface text-[12.5px] font-semibold text-primary hover:bg-slate-50"><i data-lucide="printer" class="w-3.5 h-3.5"></i>PDF</a>';
?>
<div data-module-root="gob_compras" x-data>
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('shopping-cart', s((string)$ped['numero']),
        s((string)($ped['proveedor'] ?: 'Sin proveedor')) . ' · ' . s(gob_date_es($ped['fecha']))
        . ($ped['obra_id'] ? ' · ' . s(gob_obra_label((int)$ped['obra_id'])) : ' · Sin obra asociada'),
        gob_badge(gobk_estados_pedido(), $ped['estado']) . '<span id="gobk-guide-acciones">' . $acciones . '</span>' . gobk_guide_button('pedido_detalle'),
        'router.php?view=gobk_pedidos', 'Volver a pedidos') ?>

  <!-- Stepper del flujo -->
  <div id="gobk-guide-stepper" class="bg-surface rounded-xl border border-slate-200 px-4 py-3 mb-4">
    <div class="flex items-center gap-1">
      <?php foreach ($pasos as $i => $paso): $done = $i <= $pos; ?>
      <div class="flex items-center gap-1.5 <?= $i > 0 ? 'flex-1' : '' ?>">
        <?php if ($i > 0): ?><div class="flex-1 h-0.5 rounded <?= $i <= $pos ? 'bg-indigo-500' : 'bg-slate-200' ?>"></div><?php endif; ?>
        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border text-[11.5px] font-semibold whitespace-nowrap <?= $done ? 'bg-indigo-50 border-indigo-200 text-indigo-700' : 'bg-slate-50 border-slate-200 text-slate-400' ?>">
          <i data-lucide="<?= s($paso['icon']) ?>" class="w-3 h-3"></i><?= s($paso['label']) ?>
        </span>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div id="gobk-guide-kpis"><?= gob_kpis([
      ['label' => 'Importe del pedido', 'value' => gob_money((float)$ped['importe']), 'color' => 'indigo', 'icon' => 'euro'],
      ['label' => 'Líneas', 'value' => count($lineas), 'color' => 'blue', 'icon' => 'list'],
      ['label' => 'Recibido', 'value' => $ped['recibido_at'] ? gob_date_es(substr((string)$ped['recibido_at'], 0, 10)) : '—', 'sub' => $ped['recibido_at'] ? 'coste imputado a obra' : 'pendiente de recepción', 'color' => $ped['recibido_at'] ? 'emerald' : 'slate', 'icon' => 'package-check'],
      ['label' => 'Coste imputado', 'value' => $coste ? gob_money((float)$coste['importe']) : '—', 'sub' => $coste ? 'gob_costes · origen pedido' : ($factura ? 'vía factura ' . s((string)$factura['numero']) : 'sin imputación todavía'), 'color' => $coste ? 'emerald' : 'slate', 'icon' => 'book-open-check'],
  ]) ?></div>

  <?php if ($ped['estado'] === 'facturado' && !$ped['recibido_at']): ?>
  <div class="flex items-start gap-2.5 bg-amber-50 border border-amber-200 rounded-xl px-4 py-3 mb-4">
    <i data-lucide="triangle-alert" class="w-4 h-4 text-amber-600 mt-0.5 shrink-0"></i>
    <p class="text-[12.5px] text-amber-900 leading-snug"><strong>Facturado sin recepción.</strong> Este pedido nunca se marcó recibido,
      así que su coste NO entró por el pedido: lo imputa (o imputó) la <strong>factura recibida al pagarse</strong>
      <?= $factura ? '(' . s((string)$factura['numero']) . ')' : '' ?> — así se evita la doble imputación en gob_costes.</p>
  </div>
  <?php endif; ?>

  <!-- Líneas -->
  <div id="gobk-guide-lineas" class="bg-surface rounded-xl border border-slate-200 overflow-hidden mb-4">
    <div class="flex items-center justify-between px-3.5 py-2.5 border-b border-slate-100 bg-slate-50/60">
      <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="list" class="w-3.5 h-3.5 text-indigo-500"></i>Líneas del pedido</p>
      <?php if ($editable): ?>
      <button type="button" onclick="gobkLinNew()" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-slate-300 text-[11.5px] font-semibold text-slate-600 hover:bg-slate-50"><i data-lucide="plus" class="w-3 h-3"></i>Añadir línea</button>
      <?php else: ?>
      <span class="text-[11px] text-secondary">Líneas bloqueadas (pedido <?= s(gobk_estados_pedido()[$ped['estado']]['label'] ?? $ped['estado']) ?>)</span>
      <?php endif; ?>
    </div>
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= gob_th_plain('Material') ?><?= gob_th_plain('Descripción') ?><?= gob_th_plain('Cantidad', 'right') ?><?= gob_th_plain('Precio', 'right') ?><?= gob_th_plain('Importe', 'right') ?><?= gob_th_plain('Recibida') ?><?php if ($editable) echo gob_th_plain('Acciones', 'right'); ?>
      </tr></thead>
      <tbody>
        <?php if (!$lineas) echo gob_empty($editable ? 7 : 6, 'Sin líneas todavía. Añade materiales al pedido.', 'list'); ?>
        <?php foreach ($lineas as $l):
            $jl = s(json_encode(['id' => $l['id'], 'material_id' => $l['material_id'], 'descripcion' => $l['descripcion'],
                                 'cantidad' => $l['cantidad'], 'precio' => $l['precio']], JSON_UNESCAPED_UNICODE)); ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
          <td class="px-3 py-2 font-mono text-[12px] text-slate-600"><?= s((string)($l['mat_codigo'] ?: '—')) ?></td>
          <td class="px-3 py-2"><?= s((string)$l['descripcion']) ?></td>
          <td class="px-3 py-2 text-right tabular-nums"><?= number_format((float)$l['cantidad'], 2, ',', '.') ?></td>
          <td class="px-3 py-2 text-right tabular-nums"><?= gob_money((float)$l['precio']) ?></td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= gob_money((float)$l['importe']) ?></td>
          <td class="px-3 py-2"><?= (int)$l['recibido'] === 1 ? '<span class="inline-flex items-center gap-1 text-emerald-600 text-[11.5px] font-semibold"><i data-lucide="check" class="w-3 h-3"></i>Sí</span>' : '<span class="text-secondary text-[11px]">No</span>' ?></td>
          <?php if ($editable): ?>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <button type="button" onclick='gobkLinEdit(<?= $jl ?>)' title="Editar" class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
            <button type="button" onclick="gobkLinDelete(<?= (int)$l['id'] ?>)" title="Eliminar" class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-red-600 hover:border-red-300"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          </td>
          <?php endif; ?>
        </tr>
        <?php endforeach; ?>
        <?php if ($lineas): ?>
        <tr class="bg-indigo-50/50">
          <td colspan="4" class="px-3 py-2 text-right font-bold text-[12.5px]">Total pedido</td>
          <td class="px-3 py-2 text-right font-bold tabular-nums"><?= gob_money($totalLineas) ?></td>
          <td colspan="<?= $editable ? 2 : 1 ?>"></td>
        </tr>
        <?php endif; ?>
      </tbody>
    </table></div>
  </div>

  <!-- Nota de integración con costes -->
  <div class="flex items-start gap-2.5 bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 mb-4">
    <i data-lucide="book-open-check" class="w-4 h-4 text-indigo-600 mt-0.5 shrink-0"></i>
    <p class="text-[12px] text-slate-600 leading-snug"><strong>Integración con el libro mayor de costes:</strong>
      al pasar a <strong>recibido</strong> se imputa el coste de materiales a la obra (origen «pedido», idempotente por origen_id).
      Pasar a <strong>facturado</strong> nunca imputa: si el pedido se facturó sin recibirse, el coste lo imputará la
      <strong>factura de proveedor al marcarse pagada</strong> (facp_estado comprueba antes que el pedido no haya imputado ya).</p>
  </div>

  <?php if ($editable): ?>
  <!-- Modal línea -->
  <div id="gobk-lin-modal" class="hidden fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-lg w-full my-8">
      <form hx-boost="false" id="gobk-lin-form" class="p-5" onsubmit="return gobkLinSubmit(event)">
        <input type="hidden" name="id">
        <input type="hidden" name="pedido_id" value="<?= $id ?>">
        <div class="flex items-center justify-between mb-4">
          <h3 id="gobk-lin-modal-title" class="text-[15px] font-bold text-slate-900">Nueva línea</h3>
          <button type="button" onclick="gobkLinClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2"><?= gob_label('Material del catálogo (opcional)') ?><select name="material_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="">— Línea libre —</option><?php foreach ($mats as $k => $lbl): ?><option value="<?= (int)$k ?>"><?= s($lbl) ?></option><?php endforeach; ?></select></div>
          <div class="md:col-span-2"><?= gob_label('Descripción') ?><input name="descripcion" placeholder="Se rellena con el material si se deja vacía" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="descripcion" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Cantidad', true) ?><input name="cantidad" inputmode="decimal" placeholder="1" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="cantidad" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Precio unitario (€)') ?><input name="precio" inputmode="decimal" placeholder="Vacío = tarifa vigente del motor" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="precio" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
        </div>
        <p class="text-[11px] text-secondary mt-3 flex items-center gap-1"><i data-lucide="info" class="w-3 h-3"></i>Si eliges material y dejas el precio vacío se usa el precio consolidado del motor (tarifa → catálogo → histórico → banco).</p>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="gobkLinClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar línea</button>
        </div>
      </form>
    </div>
  </div>
  <?php endif; ?>
</div>
<script data-fragment-script="gobk-guide-steps-pedido-detalle">
window.gobkGuideSteps = window.gobkGuideSteps || {};
window.gobkGuideSteps.pedido_detalle = [
  { sel: null, title: 'Detalle del pedido', text: 'Ficha de una orden de compra: su flujo de estados, líneas de materiales y la integración con el libro mayor de costes de la obra.' },
  { sel: '#gobk-guide-stepper', title: 'Flujo del pedido', text: 'Borrador → Enviado → Recibido → Facturado. «Recibido» IMPUTA el coste de los materiales a la obra automáticamente (idempotente: repetir no duplica el coste). «Facturado» sin haber pasado por «Recibido» NO imputa coste: lo hará la factura de proveedor al marcarse pagada, para no contar la compra dos veces.' },
  { sel: '#gobk-guide-acciones', title: 'Acciones de transición', text: 'Los botones disponibles cambian según el estado actual: marcar enviado, marcar recibido (imputa coste), facturar sin recibir, o marcar facturado. El botón de la impresora genera el PDF de la orden de compra.' },
  { sel: '#gobk-guide-kpis', title: 'Indicadores del pedido', text: 'Importe total, número de líneas, fecha de recepción (si ya se recibió) y el coste que ha quedado imputado en el libro mayor de la obra.' },
  { sel: '#gobk-guide-lineas', title: 'Líneas del pedido', text: 'Cada línea de material con cantidad, precio e importe. Si eliges un material del catálogo y dejas el precio vacío, se usa el precio consolidado del motor (tarifa preferida → más barata → banco de precios). Las líneas se bloquean en cuanto el pedido pasa a recibido o facturado.' }
];
</script>
<?= gobk_guide_engine_js() ?>
<?= gob_shared_js() ?>
<script data-fragment-script="gobk-peddet">
(function () {
  if (window.__gobkPedDetInit) return; window.__gobkPedDetInit = true;
  function reloadDet(pid) {
    if (window.htmx) htmx.ajax('GET', 'router.php?view=gobk_pedido_detalle&id=' + pid, { target: '#main-content', swap: 'innerHTML' });
  }
  window.gobkPedEstado = function (estado, msg, danger) {
    gobConfirm(msg, function () {
      gobPost('router.php?view=gobk_pedidos&action=gobk_ped_estado', { id: window.__gobkPedId, estado: estado }, function (j) {
        if (j && j.ok !== false) reloadDet(window.__gobkPedId);
      });
    }, { title: 'Cambio de estado', danger: !!danger, okLabel: 'Sí, continuar' });
  };
  function clearErrs(f) { f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }
  window.gobkLinClose = function () { var m = document.getElementById('gobk-lin-modal'); if (m) m.classList.add('hidden'); };
  window.gobkLinNew = function () {
    var f = document.getElementById('gobk-lin-form'); f.reset(); clearErrs(f); f.elements['id'].value = '';
    document.getElementById('gobk-lin-modal-title').textContent = 'Nueva línea';
    document.getElementById('gobk-lin-modal').classList.remove('hidden'); if (window.lucide) lucide.createIcons();
  };
  window.gobkLinEdit = function (d) {
    var f = document.getElementById('gobk-lin-form'); f.reset(); clearErrs(f);
    f.elements['id'].value = d.id;
    f.elements['material_id'].value = d.material_id || '';
    f.elements['descripcion'].value = d.descripcion || '';
    f.elements['cantidad'].value = String(d.cantidad).replace('.', ',');
    f.elements['precio'].value = String(d.precio).replace('.', ',');
    document.getElementById('gobk-lin-modal-title').textContent = 'Editar línea';
    document.getElementById('gobk-lin-modal').classList.remove('hidden'); if (window.lucide) lucide.createIcons();
  };
  window.gobkLinSubmit = function (e) {
    e.preventDefault();
    var f = document.getElementById('gobk-lin-form'); clearErrs(f);
    gobPost('router.php?view=gobk_pedido_detalle&action=gobk_ped_linea_save', new FormData(f), function (j) {
      if (j && j.ok) { gobkLinClose(); reloadDet(f.elements['pedido_id'].value); }
      else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
        var p = f.querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
      });
    });
    return false;
  };
  window.gobkLinDelete = function (lid) {
    gobConfirm('Se eliminará la línea y se recalculará el importe del pedido.', function () {
      gobPost('router.php?view=gobk_pedido_detalle&action=gobk_ped_linea_delete', { id: lid }, function (j) {
        if (j && j.ok !== false) reloadDet(window.__gobkPedId);
      });
    }, { title: '¿Eliminar línea?' });
  };
})();
window.__gobkPedId = <?= $id ?>;
</script>
