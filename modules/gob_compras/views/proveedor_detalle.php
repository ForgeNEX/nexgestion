<?php
/**
 * NEX Obras · gob_compras — FICHA 360 de proveedor.
 * Cabecera con NIF, contacto, condiciones de pago, puntualidad/calidad (estrellas)
 * y estado + KPIs (tarifas vigentes, volumen de pedidos, facturas). Pestañas:
 * Tarifas vigentes (con variación % vs último cambio), Historial de precios
 * (gob_tarifa_historial), Pedidos (gob_pedidos) y Facturas recibidas (gob_facturas).
 * Edición de la ficha en modal (prov_save). Cada form/enlace conserva &tab=<tab>.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
gob_require('ver');

$flash = $module_action_result ?? null;
$id    = (int)($_GET['id'] ?? 0);
$tab   = (string)($_GET['tab'] ?? 'tarifas');

$st = $pdo->prepare('SELECT * FROM gob_proveedores WHERE id = ?');
$st->execute([$id]);
$p = $st->fetch();

if (!$p) {
    echo '<div data-module-root="gob_compras" class="p-8 text-center text-secondary">'
       . gob_page_header('truck', 'Proveedor no encontrado', '', '', 'router.php?view=gobk_proveedores', 'Volver a proveedores')
       . '<p class="text-sm">El proveedor solicitado no existe.</p></div>' . gob_shared_js();
    return;
}

$stars = function ($n) {
    $n = max(0, min(5, (int)$n));
    $h = '<span class="inline-flex items-center gap-px" title="' . $n . '/5">';
    for ($i = 1; $i <= 5; $i++) {
        $h .= '<i data-lucide="star" class="w-3 h-3 ' . ($i <= $n ? 'text-amber-500' : 'text-slate-200') . '"></i>';
    }
    return $h . '</span>';
};

// KPIs
$kTarifas  = (int)$pdo->query("SELECT COUNT(*) FROM gob_tarifas WHERE proveedor_id = $id")->fetchColumn();
$kPref     = (int)$pdo->query("SELECT COUNT(*) FROM gob_tarifas WHERE proveedor_id = $id AND preferido = 1")->fetchColumn();
$kPedidos  = (int)$pdo->query("SELECT COUNT(*) FROM gob_pedidos WHERE proveedor_id = $id")->fetchColumn();
$kVolumen  = (float)$pdo->query("SELECT COALESCE(SUM(importe),0) FROM gob_pedidos WHERE proveedor_id = $id AND estado IN ('recibido','facturado')")->fetchColumn();
$hasFin    = gob_table_exists($pdo, 'gob_facturas'); // gob_facturas es de gob_finanzas (probe)
$kFacturas = 0; $kFacTotal = 0.0;
if ($hasFin) {
    try {
        $kFacturas = (int)$pdo->query("SELECT COUNT(*) FROM gob_facturas WHERE direccion='recibida' AND proveedor_id = $id")->fetchColumn();
        $kFacTotal = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM gob_facturas WHERE direccion='recibida' AND proveedor_id = $id")->fetchColumn();
    } catch (Throwable $e) { /* sin Finanzas: contadores a 0 */ }
}
$kPedAuto = (int)$pdo->query("SELECT COUNT(*) FROM gob_pedidos WHERE proveedor_id = $id AND estado = 'borrador' AND origen = 'presupuesto'")->fetchColumn();

gobk_proveedor_evaluaciones_ensure_schema($pdo);
$stEv = $pdo->prepare('SELECT COUNT(*) FROM gob_proveedor_evaluaciones WHERE proveedor_id = ?');
$stEv->execute([$id]);
$kEvals = (int)$stEv->fetchColumn();

