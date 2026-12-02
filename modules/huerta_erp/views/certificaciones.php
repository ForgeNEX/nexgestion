<?php
/**
 * Grupo Huerta · Certificaciones de obra (hue_certificaciones).
 * Listado CERT-… con obra, fase/hito, % completado, valor, evidencias y estado
 * (emitida/facturada). Acciones por fila: [Certificado PDF] (cert_pdf, pestaña
 * nueva), [Emitir en facturación del core] (enlace: la factura se hace en el
 * core, nunca aquí), [Marcar facturada] (cert_facturar: nº de factura del core
 * + cobro previsto en tesorería) / [Desmarcar], editar/eliminar (solo mientras
 * NO está facturada). Alta/edición en modal
 * (cert_save por fetch JSON con errores inline). KPIs, filtros con chips,
 * búsqueda en vivo (?partial=table → #hue-cert-region) y export cert_export.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
hue_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$urlFn = fn(array $over = [], array $remove = []) => hue_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

// ── Filtros → WHERE + chips ──────────────────────────────────────────────────
$where = '1=1'; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (c.numero LIKE ? OR c.fase LIKE ? OR o.nombre LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%";
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$obraF = (int)($_GET['obra'] ?? 0);
if ($obraF > 0) {
    $where .= ' AND c.obra_id = ?'; $params[] = $obraF;
    $chips[] = ['k' => 'obra', 'label' => 'Obra: ' . hue_obra_label($obraF)];
}
$est = (string)($_GET['est'] ?? '');
if (isset(hue_estados_certificacion()[$est])) {
    $where .= ' AND c.estado = ?'; $params[] = $est;
    $chips[] = ['k' => 'est', 'label' => 'Estado: ' . hue_estados_certificacion()[$est]['label']];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = hue_sort('fecha', 'desc');
$sortMap = ['numero' => 'c.numero', 'obra' => 'o.numero', 'pct' => 'c.pct_completado',
            'importe' => 'c.importe', 'estado' => 'c.estado', 'fecha' => 'c.fecha'];
$orderBy = ($sortMap[$sortCol] ?? 'c.fecha') . ' ' . $sortDir;
$perPage = hue_per_page();
$stc = $pdo->prepare("SELECT COUNT(*) FROM hue_certificaciones c LEFT JOIN hue_obras o ON o.id = c.obra_id WHERE $where");
$stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = hue_paginate($total, $perPage);
$st = $pdo->prepare("SELECT c.*, o.numero AS obra_numero, o.nombre AS obra_nombre, o.client_id AS obra_client_id, c.factura_ref AS factura_numero
                     FROM hue_certificaciones c
                     LEFT JOIN hue_obras o ON o.id = c.obra_id
                     WHERE $where ORDER BY $orderBy, c.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

// ── KPIs ─────────────────────────────────────────────────────────────────────
$kTotal    = (float)$pdo->query('SELECT COALESCE(SUM(importe),0) FROM hue_certificaciones')->fetchColumn();
$kPend     = (float)$pdo->query("SELECT COALESCE(SUM(importe),0) FROM hue_certificaciones WHERE estado='emitida'")->fetchColumn();
$kPendN    = (int)$pdo->query("SELECT COUNT(*) FROM hue_certificaciones WHERE estado='emitida'")->fetchColumn();
$kFactN    = (int)$pdo->query("SELECT COUNT(*) FROM hue_certificaciones WHERE estado='facturada'")->fetchColumn();

ob_start(); ?>
<div id="hue-cert-region" data-url="<?= s($urlFn()) ?>">
  <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-4">
    <?php
    $certKpis = [
        ['id' => 'certificaciones_acumulado', 'label' => 'Certificado acumulado', 'value' => hue_money($kTotal), 'tone' => 'neutral'],
        ['id' => 'certificaciones_pendientes', 'label' => 'Pendiente de facturar', 'value' => hue_money($kPend), 'hint' => $kPendN . ' certificaciones', 'tone' => $kPendN > 0 ? 'warning' : 'neutral', 'emphasis' => $kPendN > 0, 'url' => $urlFn(['est' => 'emitida', 'p' => 1], ['q'])],
        ['id' => 'certificaciones_facturadas', 'label' => 'Facturadas', 'value' => (string)$kFactN, 'tone' => $kFactN > 0 ? 'success' : 'neutral', 'url' => $urlFn(['est' => 'facturada', 'p' => 1], ['q'])],
    ];
    foreach ($certKpis as $card) {
        $coreKpiCard = [
            'id' => $card['id'], 'label' => $card['label'], 'value' => $card['value'],
            'tone' => $card['tone'], 'emphasis' => $card['emphasis'] ?? false,
            'hint' => $card['hint'] ?? '', 'surface' => true, 'density' => 'compact',
        ];
        if (!empty($card['url'])) {
            $coreKpiCard['href'] = $card['url'];
            $coreKpiCard['hx'] = ['get' => $card['url'], 'target' => '#hue-cert-region', 'swap' => 'outerHTML'];
        }
        include __DIR__ . '/../../../views/partials/core_kpi_card.php';
    }
    unset($card, $certKpis, $coreKpiCard);
    ?>
  </div>

  <?= hue_chips($chips, $urlFn, '#hue-cert-region', 'router.php?view=hue_certificaciones') ?>

  <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
        <?= hue_th('numero', 'Nº', $sortCol, $sortDir, $urlFn, '#hue-cert-region') ?>
        <?= hue_th('obra', 'Obra', $sortCol, $sortDir, $urlFn, '#hue-cert-region') ?>
        <?= hue_th_plain('Fase / hito') ?>
        <?= hue_th('pct', '% compl.', $sortCol, $sortDir, $urlFn, '#hue-cert-region') ?>
        <?= hue_th('importe', 'Valor', $sortCol, $sortDir, $urlFn, '#hue-cert-region') ?>
        <?= hue_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#hue-cert-region') ?>
        <?= hue_th_plain('Factura (core)') ?>
        <?= hue_th('fecha', 'Fecha', $sortCol, $sortDir, $urlFn, '#hue-cert-region') ?>
        <?= hue_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo hue_empty(9, 'No hay certificaciones que coincidan con los filtros.', 'file-check'); ?>
        <?php foreach ($rows as $r):
            $cid  = (int)$r['id'];
            $json = s(json_encode([
                'id' => $cid, 'obra_id' => $r['obra_id'], 'fase' => $r['fase'],
                'pct_completado' => $r['pct_completado'], 'importe' => $r['importe'],
                'evidencias' => $r['evidencias'], 'fecha' => $r['fecha'],
            ], JSON_UNESCAPED_UNICODE));
            $facturada = $r['estado'] === 'facturada';
            $progress = min(100.0, max(0.0, (float)$r['pct_completado'])); ?>
        <tr class="border-b border-secondary/5 hover:bg-neutral/20">
          <td class="px-3 py-2 font-semibold text-primary whitespace-nowrap"><?= s($r['numero']) ?></td>
          <td class="px-3 py-2">
            <a href="router.php?view=hue_proyecto_detalle&id=<?= (int)$r['obra_id'] ?>" hx-get="router.php?view=hue_proyecto_detalle&id=<?= (int)$r['obra_id'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" data-ds-accent="primary" data-ds-accent-role="text" class="hover:underline font-medium"><?= s((string)$r['obra_numero']) ?></a>
            <span class="block text-[11px] text-secondary"><?= s((string)$r['obra_nombre']) ?></span>
          </td>
          <td class="px-3 py-2"><?= s($r['fase']) ?>
            <?php if (!empty($r['evidencias'])): ?><span class="block text-[11px] text-secondary truncate max-w-[220px]" title="<?= s($r['evidencias']) ?>"><i data-lucide="camera" class="w-3 h-3 inline"></i> <?= s($r['evidencias']) ?></span><?php endif; ?>
          </td>
          <td class="px-3 py-2 whitespace-nowrap">
            <span class="inline-flex items-center gap-1.5">
              <span data-ds-component="progress" data-ds-accent="primary" role="progressbar" aria-label="Avance de certificación <?= s((string)$r['numero']) ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= number_format($progress, 2, '.', '') ?>" class="w-14 h-1.5"><span data-ds-accent-role="indicator" style="width:<?= number_format($progress, 2, '.', '') ?>%" class="block"></span></span>
              <span class="text-[11.5px] font-medium tabular-nums"><?= hue_pct($r['pct_completado'], 0) ?></span>
            </span>
          </td>
          <td class="px-3 py-2 font-semibold tabular-nums whitespace-nowrap"><?= hue_money($r['importe']) ?></td>
          <td class="px-3 py-2"><?= hue_badge(hue_estados_certificacion(), $r['estado']) ?></td>
          <td class="px-3 py-2 text-[12px]">
            <?php if ($r['factura_numero']): ?><span class="font-mono"><?= s($r['factura_numero']) ?></span>
            <?php elseif ($facturada): ?><span class="text-secondary">Sin nº</span>
            <?php else: ?><span class="text-secondary">—</span><?php endif; ?>
            <?php if (!empty($r['facturada_at'])): ?><span class="block text-[11px] text-secondary"><?= s(hue_date_es($r['facturada_at'])) ?></span><?php endif; ?>
          </td>
          <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= s(hue_date_es($r['fecha'])) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <a href="router.php?view=hue_certificaciones&action=cert_pdf&id=<?= $cid ?>" hx-boost="false" target="_blank" aria-label="Abrir certificado PDF" title="Certificado PDF"
               class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="file-text" class="w-3.5 h-3.5"></i></a>
            <?php if (!$facturada):
                $coreFacUrl = hue_core_facturacion_url(['client_id' => (int)$r['obra_client_id']]); ?>
            <a href="<?= s($coreFacUrl) ?>" hx-get="<?= s($coreFacUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" aria-label="Emitir en facturación del core" title="Emitir en facturación del core"
               class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="receipt-euro" class="w-3.5 h-3.5"></i></a>
            <button type="button" aria-label="Marcar como facturada" onclick='hueCert.facturar(<?= s(json_encode(['id' => $cid, 'numero' => $r['numero'], 'importe' => hue_money($r['importe'])], JSON_UNESCAPED_UNICODE)) ?>)' title="Marcar como facturada"
                    class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="check-check" class="w-3.5 h-3.5"></i></button>
            <button type="button" aria-label="Editar certificación" onclick='hueCert.edit(<?= $json ?>)' title="Editar"
                    class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
            <button type="button" aria-label="Eliminar certificación" onclick="hueCert.del(<?= $cid ?>, '<?= s(addslashes($r['numero'])) ?>')" title="Eliminar"
                    class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
            <?php else: ?>
            <button type="button" aria-label="Desmarcar facturada" onclick="hueCert.desmarcar(<?= $cid ?>, '<?= s(addslashes($r['numero'])) ?>')" title="Desmarcar facturada"
                    class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="undo-2" class="w-3.5 h-3.5"></i></button>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= hue_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#hue-cert-region', 'certificaciones') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }

$obrasOpt = hue_obras_options(false);
?>
<div data-module-root="huerta_erp" x-data>
  <?= hue_flash_toast($flash) ?><?= hue_saved_toast() ?>
  <?= hue_page_header('file-check', 'Certificaciones', 'Certificación de avance por hitos; la factura se emite en la facturación del core',
        hue_export_menu('router.php?view=hue_certificaciones&action=cert_export', ['q' => $q, 'est' => $est])
        . '<a href="' . s(hue_core_facturacion_url()) . '" hx-get="' . s(hue_core_facturacion_url()) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="receipt" class="w-3.5 h-3.5"></i>Facturación del core</a>'
        . '<button type="button" onclick="hueCert.nueva()" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva certificación</button>') ?>

  <form hx-get="router.php?view=hue_certificaciones" hx-target="#hue-cert-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <div class="relative min-w-[220px]">
      <i data-lucide="search" data-ds-accent="neutral" data-ds-accent-role="text" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar nº, fase u obra…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-10 pr-3" style="padding-left:38px">
    </div>
    <select name="obra" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="0">Todas las obras</option>
      <?php foreach ($obrasOpt as $oid => $lbl): ?><option value="<?= (int)$oid ?>" <?= $obraF === (int)$oid ? 'selected' : '' ?>><?= s($lbl) ?></option><?php endforeach; ?>
    </select>
    <select name="est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los estados</option>
      <?php foreach (hue_estados_certificacion() as $k => $v): ?><option value="<?= s($k) ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>

  <!-- Modal alta/edición de certificación -->
  <div id="hue-cert-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" aria-labelledby="hue-cert-modal-title" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="hue-cert-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <form id="hue-cert-form" class="core-pines-modal__form" onsubmit="return hueCert.submit(event)">
        <input type="hidden" name="id">
        <header class="core-pines-modal__header">
          <h3 id="hue-cert-modal-title" class="core-pines-modal__title">Nueva certificación</h3>
          <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar certificación" class="core-pines-modal__close"><i data-lucide="x" class="w-4 h-4"></i></button>
        </header>
        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2"><?= hue_label('Obra', true) ?>
            <select name="obra_id" class="<?= s(ui_field_classes('select', 'sm')) ?>">
              <option value="">— Selecciona obra —</option>
              <?php foreach ($obrasOpt as $oid => $lbl): ?><option value="<?= (int)$oid ?>"><?= s($lbl) ?></option><?php endforeach; ?>
            </select><p data-err="obra_id" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= hue_label('Fase / hito certificado', true) ?><input name="fase" placeholder="Ej. Demoliciones y albañilería" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="fase" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('% completado', true) ?><input name="pct_completado" inputmode="decimal" placeholder="0–100" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="pct_completado" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Valor certificado (€)', true) ?><input name="importe" inputmode="decimal" placeholder="0,00" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="importe" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Fecha', true) ?><input name="fecha" type="date" value="<?= date('Y-m-d') ?>" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="fecha" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= hue_label('Evidencias (fotos, actas, mediciones…)') ?><textarea name="evidencias" rows="2" placeholder="Ej. Acta de replanteo firmada; fotos 12-18 carpeta obra" class="<?= s(ui_field_classes('textarea', 'sm')) ?>"></textarea></div>
        </div>
        <footer class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?> core-pines-modal__secondary-action">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">Guardar</button>
        </footer>
      </form>
    </section></div>
  </div>
  <!-- Modal: marcar certificación como facturada (la factura se emite en el core) -->
  <div id="hue-certfac-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" aria-labelledby="hue-certfac-modal-title" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="hue-certfac-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <form id="hue-certfac-form" class="core-pines-modal__form" onsubmit="return hueCert.submitFacturar(event)">
        <input type="hidden" name="id">
        <header class="core-pines-modal__header">
          <h3 id="hue-certfac-modal-title" class="core-pines-modal__title">Marcar como facturada</h3>
          <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar" class="core-pines-modal__close"><i data-lucide="x" class="w-4 h-4"></i></button>
        </header>
        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-3">
          <p class="md:col-span-2 text-[12px] text-secondary" data-certfac-info></p>
          <div><?= hue_label('Nº de factura del core') ?><input name="factura_ref" placeholder="Ej. F-2026-0142" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="factura_ref" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Fecha de la factura') ?><input name="fecha" type="date" value="<?= date('Y-m-d') ?>" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="fecha" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('IVA aplicado (%)') ?><input name="iva_pct" inputmode="decimal" value="<?= s((string)hue_setting_get('hue_iva_def', 21)) ?>" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="iva_pct" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Vencimiento del cobro') ?><input name="vencimiento" type="date" value="<?= date('Y-m-d', strtotime('+30 days')) ?>" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="vencimiento" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <label class="md:col-span-2 flex items-center gap-2 text-[12.5px]"><input type="checkbox" name="crear_cobro" value="1" checked class="<?= s(ui_field_classes('choice')) ?>">Registrar el cobro previsto en Tesorería y cobros</label>
        </div>
        <footer class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?> core-pines-modal__secondary-action">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">Marcar facturada</button>
        </footer>
      </form>
    </section></div>
  </div>
</div>
<?= hue_shared_js() ?>
<script data-fragment-script="hue-certificaciones">
(function () {
  if (window.__goCertInit) return; window.__goCertInit = true;
  var URL = 'router.php?view=hue_certificaciones';
  function modal() { return document.getElementById('hue-cert-modal'); }
  function form()  { return document.getElementById('hue-cert-form'); }
  function clearErrs() { form().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }
  window.hueCert = {
    close: function () { window.CorePines.closeModal(modal()); },
    nueva: function () {
      var f = form(); f.reset(); clearErrs(); f.querySelector('[name=id]').value = '';
      document.getElementById('hue-cert-modal-title').textContent = 'Nueva certificación';
      window.CorePines.openModal(modal(), { initialFocus: '[name="obra_id"]' }); if (window.lucide) lucide.createIcons();
    },
    edit: function (d) {
      var f = form(); f.reset(); clearErrs();
      ['id','obra_id','fase','pct_completado','importe','evidencias','fecha'].forEach(function (k) {
        if (f.elements[k] && d[k] != null) f.elements[k].value = d[k];
      });
      document.getElementById('hue-cert-modal-title').textContent = 'Editar certificación';
      window.CorePines.openModal(modal(), { initialFocus: '[name="fase"]' }); if (window.lucide) lucide.createIcons();
    },
    submit: function (e) {
      e.preventDefault(); clearErrs();
      huePost(URL + '&action=cert_save', new FormData(form()), function (j) {
        if (j && j.ok) { hueCert.close(); hueReload('#hue-cert-region'); }
        else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
          var p = form().querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
        });
      });
      return false;
    },
    facturar: function (d) {
      var f = document.getElementById('hue-certfac-form'); if (!f) return;
      f.reset(); f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; });
      f.elements.id.value = d.id;
      var info = f.querySelector('[data-certfac-info]');
      if (info) info.textContent = 'Certificación ' + d.numero + ' · base ' + d.importe + ' (+IVA). Emite antes la factura en la facturación del core y anota aquí su número.';
      window.CorePines.openModal(document.getElementById('hue-certfac-modal'), { initialFocus: '[name="factura_ref"]' }); if (window.lucide) lucide.createIcons();
    },
    submitFacturar: function (e) {
      e.preventDefault();
      var f = e.target, fd = new FormData(f);
      if (!f.elements.crear_cobro.checked) fd.set('crear_cobro', '0');
      f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; });
      huePost(URL + '&action=cert_facturar', fd, function (j) {
        if (j && j.ok) { window.CorePines.closeModal(document.getElementById('hue-certfac-modal')); hueReload('#hue-cert-region'); }
        else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
          var p = f.querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
        });
      });
      return false;
    },
    desmarcar: function (id, num) {
      hueConfirm('La certificación <strong>' + num + '</strong> volverá a «pendiente de facturar» y se retirará su cobro previsto (si aún no se ha cobrado).', function () {
        huePost(URL + '&action=cert_facturar', { id: id, modo: 'deshacer' }, function (j) { if (j && j.ok !== false) hueReload('#hue-cert-region'); });
      }, { danger: false, title: 'Desmarcar facturada', okLabel: 'Desmarcar' });
    },
    del: function (id, num) {
      hueConfirm('Se eliminará la certificación <strong>' + num + '</strong>. Esta acción no se puede deshacer.', function () {
        huePost(URL + '&action=cert_delete', { id: id }, function (j) { if (j && j.ok !== false) hueReload('#hue-cert-region'); });
      }, { title: '¿Eliminar certificación?' });
    }
  };
})();
</script>
