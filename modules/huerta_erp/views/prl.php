<?php
/**
 * Grupo Huerta · D5 RRHH — EPIs y formación PRL.
 * Formaciones de Prevención de Riesgos Laborales con caducidad (alerta ≤30 días
 * con chip cuenta atrás) y registro de EPIs entregados a la plantilla. CRUD de
 * formación (prl_save/prl_delete) y de EPIs (epi_save/epi_delete). Filtros por
 * trabajador y estado, export.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
hue_require('ver');

$flash = $module_action_result ?? null;

$trabOpts = $pdo->query("SELECT id, nombre FROM hue_trabajadores ORDER BY nombre")->fetchAll(PDO::FETCH_KEY_PAIR);
$trab = (int)($_GET['trab'] ?? 0);
$est  = (string)($_GET['est'] ?? '');

// ── PRL: formaciones (filtro trabajador/estado) ──────────────────────────────
$w = '1=1'; $p = [];
if ($trab > 0) { $w .= ' AND r.trabajador_id = ?'; $p[] = $trab; }
if (isset(hue_estados_prl()[$est])) { $w .= ' AND r.estado = ?'; $p[] = $est; }
$st = $pdo->prepare("SELECT r.*, t.nombre AS trab_nombre FROM hue_prl r
                     LEFT JOIN hue_trabajadores t ON t.id = r.trabajador_id
                     WHERE $w ORDER BY date(r.fecha_caducidad) IS NULL, date(r.fecha_caducidad) ASC LIMIT 200");
$st->execute($p);
$prl = $st->fetchAll();

// ── EPIs entregados (filtro trabajador) ──────────────────────────────────────
$we = '1=1'; $pe = [];
if ($trab > 0) { $we .= ' AND e.trabajador_id = ?'; $pe[] = $trab; }
$stE = $pdo->prepare("SELECT e.*, t.nombre AS trab_nombre FROM hue_epis e
                      LEFT JOIN hue_trabajadores t ON t.id = e.trabajador_id
                      WHERE $we ORDER BY date(e.fecha_entrega) DESC, e.id DESC LIMIT 100");
$stE->execute($pe);
$epis = $stE->fetchAll();

// KPIs
$kVig = (int)$pdo->query("SELECT COUNT(*) FROM hue_prl WHERE estado='vigente'")->fetchColumn();
$kCad = (int)$pdo->query("SELECT COUNT(*) FROM hue_prl WHERE estado='caducada' OR (fecha_caducidad IS NOT NULL AND date(fecha_caducidad) < " . hue_sql_today($pdo) . ")")->fetchColumn();
$kPronto = (int)$pdo->query("SELECT COUNT(*) FROM hue_prl WHERE fecha_caducidad IS NOT NULL AND date(fecha_caducidad) >= " . hue_sql_today($pdo) . " AND date(fecha_caducidad) <= " . hue_sql_date_add_days($pdo, 30) . "")->fetchColumn();
$kEpi = (int)$pdo->query("SELECT COUNT(*) FROM hue_epis")->fetchColumn();
?>
<div data-module-root="huerta_erp" x-data>
  <?= hue_flash_toast($flash) ?><?= hue_saved_toast() ?>
  <?= hue_page_header('shield-check', 'PRL / EPI', 'Prevención de riesgos: formaciones con caducidad (alerta ≤30 días) y EPIs entregados',
        hue_export_menu('router.php?view=hue_prl&action=prl_export', ['trab' => $trab, 'est' => $est])
        . '<button type="button" aria-haspopup="dialog" aria-controls="hue-epi-modal" onclick="hueEpiNew()" class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="shield" class="w-3.5 h-3.5"></i>Entregar EPI</button>'
        . '<button type="button" aria-haspopup="dialog" aria-controls="hue-prl-modal" onclick="huePrlNew()" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva formación</button>') ?>

  <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3 mb-4">
    <?php foreach ([
        ['id' => 'prl_vigentes', 'label' => 'Formaciones vigentes', 'value' => $kVig, 'tone' => $kVig > 0 ? 'success' : 'neutral', 'url' => 'router.php?view=hue_prl&est=vigente'],
        ['id' => 'prl_caducan_pronto', 'label' => 'Caducan ≤30 días', 'value' => $kPronto, 'tone' => $kPronto > 0 ? 'warning' : 'neutral'],
        ['id' => 'prl_caducadas', 'label' => 'Caducadas', 'value' => $kCad, 'tone' => $kCad > 0 ? 'danger' : 'neutral', 'url' => 'router.php?view=hue_prl&est=caducada'],
        ['id' => 'prl_epis_entregados', 'label' => 'EPIs entregados', 'value' => $kEpi, 'tone' => 'neutral'],
    ] as $card):
        $coreKpiCard = ['id' => $card['id'], 'label' => $card['label'], 'value' => (string)$card['value'], 'tone' => $card['tone'], 'surface' => true, 'density' => 'compact'];
        if (!empty($card['url'])) {
            $coreKpiCard['href'] = '#';
            $coreKpiCard['hx'] = ['get' => $card['url'], 'target' => '#main-content', 'swap' => 'innerHTML', 'push_url' => true];
        }
        include __DIR__ . '/../../../views/partials/core_kpi_card.php';
    endforeach; unset($card, $coreKpiCard); ?>
  </div>

  <form hx-get="router.php?view=hue_prl" hx-target="#main-content" hx-swap="innerHTML"
        hx-trigger="change" class="flex flex-wrap items-center gap-2 mb-3">
    <select name="trab" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="0">Todos los trabajadores</option>
      <?php foreach ($trabOpts as $tid => $tn): ?><option value="<?= (int)$tid ?>" <?= $trab === (int)$tid ? 'selected' : '' ?>><?= s($tn) ?></option><?php endforeach; ?>
    </select>
    <select name="est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los estados</option>
      <?php foreach (hue_estados_prl() as $k => $v): ?><option value="<?= s($k) ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
  </form>

  <div class="grid grid-cols-1 lg:grid-cols-5 gap-4">
    <!-- Formaciones PRL -->
    <div class="lg:col-span-3 bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <div class="px-3.5 py-2.5 border-b border-secondary/10 bg-neutral/30"><p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="graduation-cap" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Formación PRL</p></div>
      <div class="overflow-x-auto"><table class="w-full text-[13px]">
        <thead class="bg-neutral/30 border-b border-secondary/10"><tr><?= hue_th_plain('Trabajador') ?><?= hue_th_plain('Formación') ?><?= hue_th_plain('Estado') ?><?= hue_th_plain('Caducidad') ?><?= hue_th_plain('', 'right') ?></tr></thead>
        <tbody>
          <?php if (!$prl) echo hue_empty(5, 'Sin formación PRL registrada.', 'graduation-cap'); ?>
          <?php foreach ($prl as $r):
              $json = s(json_encode($r, JSON_UNESCAPED_UNICODE)); ?>
          <tr class="border-b border-secondary/5 hover:bg-neutral/20">
            <td class="px-3 py-2 text-[12px] font-medium"><?= s((string)($r['trab_nombre'] ?? '—')) ?></td>
            <td class="px-3 py-2"><?= s((string)$r['formacion']) ?></td>
            <td class="px-3 py-2"><?= hue_badge(hue_estados_prl(), $r['estado']) ?></td>
            <td class="px-3 py-2"><?= hue_countdown_chip($r['fecha_caducidad']) ?></td>
            <td class="px-3 py-2 text-right whitespace-nowrap">
              <button type="button" aria-label="Editar formación PRL" aria-haspopup="dialog" aria-controls="hue-prl-modal" onclick='huePrlEdit(<?= $json ?>)' class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
              <button type="button" aria-label="Eliminar formación PRL" onclick="huePrlDelete(<?= (int)$r['id'] ?>)" class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>

    <!-- EPIs entregados -->
    <div class="lg:col-span-2 bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <div class="px-3.5 py-2.5 border-b border-secondary/10 bg-neutral/30"><p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="shield" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>EPIs entregados</p></div>
      <div class="overflow-x-auto max-h-[480px] overflow-y-auto"><table class="w-full text-[13px]">
        <thead class="bg-neutral/30 border-b border-secondary/10 sticky top-0"><tr><?= hue_th_plain('Trabajador') ?><?= hue_th_plain('EPI') ?><?= hue_th_plain('Entrega') ?><?= hue_th_plain('', 'right') ?></tr></thead>
        <tbody>
          <?php if (!$epis) echo hue_empty(4, 'Sin EPIs entregados.', 'shield-off'); ?>
          <?php foreach ($epis as $e): ?>
          <tr class="border-b border-secondary/5 hover:bg-neutral/20">
            <td class="px-3 py-2 text-[12px] font-medium"><?= s((string)($e['trab_nombre'] ?? '—')) ?></td>
            <td class="px-3 py-2 text-[12px]"><?= s((string)$e['epi']) ?></td>
            <td class="px-3 py-2 text-[11.5px] text-secondary whitespace-nowrap"><?= s(hue_date_es($e['fecha_entrega'])) ?></td>
            <td class="px-3 py-2 text-right"><button type="button" aria-label="Eliminar entrega de EPI" onclick="hueEpiDelete(<?= (int)$e['id'] ?>)" class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>
  </div>

  <!-- Modal formación PRL -->
  <div id="hue-prl-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" aria-labelledby="hue-prl-modal-title" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="hue-prl-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <form id="hue-prl-form" class="core-pines-modal__form" onsubmit="return huePrlSubmit(event)">
        <input type="hidden" name="id">
        <header class="core-pines-modal__header">
          <h3 id="hue-prl-modal-title" class="core-pines-modal__title">Nueva formación PRL</h3>
          <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar formación PRL" class="core-pines-modal__close"><i data-lucide="x" class="w-4 h-4"></i></button>
        </header>
        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2"><?= hue_label('Trabajador', true) ?><select name="trabajador_id" class="<?= s(ui_field_classes('select', 'sm')) ?>"><option value="">— Selecciona —</option><?php foreach ($trabOpts as $tid => $tn): ?><option value="<?= (int)$tid ?>"><?= s($tn) ?></option><?php endforeach; ?></select><p data-err="trabajador_id" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= hue_label('Formación', true) ?><input name="formacion" placeholder="PRL 20h construcción…" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="formacion" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Fecha') ?><input name="fecha" type="date" value="<?= date('Y-m-d') ?>" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= hue_label('Caducidad') ?><input name="fecha_caducidad" type="date" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
        </div>
        <p class="text-[11px] text-secondary mt-3 flex items-center gap-1"><i data-lucide="info" data-ds-accent="neutral" data-ds-accent-role="text" class="w-3 h-3"></i>El estado (vigente/caducada) se deriva de la fecha de caducidad.</p>
        <footer class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?> core-pines-modal__secondary-action">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">Guardar</button>
        </footer>
      </form>
    </section></div>
  </div>

  <!-- Modal EPI -->
  <div id="hue-epi-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" aria-labelledby="hue-epi-modal-title" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="hue-epi-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <form id="hue-epi-form" class="core-pines-modal__form" onsubmit="return hueEpiSubmit(event)">
        <header class="core-pines-modal__header">
          <h3 id="hue-epi-modal-title" class="core-pines-modal__title">Entregar EPI</h3>
          <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar entrega de EPI" class="core-pines-modal__close"><i data-lucide="x" class="w-4 h-4"></i></button>
        </header>
        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2"><?= hue_label('Trabajador', true) ?><select name="trabajador_id" class="<?= s(ui_field_classes('select', 'sm')) ?>"><option value="">— Selecciona —</option><?php foreach ($trabOpts as $tid => $tn): ?><option value="<?= (int)$tid ?>"><?= s($tn) ?></option><?php endforeach; ?></select><p data-err="trabajador_id" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= hue_label('EPI', true) ?><input name="epi" placeholder="Casco, guantes, arnés…" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="epi" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Fecha de entrega') ?><input name="fecha_entrega" type="date" value="<?= date('Y-m-d') ?>" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= hue_label('Notas') ?><input name="notas" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
        </div>
        <footer class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?> core-pines-modal__secondary-action">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">Registrar EPI</button>
        </footer>
      </form>
    </section></div>
  </div>
</div>
<?= hue_shared_js() ?>
<script data-fragment-script="hue-prl">
(function () {
  if (window.__goPrlInit) return; window.__goPrlInit = true;
  var URL = 'router.php?view=hue_prl';
  function reloadView() { if (window.hueReload) window.hueReload('#main-content'); }
  function clearErrs(f) { f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }
  function showErrs(f, errs) { Object.keys(errs).forEach(function (kk) { var p = f.querySelector('[data-err="' + kk + '"]'); if (p) { p.textContent = errs[kk]; p.classList.remove('hidden'); } }); }

  // PRL
  function prlForm() { return document.getElementById('hue-prl-form'); }
  window.huePrlClose = function () { window.CorePines.closeModal('hue-prl-modal'); };
  window.huePrlNew = function () {
    var f = prlForm(); f.reset(); clearErrs(f); f.querySelector('[name=id]').value = '';
    document.getElementById('hue-prl-modal-title').textContent = 'Nueva formación PRL';
    window.CorePines.openModal('hue-prl-modal', { initialFocus: '[name="trabajador_id"]' }); if (window.lucide) lucide.createIcons();
  };
  window.huePrlEdit = function (d) {
    var f = prlForm(); f.reset(); clearErrs(f);
    ['id','trabajador_id','formacion','fecha','fecha_caducidad'].forEach(function (kk) { if (f.elements[kk] && d[kk] != null) f.elements[kk].value = d[kk]; });
    document.getElementById('hue-prl-modal-title').textContent = 'Editar formación PRL';
    window.CorePines.openModal('hue-prl-modal', { initialFocus: '[name="trabajador_id"]' }); if (window.lucide) lucide.createIcons();
  };
  window.huePrlSubmit = function (e) {
    e.preventDefault(); var f = prlForm(); clearErrs(f);
    huePost(URL + '&action=prl_save', new FormData(f), function (j) {
      if (j && j.ok) { huePrlClose(); reloadView(); } else if (j && j.errors) showErrs(f, j.errors);
    });
    return false;
  };
  window.huePrlDelete = function (id) {
    hueConfirm('Se eliminará la formación PRL.', function () {
      huePost(URL + '&action=prl_delete', { id: id }, function (j) { if (j && j.ok !== false) reloadView(); });
    }, { title: '¿Eliminar formación?' });
  };

  // EPIs
  function epiForm() { return document.getElementById('hue-epi-form'); }
  window.hueEpiClose = function () { window.CorePines.closeModal('hue-epi-modal'); };
  window.hueEpiNew = function () {
    var f = epiForm(); f.reset(); clearErrs(f);
    window.CorePines.openModal('hue-epi-modal', { initialFocus: '[name="trabajador_id"]' }); if (window.lucide) lucide.createIcons();
  };
  window.hueEpiSubmit = function (e) {
    e.preventDefault(); var f = epiForm(); clearErrs(f);
    huePost(URL + '&action=epi_save', new FormData(f), function (j) {
      if (j && j.ok) { hueEpiClose(); reloadView(); } else if (j && j.errors) showErrs(f, j.errors);
    });
    return false;
  };
  window.hueEpiDelete = function (id) {
    hueConfirm('Se eliminará el registro de entrega de EPI.', function () {
      huePost(URL + '&action=epi_delete', { id: id }, function (j) { if (j && j.ok !== false) reloadView(); });
    }, { title: '¿Eliminar EPI?' });
  };
})();
</script>
