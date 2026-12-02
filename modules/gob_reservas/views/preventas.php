<?php
/**
 * NEX Obras · gob_reservas (Preventas y reservas) — PREVENTAS y reservas con señal (gob_preventas).
 * Listado con búsqueda en vivo (?partial=table sobre #gobr-pv-region), KPIs,
 * filtros estado/forma de pago con chips, export y modal de alta/edición
 * (gobr_preventa_save: cliente + señal > 0). Acciones por fila: confirmar/cancelar
 * (gobr_preventa_estado), contrato preliminar PDF con datos de empresa de
 * gob_settings (gobr_preventa_contrato, target _blank) y eliminar. Si llega
 * ?nuevo=1&opp=N&cliente=N (flujo «ganada» del pipeline) abre el modal
 * prellenado. Recordatorio: pendientes de más de 14 días marcadas en ámbar.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
gob_require('ver');

// Hermanos de la suite (BUILD_SPEC §2): la vista degrada sin ellos
$hasOpp = gob_table_exists($pdo, 'gob_oportunidades');   // gob_seguimientos
$has360 = gob_module_active('gob_clientes360');          // enlaces al 360

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$urlFn = fn(array $over = [], array $remove = []) => gob_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

// ── Filtros → WHERE + chips ───────────────────────────────────────────────────
$where = '1=1'; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $qCols = $hasOpp ? '(c.name LIKE ? OR p.condiciones LIKE ? OR o.nombre LIKE ?)' : '(c.name LIKE ? OR p.condiciones LIKE ?)';
    $where .= ' AND ' . $qCols;
    for ($i = 0; $i < ($hasOpp ? 3 : 2); $i++) $params[] = "%$q%";
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$est = (string)($_GET['est'] ?? '');
if (isset(gobr_estados_preventa()[$est])) { $where .= ' AND p.estado = ?'; $params[] = $est; $chips[] = ['k' => 'est', 'label' => 'Estado: ' . gobr_estados_preventa()[$est]['label']]; }
$fp = (string)($_GET['fp'] ?? '');
if (isset(gob_formas_pago()[$fp])) { $where .= ' AND p.forma_pago = ?'; $params[] = $fp; $chips[] = ['k' => 'fp', 'label' => 'Pago: ' . gob_formas_pago()[$fp]['label']]; }

// ── Orden + paginación ────────────────────────────────────────────────────────
[$sortCol, $sortDir] = gob_sort('fecha', 'desc');
$sortMap = ['cliente' => 'c.name', 'importe' => 'p.importe_senal', 'estado' => 'p.estado', 'fecha' => 'p.fecha'];
$orderBy = ($sortMap[$sortCol] ?? 'p.fecha') . ' ' . $sortDir;
$perPage = gob_per_page();
$oppCol  = $hasOpp ? 'o.nombre AS oportunidad' : 'NULL AS oportunidad';
$oppJoin = $hasOpp ? 'LEFT JOIN gob_oportunidades o ON o.id = p.oportunidad_id' : '';
$stc = $pdo->prepare("SELECT COUNT(*) FROM gob_preventas p LEFT JOIN clients c ON c.id=p.client_id $oppJoin WHERE $where");
$stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = gob_paginate($total, $perPage);
$st = $pdo->prepare("SELECT p.*, c.name AS cliente, $oppCol
                       FROM gob_preventas p
                       LEFT JOIN clients c ON c.id = p.client_id
                       $oppJoin
                      WHERE $where ORDER BY $orderBy, p.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();

// ── KPIs ──────────────────────────────────────────────────────────────────────
$kPend = (int)$pdo->query("SELECT COUNT(*) FROM gob_preventas WHERE estado='pendiente'")->fetchColumn();
$kConf = (int)$pdo->query("SELECT COUNT(*) FROM gob_preventas WHERE estado='confirmada'")->fetchColumn();
$kSenal = (float)$pdo->query("SELECT COALESCE(SUM(importe_senal),0) FROM gob_preventas WHERE estado!='cancelada'")->fetchColumn();
$kSinContrato = (int)$pdo->query("SELECT COUNT(*) FROM gob_preventas WHERE contrato_generado=0 AND estado!='cancelada'")->fetchColumn();

$clientesOpt = gob_clients_options();
// Integración real con Seguimientos (gob_oportunidades): nombre + cliente +
// importe estimado en la etiqueta, abiertas primero, y client_id expuesto
// como data-attr para que el JS filtre por el cliente elegido en el modal.
$oppsOpt = [];
if ($hasOpp) { // gob_oportunidades es de gob_seguimientos: sin él, select vacío («—»)
    try {
        $stOpp = $pdo->query("SELECT o.id, o.nombre, o.importe_estimado, o.client_id, o.estado, c.name AS cliente_nombre
                                 FROM gob_oportunidades o
                                 LEFT JOIN clients c ON c.id = o.client_id
                                WHERE o.estado != 'perdida'
                                ORDER BY (o.estado = 'abierta') DESC, o.id DESC");
        foreach ($stOpp as $r) {
            $label = (string)$r['nombre'] . ' · ' . (string)($r['cliente_nombre'] ?? 'sin cliente') . ' · ' . gob_money($r['importe_estimado']);
            $oppsOpt[(int)$r['id']] = ['label' => $label, 'client_id' => (int)($r['client_id'] ?? 0)];
        }
    } catch (Throwable $e) { $oppsOpt = []; }
}

// Prefill del modal desde el flujo «ganada» del pipeline
$autoNuevo   = !empty($_GET['nuevo']);
$autoOpp     = (int)($_GET['opp'] ?? 0);
$autoCliente = (int)($_GET['cliente'] ?? 0);
if ($autoOpp > 0 && $autoCliente <= 0 && $hasOpp) {
    try {
        $o = gob_fetch('gob_oportunidades', $autoOpp);
        if ($o && !empty($o['client_id'])) $autoCliente = (int)$o['client_id'];
    } catch (Throwable $e) { /* sin hermano no hay prefill de cliente */ }
}

