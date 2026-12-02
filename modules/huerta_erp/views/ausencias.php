<?php
/**
 * Grupo Huerta · D5 RRHH — AUSENCIAS y calendario laboral.
 * Registro de vacaciones/baja/permiso por trabajador (aus_create/aus_save/aus_delete) y
 * calendario laboral mensual (grid CSS de los días del mes con las ausencias
 * marcadas por color de tipo). Filtro por trabajador y mes, listado, export.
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
$mes  = (string)($_GET['mes'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $mes)) $mes = date('Y-m');

$mesIni = $mes . '-01';
$mesFin = date('Y-m-t', strtotime($mesIni));
$prevMes = date('Y-m', strtotime($mesIni . ' -1 month'));
$nextMes = date('Y-m', strtotime($mesIni . ' +1 month'));

// Ausencias que solapan el mes (para el calendario) y filtradas por trabajador
$w = "date(a.fecha_inicio) <= date(?) AND date(a.fecha_fin) >= date(?)";
$p = [$mesFin, $mesIni];
if ($trab > 0) { $w .= ' AND a.trabajador_id = ?'; $p[] = $trab; }
$st = $pdo->prepare("SELECT a.*, t.nombre AS trab_nombre FROM hue_ausencias a
                     LEFT JOIN hue_trabajadores t ON t.id = a.trabajador_id
                     WHERE $w ORDER BY date(a.fecha_inicio) ASC");
$st->execute($p);
$ausMes = $st->fetchAll();

// Mapa día(Y-m-d) => [tipo, ...] para pintar el grid
$diaMap = [];
foreach ($ausMes as $a) {
    $ini = max(strtotime($a['fecha_inicio']), strtotime($mesIni));
    $fin = min(strtotime($a['fecha_fin']), strtotime($mesFin));
    for ($d = $ini; $d <= $fin; $d += 86400) {
        $diaMap[date('Y-m-d', $d)][] = $a['tipo'];
    }
}

// Listado completo (todas las ausencias, filtro trabajador) para la tabla
$wl = '1=1'; $pl = [];
if ($trab > 0) { $wl .= ' AND a.trabajador_id = ?'; $pl[] = $trab; }
$stL = $pdo->prepare("SELECT a.*, t.nombre AS trab_nombre FROM hue_ausencias a
                      LEFT JOIN hue_trabajadores t ON t.id = a.trabajador_id
                      WHERE $wl ORDER BY date(a.fecha_inicio) DESC LIMIT 100");
$stL->execute($pl);
$rows = $stL->fetchAll();

// KPIs
$kVac = (int)$pdo->query("SELECT COUNT(*) FROM hue_ausencias WHERE tipo='vacaciones' AND " . hue_sql_year_expr($pdo, 'fecha_inicio') . "=" . hue_sql_year_expr($pdo, hue_sql_now($pdo)) . "")->fetchColumn();
$kBaja = (int)$pdo->query("SELECT COUNT(*) FROM hue_ausencias WHERE tipo='baja' AND date(fecha_inicio) <= " . hue_sql_today($pdo) . " AND date(fecha_fin) >= " . hue_sql_today($pdo) . "")->fetchColumn();
$kMes = count($ausMes);
$puedeCrear = hue_puede_ver('hue_ausencias', 'crear');
$puedeEditar = hue_puede_ver('hue_ausencias', 'editar');
$puedeEliminar = hue_puede_ver('hue_ausencias', 'eliminar');
$puedeExportar = hue_puede_ver('hue_ausencias', 'exportar');

// Grid: primer día del mes y su día de la semana (lunes=0)
$primerDow = ((int)date('N', strtotime($mesIni))) - 1; // 0..6 (L..D)
$diasMes   = (int)date('t', strtotime($mesIni));
$tipoTono = ['vacaciones' => 'info', 'baja' => 'danger', 'permiso' => 'special'];
$mesesEs = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
$mesLabel = $mesesEs[(int)date('n', strtotime($mesIni))] . ' ' . date('Y', strtotime($mesIni));
?>
<div data-module-root="huerta_erp" x-data>
  <?= hue_flash_toast($flash) ?><?= hue_saved_toast() ?>
  <?= hue_page_header('calendar-off', 'Ausencias', 'Vacaciones, bajas y permisos con calendario laboral mensual',
        ($puedeExportar ? hue_export_menu('router.php?view=hue_ausencias&action=aus_export', ['trab' => $trab]) : '')
        . ($puedeCrear ? '<button type="button" aria-haspopup="dialog" aria-controls="hue-aus-modal" onclick="hueAusNew()" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Registrar ausencia</button>' : '')) ?>

  <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-4">
    <?php foreach ([
        ['id' => 'ausencias_vacaciones', 'label' => 'Vacaciones (este año)', 'value' => $kVac],
        ['id' => 'ausencias_baja_hoy', 'label' => 'De baja hoy', 'value' => $kBaja],
        ['id' => 'ausencias_mes', 'label' => 'Ausencias en el mes', 'value' => $kMes],
    ] as $card):
        $coreKpiCard = ['id' => $card['id'], 'label' => $card['label'], 'value' => (string)$card['value'], 'tone' => 'neutral', 'surface' => true, 'density' => 'compact'];
        include __DIR__ . '/../../../views/partials/core_kpi_card.php';
    endforeach; unset($card, $coreKpiCard); ?>
  </div>

  <form hx-get="router.php?view=hue_ausencias" hx-target="#main-content" hx-swap="innerHTML"
        hx-trigger="change" class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="mes" value="<?= s($mes) ?>">
    <select name="trab" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="0">Todos los trabajadores</option>
      <?php foreach ($trabOpts as $tid => $tn): ?><option value="<?= (int)$tid ?>" <?= $trab === (int)$tid ? 'selected' : '' ?>><?= s($tn) ?></option><?php endforeach; ?>
    </select>
  </form>

  <div class="grid grid-cols-1 lg:grid-cols-5 gap-4">
    <!-- Calendario mensual -->
    <div class="lg:col-span-3 bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <div class="flex items-center justify-between px-3.5 py-2.5 border-b border-secondary/10 bg-neutral/30">
        <a aria-label="Mes anterior" href="router.php?view=hue_ausencias&mes=<?= $prevMes ?>&trab=<?= $trab ?>" hx-get="router.php?view=hue_ausencias&mes=<?= $prevMes ?>&trab=<?= $trab ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="chevron-left" aria-hidden="true" class="w-4 h-4"></i></a>
        <p class="text-[13px] font-semibold text-primary"><?= s($mesLabel) ?></p>
        <a aria-label="Mes siguiente" href="router.php?view=hue_ausencias&mes=<?= $nextMes ?>&trab=<?= $trab ?>" hx-get="router.php?view=hue_ausencias&mes=<?= $nextMes ?>&trab=<?= $trab ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="<?= s(ui_button_classes('ghost', 'sm', true)) ?>"><i data-lucide="chevron-right" aria-hidden="true" class="w-4 h-4"></i></a>
      </div>
      <div class="p-3">
        <div class="grid grid-cols-7 gap-1 mb-1">
          <?php foreach (['L','M','X','J','V','S','D'] as $dow): ?><div class="text-center text-[10.5px] font-semibold uppercase text-tertiary py-1"><?= $dow ?></div><?php endforeach; ?>
        </div>
        <div class="grid grid-cols-7 gap-1">
          <?php for ($i = 0; $i < $primerDow; $i++): ?><div></div><?php endfor; ?>
          <?php for ($dia = 1; $dia <= $diasMes; $dia++):
              $iso = sprintf('%s-%02d', $mes, $dia);
              $dow = (int)date('N', strtotime($iso));
              $finde = $dow >= 6;
              $tipos = $diaMap[$iso] ?? [];
              $hoy = $iso === date('Y-m-d'); ?>
          <div class="min-h-[48px] rounded-lg border <?= $hoy ? 'border-primary/30 ring-1 ring-primary/10' : 'border-secondary/5' ?> <?= $finde ? 'bg-neutral/20' : 'bg-surface' ?> p-1 relative">
            <time datetime="<?= s($iso) ?>" <?= $hoy ? 'aria-current="date" data-ds-accent="primary" data-ds-accent-role="text"' : '' ?> class="text-[11px] font-medium"><?= $dia ?></time>
            <?php if ($tipos): $u = array_unique($tipos); ?>
            <div class="flex flex-wrap gap-0.5 mt-0.5">
              <?php foreach ($u as $tp): $tipoLabel = hue_tipos_ausencia()[$tp]['label'] ?? $tp; ?><span data-ds-accent="<?= s($tipoTono[$tp] ?? 'neutral') ?>" data-ds-accent-role="text" aria-label="<?= s($tipoLabel) ?>" title="<?= s($tipoLabel) ?>" class="text-[9px] leading-none">●</span><?php endforeach; ?>
            </div>
            <?php endif; ?>
          </div>
          <?php endfor; ?>
        </div>
        <div class="flex flex-wrap items-center gap-3 mt-3 pt-2 border-t border-secondary/10" aria-label="Tipos de ausencia">
          <?php foreach (hue_tipos_ausencia() as $k => $v): ?>
          <span class="inline-flex items-center gap-1.5 text-[11px] text-secondary"><span data-ds-accent="<?= s($tipoTono[$k] ?? 'neutral') ?>" data-ds-accent-role="text" aria-hidden="true" class="text-[10px] leading-none">●</span><?= s($v['label']) ?></span>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <!-- Listado de ausencias -->
    <div class="lg:col-span-2 bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <div class="px-3.5 py-2.5 border-b border-secondary/10 bg-neutral/30"><p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="list" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Ausencias registradas</p></div>
      <div class="overflow-x-auto max-h-[520px] overflow-y-auto"><table class="w-full text-[13px]">
        <thead class="bg-neutral/30 border-b border-secondary/10 sticky top-0"><tr><?= hue_th_plain('Trabajador') ?><?= hue_th_plain('Tipo') ?><?= hue_th_plain('Periodo') ?><?= hue_th_plain('', 'right') ?></tr></thead>
        <tbody>
          <?php if (!$rows) echo hue_empty(4, 'Sin ausencias registradas.', 'calendar-check'); ?>
          <?php foreach ($rows as $a):
              $json = s(json_encode($a, JSON_UNESCAPED_UNICODE)); ?>
          <tr class="border-b border-secondary/5 hover:bg-neutral/20">
            <td class="px-3 py-2 text-[12px] font-medium"><?= s((string)($a['trab_nombre'] ?? '—')) ?></td>
            <td class="px-3 py-2"><?= hue_badge(hue_tipos_ausencia(), $a['tipo']) ?></td>
            <td class="px-3 py-2 text-[11.5px] text-secondary whitespace-nowrap"><?= s(hue_date_es($a['fecha_inicio'])) ?> → <?= s(hue_date_es($a['fecha_fin'])) ?><?php if (!empty($a['turno'])): ?><span class="block text-[10.5px]"><?= s((string)$a['turno']) ?></span><?php endif; ?></td>
            <td class="px-3 py-2 text-right whitespace-nowrap">
              <?php if ($puedeEditar): ?><button type="button" aria-label="Editar ausencia" aria-haspopup="dialog" aria-controls="hue-aus-modal" onclick='hueAusEdit(<?= $json ?>)' class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="pencil" aria-hidden="true" class="w-3.5 h-3.5"></i></button><?php endif; ?>
              <?php if ($puedeEliminar): ?><button type="button" aria-label="Eliminar ausencia" onclick="hueAusDelete(<?= (int)$a['id'] ?>)" class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" aria-hidden="true" class="w-3.5 h-3.5"></i></button><?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>
  </div>

  <?php if ($puedeCrear || $puedeEditar): ?>
  <div id="hue-aus-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" aria-labelledby="hue-aus-modal-title" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="hue-aus-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <form id="hue-aus-form" class="core-pines-modal__form" onsubmit="return hueAusSubmit(event)">
        <input type="hidden" name="id">
        <header class="core-pines-modal__header">
          <h3 id="hue-aus-modal-title" class="core-pines-modal__title">Registrar ausencia</h3>
          <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar edición de ausencia" class="core-pines-modal__close"><i data-lucide="x" class="w-4 h-4"></i></button>
        </header>
        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2"><?= hue_label('Trabajador', true) ?><select name="trabajador_id" class="<?= s(ui_field_classes('select', 'sm')) ?>"><option value="">— Selecciona —</option><?php foreach ($trabOpts as $tid => $tn): ?><option value="<?= (int)$tid ?>"><?= s($tn) ?></option><?php endforeach; ?></select><p data-err="trabajador_id" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Tipo') ?><select name="tipo" class="<?= s(ui_field_classes('select', 'sm')) ?>"><?php foreach (hue_tipos_ausencia() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select></div>
          <div><?= hue_label('Turno') ?><input name="turno" placeholder="Completo, mañana…" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= hue_label('Desde', true) ?><input name="fecha_inicio" type="date" value="<?= date('Y-m-d') ?>" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="fecha_inicio" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Hasta', true) ?><input name="fecha_fin" type="date" value="<?= date('Y-m-d') ?>" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="fecha_fin" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= hue_label('Notas') ?><input name="notas" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
        </div>
        <footer class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?> core-pines-modal__secondary-action">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">Guardar</button>
        </footer>
      </form>
    </section></div>
  </div>
  <?php endif; ?>
</div>
<?= hue_shared_js() ?>
<script data-fragment-script="hue-aus">
(function () {
  if (window.__goAusInit) return; window.__goAusInit = true;
  var URL = 'router.php?view=hue_ausencias';
  function modal() { return document.getElementById('hue-aus-modal'); }
  function form()  { return document.getElementById('hue-aus-form'); }
  function clearErrs() { form().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }
  function reloadView() { if (window.hueReload) window.hueReload('#main-content'); }
  window.hueAusClose = function () { if (modal()) window.CorePines.closeModal(modal()); };
  window.hueAusNew = function () {
    var f = form(); f.reset(); clearErrs(); f.querySelector('[name=id]').value = '';
    document.getElementById('hue-aus-modal-title').textContent = 'Registrar ausencia';
    window.CorePines.openModal(modal(), { initialFocus: '[name="trabajador_id"]' });
  };
  window.hueAusEdit = function (d) {
    var f = form(); f.reset(); clearErrs();
    ['id','trabajador_id','tipo','turno','fecha_inicio','fecha_fin','notas'].forEach(function (kk) { if (f.elements[kk] && d[kk] != null) f.elements[kk].value = d[kk]; });
    document.getElementById('hue-aus-modal-title').textContent = 'Editar ausencia';
    window.CorePines.openModal(modal(), { initialFocus: '[name="trabajador_id"]' });
  };
  window.hueAusSubmit = function (e) {
    e.preventDefault(); clearErrs();
    var f = form();
    var action = f.elements.id.value ? 'aus_save' : 'aus_create';
    huePost(URL + '&action=' + action, new FormData(f), function (j) {
      if (j && j.ok) { hueAusClose(); reloadView(); }
      else if (j && j.errors) Object.keys(j.errors).forEach(function (kk) { var p = form().querySelector('[data-err="' + kk + '"]'); if (p) { p.textContent = j.errors[kk]; p.classList.remove('hidden'); } });
    });
    return false;
  };
  window.hueAusDelete = function (id) {
    hueConfirm('Se eliminará la ausencia registrada.', function () {
      huePost(URL + '&action=aus_delete', { id: id }, function (j) { if (j && j.ok !== false) reloadView(); });
    }, { title: '¿Eliminar ausencia?' });
  };
})();
</script>
