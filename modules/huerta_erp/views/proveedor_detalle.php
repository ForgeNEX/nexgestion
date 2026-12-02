<?php
/**
 * Grupo Huerta · D6 Compras — FICHA 360 de proveedor.
 * Cabecera con NIF, contacto, condiciones de pago, puntualidad/calidad (estrellas)
 * y estado + KPIs (tarifas vigentes, volumen de pedidos, facturas). Pestañas:
 * Tarifas vigentes (con variación % vs último cambio), Historial de precios
 * (hue_tarifa_historial), Pedidos (hue_pedidos) y Facturas recibidas (hue_facturas).
 * Edición de la ficha en modal (prov_save). Cada form/enlace conserva &tab=<tab>.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
hue_require('ver');

$flash = $module_action_result ?? null;
$id    = (int)($_GET['id'] ?? 0);
$tab   = (string)($_GET['tab'] ?? 'tarifas');

$st = $pdo->prepare('SELECT * FROM hue_proveedores WHERE id = ?');
$st->execute([$id]);
$p = $st->fetch();

if (!$p) {
    echo '<div data-module-root="huerta_erp" class="p-8 text-center text-secondary">'
       . hue_page_header('truck', 'Proveedor no encontrado', '', '', 'router.php?view=hue_proveedores', 'Volver a proveedores')
       . '<p class="text-sm">El proveedor solicitado no existe.</p></div>' . hue_shared_js();
    return;
}

$stars = function ($n, string $label) {
    $n = max(0, min(5, (int)$n));
    $h = '<span data-pines-rating-group="1" data-rating-value="' . $n . '" class="inline-flex items-center gap-px" role="img" aria-label="' . s($label . ' ' . $n . ' de 5') . '">';
    for ($i = 1; $i <= 5; $i++) {
        $h .= '<i data-lucide="star" aria-hidden="true" data-star-value="' . $i . '" ' . ui_selected_attribute($i <= $n, 'pressed') . ' class="w-3 h-3"></i>';
    }
    return $h . '</span>';
};

// KPIs
$kTarifas  = (int)$pdo->query("SELECT COUNT(*) FROM hue_tarifas WHERE proveedor_id = $id")->fetchColumn();
$kPref     = (int)$pdo->query("SELECT COUNT(*) FROM hue_tarifas WHERE proveedor_id = $id AND preferido = 1")->fetchColumn();
$kPedidos  = (int)$pdo->query("SELECT COUNT(*) FROM hue_pedidos WHERE proveedor_id = $id")->fetchColumn();
$kVolumen  = (float)$pdo->query("SELECT COALESCE(SUM(importe),0) FROM hue_pedidos WHERE proveedor_id = $id AND estado IN ('recibido','facturado')")->fetchColumn();
$kFacturas = (int)$pdo->query("SELECT COUNT(*) FROM hue_facturas WHERE direccion='recibida' AND proveedor_id = $id")->fetchColumn();
$kFacTotal = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM hue_facturas WHERE direccion='recibida' AND proveedor_id = $id")->fetchColumn();

$base = 'router.php?view=hue_proveedor_detalle&id=' . $id;
$tabs = [
    'tarifas'   => ['label' => 'Tarifas vigentes',     'url' => $base . '&tab=tarifas',   'icon' => 'tags',    'count' => $kTarifas],
    'historial' => ['label' => 'Historial de precios', 'url' => $base . '&tab=historial', 'icon' => 'history'],
    'pedidos'   => ['label' => 'Pedidos',              'url' => $base . '&tab=pedidos',   'icon' => 'shopping-cart', 'count' => $kPedidos],
    'facturas'  => ['label' => 'Facturas',             'url' => $base . '&tab=facturas',  'icon' => 'receipt', 'count' => $kFacturas],
];
if (!isset($tabs[$tab])) $tab = 'tarifas';
$jsonProv = s(json_encode($p, JSON_UNESCAPED_UNICODE));
?>
<div data-module-root="huerta_erp" x-data>
  <?= hue_flash_toast($flash) ?><?= hue_saved_toast() ?>
  <?= hue_page_header('truck', s((string)$p['nombre']),
        s(trim((string)($p['razon_social'] ?: $p['nombre']))) . ($p['nif'] ? ' · NIF ' . s((string)$p['nif']) : '')
        . ($p['condiciones_pago'] ? ' · ' . s((string)$p['condiciones_pago']) : ''),
        hue_badge(hue_estados_proveedor(), $p['estado'])
        . '<button type="button" aria-haspopup="dialog" aria-controls="hue-provdet-modal" onclick=\'hueProvDetEdit(' . $jsonProv . ')\' class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="pencil" class="w-3.5 h-3.5"></i>Editar ficha</button>',
        'router.php?view=hue_proveedores', 'Volver a proveedores') ?>

  <div class="flex flex-wrap items-center gap-4 mb-4 bg-surface rounded-xl border border-secondary/10 px-4 py-2.5 text-[12.5px]">
    <span class="inline-flex items-center gap-1.5 text-secondary"><i data-lucide="clock" data-ds-accent="neutral" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Puntualidad <?= $stars($p['puntualidad'], 'Puntualidad') ?></span>
    <span class="inline-flex items-center gap-1.5 text-secondary"><i data-lucide="award" data-ds-accent="neutral" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Calidad <?= $stars($p['calidad'], 'Calidad') ?></span>
    <?php if (!empty($p['telefono'])): ?><span class="inline-flex items-center gap-1.5 text-secondary"><i data-lucide="phone" data-ds-accent="neutral" data-ds-accent-role="text" class="w-3.5 h-3.5"></i><?= s((string)$p['telefono']) ?></span><?php endif; ?>
    <?php if (!empty($p['email'])): ?><span class="inline-flex items-center gap-1.5 text-secondary"><i data-lucide="mail" data-ds-accent="neutral" data-ds-accent-role="text" class="w-3.5 h-3.5"></i><?= s((string)$p['email']) ?></span><?php endif; ?>
  </div>

  <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3 mb-4">
    <?php foreach ([
        ['id' => 'proveedor_tarifas', 'label' => 'Tarifas vigentes', 'value' => (string)$kTarifas, 'hint' => $kPref . ' como preferido'],
        ['id' => 'proveedor_pedidos', 'label' => 'Pedidos', 'value' => (string)$kPedidos],
        ['id' => 'proveedor_volumen', 'label' => 'Volumen comprado', 'value' => hue_money($kVolumen), 'hint' => 'pedidos recibidos/facturados'],
        ['id' => 'proveedor_facturado', 'label' => 'Facturado (total)', 'value' => hue_money($kFacTotal), 'hint' => $kFacturas . ' facturas recibidas'],
    ] as $card):
        $coreKpiCard = ['id' => $card['id'], 'label' => $card['label'], 'value' => $card['value'], 'tone' => 'neutral', 'hint' => $card['hint'] ?? '', 'surface' => true, 'density' => 'compact'];
        include __DIR__ . '/../../../views/partials/core_kpi_card.php';
    endforeach; unset($card, $coreKpiCard); ?>
  </div>

  <div data-core-pines-tabs="1" data-core-pines-tabs-variant="line" class="core-pines-tabs mb-4">
    <nav class="core-pines-tabs__list overflow-x-auto" role="tablist" aria-label="Secciones del proveedor">
      <?php foreach ($tabs as $key => $item): $isActive = $key === $tab; ?>
      <a href="<?= s($item['url']) ?>" hx-get="<?= s($item['url']) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         role="tab" aria-controls="hue-provdet-tab" tabindex="<?= $isActive ? '0' : '-1' ?>"
         data-core-pines-tab-trigger="1" class="core-pines-tabs__trigger <?= s(ui_selectable_classes('tab')) ?>" <?= ui_selected_attribute($isActive, 'selected') ?>>
        <?php if (!empty($item['icon'])): ?><i data-lucide="<?= s($item['icon']) ?>" aria-hidden="true" class="w-3.5 h-3.5"></i><?php endif; ?>
        <span><?= s($item['label']) ?></span>
        <?php if (isset($item['count'])): ?><span class="<?= s(ui_badge_classes($isActive ? 'info' : 'neutral', 'soft', 'xs')) ?>"><?= (int)$item['count'] ?></span><?php endif; ?>
      </a>
      <?php endforeach; unset($key, $item, $isActive); ?>
    </nav>
  </div>

  <div id="hue-provdet-tab">
  <?php if ($tab === 'tarifas'):
      $st = $pdo->prepare("SELECT t.*, m.codigo, m.nombre AS material, m.categoria,
                                  (SELECT h.precio_anterior FROM hue_tarifa_historial h WHERE h.tarifa_id = t.id ORDER BY h.id DESC LIMIT 1) AS precio_prev
                             FROM hue_tarifas t JOIN hue_materiales m ON m.id = t.material_id
                            WHERE t.proveedor_id = ? ORDER BY m.nombre");
      $st->execute([$id]);
      $tarifas = $st->fetchAll(); ?>
    <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <div class="overflow-x-auto"><table class="w-full text-[13px]">
        <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
          <?= hue_th_plain('Material') ?><?= hue_th_plain('Categoría') ?><?= hue_th_plain('Precio', 'right') ?><?= hue_th_plain('Variación', 'right') ?><?= hue_th_plain('Preferido') ?><?= hue_th_plain('Actualizada', 'right') ?>
        </tr></thead>
        <tbody>
          <?php if (!$tarifas) echo hue_empty(6, 'Este proveedor no tiene tarifas registradas.', 'tags'); ?>
          <?php foreach ($tarifas as $t):
              $prev = $t['precio_prev'] !== null ? (float)$t['precio_prev'] : null;
              $var  = ($prev !== null && $prev > 0) ? (((float)$t['precio'] - $prev) / $prev) * 100 : null; ?>
          <tr class="border-b border-secondary/5 hover:bg-neutral/20">
            <td class="px-3 py-2"><span class="font-semibold"><?= s((string)$t['material']) ?></span><span class="block text-[11px] text-secondary"><?= s((string)$t['codigo']) ?> · <?= s(hue_unidades()[$t['unidad']]['label'] ?? $t['unidad']) ?></span></td>
            <td class="px-3 py-2"><?= hue_badge(hue_categorias_material(), $t['categoria']) ?></td>
            <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= hue_money((float)$t['precio']) ?></td>
            <td class="px-3 py-2 text-right">
              <?php if ($var === null): ?><span class="text-secondary text-[11px]">—</span>
              <?php elseif ($var > 0): ?><span data-ds-accent="danger" data-ds-accent-role="text" class="inline-flex items-center gap-0.5 text-[11.5px] font-semibold"><i data-lucide="arrow-up-right" class="w-3 h-3"></i><?= hue_pct($var, 1) ?></span>
              <?php elseif ($var < 0): ?><span data-ds-accent="success" data-ds-accent-role="text" class="inline-flex items-center gap-0.5 text-[11.5px] font-semibold"><i data-lucide="arrow-down-right" class="w-3 h-3"></i><?= hue_pct(abs($var), 1) ?></span>
              <?php else: ?><span class="text-secondary text-[11px]">0%</span><?php endif; ?>
            </td>
            <td class="px-3 py-2"><?php if ((int)$t['preferido'] === 1): ?><span class="<?= s(ui_badge_classes('warning', 'soft', 'sm')) ?> gap-1"><i data-lucide="star" aria-hidden="true" class="w-3 h-3"></i>Preferido</span><?php else: ?><span class="text-secondary text-[11px]">—</span><?php endif; ?></td>
            <td class="px-3 py-2 text-right text-secondary text-[12px]"><?= s(hue_date_es(substr((string)$t['fecha_actualizacion'], 0, 10))) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>

  <?php elseif ($tab === 'historial'):
      $st = $pdo->prepare("SELECT h.*, m.codigo, m.nombre AS material
                             FROM hue_tarifa_historial h
                             JOIN hue_tarifas t ON t.id = h.tarifa_id
                             JOIN hue_materiales m ON m.id = t.material_id
                            WHERE t.proveedor_id = ? ORDER BY h.fecha DESC, h.id DESC LIMIT 100");
      $st->execute([$id]);
      $hist = $st->fetchAll(); ?>
    <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <div class="overflow-x-auto"><table class="w-full text-[13px]">
        <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
          <?= hue_th_plain('Fecha') ?><?= hue_th_plain('Material') ?><?= hue_th_plain('Precio anterior', 'right') ?><?= hue_th_plain('Precio nuevo', 'right') ?><?= hue_th_plain('Variación', 'right') ?>
        </tr></thead>
        <tbody>
          <?php if (!$hist) echo hue_empty(5, 'Sin cambios de precio registrados.', 'history'); ?>
          <?php foreach ($hist as $h):
              $prev = $h['precio_anterior'] !== null ? (float)$h['precio_anterior'] : null;
              $var  = ($prev !== null && $prev > 0) ? (((float)$h['precio_nuevo'] - $prev) / $prev) * 100 : null; ?>
          <tr class="border-b border-secondary/5">
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s(hue_date_es(substr((string)$h['fecha'], 0, 10))) ?></td>
            <td class="px-3 py-2"><span class="font-medium"><?= s((string)$h['material']) ?></span> <span class="text-[11px] text-secondary"><?= s((string)$h['codigo']) ?></span></td>
            <td class="px-3 py-2 text-right tabular-nums text-secondary"><?= $prev !== null ? hue_money($prev) : '—' ?></td>
            <td class="px-3 py-2 text-right tabular-nums font-semibold"><?= hue_money((float)$h['precio_nuevo']) ?></td>
            <td class="px-3 py-2 text-right">
              <?php if ($var === null): ?><span class="text-secondary text-[11px]">alta</span>
              <?php elseif ($var > 0): ?><span data-ds-accent="danger" data-ds-accent-role="text" class="inline-flex items-center gap-0.5 text-[11.5px] font-semibold"><i data-lucide="arrow-up-right" class="w-3 h-3"></i><?= hue_pct($var, 1) ?></span>
              <?php elseif ($var < 0): ?><span data-ds-accent="success" data-ds-accent-role="text" class="inline-flex items-center gap-0.5 text-[11.5px] font-semibold"><i data-lucide="arrow-down-right" class="w-3 h-3"></i><?= hue_pct(abs($var), 1) ?></span>
              <?php else: ?><span class="text-secondary text-[11px]">0%</span><?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>

  <?php elseif ($tab === 'pedidos'):
      $st = $pdo->prepare("SELECT pe.*, (SELECT COUNT(*) FROM hue_pedido_lineas l WHERE l.pedido_id = pe.id) AS n_lineas
                             FROM hue_pedidos pe WHERE pe.proveedor_id = ? ORDER BY date(pe.fecha) DESC, pe.id DESC");
      $st->execute([$id]);
      $pedidos = $st->fetchAll(); ?>
    <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <div class="overflow-x-auto"><table class="w-full text-[13px]">
        <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
          <?= hue_th_plain('Nº pedido') ?><?= hue_th_plain('Obra') ?><?= hue_th_plain('Fecha') ?><?= hue_th_plain('Líneas', 'right') ?><?= hue_th_plain('Importe', 'right') ?><?= hue_th_plain('Estado') ?>
        </tr></thead>
        <tbody>
          <?php if (!$pedidos) echo hue_empty(6, 'Sin pedidos a este proveedor.', 'shopping-cart'); ?>
          <?php foreach ($pedidos as $pe): $pu = 'router.php?view=hue_pedido_detalle&id=' . (int)$pe['id']; ?>
          <tr class="border-b border-secondary/5 hover:bg-neutral/20">
            <td class="px-3 py-2"><a href="<?= s($pu) ?>" hx-get="<?= s($pu) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" data-ds-accent="primary" data-ds-accent-role="text" class="font-semibold hover:underline"><?= s((string)$pe['numero']) ?></a></td>
            <td class="px-3 py-2 text-[12px] text-secondary"><?= s(hue_obra_label((int)$pe['obra_id']) ?: '—') ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s(hue_date_es($pe['fecha'])) ?></td>
            <td class="px-3 py-2 text-right tabular-nums"><?= (int)$pe['n_lineas'] ?></td>
            <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= hue_money((float)$pe['importe']) ?></td>
            <td class="px-3 py-2"><?= hue_badge(hue_estados_pedido(), $pe['estado']) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>

  <?php else: // facturas
      $st = $pdo->prepare("SELECT f.*, pe.numero AS pedido_numero
                             FROM hue_facturas f LEFT JOIN hue_pedidos pe ON pe.id = f.pedido_id
                            WHERE f.direccion = 'recibida' AND f.proveedor_id = ? ORDER BY date(f.fecha) DESC, f.id DESC");
      $st->execute([$id]);
      $facturas = $st->fetchAll(); ?>
    <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <div class="overflow-x-auto"><table class="w-full text-[13px]">
        <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
          <?= hue_th_plain('Nº factura') ?><?= hue_th_plain('Pedido') ?><?= hue_th_plain('Obra') ?><?= hue_th_plain('Fecha') ?><?= hue_th_plain('Total', 'right') ?><?= hue_th_plain('Vencimiento') ?><?= hue_th_plain('Estado') ?>
        </tr></thead>
        <tbody>
          <?php if (!$facturas) echo hue_empty(7, 'Sin facturas recibidas de este proveedor.', 'receipt'); ?>
          <?php foreach ($facturas as $f): ?>
          <tr class="border-b border-secondary/5">
            <td class="px-3 py-2 font-semibold"><?= s((string)$f['numero']) ?></td>
            <td class="px-3 py-2 text-[12px] text-secondary"><?= s((string)($f['pedido_numero'] ?: '—')) ?></td>
            <td class="px-3 py-2 text-[12px] text-secondary"><?= s(hue_obra_label((int)$f['obra_id']) ?: '—') ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s(hue_date_es($f['fecha'])) ?></td>
            <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= hue_money((float)$f['total']) ?></td>
            <td class="px-3 py-2"><?= $f['estado'] === 'pagada' ? '<span class="text-secondary text-[11px]">Pagada ' . s(hue_date_es(substr((string)$f['pagada_at'], 0, 10))) . '</span>' : hue_countdown_chip($f['vencimiento']) ?></td>
            <td class="px-3 py-2"><?= hue_badge(hue_estados_factura(), $f['estado']) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>
  <?php endif; ?>
  </div>

  <!-- Modal edición de ficha (reutiliza prov_save) -->
  <div id="hue-provdet-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" aria-labelledby="hue-provdet-modal-title" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="hue-provdet-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <form id="hue-provdet-form" class="core-pines-modal__form" onsubmit="return hueProvDetSubmit(event)">
        <input type="hidden" name="id" value="<?= $id ?>">
        <header class="core-pines-modal__header">
          <h3 id="hue-provdet-modal-title" class="core-pines-modal__title">Editar proveedor</h3>
          <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar edición de proveedor" class="core-pines-modal__close"><i data-lucide="x" class="w-4 h-4"></i></button>
        </header>
        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2"><?= hue_label('Nombre comercial', true) ?><input name="nombre" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="nombre" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Razón social') ?><input name="razon_social" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= hue_label('NIF') ?><input name="nif" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="nif" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Teléfono') ?><input name="telefono" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= hue_label('Email') ?><input name="email" type="email" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="email" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= hue_label('Condiciones de pago') ?><input name="condiciones_pago" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= hue_label('Puntualidad (1-5)') ?><select name="puntualidad" class="<?= s(ui_field_classes('select', 'sm')) ?>"><?php for ($i = 1; $i <= 5; $i++): ?><option value="<?= $i ?>"><?= $i ?> ★</option><?php endfor; ?></select></div>
          <div><?= hue_label('Calidad (1-5)') ?><select name="calidad" class="<?= s(ui_field_classes('select', 'sm')) ?>"><?php for ($i = 1; $i <= 5; $i++): ?><option value="<?= $i ?>"><?= $i ?> ★</option><?php endfor; ?></select></div>
          <div><?= hue_label('Estado') ?><select name="estado" class="<?= s(ui_field_classes('select', 'sm')) ?>"><?php foreach (hue_estados_proveedor() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select></div>
        </div>
        <footer class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?> core-pines-modal__secondary-action">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">Guardar</button>
        </footer>
      </form>
    </section></div>
  </div>
</div>
<?= hue_shared_js() ?>
<script data-fragment-script="hue-provdet">
(function () {
  if (window.__goProvDetInit) return; window.__goProvDetInit = true;
  var DET = 'router.php?view=hue_proveedor_detalle';
  function modal() { return document.getElementById('hue-provdet-modal'); }
  function form()  { return document.getElementById('hue-provdet-form'); }
  window.hueProvDetClose = function () { window.CorePines.closeModal(modal()); };
  window.hueProvDetEdit = function (d) {
    var f = form();
    ['id','nombre','razon_social','nif','telefono','email','condiciones_pago','puntualidad','calidad','estado'].forEach(function (k) {
      if (f.elements[k] && d[k] != null) f.elements[k].value = d[k];
    });
    f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; });
    window.CorePines.openModal(modal(), { initialFocus: '[name="nombre"]' }); if (window.lucide) lucide.createIcons();
  };
  window.hueProvDetSubmit = function (e) {
    e.preventDefault();
    huePost('router.php?view=hue_proveedores&action=prov_save', new FormData(form()), function (j) {
      if (j && j.ok) {
        hueProvDetClose();
        if (window.htmx) htmx.ajax('GET', DET + '&id=' + form().elements['id'].value, { target: '#main-content', swap: 'innerHTML' });
      } else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
        var p = form().querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
      });
    });
    return false;
  };
})();
</script>
