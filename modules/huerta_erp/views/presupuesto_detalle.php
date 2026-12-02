<?php
/**
 * Grupo Huerta · Presupuesto — DETALLE (hue_presupuesto_detalle).
 * Cabecera (nº, cliente, estado, PEM/GG/BI/PEC), editor de capítulos y partidas
 * (añadir/editar/reordenar/eliminar vía pre_capitulo_* / pre_partida_* / pre_reordenar),
 * consolidación de precios en vivo (pre_consolidar), comparador de proveedores por
 * partida (pre_comparar → JSON → modal), simulador what-if (pre_simular → JSON),
 * historial de versiones (parent_id), desviación vs coste real si hay obra, y las
 * acciones de flujo Enviar / Aceptar / PDF / Duplicar.
 * Cada partida muestra SIEMPRE su fuente de precio con hue_badge(hue_fuentes_precio()).
 */

require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/engine.php';
hue_require('ver');

$flash = $module_action_result ?? null;
$id    = (int)($_GET['id'] ?? 0);

$pre = $id > 0 ? hue_fetch('hue_presupuestos', $id) : null;

// ── Presupuesto inexistente: estado vacío elegante (render OK igualmente) ─────
if (!$pre) {
    echo '<div data-module-root="huerta_erp">';
    echo hue_page_header('calculator', 'Presupuesto no encontrado', 'El presupuesto solicitado no existe o fue eliminado', '', 'router.php?view=hue_presupuestos', 'Volver al listado');
    echo '<div class="bg-surface rounded-xl border border-secondary/10 p-10 text-center text-secondary text-sm">'
       . '<i data-lucide="file-x" class="w-8 h-8 mx-auto mb-2 text-tertiary"></i>No hay datos para mostrar.</div>';
    echo '</div>';
    echo hue_shared_js();
    return;
}

$estados   = hue_estados_presupuesto();
$fuentes   = hue_fuentes_precio();
$clienteNombre = hue_client_name((int)$pre['client_id']);
$tot = hue_calc_totales((float)$pre['pem'], (float)$pre['gg_pct'], (float)$pre['bi_pct'], (float)$pre['indirectos_pct'], (float)$pre['margen_pct']);

// Capítulos + partidas
$stCap = $pdo->prepare('SELECT * FROM hue_presupuesto_capitulos WHERE presupuesto_id = ? ORDER BY orden, id');
$stCap->execute([$id]);
$capitulos = $stCap->fetchAll(PDO::FETCH_ASSOC);

$stPar = $pdo->prepare('SELECT * FROM hue_presupuesto_partidas WHERE presupuesto_id = ? ORDER BY orden, id');
$stPar->execute([$id]);
$partidasAll = $stPar->fetchAll(PDO::FETCH_ASSOC);
$partidasPorCap = [];
foreach ($partidasAll as $p) { $partidasPorCap[(int)$p['capitulo_id']][] = $p; }

// Historial de versiones (cadena por parent_id / mismo linaje raíz)
$raizId = (int)$pre['id'];
$cur = $pre;
while (!empty($cur['parent_id'])) { $prv = hue_fetch('hue_presupuestos', (int)$cur['parent_id']); if (!$prv) break; $raizId = (int)$prv['id']; $cur = $prv; }
$stVer = $pdo->prepare('SELECT id, numero, version, estado, pec, created_at FROM hue_presupuestos WHERE id = ? OR parent_id = ? OR id IN (SELECT id FROM hue_presupuestos WHERE parent_id = ?) ORDER BY version, id');
$stVer->execute([$raizId, $raizId, $raizId]);
$versiones = $stVer->fetchAll(PDO::FETCH_ASSOC);

// Desviación vs coste real (si el presupuesto ya tiene obra)
$desv = null; $obra = null;
if (!empty($pre['obra_id'])) {
    $obra = hue_fetch('hue_obras', (int)$pre['obra_id']);
    if ($obra) $desv = hue_desviacion_obra($pdo, $obra);
}

$detalleUrl = 'router.php?view=hue_presupuesto_detalle&id=' . $id;
$actUrl = fn(string $a) => $detalleUrl . '&action=' . $a;

