<?php
/**
 * Grupo Huerta · Administración — FICHA de trabajador con pestañas.
 * Cabecera con categoría/oficio, coste/hora, estado y contacto + KPIs de horas.
 * Pestañas: Resumen (horas imputadas a obra desde los partes validados y, al
 * lado, la presencia registrada en el FICHADOR DEL CORE por su user_id),
 * Ausencias (hue_ausencias), EPIs entregados (hue_epis vía epi_save/epi_delete) y
 * Formación PRL (hue_prl con caducidad). Cada form de pestaña conserva &tab=<tab>.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/hue_fichador.php';
hue_require('ver');

$flash = $module_action_result ?? null;
$id    = (int)($_GET['id'] ?? 0);
$tab   = (string)($_GET['tab'] ?? 'resumen');

$st = $pdo->prepare("SELECT * FROM hue_trabajadores WHERE id = ?");
$st->execute([$id]);
$t = $st->fetch();

if (!$t) {
    echo '<div data-module-root="huerta_erp" class="p-8 text-center text-secondary">'
       . hue_page_header('users', 'Trabajador no encontrado', '', '', 'router.php?view=hue_trabajadores', 'Volver a trabajadores')
       . '<p class="text-sm">El trabajador solicitado no existe.</p></div>' . hue_shared_js();
    return;
}

$cats  = $pdo->query("SELECT nombre, label FROM hue_categorias ORDER BY label")->fetchAll(PDO::FETCH_KEY_PAIR);
$catLbl = $cats[$t['categoria']] ?? $t['categoria'];

// KPIs: horas imputadas a obra (partes validados) + presencia del fichador del core
$kHoras = (float)$pdo->query("SELECT COALESCE(SUM(horas),0) FROM hue_partes WHERE estado = 'validado' AND trabajador_id = " . $id)->fetchColumn();
$kCoste = (float)$pdo->query("SELECT COALESCE(SUM(importe),0) FROM hue_costes WHERE origen = 'parte' AND origen_id IN (SELECT id FROM hue_partes WHERE trabajador_id = " . $id . ")")->fetchColumn();
$fichUser = hue_trabajadores_user_ids($pdo, [$id])[$id] ?? 0;
$fichDesde = date('Y-m-d', strtotime('-29 days'));
$fichDias = $fichUser ? (hue_fichador_horas($pdo, [$id], $fichDesde, date('Y-m-d'))[$id] ?? []) : [];
$kFich30 = array_sum($fichDias);
$nAus   = (int)$pdo->query("SELECT COUNT(*) FROM hue_ausencias WHERE trabajador_id = $id")->fetchColumn();
$nEpi   = (int)$pdo->query("SELECT COUNT(*) FROM hue_epis WHERE trabajador_id = $id")->fetchColumn();
$nPrl   = (int)$pdo->query("SELECT COUNT(*) FROM hue_prl WHERE trabajador_id = $id")->fetchColumn();

$base = 'router.php?view=hue_trabajador_detalle&id=' . $id;
$tabs = [
    'resumen'   => ['label' => 'Resumen y horas', 'url' => $base . '&tab=resumen',   'icon' => 'gauge'],
    'ausencias' => ['label' => 'Ausencias',       'url' => $base . '&tab=ausencias', 'icon' => 'calendar-off', 'count' => $nAus],
    'epis'      => ['label' => 'EPIs',            'url' => $base . '&tab=epis',      'icon' => 'shield', 'count' => $nEpi],
    'prl'       => ['label' => 'Formación PRL',    'url' => $base . '&tab=prl',       'icon' => 'graduation-cap', 'count' => $nPrl],
];
if (!isset($tabs[$tab])) $tab = 'resumen';
?>
<div data-module-root="huerta_erp" x-data>
  <?= hue_flash_toast($flash) ?><?= hue_saved_toast() ?>
  <?= hue_page_header('user', s((string)$t['nombre']),
        s($catLbl) . ' · ' . hue_money((float)$t['coste_hora']) . '/h',
        hue_badge(hue_estados_trabajador(), $t['estado'])
        . ((int)$t['es_jefe_obra'] === 1 ? ' <span class="' . s(ui_badge_classes('info', 'soft', 'xs')) . '"><i data-lucide="shield-check" class="w-3 h-3"></i>Jefe de obra</span>' : ''),
        'router.php?view=hue_trabajadores', 'Volver a trabajadores') ?>

  <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3 mb-4">
    <?php
    $coreKpis = [
        ['id' => 'trabajador_horas_total', 'label' => 'Horas en partes validados', 'value' => number_format($kHoras, 1, ',', '.') . ' h'],
        ['id' => 'trabajador_horas_fichadas', 'label' => 'Fichadas 30 días (core)', 'value' => $fichUser ? number_format($kFich30, 1, ',', '.') . ' h' : 'Sin enlazar'],
        ['id' => 'trabajador_coste_imputado', 'label' => 'Coste imputado a obras', 'value' => hue_money($kCoste)],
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

  <?= hue_tabs($tabs, $tab, '#main-content') ?>

  <div id="hue-trab-tab">
  <?php if ($tab === 'resumen'):
      // Horas imputadas a obra (partes validados) agrupadas por obra
      $st = $pdo->prepare("SELECT p.obra_id, o.numero, o.nombre AS obra_nombre,
                                  SUM(p.horas) AS horas, COUNT(*) AS n, MAX(p.fecha) AS ultima
                             FROM hue_partes p LEFT JOIN hue_obras o ON o.id = p.obra_id
                            WHERE p.trabajador_id = ? AND p.estado = 'validado'
                            GROUP BY p.obra_id, o.numero, o.nombre ORDER BY horas DESC");
      $st->execute([$id]);
      $porObra = $st->fetchAll();
      // Horas en partes por día (últimos 30) para cruzar con el fichador
      $st = $pdo->prepare("SELECT fecha, SUM(horas) AS horas FROM hue_partes WHERE trabajador_id = ? AND fecha >= ? GROUP BY fecha");
      $st->execute([$id, $fichDesde]);
      $partesDia = [];
      foreach ($st->fetchAll() as $pd) { $partesDia[substr((string)$pd['fecha'], 0, 10)] = (float)$pd['horas']; }
      $diasTabla = array_unique(array_merge(array_keys($fichDias), array_keys($partesDia)));
      rsort($diasTabla);
      $diasTabla = array_slice($diasTabla, 0, 14);
      $fichUrl = hue_fichador_vista_url($pdo); ?>
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
      <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
        <div class="px-3.5 py-2.5 border-b border-secondary/10 bg-neutral/30"><p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="hard-hat" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Horas imputadas por obra (partes validados)</p></div>
        <div class="overflow-x-auto"><table class="w-full text-[13px]">
          <thead class="bg-neutral/30 border-b border-secondary/10"><tr><?= hue_th_plain('Obra') ?><?= hue_th_plain('Partes', 'right') ?><?= hue_th_plain('Horas', 'right') ?><?= hue_th_plain('Último', 'right') ?></tr></thead>
          <tbody>
            <?php if (!$porObra) echo hue_empty(4, 'Sin partes validados todavía.', 'clipboard-list'); ?>
            <?php foreach ($porObra as $o): ?>
            <tr class="border-b border-secondary/5">
              <td class="px-3 py-2"><span class="font-semibold text-primary"><?= s((string)($o['numero'] ?? '—')) ?></span><div class="text-[11.5px] text-secondary truncate max-w-[200px]"><?= s((string)($o['obra_nombre'] ?? 'Obra #' . $o['obra_id'])) ?></div></td>
              <td class="px-3 py-2 text-right tabular-nums"><?= (int)$o['n'] ?></td>
              <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= number_format((float)$o['horas'], 1, ',', '.') ?> h</td>
              <td class="px-3 py-2 text-right text-secondary text-[12px]"><?= s(hue_date_es($o['ultima'])) ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
      </div>
      <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
        <div class="flex items-center justify-between px-3.5 py-2.5 border-b border-secondary/10 bg-neutral/30">
          <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="clock" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Fichador del core vs partes (últimos días)</p>
          <a href="<?= s($fichUrl) ?>" hx-get="<?= s($fichUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-[11px] text-tertiary hover:underline">Abrir fichador →</a>
        </div>
        <?php if (!$fichUser): ?>
          <p class="px-3.5 py-6 text-[12.5px] text-secondary text-center"><i data-lucide="link-2-off" class="w-5 h-5 mx-auto mb-2"></i>Este trabajador no tiene usuario del CRM enlazado: asígnaselo en su ficha (o en su ficha de técnico) para ver aquí sus fichajes.</p>
        <?php else: ?>
        <div class="overflow-x-auto"><table class="w-full text-[13px]">
          <thead class="bg-neutral/30 border-b border-secondary/10"><tr><?= hue_th_plain('Día') ?><?= hue_th_plain('Fichado', 'right') ?><?= hue_th_plain('En partes', 'right') ?><?= hue_th_plain('Diferencia', 'right') ?></tr></thead>
          <tbody>
            <?php if (!$diasTabla) echo hue_empty(4, 'Sin fichajes ni partes en los últimos 30 días.', 'clock'); ?>
            <?php foreach ($diasTabla as $dia):
                $hf = (float)($fichDias[$dia] ?? 0); $hp = (float)($partesDia[$dia] ?? 0); $dif = round($hp - $hf, 2); ?>
            <tr class="border-b border-secondary/5">
              <td class="px-3 py-2 text-secondary text-[12px]"><?= s(hue_date_es($dia)) ?></td>
              <td class="px-3 py-2 text-right tabular-nums"><?= isset($fichDias[$dia]) ? number_format($hf, 1, ',', '.') . ' h' : '—' ?></td>
              <td class="px-3 py-2 text-right tabular-nums"><?= isset($partesDia[$dia]) ? number_format($hp, 1, ',', '.') . ' h' : '—' ?></td>
              <td class="px-3 py-2 text-right tabular-nums"><?= $dif > 0.25 ? '<span data-ds-accent="warning" data-ds-accent-role="text" class="font-semibold">+' . number_format($dif, 1, ',', '.') . ' h</span>' : '<span class="text-secondary">' . number_format($dif, 1, ',', '.') . ' h</span>' ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
        <?php endif; ?>
      </div>
    </div>

  <?php elseif ($tab === 'ausencias'):
      $st = $pdo->prepare("SELECT * FROM hue_ausencias WHERE trabajador_id = ? ORDER BY date(fecha_inicio) DESC");
      $st->execute([$id]);
      $aus = $st->fetchAll(); ?>
    <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <div class="flex items-center justify-between px-3.5 py-2.5 border-b border-secondary/10 bg-neutral/30">
        <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="calendar-off" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Ausencias registradas</p>
        <a href="router.php?view=hue_ausencias&trab=<?= $id ?>" hx-get="router.php?view=hue_ausencias&trab=<?= $id ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-[11px] text-tertiary hover:underline">Gestionar en calendario →</a>
      </div>
      <div class="overflow-x-auto"><table class="w-full text-[13px]">
        <thead class="bg-neutral/30 border-b border-secondary/10"><tr><?= hue_th_plain('Tipo') ?><?= hue_th_plain('Desde') ?><?= hue_th_plain('Hasta') ?><?= hue_th_plain('Turno') ?><?= hue_th_plain('Notas') ?></tr></thead>
        <tbody>
          <?php if (!$aus) echo hue_empty(5, 'Sin ausencias registradas.', 'calendar-check'); ?>
          <?php foreach ($aus as $a): ?>
          <tr class="border-b border-secondary/5">
            <td class="px-3 py-2"><?= hue_badge(hue_tipos_ausencia(), $a['tipo']) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s(hue_date_es($a['fecha_inicio'])) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s(hue_date_es($a['fecha_fin'])) ?></td>
            <td class="px-3 py-2 text-[12px]"><?= s((string)($a['turno'] ?: 'Completo')) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px] truncate max-w-[280px]"><?= s((string)($a['notas'] ?: '—')) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>

  <?php elseif ($tab === 'epis'):
      $st = $pdo->prepare("SELECT * FROM hue_epis WHERE trabajador_id = ? ORDER BY date(fecha_entrega) DESC, id DESC");
      $st->execute([$id]);
      $epis = $st->fetchAll(); ?>
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
      <div class="lg:col-span-2 bg-surface rounded-xl border border-secondary/10 overflow-hidden">
        <div class="px-3.5 py-2.5 border-b border-secondary/10 bg-neutral/30"><p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="shield" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>EPIs entregados</p></div>
        <div class="overflow-x-auto"><table class="w-full text-[13px]">
          <thead class="bg-neutral/30 border-b border-secondary/10"><tr><?= hue_th_plain('EPI') ?><?= hue_th_plain('Entrega') ?><?= hue_th_plain('Notas') ?><?= hue_th_plain('', 'right') ?></tr></thead>
          <tbody>
            <?php if (!$epis) echo hue_empty(4, 'Sin EPIs entregados.', 'shield-off'); ?>
            <?php foreach ($epis as $e): ?>
            <tr class="border-b border-secondary/5">
              <td class="px-3 py-2 font-semibold"><?= s((string)$e['epi']) ?></td>
              <td class="px-3 py-2 text-secondary text-[12px]"><?= s(hue_date_es($e['fecha_entrega'])) ?></td>
              <td class="px-3 py-2 text-secondary text-[12px] truncate max-w-[220px]"><?= s((string)($e['notas'] ?: '—')) ?></td>
              <td class="px-3 py-2 text-right"><button type="button" aria-label="Eliminar entrega de EPI" title="Eliminar entrega de EPI" onclick="hueEpiDelete(<?= (int)$e['id'] ?>)" class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
      </div>
      <div class="bg-surface rounded-xl border border-secondary/10 p-4">
        <p class="text-[12px] font-semibold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="plus-circle" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Registrar entrega de EPI</p>
        <form onsubmit="return hueEpiSubmit(event)" class="space-y-2.5">
          <input type="hidden" name="trabajador_id" value="<?= $id ?>">
          <div><?= hue_label('EPI', true) ?><input name="epi" placeholder="Casco, guantes, arnés…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="epi" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Fecha de entrega') ?><input name="fecha_entrega" type="date" value="<?= date('Y-m-d') ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= hue_label('Notas') ?><input name="notas" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> w-full">Registrar EPI</button>
        </form>
      </div>
    </div>

  <?php else: // prl
      $st = $pdo->prepare("SELECT * FROM hue_prl WHERE trabajador_id = ? ORDER BY date(fecha_caducidad) IS NULL, date(fecha_caducidad) ASC");
      $st->execute([$id]);
      $prl = $st->fetchAll(); ?>
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
      <div class="lg:col-span-2 bg-surface rounded-xl border border-secondary/10 overflow-hidden">
        <div class="px-3.5 py-2.5 border-b border-secondary/10 bg-neutral/30"><p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="graduation-cap" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Formación PRL</p></div>
        <div class="overflow-x-auto"><table class="w-full text-[13px]">
          <thead class="bg-neutral/30 border-b border-secondary/10"><tr><?= hue_th_plain('Formación') ?><?= hue_th_plain('Estado') ?><?= hue_th_plain('Fecha') ?><?= hue_th_plain('Caducidad') ?><?= hue_th_plain('', 'right') ?></tr></thead>
          <tbody>
            <?php if (!$prl) echo hue_empty(5, 'Sin formación PRL registrada.', 'graduation-cap'); ?>
            <?php foreach ($prl as $p): ?>
            <tr class="border-b border-secondary/5">
              <td class="px-3 py-2 font-semibold"><?= s((string)$p['formacion']) ?></td>
              <td class="px-3 py-2"><?= hue_badge(hue_estados_prl(), $p['estado']) ?></td>
              <td class="px-3 py-2 text-secondary text-[12px]"><?= s(hue_date_es($p['fecha'])) ?></td>
              <td class="px-3 py-2"><?= hue_countdown_chip($p['fecha_caducidad']) ?></td>
              <td class="px-3 py-2 text-right"><button type="button" aria-label="Eliminar formación PRL" title="Eliminar formación PRL" onclick="huePrlDelete(<?= (int)$p['id'] ?>)" class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
      </div>
      <div class="bg-surface rounded-xl border border-secondary/10 p-4">
        <p class="text-[12px] font-semibold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="plus-circle" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Añadir formación PRL</p>
        <form onsubmit="return huePrlSubmit(event)" class="space-y-2.5">
          <input type="hidden" name="trabajador_id" value="<?= $id ?>">
          <div><?= hue_label('Formación', true) ?><input name="formacion" placeholder="PRL 20h construcción…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="formacion" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= hue_label('Fecha') ?><input name="fecha" type="date" value="<?= date('Y-m-d') ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= hue_label('Fecha de caducidad') ?><input name="fecha_caducidad" type="date" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> w-full">Añadir formación</button>
        </form>
        <p class="text-[10.5px] text-secondary mt-2 flex items-center gap-1"><i data-lucide="info" class="w-3 h-3"></i>El estado se calcula por la fecha de caducidad (alerta ≤30 días).</p>
      </div>
    </div>
  <?php endif; ?>
  </div>
</div>
<?= hue_shared_js() ?>
<script data-fragment-script="hue-trab-det">
(function () {
  if (window.__goTrabDetInit) return; window.__goTrabDetInit = true;
  var URL = 'router.php?view=hue_trabajador_detalle&id=<?= $id ?>';
  function reloadTab(tab) { if (window.htmx) htmx.ajax('GET', URL + '&tab=' + tab, { target: '#main-content', swap: 'innerHTML' }); }

  window.hueEpiSubmit = function (e) {
    e.preventDefault();
    var f = e.target; f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); });
    huePost(URL + '&action=epi_save', new FormData(f), function (j) {
      if (j && j.ok) reloadTab('epis');
      else if (j && j.errors) Object.keys(j.errors).forEach(function (k) { var p = f.querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); } });
    });
    return false;
  };
  window.hueEpiDelete = function (id) {
    hueConfirm('Se eliminará el registro de entrega de EPI.', function () {
      huePost(URL + '&action=epi_delete', { id: id }, function (j) { if (j && j.ok !== false) reloadTab('epis'); });
    }, { title: '¿Eliminar EPI?' });
  };
  window.huePrlSubmit = function (e) {
    e.preventDefault();
    var f = e.target; f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); });
    huePost(URL + '&action=prl_save', new FormData(f), function (j) {
      if (j && j.ok) reloadTab('prl');
      else if (j && j.errors) Object.keys(j.errors).forEach(function (k) { var p = f.querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); } });
    });
    return false;
  };
  window.huePrlDelete = function (id) {
    hueConfirm('Se eliminará la formación PRL.', function () {
      huePost(URL + '&action=prl_delete', { id: id }, function (j) { if (j && j.ok !== false) reloadTab('prl'); });
    }, { title: '¿Eliminar formación?' });
  };
})();
</script>
