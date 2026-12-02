<?php
/**
 * CORECONS · D5 RRHH — FICHA de trabajador con pestañas.
 * Cabecera con categoría/oficio, coste/hora, estado y contacto + KPIs de horas.
 * Pestañas: Resumen (historial de horas imputadas desde go_fichajes por obra),
 * Ausencias (go_ausencias), EPIs entregados (go_epis vía epi_save/epi_delete) y
 * Formación PRL (go_prl con caducidad). Cada form de pestaña conserva &tab=<tab>.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
go_require('ver');

$flash = $module_action_result ?? null;
$id    = (int)($_GET['id'] ?? 0);
$tab   = (string)($_GET['tab'] ?? 'resumen');

$st = $pdo->prepare("SELECT * FROM go_trabajadores WHERE id = ?");
$st->execute([$id]);
$t = $st->fetch();

if (!$t) {
    echo '<div data-module-root="crm_gestion_obras" class="p-8 text-center text-secondary">'
       . go_page_header('users', 'Trabajador no encontrado', '', '', 'router.php?view=obras_trabajadores', 'Volver a trabajadores')
       . '<p class="text-sm">El trabajador solicitado no existe.</p></div>' . go_shared_js();
    return;
}

$cats  = $pdo->query("SELECT nombre, label FROM go_categorias ORDER BY label")->fetchAll(PDO::FETCH_KEY_PAIR);
$catLbl = $cats[$t['categoria']] ?? $t['categoria'];

// KPIs de horas imputadas
$kHoras = (float)$pdo->query("SELECT COALESCE(SUM(horas),0) FROM go_fichajes WHERE trabajador_id = " . $id)->fetchColumn();
$kHoras30 = (float)$pdo->query("SELECT COALESCE(SUM(horas),0) FROM go_fichajes WHERE trabajador_id = $id AND date(fecha) >= " . go_sql_date_add_days($pdo, -30) . "")->fetchColumn();
$kCoste = round($kHoras * (float)$t['coste_hora'], 2);
$nAus   = (int)$pdo->query("SELECT COUNT(*) FROM go_ausencias WHERE trabajador_id = $id")->fetchColumn();
$nEpi   = (int)$pdo->query("SELECT COUNT(*) FROM go_epis WHERE trabajador_id = $id")->fetchColumn();
$nPrl   = (int)$pdo->query("SELECT COUNT(*) FROM go_prl WHERE trabajador_id = $id")->fetchColumn();

$base = 'router.php?view=obras_trabajador_detalle&id=' . $id;
$tabs = [
    'resumen'   => ['label' => 'Resumen y horas', 'url' => $base . '&tab=resumen',   'icon' => 'gauge'],
    'ausencias' => ['label' => 'Ausencias',       'url' => $base . '&tab=ausencias', 'icon' => 'calendar-off', 'count' => $nAus],
    'epis'      => ['label' => 'EPIs',            'url' => $base . '&tab=epis',      'icon' => 'shield', 'count' => $nEpi],
    'prl'       => ['label' => 'Formación PRL',    'url' => $base . '&tab=prl',       'icon' => 'graduation-cap', 'count' => $nPrl],
];
if (!isset($tabs[$tab])) $tab = 'resumen';
?>
<div data-module-root="crm_gestion_obras" x-data>
  <?= go_flash_toast($flash) ?><?= go_saved_toast() ?>
  <?= go_page_header('user', s((string)$t['nombre']),
        s($catLbl) . ' · ' . go_money((float)$t['coste_hora']) . '/h',
        go_badge(go_estados_trabajador(), $t['estado'])
        . ((int)$t['es_jefe_obra'] === 1 ? ' <span class="' . s(ui_badge_classes('info', 'soft', 'xs')) . '"><i data-lucide="shield-check" class="w-3 h-3"></i>Jefe de obra</span>' : ''),
        'router.php?view=obras_trabajadores', 'Volver a trabajadores') ?>

  <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3 mb-4">
    <?php
    $coreKpis = [
        ['id' => 'trabajador_horas_total', 'label' => 'Horas imputadas (total)', 'value' => number_format($kHoras, 1, ',', '.') . ' h'],
        ['id' => 'trabajador_horas_30_dias', 'label' => 'Horas últimos 30 días', 'value' => number_format($kHoras30, 1, ',', '.') . ' h'],
        ['id' => 'trabajador_coste_imputado', 'label' => 'Coste imputado', 'value' => go_money($kCoste)],
        ['id' => 'trabajador_contacto', 'label' => 'Contacto', 'value' => (string)($t['telefono'] ?: '—')],
    ];
    foreach ($coreKpis as $coreKpiCard) {
        $coreKpiCard['tone'] = 'neutral';
        $coreKpiCard['surface'] = true;
        $coreKpiCard['density'] = 'compact';
        include __DIR__ . '/../../../views/partials/core_kpi_card.php';
    }
    unset($coreKpiCard, $coreKpis);
    ?>
  </div>

  <?= go_tabs($tabs, $tab, '#main-content') ?>

  <div id="go-trab-tab">
  <?php if ($tab === 'resumen'):
      // Historial de horas imputadas agrupado por obra
      $st = $pdo->prepare("SELECT f.obra_id, o.numero, o.nombre AS obra_nombre,
                                  SUM(f.horas) AS horas, COUNT(*) AS n, MAX(f.fecha) AS ultima
                             FROM go_fichajes f LEFT JOIN go_obras o ON o.id = f.obra_id
                            WHERE f.trabajador_id = ? GROUP BY f.obra_id ORDER BY horas DESC");
      $st->execute([$id]);
      $porObra = $st->fetchAll();
      $st = $pdo->prepare("SELECT f.*, o.numero, o.nombre AS obra_nombre
                             FROM go_fichajes f LEFT JOIN go_obras o ON o.id = f.obra_id
                            WHERE f.trabajador_id = ? ORDER BY date(f.fecha) DESC, f.id DESC LIMIT 20");
      $st->execute([$id]);
      $ultimos = $st->fetchAll(); ?>
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
      <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
        <div class="px-3.5 py-2.5 border-b border-secondary/10 bg-neutral/30"><p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="hard-hat" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Horas por obra</p></div>
        <div class="overflow-x-auto"><table class="w-full text-[13px]">
          <thead class="bg-neutral/30 border-b border-secondary/10"><tr><?= go_th_plain('Obra') ?><?= go_th_plain('Fichajes', 'right') ?><?= go_th_plain('Horas', 'right') ?><?= go_th_plain('Última', 'right') ?></tr></thead>
          <tbody>
            <?php if (!$porObra) echo go_empty(4, 'Sin horas imputadas todavía.', 'clock'); ?>
            <?php foreach ($porObra as $o): ?>
            <tr class="border-b border-secondary/5">
              <td class="px-3 py-2"><span class="font-semibold text-primary"><?= s((string)($o['numero'] ?? '—')) ?></span><div class="text-[11.5px] text-secondary truncate max-w-[200px]"><?= s((string)($o['obra_nombre'] ?? 'Obra #' . $o['obra_id'])) ?></div></td>
              <td class="px-3 py-2 text-right tabular-nums"><?= (int)$o['n'] ?></td>
              <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= number_format((float)$o['horas'], 1, ',', '.') ?> h</td>
              <td class="px-3 py-2 text-right text-secondary text-[12px]"><?= s(go_date_es($o['ultima'])) ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
      </div>
      <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
        <div class="px-3.5 py-2.5 border-b border-secondary/10 bg-neutral/30"><p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="history" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Últimos fichajes</p></div>
        <div class="overflow-x-auto"><table class="w-full text-[13px]">
          <thead class="bg-neutral/30 border-b border-secondary/10"><tr><?= go_th_plain('Fecha') ?><?= go_th_plain('Obra') ?><?= go_th_plain('Tipo') ?><?= go_th_plain('Horas', 'right') ?></tr></thead>
          <tbody>
            <?php if (!$ultimos) echo go_empty(4, 'Sin fichajes.', 'clock'); ?>
            <?php foreach ($ultimos as $f): ?>
            <tr class="border-b border-secondary/5">
              <td class="px-3 py-2 text-secondary text-[12px]"><?= s(go_date_es($f['fecha'])) ?></td>
              <td class="px-3 py-2 text-[12px]"><?= s((string)($f['numero'] ?? ('#' . $f['obra_id']))) ?></td>
              <td class="px-3 py-2"><?= go_badge(go_tipos_fichaje(), $f['tipo']) ?></td>
              <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= number_format((float)$f['horas'], 1, ',', '.') ?> h</td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
      </div>
    </div>

  <?php elseif ($tab === 'ausencias'):
      $st = $pdo->prepare("SELECT * FROM go_ausencias WHERE trabajador_id = ? ORDER BY date(fecha_inicio) DESC");
      $st->execute([$id]);
      $aus = $st->fetchAll(); ?>
    <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <div class="flex items-center justify-between px-3.5 py-2.5 border-b border-secondary/10 bg-neutral/30">
        <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="calendar-off" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Ausencias registradas</p>
        <a href="router.php?view=obras_ausencias&trab=<?= $id ?>" hx-get="router.php?view=obras_ausencias&trab=<?= $id ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-[11px] text-tertiary hover:underline">Gestionar en calendario →</a>
      </div>
      <div class="overflow-x-auto"><table class="w-full text-[13px]">
        <thead class="bg-neutral/30 border-b border-secondary/10"><tr><?= go_th_plain('Tipo') ?><?= go_th_plain('Desde') ?><?= go_th_plain('Hasta') ?><?= go_th_plain('Turno') ?><?= go_th_plain('Notas') ?></tr></thead>
        <tbody>
          <?php if (!$aus) echo go_empty(5, 'Sin ausencias registradas.', 'calendar-check'); ?>
          <?php foreach ($aus as $a): ?>
          <tr class="border-b border-secondary/5">
            <td class="px-3 py-2"><?= go_badge(go_tipos_ausencia(), $a['tipo']) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s(go_date_es($a['fecha_inicio'])) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s(go_date_es($a['fecha_fin'])) ?></td>
            <td class="px-3 py-2 text-[12px]"><?= s((string)($a['turno'] ?: 'Completo')) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px] truncate max-w-[280px]"><?= s((string)($a['notas'] ?: '—')) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>

  <?php elseif ($tab === 'epis'):
      $st = $pdo->prepare("SELECT * FROM go_epis WHERE trabajador_id = ? ORDER BY date(fecha_entrega) DESC, id DESC");
      $st->execute([$id]);
      $epis = $st->fetchAll(); ?>
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
      <div class="lg:col-span-2 bg-surface rounded-xl border border-secondary/10 overflow-hidden">
        <div class="px-3.5 py-2.5 border-b border-secondary/10 bg-neutral/30"><p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="shield" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>EPIs entregados</p></div>
        <div class="overflow-x-auto"><table class="w-full text-[13px]">
          <thead class="bg-neutral/30 border-b border-secondary/10"><tr><?= go_th_plain('EPI') ?><?= go_th_plain('Entrega') ?><?= go_th_plain('Notas') ?><?= go_th_plain('', 'right') ?></tr></thead>
          <tbody>
            <?php if (!$epis) echo go_empty(4, 'Sin EPIs entregados.', 'shield-off'); ?>
            <?php foreach ($epis as $e): ?>
            <tr class="border-b border-secondary/5">
              <td class="px-3 py-2 font-semibold"><?= s((string)$e['epi']) ?></td>
              <td class="px-3 py-2 text-secondary text-[12px]"><?= s(go_date_es($e['fecha_entrega'])) ?></td>
              <td class="px-3 py-2 text-secondary text-[12px] truncate max-w-[220px]"><?= s((string)($e['notas'] ?: '—')) ?></td>
              <td class="px-3 py-2 text-right"><button type="button" aria-label="Eliminar entrega de EPI" title="Eliminar entrega de EPI" onclick="goEpiDelete(<?= (int)$e['id'] ?>)" class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
      </div>
      <div class="bg-surface rounded-xl border border-secondary/10 p-4">
        <p class="text-[12px] font-semibold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="plus-circle" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Registrar entrega de EPI</p>
        <form onsubmit="return goEpiSubmit(event)" class="space-y-2.5">
          <input type="hidden" name="trabajador_id" value="<?= $id ?>">
          <div><?= go_label('EPI', true) ?><input name="epi" placeholder="Casco, guantes, arnés…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="epi" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= go_label('Fecha de entrega') ?><input name="fecha_entrega" type="date" value="<?= date('Y-m-d') ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= go_label('Notas') ?><input name="notas" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> w-full">Registrar EPI</button>
        </form>
      </div>
    </div>

  <?php else: // prl
      $st = $pdo->prepare("SELECT * FROM go_prl WHERE trabajador_id = ? ORDER BY date(fecha_caducidad) IS NULL, date(fecha_caducidad) ASC");
      $st->execute([$id]);
      $prl = $st->fetchAll(); ?>
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
      <div class="lg:col-span-2 bg-surface rounded-xl border border-secondary/10 overflow-hidden">
        <div class="px-3.5 py-2.5 border-b border-secondary/10 bg-neutral/30"><p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="graduation-cap" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Formación PRL</p></div>
        <div class="overflow-x-auto"><table class="w-full text-[13px]">
          <thead class="bg-neutral/30 border-b border-secondary/10"><tr><?= go_th_plain('Formación') ?><?= go_th_plain('Estado') ?><?= go_th_plain('Fecha') ?><?= go_th_plain('Caducidad') ?><?= go_th_plain('', 'right') ?></tr></thead>
          <tbody>
            <?php if (!$prl) echo go_empty(5, 'Sin formación PRL registrada.', 'graduation-cap'); ?>
            <?php foreach ($prl as $p): ?>
            <tr class="border-b border-secondary/5">
              <td class="px-3 py-2 font-semibold"><?= s((string)$p['formacion']) ?></td>
              <td class="px-3 py-2"><?= go_badge(go_estados_prl(), $p['estado']) ?></td>
              <td class="px-3 py-2 text-secondary text-[12px]"><?= s(go_date_es($p['fecha'])) ?></td>
              <td class="px-3 py-2"><?= go_countdown_chip($p['fecha_caducidad']) ?></td>
              <td class="px-3 py-2 text-right"><button type="button" aria-label="Eliminar formación PRL" title="Eliminar formación PRL" onclick="goPrlDelete(<?= (int)$p['id'] ?>)" class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
      </div>
      <div class="bg-surface rounded-xl border border-secondary/10 p-4">
        <p class="text-[12px] font-semibold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="plus-circle" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Añadir formación PRL</p>
        <form onsubmit="return goPrlSubmit(event)" class="space-y-2.5">
          <input type="hidden" name="trabajador_id" value="<?= $id ?>">
          <div><?= go_label('Formación', true) ?><input name="formacion" placeholder="PRL 20h construcción…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="formacion" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= go_label('Fecha') ?><input name="fecha" type="date" value="<?= date('Y-m-d') ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= go_label('Fecha de caducidad') ?><input name="fecha_caducidad" type="date" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> w-full">Añadir formación</button>
        </form>
        <p class="text-[10.5px] text-secondary mt-2 flex items-center gap-1"><i data-lucide="info" class="w-3 h-3"></i>El estado se calcula por la fecha de caducidad (alerta ≤30 días).</p>
      </div>
    </div>
  <?php endif; ?>
  </div>
</div>
<?= go_shared_js() ?>
<script data-fragment-script="go-trab-det">
(function () {
  if (window.__goTrabDetInit) return; window.__goTrabDetInit = true;
  var URL = 'router.php?view=obras_trabajador_detalle&id=<?= $id ?>';
  function reloadTab(tab) { if (window.htmx) htmx.ajax('GET', URL + '&tab=' + tab, { target: '#main-content', swap: 'innerHTML' }); }

  window.goEpiSubmit = function (e) {
    e.preventDefault();
    var f = e.target; f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); });
    goPost(URL + '&action=epi_save', new FormData(f), function (j) {
      if (j && j.ok) reloadTab('epis');
      else if (j && j.errors) Object.keys(j.errors).forEach(function (k) { var p = f.querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); } });
    });
    return false;
  };
  window.goEpiDelete = function (id) {
    goConfirm('Se eliminará el registro de entrega de EPI.', function () {
      goPost(URL + '&action=epi_delete', { id: id }, function (j) { if (j && j.ok !== false) reloadTab('epis'); });
    }, { title: '¿Eliminar EPI?' });
  };
  window.goPrlSubmit = function (e) {
    e.preventDefault();
    var f = e.target; f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); });
    goPost(URL + '&action=prl_save', new FormData(f), function (j) {
      if (j && j.ok) reloadTab('prl');
      else if (j && j.errors) Object.keys(j.errors).forEach(function (k) { var p = f.querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); } });
    });
    return false;
  };
  window.goPrlDelete = function (id) {
    goConfirm('Se eliminará la formación PRL.', function () {
      goPost(URL + '&action=prl_delete', { id: id }, function (j) { if (j && j.ok !== false) reloadTab('prl'); });
    }, { title: '¿Eliminar formación?' });
  };
})();
</script>
