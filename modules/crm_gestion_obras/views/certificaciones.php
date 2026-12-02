<?php
/**
 * CORECONS · D4 Certificaciones de obra (obras_certificaciones).
 * Listado CERT-… con obra, fase/hito, % completado, valor, evidencias y estado
 * (emitida/facturada). Acciones por fila: [Certificado PDF] (cert_pdf, pestaña
 * nueva), [Emitir factura parcial] (cert_facturar → crea go_facturas emitida
 * ligada y marca la certificación facturada + cobro previsto en tesorería),
 * editar/eliminar (solo mientras NO está facturada). Alta/edición en modal
 * (cert_save por fetch JSON con errores inline). KPIs, filtros con chips,
 * búsqueda en vivo (?partial=table → #go-cert-region) y export cert_export.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
go_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$urlFn = fn(array $over = [], array $remove = []) => go_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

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
    $chips[] = ['k' => 'obra', 'label' => 'Obra: ' . go_obra_label($obraF)];
}
$est = (string)($_GET['est'] ?? '');
if (isset(go_estados_certificacion()[$est])) {
    $where .= ' AND c.estado = ?'; $params[] = $est;
    $chips[] = ['k' => 'est', 'label' => 'Estado: ' . go_estados_certificacion()[$est]['label']];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = go_sort('fecha', 'desc');
$sortMap = ['numero' => 'c.numero', 'obra' => 'o.numero', 'pct' => 'c.pct_completado',
            'importe' => 'c.importe', 'estado' => 'c.estado', 'fecha' => 'c.fecha'];
$orderBy = ($sortMap[$sortCol] ?? 'c.fecha') . ' ' . $sortDir;
$perPage = go_per_page();
$stc = $pdo->prepare("SELECT COUNT(*) FROM go_certificaciones c LEFT JOIN go_obras o ON o.id = c.obra_id WHERE $where");
$stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = go_paginate($total, $perPage);
$st = $pdo->prepare("SELECT c.*, o.numero AS obra_numero, o.nombre AS obra_nombre, f.numero AS factura_numero
                     FROM go_certificaciones c
                     LEFT JOIN go_obras o ON o.id = c.obra_id
                     LEFT JOIN go_facturas f ON f.id = c.factura_id
                     WHERE $where ORDER BY $orderBy, c.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

// ── KPIs ─────────────────────────────────────────────────────────────────────
$kTotal    = (float)$pdo->query('SELECT COALESCE(SUM(importe),0) FROM go_certificaciones')->fetchColumn();
$kPend     = (float)$pdo->query("SELECT COALESCE(SUM(importe),0) FROM go_certificaciones WHERE estado='emitida'")->fetchColumn();
$kPendN    = (int)$pdo->query("SELECT COUNT(*) FROM go_certificaciones WHERE estado='emitida'")->fetchColumn();
$kFactN    = (int)$pdo->query("SELECT COUNT(*) FROM go_certificaciones WHERE estado='facturada'")->fetchColumn();

ob_start(); ?>
<div id="go-cert-region" data-url="<?= s($urlFn()) ?>">
  <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-4">
    <?php
    $certKpis = [
        ['id' => 'certificaciones_acumulado', 'label' => 'Certificado acumulado', 'value' => go_money($kTotal), 'tone' => 'neutral'],
        ['id' => 'certificaciones_pendientes', 'label' => 'Pendiente de facturar', 'value' => go_money($kPend), 'hint' => $kPendN . ' certificaciones', 'tone' => $kPendN > 0 ? 'warning' : 'neutral', 'emphasis' => $kPendN > 0, 'url' => $urlFn(['est' => 'emitida', 'p' => 1], ['q'])],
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
            $coreKpiCard['hx'] = ['get' => $card['url'], 'target' => '#go-cert-region', 'swap' => 'outerHTML'];
        }
        include __DIR__ . '/../../../views/partials/core_kpi_card.php';
    }
    unset($card, $certKpis, $coreKpiCard);
    ?>
  </div>

  <?= go_chips($chips, $urlFn, '#go-cert-region', 'router.php?view=obras_certificaciones') ?>

  <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
        <?= go_th('numero', 'Nº', $sortCol, $sortDir, $urlFn, '#go-cert-region') ?>
        <?= go_th('obra', 'Obra', $sortCol, $sortDir, $urlFn, '#go-cert-region') ?>
        <?= go_th_plain('Fase / hito') ?>
        <?= go_th('pct', '% compl.', $sortCol, $sortDir, $urlFn, '#go-cert-region') ?>
        <?= go_th('importe', 'Valor', $sortCol, $sortDir, $urlFn, '#go-cert-region') ?>
        <?= go_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#go-cert-region') ?>
        <?= go_th_plain('Factura') ?>
        <?= go_th('fecha', 'Fecha', $sortCol, $sortDir, $urlFn, '#go-cert-region') ?>
        <?= go_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo go_empty(9, 'No hay certificaciones que coincidan con los filtros.', 'file-check'); ?>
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
            <a href="router.php?view=obras_proyecto_detalle&id=<?= (int)$r['obra_id'] ?>" hx-get="router.php?view=obras_proyecto_detalle&id=<?= (int)$r['obra_id'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" data-ds-accent="primary" data-ds-accent-role="text" class="hover:underline font-medium"><?= s((string)$r['obra_numero']) ?></a>
            <span class="block text-[11px] text-secondary"><?= s((string)$r['obra_nombre']) ?></span>
          </td>
          <td class="px-3 py-2"><?= s($r['fase']) ?>
            <?php if (!empty($r['evidencias'])): ?><span class="block text-[11px] text-secondary truncate max-w-[220px]" title="<?= s($r['evidencias']) ?>"><i data-lucide="camera" class="w-3 h-3 inline"></i> <?= s($r['evidencias']) ?></span><?php endif; ?>
          </td>
          <td class="px-3 py-2 whitespace-nowrap">
            <span class="inline-flex items-center gap-1.5">
              <span data-ds-component="progress" data-ds-accent="primary" role="progressbar" aria-label="Avance de certificación <?= s((string)$r['numero']) ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= number_format($progress, 2, '.', '') ?>" class="w-14 h-1.5"><span data-ds-accent-role="indicator" style="width:<?= number_format($progress, 2, '.', '') ?>%" class="block"></span></span>
              <span class="text-[11.5px] font-medium tabular-nums"><?= go_pct($r['pct_completado'], 0) ?></span>
            </span>
          </td>
          <td class="px-3 py-2 font-semibold tabular-nums whitespace-nowrap"><?= go_money($r['importe']) ?></td>
          <td class="px-3 py-2"><?= go_badge(go_estados_certificacion(), $r['estado']) ?></td>
          <td class="px-3 py-2 text-[12px]">
            <?php if ($r['factura_numero']): ?>
              <a href="router.php?view=obras_facturas&q=<?= s(urlencode((string)$r['factura_numero'])) ?>" hx-get="router.php?view=obras_facturas&q=<?= s(urlencode((string)$r['factura_numero'])) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" data-ds-accent="primary" data-ds-accent-role="text" class="hover:underline"><?= s($r['factura_numero']) ?></a>
            <?php else: ?><span class="text-secondary">—</span><?php endif; ?>
          </td>
          <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= s(go_date_es($r['fecha'])) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <a href="router.php?view=obras_certificaciones&action=cert_pdf&id=<?= $cid ?>" hx-boost="false" target="_blank" aria-label="Abrir certificado PDF" title="Certificado PDF"
               class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="file-text" class="w-3.5 h-3.5"></i></a>
            <?php if (!$facturada): ?>
            <button type="button" aria-label="Emitir factura parcial" onclick="goCert.facturar(<?= $cid ?>, '<?= s(addslashes($r['numero'])) ?>', '<?= s(addslashes(go_money($r['importe']))) ?>')" title="Emitir factura parcial"
                    class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="receipt-euro" class="w-3.5 h-3.5"></i></button>
            <button type="button" aria-label="Editar certificación" onclick='goCert.edit(<?= $json ?>)' title="Editar"
                    class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
            <button type="button" aria-label="Eliminar certificación" onclick="goCert.del(<?= $cid ?>, '<?= s(addslashes($r['numero'])) ?>')" title="Eliminar"
                    class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= go_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#go-cert-region', 'certificaciones') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }

$obrasOpt = go_obras_options(false);
?>
<div data-module-root="crm_gestion_obras" x-data>
  <?= go_flash_toast($flash) ?><?= go_saved_toast() ?>
  <?= go_page_header('file-check', 'Certificaciones', 'Certificación de avance por hitos y su factura parcial',
        go_export_menu('router.php?view=obras_certificaciones&action=cert_export', ['q' => $q, 'est' => $est])
        . '<button type="button" onclick="goCert.nueva()" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva certificación</button>') ?>

  <form hx-get="router.php?view=obras_certificaciones" hx-target="#go-cert-region" hx-swap="outerHTML"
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
      <?php foreach (go_estados_certificacion() as $k => $v): ?><option value="<?= s($k) ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>

  <!-- Modal alta/edición de certificación -->
  <div id="go-cert-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" aria-labelledby="go-cert-modal-title" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="go-cert-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <form id="go-cert-form" class="core-pines-modal__form" onsubmit="return goCert.submit(event)">
        <input type="hidden" name="id">
        <header class="core-pines-modal__header">
          <h3 id="go-cert-modal-title" class="core-pines-modal__title">Nueva certificación</h3>
          <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar certificación" class="core-pines-modal__close"><i data-lucide="x" class="w-4 h-4"></i></button>
        </header>
        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2"><?= go_label('Obra', true) ?>
            <select name="obra_id" class="<?= s(ui_field_classes('select', 'sm')) ?>">
              <option value="">— Selecciona obra —</option>
              <?php foreach ($obrasOpt as $oid => $lbl): ?><option value="<?= (int)$oid ?>"><?= s($lbl) ?></option><?php endforeach; ?>
            </select><p data-err="obra_id" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= go_label('Fase / hito certificado', true) ?><input name="fase" placeholder="Ej. Demoliciones y albañilería" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="fase" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= go_label('% completado', true) ?><input name="pct_completado" inputmode="decimal" placeholder="0–100" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="pct_completado" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= go_label('Valor certificado (€)', true) ?><input name="importe" inputmode="decimal" placeholder="0,00" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="importe" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= go_label('Fecha', true) ?><input name="fecha" type="date" value="<?= date('Y-m-d') ?>" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="fecha" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= go_label('Evidencias (fotos, actas, mediciones…)') ?><textarea name="evidencias" rows="2" placeholder="Ej. Acta de replanteo firmada; fotos 12-18 carpeta obra" class="<?= s(ui_field_classes('textarea', 'sm')) ?>"></textarea></div>
        </div>
        <footer class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?> core-pines-modal__secondary-action">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">Guardar</button>
        </footer>
      </form>
    </section></div>
  </div>
</div>
<?= go_shared_js() ?>
<script data-fragment-script="go-certificaciones">
(function () {
  if (window.__goCertInit) return; window.__goCertInit = true;
  var URL = 'router.php?view=obras_certificaciones';
  function modal() { return document.getElementById('go-cert-modal'); }
  function form()  { return document.getElementById('go-cert-form'); }
  function clearErrs() { form().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }
  window.goCert = {
    close: function () { window.CorePines.closeModal(modal()); },
    nueva: function () {
      var f = form(); f.reset(); clearErrs(); f.querySelector('[name=id]').value = '';
      document.getElementById('go-cert-modal-title').textContent = 'Nueva certificación';
      window.CorePines.openModal(modal(), { initialFocus: '[name="obra_id"]' }); if (window.lucide) lucide.createIcons();
    },
    edit: function (d) {
      var f = form(); f.reset(); clearErrs();
      ['id','obra_id','fase','pct_completado','importe','evidencias','fecha'].forEach(function (k) {
        if (f.elements[k] && d[k] != null) f.elements[k].value = d[k];
      });
      document.getElementById('go-cert-modal-title').textContent = 'Editar certificación';
      window.CorePines.openModal(modal(), { initialFocus: '[name="fase"]' }); if (window.lucide) lucide.createIcons();
    },
    submit: function (e) {
      e.preventDefault(); clearErrs();
      goPost(URL + '&action=cert_save', new FormData(form()), function (j) {
        if (j && j.ok) { goCert.close(); goReload('#go-cert-region'); }
        else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
          var p = form().querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
        });
      });
      return false;
    },
    facturar: function (id, num, importe) {
      goConfirm('Se emitirá la factura parcial de <strong>' + num + '</strong> por base ' + importe + ' (+IVA), ligada a la certificación, con su cobro previsto en tesorería.', function () {
        goPost(URL + '&action=cert_facturar', { id: id }, function (j) { if (j && j.ok !== false) goReload('#go-cert-region'); });
      }, { danger: false, title: 'Emitir factura parcial', okLabel: 'Emitir factura' });
    },
    del: function (id, num) {
      goConfirm('Se eliminará la certificación <strong>' + num + '</strong>. Esta acción no se puede deshacer.', function () {
        goPost(URL + '&action=cert_delete', { id: id }, function (j) { if (j && j.ok !== false) goReload('#go-cert-region'); });
      }, { title: '¿Eliminar certificación?' });
    }
  };
})();
</script>
