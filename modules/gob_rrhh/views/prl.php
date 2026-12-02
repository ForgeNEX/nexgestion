<?php
/**
 * NEX Obras · gob_rrhh — EPIs y formación PRL.
 * Formaciones de Prevención de Riesgos Laborales con caducidad (chip cuenta
 * atrás) y registro de EPIs entregados a la plantilla, que desde 1.2.0 también
 * admiten fecha de caducidad. CRUD de formación (prl_save/prl_delete) y de EPIs
 * (epi_save/epi_delete). Filtros por trabajador y estado, export.
 * ALERTA AUTOMÁTICA: al entrar en la vista, gobh_alertar_caducidades() avisa a
 * los responsables (gob_notify) de lo caducado y de lo que vence dentro de
 * gob_dias_alerta días, una sola vez al día (sentinelas en gob_settings) —
 * el core no ofrece un cron fiable para módulos externos.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
gob_require('ver');
gobh_ensure_schema($pdo);

$flash = $module_action_result ?? null;

// ── ALERTA AUTOMÁTICA de caducidades (PRL + EPIs) ────────────────────────────
// No hay en el core un mecanismo de ejecución programada garantizado para
// módulos externos, así que el aviso se dispara AL ENTRAR EN LA VISTA, una vez
// al día por usuario y una tanda de notificaciones al día en total (sentinelas
// en gob_settings). Ver gobh_alertar_caducidades() en lib.php.
$alertaCad = gobh_alertar_caducidades($pdo);

$trabOpts = $pdo->query("SELECT id, nombre FROM gob_trabajadores ORDER BY nombre")->fetchAll(PDO::FETCH_KEY_PAIR);
$trab = (int)($_GET['trab'] ?? 0);
$est  = (string)($_GET['est'] ?? '');

// ── PRL: formaciones (filtro trabajador/estado) ──────────────────────────────
$w = '1=1'; $p = [];
if ($trab > 0) { $w .= ' AND r.trabajador_id = ?'; $p[] = $trab; }
if (isset(gobh_estados_prl()[$est])) { $w .= ' AND r.estado = ?'; $p[] = $est; }
$st = $pdo->prepare("SELECT r.*, t.nombre AS trab_nombre FROM gob_prl r
                     LEFT JOIN gob_trabajadores t ON t.id = r.trabajador_id
                     WHERE $w ORDER BY date(r.fecha_caducidad) IS NULL, date(r.fecha_caducidad) ASC LIMIT 200");
$st->execute($p);
$prl = $st->fetchAll();

// ── EPIs entregados (filtro trabajador) ──────────────────────────────────────
$we = '1=1'; $pe = [];
if ($trab > 0) { $we .= ' AND e.trabajador_id = ?'; $pe[] = $trab; }
$stE = $pdo->prepare("SELECT e.*, t.nombre AS trab_nombre FROM gob_epis e
                      LEFT JOIN gob_trabajadores t ON t.id = e.trabajador_id
                      WHERE $we ORDER BY date(e.fecha_entrega) DESC, e.id DESC LIMIT 100");
$stE->execute($pe);
$epis = $stE->fetchAll();

// KPIs
$kVig = (int)$pdo->query("SELECT COUNT(*) FROM gob_prl WHERE estado='vigente'")->fetchColumn();
$kCad = (int)$pdo->query("SELECT COUNT(*) FROM gob_prl WHERE estado='caducada' OR (fecha_caducidad IS NOT NULL AND date(fecha_caducidad) < " . gob_sql_today($pdo) . ")")->fetchColumn();
// Ventana de aviso: el ajuste de suite gob_dias_alerta (mismo criterio que el
// resto de módulos y que la alerta automática), ya no un 30 fijo.
$diasAlerta = (int)$alertaCad['dias'];
$kPronto = (int)$pdo->query("SELECT COUNT(*) FROM gob_prl WHERE fecha_caducidad IS NOT NULL AND date(fecha_caducidad) >= " . gob_sql_today($pdo) . " AND date(fecha_caducidad) <= " . gob_sql_date_add_days($pdo, $diasAlerta) . "")->fetchColumn();
$kEpi = (int)$pdo->query("SELECT COUNT(*) FROM gob_epis")->fetchColumn();
?>
<div data-module-root="gob_rrhh" x-data>
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('shield-check', 'EPIs y formación PRL', 'Prevención de riesgos: formaciones y EPIs con caducidad, con aviso automático a los responsables',
        '<span id="gobh-guide-export">' . gob_export_menu('router.php?view=gobh_prl&action=gobh_prl_export', ['trab' => $trab, 'est' => $est]) . '</span>'
        . '<button type="button" id="gobh-guide-revisar" onclick="gobhPrlRevisarCaducidades()" class="' . htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) . ' inline-flex"><i data-lucide="search-check" class="w-3.5 h-3.5"></i>Revisar caducidades</button>'
        . '<button type="button" id="gobh-guide-entregar-epi" onclick="gobhEpiNew()" class="' . htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) . ' inline-flex"><i data-lucide="shield" class="w-3.5 h-3.5"></i>Entregar EPI</button>'
        . '<button type="button" id="gobh-guide-nueva-form" onclick="gobhPrlNew()" class="' . htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) . ' inline-flex"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva formación</button>'
        . gobh_guide_button('prl')) ?>

  <?php if ($alertaCad['total'] > 0):
      $alertaGrave = $alertaCad['vencidos'] > 0;
      $cls = $alertaGrave ? 'bg-rose-50 border-rose-200 text-rose-800' : 'bg-amber-50 border-amber-200 text-amber-800'; ?>
  <!-- Alerta automática de caducidad: se dispara al entrar en la vista (una vez
       al día por usuario) y notifica a los responsables vía gob_notify. -->
  <div class="rounded-xl border <?= $cls ?> px-4 py-3 mb-4 flex items-start gap-3">
    <i data-lucide="<?= $alertaGrave ? 'shield-alert' : 'calendar-clock' ?>" class="w-5 h-5 mt-0.5 shrink-0"></i>
    <div class="flex-1">
      <p class="text-[13px] font-bold">
        <?php if ($alertaCad['vencidos'] > 0): ?><?= (int)$alertaCad['vencidos'] ?> registro(s) de PRL/EPI YA CADUCADOS<?php endif; ?>
        <?php if ($alertaCad['vencidos'] > 0 && $alertaCad['proximos'] > 0): ?> · <?php endif; ?>
        <?php if ($alertaCad['proximos'] > 0): ?><?= (int)$alertaCad['proximos'] ?> caducan en los próximos <?= (int)$alertaCad['dias'] ?> días<?php endif; ?>
      </p>
      <p class="text-[11.5px] opacity-90 mt-0.5">
        <?php
        $lineas = [];
        foreach (array_merge($alertaCad['resumen']['prl_caducadas'], $alertaCad['resumen']['epi_caducados'],
                             $alertaCad['resumen']['prl_proximas'], $alertaCad['resumen']['epi_proximos']) as $c) {
            $lineas[] = ($c['trabajador'] ?: '#' . $c['trabajador_id']) . ' · ' . $c['concepto'] . ' (' . gob_date_es($c['fecha_caducidad']) . ')';
        }
        echo s(implode(' · ', array_slice($lineas, 0, 6))) . (count($lineas) > 6 ? ' … y ' . (count($lineas) - 6) . ' más' : '');
        ?>
      </p>
      <p class="text-[10.5px] opacity-70 mt-1">
        <?= $alertaCad['notificado']
              ? 'Aviso enviado hoy a los responsables (jefes de obra y administrador) en sus notificaciones.'
              : 'Los responsables ya fueron avisados hoy; el aviso se repite una vez al día.' ?>
        Umbral: <code>gob_dias_alerta</code> = <?= (int)$alertaCad['dias'] ?> días.
      </p>
    </div>
    <button type="button" onclick="gobhPrlRevisarCaducidades()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> inline-flex shrink-0"><i data-lucide="search-check" class="w-3.5 h-3.5"></i>Ver detalle</button>
  </div>
  <?php endif; ?>

  <div id="gobh-guide-kpis"><?= gob_kpis([
      ['label' => 'Formaciones vigentes', 'value' => $kVig, 'color' => 'emerald', 'icon' => 'badge-check', 'url' => 'router.php?view=gobh_prl&est=vigente'],
      ['label' => 'Caducan ≤' . $diasAlerta . ' días', 'value' => $kPronto, 'color' => 'orange', 'icon' => 'calendar-clock'],
      ['label' => 'Caducadas',            'value' => $kCad, 'color' => 'rose', 'icon' => 'shield-x', 'url' => 'router.php?view=gobh_prl&est=caducada'],
      ['label' => 'EPIs entregados',      'value' => $kEpi, 'color' => 'blue', 'icon' => 'shield',
       'sub' => (count($alertaCad['resumen']['epi_caducados']) + count($alertaCad['resumen']['epi_proximos'])) . ' con caducidad a vigilar'],
  ]) ?></div>

  <form id="gobh-guide-filtros" hx-get="router.php?view=gobh_prl" hx-target="#main-content" hx-swap="innerHTML"
        hx-trigger="change" class="flex flex-wrap items-center gap-2 mb-3">
    <select name="trab" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="0">Todos los trabajadores</option>
      <?php foreach ($trabOpts as $tid => $tn): ?><option value="<?= (int)$tid ?>" <?= $trab === (int)$tid ? 'selected' : '' ?>><?= s($tn) ?></option><?php endforeach; ?>
    </select>
    <select name="est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los estados</option>
      <?php foreach (gobh_estados_prl() as $k => $v): ?><option value="<?= s($k) ?>" <?= $est === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
  </form>

  <div class="grid grid-cols-1 lg:grid-cols-5 gap-4">
    <!-- Formaciones PRL -->
    <div id="gobh-guide-formaciones" class="lg:col-span-3 bg-surface rounded-xl border border-slate-200 overflow-hidden">
      <div class="px-3.5 py-2.5 border-b border-slate-100 bg-slate-50/60"><p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="graduation-cap" class="w-3.5 h-3.5 text-indigo-500"></i>Formación PRL</p></div>
      <div class="overflow-x-auto"><table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200"><tr><?= gob_th_plain('Trabajador') ?><?= gob_th_plain('Formación') ?><?= gob_th_plain('Estado') ?><?= gob_th_plain('Caducidad') ?><?= gob_th_plain('', 'right') ?></tr></thead>
        <tbody>
          <?php if (!$prl) echo gob_empty(5, 'Sin formación PRL registrada.', 'graduation-cap'); ?>
          <?php foreach ($prl as $r):
              $json = s(json_encode($r, JSON_UNESCAPED_UNICODE)); ?>
          <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
            <td class="px-3 py-2 text-[12px] font-medium"><?= s((string)($r['trab_nombre'] ?? '—')) ?></td>
            <td class="px-3 py-2"><?= s((string)$r['formacion']) ?></td>
            <td class="px-3 py-2"><?= gob_badge(gobh_estados_prl(), $r['estado']) ?></td>
            <td class="px-3 py-2"><?= gob_countdown_chip($r['fecha_caducidad']) ?></td>
            <td class="px-3 py-2 text-right whitespace-nowrap">
              <button type="button" onclick='gobhPrlEdit(<?= $json ?>)' class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?> inline-flex"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
              <button type="button" onclick="gobhPrlDelete(<?= (int)$r['id'] ?>)" class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?> inline-flex"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>

    <!-- EPIs entregados -->
    <div id="gobh-guide-epis" class="lg:col-span-2 bg-surface rounded-xl border border-slate-200 overflow-hidden">
      <div class="px-3.5 py-2.5 border-b border-slate-100 bg-slate-50/60"><p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="shield" class="w-3.5 h-3.5 text-indigo-500"></i>EPIs entregados</p></div>
      <div class="overflow-x-auto max-h-[480px] overflow-y-auto"><table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200 sticky top-0"><tr><?= gob_th_plain('Trabajador') ?><?= gob_th_plain('EPI') ?><?= gob_th_plain('Entrega') ?><?= gob_th_plain('Caducidad') ?><?= gob_th_plain('', 'right') ?></tr></thead>
        <tbody>
          <?php if (!$epis) echo gob_empty(5, 'Sin EPIs entregados.', 'shield-off'); ?>
          <?php foreach ($epis as $e): ?>
          <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
            <td class="px-3 py-2 text-[12px] font-medium"><?= s((string)($e['trab_nombre'] ?? '—')) ?></td>
            <td class="px-3 py-2 text-[12px]"><?= s((string)$e['epi']) ?></td>
            <td class="px-3 py-2 text-[11.5px] text-secondary whitespace-nowrap"><?= s(gob_date_es($e['fecha_entrega'])) ?></td>
            <td class="px-3 py-2"><?= !empty($e['fecha_caducidad']) ? gob_countdown_chip((string)$e['fecha_caducidad']) : '<span class="text-secondary text-[11px]">Sin caducidad</span>' ?></td>
            <td class="px-3 py-2 text-right"><button type="button" onclick="gobhEpiDelete(<?= (int)$e['id'] ?>)" class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?> inline-flex"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>
  </div>

  <!-- Modal formación PRL -->
  <div id="gobh-prl-modal" data-gobh-modal style="display:none" class="fixed inset-0 z-[300] bg-slate-900/50 items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-lg w-full my-8">
      <form hx-boost="false" id="gobh-prl-form" class="p-5" onsubmit="return gobhPrlSubmit(event)">
        <input type="hidden" name="id">
        <div class="flex items-center justify-between mb-4">
          <h3 id="gobh-prl-modal-title" class="text-[15px] font-bold text-slate-900">Nueva formación PRL</h3>
          <button type="button" onclick="gobhPrlClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2"><?= gob_label('Trabajador', true) ?><select name="trabajador_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="">— Selecciona —</option><?php foreach ($trabOpts as $tid => $tn): ?><option value="<?= (int)$tid ?>"><?= s($tn) ?></option><?php endforeach; ?></select><p data-err="trabajador_id" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= gob_label('Formación', true) ?><input name="formacion" placeholder="PRL 20h construcción…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="formacion" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Fecha') ?><input name="fecha" type="date" value="<?= date('Y-m-d') ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Caducidad') ?><input name="fecha_caducidad" type="date" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        </div>
        <p class="text-[11px] text-slate-400 mt-3 flex items-center gap-1"><i data-lucide="info" class="w-3 h-3"></i>El estado (vigente/caducada) se deriva de la fecha de caducidad.</p>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="gobhPrlClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal EPI -->
  <div id="gobh-epi-modal" data-gobh-modal style="display:none" class="fixed inset-0 z-[300] bg-slate-900/50 items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-lg w-full my-8">
      <form hx-boost="false" id="gobh-epi-form" class="p-5" onsubmit="return gobhEpiSubmit(event)">
        <div class="flex items-center justify-between mb-4">
          <h3 class="text-[15px] font-bold text-slate-900">Entregar EPI</h3>
          <button type="button" onclick="gobhEpiClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2"><?= gob_label('Trabajador', true) ?><select name="trabajador_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="">— Selecciona —</option><?php foreach ($trabOpts as $tid => $tn): ?><option value="<?= (int)$tid ?>"><?= s($tn) ?></option><?php endforeach; ?></select><p data-err="trabajador_id" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= gob_label('EPI', true) ?><input name="epi" placeholder="Casco, guantes, arnés…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="epi" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Fecha de entrega') ?><input name="fecha_entrega" type="date" value="<?= date('Y-m-d') ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Caducidad (opcional)') ?><input name="fecha_caducidad" type="date" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div class="md:col-span-2"><?= gob_label('Notas') ?><input name="notas" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        </div>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="gobhEpiClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Registrar EPI</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal informe "Revisar caducidades" -->
  <div id="gobh-prl-cad-modal" data-gobh-modal style="display:none" class="fixed inset-0 z-[300] bg-slate-900/50 items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-2xl w-full my-8">
      <div class="p-5">
        <div class="flex items-center justify-between mb-4">
          <h3 class="text-[15px] font-bold text-slate-900">Revisión de caducidades PRL</h3>
          <button type="button" onclick="gobhPrlCadClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div id="gobh-prl-cad-body" class="text-[12.5px] text-secondary">Comprobando…</div>
      </div>
    </div>
  </div>
</div>
<script data-fragment-script="gobh-guide-steps-prl">
window.gobhGuideSteps = window.gobhGuideSteps || {};
window.gobhGuideSteps.prl = [
  { sel: null, title: 'EPIs y formación PRL', text: 'Prevención de riesgos laborales: formaciones con caducidad y equipos de protección individual (EPIs) entregados a la plantilla. Al entrar en esta vista se avisa automáticamente (una vez al día) a los responsables si hay algo caducado o a punto de caducar.' },
  { sel: '#gobh-guide-kpis', title: 'Indicadores', text: 'Formaciones vigentes, las que caducan dentro del plazo de aviso configurado, las ya caducadas y el total de EPIs entregados. Haz clic en «Vigentes» o «Caducadas» para filtrar el listado.' },
  { sel: '#gobh-guide-filtros', title: 'Filtros', text: 'Filtra por trabajador y por estado de la formación (vigente/caducada/pendiente).' },
  { sel: '#gobh-guide-formaciones', title: 'Formación PRL', text: 'El estado se calcula automáticamente a partir de la fecha de caducidad; la cuenta atrás avisa cuando se acerca el vencimiento. Aquí se edita o elimina cada formación.' },
  { sel: '#gobh-guide-epis', title: 'EPIs entregados', text: 'Registro de qué equipo de protección se entregó a cada trabajador y cuándo. Desde esta versión los EPIs también pueden tener fecha de caducidad (cascos, arneses…), que se vigila igual que la formación.' },
  { sel: '#gobh-guide-nueva-form', title: 'Nueva formación', text: 'Registra una formación PRL para un trabajador con su fecha y, si aplica, su caducidad.' },
  { sel: '#gobh-guide-entregar-epi', title: 'Entregar EPI', text: 'Registra la entrega de un equipo de protección a un trabajador.' },
  { sel: '#gobh-guide-revisar', title: 'Revisar caducidades', text: 'Abre bajo demanda el mismo informe que dispara el aviso automático: qué está caducado y qué vence dentro del plazo configurado (gob_dias_alerta).' },
  { sel: '#gobh-guide-export', title: 'Exportar', text: 'Descarga el listado (con los filtros aplicados) en Excel o PDF.' }
];
</script>
<?= gobh_guide_engine_js() ?>
<?= gob_shared_js() ?><?= gobh_date_esc_js() ?>
<script data-fragment-script="gobh-prl">
(function () {
  if (window.__gobhPrlInit) return; window.__gobhPrlInit = true;
  var URL = 'router.php?view=gobh_prl';
  // NUNCA recargar con window.location.href: en producción esa URL es la de
  // admin.php (el shell completo del core), así que htmx inyectaba la PÁGINA
  // ENTERA —sidebar, cabecera, otro #main-content y una segunda copia de estos
  // modales y formularios con los MISMOS id— dentro del área de contenido;
  // a partir de ahí getElementById devolvía el formulario equivocado y se
  // guardaban sus valores por defecto (fechas vacías) en vez de lo tecleado.
  // Recargamos siempre el FRAGMENTO por router.php, conservando los filtros.
  function reloadView() {
    if (!window.htmx) return;
    var p = new URLSearchParams(window.location.search || '');
    p.delete('action'); p.delete('partial'); p.delete('id');
    p.set('view', 'gobh_prl');
    htmx.ajax('GET', 'router.php?' + p.toString(), { target: '#main-content', swap: 'innerHTML' });
  }
  // Visibilidad de modales por UN SOLO mecanismo (style.display). Mezclar la
  // clase `hidden` con la utilidad `flex` deja el resultado a merced del orden
  // del CSS compilado y, si algún día hubiera un display inline, la clase no
  // podría cerrarlo nunca.
  function openModal(id) { var el = document.getElementById(id); if (el) el.style.display = 'flex'; }
  function closeModal(id) { var el = document.getElementById(id); if (el) el.style.display = 'none'; }
  /** El formulario REAL del evento de submit: nunca se re-busca por id (si
   *  hubiera dos instancias del modal en el DOM, getElementById devolvería la
   *  equivocada y se enviarían SUS valores por defecto, no los tecleados). */
  function eventForm(e) {
    var t = e && (e.target || e.srcElement);
    if (t && t.tagName === 'FORM') return t;
    return (t && t.closest) ? t.closest('form') : null;
  }
  function clearErrs(f) { f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }
  function showErrs(f, errs) { Object.keys(errs).forEach(function (kk) { var p = f.querySelector('[data-err="' + kk + '"]'); if (p) { p.textContent = errs[kk]; p.classList.remove('hidden'); } }); }

  // PRL
  function prlForm() { return document.getElementById('gobh-prl-form'); }
  window.gobhPrlClose = function () { closeModal('gobh-prl-modal'); };
  window.gobhPrlNew = function () {
    var f = prlForm(); f.reset(); clearErrs(f); f.querySelector('[name=id]').value = '';
    document.getElementById('gobh-prl-modal-title').textContent = 'Nueva formación PRL';
    openModal('gobh-prl-modal'); if (window.lucide) lucide.createIcons();
  };
  window.gobhPrlEdit = function (d) {
    var f = prlForm(); f.reset(); clearErrs(f);
    ['id','trabajador_id','formacion','fecha','fecha_caducidad'].forEach(function (kk) { if (f.elements[kk] && d[kk] != null) f.elements[kk].value = d[kk]; });
    document.getElementById('gobh-prl-modal-title').textContent = 'Editar formación PRL';
    openModal('gobh-prl-modal'); if (window.lucide) lucide.createIcons();
  };
  window.gobhPrlSubmit = function (e) {
    e.preventDefault(); var f = eventForm(e) || prlForm(); if (!f) return false; clearErrs(f);
    gobPost(URL + '&action=gobh_prl_save', new FormData(f), function (j) {
      if (j && j.ok) { gobhPrlClose(); reloadView(); } else if (j && j.errors) showErrs(f, j.errors);
    });
    return false;
  };
  window.gobhPrlDelete = function (id) {
    gobConfirm('Se eliminará la formación PRL.', function () {
      gobPost(URL + '&action=gobh_prl_delete', { id: id }, function (j) { if (j && j.ok !== false) reloadView(); });
    }, { title: '¿Eliminar formación?' });
  };

  // EPIs
  function epiForm() { return document.getElementById('gobh-epi-form'); }
  window.gobhEpiClose = function () { closeModal('gobh-epi-modal'); };
  window.gobhEpiNew = function () {
    var f = epiForm(); f.reset(); clearErrs(f);
    openModal('gobh-epi-modal'); if (window.lucide) lucide.createIcons();
  };
  window.gobhEpiSubmit = function (e) {
    e.preventDefault(); var f = eventForm(e) || epiForm(); if (!f) return false; clearErrs(f);
    gobPost(URL + '&action=gobh_epi_save', new FormData(f), function (j) {
      if (j && j.ok) { gobhEpiClose(); reloadView(); } else if (j && j.errors) showErrs(f, j.errors);
    });
    return false;
  };
  window.gobhEpiDelete = function (id) {
    gobConfirm('Se eliminará el registro de entrega de EPI.', function () {
      gobPost(URL + '&action=gobh_epi_delete', { id: id }, function (j) { if (j && j.ok !== false) reloadView(); });
    }, { title: '¿Eliminar EPI?' });
  };

  // ── Revisar caducidades (bajo demanda) ───────────────────────────────────
  window.gobhPrlRevisarCaducidades = function () {
    var body = document.getElementById('gobh-prl-cad-body');
    body.innerHTML = 'Comprobando…';
    openModal('gobh-prl-cad-modal'); if (window.lucide) lucide.createIcons();
    gobPost(URL + '&action=gobh_prl_caducidades', {}, function (j) {
      if (!j || j.ok === false) { body.innerHTML = '<p class="text-rose-600">Error al comprobar caducidades.</p>'; return; }
      var html = '';
      function tabla(titulo, rows, colorCls) {
        if (!rows.length) return '';
        var t = '<p class="font-semibold ' + colorCls + ' mt-3 mb-1.5">' + titulo + ' (' + rows.length + ')</p>';
        t += '<table class="w-full text-[12.5px] mb-2"><tbody>';
        rows.forEach(function (r) {
          t += '<tr class="border-b border-slate-100"><td class="py-1 pr-2 font-medium">' + r.trabajador + '</td><td class="py-1 pr-2">' + r.formacion + '</td><td class="py-1 pr-2 text-right whitespace-nowrap">' + r.fecha_caducidad + ' (' + (r.dias >= 0 ? '+' : '') + r.dias + 'd)</td></tr>';
        });
        t += '</tbody></table>';
        return t;
      }
      html += tabla('Caducadas', j.caducadas || [], 'text-rose-600');
      html += tabla('Próximas a vencer (≤' + j.dias_alerta + ' días)', j.proximas || [], 'text-amber-600');
      if (!html) html = '<p class="flex items-center gap-2 text-emerald-600"><i data-lucide="badge-check" class="w-4 h-4"></i>Sin formaciones caducadas ni próximas a vencer.</p>';
      body.innerHTML = html;
      if (window.lucide) lucide.createIcons();
    });
  };
  window.gobhPrlCadClose = function () { closeModal('gobh-prl-cad-modal'); };
})();
</script>