ob_start(); ?>
<div id="gobr-pv-region" data-url="<?= s($urlFn()) ?>">
  <div id="gobr-guide-kpis"><?= gob_kpis([
      ['label' => 'Reservas pendientes',  'value' => $kPend, 'color' => 'amber',   'icon' => 'hourglass', 'url' => $urlFn(['est' => 'pendiente', 'p' => 1], ['q', 'fp'])],
      ['label' => 'Confirmadas',          'value' => $kConf, 'color' => 'emerald', 'icon' => 'badge-check', 'url' => $urlFn(['est' => 'confirmada', 'p' => 1], ['q', 'fp'])],
      ['label' => 'Señales acumuladas',   'value' => gob_money($kSenal), 'color' => 'indigo', 'icon' => 'euro', 'sub' => 'Sin contar canceladas'],
      ['label' => 'Sin contrato generado', 'value' => $kSinContrato, 'color' => 'orange', 'icon' => 'file-x'],
  ], '#gobr-pv-region', 'outerHTML') ?></div>

  <?= gob_chips($chips, $urlFn, '#gobr-pv-region', 'router.php?view=gobr_preventas') ?>

  <div id="gobr-guide-tabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= gob_th('cliente', 'Cliente', $sortCol, $sortDir, $urlFn, '#gobr-pv-region') ?>
        <?= gob_th_plain('Oportunidad') ?>
        <?= gob_th_plain('Condiciones') ?>
        <?= gob_th('importe', 'Señal', $sortCol, $sortDir, $urlFn, '#gobr-pv-region') ?>
        <?= gob_th_plain('Forma de pago') ?>
        <?= gob_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#gobr-pv-region') ?>
        <?= gob_th('fecha', 'Fecha', $sortCol, $sortDir, $urlFn, '#gobr-pv-region') ?>
        <?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo gob_empty(8, 'No hay preventas que coincidan con los filtros.', 'file-x'); ?>
        <?php foreach ($rows as $r):
            $diasPend = $r['estado'] === 'pendiente' ? max(0, (int)floor((time() - (strtotime((string)$r['fecha']) ?: time())) / 86400)) : 0;
            $recordar = $diasPend > 14;
            $json = s(json_encode(array_intersect_key($r, array_flip(['id', 'oportunidad_id', 'client_id', 'condiciones', 'importe_senal', 'forma_pago', 'estado', 'fecha'])), JSON_UNESCAPED_UNICODE)); ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40 <?= $r['estado'] === 'cancelada' ? 'opacity-60' : '' ?>">
          <td class="px-3 py-2">
            <?php if ($has360): // ficha 360 del cliente (gob_clientes360): enlace solo si está ?>
            <a href="router.php?view=gobcl_cliente_detalle&id=<?= (int)$r['client_id'] ?>" hx-get="router.php?view=gobcl_cliente_detalle&id=<?= (int)$r['client_id'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               class="flex items-center gap-2 font-semibold text-primary hover:text-indigo-600"><?= gob_avatar((string)($r['cliente'] ?? '?')) ?><?= s((string)($r['cliente'] ?? '—')) ?></a>
            <?php else: ?>
            <span class="flex items-center gap-2 font-semibold text-primary"><?= gob_avatar((string)($r['cliente'] ?? '?')) ?><?= s((string)($r['cliente'] ?? '—')) ?></span>
            <?php endif; ?>
          </td>
          <td class="px-3 py-2 text-secondary text-[12px] max-w-[180px] truncate"><?= s((string)($r['oportunidad'] ?: '—')) ?></td>
          <td class="px-3 py-2 text-secondary text-[12px] max-w-[240px] truncate" title="<?= s((string)($r['condiciones'] ?? '')) ?>"><?= s((string)($r['condiciones'] ?: '—')) ?></td>
          <td class="px-3 py-2 font-bold tabular-nums"><?= s(gob_money($r['importe_senal'])) ?></td>
          <td class="px-3 py-2"><?= gob_badge(gob_formas_pago(), $r['forma_pago']) ?></td>
          <td class="px-3 py-2">
            <div class="flex items-center gap-1.5"><?= gob_badge(gobr_estados_preventa(), $r['estado']) ?>
            <?php if ($recordar): ?><span class="<?= s(ui_badge_classes('warning', 'soft', 'xs')) ?>" title="Recordatorio: pendiente desde hace <?= $diasPend ?> días"><i data-lucide="bell-ring" class="w-3 h-3"></i><?= $diasPend ?> d</span><?php endif; ?></div>
          </td>
          <td class="px-3 py-2 text-secondary text-[11.5px]"><?= s(gob_date_es($r['fecha'])) ?></td>
          <td class="px-3 py-2">
            <div class="flex items-center justify-end gap-0.5">
              <a href="router.php?view=gobr_preventas&action=gobr_preventa_contrato&id=<?= (int)$r['id'] ?>" hx-boost="false" target="_blank"
                 onclick="setTimeout(function () { gobReload('#gobr-pv-region'); }, 800)"
                 class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"
                 title="<?= (int)$r['contrato_generado'] === 1 ? 'Contrato ya generado · volver a abrir' : 'Generar contrato preliminar (PDF): solo genera el documento, no confirma la reserva' ?>"><i data-lucide="<?= (int)$r['contrato_generado'] === 1 ? 'file-check-2' : 'file-signature' ?>" class="w-4 h-4"></i></a>
              <?php if ($r['estado'] === 'pendiente'): ?>
              <button type="button" onclick="gobrPvRecordatorio(<?= (int)$r['id'] ?>, '<?= s(addslashes((string)($r['cliente'] ?? ''))) ?>')" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>" title="Enviar recordatorio de cobro de la señal"><i data-lucide="bell-plus" class="w-4 h-4"></i></button>
              <button type="button" onclick="gobrPvEstado(<?= (int)$r['id'] ?>, 'confirmada')" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>" title="Confirmar reserva (cambia el estado; no genera el contrato)"><i data-lucide="check-circle-2" class="w-4 h-4"></i></button>
              <?php endif; ?>
              <?php if ($r['estado'] !== 'cancelada'): ?>
              <button type="button" onclick="gobrPvEstado(<?= (int)$r['id'] ?>, 'cancelada')" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>" title="Cancelar reserva"><i data-lucide="ban" class="w-4 h-4"></i></button>
              <?php else: ?>
              <button type="button" onclick="gobrPvEstado(<?= (int)$r['id'] ?>, 'pendiente')" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>" title="Reactivar como pendiente"><i data-lucide="rotate-ccw" class="w-4 h-4"></i></button>
              <?php endif; ?>
              <button type="button" onclick='gobrPvEdit(<?= $json ?>)' class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>" title="Editar"><i data-lucide="pencil" class="w-4 h-4"></i></button>
              <button type="button" onclick="gobrPvDelete(<?= (int)$r['id'] ?>, '<?= s(addslashes((string)($r['cliente'] ?? ''))) ?>')" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>" title="Eliminar"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= gob_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#gobr-pv-region', 'preventas') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="gob_reservas">
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('file-signature', 'Preventas y reservas', 'Reservas con señal, contrato preliminar y recordatorios',
        '<span id="gobr-guide-export">' . gob_export_menu('router.php?view=gobr_preventas&action=gobr_preventa_export', array_intersect_key($_GET, array_flip(['q', 'est', 'fp']))) . '</span>'
        . '<button type="button" id="gobr-guide-plantilla" onclick="gobrPvTplOpen()" class="' . s(ui_button_classes('secondary', 'sm')) . ' inline-flex"><i data-lucide="file-cog" class="w-3.5 h-3.5"></i>Plantilla de contrato</button>'
        . '<button type="button" id="gobr-guide-nueva" onclick="gobrPvNew()" class="' . s(ui_button_classes('primary', 'sm')) . ' inline-flex"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva preventa</button>'
        . gobr_guide_button('preventas')) ?>
  <div id="gobr-guide-gear" class="flex justify-end -mt-2 mb-3"><?= gob_catalog_gear('gob_reservas') ?></div>

  <form id="gobr-guide-filtros" hx-get="router.php?view=gobr_preventas" hx-target="#gobr-pv-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-4">
    <input type="hidden" name="partial" value="table">
    <div class="relative flex-1 min-w-[220px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"></i>
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar por cliente, oportunidad o condiciones…"
             class="<?= s(ui_field_classes('text', 'sm')) ?>" style="padding-left:38px">
    </div>
    <select name="est" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>">
      <option value="">Estado: todos</option>
      <?php foreach (gobr_estados_preventa() as $k => $v): ?><option value="<?= $k ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <select name="fp" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>">
      <option value="">Forma de pago: todas</option>
      <?php foreach (gob_formas_pago() as $k => $v): ?><option value="<?= $k ?>" <?= $fp === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>

  <!-- Modal alta/edición de preventa -->
  <div id="gobr-pv-modal" class="hidden fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-2xl w-full my-8">
      <form hx-boost="false" id="gobr-pv-form" class="p-5" onsubmit="return gobrPvSubmit(event)">
        <input type="hidden" name="id">
        <div class="flex items-center justify-between mb-4">
          <h3 id="gobr-pv-modal-title" class="text-[15px] font-bold text-slate-900">Nueva preventa</h3>
          <button type="button" onclick="gobrPvClose()" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div><?= gob_label('Cliente', true) ?>
            <select name="client_id" id="gobr-pv-client" onchange="window.gobrPvFilterOpp && window.gobrPvFilterOpp()" class="<?= s(ui_field_classes('select', 'sm')) ?>">
              <option value="">Selecciona cliente…</option>
              <?php foreach ($clientesOpt as $cid => $cn): ?><option value="<?= (int)$cid ?>"><?= s($cn) ?></option><?php endforeach; ?>
            </select><p data-err="client_id" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Oportunidad ligada') ?>
            <?php if ($hasOpp): ?>
            <select name="oportunidad_id" id="gobr-pv-opp" class="<?= s(ui_field_classes('select', 'sm')) ?>">
              <option value="">Sin oportunidad</option>
              <?php foreach ($oppsOpt as $oid => $o): ?><option value="<?= (int)$oid ?>" data-client="<?= (int)$o['client_id'] ?>"><?= s($o['label']) ?></option><?php endforeach; ?>
            </select>
            <p class="<?= s(ui_field_help_classes('sm')) ?>">Solo se muestran oportunidades abiertas o ganadas del pipeline (Seguimientos). Al elegir cliente se filtran las suyas primero.</p>
            <?php else: // gob_seguimientos ausente: select vacío deshabilitado ?>
            <select name="oportunidad_id" disabled class="<?= s(ui_field_classes('select', 'sm')) ?>">
              <option value="">—</option>
            </select>
            <p class="<?= s(ui_field_help_classes('sm')) ?>">Instala Seguimientos comerciales para ligar oportunidades.</p>
            <?php endif; ?>
            </div>
          <div class="md:col-span-2"><?= gob_label('Condiciones de la reserva') ?><textarea name="condiciones" rows="3" placeholder="Condiciones particulares, plazos, acabados acordados…" class="<?= s(ui_field_classes('textarea', 'sm')) ?>"></textarea></div>
          <div><?= gob_label('Importe de la señal (€)', true) ?><input name="importe_senal" inputmode="decimal" placeholder="0,00" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="importe_senal" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Forma de pago') ?><select name="forma_pago" class="<?= s(ui_field_classes('select', 'sm')) ?>"><?php foreach (gob_formas_pago() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select></div>
          <div><?= gob_label('Fecha') ?><input name="fecha" type="date" value="<?= date('Y-m-d') ?>" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= gob_label('Estado') ?><select name="estado" class="<?= s(ui_field_classes('select', 'sm')) ?>"><?php foreach (gobr_estados_preventa() as $k => $v): ?><option value="<?= $k ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select></div>
        </div>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="gobrPvClose()" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Guardar preventa</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal de plantilla editable del bloque "Objeto de la reserva" del contrato -->
  <div id="gobr-pv-tpl-modal" class="hidden fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-2xl w-full my-8">
      <form hx-boost="false" id="gobr-pv-tpl-form" class="p-5" onsubmit="return gobrPvTplSubmit(event)">
        <div class="flex items-center justify-between mb-4">
          <h3 class="text-[15px] font-bold text-slate-900">Plantilla de contrato · objeto de la reserva</h3>
          <button type="button" onclick="gobrPvTplClose()" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <p class="text-[12px] text-secondary mb-2">Texto del bloque «1 · Objeto de la reserva» del contrato preliminar (PDF). Usa los placeholders y se sustituyen por los datos reales de cada reserva al generar el documento. Las condiciones comerciales generales y el aviso legal se editan en Configuración &gt; Datos de empresa.</p>
        <div class="flex flex-wrap gap-1.5 mb-2">
          <?php foreach (['{{cliente}}', '{{empresa}}', '{{importe}}', '{{fecha}}', '{{proyecto}}'] as $ph): ?>
          <code class="px-1.5 py-0.5 rounded bg-slate-100 text-[11px] text-slate-600"><?= s($ph) ?></code>
          <?php endforeach; ?>
        </div>
        <textarea name="plantilla" rows="6" required class="<?= s(ui_field_classes('textarea', 'sm')) ?>"><?= s(gobr_plantilla_contrato_get()) ?></textarea>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="gobrPvTplClose()" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Guardar plantilla</button>
        </div>
      </form>
    </div>
  </div>
