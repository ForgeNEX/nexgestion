<?php
/**
 * NEX Obras · gob_rrhh — AUSENCIAS y calendario laboral.
 * Registro de vacaciones/baja/permiso por trabajador (aus_save/aus_delete) con
 * flujo de aprobación pendiente→aprobada/rechazada (aus_aprobar/aus_rechazar,
 * visibles solo con permiso gobh_ausencias.aprobar o .editar), con banner de
 * pendientes, filtro por estado, KPI enlazado y botones etiquetados
 * Aprobar/Rechazar — el flujo existía desde 1.1.0 pero pasaba desapercibido. Calendario
 * laboral mensual (grid CSS) con las ausencias APROBADAS del equipo,
 * filtrable por obra. Export a .ics (aus_ics) y comprobación bajo demanda de
 * solapes entre fichajes y ausencias aprobadas (aus_solapes, solo informe).
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
gob_require('ver');
gobh_ensure_schema($pdo);

$flash = $module_action_result ?? null;
$puedeAprobar = gobh_can('gobh_ausencias.aprobar') || gobh_can('gobh_ausencias.editar');

// Región recargable (patrón de la suite: partes/fichajes/trabajadores). NUNCA
// se recarga #main-content desde window.location.href: en producción esa URL es
// admin.php (el shell completo del core) y se acababa inyectando la página
// entera dentro de #main-content — con ella, una segunda copia del modal y del
// formulario con los MISMOS id, de modo que getElementById devolvía el
// formulario equivocado y se guardaban sus valores por defecto.
$partial = ($_GET['partial'] ?? '') === 'table';
$urlFn = fn(array $over = [], array $remove = []) => gob_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

$trabOpts = $pdo->query("SELECT id, nombre FROM gob_trabajadores ORDER BY nombre")->fetchAll(PDO::FETCH_KEY_PAIR);
$hasObras = gob_table_exists($pdo, 'gob_obras');
$obraOpts = gob_obras_options(false); // [] si el módulo Obras no está
$trab = (int)($_GET['trab'] ?? 0);
$obraF = (int)($_GET['obra'] ?? 0);
$mes  = (string)($_GET['mes'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $mes)) $mes = date('Y-m');

$mesIni = $mes . '-01';
$mesFin = date('Y-m-t', strtotime($mesIni));
$prevMes = date('Y-m', strtotime($mesIni . ' -1 month'));
$nextMes = date('Y-m', strtotime($mesIni . ' +1 month'));

// Calendario del equipo: solo ausencias APROBADAS que solapan el mes,
// filtrables por trabajador y (si Obras está instalado) por obra.
$w = "date(a.fecha_inicio) <= date(?) AND date(a.fecha_fin) >= date(?) AND a.estado = 'aprobada'";
$p = [$mesFin, $mesIni];
if ($trab > 0) { $w .= ' AND a.trabajador_id = ?'; $p[] = $trab; }
if ($obraF > 0) { $w .= ' AND a.obra_id = ?'; $p[] = $obraF; }
$st = $pdo->prepare("SELECT a.*, t.nombre AS trab_nombre FROM gob_ausencias a
                     LEFT JOIN gob_trabajadores t ON t.id = a.trabajador_id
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

// Listado (filtro trabajador + ESTADO de aprobación). El filtro por estado hace
// visible el flujo pendiente→aprobada/rechazada, que existía pero se perdía
// entre el resto de ausencias del listado.
$estF = (string)($_GET['est'] ?? '');
if (!isset(gobh_estados_aprobacion_ausencia()[$estF])) $estF = '';
$wl = '1=1'; $pl = [];
if ($trab > 0) { $wl .= ' AND a.trabajador_id = ?'; $pl[] = $trab; }
if ($estF !== '') { $wl .= ' AND a.estado = ?'; $pl[] = $estF; }
$stL = $pdo->prepare("SELECT a.*, t.nombre AS trab_nombre FROM gob_ausencias a
                      LEFT JOIN gob_trabajadores t ON t.id = a.trabajador_id
                      WHERE $wl
                      ORDER BY CASE WHEN a.estado = 'pendiente' THEN 0 ELSE 1 END, date(a.fecha_inicio) DESC
                      LIMIT 100");
$stL->execute($pl);
$rows = $stL->fetchAll();

// KPIs
$kVac = (int)$pdo->query("SELECT COUNT(*) FROM gob_ausencias WHERE tipo='vacaciones' AND " . gob_sql_year_expr($pdo, 'fecha_inicio') . "=" . gob_sql_year_expr($pdo, gob_sql_now($pdo)) . "")->fetchColumn();
$kBaja = (int)$pdo->query("SELECT COUNT(*) FROM gob_ausencias WHERE tipo='baja' AND date(fecha_inicio) <= " . gob_sql_today($pdo) . " AND date(fecha_fin) >= " . gob_sql_today($pdo) . "")->fetchColumn();
$kPend = (int)$pdo->query("SELECT COUNT(*) FROM gob_ausencias WHERE estado='pendiente'")->fetchColumn();
$kMes = count($ausMes);

// Grid: primer día del mes y su día de la semana (lunes=0)
$primerDow = ((int)date('N', strtotime($mesIni))) - 1; // 0..6 (L..D)
$diasMes   = (int)date('t', strtotime($mesIni));
$tipoColor = ['vacaciones' => 'bg-sky-400', 'baja' => 'bg-rose-400', 'permiso' => 'bg-violet-400'];
$mesesEs = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
$mesLabel = $mesesEs[(int)date('n', strtotime($mesIni))] . ' ' . date('Y', strtotime($mesIni));

ob_start(); ?>
<div id="gobh-aus-region" data-url="<?= s($urlFn()) ?>">
  <div id="gobh-guide-kpis"><?= gob_kpis([
      ['label' => 'Vacaciones (este año)', 'value' => $kVac, 'color' => 'sky', 'icon' => 'palmtree'],
      ['label' => 'De baja hoy',           'value' => $kBaja, 'color' => 'rose', 'icon' => 'thermometer'],
      ['label' => 'Pendientes de aprobar', 'value' => $kPend, 'color' => 'amber', 'icon' => 'hourglass',
       'url' => $urlFn(['est' => 'pendiente']), 'sub' => $kPend > 0 ? 'Pulsa para revisarlas' : 'Todo al día'],
      ['label' => 'Ausencias en el mes',   'value' => $kMes, 'color' => 'violet', 'icon' => 'calendar-days'],
  ], '#gobh-aus-region', 'outerHTML') ?></div>

  <?php if ($kPend > 0): ?>
  <!-- Flujo de aprobación bien visible: banner + acceso directo al filtro de
       pendientes (antes el estado solo se veía como badge dentro del listado). -->
  <div class="rounded-xl border border-amber-200 bg-amber-50 text-amber-800 px-4 py-3 mb-4 flex items-start gap-3">
    <i data-lucide="hourglass" class="w-5 h-5 mt-0.5 shrink-0"></i>
    <div class="flex-1">
      <p class="text-[13px] font-bold"><?= (int)$kPend ?> ausencia(s) pendiente(s) de aprobación</p>
      <p class="text-[11.5px] opacity-90 mt-0.5"><?= $puedeAprobar
            ? 'Apruébalas o recházalas con los botones ✓ / ✕ del listado. Solo las APROBADAS aparecen en el calendario del equipo.'
            : 'Tu grupo no tiene el permiso gobh_ausencias.aprobar: avisa al responsable para que las revise.' ?></p>
    </div>
    <a href="<?= s($urlFn(['est' => 'pendiente'])) ?>" hx-get="<?= s($urlFn(['est' => 'pendiente'])) ?>" hx-target="#gobh-aus-region" hx-swap="outerHTML"
       class="shrink-0 inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border border-amber-300 bg-white/70 text-[11.5px] font-semibold hover:bg-white"><i data-lucide="list-filter" class="w-3.5 h-3.5"></i>Ver solo pendientes</a>
  </div>
  <?php endif; ?>

  <div class="grid grid-cols-1 lg:grid-cols-5 gap-4">
    <!-- Calendario mensual -->
    <div id="gobh-guide-calendario" class="lg:col-span-3 bg-surface rounded-xl border border-slate-200 overflow-hidden">
      <div class="flex items-center justify-between px-3.5 py-2.5 border-b border-slate-100 bg-slate-50/60">
        <a href="<?= s($urlFn(['mes' => $prevMes])) ?>" hx-get="<?= s($urlFn(['mes' => $prevMes])) ?>" hx-target="#gobh-aus-region" hx-swap="outerHTML" class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600"><i data-lucide="chevron-left" class="w-4 h-4"></i></a>
        <p class="text-[13px] font-semibold text-primary"><?= s($mesLabel) ?> <span class="text-[10.5px] font-normal text-secondary">· solo aprobadas</span></p>
        <a href="<?= s($urlFn(['mes' => $nextMes])) ?>" hx-get="<?= s($urlFn(['mes' => $nextMes])) ?>" hx-target="#gobh-aus-region" hx-swap="outerHTML" class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600"><i data-lucide="chevron-right" class="w-4 h-4"></i></a>
      </div>
      <div class="p-3">
        <div class="grid grid-cols-7 gap-1 mb-1">
          <?php foreach (['L','M','X','J','V','S','D'] as $dow): ?><div class="text-center text-[10.5px] font-semibold uppercase text-slate-400 py-1"><?= $dow ?></div><?php endforeach; ?>
        </div>
        <div class="grid grid-cols-7 gap-1">
          <?php for ($i = 0; $i < $primerDow; $i++): ?><div></div><?php endfor; ?>
          <?php for ($dia = 1; $dia <= $diasMes; $dia++):
              $iso = sprintf('%s-%02d', $mes, $dia);
              $dow = (int)date('N', strtotime($iso));
              $finde = $dow >= 6;
              $tipos = $diaMap[$iso] ?? [];
              $hoy = $iso === date('Y-m-d'); ?>
          <div class="min-h-[48px] rounded-lg border <?= $hoy ? 'border-indigo-400 ring-1 ring-indigo-200' : 'border-slate-100' ?> <?= $finde ? 'bg-slate-50' : 'bg-white' ?> p-1 relative">
            <span class="text-[11px] <?= $finde ? 'text-slate-400' : 'text-slate-600' ?> font-medium"><?= $dia ?></span>
            <?php if ($tipos): $u = array_unique($tipos); ?>
            <div class="flex flex-wrap gap-0.5 mt-0.5">
              <?php foreach ($u as $tp): ?><span class="w-2 h-2 rounded-full <?= $tipoColor[$tp] ?? 'bg-slate-400' ?>" title="<?= s(gobh_tipos_ausencia()[$tp]['label'] ?? $tp) ?>"></span><?php endforeach; ?>
            </div>
            <?php endif; ?>
          </div>
          <?php endfor; ?>
        </div>
        <div class="flex flex-wrap items-center gap-3 mt-3 pt-2 border-t border-slate-100">
          <?php foreach (gobh_tipos_ausencia() as $k => $v): ?>
          <span class="inline-flex items-center gap-1.5 text-[11px] text-secondary"><span class="w-2.5 h-2.5 rounded-full <?= $tipoColor[$k] ?? 'bg-slate-400' ?>"></span><?= s($v['label']) ?></span>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <!-- Listado de ausencias -->
    <div id="gobh-guide-listado" class="lg:col-span-2 bg-surface rounded-xl border border-slate-200 overflow-hidden">
      <div class="flex items-center justify-between px-3.5 py-2.5 border-b border-slate-100 bg-slate-50/60">
        <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="list" class="w-3.5 h-3.5 text-indigo-500"></i>Ausencias registradas<?= $estF !== '' ? ' · ' . s(gobh_estados_aprobacion_ausencia()[$estF]['label']) : '' ?></p>
        <?php if ($estF !== ''): ?>
        <a href="<?= s($urlFn([], ['est'])) ?>" hx-get="<?= s($urlFn([], ['est'])) ?>" hx-target="#gobh-aus-region" hx-swap="outerHTML" class="text-[11px] text-slate-400 hover:text-indigo-600 inline-flex items-center gap-1"><i data-lucide="x" class="w-3 h-3"></i>quitar filtro</a>
        <?php endif; ?>
      </div>
      <div class="overflow-x-auto max-h-[520px] overflow-y-auto"><table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200 sticky top-0"><tr><?= gob_th_plain('Trabajador') ?><?= gob_th_plain('Tipo') ?><?= gob_th_plain('Periodo') ?><?= gob_th_plain('Estado') ?><?= gob_th_plain('', 'right') ?></tr></thead>
        <tbody>
          <?php if (!$rows) echo gob_empty(5, 'Sin ausencias registradas.', 'calendar-check'); ?>
          <?php foreach ($rows as $a):
              $json = s(json_encode($a, JSON_UNESCAPED_UNICODE)); ?>
          <tr class="border-b border-slate-100 hover:bg-indigo-50/40 <?= ($a['estado'] ?? 'pendiente') === 'pendiente' ? 'bg-amber-50/40' : '' ?>">
            <td class="px-3 py-2 text-[12px] font-medium"><?= s((string)($a['trab_nombre'] ?? '—')) ?></td>
            <td class="px-3 py-2"><?= gob_badge(gobh_tipos_ausencia(), $a['tipo']) ?></td>
            <td class="px-3 py-2 text-[11.5px] text-secondary whitespace-nowrap"><?= s(gob_date_es($a['fecha_inicio'])) ?> → <?= s(gob_date_es($a['fecha_fin'])) ?><?php if (!empty($a['turno'])): ?><span class="block text-[10.5px]"><?= s((string)$a['turno']) ?></span><?php endif; ?></td>
            <td class="px-3 py-2">
              <?= gob_badge(gobh_estados_aprobacion_ausencia(), $a['estado'] ?? 'pendiente') ?>
              <?php if (!empty($a['motivo_rechazo'])): ?><div class="text-[10.5px] text-rose-600 mt-0.5 truncate max-w-[140px]" title="<?= s((string)$a['motivo_rechazo']) ?>"><?= s((string)$a['motivo_rechazo']) ?></div><?php endif; ?>
            </td>
            <td class="px-3 py-2 text-right whitespace-nowrap">
              <?php if ($puedeAprobar && ($a['estado'] ?? 'pendiente') === 'pendiente'): ?>
              <button type="button" onclick="gobhAusAprobar(<?= (int)$a['id'] ?>)" title="Aprobar la ausencia (pasa al calendario del equipo)" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> inline-flex"><i data-lucide="check" data-ds-accent="success" data-ds-accent-role="icon" class="w-3.5 h-3.5"></i>Aprobar</button>
              <button type="button" onclick='gobhAusRechazar(<?= (int)$a["id"] ?>)' title="Rechazar la ausencia (con motivo opcional)" class="<?= htmlspecialchars(ui_button_classes('danger', 'sm'), ENT_QUOTES) ?> inline-flex"><i data-lucide="x" class="w-3.5 h-3.5"></i>Rechazar</button>
              <?php endif; ?>
              <button type="button" onclick='gobhAusEdit(<?= $json ?>)' title="Editar" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?> inline-flex"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
              <button type="button" onclick="gobhAusDelete(<?= (int)$a['id'] ?>)" title="Eliminar" class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?> inline-flex"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="gob_rrhh" x-data>
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('calendar-off', 'Ausencias y calendario', 'Vacaciones, bajas y permisos con flujo de aprobación y calendario laboral del equipo',
        '<span id="gobh-guide-export">' . gob_export_menu('router.php?view=gobh_ausencias&action=gobh_aus_export', ['trab' => $trab, 'est' => $estF]) . '</span>'
        . '<a id="gobh-guide-ics" href="router.php?view=gobh_ausencias&action=gobh_aus_ics&trab=' . $trab . '" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[12.5px] font-semibold transition-colors bg-surface text-primary hover:bg-slate-50 border-slate-300" title="Descargar .ics (importable en Google Calendar / Outlook)"><i data-lucide="calendar-plus" class="w-3.5 h-3.5"></i>Exportar .ics</a>'
        . '<button type="button" id="gobh-guide-solapes" onclick="gobhAusSolapes()" class="' . htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) . ' inline-flex"><i data-lucide="search-check" class="w-3.5 h-3.5"></i>Comprobar solapes con vacaciones</button>'
        . '<button type="button" id="gobh-guide-nuevo" onclick="gobhAusNew()" class="' . htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) . ' inline-flex"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Registrar ausencia</button>'
        . gobh_guide_button('ausencias')) ?>

  <form hx-get="router.php?view=gobh_ausencias" hx-target="#gobh-aus-region" hx-swap="outerHTML"
        hx-trigger="change" class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <input type="hidden" name="mes" value="<?= s($mes) ?>">
    <select name="trab" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="0">Todos los trabajadores</option>
      <?php foreach ($trabOpts as $tid => $tn): ?><option value="<?= (int)$tid ?>" <?= $trab === (int)$tid ? 'selected' : '' ?>><?= s($tn) ?></option><?php endforeach; ?>
    </select>
    <select name="est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los estados</option>
      <?php foreach (gobh_estados_aprobacion_ausencia() as $ek => $ev): ?><option value="<?= s($ek) ?>" <?= $estF === $ek ? 'selected' : '' ?>><?= s($ev['label']) ?></option><?php endforeach; ?>
    </select>
    <?php if ($hasObras): ?>
    <select name="obra" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="0">Todas las obras (calendario)</option>
      <?php foreach ($obraOpts as $oid => $on): ?><option value="<?= (int)$oid ?>" <?= $obraF === (int)$oid ? 'selected' : '' ?>><?= s($on) ?></option><?php endforeach; ?></select>
    <?php endif; ?>
  </form>

  <?= $region ?>

  <!-- Modal alta/edición. Visibilidad por UN SOLO mecanismo (style.display):
       mezclar la clase `hidden` con `flex` deja el modal a merced del orden del
       Tailwind compilado. -->
  <div id="gobh-aus-modal" data-gobh-modal style="display:none" class="fixed inset-0 z-[300] bg-slate-900/50 items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-lg w-full my-8">
      <form hx-boost="false" id="gobh-aus-form" class="p-5" onsubmit="return gobhAusSubmit(event)">
        <input type="hidden" name="id">
        <div class="flex items-center justify-between mb-4">
          <h3 id="gobh-aus-modal-title" class="text-[15px] font-bold text-slate-900">Registrar ausencia</h3>
          <button type="button" onclick="gobhAusClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2"><?= gob_label('Trabajador', true) ?><select name="trabajador_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="">— Selecciona —</option><?php foreach ($trabOpts as $tid => $tn): ?><option value="<?= (int)$tid ?>"><?= s($tn) ?></option><?php endforeach; ?></select><p data-err="trabajador_id" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Tipo') ?><select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php foreach (gobh_tipos_ausencia() as $k => $v): ?><option value="<?= s($k) ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select></div>
          <div><?= gob_label('Turno') ?><input name="turno" placeholder="Completo, mañana…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <?php if ($hasObras): ?>
          <div class="md:col-span-2"><?= gob_label('Obra (opcional, para el calendario por obra)') ?><select name="obra_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="">— sin obra —</option><?php foreach ($obraOpts as $oid => $on): ?><option value="<?= (int)$oid ?>"><?= s($on) ?></option><?php endforeach; ?></select></div>
          <?php endif; ?>
          <!-- SIN value= por defecto: un valor "hoy" en el HTML convertía cualquier
               envío de un formulario que el usuario no había tocado en una ausencia
               guardada con la fecha de hoy SIN aviso. El valor por defecto lo pone
               gobhAusNew() al abrir el alta; si el campo llega vacío, el servidor
               responde con el error visible "Indica la fecha de inicio". -->
          <div><?= gob_label('Desde', true) ?><input name="fecha_inicio" type="date" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="fecha_inicio" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Hasta', true) ?><input name="fecha_fin" type="date" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="fecha_fin" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= gob_label('Notas') ?><input name="notas" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        </div>
        <p class="text-[11px] text-slate-400 mt-3 flex items-center gap-1"><i data-lucide="info" class="w-3 h-3"></i>Toda ausencia nueva entra como <strong class="mx-1">pendiente</strong> de aprobación.</p>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="gobhAusClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal rechazo (motivo opcional) -->
  <div id="gobh-aus-rechazo-modal" data-gobh-modal style="display:none" class="fixed inset-0 z-[300] bg-slate-900/50 items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-md w-full my-8">
      <form hx-boost="false" id="gobh-aus-rechazo-form" class="p-5" onsubmit="return gobhAusRechazarSubmit(event)">
        <input type="hidden" name="id">
        <div class="flex items-center justify-between mb-4">
          <h3 class="text-[15px] font-bold text-slate-900">Rechazar ausencia</h3>
          <button type="button" onclick="gobhAusRechazoClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div><?= gob_label('Motivo (opcional)') ?><textarea name="motivo_rechazo" rows="3" placeholder="Motivo del rechazo…" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea></div>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="gobhAusRechazoClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('danger', 'sm'), ENT_QUOTES) ?> inline-flex">Rechazar</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal informe de solapes -->
  <div id="gobh-aus-solapes-modal" data-gobh-modal style="display:none" class="fixed inset-0 z-[300] bg-slate-900/50 items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-2xl w-full my-8">
      <div class="p-5">
        <div class="flex items-center justify-between mb-4">
          <h3 class="text-[15px] font-bold text-slate-900">Solapes entre fichajes y ausencias aprobadas</h3>
          <button type="button" onclick="gobhAusSolapesClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div id="gobh-aus-solapes-body" class="text-[12.5px] text-secondary">Comprobando…</div>
      </div>
    </div>
  </div>
</div>
<script data-fragment-script="gobh-guide-steps-ausencias">
window.gobhGuideSteps = window.gobhGuideSteps || {};
window.gobhGuideSteps.ausencias = [
  { sel: null, title: 'Ausencias y calendario', text: 'Vacaciones, bajas y permisos con un flujo de aprobación: toda ausencia nueva entra como pendiente y solo cuenta para el calendario del equipo una vez aprobada.' },
  { sel: '#gobh-guide-kpis', title: 'Indicadores', text: 'Vacaciones registradas este año, trabajadores de baja hoy, ausencias pendientes de aprobar (haz clic para filtrarlas) y ausencias que caen dentro del mes que estás viendo.' },
  { sel: '#gobh-guide-calendario', title: 'Calendario del equipo', text: 'Muestra solo las ausencias APROBADAS del mes, con un punto de color por tipo (vacaciones/baja/permiso). Las flechas cambian de mes; el filtro de obra (si tienes el módulo Obras) acota el calendario a los trabajadores de esa obra.' },
  { sel: '#gobh-guide-listado', title: 'Listado y aprobación', text: 'Cada fila tiene su estado (pendiente/aprobada/rechazada). Con permiso de aprobar verás los botones ✓ Aprobar y ✕ Rechazar (el rechazo admite un motivo opcional) sobre las pendientes; solo las aprobadas pasan al calendario.' },
  { sel: '#gobh-guide-nuevo', title: 'Registrar ausencia', text: 'Da de alta una ausencia para un trabajador con su tipo, turno y fechas. Siempre entra como pendiente, aunque la registre quien puede aprobar.' },
  { sel: '#gobh-guide-solapes', title: 'Comprobar solapes con vacaciones', text: 'Genera un informe bajo demanda de fichajes que coinciden con ausencias ya aprobadas de ese trabajador: útil para detectar horas fichadas por error durante unas vacaciones.' },
  { sel: '#gobh-guide-ics', title: 'Exportar .ics', text: 'Descarga el calendario de ausencias en formato .ics, importable directamente en Google Calendar u Outlook.' },
  { sel: '#gobh-guide-export', title: 'Exportar', text: 'Descarga el listado de ausencias (con los filtros aplicados) en Excel o PDF.' }
];
</script>
<?= gobh_guide_engine_js() ?>
<?= gob_shared_js() ?><?= gobh_date_esc_js() ?>
<script data-fragment-script="gobh-aus">
(function () {
  // Guard VERSIONADO: el shell del core no se recarga al navegar, así que con un
  // guard booleano la PRIMERA generación del script se quedaba registrada para
  // siempre y los arreglos no llegaban al usuario hasta recargar a mano.
  var GOBH_AUS_JS = '1.2.0';
  if (window.__gobhAusInit === GOBH_AUS_JS) return;
  window.__gobhAusInit = GOBH_AUS_JS;
  var URL = 'router.php?view=gobh_ausencias';
  var REGION = '#gobh-aus-region';
  function byId(id) { return document.getElementById(id); }
  function modal() { return byId('gobh-aus-modal'); }
  function form()  { return byId('gobh-aus-form'); }
  function openModal(el) { if (el) el.style.display = 'flex'; }
  function closeModal(el) { if (el) el.style.display = 'none'; }
  function clearErrs(f) { if (f) f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }
  function showErrs(f, errs) { if (!f) return; Object.keys(errs).forEach(function (kk) { var p = f.querySelector('[data-err="' + kk + '"]'); if (p) { p.textContent = errs[kk]; p.classList.remove('hidden'); } }); }
  /** El formulario REAL del evento de submit: nunca se re-busca por id (si por lo
   *  que fuera hubiera dos instancias del modal en el DOM, getElementById
   *  devolvería la equivocada y se enviarían SUS valores, no los tecleados). */
  function eventForm(e) {
    var t = e && (e.target || e.srcElement);
    if (t && t.tagName === 'FORM') return t;
    return (t && t.closest) ? t.closest('form') : null;
  }
  function today() {
    var d = new Date(), m = String(d.getMonth() + 1), dd = String(d.getDate());
    return d.getFullYear() + '-' + (m.length < 2 ? '0' + m : m) + '-' + (dd.length < 2 ? '0' + dd : dd);
  }
  // Recarga SOLO la región (data-url del propio <div>), como el resto de la
  // suite. Con window.location.href se pedía admin.php —el shell completo del
  // core— y se inyectaba la página entera dentro de #main-content.
  function reloadRegion() { if (window.gobReload) gobReload(REGION); }

  window.gobhAusClose = function () { closeModal(modal()); };
  window.gobhAusNew = function () {
    var f = form(); if (!f) return;
    f.reset(); clearErrs(f); f.elements['id'].value = '';
    f.elements['fecha_inicio'].value = today();
    f.elements['fecha_fin'].value = today();
    byId('gobh-aus-modal-title').textContent = 'Registrar ausencia';
    openModal(modal()); if (window.lucide) lucide.createIcons();
  };
  window.gobhAusEdit = function (d) {
    var f = form(); if (!f) return;
    f.reset(); clearErrs(f);
    ['id','trabajador_id','tipo','turno','fecha_inicio','fecha_fin','notas','obra_id'].forEach(function (kk) { if (f.elements[kk] && d[kk] != null) f.elements[kk].value = d[kk]; });
    byId('gobh-aus-modal-title').textContent = 'Editar ausencia';
    openModal(modal()); if (window.lucide) lucide.createIcons();
  };
  window.gobhAusSubmit = function (e) {
    e.preventDefault();
    var f = eventForm(e); if (!f) return false;
    clearErrs(f);
    gobPost(URL + '&action=gobh_aus_save', new FormData(f), function (j) {
      if (j && j.ok) { gobhAusClose(); reloadRegion(); }
      else if (j && j.errors) showErrs(f, j.errors);
    });
    return false;
  };
  window.gobhAusDelete = function (id) {
    gobConfirm('Se eliminará la ausencia registrada.', function () {
      gobPost(URL + '&action=gobh_aus_delete', { id: id }, function (j) { if (j && j.ok !== false) reloadRegion(); });
    }, { title: '¿Eliminar ausencia?' });
  };

  // ── Flujo de aprobación ──────────────────────────────────────────────────
  window.gobhAusAprobar = function (id) {
    gobConfirm('La ausencia pasará a estado aprobada y aparecerá en el calendario del equipo.', function () {
      gobPost(URL + '&action=gobh_aus_aprobar', { id: id }, function (j) { if (j && j.ok !== false) reloadRegion(); });
    }, { title: '¿Aprobar ausencia?', danger: false, okLabel: 'Sí, aprobar' });
  };
  function rechazoModal() { return byId('gobh-aus-rechazo-modal'); }
  function rechazoForm()  { return byId('gobh-aus-rechazo-form'); }
  window.gobhAusRechazar = function (id) {
    var f = rechazoForm(); if (!f) return;
    f.reset(); f.elements['id'].value = id;
    openModal(rechazoModal()); if (window.lucide) lucide.createIcons();
  };
  window.gobhAusRechazoClose = function () { closeModal(rechazoModal()); };
  window.gobhAusRechazarSubmit = function (e) {
    e.preventDefault();
    var f = eventForm(e) || rechazoForm();
    gobPost(URL + '&action=gobh_aus_rechazar', new FormData(f), function (j) {
      if (j && j.ok !== false) { gobhAusRechazoClose(); reloadRegion(); }
    });
    return false;
  };

  // ── Comprobar solapes con vacaciones (bajo demanda, solo informe) ───────
  window.gobhAusSolapes = function () {
    var m = byId('gobh-aus-solapes-modal');
    var body = byId('gobh-aus-solapes-body');
    body.innerHTML = 'Comprobando…';
    openModal(m); if (window.lucide) lucide.createIcons();
    gobPost(URL + '&action=gobh_aus_solapes', {}, function (j) {
      if (!j || j.ok === false) { body.innerHTML = '<p class="text-rose-600">Error al comprobar solapes.</p>'; return; }
      var rows = j.solapes || [];
      if (!rows.length) { body.innerHTML = '<p class="flex items-center gap-2 text-emerald-600"><i data-lucide="badge-check" class="w-4 h-4"></i>Sin solapes: ningún fichaje coincide con ausencias aprobadas.</p>'; if (window.lucide) lucide.createIcons(); return; }
      var html = '<table class="w-full text-[12.5px]"><thead><tr class="text-left text-secondary border-b border-slate-200">'
        + '<th class="py-1.5 pr-2">Trabajador</th><th class="py-1.5 pr-2">Ausencia</th><th class="py-1.5 pr-2">Periodo ausencia</th><th class="py-1.5 pr-2">Fichaje</th><th class="py-1.5 pr-2 text-right">Horas</th></tr></thead><tbody>';
      rows.forEach(function (r) {
        html += '<tr class="border-b border-slate-100">'
          + '<td class="py-1.5 pr-2 font-medium">' + r.trabajador + '</td>'
          + '<td class="py-1.5 pr-2">' + r.ausencia_tipo + '</td>'
          + '<td class="py-1.5 pr-2 text-secondary whitespace-nowrap">' + r.ausencia_desde + ' → ' + r.ausencia_hasta + '</td>'
          + '<td class="py-1.5 pr-2 whitespace-nowrap">' + r.fichaje_fecha + ' · ' + r.fichaje_tipo + '</td>'
          + '<td class="py-1.5 pr-2 text-right tabular-nums">' + r.fichaje_horas + ' h</td>'
          + '</tr>';
      });
      html += '</tbody></table>';
      body.innerHTML = html;
    });
  };
  window.gobhAusSolapesClose = function () { closeModal(byId('gobh-aus-solapes-modal')); };
})();
</script>