$esEditable = in_array($pre['estado'], ['borrador', 'enviado'], true);
$puedeAceptar = in_array($pre['estado'], ['borrador', 'enviado'], true);
$puedeEnviar  = $pre['estado'] === 'borrador';

// Botones de cabecera
$actions = '';
$actions .= '<button type="button" hx-post="' . s($actUrl('pre_consolidar')) . '" hx-target="#main-content" hx-swap="innerHTML" hx-vals=\'{"id":' . $id . '}\' class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>Consolidar precios</button>';
if ($puedeEnviar) {
    $actions .= '<button type="button" onclick="huePreDet.enviar()" class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="send" class="w-3.5 h-3.5"></i>Enviar</button>';
}
if ($puedeAceptar) {
    $actions .= '<button type="button" onclick="huePreDet.aceptar()" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="check-circle" class="w-3.5 h-3.5"></i>Aceptar</button>';
}
$actions .= '<a href="' . s($actUrl('pre_pdf')) . '&id=' . $id . '" hx-boost="false" target="_blank" class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="file-text" class="w-3.5 h-3.5"></i>PDF</a>';
$actions .= hue_btn('router.php?view=hue_presupuesto_form&id=' . $id, 'pencil', 'Editar', 'secondary');
$actions .= '<button type="button" onclick="huePreDet.duplicar()" class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="copy" class="w-3.5 h-3.5"></i>Duplicar</button>';
?>
<div data-module-root="huerta_erp" x-data="huePreDetUI()">
  <?= hue_flash_toast($flash) ?><?= hue_saved_toast() ?>

  <?= hue_page_header('calculator',
        s($pre['numero']) . ' ' . hue_badge($estados, $pre['estado']),
        s($clienteNombre) . ' · ' . hue_type_label($pre['tipo_obra']),
        $actions, 'router.php?view=hue_presupuestos', 'Presupuestos') ?>

  <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
    <!-- Totales PEM → PEC -->
    <div class="lg:col-span-2 bg-surface rounded-xl border border-secondary/10 p-4">
      <div class="flex items-center justify-between mb-3">
        <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="calculator" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Descomposición PEM → PEC</p>
        <?= hue_type_chip($pre['tipo_obra']) ?>
      </div>
      <div class="grid grid-cols-2 md:grid-cols-3 gap-3 text-[13px]">
        <div class="rounded-lg bg-neutral/30 border border-secondary/10 p-2.5"><p class="text-[10.5px] text-secondary">PEM (ejecución material)</p><p class="text-base font-bold text-primary"><?= hue_money($tot['pem']) ?></p></div>
        <div class="rounded-lg bg-neutral/30 border border-secondary/10 p-2.5"><p class="text-[10.5px] text-secondary">Gastos generales (<?= hue_pct($pre['gg_pct'], 0) ?>)</p><p class="text-base font-bold text-primary"><?= hue_money($tot['gg']) ?></p></div>
        <div class="rounded-lg bg-neutral/30 border border-secondary/10 p-2.5"><p class="text-[10.5px] text-secondary">Beneficio industrial (<?= hue_pct($pre['bi_pct'], 0) ?>)</p><p class="text-base font-bold text-primary"><?= hue_money($tot['bi']) ?></p></div>
        <div class="rounded-lg bg-neutral/30 border border-secondary/10 p-2.5"><p class="text-[10.5px] text-secondary">Indirectos (<?= hue_pct($pre['indirectos_pct'], 0) ?>)</p><p class="text-base font-bold text-primary"><?= hue_money($tot['indirectos']) ?></p></div>
        <div class="rounded-lg bg-neutral/30 border border-secondary/10 p-2.5"><p class="text-[10.5px] text-secondary">Margen (<?= hue_pct($pre['margen_pct'], 0) ?>)</p><p class="text-base font-bold text-primary"><?= hue_money($tot['margen']) ?></p></div>
        <div class="rounded-lg bg-neutral/30 border border-secondary/10 p-2.5"><p data-ds-accent="primary" data-ds-accent-role="text" class="text-[10.5px]">PEC (por contrata)</p><p data-ds-accent="primary" data-ds-accent-role="value" class="text-base font-extrabold"><?= hue_money($tot['pec']) ?></p></div>
      </div>
      <?php if (!empty($pre['resumen_ia'])): ?>
      <div class="mt-3 flex items-start gap-2 rounded-lg bg-neutral/30 border border-secondary/10 p-2.5">
        <i data-lucide="sparkles" data-ds-accent="special" data-ds-accent-role="text" class="w-4 h-4 shrink-0 mt-0.5"></i>
        <p data-ds-accent="special" data-ds-accent-role="text" class="text-[12px] leading-snug"><?= s($pre['resumen_ia']) ?></p>
      </div>
      <?php endif; ?>
    </div>

    <!-- Ficha lateral: validez, versiones, desviación -->
    <div class="space-y-4">
      <div class="bg-surface rounded-xl border border-secondary/10 p-4 text-[12.5px]">
        <p class="text-[12px] font-semibold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="info" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Ficha</p>
        <div class="space-y-1.5">
          <div class="flex justify-between"><span class="text-secondary">Origen</span><span><?= hue_badge(hue_origenes_presupuesto(), $pre['origen']) ?></span></div>
          <div class="flex justify-between"><span class="text-secondary">Válido hasta</span><span><?= !$pre['valido_hasta'] ? '—' : (in_array($pre['estado'], ['borrador', 'enviado'], true) ? hue_countdown_chip($pre['valido_hasta']) : '<span class="text-secondary">' . s(hue_date_es($pre['valido_hasta'])) . '</span>') ?></span></div>
          <div class="flex justify-between"><span class="text-secondary">Versión</span><span class="font-semibold">v<?= (int)$pre['version'] ?></span></div>
          <div class="flex justify-between"><span class="text-secondary">Creado</span><span><?= s(hue_date_es($pre['created_at'])) ?></span></div>
        </div>
      </div>

      <?php if ($desv && $obra): ?>
      <div class="bg-surface rounded-xl border border-secondary/10 p-4 text-[12.5px]">
        <p class="text-[12px] font-semibold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="trending-up" data-ds-accent="special" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Desviación vs real</p>
        <p class="text-[11px] text-secondary mb-2"><a href="router.php?view=hue_proyecto_detalle&id=<?= (int)$obra['id'] ?>" hx-get="router.php?view=hue_proyecto_detalle&id=<?= (int)$obra['id'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" data-ds-accent="primary" data-ds-accent-role="link" class="hover:underline"><?= s($obra['numero']) ?></a></p>
        <div class="space-y-1.5">
          <div class="flex justify-between"><span class="text-secondary">Baseline (PEC)</span><span class="font-semibold"><?= hue_money($desv['baseline']) ?></span></div>
          <div class="flex justify-between"><span class="text-secondary">Coste real</span><span class="font-semibold"><?= hue_money($desv['real']) ?></span></div>
          <div class="flex justify-between"><span class="text-secondary">Desviación</span><span data-ds-accent="<?= $desv['pct'] > 0 ? 'danger' : 'success' ?>" data-ds-accent-role="value" class="font-bold"><?= ($desv['pct'] > 0 ? '+' : '') . hue_pct($desv['pct'], 1) ?></span></div>
        </div>
      </div>
      <?php endif; ?>

      <?php if (count($versiones) > 1): ?>
      <div class="bg-surface rounded-xl border border-secondary/10 p-4 text-[12.5px]">
        <p class="text-[12px] font-semibold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="history" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Historial de versiones</p>
        <div class="space-y-1">
          <?php foreach ($versiones as $v): ?>
          <a href="router.php?view=hue_presupuesto_detalle&id=<?= (int)$v['id'] ?>" hx-get="router.php?view=hue_presupuesto_detalle&id=<?= (int)$v['id'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
             <?= ui_selected_attribute((int)$v['id'] === $id, 'current') ?>
             class="<?= s(ui_selectable_classes('row')) ?> flex items-center justify-between px-2 py-1 rounded-lg">
            <span class="font-medium">v<?= (int)$v['version'] ?> · <?= s($v['numero']) ?></span>
            <span class="flex items-center gap-1.5"><?= hue_badge($estados, $v['estado']) ?><span class="text-secondary"><?= hue_money($v['pec']) ?></span></span>
          </a>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Editor de capítulos y partidas -->
  <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
    <div class="flex items-center justify-between px-4 py-2.5 border-b border-secondary/10 bg-neutral/20">
      <p class="text-[12.5px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="list-tree" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Capítulos y partidas</p>
      <?php if ($esEditable): ?>
      <button type="button" aria-haspopup="dialog" aria-controls="hue-modal-cap" @click="openCap()" class="<?= s(ui_button_classes('secondary', 'sm')) ?>"><i data-lucide="folder-plus" class="w-3.5 h-3.5"></i>Añadir capítulo</button>
      <?php endif; ?>
    </div>

    <?php if (!$capitulos): ?>
      <div class="p-8 text-center text-secondary text-sm"><i data-lucide="folder-open" class="w-7 h-7 mx-auto mb-2 text-tertiary"></i>Este presupuesto no tiene capítulos todavía.</div>
    <?php endif; ?>

    <?php foreach ($capitulos as $cap): ?>
    <?php $parts = $partidasPorCap[(int)$cap['id']] ?? []; $subtotal = 0.0; foreach ($parts as $pp) { $subtotal += (float)$pp['importe']; } ?>
    <div class="border-b border-secondary/10">
      <div class="flex items-center justify-between px-4 py-2 bg-neutral/20">
        <p class="text-[12.5px] font-bold text-primary"><span class="text-tertiary font-mono mr-1"><?= s($cap['codigo']) ?></span><?= s($cap['nombre']) ?></p>
        <div class="flex items-center gap-2">
          <span class="text-[12px] font-semibold text-secondary">Subtotal <?= hue_money($subtotal) ?></span>
          <?php if ($esEditable): ?>
          <button type="button" aria-haspopup="dialog" aria-controls="hue-modal-part" @click="openPartida(<?= (int)$cap['id'] ?>, null)" title="Añadir partida" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="plus" class="w-4 h-4"></i></button>
          <button type="button" onclick="huePreDet.capDel(<?= (int)$cap['id'] ?>,'<?= s($cap['nombre']) ?>')" title="Eliminar capítulo" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
          <?php endif; ?>
        </div>
      </div>
      <div class="overflow-x-auto"><table class="w-full text-[12.5px]">
        <thead class="text-secondary"><tr class="border-b border-secondary/10">
          <th class="px-3 py-1.5 text-left font-semibold uppercase text-[10px] tracking-wide">Descripción</th>
          <th class="px-3 py-1.5 text-right font-semibold uppercase text-[10px] tracking-wide">Cant.</th>
          <th class="px-3 py-1.5 text-left font-semibold uppercase text-[10px] tracking-wide">Ud.</th>
          <th class="px-3 py-1.5 text-right font-semibold uppercase text-[10px] tracking-wide">Material</th>
          <th class="px-3 py-1.5 text-right font-semibold uppercase text-[10px] tracking-wide">M. obra</th>
          <th class="px-3 py-1.5 text-right font-semibold uppercase text-[10px] tracking-wide">Unitario</th>
          <th class="px-3 py-1.5 text-right font-semibold uppercase text-[10px] tracking-wide">Importe</th>
          <th class="px-3 py-1.5 text-left font-semibold uppercase text-[10px] tracking-wide">Fuente</th>
          <th class="px-3 py-1.5 text-right font-semibold uppercase text-[10px] tracking-wide"></th>
        </tr></thead>
        <tbody>
          <?php if (!$parts): ?><tr><td colspan="9" class="px-3 py-3 text-center text-secondary text-[12px]">Sin partidas en este capítulo.</td></tr><?php endif; ?>
          <?php foreach ($parts as $i => $p): ?>
          <tr class="border-b border-secondary/10 hover:bg-neutral/20">
            <td class="px-3 py-1.5"><?= s($p['descripcion']) ?><?php if (!empty($p['codigo'])): ?> <span class="text-tertiary font-mono text-[11px]">(<?= s($p['codigo']) ?>)</span><?php endif; ?></td>
            <td class="px-3 py-1.5 text-right"><?= rtrim(rtrim(number_format((float)$p['cantidad'], 2, ',', '.'), '0'), ',') ?></td>
            <td class="px-3 py-1.5 text-secondary"><?= s($p['unidad']) ?></td>
            <td class="px-3 py-1.5 text-right"><?= hue_money($p['precio_material']) ?></td>
            <td class="px-3 py-1.5 text-right"><?= hue_money($p['precio_mano_obra']) ?></td>
            <td class="px-3 py-1.5 text-right font-medium"><?= hue_money($p['precio_unitario']) ?></td>
            <td class="px-3 py-1.5 text-right font-semibold"><?= hue_money($p['importe']) ?></td>
            <td class="px-3 py-1.5"><?= hue_badge($fuentes, $p['fuente_precio']) ?></td>
            <td class="px-3 py-1.5 text-right whitespace-nowrap">
              <button type="button" aria-haspopup="dialog" aria-controls="hue-modal-compare" onclick='huePreDet.comparar(<?= (int)$p['id'] ?>)' title="Comparar proveedores" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="scale" class="w-3.5 h-3.5"></i></button>
              <button type="button" aria-haspopup="dialog" aria-controls="hue-modal-sim" onclick='huePreDet.simular(<?= json_encode(['id'=>(int)$p['id'],'descripcion'=>$p['descripcion'],'cantidad'=>(float)$p['cantidad'],'material'=>(float)$p['precio_material'],'mo'=>(float)$p['precio_mano_obra']], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' title="Simulador what-if" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="flask-conical" class="w-3.5 h-3.5"></i></button>
              <?php if ($esEditable): ?>
              <button type="button" onclick="huePreDet.reordenar(<?= (int)$p['id'] ?>,'up')" <?= $i === 0 ? 'disabled' : '' ?> title="Subir" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?> disabled:opacity-30"><i data-lucide="chevron-up" class="w-3.5 h-3.5"></i></button>
              <button type="button" onclick="huePreDet.reordenar(<?= (int)$p['id'] ?>,'down')" <?= $i === count($parts) - 1 ? 'disabled' : '' ?> title="Bajar" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?> disabled:opacity-30"><i data-lucide="chevron-down" class="w-3.5 h-3.5"></i></button>
              <button type="button" onclick='huePreDet.openPartidaEdit(<?= json_encode($p, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' title="Editar" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
              <button type="button" onclick="huePreDet.partidaDel(<?= (int)$p['id'] ?>)" title="Eliminar" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>
    <?php endforeach; ?>

    <div class="flex items-center justify-between px-4 py-2.5 bg-neutral/30 border-t border-secondary/10">
      <span class="text-[12.5px] font-semibold text-secondary">Presupuesto de ejecución material (PEM)</span>
      <span data-ds-accent="primary" data-ds-accent-role="value" class="text-[14px] font-extrabold"><?= hue_money($tot['pem']) ?></span>
    </div>
  </div>

  <!-- ══ Modales ══════════════════════════════════════════════════════════ -->

  <!-- CorePines conserva portal, foco, teclado y lifecycle HTMX de los cuatro overlays. -->
  <div id="hue-modal-cap" x-data="{}" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="hue-modal-cap-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header"><div><h3 id="hue-modal-cap-title" class="core-pines-modal__title">Nuevo capítulo</h3></div><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar nuevo capítulo">×</button></header>
      <form hx-post="<?= s($actUrl('pre_capitulo_save')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form">
        <input type="hidden" name="presupuesto_id" value="<?= $id ?>">
        <div class="core-pines-modal__body grid grid-cols-3 gap-3 p-5">
          <div><?= hue_label('Código') ?><input name="codigo" class="<?= hue_input_cls([], 'x') ?>"></div>
          <div class="col-span-2"><?= hue_label('Nombre', true) ?><input name="nombre" required class="<?= hue_input_cls([], 'x') ?>"></div>
        </div>
        <footer class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button><button type="submit" class="core-pines-modal__primary-action <?= s(ui_button_classes('primary', 'sm')) ?>">Añadir</button></footer>
      </form>
    </section></div>
  </div>

  <div id="hue-modal-part" x-data="{}" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="hue-modal-part-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header"><div><h3 id="hue-modal-part-title" class="core-pines-modal__title" x-text="part.id ? 'Editar partida' : 'Nueva partida'"></h3></div><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar partida">×</button></header>
      <form hx-post="<?= s($actUrl('pre_partida_save')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form">
        <input type="hidden" name="id" :value="part.id">
        <input type="hidden" name="presupuesto_id" value="<?= $id ?>">
        <input type="hidden" name="capitulo_id" :value="part.capitulo_id">
        <div class="core-pines-modal__body grid grid-cols-6 gap-3 p-5">
          <div class="col-span-2"><?= hue_label('Código') ?><input name="codigo" x-model="part.codigo" class="<?= hue_input_cls([], 'x') ?>"></div>
          <div class="col-span-4"><?= hue_label('Descripción', true) ?><input name="descripcion" x-model="part.descripcion" required class="<?= hue_input_cls([], 'x') ?>"></div>
          <div><?= hue_label('Cantidad') ?><input name="cantidad" x-model="part.cantidad" class="<?= hue_input_cls([], 'x') ?>"></div>
          <div><?= hue_label('Unidad') ?>
            <select name="unidad" x-model="part.unidad" class="<?= hue_input_cls([], 'x', 'select') ?>">
              <?php foreach (hue_unidades() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div><?= hue_label('Precio material €') ?><input name="precio_material" x-model="part.precio_material" class="<?= hue_input_cls([], 'x') ?>"></div>
          <div><?= hue_label('Precio m. obra €') ?><input name="precio_mano_obra" x-model="part.precio_mano_obra" class="<?= hue_input_cls([], 'x') ?>"></div>
          <div><?= hue_label('Horas MO / ud') ?><input name="horas_mo" x-model="part.horas_mo" class="<?= hue_input_cls([], 'x') ?>"></div>
          <div><?= hue_label('Categoría MO') ?><input name="categoria_mo" x-model="part.categoria_mo" placeholder="peon, oficial_1a…" class="<?= hue_input_cls([], 'x') ?>"></div>
          <p class="col-span-full text-[11px] text-secondary">El precio unitario y el importe se recalculan al guardar (cantidad × (material + mano de obra)).</p>
        </div>
        <footer class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button><button type="submit" class="core-pines-modal__primary-action <?= s(ui_button_classes('primary', 'sm')) ?>">Guardar partida</button></footer>
      </form>
    </section></div>
  </div>

  <div id="hue-modal-compare" x-data="{}" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="hue-modal-compare-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header"><div><h3 id="hue-modal-compare-title" class="core-pines-modal__title flex items-center gap-1.5"><i data-lucide="scale" data-ds-accent="special" data-ds-accent-role="text" class="w-4 h-4"></i>Comparar proveedores</h3><p class="core-pines-modal__description" x-text="cmp.desc"></p></div><button id="hue-modal-compare-close" type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar comparador">×</button></header>
      <div class="core-pines-modal__body space-y-2 p-5">
        <template x-if="cmp.loading"><p class="text-sm text-secondary py-4 text-center">Cargando tarifas…</p></template>
        <template x-if="!cmp.loading && cmp.rows.length === 0"><p class="text-sm text-secondary py-4 text-center">No hay tarifas de proveedor para este material. El precio proviene de <span x-text="cmp.fuente"></span>.</p></template>
        <div class="space-y-1.5" x-show="!cmp.loading && cmp.rows.length">
          <template x-for="row in cmp.rows" :key="row.proveedor_id">
            <div class="flex items-center justify-between gap-3 px-3 py-2 rounded-lg border border-secondary/10 bg-neutral/20">
              <div><p class="text-[12.5px] font-semibold text-primary" x-text="row.proveedor"></p><p class="text-[10.5px] text-secondary">Calidad <span x-text="row.calidad"></span>/5 · Puntualidad <span x-text="row.puntualidad"></span>/5</p></div>
              <div class="text-right"><p class="text-[13px] font-bold text-primary" x-text="row.precio_fmt"></p><span x-show="row.preferido" data-ds-component="badge" data-ds-accent="success" data-ds-accent-role="badge" class="text-[10px] font-semibold">Preferido</span></div>
            </div>
          </template>
        </div>
      </div>
      <footer class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?= s(ui_button_classes('secondary', 'sm')) ?>">Cerrar</button></footer>
    </section></div>
  </div>

  <div id="hue-modal-sim" x-data="{}" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="hue-modal-sim-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header"><div><h3 id="hue-modal-sim-title" class="core-pines-modal__title flex items-center gap-1.5"><i data-lucide="flask-conical" data-ds-accent="special" data-ds-accent-role="text" class="w-4 h-4"></i>Simulador what-if</h3><p class="core-pines-modal__description" x-text="sim.desc"></p></div><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar simulador">×</button></header>
      <div class="core-pines-modal__body space-y-3 p-5">
        <div class="grid grid-cols-2 gap-3">
          <div><?= hue_label('Cantidad') ?><input id="hue-pre-sim-cantidad" type="number" step="any" x-model="sim.cantidad" @input="runSim()" class="<?= hue_input_cls([], 'x') ?>"></div>
          <div><?= hue_label('Margen extra %') ?><input type="number" step="any" x-model="sim.margen" @input="runSim()" class="<?= hue_input_cls([], 'x') ?>"></div>
        </div>
        <div class="rounded-lg bg-neutral/30 border border-secondary/10 p-3">
          <div class="flex justify-between text-[12.5px]"><span class="text-secondary">Importe partida simulado</span><span data-ds-accent="special" data-ds-accent-role="value" class="font-bold" x-text="sim.res.importe_fmt || '—'"></span></div>
          <div class="flex justify-between text-[12.5px] mt-1"><span class="text-secondary">PEC estimado del presupuesto</span><span data-ds-accent="special" data-ds-accent-role="value" class="font-extrabold" x-text="sim.res.pec_fmt || '—'"></span></div>
        </div>
        <p class="text-[11px] text-tertiary">Simulación en vivo · no modifica el presupuesto guardado.</p>
      </div>
      <footer class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?= s(ui_button_classes('secondary', 'sm')) ?>">Cerrar</button></footer>
    </section></div>
  </div>
</div>
<?= hue_shared_js() ?>
<script data-fragment-script="hue-presupuesto-detalle">
(function () {
  if (window.__goPreDetInit) return; window.__goPreDetInit = true;
  var DET = 'router.php?view=hue_presupuesto_detalle&id=<?= $id ?>';

  window.huePreDetUI = function () {
    return {
      part: { id: '', capitulo_id: '', codigo: '', descripcion: '', cantidad: 1, unidad: 'ud', precio_material: 0, precio_mano_obra: 0, horas_mo: 0, categoria_mo: '' },
      cmp: { desc: '', loading: true, rows: [], fuente: '' },
      sim: { partida_id: '', desc: '', cantidad: 1, margen: 0, res: {} },
      openCap: function () { window.CorePines.openModal('hue-modal-cap', { initialFocus: '[name="codigo"]' }); },
      openPartida: function (capId) {
        this.part = { id: '', capitulo_id: capId, codigo: '', descripcion: '', cantidad: 1, unidad: 'ud', precio_material: 0, precio_mano_obra: 0, horas_mo: 0, categoria_mo: '' };
        window.CorePines.openModal('hue-modal-part', { initialFocus: '[name="descripcion"]' });
      },
      openPartidaEdit: function (p) {
        this.part = { id: p.id, capitulo_id: p.capitulo_id, codigo: p.codigo || '', descripcion: p.descripcion || '', cantidad: p.cantidad, unidad: p.unidad || 'ud', precio_material: p.precio_material, precio_mano_obra: p.precio_mano_obra, horas_mo: p.horas_mo || 0, categoria_mo: p.categoria_mo || '' };
        window.CorePines.openModal('hue-modal-part', { initialFocus: '[name="descripcion"]' });
      },
      doCompare: function (partidaId) {
        var self = this; this.cmp = { desc: '', loading: true, rows: [], fuente: '' };
        window.CorePines.openModal('hue-modal-compare', { initialFocus: '#hue-modal-compare-close' });
        fetch(DET + '&action=pre_comparar&ajax=1&partida_id=' + partidaId, { headers: { 'Accept': 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (j) { self.cmp = { desc: j.descripcion || '', loading: false, rows: j.rows || [], fuente: j.fuente || 'manual' }; })
          .catch(function () { self.cmp.loading = false; hueToast('No se pudo cargar el comparador.', 'error'); });
      },
      doSim: function (p) {
        this.sim = { partida_id: p.id, desc: p.descripcion, cantidad: p.cantidad, margen: 0, res: {} };
        window.CorePines.openModal('hue-modal-sim', { initialFocus: '#hue-pre-sim-cantidad' }); this.runSim();
      },
      runSim: function () {
        var self = this;
        huePost(DET + '&action=pre_simular', { partida_id: this.sim.partida_id, cantidad: this.sim.cantidad, margen: this.sim.margen }, function (j) {
          if (j) self.sim.res = j;
        });
      }
    };
  };

  function alpineRoot() { var el = document.querySelector('[data-module-root] [x-data], [data-module-root][x-data]'); return el; }
  function alpineData() { var el = document.querySelector('[data-module-root]'); return (el && window.Alpine) ? Alpine.$data(el) : null; }

  window.huePreDet = {
    _reload: function () { if (window.htmx) htmx.ajax('GET', DET, { target: '#main-content', swap: 'innerHTML' }); },
    comparar: function (id) { var d = alpineData(); if (d) d.doCompare(id); },
    simular: function (p) { var d = alpineData(); if (d) d.doSim(p); },
    reordenar: function (id, dir) {
      huePost(DET + '&action=pre_reordenar', { partida_id: id, dir: dir }, function (j) { if (j && j.ok !== false) huePreDet._reload(); });
    },
    partidaDel: function (id) {
      hueConfirm('Eliminar esta partida del presupuesto.', function () {
        huePost(DET + '&action=pre_partida_delete', { id: id }, function (j) { if (j && j.ok !== false) huePreDet._reload(); });
      }, { title: 'Eliminar partida', okLabel: 'Eliminar' });
    },
    capDel: function (id, nombre) {
      hueConfirm('Eliminar el capítulo <strong>' + nombre + '</strong> y todas sus partidas.', function () {
        huePost(DET + '&action=pre_capitulo_delete', { id: id }, function (j) { if (j && j.ok !== false) huePreDet._reload(); });
      }, { title: 'Eliminar capítulo', okLabel: 'Eliminar' });
    },
    enviar: function () {
      hueConfirm('Marcar este presupuesto como enviado al cliente.', function () {
        huePost(DET + '&action=pre_enviar', { id: <?= $id ?> }, function (j) { if (j && j.ok !== false) huePreDet._reload(); });
      }, { danger: false, title: 'Enviar presupuesto', okLabel: 'Enviar' });
    },
    duplicar: function () {
      hueConfirm('Crear una copia en borrador como nueva versión.', function () {
        huePost(DET + '&action=pre_duplicar', { id: <?= $id ?> }, function (j) {
          if (j && j.ok !== false && j.id) htmx.ajax('GET', 'router.php?view=hue_presupuesto_detalle&id=' + j.id, { target: '#main-content', swap: 'innerHTML' });
        });
      }, { danger: false, title: 'Duplicar presupuesto', okLabel: 'Duplicar' });
    },
    aceptar: function () {
      hueConfirm('Al aceptar se creará la <strong>obra</strong>, su baseline financiero y los <strong>pedidos borrador</strong> a proveedores. ¿Continuar?', function () {
        htmx.ajax('POST', DET + '&action=pre_aceptar', { values: { id: <?= $id ?> }, source: document.querySelector('[data-module-root]') });
      }, { danger: false, title: 'Aceptar presupuesto', okLabel: 'Sí, aceptar' });
    }
  };
})();
</script>