</div>
<script data-fragment-script="gobr-guide-steps-preventas">
window.gobrGuideSteps = window.gobrGuideSteps || {};
window.gobrGuideSteps.preventas = [
  { sel: null, title: 'Preventas y reservas', text: 'Aquí registras las reservas de un proyecto con señal de dinero a cuenta: desde la reserva hasta que se confirma (o se cancela), con su contrato preliminar y recordatorio de cobro si tarda en confirmarse.' },
  { sel: '#gobr-guide-kpis', title: 'Indicadores rápidos (KPIs)', text: 'Reservas pendientes de confirmar, confirmadas, el total de señales acumuladas (sin contar las canceladas) y cuántas reservas aún no tienen su contrato preliminar generado. Haz clic en «Pendientes» o «Confirmadas» para filtrar la tabla directamente.' },
  { sel: '#gobr-guide-filtros', title: 'Buscador y filtros', text: 'Busca por cliente, oportunidad o condiciones de la reserva, y combina con el estado (pendiente/confirmada/cancelada) o la forma de pago. La tabla se actualiza sola, sin recargar la página.' },
  { sel: '#gobr-guide-tabla', title: 'Listado de reservas', text: 'Cada columna ordenable con un clic en su cabecera. Un aviso ámbar con una campana indica que la reserva lleva más de 14 días pendiente sin confirmar: es el momento de reclamar el cobro de la señal.' },
  { sel: '#gobr-guide-tabla tbody tr:first-child td:last-child', title: 'Acciones de la fila', text: 'El icono del documento genera (o vuelve a abrir) el contrato preliminar en PDF: solo crea el documento, NO confirma la reserva. La campana envía un recordatorio de cobro. El check confirma la reserva, la prohibición (⊘) la cancela (o la reactiva como pendiente si ya estaba cancelada), el lápiz edita y la papelera elimina de forma permanente.' },
  { sel: '#gobr-guide-nueva', title: 'Nueva preventa', text: 'Da de alta una reserva: cliente, importe de la señal, forma de pago y, si tienes el módulo de Seguimientos comerciales, la oportunidad del pipeline a la que corresponde. Si llegas aquí desde el pipeline (una oportunidad marcada como «ganada»), el formulario se abre ya prellenado.' },
  { sel: '#gobr-guide-plantilla', title: 'Plantilla de contrato', text: 'Edita el texto del bloque «Objeto de la reserva» del contrato preliminar en PDF, usando placeholders como {{cliente}}, {{empresa}} o {{importe}} que se sustituyen automáticamente por los datos reales de cada reserva al generar el documento. Las condiciones comerciales generales y el aviso legal se editan en Configuración &gt; Datos de empresa.' },
  { sel: '#gobr-guide-export', title: 'Exportar', text: 'Descarga el listado de reservas, con los filtros aplicados, en Excel, CSV o PDF.' },
  { sel: '#gobr-guide-gear', title: 'Configuración del módulo', text: 'El engranaje abre los ajustes internos de Preventas y reservas: catálogos, integraciones con otros módulos y opciones avanzadas.' }
];
</script>
<?= gobr_guide_engine_js() ?>
<?= gob_shared_js() ?>
<script data-fragment-script="gobr-preventas">
(function () {
  var AUTO = <?= json_encode($autoNuevo ? ['opp' => $autoOpp, 'cliente' => $autoCliente] : null) ?>;

  if (!window.__gobrPvInit) {
    window.__gobrPvInit = true;
    var URL = 'router.php?view=gobr_preventas';

    function modal() { return document.getElementById('gobr-pv-modal'); }
    function form()  { return document.getElementById('gobr-pv-form'); }
    function clearErrs() { form().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }

    // Filtra el desplegable de oportunidades a las del cliente seleccionado
    // (las demás quedan ocultas, salvo la ya elegida, para no perder el valor).
    window.gobrPvFilterOpp = function () {
      var oppSel = document.getElementById('gobr-pv-opp');
      if (!oppSel) return;
      var cid = (document.getElementById('gobr-pv-client') || {}).value || '';
      var current = oppSel.value;
      Array.prototype.forEach.call(oppSel.options, function (opt) {
        if (!opt.value) { opt.hidden = false; return; }
        var oc = opt.getAttribute('data-client') || '';
        opt.hidden = !!cid && oc !== cid && opt.value !== current;
      });
    };

    window.gobrPvClose = function () { modal().classList.add('hidden'); };
    window.gobrPvNew = function (pre) {
      var f = form(); f.reset(); f.elements['id'].value = '';
      f.elements['fecha'].value = new Date().toISOString().slice(0, 10);
      if (pre) {
        if (pre.cliente) f.elements['client_id'].value = pre.cliente;
        if (pre.opp) f.elements['oportunidad_id'].value = pre.opp;
      }
      document.getElementById('gobr-pv-modal-title').textContent = 'Nueva preventa';
      clearErrs(); modal().classList.remove('hidden');
      window.gobrPvFilterOpp();
      if (window.lucide) lucide.createIcons();
    };
    window.gobrPvEdit = function (d) {
      var f = form(); f.reset(); clearErrs();
      ['id', 'oportunidad_id', 'client_id', 'condiciones', 'importe_senal', 'forma_pago', 'estado', 'fecha'].forEach(function (k) {
        if (f.elements[k] && d[k] != null) f.elements[k].value = d[k];
      });
      document.getElementById('gobr-pv-modal-title').textContent = 'Editar preventa';
      modal().classList.remove('hidden');
      window.gobrPvFilterOpp();
      if (window.lucide) lucide.createIcons();
    };
    window.gobrPvSubmit = function (e) {
      e.preventDefault();
      clearErrs();
      gobPost(URL + '&action=gobr_preventa_save', new FormData(form()), function (j) {
        if (j && j.ok) { gobrPvClose(); gobReload('#gobr-pv-region'); }
        else if (j && j.errors) Object.keys(j.errors).forEach(function (k) {
          var p = form().querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); }
        });
      });
      return false;
    };
    window.gobrPvEstado = function (id, estado) {
      var run = function () {
        gobPost(URL + '&action=gobr_preventa_estado', { id: id, estado: estado }, function (j) { if (j && j.ok) gobReload('#gobr-pv-region'); });
      };
      if (estado === 'cancelada') gobConfirm('Se cancelará la reserva (la señal deja de contar en los KPIs).', run, { title: '¿Cancelar preventa?' });
      else run();
    };
    window.gobrPvRecordatorio = function (id, name) {
      gobConfirm('Se registrará el envío de un recordatorio de cobro de señal a <strong>' + name + '</strong>.', function () {
        gobPost(URL + '&action=gobr_preventa_recordatorio', { id: id }, function (j) {
          if (j && j.ok) { gobToast(j.msg, 'success'); gobReload('#gobr-pv-region'); }
          else if (j) gobToast(j.msg || 'No se pudo registrar el recordatorio.', 'error');
        });
      }, { title: 'Enviar recordatorio de cobro' });
    };
    window.gobrPvDelete = function (id, name) {
      gobConfirm('Se eliminará la preventa de <strong>' + name + '</strong> de forma permanente.', function () {
        gobPost(URL + '&action=gobr_preventa_delete', { id: id }, function (j) { if (j && j.ok) gobReload('#gobr-pv-region'); });
      }, { title: '¿Eliminar preventa?' });
    };

    window.gobrPvTplOpen = function () {
      document.getElementById('gobr-pv-tpl-modal').classList.remove('hidden');
      if (window.lucide) lucide.createIcons();
    };
    window.gobrPvTplClose = function () { document.getElementById('gobr-pv-tpl-modal').classList.add('hidden'); };
    window.gobrPvTplSubmit = function (e) {
      e.preventDefault();
      gobPost(URL + '&action=gobr_preventa_plantilla_save', new FormData(document.getElementById('gobr-pv-tpl-form')), function (j) {
        if (j && j.ok) { gobToast(j.msg, 'success'); gobrPvTplClose(); }
        else if (j) gobToast(j.msg || 'No se pudo guardar la plantilla.', 'error');
      });
      return false;
    };
  }

  // Auto-apertura desde el pipeline (?nuevo=1&opp=N&cliente=N)
  if (AUTO) { setTimeout(function () { window.gobrPvNew(AUTO); }, 50); }
})();
</script>
