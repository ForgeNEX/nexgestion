<?php
/**
 * NEX Obras · gob_presupuestos · Presupuesto — DETALLE (gobp_presupuesto_detalle).
 * Cabecera (nº, cliente, estado, PEM/GG/BI/PEC), editor de capítulos y partidas
 * (añadir/editar/reordenar/eliminar vía pre_capitulo_* / pre_partida_* / gobp_pre_reordenar),
 * consolidación de precios en vivo (gobp_pre_consolidar), comparador de proveedores por
 * partida (gobp_pre_comparar → JSON → modal), simulador what-if (gobp_pre_simular → JSON),
 * historial de versiones (parent_id), desviación vs coste real si hay obra, y las
 * acciones de flujo Enviar / Aceptar / PDF / Duplicar.
 * Cada partida muestra SIEMPRE su fuente de precio con gob_badge(gobp_fuentes_precio()).
 */

require_once __DIR__ . '/../lib.php';
gob_require('ver');

$flash = $module_action_result ?? null;
$id    = (int)($_GET['id'] ?? 0);

$pre = $id > 0 ? gob_fetch('gob_presupuestos', $id) : null;

// ── Presupuesto inexistente: estado vacío elegante (render OK igualmente) ─────
if (!$pre) {
    echo '<div data-module-root="gob_presupuestos">';
    echo gob_page_header('calculator', 'Presupuesto no encontrado', 'El presupuesto solicitado no existe o fue eliminado', '', 'router.php?view=gobp_presupuestos', 'Volver al listado');
    echo '<div class="bg-surface rounded-xl border border-slate-200 p-10 text-center text-secondary text-sm">'
       . '<i data-lucide="file-x" class="w-8 h-8 mx-auto mb-2 text-slate-300"></i>No hay datos para mostrar.</div>';
    echo '</div>';
    echo gob_shared_js();
    return;
}

$estados   = gobp_estados_presupuesto();
$fuentes   = gobp_fuentes_precio();
$clienteNombre = gob_client_name((int)$pre['client_id']);
$tot = gobp_calc_totales((float)$pre['pem'], (float)$pre['gg_pct'], (float)$pre['bi_pct'], (float)$pre['indirectos_pct'], (float)$pre['margen_pct']);

// Capítulos + partidas
$stCap = $pdo->prepare('SELECT * FROM gob_presupuesto_capitulos WHERE presupuesto_id = ? ORDER BY orden, id');
$stCap->execute([$id]);
$capitulos = $stCap->fetchAll(PDO::FETCH_ASSOC);

$stPar = $pdo->prepare('SELECT * FROM gob_presupuesto_partidas WHERE presupuesto_id = ? ORDER BY orden, id');
$stPar->execute([$id]);
$partidasAll = $stPar->fetchAll(PDO::FETCH_ASSOC);
$partidasPorCap = [];
foreach ($partidasAll as $p) { $partidasPorCap[(int)$p['capitulo_id']][] = $p; }

// Historial de versiones del linaje (cadena por parent_id) con PEM/PEC y el
// salto respecto de la versión anterior — misma fuente que el PDF comparativo.
$versiones = gobp_versiones_linaje($pdo, $id);
$pecMaxVer = 0.0;
foreach ($versiones as $v) { $pecMaxVer = max($pecMaxVer, (float)$v['pec']); }

// Desviación vs coste real (si el presupuesto ya tiene obra)
$desv = null; $obra = null;
if (!empty($pre['obra_id']) && gob_table_exists($pdo, 'gob_obras') && is_file(__DIR__ . '/../../gob_obras/lib.php')) {
    require_once __DIR__ . '/../../gob_obras/lib.php'; // motor de desviación del módulo Obras (probe)
    $obra = gob_fetch('gob_obras', (int)$pre['obra_id']);
    if ($obra) $desv = gobo_desviacion_obra($pdo, $obra);
}

$detalleUrl = 'router.php?view=gobp_presupuesto_detalle&id=' . $id;
$actUrl = fn(string $a) => $detalleUrl . '&action=' . $a;
$fieldLabel = static function (string $text, string $for, bool $required = false): string {
    return '<label for="' . s($for) . '" class="' . s(ui_field_label_classes('sm')) . '">' . s($text)
        . ($required ? ' <span aria-hidden="true" class="text-red-500">*</span>' : '') . '</label>';
};

$esEditable = in_array($pre['estado'], ['borrador', 'pendiente_aprobacion', 'enviado'], true);
$puedeAceptar = in_array($pre['estado'], ['borrador', 'enviado'], true);
$flujoAprobacion = gobp_flujo_aprobacion_activo();
$puedeEnviar  = $pre['estado'] === 'borrador';
$puedeAprobar = $pre['estado'] === 'pendiente_aprobacion';
$labelEnviar  = ($flujoAprobacion && $puedeEnviar) ? 'Solicitar aprobación' : 'Enviar';
$iconEnviar   = ($flujoAprobacion && $puedeEnviar) ? 'shield-check' : 'send';

