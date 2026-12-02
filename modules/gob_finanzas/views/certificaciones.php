<?php
/**
 * NEX Obras · gob_finanzas · D4 Certificaciones de obra (gobf_certificaciones).
 * Listado CERT-… con obra, fase/hito, % completado, valor, evidencias y estado
 * (emitida/facturada). Acciones por fila: [Certificado PDF] (gobf_cert_pdf, pestaña
 * nueva), [Emitir factura parcial] (gobf_cert_facturar → crea gob_facturas emitida
 * ligada y marca la certificación facturada + cobro previsto en tesorería),
 * editar/eliminar (solo mientras NO está facturada). Alta/edición en modal
 * (gobf_cert_save por fetch JSON con errores inline). KPIs, filtros con chips,
 * búsqueda en vivo (?partial=table → #go-cert-region) y export gobf_cert_export.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
gob_require('ver');
gobf_ensure_schema($pdo);

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$urlFn = fn(array $over = [], array $remove = []) => gob_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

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
    $chips[] = ['k' => 'obra', 'label' => 'Obra: ' . gob_obra_label($obraF)];
}
$est = (string)($_GET['est'] ?? '');
if (isset(gobf_estados_certificacion()[$est])) {
    $where .= ' AND c.estado = ?'; $params[] = $est;
    $chips[] = ['k' => 'est', 'label' => 'Estado: ' . gobf_estados_certificacion()[$est]['label']];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = gob_sort('fecha', 'desc');
$sortMap = ['numero' => 'c.numero', 'obra' => 'o.numero', 'pct' => 'c.pct_completado',
            'importe' => 'c.importe', 'estado' => 'c.estado', 'fecha' => 'c.fecha'];
$orderBy = ($sortMap[$sortCol] ?? 'c.fecha') . ' ' . $sortDir;
$perPage = gob_per_page();
$stc = $pdo->prepare("SELECT COUNT(*) FROM gob_certificaciones c LEFT JOIN gob_obras o ON o.id = c.obra_id WHERE $where");
$stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = gob_paginate($total, $perPage);
$st = $pdo->prepare("SELECT c.*, o.numero AS obra_numero, o.nombre AS obra_nombre, f.numero AS factura_numero,
                            (SELECT COUNT(*) FROM gob_certificacion_documentos gcd WHERE gcd.certificacion_id = c.id) AS n_docs,
                            (SELECT COUNT(*) FROM gob_certificacion_aprobaciones gca WHERE gca.certificacion_id = c.id) AS n_aprob
                     FROM gob_certificaciones c
                     LEFT JOIN gob_obras o ON o.id = c.obra_id
                     LEFT JOIN gob_facturas f ON f.id = c.factura_id
                     WHERE $where ORDER BY $orderBy, c.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

// Histórico de la doble aprobación (quién aprobó y cuándo) de las filas visibles.
$aprobMap = gobf_cert_aprobaciones_map($pdo, array_column($rows, 'id'));

// ── KPIs ─────────────────────────────────────────────────────────────────────
$kTotal    = (float)$pdo->query('SELECT COALESCE(SUM(importe),0) FROM gob_certificaciones')->fetchColumn();
$kPend     = (float)$pdo->query("SELECT COALESCE(SUM(importe),0) FROM gob_certificaciones WHERE estado='emitida'")->fetchColumn();
$kPendN    = (int)$pdo->query("SELECT COUNT(*) FROM gob_certificaciones WHERE estado='emitida'")->fetchColumn();
$kFactN    = (int)$pdo->query("SELECT COUNT(*) FROM gob_certificaciones WHERE estado='facturada'")->fetchColumn();

ob_start(); ?>
<div id="go-cert-region" data-url="<?= s($urlFn()) ?>">
  <div id="gobf-guide-cert-kpis"><?= gob_kpis([
      ['label' => 'Certificado acumulado', 'value' => gob_money($kTotal), 'color' => 'indigo', 'icon' => 'file-check'],
      ['label' => 'Pendiente de facturar', 'value' => gob_money($kPend), 'color' => 'amber', 'icon' => 'hourglass', 'sub' => $kPendN . ' certificaciones', 'url' => $urlFn(['est' => 'emitida', 'p' => 1], ['q'])],
      ['label' => 'Facturadas', 'value' => $kFactN, 'color' => 'emerald', 'icon' => 'receipt', 'url' => $urlFn(['est' => 'facturada', 'p' => 1], ['q'])],
  ], '#go-cert-region', 'outerHTML') ?></div>

  <?= gob_chips($chips, $urlFn, '#go-cert-region', 'router.php?view=gobf_certificaciones') ?>

  <div id="gobf-guide-cert-tabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= gob_th('numero', 'Nº', $sortCol, $sortDir, $urlFn, '#go-cert-region') ?>
        <?= gob_th('obra', 'Obra', $sortCol, $sortDir, $urlFn, '#go-cert-region') ?>
        <?= gob_th_plain('Fase / hito') ?>
        <?= gob_th('pct', '% compl.', $sortCol, $sortDir, $urlFn, '#go-cert-region') ?>
        <?= gob_th('importe', 'Valor', $sortCol, $sortDir, $urlFn, '#go-cert-region') ?>
        <?= gob_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#go-cert-region') ?>
        <?= gob_th_plain('Aprobaciones') ?>
        <?= gob_th_plain('Factura') ?>
        <?= gob_th('fecha', 'Fecha', $sortCol, $sortDir, $urlFn, '#go-cert-region') ?>
        <?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo gob_empty(10, 'No hay certificaciones que coincidan con los filtros.', 'file-check'); ?>
        <?php foreach ($rows as $r):
            $cid  = (int)$r['id'];
            $json = s(json_encode([
                'id' => $cid, 'obra_id' => $r['obra_id'], 'fase' => $r['fase'],
                'pct_completado' => $r['pct_completado'], 'importe' => $r['importe'],
                'evidencias' => $r['evidencias'], 'fecha' => $r['fecha'],
            ], JSON_UNESCAPED_UNICODE));
            $facturada = $r['estado'] === 'facturada'; ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
          <td class="px-3 py-2 font-semibold text-indigo-700 whitespace-nowrap"><?= s($r['numero']) ?></td>
          <td class="px-3 py-2">
            <a href="router.php?view=gobo_proyecto_detalle&id=<?= (int)$r['obra_id'] ?>" hx-get="router.php?view=gobo_proyecto_detalle&id=<?= (int)$r['obra_id'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-indigo-700 hover:underline font-medium"><?= s((string)$r['obra_numero']) ?></a>
            <span class="block text-[11px] text-secondary"><?= s((string)$r['obra_nombre']) ?></span>
          </td>
          <td class="px-3 py-2"><?= s($r['fase']) ?>
            <?php if (!empty($r['evidencias'])): ?><span class="block text-[11px] text-secondary truncate max-w-[220px]" title="<?= s($r['evidencias']) ?>"><i data-lucide="camera" class="w-3 h-3 inline"></i> <?= s($r['evidencias']) ?></span><?php endif; ?>
          </td>
          <td class="px-3 py-2 whitespace-nowrap">
            <span class="inline-flex items-center gap-1.5">
              <span class="w-14 h-1.5 rounded-full bg-slate-200 overflow-hidden"><span class="block h-full bg-indigo-500" style="width:<?= min(100, max(0, (float)$r['pct_completado'])) ?>%"></span></span>
              <span class="text-[11.5px] font-medium tabular-nums"><?= gob_pct($r['pct_completado'], 0) ?></span>
            </span>
          </td>
          <td class="px-3 py-2 font-semibold tabular-nums whitespace-nowrap"><?= gob_money($r['importe']) ?></td>
          <td class="px-3 py-2"><?= gob_badge(gobf_estados_certificacion(), $r['estado']) ?></td>
          <!-- Histórico visible de la doble aprobación: quién aprobó y cuándo -->
          <td class="px-3 py-2 text-[11px] whitespace-nowrap">
            <?php $aprobs = $aprobMap[$cid] ?? []; ?>
            <?php if (!$aprobs): ?>
              <span class="text-secondary">Sin aprobaciones <span class="tabular-nums">(0/<?= GOBF_CERT_APROBACIONES_REQUERIDAS ?>)</span></span>
            <?php else: ?>
              <span class="block font-medium <?= count($aprobs) >= GOBF_CERT_APROBACIONES_REQUERIDAS ? 'text-emerald-600' : 'text-amber-700' ?> tabular-nums mb-0.5"><?= count($aprobs) ?>/<?= GOBF_CERT_APROBACIONES_REQUERIDAS ?></span>
              <?php foreach ($aprobs as $ap): ?>
              <span class="block text-secondary" title="Aprobó <?= s($ap['nombre']) ?> el <?= s(gob_datetime_es($ap['fecha'])) ?>">
                <i data-lucide="user-check" class="w-3 h-3 inline text-emerald-600"></i>
                <?= s($ap['nombre']) ?> · <?= s(gob_datetime_es($ap['fecha']) ?: gob_date_es(substr($ap['fecha'], 0, 10))) ?>
              </span>
              <?php endforeach; ?>
            <?php endif; ?>
          </td>
          <td class="px-3 py-2 text-[12px]">
            <?php if ($r['factura_numero']): ?>
              <a href="router.php?view=gobf_facturas&q=<?= s(urlencode((string)$r['factura_numero'])) ?>" hx-get="router.php?view=gobf_facturas&q=<?= s(urlencode((string)$r['factura_numero'])) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-indigo-700 hover:underline"><?= s($r['factura_numero']) ?></a>
            <?php else: ?><span class="text-secondary">—</span><?php endif; ?>
          </td>
          <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= s(gob_date_es($r['fecha'])) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <a href="router.php?view=gobf_certificaciones&action=gobf_cert_pdf&id=<?= $cid ?>" hx-boost="false" target="_blank" title="Certificado PDF"
               class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300"><i data-lucide="file-text" class="w-3.5 h-3.5"></i></a>
            <button type="button" onclick='goCert.docs(<?= $cid ?>, <?= s(json_encode($r['numero'])) ?>)' title="Documentación justificativa (<?= (int)$r['n_docs'] ?>)"
                    class="relative inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300">
              <i data-lucide="paperclip" class="w-3.5 h-3.5"></i>
              <?php if ((int)$r['n_docs'] > 0): ?><span class="absolute -top-1.5 -right-1.5 min-w-[15px] h-[15px] px-0.5 rounded-full bg-indigo-600 text-white text-[9px] font-bold flex items-center justify-center"><?= (int)$r['n_docs'] ?></span><?php endif; ?>
            </button>
            <?php if (!$facturada): ?>
              <?php if ($r['estado'] === 'aprobada'): ?>
              <button type="button" onclick="goCert.facturar(<?= $cid ?>, '<?= s(addslashes($r['numero'])) ?>', '<?= s(addslashes(gob_money($r['importe']))) ?>')" title="Emitir factura parcial"
                      class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-emerald-600 hover:border-emerald-300"><i data-lucide="receipt-euro" class="w-3.5 h-3.5"></i></button>
              <?php else: ?>
              <button type="button" onclick="goCert.aprobar(<?= $cid ?>, '<?= s(addslashes($r['numero'])) ?>')" title="Aprobar certificación (<?= (int)$r['n_aprob'] ?>/<?= GOBF_CERT_APROBACIONES_REQUERIDAS ?>) — requerido antes de facturar"
                      class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-amber-300 bg-amber-50 text-amber-700 hover:bg-amber-100" title="Aprobar (<?= (int)$r['n_aprob'] ?>/<?= GOBF_CERT_APROBACIONES_REQUERIDAS ?>)">
                <i data-lucide="check-check" class="w-3.5 h-3.5"></i>
              </button>
              <span class="text-[10.5px] text-secondary align-middle"><?= (int)$r['n_aprob'] ?>/<?= GOBF_CERT_APROBACIONES_REQUERIDAS ?></span>
              <?php endif; ?>
            <button type="button" onclick='goCert.edit(<?= $json ?>)' title="Editar"
                    class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
            <button type="button" onclick="goCert.del(<?= $cid ?>, '<?= s(addslashes($r['numero'])) ?>')" title="Eliminar"
                    class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-red-600 hover:border-red-300"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= gob_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#go-cert-region', 'certificaciones') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }

$obrasOpt = gob_obras_options(false);
?>
<div data-module-root="gob_finanzas" x-data>
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('file-check', 'Certificaciones', 'Certificación de avance por hitos y su factura parcial',
        '<span id="gobf-guide-cert-export">' . gob_export_menu('router.php?view=gobf_certificaciones&action=gobf_cert_export', ['q' => $q, 'est' => $est]) . '</span>'
        . '<button type="button" id="gobf-guide-cert-nueva" onclick="goCert.nueva()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold bg-slate-900 text-white hover:bg-slate-700 border-slate-900"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva certificación</button>'
        . gobf_guide_button('certificaciones')) ?>

  <form id="gobf-guide-cert-filtros" hx-get="router.php?view=gobf_certificaciones" hx-target="#go-cert-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <div class="relative min-w-[220px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"></i>
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar nº, fase u obra…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-10 pr-3" style="padding-left:38px">
    </div>
    <select name="obra" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="0">Todas las obras</option>
      <?php foreach ($obrasOpt as $oid => $lbl): ?><option value="<?= (int)$oid ?>" <?= $obraF === (int)$oid ? 'selected' : '' ?>><?= s($lbl) ?></option><?php endforeach; ?>
    </select>
    <select name="est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los estados</option>
      <?php foreach (gobf_estados_certificacion() as $k => $v): ?><option value="<?= s($k) ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>

  <!-- Modal alta/edición de certificación -->
  <div id="go-cert-modal" class="hidden fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-xl w-full my-8">
      <form hx-boost="false" id="go-cert-form" class="p-5" onsubmit="return goCert.submit(event)">
        <input type="hidden" name="id">
        <div class="flex items-center justify-between mb-4">
          <h3 id="go-cert-modal-title" class="text-[15px] font-bold text-slate-900">Nueva certificación</h3>
          <button type="button" onclick="goCert.close()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2"><?= gob_label('Obra', true) ?>
            <select name="obra_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
              <option value="">— Selecciona obra —</option>
              <?php foreach ($obrasOpt as $oid => $lbl): ?><option value="<?= (int)$oid ?>"><?= s($lbl) ?></option><?php endforeach; ?>
            </select><p data-err="obra_id" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= gob_label('Fase / hito certificado', true) ?><input name="fase" placeholder="Ej. Demoliciones y albañilería" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="fase" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('% completado', true) ?><input name="pct_completado" inputmode="decimal" placeholder="0–100" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="pct_completado" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Valor certificado (€)', true) ?><input name="importe" inputmode="decimal" placeholder="0,00" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="importe" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Fecha', true) ?><input name="fecha" type="date" value="<?= date('Y-m-d') ?>" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-[13px]"><p data-err="fecha" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= gob_label('Evidencias (fotos, actas, mediciones…)') ?><textarea name="evidencias" rows="2" placeholder="Ej. Acta de replanteo firmada; fotos 12-18 carpeta obra" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea></div>
        </div>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="goCert.close()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal documentación justificativa (fotos/actas/mediciones) -->
  <div id="go-certdoc-modal" class="hidden fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-xl w-full my-8">
      <div class="p-5">
        <div class="flex items-center justify-between mb-3">
          <h3 id="go-certdoc-title" class="text-[15px] font-bold text-slate-900">Documentación</h3>
          <button type="button" onclick="goCert.closeDocs()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div id="go-certdoc-list" class="space-y-2 mb-4 max-h-64 overflow-y-auto">Cargando…</div>
        <form hx-boost="false" id="go-certdoc-form" onsubmit="return goCert.uploadDoc(event)" enctype="multipart/form-data" class="border-t border-slate-100 pt-3 grid grid-cols-1 md:grid-cols-2 gap-2 items-end">
          <input type="hidden" name="certificacion_id">
          <div class="md:col-span-2"><?= gob_label('Nombre del documento', true) ?><input name="nombre" placeholder="Ej. Fotos hito 2ª fase" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-[12.5px]"></div>
          <div><?= gob_label('Tipo') ?><select name="tipo" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-[12.5px]"><?php foreach (gobf_tipos_documento_cert() as $tk => $tv): ?><option value="<?= s($tk) ?>"><?= s($tv['label']) ?></option><?php endforeach; ?></select></div>
          <div><?= gob_label('Fichero (opcional)') ?><input type="file" name="fichero" class="w-full text-[12px]"></div>
          <div class="md:col-span-2"><?= gob_label('Notas') ?><input name="notas" placeholder="Opcional" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-[12.5px]"></div>
          <div class="md:col-span-2 flex justify-end"><button type="submit" class="px-3 py-1.5 rounded-lg text-[12.5px] font-semibold text-white bg-slate-900 hover:bg-slate-700 inline-flex items-center gap-1.5"><i data-lucide="upload" class="w-3.5 h-3.5"></i>Adjuntar</button></div>
        </form>
      </div>
    </div>
  </div>
</div>
<script data-fragment-script="gobf-guide-steps-certificaciones">
window.gobfGuideSteps = window.gobfGuideSteps || {};
window.gobfGuideSteps.certificaciones = [
  { sel: null, title: 'Certificaciones', text: 'Cada certificación acredita el avance de una obra en una fase o hito concreto, con su % completado y su valor. Al aprobarse (con doble aprobación) puede facturarse parcialmente en un clic.' },
  { sel: '#gobf-guide-cert-kpis', title: 'Indicadores rápidos (KPIs)', text: 'Certificado acumulado (todas las certificaciones emitidas), pendiente de facturar (aprobadas o emitidas sin factura aún) y facturadas. Haz clic para filtrar la tabla por ese estado.' },
  { sel: '#gobf-guide-cert-filtros', title: 'Buscador y filtros', text: 'Busca por número, fase/hito u obra, y filtra por obra concreta o por estado de la certificación.' },
  { sel: '#gobf-guide-cert-tabla', title: 'Listado de certificaciones', text: 'Columna «Aprobaciones»: se requieren 2 aprobaciones de usuarios distintos antes de poder facturar. Columna «Factura»: enlaza a la factura parcial ya emitida, si existe.' },
  { sel: '#go-cert-region tbody tr:first-child [title="Certificado PDF"]', title: 'Certificado PDF', text: 'Descarga el documento de certificación en PDF, listo para justificar el avance ante el cliente o la dirección facultativa.' },
  { sel: '#go-cert-region tbody tr:first-child [title^="Documentación"]', title: 'Documentación justificativa', text: 'Adjunta fotos, actas de replanteo o mediciones que respalden el % certificado. El número junto al clip indica cuántos documentos hay ya adjuntos.' },
  { sel: '#go-cert-region tbody tr:first-child [title^="Aprobar"]', title: 'Aprobar certificación', text: 'Registra tu aprobación. Hasta que se alcancen las 2 aprobaciones requeridas, la certificación no puede facturarse.' },
  { sel: '#go-cert-region tbody tr:first-child [title="Emitir factura parcial"]', title: 'Emitir factura parcial', text: 'Una vez aprobada, genera automáticamente una factura emitida al cliente por el valor certificado (+IVA), y programa su cobro previsto en Tesorería.' },
  { sel: '#gobf-guide-cert-nueva', title: 'Nueva certificación', text: 'Da de alta una certificación indicando la obra, la fase/hito, el % completado, el valor certificado y las evidencias que lo respaldan.' },
  { sel: '#gobf-guide-cert-export', title: 'Exportar', text: 'Descarga el listado de certificaciones (con los filtros aplicados) en Excel o PDF.' }
];
</script>
<?= gobf_guide_engine_js() ?>
<?= gob_shared_js() ?>
<script data-fragment-script="go-certificaciones">
(function () {
  if (window.__goCertInit) return; window.__goCertInit = true;
  var URL = 'router.php?view=gobf_certificaciones';
  function modal() { return document.getElementById('go-cert-modal'); }
  function form()  { return document.getElementById('go-cert-form'); }
  function clearErrs() { form().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }
  window.goCert = {
    close: function () { modal().classList.add('hidden'); },
    nueva: function () {
      var f = form(); f.reset(); clearErrs(); f.querySelector('[name=id]').value = '';
      document.getElementById('go-cert-modal-title').textContent = 'Nueva certificación';
      modal().classList.remove('hidden'); if (window.lucide) lucide.createIcons();
    },
    edit: function (d) {
      var f = form(); f.reset(); clearErrs();
      ['id','obra_id','fase','pct_completado','importe','evidencias','fecha'].forEach(function (k) {
        if (f.elements[k] && d[k] != null) f.elements[k].value = d[k];
      });
      document.getElementById('go-cert-modal-title').textContent = 'Editar certificación';
      modal().classList.remove('hidden'); if (window.lucide) lucide.createIcons();
    },
    submit: function (e) {
      e.preventDefault(); clearErrs();
      gobPost(URL + '&action=gobf_cert_save', new FormData(form()), function (j) {
        if (j && j.ok) { goCert.close(); gobReload('#go-cert-region'); }
        else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
          var p = form().querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
        });
      });
      return false;
    },
    facturar: function (id, num, importe) {
      gobConfirm('Se emitirá la factura parcial de <strong>' + num + '</strong> por base ' + importe + ' (+IVA), ligada a la certificación, con su cobro previsto en tesorería.', function () {
        gobPost(URL + '&action=gobf_cert_facturar', { id: id }, function (j) { if (j && j.ok !== false) gobReload('#go-cert-region'); });
      }, { danger: false, title: 'Emitir factura parcial', okLabel: 'Emitir factura' });
    },
    aprobar: function (id, num) {
      gobConfirm('Registrarás tu aprobación de <strong>' + num + '</strong>. Se requieren 2 aprobaciones de usuarios distintos antes de poder facturarla.', function () {
        gobPost(URL + '&action=gobf_cert_aprobar', { id: id }, function (j) { gobReload('#go-cert-region'); });
      }, { danger: false, title: 'Aprobar certificación', okLabel: 'Aprobar' });
    },
    del: function (id, num) {
      gobConfirm('Se eliminará la certificación <strong>' + num + '</strong>. Esta acción no se puede deshacer.', function () {
        gobPost(URL + '&action=gobf_cert_delete', { id: id }, function (j) { if (j && j.ok !== false) gobReload('#go-cert-region'); });
      }, { title: '¿Eliminar certificación?' });
    },
    docs: function (id, num) {
      document.getElementById('go-certdoc-title').textContent = 'Documentación · ' + num;
      document.getElementById('go-certdoc-form').elements['certificacion_id'].value = id;
      document.getElementById('go-certdoc-modal').classList.remove('hidden');
      if (window.lucide) lucide.createIcons();
      goCert.loadDocs(id);
    },
    closeDocs: function () { document.getElementById('go-certdoc-modal').classList.add('hidden'); },
    loadDocs: function (id) {
      var box = document.getElementById('go-certdoc-list');
      box.innerHTML = '<span class="text-secondary text-[12px]">Cargando…</span>';
      var fd = new FormData(); fd.append('certificacion_id', id);
      fetch(URL + '&action=gobf_certdoc_list&ajax=1', { method: 'POST', body: fd, headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (!j || !j.ok) { box.innerHTML = '<span class="text-red-600 text-[12px]">' + ((j && j.msg) || 'Error al cargar documentos.') + '</span>'; return; }
          if (!j.docs.length) { box.innerHTML = '<p class="text-[12px] text-secondary">Sin documentación adjunta todavía.</p>'; return; }
          box.innerHTML = j.docs.map(function (d) {
            return '<div class="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg border border-slate-200 text-[12px]">'
              + '<div class="min-w-0"><span class="font-medium">' + d.nombre + '</span> <span class="text-secondary">v' + d.version + ' · ' + d.tipo_label + '</span>'
              + (d.notas ? '<span class="block text-[10.5px] text-secondary truncate">' + d.notas + '</span>' : '') + '</div>'
              + '<div class="flex items-center gap-1 shrink-0 text-secondary">' + d.fecha_fmt
              + (d.file_name ? ' <span title="' + d.file_name + '"><i data-lucide="paperclip" class="w-3 h-3 inline"></i></span>' : '')
              + ' <button type="button" onclick="goCert.deleteDoc(' + d.id + ',' + id + ')" class="text-red-500 hover:text-red-700" title="Eliminar"><i data-lucide="trash-2" class="w-3 h-3"></i></button></div></div>';
          }).join('');
          if (window.lucide) lucide.createIcons();
        })
        .catch(function () { box.innerHTML = '<span class="text-red-600 text-[12px]">Error de red.</span>'; });
    },
    uploadDoc: function (e) {
      e.preventDefault();
      var form = document.getElementById('go-certdoc-form');
      var certId = form.elements['certificacion_id'].value;
      gobPost(URL + '&action=gobf_certdoc_save', new FormData(form), function (j) {
        if (j && j.ok) { form.reset(); form.elements['certificacion_id'].value = certId; goCert.loadDocs(certId); gobReload('#go-cert-region'); }
      });
      return false;
    },
    deleteDoc: function (docId, certId) {
      gobConfirm('¿Eliminar este documento?', function () {
        gobPost(URL + '&action=gobf_certdoc_delete', { id: docId }, function (j) { goCert.loadDocs(certId); gobReload('#go-cert-region'); });
      }, { title: '¿Eliminar documento?' });
    }
  };
})();
</script>