$base = 'router.php?view=gobk_proveedor_detalle&id=' . $id;
$tabs = [
    'tarifas'      => ['label' => 'Tarifas vigentes',     'url' => $base . '&tab=tarifas',      'icon' => 'tags',    'count' => $kTarifas],
    'historial'    => ['label' => 'Historial de precios', 'url' => $base . '&tab=historial',    'icon' => 'history'],
    'pedidos'      => ['label' => 'Pedidos',              'url' => $base . '&tab=pedidos',      'icon' => 'shopping-cart', 'count' => $kPedidos],
    'facturas'     => ['label' => 'Facturas',             'url' => $base . '&tab=facturas',     'icon' => 'receipt', 'count' => $kFacturas],
    'evaluaciones' => ['label' => 'Evaluaciones',         'url' => $base . '&tab=evaluaciones', 'icon' => 'star',    'count' => $kEvals],
];
if (!isset($tabs[$tab])) $tab = 'tarifas';
$jsonProv = s(json_encode($p, JSON_UNESCAPED_UNICODE));
?>
<div data-module-root="gob_compras" x-data>
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('truck', s((string)$p['nombre']),
        s(trim((string)($p['razon_social'] ?: $p['nombre']))) . ($p['nif'] ? ' · NIF ' . s((string)$p['nif']) : '')
        . ($p['condiciones_pago'] ? ' · ' . s((string)$p['condiciones_pago']) : ''),
        gob_badge(gobk_estados_proveedor(), $p['estado'])
        . '<span id="gobk-guide-editar">' . '<button type="button" onclick=\'gobkProvDetEdit(' . $jsonProv . ')\' class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-surface text-[12.5px] font-semibold text-primary hover:bg-slate-50"><i data-lucide="pencil" class="w-3.5 h-3.5"></i>Editar ficha</button>' . '</span>'
        . gobk_guide_button('proveedor_detalle'),
        'router.php?view=gobk_proveedores', 'Volver a proveedores') ?>

  <div id="gobk-guide-contacto" class="flex flex-wrap items-center gap-4 mb-4 bg-surface rounded-xl border border-slate-200 px-4 py-2.5 text-[12.5px]">
    <span class="inline-flex items-center gap-1.5 text-secondary"><i data-lucide="clock" class="w-3.5 h-3.5 text-blue-500"></i>Puntualidad <?= $stars($p['puntualidad']) ?></span>
    <span class="inline-flex items-center gap-1.5 text-secondary"><i data-lucide="award" class="w-3.5 h-3.5 text-indigo-500"></i>Calidad <?= $stars($p['calidad']) ?></span>
    <?php if (!empty($p['telefono'])): ?><span class="inline-flex items-center gap-1.5 text-secondary"><i data-lucide="phone" class="w-3.5 h-3.5 text-slate-400"></i><?= s((string)$p['telefono']) ?></span><?php endif; ?>
    <?php if (!empty($p['email'])): ?><span class="inline-flex items-center gap-1.5 text-secondary"><i data-lucide="mail" class="w-3.5 h-3.5 text-slate-400"></i><?= s((string)$p['email']) ?></span><?php endif; ?>
  </div>

  <div id="gobk-guide-kpis"><?= gob_kpis([
      ['label' => 'Tarifas vigentes',   'value' => $kTarifas, 'sub' => $kPref . ' como preferido', 'color' => 'indigo',  'icon' => 'tags'],
      ['label' => 'Pedidos',            'value' => $kPedidos, 'color' => 'blue',    'icon' => 'shopping-cart'],
      ['label' => 'Volumen comprado',   'value' => gob_money($kVolumen), 'sub' => 'pedidos recibidos/facturados', 'color' => 'emerald', 'icon' => 'euro'],
      ['label' => 'Facturado (total)',  'value' => gob_money($kFacTotal), 'sub' => $kFacturas . ' facturas recibidas', 'color' => 'orange', 'icon' => 'receipt'],
      ['label' => 'Borrador (auto)',    'value' => $kPedAuto, 'sub' => 'desde presupuesto, sin enviar', 'color' => $kPedAuto > 0 ? 'amber' : 'slate', 'icon' => 'wand-sparkles'],
  ]) ?></div>

  <?php if ($kPedAuto > 0): ?>
  <div class="flex items-center gap-2.5 bg-amber-50 border border-amber-200 rounded-xl px-4 py-2.5 mb-4 text-[12.5px] text-amber-900">
    <i data-lucide="alert-triangle" class="w-4 h-4 text-amber-600 shrink-0"></i>
    <span>Este proveedor tiene <strong><?= $kPedAuto ?></strong> pedido(s) en <strong>borrador</strong>, generados automáticamente al aceptar un presupuesto: revísalos y envíalos.</span>
    <a<?= gob_nav_attrs($base . '&tab=pedidos') ?> class="ml-auto font-semibold text-amber-800 hover:underline whitespace-nowrap">Ver pedidos →</a>
  </div>
  <?php endif; ?>

  <div id="gobk-guide-tabs"><?= gob_tabs($tabs, $tab, '#main-content') ?></div>

  <div id="gobk-provdet-tab">
  <?php if ($tab === 'tarifas'):
      $st = $pdo->prepare("SELECT t.*, m.codigo, m.nombre AS material, m.categoria,
                                  (SELECT h.precio_anterior FROM gob_tarifa_historial h WHERE h.tarifa_id = t.id ORDER BY h.id DESC LIMIT 1) AS precio_prev
                             FROM gob_tarifas t JOIN gob_materiales m ON m.id = t.material_id
                            WHERE t.proveedor_id = ? ORDER BY m.nombre");
      $st->execute([$id]);
      $tarifas = $st->fetchAll(); ?>
    <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
      <div class="overflow-x-auto"><table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200"><tr>
          <?= gob_th_plain('Material') ?><?= gob_th_plain('Categoría') ?><?= gob_th_plain('Precio', 'right') ?><?= gob_th_plain('Variación', 'right') ?><?= gob_th_plain('Preferido') ?><?= gob_th_plain('Actualizada', 'right') ?>
        </tr></thead>
        <tbody>
          <?php if (!$tarifas) echo gob_empty(6, 'Este proveedor no tiene tarifas registradas.', 'tags'); ?>
          <?php foreach ($tarifas as $t):
              $prev = $t['precio_prev'] !== null ? (float)$t['precio_prev'] : null;
              $var  = ($prev !== null && $prev > 0) ? (((float)$t['precio'] - $prev) / $prev) * 100 : null; ?>
          <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
            <td class="px-3 py-2"><span class="font-semibold"><?= s((string)$t['material']) ?></span><span class="block text-[11px] text-secondary"><?= s((string)$t['codigo']) ?> · <?= s(gobk_unidades()[$t['unidad']]['label'] ?? $t['unidad']) ?></span></td>
            <td class="px-3 py-2"><?= gob_badge(gobk_categorias_material(), $t['categoria']) ?></td>
            <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= gob_money((float)$t['precio']) ?></td>
            <td class="px-3 py-2 text-right">
              <?php if ($var === null): ?><span class="text-secondary text-[11px]">—</span>
              <?php elseif ($var > 0): ?><span class="inline-flex items-center gap-0.5 text-[11.5px] font-semibold text-red-600"><i data-lucide="arrow-up-right" class="w-3 h-3"></i><?= gob_pct($var, 1) ?></span>
              <?php elseif ($var < 0): ?><span class="inline-flex items-center gap-0.5 text-[11.5px] font-semibold text-emerald-600"><i data-lucide="arrow-down-right" class="w-3 h-3"></i><?= gob_pct(abs($var), 1) ?></span>
              <?php else: ?><span class="text-secondary text-[11px]">0%</span><?php endif; ?>
            </td>
            <td class="px-3 py-2"><?= (int)$t['preferido'] === 1 ? '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-50 border border-amber-200 text-amber-700 text-[11px] font-semibold"><i data-lucide="star" class="w-3 h-3"></i>Preferido</span>' : '<span class="text-secondary text-[11px]">—</span>' ?></td>
            <td class="px-3 py-2 text-right text-secondary text-[12px]"><?= s(gob_date_es(substr((string)$t['fecha_actualizacion'], 0, 10))) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>

  <?php elseif ($tab === 'historial'):
      $st = $pdo->prepare("SELECT h.*, m.codigo, m.nombre AS material
                             FROM gob_tarifa_historial h
                             JOIN gob_tarifas t ON t.id = h.tarifa_id
                             JOIN gob_materiales m ON m.id = t.material_id
                            WHERE t.proveedor_id = ? ORDER BY h.fecha DESC, h.id DESC LIMIT 100");
      $st->execute([$id]);
      $hist = $st->fetchAll(); ?>
    <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
      <div class="overflow-x-auto"><table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200"><tr>
          <?= gob_th_plain('Fecha') ?><?= gob_th_plain('Material') ?><?= gob_th_plain('Precio anterior', 'right') ?><?= gob_th_plain('Precio nuevo', 'right') ?><?= gob_th_plain('Variación', 'right') ?>
        </tr></thead>
        <tbody>
          <?php if (!$hist) echo gob_empty(5, 'Sin cambios de precio registrados.', 'history'); ?>
          <?php foreach ($hist as $h):
              $prev = $h['precio_anterior'] !== null ? (float)$h['precio_anterior'] : null;
              $var  = ($prev !== null && $prev > 0) ? (((float)$h['precio_nuevo'] - $prev) / $prev) * 100 : null; ?>
          <tr class="border-b border-slate-100">
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s(gob_date_es(substr((string)$h['fecha'], 0, 10))) ?></td>
            <td class="px-3 py-2"><span class="font-medium"><?= s((string)$h['material']) ?></span> <span class="text-[11px] text-secondary"><?= s((string)$h['codigo']) ?></span></td>
            <td class="px-3 py-2 text-right tabular-nums text-secondary"><?= $prev !== null ? gob_money($prev) : '—' ?></td>
            <td class="px-3 py-2 text-right tabular-nums font-semibold"><?= gob_money((float)$h['precio_nuevo']) ?></td>
            <td class="px-3 py-2 text-right">
              <?php if ($var === null): ?><span class="text-secondary text-[11px]">alta</span>
              <?php elseif ($var > 0): ?><span class="inline-flex items-center gap-0.5 text-[11.5px] font-semibold text-red-600"><i data-lucide="arrow-up-right" class="w-3 h-3"></i><?= gob_pct($var, 1) ?></span>
              <?php elseif ($var < 0): ?><span class="inline-flex items-center gap-0.5 text-[11.5px] font-semibold text-emerald-600"><i data-lucide="arrow-down-right" class="w-3 h-3"></i><?= gob_pct(abs($var), 1) ?></span>
              <?php else: ?><span class="text-secondary text-[11px]">0%</span><?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>

  <?php elseif ($tab === 'pedidos'):
      $st = $pdo->prepare("SELECT pe.*, (SELECT COUNT(*) FROM gob_pedido_lineas l WHERE l.pedido_id = pe.id) AS n_lineas
                             FROM gob_pedidos pe WHERE pe.proveedor_id = ? ORDER BY date(pe.fecha) DESC, pe.id DESC");
      $st->execute([$id]);
      $pedidos = $st->fetchAll(); ?>
    <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
      <div class="overflow-x-auto"><table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200"><tr>
          <?= gob_th_plain('Nº pedido') ?><?= gob_th_plain('Obra') ?><?= gob_th_plain('Origen') ?><?= gob_th_plain('Fecha') ?><?= gob_th_plain('Líneas', 'right') ?><?= gob_th_plain('Importe', 'right') ?><?= gob_th_plain('Estado') ?>
        </tr></thead>
        <tbody>
          <?php if (!$pedidos) echo gob_empty(7, 'Sin pedidos a este proveedor.', 'shopping-cart'); ?>
          <?php foreach ($pedidos as $pe):
              $pu = 'router.php?view=gobk_pedido_detalle&id=' . (int)$pe['id'];
              $pendienteAuto = $pe['origen'] === 'presupuesto' && $pe['estado'] === 'borrador'; ?>
          <tr class="border-b border-slate-100 hover:bg-indigo-50/40 <?= $pendienteAuto ? 'bg-violet-50/50' : '' ?>">
            <td class="px-3 py-2">
              <a<?= gob_nav_attrs($pu) ?> class="font-semibold text-indigo-700 hover:underline"><?= s((string)$pe['numero']) ?></a>
              <?php if ($pendienteAuto): ?><span class="<?= htmlspecialchars(ui_badge_classes('special', 'soft', 'xs'), ENT_QUOTES) ?> mt-0.5" title="Generado automáticamente al aceptar el presupuesto — revisar y enviar"><i data-lucide="wand-sparkles" class="w-2.5 h-2.5"></i>Auto: revisar</span><?php endif; ?>
            </td>
            <td class="px-3 py-2 text-[12px] text-secondary"><?= s(gob_obra_label((int)$pe['obra_id']) ?: '—') ?></td>
            <td class="px-3 py-2"><?= gob_badge(gobk_origenes_pedido(), $pe['origen']) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s(gob_date_es($pe['fecha'])) ?></td>
            <td class="px-3 py-2 text-right tabular-nums"><?= (int)$pe['n_lineas'] ?></td>
            <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= gob_money((float)$pe['importe']) ?></td>
            <td class="px-3 py-2"><?= gob_badge(gobk_estados_pedido(), $pe['estado']) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>

  <?php elseif ($tab === 'facturas'): // facturas (gob_facturas es de gob_finanzas: probe + degradación)
      $facturas = [];
      if ($hasFin) {
          try {
              $st = $pdo->prepare("SELECT f.*, pe.numero AS pedido_numero
                                     FROM gob_facturas f LEFT JOIN gob_pedidos pe ON pe.id = f.pedido_id
                                    WHERE f.direccion = 'recibida' AND f.proveedor_id = ? ORDER BY date(f.fecha) DESC, f.id DESC");
              $st->execute([$id]);
              $facturas = $st->fetchAll();
          } catch (Throwable $e) { $facturas = []; }
      } ?>
    <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
      <div class="overflow-x-auto"><table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200"><tr>
          <?= gob_th_plain('Nº factura') ?><?= gob_th_plain('Pedido') ?><?= gob_th_plain('Obra') ?><?= gob_th_plain('Fecha') ?><?= gob_th_plain('Total', 'right') ?><?= gob_th_plain('Vencimiento') ?><?= gob_th_plain('Estado') ?>
        </tr></thead>
        <tbody>
          <?php if (!$facturas) echo gob_empty(7, $hasFin ? 'Sin facturas recibidas de este proveedor.' : 'Instala Control financiero (gob_finanzas) para registrar facturas de proveedor.', 'receipt'); ?>
          <?php foreach ($facturas as $f): ?>
          <tr class="border-b border-slate-100">
            <td class="px-3 py-2 font-semibold"><?= s((string)$f['numero']) ?></td>
            <td class="px-3 py-2 text-[12px] text-secondary"><?= s((string)($f['pedido_numero'] ?: '—')) ?></td>
            <td class="px-3 py-2 text-[12px] text-secondary"><?= s(gob_obra_label((int)$f['obra_id']) ?: '—') ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s(gob_date_es($f['fecha'])) ?></td>
            <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= gob_money((float)$f['total']) ?></td>
            <td class="px-3 py-2"><?= $f['estado'] === 'pagada' ? '<span class="text-secondary text-[11px]">Pagada ' . s(gob_date_es(substr((string)$f['pagada_at'], 0, 10))) . '</span>' : gob_countdown_chip($f['vencimiento']) ?></td>
            <td class="px-3 py-2"><?= gob_badge(gobk_estados_factura(), $f['estado']) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>

  <?php else: // evaluaciones — histórico de valoraciones (gob_proveedor_evaluaciones)
      try {
          $stE = $pdo->prepare('SELECT e.*, u.name AS user_nombre FROM gob_proveedor_evaluaciones e
                                  LEFT JOIN users u ON u.id = e.user_id
                                 WHERE e.proveedor_id = ? ORDER BY e.fecha DESC, e.id DESC');
          $stE->execute([$id]); $evals = $stE->fetchAll();
      } catch (Throwable $e) {
          // Sin tabla users accesible (preview u otro esquema): repetir sin el JOIN.
          $stE = $pdo->prepare('SELECT * FROM gob_proveedor_evaluaciones WHERE proveedor_id = ? ORDER BY fecha DESC, id DESC');
          $stE->execute([$id]); $evals = $stE->fetchAll();
      }
      $avgPrecio = null;
      if ($evals) { $avgPrecio = array_sum(array_column($evals, 'precio')) / count($evals); } ?>
    <div class="flex items-center justify-between mb-3">
      <p class="text-[12.5px] text-secondary">
        <?= count($evals) ?> evaluación(es) registrada(s).
        <?php if ($avgPrecio !== null): ?>Relación calidad-precio media: <strong><?= number_format($avgPrecio, 1, ',', '.') ?> / 5</strong>.<?php endif; ?>
      </p>
      <button type="button" onclick="gobkProvEvalNew()" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> inline-flex"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva evaluación</button>
    </div>
    <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
      <div class="overflow-x-auto"><table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200"><tr>
          <?= gob_th_plain('Fecha') ?><?= gob_th_plain('Puntualidad') ?><?= gob_th_plain('Calidad') ?><?= gob_th_plain('Precio') ?><?= gob_th_plain('Comentario') ?><?= gob_th_plain('Usuario') ?>
        </tr></thead>
        <tbody>
          <?php if (!$evals) echo gob_empty(6, 'Sin evaluaciones registradas todavía.', 'star'); ?>
          <?php foreach ($evals as $e): ?>
          <tr class="border-b border-slate-100">
            <td class="px-3 py-2 text-secondary text-[12px] whitespace-nowrap"><?= s(gob_date_es(substr((string)$e['fecha'], 0, 10))) ?></td>
            <td class="px-3 py-2"><?= $stars($e['puntualidad']) ?></td>
            <td class="px-3 py-2"><?= $stars($e['calidad']) ?></td>
            <td class="px-3 py-2"><?= $stars($e['precio']) ?></td>
            <td class="px-3 py-2 text-[12.5px] text-secondary max-w-[320px]"><?= s((string)($e['comentario'] ?: '—')) ?></td>
            <td class="px-3 py-2 text-[12px] text-secondary"><?= s((string)($e['user_nombre'] ?? '') ?: ('#' . (int)($e['user_id'] ?? 0))) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>

    <!-- Modal nueva evaluación -->
    <div id="gobk-eval-modal" class="hidden fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
      <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-md w-full my-8">
        <form hx-boost="false" id="gobk-eval-form" class="p-5" onsubmit="return gobkProvEvalSubmit(event)">
          <input type="hidden" name="proveedor_id" value="<?= $id ?>">
          <div class="flex items-center justify-between mb-4">
            <h3 class="text-[15px] font-bold text-slate-900">Nueva evaluación</h3>
            <button type="button" onclick="gobkProvEvalClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
          </div>
          <div class="grid grid-cols-1 gap-3">
            <div><?= gob_label('Puntualidad (1-5)') ?><select name="puntualidad" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php for ($i = 1; $i <= 5; $i++): ?><option value="<?= $i ?>" <?= $i === 3 ? 'selected' : '' ?>><?= $i ?> ★</option><?php endfor; ?></select></div>
            <div><?= gob_label('Calidad (1-5)') ?><select name="calidad" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php for ($i = 1; $i <= 5; $i++): ?><option value="<?= $i ?>" <?= $i === 3 ? 'selected' : '' ?>><?= $i ?> ★</option><?php endfor; ?></select></div>
            <div><?= gob_label('Relación calidad-precio (1-5)') ?><select name="precio" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php for ($i = 1; $i <= 5; $i++): ?><option value="<?= $i ?>" <?= $i === 3 ? 'selected' : '' ?>><?= $i ?> ★</option><?php endfor; ?></select></div>
            <div><?= gob_label('Comentario') ?><textarea name="comentario" rows="3" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>" placeholder="Notas sobre esta evaluación (opcional)"></textarea></div>
          </div>
          <p class="text-[11px] text-secondary mt-3 flex items-center gap-1"><i data-lucide="info" class="w-3 h-3"></i>La media de puntualidad/calidad del histórico actualiza la puntuación visible en el listado de proveedores.</p>
          <div class="flex justify-end gap-2 mt-4">
            <button type="button" onclick="gobkProvEvalClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
            <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar</button>
          </div>
        </form>
      </div>
    </div>
  <?php endif; ?>
  </div>

  <datalist id="gobk-condpago-list">
    <?php foreach (gobk_condiciones_pago() as $v): ?><option value="<?= s($v['label']) ?>"><?php endforeach; ?>
  </datalist>

  <!-- Modal edición de ficha (reutiliza prov_save) -->
  <div id="gobk-provdet-modal" class="hidden fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-xl w-full my-8">
      <form hx-boost="false" id="gobk-provdet-form" class="p-5" novalidate onsubmit="return gobkProvDetSubmit(event)">
        <input type="hidden" name="id" value="<?= $id ?>">
        <div class="flex items-center justify-between mb-4">
          <h3 class="text-[15px] font-bold text-slate-900">Editar proveedor</h3>
          <button type="button" onclick="gobkProvDetClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2"><?= gob_label('Nombre comercial', true) ?><input name="nombre" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="nombre" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Razón social') ?><input name="razon_social" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('NIF') ?><input name="nif" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="nif" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Teléfono') ?><input name="telefono" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Email') ?><input name="email" type="email" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="email" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= gob_label('Condiciones de pago') ?><input name="condiciones_pago" list="gobk-condpago-list" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Puntualidad (1-5)') ?><select name="puntualidad" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php for ($i = 1; $i <= 5; $i++): ?><option value="<?= $i ?>"><?= $i ?> ★</option><?php endfor; ?></select></div>
          <div><?= gob_label('Calidad (1-5)') ?><select name="calidad" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php for ($i = 1; $i <= 5; $i++): ?><option value="<?= $i ?>"><?= $i ?> ★</option><?php endfor; ?></select></div>
          <div><?= gob_label('Estado') ?><select name="estado" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php foreach (gobk_estados_proveedor() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select></div>
        </div>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="gobkProvDetClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar</button>
        </div>
      </form>
    </div>
  </div>
</div>
<script data-fragment-script="gobk-guide-steps-proveedor-detalle">
window.gobkGuideSteps = window.gobkGuideSteps || {};
window.gobkGuideSteps.proveedor_detalle = [
  { sel: null, title: 'Ficha 360 del proveedor', text: 'Vista completa de este proveedor: contacto y valoración en la cabecera, KPIs de volumen comprado y facturado, y cinco pestañas con sus tarifas, historial de precios, pedidos, facturas y evaluaciones.' },
  { sel: '#gobk-guide-editar', title: 'Editar ficha', text: 'Modifica los datos generales del proveedor: nombre, razón social, NIF, contacto, condiciones de pago, puntualidad, calidad y estado.' },
  { sel: '#gobk-guide-contacto', title: 'Valoración y contacto', text: 'Puntualidad y calidad en estrellas (1-5): son las que usa la fórmula de sugerencia óptima del Comparador de precios.' },
  { sel: '#gobk-guide-kpis', title: 'Indicadores del proveedor', text: 'Tarifas vigentes (y cuántas como preferido), pedidos totales, volumen comprado (pedidos recibidos/facturados), total facturado y pedidos en borrador generados automáticamente al aceptar presupuestos.' },
  { sel: '#gobk-guide-tabs', title: 'Pestañas del proveedor', text: '<strong>Tarifas vigentes</strong>: precio actual por material, con variación % vs el cambio anterior.<br><strong>Historial de precios</strong>: cada cambio de precio registrado, con su variación.<br><strong>Pedidos</strong>: todos los pedidos de compra a este proveedor.<br><strong>Facturas</strong>: facturas recibidas (requiere el módulo de Control financiero).<br><strong>Evaluaciones</strong>: histórico de valoraciones de puntualidad, calidad y relación calidad-precio, cuya media actualiza la puntuación visible en el listado.' }
];
</script>
<?= gobk_guide_engine_js() ?>
<?= gob_shared_js() ?>
<script data-fragment-script="gobk-provdet">
(function () {
  if (window.__gobkProvDetInit) return; window.__gobkProvDetInit = true;
  var DET = 'router.php?view=gobk_proveedor_detalle';
  function modal() { return document.getElementById('gobk-provdet-modal'); }
  function form()  { return document.getElementById('gobk-provdet-form'); }
  window.gobkProvDetClose = function () { modal().classList.add('hidden'); };
  window.gobkProvDetEdit = function (d) {
    var f = form();
    ['id','nombre','razon_social','nif','telefono','email','condiciones_pago','puntualidad','calidad','estado'].forEach(function (k) {
      if (f.elements[k] && d[k] != null) f.elements[k].value = d[k];
    });
    f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; });
    modal().classList.remove('hidden'); if (window.lucide) lucide.createIcons();
  };
  window.gobkProvDetSubmit = function (e) {
    e.preventDefault();
    gobPost('router.php?view=gobk_proveedores&action=gobk_prov_save', new FormData(form()), function (j) {
      if (j && j.ok) {
        gobkProvDetClose();
        if (window.htmx) htmx.ajax('GET', DET + '&id=' + form().elements['id'].value, { target: '#main-content', swap: 'innerHTML' });
      } else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
        var p = form().querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
      });
    });
    return false;
  };

  // — Evaluaciones —
  function evalModal() { return document.getElementById('gobk-eval-modal'); }
  function evalForm()  { return document.getElementById('gobk-eval-form'); }
  window.gobkProvEvalNew = function () {
    var f = evalForm(); if (!f) return;
    f.reset();
    if (evalModal()) evalModal().classList.remove('hidden');
    if (window.lucide) lucide.createIcons();
  };
  window.gobkProvEvalClose = function () { if (evalModal()) evalModal().classList.add('hidden'); };
  window.gobkProvEvalSubmit = function (e) {
    e.preventDefault();
    var f = evalForm();
    gobPost(DET + '&action=gobk_prov_eval_save', new FormData(f), function (j) {
      if (j && j.ok) {
        gobkProvEvalClose();
        if (window.htmx) htmx.ajax('GET', DET + '&id=' + f.elements['proveedor_id'].value + '&tab=evaluaciones', { target: '#main-content', swap: 'innerHTML' });
      } else if (window.gobToast) {
        gobToast((j && j.msg) || 'No se pudo guardar la evaluación.', 'error');
      }
    });
    return false;
  };
})();
</script>