// Botones de cabecera
$actions = '';
$actions .= '<button type="button" id="gobp-guide-consolidar" hx-post="' . s($actUrl('gobp_pre_consolidar')) . '" hx-target="#main-content" hx-swap="innerHTML" hx-vals=\'{"id":' . $id . '}\' class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>Consolidar precios</button>';
$actions .= '<button type="button" id="gobp-guide-desviaciones" onclick="goPreDet.verificarDesviaciones()" class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="alert-triangle" class="w-3.5 h-3.5"></i>Verificar desviaciones</button>';
if ($puedeAprobar) {
    $actions .= '<button type="button" id="gobp-guide-flujo" onclick="goPreDet.aprobar()" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="shield-check" class="w-3.5 h-3.5"></i>Aprobar</button>';
} elseif ($puedeEnviar) {
    $actions .= '<button type="button" id="gobp-guide-flujo" onclick="goPreDet.openEnviarPreview()" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="' . $iconEnviar . '" class="w-3.5 h-3.5"></i>' . s($labelEnviar) . '</button>';
}
if ($puedeAceptar) {
    $actions .= '<button type="button" id="gobp-guide-aceptar" onclick="goPreDet.aceptar()" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="check-circle" class="w-3.5 h-3.5"></i>Aceptar</button>';
}
$actions .= '<a href="' . s($actUrl('gobp_pre_pdf_det')) . '&id=' . $id . '" hx-boost="false" target="_blank" class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="file-text" class="w-3.5 h-3.5"></i>PDF</a>';
$actions .= gob_btn('router.php?view=gobp_presupuesto_form&id=' . $id, 'pencil', 'Editar', 'secondary');
$actions .= '<button type="button" onclick="goPreDet.duplicar()" class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="copy" class="w-3.5 h-3.5"></i>Duplicar</button>';
if (count($versiones) > 1) {
    $actions .= '<button type="button" id="gobp-guide-comparar" onclick="goPreDet.openComparar()" class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="columns-2" class="w-3.5 h-3.5"></i>Comparar versiones</button>';
}
// PDF de la comparativa (versiones + presupuestos similares) con la marca de empresa
$actions .= '<a href="' . s($actUrl('gobp_pre_comparativa_pdf')) . '&id=' . $id . '" hx-boost="false" target="_blank" class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="git-compare" class="w-3.5 h-3.5"></i>PDF comparativa</a>';
$actions .= gobp_guide_button('detalle');
?>
<div data-module-root="gob_presupuestos" x-ignore x-data="goPreDetUI()">
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>

  <?= gob_page_header('calculator',
        s($pre['numero']) . ' ' . gob_badge($estados, $pre['estado']),
        s($clienteNombre) . ' · ' . gob_type_label($pre['tipo_obra']),
        $actions, 'router.php?view=gobp_presupuestos', 'Presupuestos') ?>

  <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
    <!-- Totales PEM → PEC -->
    <div id="gobp-guide-totales" class="lg:col-span-2 bg-surface rounded-xl border border-slate-200 p-4">
      <div class="flex items-center justify-between mb-3">
        <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="calculator" class="w-3.5 h-3.5 text-indigo-500"></i>Descomposición PEM → PEC</p>
        <?= gob_type_chip($pre['tipo_obra']) ?>
      </div>
      <div class="grid grid-cols-2 md:grid-cols-3 gap-3 text-[13px]">
        <div class="rounded-lg bg-slate-50 border border-slate-200 p-2.5"><p class="text-[10.5px] text-secondary">PEM (ejecución material)</p><p class="text-base font-bold text-slate-800"><?= gob_money($tot['pem']) ?></p></div>
        <div class="rounded-lg bg-slate-50 border border-slate-200 p-2.5"><p class="text-[10.5px] text-secondary">Gastos generales (<?= gob_pct($pre['gg_pct'], 0) ?>)</p><p class="text-base font-bold text-slate-800"><?= gob_money($tot['gg']) ?></p></div>
        <div class="rounded-lg bg-slate-50 border border-slate-200 p-2.5"><p class="text-[10.5px] text-secondary">Beneficio industrial (<?= gob_pct($pre['bi_pct'], 0) ?>)</p><p class="text-base font-bold text-slate-800"><?= gob_money($tot['bi']) ?></p></div>
        <div class="rounded-lg bg-slate-50 border border-slate-200 p-2.5"><p class="text-[10.5px] text-secondary">Indirectos (<?= gob_pct($pre['indirectos_pct'], 0) ?>)</p><p class="text-base font-bold text-slate-800"><?= gob_money($tot['indirectos']) ?></p></div>
        <div class="rounded-lg bg-slate-50 border border-slate-200 p-2.5"><p class="text-[10.5px] text-secondary">Margen (<?= gob_pct($pre['margen_pct'], 0) ?>)</p><p class="text-base font-bold text-slate-800"><?= gob_money($tot['margen']) ?></p></div>
        <div class="rounded-lg bg-indigo-50 border border-indigo-200 p-2.5"><p class="text-[10.5px] text-indigo-600">PEC (por contrata)</p><p class="text-base font-extrabold text-indigo-700"><?= gob_money($tot['pec']) ?></p></div>
      </div>
      <?php if (!empty($pre['resumen_ia'])): ?>
      <div class="mt-3 flex items-start gap-2 rounded-lg bg-violet-50 border border-violet-100 p-2.5">
        <i data-lucide="sparkles" class="w-4 h-4 text-violet-500 shrink-0 mt-0.5"></i>
        <p class="text-[12px] text-violet-800 leading-snug"><?= s($pre['resumen_ia']) ?></p>
      </div>
      <?php endif; ?>
    </div>

    <!-- Ficha lateral: validez, versiones, desviación -->
    <div class="space-y-4">
      <div class="bg-surface rounded-xl border border-slate-200 p-4 text-[12.5px]">
        <p class="text-[12px] font-semibold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="info" class="w-3.5 h-3.5 text-indigo-500"></i>Ficha</p>
        <div class="space-y-1.5">
          <div class="flex justify-between"><span class="text-secondary">Origen</span><span><?= gob_badge(gobp_origenes_presupuesto(), $pre['origen']) ?></span></div>
          <div class="flex justify-between"><span class="text-secondary">Válido hasta</span><span><?= $pre['valido_hasta'] ? gob_countdown_chip($pre['valido_hasta']) : '—' ?></span></div>
          <div class="flex justify-between"><span class="text-secondary">Versión</span><span class="font-semibold">v<?= (int)$pre['version'] ?></span></div>
          <div class="flex justify-between"><span class="text-secondary">Creado</span><span><?= s(gob_date_es($pre['created_at'])) ?></span></div>
        </div>
      </div>

      <?php if ($desv && $obra): ?>
      <div id="gobp-guide-desviacion-real" class="bg-surface rounded-xl border border-slate-200 p-4 text-[12.5px]">
        <p class="text-[12px] font-semibold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="trending-up" class="w-3.5 h-3.5 text-rose-500"></i>Desviación vs real</p>
        <p class="text-[11px] text-secondary mb-2"><a href="router.php?view=gobo_proyecto_detalle&id=<?= (int)$obra['id'] ?>" hx-get="router.php?view=gobo_proyecto_detalle&id=<?= (int)$obra['id'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-indigo-600 hover:underline"><?= s($obra['numero']) ?></a></p>
        <div class="space-y-1.5">
          <div class="flex justify-between"><span class="text-secondary">Baseline (PEC)</span><span class="font-semibold"><?= gob_money($desv['baseline']) ?></span></div>
          <div class="flex justify-between"><span class="text-secondary">Coste real</span><span class="font-semibold"><?= gob_money($desv['real']) ?></span></div>
          <div class="flex justify-between"><span class="text-secondary">Desviación</span><span class="font-bold <?= $desv['pct'] > 0 ? 'text-rose-600' : 'text-emerald-600' ?>"><?= ($desv['pct'] > 0 ? '+' : '') . gob_pct($desv['pct'], 1) ?></span></div>
        </div>
      </div>
      <?php endif; ?>

      <?php if (count($versiones) > 1): ?>
      <div class="bg-surface rounded-xl border border-slate-200 p-4 text-[12.5px]">
        <p class="text-[12px] font-semibold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="history" class="w-3.5 h-3.5 text-indigo-500"></i>Versiones (<?= count($versiones) ?>)</p>
        <div class="space-y-1">
          <?php foreach ($versiones as $v): ?>
          <a href="router.php?view=gobp_presupuesto_detalle&id=<?= (int)$v['id'] ?>" hx-get="router.php?view=gobp_presupuesto_detalle&id=<?= (int)$v['id'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
             aria-current="<?= (int)$v['id'] === $id ? 'page' : 'false' ?>" class="<?= s(ui_selectable_classes('row')) ?> flex items-center justify-between rounded-lg px-2 py-1">
            <span class="font-medium">v<?= (int)$v['version'] ?> · <?= s($v['numero']) ?></span>
            <span class="flex items-center gap-1.5"><?= gob_badge($estados, $v['estado']) ?><span class="text-secondary"><?= gob_money($v['pec']) ?></span></span>
          </a>
          <?php endforeach; ?>
        </div>
        <p class="text-[10.5px] text-slate-400 mt-2">La evolución completa (PEM/PEC y salto entre versiones) está más abajo.</p>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <?php if (count($versiones) > 1): ?>
  <!-- ══ Evolución visual del histórico de versiones ═══════════════════════
       Antes el histórico era una simple lista de texto: ahora es una línea
       temporal con la barra de PEC de cada versión y una tabla comparativa
       con PEM/PEC y el salto (€ y %) respecto de la versión anterior. -->
  <div id="gobp-guide-evolucion" class="bg-surface rounded-xl border border-slate-200 overflow-hidden mb-4">
    <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5 border-b border-slate-200 bg-slate-50/60">
      <p class="text-[12.5px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="git-branch" class="w-3.5 h-3.5 text-indigo-500"></i>Evolución del presupuesto · <?= count($versiones) ?> versiones</p>
      <div class="flex items-center gap-1.5">
        <button type="button" onclick="goPreDet.openComparar()" class="<?= s(ui_button_classes('secondary', 'sm')) ?>"><i data-lucide="columns-2" class="w-3.5 h-3.5"></i>Comparar dos versiones</button>
        <a href="<?= s($actUrl('gobp_pre_comparativa_pdf')) ?>&id=<?= $id ?>" hx-boost="false" target="_blank" class="<?= s(ui_button_classes('secondary', 'sm')) ?>"><i data-lucide="file-text" class="w-3.5 h-3.5"></i>PDF de la comparativa</a>
      </div>
    </div>

    <!-- Línea temporal -->
    <div class="px-4 pt-4 pb-2 overflow-x-auto">
      <div class="flex items-end gap-3 min-w-max">
        <?php foreach ($versiones as $vi => $v): ?>
        <?php
          $alt = $pecMaxVer > 0 ? max(8, (int)round((float)$v['pec'] / $pecMaxVer * 76)) : 8;
          $esta = (int)$v['id'] === $id;
          $d = $v['delta_pec'];
        ?>
        <?php if ($vi > 0): ?>
          <div class="flex flex-col items-center pb-6 shrink-0">
            <span class="text-[10.5px] font-semibold whitespace-nowrap <?= $d > 0 ? 'text-rose-600' : ($d < 0 ? 'text-emerald-600' : 'text-slate-400') ?>">
              <?= $d === null ? '' : (($d > 0 ? '+' : '') . gob_money($d)) ?>
            </span>
            <i data-lucide="arrow-right" class="w-4 h-4 text-slate-300"></i>
            <span class="text-[10px] <?= $d > 0 ? 'text-rose-500' : ($d < 0 ? 'text-emerald-500' : 'text-slate-400') ?>">
              <?= $v['delta_pec_pct'] === null ? '' : (($v['delta_pec_pct'] > 0 ? '+' : '') . gob_pct($v['delta_pec_pct'], 1)) ?>
            </span>
          </div>
        <?php endif; ?>
        <a href="router.php?view=gobp_presupuesto_detalle&id=<?= (int)$v['id'] ?>"
           hx-get="router.php?view=gobp_presupuesto_detalle&id=<?= (int)$v['id'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           title="<?= s($v['numero']) ?> · PEC <?= gob_money($v['pec']) ?>"
           aria-current="<?= $esta ? 'page' : 'false' ?>" class="<?= s(ui_selectable_classes('card')) ?> flex w-24 shrink-0 flex-col items-center gap-1 rounded-lg border px-1 py-1">
          <span class="text-[10.5px] font-semibold text-slate-500 whitespace-nowrap"><?= gob_money($v['pec']) ?></span>
          <span class="w-10 rounded-t <?= $esta ? 'bg-indigo-500' : 'bg-slate-300' ?>" style="height:<?= $alt ?>px"></span>
          <span class="text-[11.5px] font-bold <?= $esta ? 'text-indigo-700' : 'text-slate-600' ?>">v<?= (int)$v['version'] ?></span>
          <span class="text-[10px] text-slate-400 whitespace-nowrap"><?= s(gob_date_es($v['created_at'])) ?></span>
        </a>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Tabla comparativa PEM/PEC por versión -->
    <div class="overflow-x-auto"><table class="w-full text-[12.5px]">
      <thead class="bg-slate-50 border-y border-slate-200 text-secondary"><tr>
        <?= gob_th_plain('Versión') ?>
        <?= gob_th_plain('Número') ?>
        <?= gob_th_plain('Fecha') ?>
        <?= gob_th_plain('Estado') ?>
        <?= gob_th_plain('PEM', 'right') ?>
        <?= gob_th_plain('PEC', 'right') ?>
        <?= gob_th_plain('Salto PEC', 'right') ?>
      </tr></thead>
      <tbody>
        <?php foreach ($versiones as $v): $esta = (int)$v['id'] === $id; $d = $v['delta_pec']; ?>
        <tr class="border-b border-slate-100 <?= $esta ? 'bg-indigo-50/50' : 'hover:bg-slate-50' ?>">
          <td class="px-3 py-1.5 font-semibold">v<?= (int)$v['version'] ?><?= $esta ? ' <span class="text-[10px] text-indigo-500 font-normal">(actual)</span>' : '' ?></td>
          <td class="px-3 py-1.5">
            <a href="router.php?view=gobp_presupuesto_detalle&id=<?= (int)$v['id'] ?>" hx-get="router.php?view=gobp_presupuesto_detalle&id=<?= (int)$v['id'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-indigo-600 hover:underline"><?= s($v['numero']) ?></a>
          </td>
          <td class="px-3 py-1.5 text-secondary whitespace-nowrap"><?= s(gob_date_es($v['created_at'])) ?></td>
          <td class="px-3 py-1.5"><?= gob_badge($estados, $v['estado']) ?></td>
          <td class="px-3 py-1.5 text-right"><?= gob_money($v['pem']) ?></td>
          <td class="px-3 py-1.5 text-right font-semibold"><?= gob_money($v['pec']) ?></td>
          <td class="px-3 py-1.5 text-right whitespace-nowrap <?= $d > 0 ? 'text-rose-600' : ($d < 0 ? 'text-emerald-600' : 'text-secondary') ?>">
            <?= $d === null ? '—' : (($d > 0 ? '+' : '') . gob_money($d) . ' <span class="text-[10.5px]">(' . ($v['delta_pec_pct'] === null ? '—' : (($v['delta_pec_pct'] > 0 ? '+' : '') . gob_pct($v['delta_pec_pct'], 1))) . ')</span>') ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
  <?php endif; ?>

  <!-- Editor de capítulos y partidas -->
  <div id="gobp-guide-editor" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="flex items-center justify-between px-4 py-2.5 border-b border-slate-200 bg-slate-50/60">
      <p class="text-[12.5px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="list-tree" class="w-3.5 h-3.5 text-indigo-500"></i>Capítulos y partidas</p>
      <?php if ($esEditable): ?>
      <button type="button" @click="openCap()" class="<?= s(ui_button_classes('secondary', 'sm')) ?>"><i data-lucide="folder-plus" class="w-3.5 h-3.5"></i>Añadir capítulo</button>
      <?php endif; ?>
    </div>

    <?php if (!$capitulos): ?>
      <div class="p-8 text-center text-secondary text-sm"><i data-lucide="folder-open" class="w-7 h-7 mx-auto mb-2 text-slate-300"></i>Este presupuesto no tiene capítulos todavía.</div>
    <?php endif; ?>

    <?php foreach ($capitulos as $cap): ?>
    <?php $parts = $partidasPorCap[(int)$cap['id']] ?? []; $subtotal = 0.0; foreach ($parts as $pp) { $subtotal += (float)$pp['importe']; } ?>
    <div class="border-b border-slate-100">
      <div class="flex items-center justify-between px-4 py-2 bg-slate-50/40">
        <p class="text-[12.5px] font-bold text-slate-700"><span class="text-slate-400 font-mono mr-1"><?= s($cap['codigo']) ?></span><?= s($cap['nombre']) ?></p>
        <div class="flex items-center gap-2">
          <span class="text-[12px] font-semibold text-slate-600">Subtotal <?= gob_money($subtotal) ?></span>
          <?php if ($esEditable): ?>
          <button type="button" @click="openPartida(<?= (int)$cap['id'] ?>, null)" title="Añadir partida" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="plus" class="w-4 h-4"></i></button>
          <button type="button" onclick="goPreDet.capDel(<?= (int)$cap['id'] ?>,'<?= s($cap['nombre']) ?>')" title="Eliminar capítulo" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
          <?php endif; ?>
        </div>
      </div>
      <div class="overflow-x-auto"><table class="w-full text-[12.5px]">
        <thead class="text-secondary"><tr class="border-b border-slate-100">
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
          <tr class="border-b border-slate-50 hover:bg-indigo-50/30">
            <td class="px-3 py-1.5"><?= s($p['descripcion']) ?><?php if (!empty($p['codigo'])): ?> <span class="text-slate-400 font-mono text-[11px]">(<?= s($p['codigo']) ?>)</span><?php endif; ?></td>
            <td class="px-3 py-1.5 text-right"><?= rtrim(rtrim(number_format((float)$p['cantidad'], 2, ',', '.'), '0'), ',') ?></td>
            <td class="px-3 py-1.5 text-secondary"><?= s($p['unidad']) ?></td>
            <td class="px-3 py-1.5 text-right"><?= gob_money($p['precio_material']) ?></td>
            <td class="px-3 py-1.5 text-right"><?= gob_money($p['precio_mano_obra']) ?></td>
            <td class="px-3 py-1.5 text-right font-medium"><?= gob_money($p['precio_unitario']) ?></td>
            <td class="px-3 py-1.5 text-right font-semibold"><?= gob_money($p['importe']) ?></td>
            <td class="px-3 py-1.5"><?= gob_badge($fuentes, $p['fuente_precio']) ?></td>
            <td class="px-3 py-1.5 text-right whitespace-nowrap">
              <button type="button" onclick='goPreDet.comparar(<?= (int)$p['id'] ?>)' title="Comparar proveedores" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="scale" class="w-3.5 h-3.5"></i></button>
              <button type="button" onclick='goPreDet.simular(<?= json_encode(['id'=>(int)$p['id'],'descripcion'=>$p['descripcion'],'cantidad'=>(float)$p['cantidad'],'material'=>(float)$p['precio_material'],'mo'=>(float)$p['precio_mano_obra']], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' title="Simulador what-if" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="flask-conical" class="w-3.5 h-3.5"></i></button>
              <?php if ($esEditable): ?>
              <button type="button" onclick="goPreDet.reordenar(<?= (int)$p['id'] ?>,'up')" <?= $i === 0 ? 'disabled' : '' ?> title="Subir" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?> disabled:opacity-30"><i data-lucide="chevron-up" class="w-3.5 h-3.5"></i></button>
              <button type="button" onclick="goPreDet.reordenar(<?= (int)$p['id'] ?>,'down')" <?= $i === count($parts) - 1 ? 'disabled' : '' ?> title="Bajar" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?> disabled:opacity-30"><i data-lucide="chevron-down" class="w-3.5 h-3.5"></i></button>
              <button type="button" onclick='goPreDet.openPartidaEdit(<?= json_encode($p, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' title="Editar" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
              <button type="button" onclick="goPreDet.partidaDel(<?= (int)$p['id'] ?>)" title="Eliminar" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>
    <?php endforeach; ?>

    <div class="flex items-center justify-between px-4 py-2.5 bg-indigo-50/60 border-t border-indigo-100">
      <span class="text-[12.5px] font-semibold text-slate-600">Presupuesto de ejecución material (PEM)</span>
      <span class="text-[14px] font-extrabold text-indigo-700"><?= gob_money($tot['pem']) ?></span>
    </div>
  </div>

  <!-- ══ Modales ══════════════════════════════════════════════════════════ -->

  <!-- Añadir capítulo -->
  <div id="gobp-cap-modal" x-data="Object.create($data)" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="gobp-cap-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog max-w-md">
      <header class="core-pines-modal__header"><h3 id="gobp-cap-modal-title" class="text-[14px] font-bold text-slate-900">Nuevo capítulo</h3></header>
      <form hx-post="<?= s($actUrl('gobp_pre_capitulo_save')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form">
        <input type="hidden" name="presupuesto_id" value="<?= $id ?>">
        <div class="core-pines-modal__body grid grid-cols-3 gap-3 p-5">
          <div><?= $fieldLabel('Código', 'gobp-cap-codigo') ?><input id="gobp-cap-codigo" name="codigo" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div class="col-span-2"><?= $fieldLabel('Nombre', 'gobp-cap-nombre', true) ?><input id="gobp-cap-nombre" name="nombre" required class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
        </div>
        <div class="core-pines-modal__footer flex justify-end gap-2">
          <button type="button" data-core-pines-modal-close="1" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Añadir</button>
        </div>
      </form>
    </section></div>
  </div>

  <!-- Añadir / editar partida -->
  <div id="gobp-part-modal" x-data="Object.create($data)" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="gobp-part-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog max-w-2xl">
      <header class="core-pines-modal__header"><h3 id="gobp-part-modal-title" class="text-[14px] font-bold text-slate-900" x-text="part.id ? 'Editar partida' : 'Nueva partida'"></h3></header>
      <form hx-post="<?= s($actUrl('gobp_pre_partida_save')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form">
        <input type="hidden" name="id" :value="part.id">
        <input type="hidden" name="presupuesto_id" value="<?= $id ?>">
        <input type="hidden" name="capitulo_id" :value="part.capitulo_id">
        <div class="core-pines-modal__body grid grid-cols-6 gap-3 p-5">
          <div class="col-span-2"><?= $fieldLabel('Código', 'gobp-part-codigo') ?><input id="gobp-part-codigo" name="codigo" x-model="part.codigo" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div class="col-span-4"><?= $fieldLabel('Descripción', 'gobp-part-descripcion', true) ?><input id="gobp-part-descripcion" name="descripcion" x-model="part.descripcion" required class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= $fieldLabel('Cantidad', 'gobp-part-cantidad') ?><input id="gobp-part-cantidad" name="cantidad" x-model="part.cantidad" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= $fieldLabel('Unidad', 'gobp-part-unidad') ?>
            <select id="gobp-part-unidad" name="unidad" x-model="part.unidad" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm')) ?>">
              <?php foreach (gobp_unidades() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div><?= $fieldLabel('Precio material €', 'gobp-part-material') ?><input id="gobp-part-material" name="precio_material" x-model="part.precio_material" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= $fieldLabel('Precio m. obra €', 'gobp-part-mo') ?><input id="gobp-part-mo" name="precio_mano_obra" x-model="part.precio_mano_obra" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= $fieldLabel('Horas MO / ud', 'gobp-part-horas') ?><input id="gobp-part-horas" name="horas_mo" x-model="part.horas_mo" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= $fieldLabel('Categoría MO', 'gobp-part-categoria') ?><input id="gobp-part-categoria" name="categoria_mo" x-model="part.categoria_mo" placeholder="peon, oficial_1a…" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
        </div>
        <p class="text-[11px] text-slate-400 mt-2 px-5">El precio unitario y el importe se recalculan al guardar (cantidad × (material + mano de obra)).</p>
        <div class="core-pines-modal__footer flex justify-end gap-2">
          <button type="button" data-core-pines-modal-close="1" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar partida</button>
        </div>
      </form>
    </section></div>
  </div>

  <!-- Comparador de proveedores -->
  <div id="gobp-cmp-modal" x-data="Object.create($data)" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="gobp-cmp-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header"><h3 id="gobp-cmp-modal-title" class="text-[14px] font-bold text-slate-900 flex items-center gap-1.5"><i data-lucide="scale" class="w-4 h-4 text-indigo-500"></i>Comparar proveedores</h3></header>
      <div class="core-pines-modal__body p-5">
      <p class="text-[12px] text-slate-500 mb-3" x-text="cmp.desc"></p>
      <template x-if="cmp.loading"><p class="text-[12px] text-slate-400 py-4 text-center">Cargando tarifas…</p></template>
      <template x-if="!cmp.loading && cmp.rows.length === 0"><p class="text-[12px] text-slate-400 py-4 text-center">No hay tarifas de proveedor para este material. El precio proviene de <span x-text="cmp.fuente"></span>.</p></template>
      <div class="space-y-1.5" x-show="!cmp.loading && cmp.rows.length">
        <template x-for="row in cmp.rows" :key="row.proveedor_id">
          <div class="flex items-center justify-between px-3 py-2 rounded-lg border" :class="row.preferido ? 'bg-emerald-50 border-emerald-200' : 'border-slate-200'">
            <div><p class="text-[12.5px] font-semibold" x-text="row.proveedor"></p><p class="text-[10.5px] text-slate-400">Calidad <span x-text="row.calidad"></span>/5 · Puntualidad <span x-text="row.puntualidad"></span>/5</p></div>
            <div class="text-right"><p class="text-[13px] font-bold" x-text="row.precio_fmt"></p><span x-show="row.preferido" class="text-[10px] text-emerald-600 font-semibold">Preferido</span></div>
          </div>
        </template>
      </div>
      </div><div class="core-pines-modal__footer flex justify-end"><button id="gobp-cmp-close" type="button" data-core-pines-modal-close="1" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cerrar</button></div>
    </section></div>
  </div>

  <!-- Simulador what-if -->
  <div id="gobp-sim-modal" x-data="Object.create($data)" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="gobp-sim-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header"><h3 id="gobp-sim-modal-title" class="text-[14px] font-bold text-slate-900 flex items-center gap-1.5"><i data-lucide="flask-conical" class="w-4 h-4 text-violet-500"></i>Simulador what-if</h3></header>
      <div class="core-pines-modal__body p-5">
      <p class="text-[12px] text-slate-500 mb-3" x-text="sim.desc"></p>
      <div class="grid grid-cols-2 gap-3">
        <div><?= $fieldLabel('Cantidad', 'gobp-sim-cantidad') ?><input id="gobp-sim-cantidad" type="number" step="any" x-model="sim.cantidad" @input="runSim()" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
        <div><?= $fieldLabel('Margen extra %', 'gobp-sim-margen') ?><input id="gobp-sim-margen" type="number" step="any" x-model="sim.margen" @input="runSim()" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
      </div>
      <div class="mt-3 rounded-lg bg-violet-50 border border-violet-100 p-3">
        <div class="flex justify-between text-[12.5px]"><span class="text-slate-500">Importe partida simulado</span><span class="font-bold text-violet-700" x-text="sim.res.importe_fmt || '—'"></span></div>
        <div class="flex justify-between text-[12.5px] mt-1"><span class="text-slate-500">PEC estimado del presupuesto</span><span class="font-extrabold text-violet-700" x-text="sim.res.pec_fmt || '—'"></span></div>
      </div>
      <p class="text-[11px] text-slate-400 mt-2">Simulación en vivo · no modifica el presupuesto guardado.</p>
      </div><div class="core-pines-modal__footer flex justify-end"><button id="gobp-sim-close" type="button" data-core-pines-modal-close="1" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cerrar</button></div>
    </section></div>
  </div>

  <!-- Verificar desviaciones vs. Banco de precios -->
  <div id="gobp-desv-modal" x-data="Object.create($data)" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="gobp-desv-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header"><h3 id="gobp-desv-modal-title" class="text-[14px] font-bold text-slate-900 flex items-center gap-1.5"><i data-lucide="alert-triangle" class="w-4 h-4 text-amber-500"></i>Desviaciones vs. Banco de precios</h3></header>
      <div class="core-pines-modal__body p-5">
      <p class="text-[12px] text-slate-500 mb-3" x-text="desv.msg || 'Comparando cada partida con el banco de precios…'"></p>
      <template x-if="desv.loading"><p class="text-[12px] text-slate-400 py-4 text-center">Comparando…</p></template>
      <template x-if="!desv.loading && desv.rows.length === 0"><p class="text-[12px] text-slate-400 py-4 text-center">Sin desviaciones relevantes.</p></template>
      <div class="space-y-1.5" x-show="!desv.loading && desv.rows.length">
        <template x-for="row in desv.rows" :key="row.id">
          <div class="flex items-center justify-between px-3 py-2 rounded-lg border border-amber-200 bg-amber-50">
            <div class="min-w-0"><p class="text-[12.5px] font-semibold truncate" x-text="row.descripcion"></p><p class="text-[10.5px] text-slate-400">Propio <span x-text="row.precio_propio_fmt"></span> · Banco <span x-text="row.precio_banco_fmt"></span></p></div>
            <div class="flex items-center gap-2 shrink-0 ml-3">
              <span class="text-[13px] font-bold" :class="row.pct > 0 ? 'text-rose-600' : 'text-emerald-600'" x-text="(row.pct > 0 ? '+' : '') + row.pct + '%'"></span>
              <?php if ($esEditable): ?>
              <!-- Vincular de UN clic el precio del banco a la partida del presupuesto -->
              <button type="button" @click="aplicarBanco(row)" :disabled="row._aplicando"
                      class="<?= s(ui_button_classes('secondary', 'sm')) ?> whitespace-nowrap">
                <i data-lucide="download" class="w-3.5 h-3.5"></i><span x-text="row._aplicando ? 'Aplicando…' : 'Aplicar este precio'"></span>
              </button>
              <?php endif; ?>
            </div>
          </div>
        </template>
      </div>
      <?php if ($esEditable): ?>
      <p class="text-[10.5px] text-slate-400 mt-2">«Aplicar este precio» sustituye el precio de material de la partida por el del banco, recalcula el PEM/PEC del presupuesto y deja traza en auditoría.</p>
      <?php endif; ?>
      </div><div class="core-pines-modal__footer flex justify-end"><button id="gobp-desv-close" type="button" @click="cerrarDesviaciones()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cerrar</button></div>
    </section></div>
  </div>

  <!-- Comparar versiones lado a lado -->
  <div id="gobp-cv-modal" x-data="Object.create($data)" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="gobp-cv-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header"><h3 id="gobp-cv-modal-title" class="text-[14px] font-bold text-slate-900 flex items-center gap-1.5"><i data-lucide="columns-2" class="w-4 h-4 text-indigo-500"></i>Comparar versiones</h3></header>
      <div class="core-pines-modal__body p-5">
      <div class="flex items-center gap-2 mb-3">
        <select id="gobp-cv-id-a" x-model="cv.idA" @change="runComparar()" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm')) ?>">
          <?php foreach ($versiones as $v): ?><option value="<?= (int)$v['id'] ?>">v<?= (int)$v['version'] ?> · <?= s($v['numero']) ?></option><?php endforeach; ?>
        </select>
        <i data-lucide="arrow-right-left" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
        <select id="gobp-cv-id-b" x-model="cv.idB" @change="runComparar()" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm')) ?>">
          <?php foreach ($versiones as $v): ?><option value="<?= (int)$v['id'] ?>"><?= s($v['numero']) ?> · v<?= (int)$v['version'] ?></option><?php endforeach; ?>
        </select>
      </div>
      <template x-if="cv.loading"><p class="text-[12px] text-slate-400 py-4 text-center">Cargando comparación…</p></template>
      <div class="grid grid-cols-2 gap-4" x-show="!cv.loading && cv.a && cv.b">
        <template x-for="(lado, ladoIdx) in [cv.a, cv.b]" :key="ladoIdx">
          <div class="border border-slate-200 rounded-lg overflow-hidden" x-show="lado">
            <div class="bg-slate-50 px-3 py-2 border-b border-slate-100">
              <p class="text-[12.5px] font-bold" x-text="lado ? ('v' + lado.version + ' · ' + lado.numero) : ''"></p>
              <p class="text-[11px] text-slate-500" x-text="lado ? (lado.estado_label + ' · ' + lado.created_at) : ''"></p>
            </div>
            <div class="px-3 py-2 space-y-2 max-h-72 overflow-y-auto">
              <template x-for="(cap, capIdx) in (lado ? lado.capitulos : [])" :key="capIdx">
                <div>
                  <p class="text-[11px] font-bold text-indigo-700 flex justify-between"><span x-text="cap.nombre"></span><span x-text="cap.subtotal_fmt"></span></p>
                  <template x-for="(pp, ppIdx) in cap.partidas" :key="ppIdx">
                    <p class="text-[11px] text-slate-600 flex justify-between pl-2"><span class="truncate" x-text="pp.descripcion"></span><span class="shrink-0 ml-2" x-text="pp.importe_fmt"></span></p>
                  </template>
                </div>
              </template>
            </div>
            <div class="bg-indigo-50 px-3 py-2 border-t border-indigo-100 flex justify-between text-[12.5px] font-bold text-indigo-700">
              <span>PEM / PEC</span><span x-text="lado ? (lado.pem_fmt + ' / ' + lado.pec_fmt) : ''"></span>
            </div>
          </div>
        </template>
      </div>
      </div><div class="core-pines-modal__footer flex items-center justify-between gap-2">
        <!-- PDF de la comparativa con la marca real de empresa (gob_pdf_shell):
             linaje de versiones + esta comparación A/B + presupuestos similares. -->
        <a :href="'<?= s($actUrl('gobp_pre_comparativa_pdf')) ?>&id=<?= $id ?>&id_a=' + cv.idA + '&id_b=' + cv.idB" hx-boost="false" target="_blank"
           class="<?= s(ui_button_classes('secondary', 'sm')) ?>"><i data-lucide="file-text" class="w-3.5 h-3.5"></i>Exportar comparativa a PDF</a>
        <button id="gobp-cv-close" type="button" data-core-pines-modal-close="1" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cerrar</button>
      </div>
    </section></div>
  </div>

  <!-- Vista previa del PDF antes de confirmar el envío -->
  <div id="gobp-pv-modal" x-data="Object.create($data)" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="gobp-pv-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header"><h3 id="gobp-pv-modal-title" class="text-[14px] font-bold text-slate-900 flex items-center gap-1.5"><i data-lucide="file-text" class="w-4 h-4 text-indigo-500"></i>Vista previa antes de <?= s(mb_strtolower($labelEnviar)) ?></h3></header>
      <div class="core-pines-modal__body p-5">
      <p class="text-[12px] text-slate-500 mb-3">Documento con los datos reales de la empresa. Revisa antes de confirmar.</p>
      <iframe :src="pvUrl" class="w-full border border-slate-200 rounded-lg" style="height:60vh"></iframe>
      </div><div class="core-pines-modal__footer flex justify-end gap-2">
        <button id="gobp-pv-close" type="button" data-core-pines-modal-close="1" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
        <button type="button" onclick="goPreDet.confirmarEnvio()" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>"><?= s($labelEnviar) ?> — Confirmar</button>
      </div>
    </section></div>
  </div>
</div>
<?php
$goguideDetalle = [
    ['sel' => null, 'title' => 'Detalle del presupuesto', 'text' => 'Cabecera con estado y descomposición PEM → PEC, ficha de validez y versiones, editor de capítulos/partidas y las acciones del flujo (consolidar, verificar desviaciones, aprobar/enviar, aceptar).'],
    ['sel' => '#gobp-guide-consolidar', 'title' => 'Consolidar precios', 'text' => 'Recalcula el precio de TODAS las partidas con la cascada del motor (tarifa de proveedor → catálogo → histórico → banco), y recalcula PEM/PEC. Úsalo si has actualizado precios de proveedor o del catálogo después de crear el presupuesto.'],
    ['sel' => '#gobp-guide-desviaciones', 'title' => 'Verificar desviaciones', 'text' => 'Compara cada partida propia con el Banco de precios y muestra las que se desvían por encima del umbral configurado. Con un clic en «Aplicar este precio» sustituyes el precio de material por el del banco y se recalcula el presupuesto, dejando traza en auditoría.'],
];
if ($puedeAprobar || $puedeEnviar) {
    $goguideDetalle[] = ['sel' => '#gobp-guide-flujo', 'title' => 'Flujo de aprobación / envío', 'text' => $flujoAprobacion
        ? 'Con el flujo de aprobación interna activo, un borrador primero se «solicita en aprobación» y solo tras aprobarse pasa a enviado al cliente.'
        : 'Envía el presupuesto al cliente: se muestra antes una vista previa del PDF (con los datos reales de la empresa) para revisar antes de confirmar.'];
}
if ($puedeAceptar) {
    $goguideDetalle[] = ['sel' => '#gobp-guide-aceptar', 'title' => 'Aceptar', 'text' => 'Al aceptar se crea automáticamente la OBRA en el módulo de Obras (si está instalado), su baseline financiero y los pedidos en borrador a los proveedores de las partidas con material asociado.'];
}
$goguideDetalle = array_merge($goguideDetalle, [
    ['sel' => '#gobp-guide-totales', 'title' => 'Descomposición PEM → PEC', 'text' => 'PEM es el Presupuesto de Ejecución Material (suma de partidas). Sobre él se aplican gastos generales, beneficio industrial, indirectos y margen para llegar al PEC (Presupuesto de Ejecución por Contrata), el importe final al cliente.'],
]);
if ($desv && $obra) {
    $goguideDetalle[] = ['sel' => '#gobp-guide-desviacion-real', 'title' => 'Desviación vs real', 'text' => 'Cuando el presupuesto ya generó una obra, compara el PEC (baseline) contra el coste real acumulado en el libro de costes de esa obra.'];
}
if (count($versiones) > 1) {
    $goguideDetalle[] = ['sel' => '#gobp-guide-evolucion', 'title' => 'Evolución de versiones', 'text' => 'Cada vez que duplicas un presupuesto se crea una nueva versión encadenada a la anterior. Esta línea temporal y tabla muestran el salto de PEM/PEC entre versiones; «Comparar dos versiones» las enfrenta capítulo a capítulo.'];
    $goguideDetalle[] = ['sel' => '#gobp-guide-comparar', 'title' => 'Comparar versiones', 'text' => 'Elige dos versiones del mismo presupuesto y compáralas lado a lado, capítulo por capítulo y partida por partida, con sus totales PEM/PEC.'];
}
$goguideDetalle[] = ['sel' => '#gobp-guide-editor', 'title' => 'Capítulos y partidas', 'text' => 'Cada capítulo agrupa partidas con su cantidad, precio de material y de mano de obra, precio unitario, importe y la FUENTE del precio (tarifa, catálogo, histórico, banco o manual). Por fila: la balanza compara proveedores para esa partida, el matraz abre un simulador what-if (no guarda cambios) y, si el presupuesto es editable, puedes reordenar, editar o eliminar.'];
?>
<script data-fragment-script="gobp-guide-steps-detalle">
window.gobpGuideSteps = window.gobpGuideSteps || {};
window.gobpGuideSteps.detalle = <?= json_encode($goguideDetalle, JSON_UNESCAPED_UNICODE) ?>;
</script>
<?= gobp_guide_engine_js() ?>
<?= gob_shared_js() ?>
<script data-fragment-script="go-presupuesto-detalle">
(function () {
  if (window.__goPreDetInit) return; window.__goPreDetInit = true;
  var DET = 'router.php?view=gobp_presupuesto_detalle&id=<?= $id ?>';

  window.goPreDetUI = function () {
    return {
      part: { id: '', capitulo_id: '', codigo: '', descripcion: '', cantidad: 1, unidad: 'ud', precio_material: 0, precio_mano_obra: 0, horas_mo: 0, categoria_mo: '' },
      cmp: { desc: '', loading: true, rows: [], fuente: '' },
      sim: { partida_id: '', desc: '', cantidad: 1, margen: 0, res: {} },
      desv: { loading: true, rows: [], msg: '' },
      cv: { idA: '<?= (int)($versiones[0]['id'] ?? $id) ?>', idB: '<?= (int)($versiones[count($versiones) - 1]['id'] ?? $id) ?>', loading: false, a: null, b: null },
      pvUrl: '',
      openModal: function (id, initialFocus) {
        if (window.CorePines && typeof window.CorePines.openModal === 'function') {
          window.CorePines.openModal(id, { initialFocus: initialFocus });
        }
      },
      closeModal: function (id) {
        if (window.CorePines && typeof window.CorePines.closeModal === 'function') window.CorePines.closeModal(id);
      },
      openCap: function () { this.openModal('gobp-cap-modal', '#gobp-cap-codigo'); },
      openPartida: function (capId) {
        this.part = { id: '', capitulo_id: capId, codigo: '', descripcion: '', cantidad: 1, unidad: 'ud', precio_material: 0, precio_mano_obra: 0, horas_mo: 0, categoria_mo: '' };
        this.openModal('gobp-part-modal', '#gobp-part-descripcion');
      },
      openPartidaEdit: function (p) {
        this.part = { id: p.id, capitulo_id: p.capitulo_id, codigo: p.codigo || '', descripcion: p.descripcion || '', cantidad: p.cantidad, unidad: p.unidad || 'ud', precio_material: p.precio_material, precio_mano_obra: p.precio_mano_obra, horas_mo: p.horas_mo || 0, categoria_mo: p.categoria_mo || '' };
        this.openModal('gobp-part-modal', '#gobp-part-descripcion');
      },
      doCompare: function (partidaId) {
        var self = this; this.cmp = { desc: '', loading: true, rows: [], fuente: '' }; this.openModal('gobp-cmp-modal', '#gobp-cmp-close');
        fetch(DET + '&action=gobp_pre_comparar&ajax=1&partida_id=' + partidaId, { headers: { 'Accept': 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (j) { self.cmp = { desc: j.descripcion || '', loading: false, rows: j.rows || [], fuente: j.fuente || 'manual' }; })
          .catch(function () { self.cmp.loading = false; gobToast('No se pudo cargar el comparador.', 'error'); });
      },
      doSim: function (p) {
        this.sim = { partida_id: p.id, desc: p.descripcion, cantidad: p.cantidad, margen: 0, res: {} };
        this.openModal('gobp-sim-modal', '#gobp-sim-cantidad'); this.runSim(true);
      },
      /** Simulación realmente EN VIVO: antes lanzaba una petición por cada
       *  pulsación, sin debounce, y las respuestas llegaban solapadas y
       *  desordenadas — el valor solo parecía cuajar al salir del campo, lo que
       *  contradecía la etiqueta «simulación en vivo». Ahora se agrupa a 250 ms
       *  y se descarta toda respuesta que no sea la de la última petición.
       *  $now = true fuerza el cálculo inmediato (al abrir el modal). */
      runSim: function (now) {
        var self = this;
        clearTimeout(this._simT);
        var seq = (this._simSeq = (this._simSeq || 0) + 1);
        var fire = function () {
          gobPost(DET + '&action=gobp_pre_simular', { partida_id: self.sim.partida_id, cantidad: self.sim.cantidad, margen: self.sim.margen }, function (j) {
            if (j && seq === self._simSeq) self.sim.res = j;   // ignora respuestas obsoletas
          });
        };
        if (now) fire(); else this._simT = setTimeout(fire, 250);
      },
      doVerificarDesviaciones: function () {
        var self = this; this.desv = { loading: true, rows: [], msg: '' }; this.openModal('gobp-desv-modal', '#gobp-desv-close');
        gobPost(DET + '&action=gobp_pre_verificar_desviaciones', { id: <?= $id ?> }, function (j) {
          self.desv = { loading: false, rows: (j && j.rows) || [], msg: (j && j.msg) || '' };
        });
      },
      /** Aplica el precio del banco a la partida (el servidor vuelve a resolver
       *  el precio: no se confía en el valor pintado). Tras el éxito se re-lanza
       *  la verificación para que la lista refleje la realidad y se marca la
       *  página como sucia: al cerrar el modal se recarga el detalle con los
       *  nuevos PEM/PEC (no se recarga en caliente para poder aplicar varias). */
      aplicarBanco: function (row) {
        var self = this;
        if (!row || row._aplicando) return;
        row._aplicando = true;
        gobPost(DET + '&action=gobp_pre_aplicar_banco', { partida_id: row.id }, function (j) {
          row._aplicando = false;
          if (j && j.ok !== false) { self._desvSucio = true; self.doVerificarDesviaciones(); }
        });
      },
      cerrarDesviaciones: function () {
        this.closeModal('gobp-desv-modal');
        if (this._desvSucio) { this._desvSucio = false; goPreDet._reload(); }
      },
      openComparar: function () { this.openModal('gobp-cv-modal', '#gobp-cv-id-a'); this.runComparar(); },
      runComparar: function () {
        var self = this;
        if (!this.cv.idA || !this.cv.idB) return;
        this.cv.loading = true;
        fetch(DET + '&action=gobp_pre_ver_comparar&ajax=1&id_a=' + this.cv.idA + '&id_b=' + this.cv.idB, { headers: { 'Accept': 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (j) { self.cv.loading = false; self.cv.a = (j && j.a) || null; self.cv.b = (j && j.b) || null; })
          .catch(function () { self.cv.loading = false; gobToast('No se pudo cargar la comparación.', 'error'); });
      },
      openEnviarPreview: function () { this.pvUrl = DET + '&action=gobp_pre_pdf_det'; this.openModal('gobp-pv-modal', '#gobp-pv-close'); }
    };
  };

  // OJO: el mount de sidebar (mounts/sidebar_link.php) también lleva
  // data-module-root="gob_presupuestos" y va ANTES en el DOM que #main-content.
  // Sin el filtro [x-data] querySelector devolvía el <a> del sidebar y
  // Alpine.$data() no daba el componente de la vista → botones muertos.
  function alpineRoot() { return document.querySelector('[data-module-root="gob_presupuestos"][x-data]'); }
  function alpineData() { var el = alpineRoot(); return (el && window.Alpine) ? Alpine.$data(el) : null; }

  window.goPreDet = {
    _reload: function () { if (window.htmx) htmx.ajax('GET', DET, { target: '#main-content', swap: 'innerHTML' }); },
    comparar: function (id) { var d = alpineData(); if (d) d.doCompare(id); },
    simular: function (p) { var d = alpineData(); if (d) d.doSim(p); },
    reordenar: function (id, dir) {
      gobPost(DET + '&action=gobp_pre_reordenar', { partida_id: id, dir: dir }, function (j) { if (j && j.ok !== false) goPreDet._reload(); });
    },
    partidaDel: function (id) {
      gobConfirm('Eliminar esta partida del presupuesto.', function () {
        gobPost(DET + '&action=gobp_pre_partida_delete', { id: id }, function (j) { if (j && j.ok !== false) goPreDet._reload(); });
      }, { title: 'Eliminar partida', okLabel: 'Eliminar' });
    },
    capDel: function (id, nombre) {
      gobConfirm('Eliminar el capítulo <strong>' + nombre + '</strong> y todas sus partidas.', function () {
        gobPost(DET + '&action=gobp_pre_capitulo_delete', { id: id }, function (j) { if (j && j.ok !== false) goPreDet._reload(); });
      }, { title: 'Eliminar capítulo', okLabel: 'Eliminar' });
    },
    enviar: function () {
      gobConfirm('Marcar este presupuesto como enviado al cliente.', function () {
        gobPost(DET + '&action=gobp_pre_enviar_det', { id: <?= $id ?> }, function (j) { if (j && j.ok !== false) goPreDet._reload(); });
      }, { danger: false, title: 'Enviar presupuesto', okLabel: 'Enviar' });
    },
    confirmarEnvio: function () {
      gobPost(DET + '&action=gobp_pre_enviar_det', { id: <?= $id ?> }, function (j) { if (j && j.ok !== false) goPreDet._reload(); });
    },
    aprobar: function () {
      gobConfirm('Aprobar este presupuesto y marcarlo como enviado al cliente.', function () {
        gobPost(DET + '&action=gobp_pre_aprobar_det', { id: <?= $id ?> }, function (j) { if (j && j.ok !== false) goPreDet._reload(); });
      }, { danger: false, title: 'Aprobar presupuesto', okLabel: 'Aprobar' });
    },
    verificarDesviaciones: function () { var d = alpineData(); if (d) d.doVerificarDesviaciones(); },
    openComparar: function () { var d = alpineData(); if (d) d.openComparar(); },
    // El onclick del lápiz de cada partida llama a goPreDet.openPartidaEdit, pero el
    // método sólo vivía en el componente Alpine → botón muerto. Delegamos aquí.
    openPartidaEdit: function (p) { var d = alpineData(); if (d) d.openPartidaEdit(p); },
    openPartida: function (capId) { var d = alpineData(); if (d) d.openPartida(capId); },
    openEnviarPreview: function () { var d = alpineData(); if (d) d.openEnviarPreview(); },
    duplicar: function () {
      gobConfirm('Crear una copia en borrador como nueva versión.', function () {
        gobPost(DET + '&action=gobp_pre_duplicar_det', { id: <?= $id ?> }, function (j) {
          if (j && j.ok !== false && j.id) htmx.ajax('GET', 'router.php?view=gobp_presupuesto_detalle&id=' + j.id, { target: '#main-content', swap: 'innerHTML' });
        });
      }, { danger: false, title: 'Duplicar presupuesto', okLabel: 'Duplicar' });
    },
    aceptar: function () {
      gobConfirm('Al aceptar se creará la <strong>obra</strong>, su baseline financiero y los <strong>pedidos borrador</strong> a proveedores. ¿Continuar?', function () {
        htmx.ajax('POST', DET + '&action=gobp_pre_aceptar', { values: { id: <?= $id ?> }, source: alpineRoot() || document.body });
      }, { danger: false, title: 'Aceptar presupuesto', okLabel: 'Sí, aceptar' });
    }
  };
})();
// Registro/reparación del componente Alpine: el shell ejecuta este script
// DESPUÉS de insertar el fragmento, cuando Alpine ya ha evaluado el x-data.
if (window.gobAlpine) gobAlpine('goPreDetUI');
</script>
