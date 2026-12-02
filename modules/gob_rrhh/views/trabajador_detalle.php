<?php
/**
 * NEX Obras · gob_rrhh — FICHA de trabajador con pestañas.
 * Cabecera con categoría/oficio, coste/hora, estado y contacto + KPIs de horas.
 * Pestañas: Resumen (historial de horas imputadas desde gob_fichajes por obra),
 * Ausencias (gob_ausencias), EPIs entregados (gob_epis vía epi_save/epi_delete),
 * Formación PRL (gob_prl con caducidad, con certificado adjunto por formación
 * vía gob_rrhh_documentos.prl_id) y Documentos (contrato/DNI/certificados,
 * versionado — mismo patrón que gob_obras). Cada form conserva &tab=<tab>.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
gob_require('ver');
gobh_ensure_schema($pdo);

$flash = $module_action_result ?? null;
$id    = (int)($_GET['id'] ?? 0);
$tab   = (string)($_GET['tab'] ?? 'resumen');

$st = $pdo->prepare("SELECT * FROM gob_trabajadores WHERE id = ?");
$st->execute([$id]);
$t = $st->fetch();

if (!$t) {
    echo '<div data-module-root="gob_rrhh" class="p-8 text-center text-secondary">'
       . gob_page_header('users', 'Trabajador no encontrado', '', '', 'router.php?view=gobh_trabajadores', 'Volver a trabajadores')
       . '<p class="text-sm">El trabajador solicitado no existe.</p></div>' . gob_shared_js();
    return;
}

$cats  = $pdo->query("SELECT nombre, label FROM gob_categorias ORDER BY label")->fetchAll(PDO::FETCH_KEY_PAIR);
$hasObras  = gob_table_exists($pdo, 'gob_obras'); // degradación: módulo Obras opcional
$joinObras = $hasObras ? 'LEFT JOIN gob_obras o ON o.id = f.obra_id' : '';
$selObras  = $hasObras ? 'o.numero, o.nombre AS obra_nombre' : 'NULL AS numero, NULL AS obra_nombre';
$catLbl = $cats[$t['categoria']] ?? $t['categoria'];

// KPIs de horas imputadas
$kHoras = (float)$pdo->query("SELECT COALESCE(SUM(horas),0) FROM gob_fichajes WHERE trabajador_id = " . $id)->fetchColumn();
$kHoras30 = (float)$pdo->query("SELECT COALESCE(SUM(horas),0) FROM gob_fichajes WHERE trabajador_id = $id AND date(fecha) >= " . gob_sql_date_add_days($pdo, -30) . "")->fetchColumn();
$kCoste = round($kHoras * (float)$t['coste_hora'], 2);
$nAus   = (int)$pdo->query("SELECT COUNT(*) FROM gob_ausencias WHERE trabajador_id = $id")->fetchColumn();
$nEpi   = (int)$pdo->query("SELECT COUNT(*) FROM gob_epis WHERE trabajador_id = $id")->fetchColumn();
$nPrl   = (int)$pdo->query("SELECT COUNT(*) FROM gob_prl WHERE trabajador_id = $id")->fetchColumn();
$nDocs  = (int)$pdo->query("SELECT COUNT(*) FROM gob_rrhh_documentos WHERE trabajador_id = $id")->fetchColumn();

$base = 'router.php?view=gobh_trabajador_detalle&id=' . $id;
$tabs = [
    'resumen'    => ['label' => 'Resumen y horas', 'url' => $base . '&tab=resumen',    'icon' => 'gauge'],
    'ausencias'  => ['label' => 'Ausencias',       'url' => $base . '&tab=ausencias',  'icon' => 'calendar-off', 'count' => $nAus],
    'epis'       => ['label' => 'EPIs',            'url' => $base . '&tab=epis',       'icon' => 'shield', 'count' => $nEpi],
    'prl'        => ['label' => 'Formación PRL',   'url' => $base . '&tab=prl',        'icon' => 'graduation-cap', 'count' => $nPrl],
    'documentos' => ['label' => 'Documentos',      'url' => $base . '&tab=documentos', 'icon' => 'folder-open', 'count' => $nDocs],
];
if (!isset($tabs[$tab])) $tab = 'resumen';
?>
<div data-module-root="gob_rrhh" x-data>
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('user', s((string)$t['nombre']),
        s($catLbl) . ' · ' . gob_money((float)$t['coste_hora']) . '/h',
        gob_badge(gobh_estados_trabajador(), $t['estado'])
        . ((int)$t['es_jefe_obra'] === 1 ? ' <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-indigo-50 border border-indigo-200 text-indigo-700 text-[11px] font-semibold"><i data-lucide="shield-check" class="w-3 h-3"></i>Jefe de obra</span>' : '')
        . gobh_guide_button('trabajador_detalle'),
        'router.php?view=gobh_trabajadores', 'Volver a trabajadores') ?>

  <div id="gobh-guide-kpis-detalle"><?= gob_kpis([
      ['label' => 'Horas imputadas (total)', 'value' => number_format($kHoras, 1, ',', '.') . ' h', 'color' => 'blue',    'icon' => 'clock'],
      ['label' => 'Horas últimos 30 días',   'value' => number_format($kHoras30, 1, ',', '.') . ' h', 'color' => 'indigo',  'icon' => 'calendar-days'],
      ['label' => 'Coste imputado',          'value' => gob_money($kCoste), 'color' => 'emerald', 'icon' => 'euro'],
      ['label' => 'Contacto',                'value' => '<span class="text-[13px]">' . s((string)($t['telefono'] ?: '—')) . '</span>', 'color' => 'slate', 'icon' => 'phone'],
  ]) ?></div>

  <div id="gobh-guide-tabs-detalle"><?= gob_tabs($tabs, $tab, '#main-content') ?></div>

  <div id="gobh-trab-tab">
  <?php if ($tab === 'resumen'):
      // Historial de horas imputadas agrupado por obra
      $st = $pdo->prepare("SELECT f.obra_id, $selObras,
                                  SUM(f.horas) AS horas, COUNT(*) AS n, MAX(f.fecha) AS ultima
                             FROM gob_fichajes f $joinObras
                            WHERE f.trabajador_id = ? GROUP BY f.obra_id ORDER BY horas DESC");
      $st->execute([$id]);
      $porObra = $st->fetchAll();
      $st = $pdo->prepare("SELECT f.*, $selObras
                             FROM gob_fichajes f $joinObras
                            WHERE f.trabajador_id = ? ORDER BY date(f.fecha) DESC, f.id DESC LIMIT 20");
      $st->execute([$id]);
      $ultimos = $st->fetchAll(); ?>
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
      <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-3.5 py-2.5 border-b border-slate-100 bg-slate-50/60"><p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="hard-hat" class="w-3.5 h-3.5 text-indigo-500"></i>Horas por obra</p></div>
        <div class="overflow-x-auto"><table class="w-full text-[13px]">
          <thead class="bg-slate-50 border-b border-slate-200"><tr><?= gob_th_plain('Obra') ?><?= gob_th_plain('Fichajes', 'right') ?><?= gob_th_plain('Horas', 'right') ?><?= gob_th_plain('Última', 'right') ?></tr></thead>
          <tbody>
            <?php if (!$porObra) echo gob_empty(4, 'Sin horas imputadas todavía.', 'clock'); ?>
            <?php foreach ($porObra as $o): ?>
            <tr class="border-b border-slate-100">
              <td class="px-3 py-2"><span class="font-semibold text-indigo-700"><?= s((string)($o['numero'] ?? '—')) ?></span><div class="text-[11.5px] text-secondary truncate max-w-[200px]"><?= s((string)($o['obra_nombre'] ?? ($o['obra_id'] ? 'Obra #' . $o['obra_id'] : '— sin obra —'))) ?></div></td>
              <td class="px-3 py-2 text-right tabular-nums"><?= (int)$o['n'] ?></td>
              <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= number_format((float)$o['horas'], 1, ',', '.') ?> h</td>
              <td class="px-3 py-2 text-right text-secondary text-[12px]"><?= s(gob_date_es($o['ultima'])) ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
      </div>
      <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-3.5 py-2.5 border-b border-slate-100 bg-slate-50/60"><p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="history" class="w-3.5 h-3.5 text-indigo-500"></i>Últimos fichajes</p></div>
        <div class="overflow-x-auto"><table class="w-full text-[13px]">
          <thead class="bg-slate-50 border-b border-slate-200"><tr><?= gob_th_plain('Fecha') ?><?= gob_th_plain('Obra') ?><?= gob_th_plain('Tipo') ?><?= gob_th_plain('Horas', 'right') ?></tr></thead>
          <tbody>
            <?php if (!$ultimos) echo gob_empty(4, 'Sin fichajes.', 'clock'); ?>
            <?php foreach ($ultimos as $f): ?>
            <tr class="border-b border-slate-100">
              <td class="px-3 py-2 text-secondary text-[12px]"><?= s(gob_date_es($f['fecha'])) ?></td>
              <td class="px-3 py-2 text-[12px]"><?= s((string)($f['numero'] ?? ($f['obra_id'] ? '#' . $f['obra_id'] : '—'))) ?></td>
              <td class="px-3 py-2"><?= gob_badge(gobh_tipos_fichaje(), $f['tipo']) ?></td>
              <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= number_format((float)$f['horas'], 1, ',', '.') ?> h</td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
      </div>
    </div>

  <?php elseif ($tab === 'ausencias'):
      $st = $pdo->prepare("SELECT * FROM gob_ausencias WHERE trabajador_id = ? ORDER BY date(fecha_inicio) DESC");
      $st->execute([$id]);
      $aus = $st->fetchAll(); ?>
    <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
      <div class="flex items-center justify-between px-3.5 py-2.5 border-b border-slate-100 bg-slate-50/60">
        <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="calendar-off" class="w-3.5 h-3.5 text-indigo-500"></i>Ausencias registradas</p>
        <a href="router.php?view=gobh_ausencias&trab=<?= $id ?>" hx-get="router.php?view=gobh_ausencias&trab=<?= $id ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-[11px] text-indigo-600 hover:underline">Gestionar en calendario →</a>
      </div>
      <div class="overflow-x-auto"><table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200"><tr><?= gob_th_plain('Tipo') ?><?= gob_th_plain('Desde') ?><?= gob_th_plain('Hasta') ?><?= gob_th_plain('Turno') ?><?= gob_th_plain('Notas') ?></tr></thead>
        <tbody>
          <?php if (!$aus) echo gob_empty(5, 'Sin ausencias registradas.', 'calendar-check'); ?>
          <?php foreach ($aus as $a): ?>
          <tr class="border-b border-slate-100">
            <td class="px-3 py-2"><?= gob_badge(gobh_tipos_ausencia(), $a['tipo']) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s(gob_date_es($a['fecha_inicio'])) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px]"><?= s(gob_date_es($a['fecha_fin'])) ?></td>
            <td class="px-3 py-2 text-[12px]"><?= s((string)($a['turno'] ?: 'Completo')) ?></td>
            <td class="px-3 py-2 text-secondary text-[12px] truncate max-w-[280px]"><?= s((string)($a['notas'] ?: '—')) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>

  <?php elseif ($tab === 'epis'):
      $st = $pdo->prepare("SELECT * FROM gob_epis WHERE trabajador_id = ? ORDER BY date(fecha_entrega) DESC, id DESC");
      $st->execute([$id]);
      $epis = $st->fetchAll(); ?>
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
      <div class="lg:col-span-2 bg-surface rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-3.5 py-2.5 border-b border-slate-100 bg-slate-50/60"><p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="shield" class="w-3.5 h-3.5 text-indigo-500"></i>EPIs entregados</p></div>
        <div class="overflow-x-auto"><table class="w-full text-[13px]">
          <thead class="bg-slate-50 border-b border-slate-200"><tr><?= gob_th_plain('EPI') ?><?= gob_th_plain('Entrega') ?><?= gob_th_plain('Caducidad') ?><?= gob_th_plain('Notas') ?><?= gob_th_plain('', 'right') ?></tr></thead>
          <tbody>
            <?php if (!$epis) echo gob_empty(5, 'Sin EPIs entregados.', 'shield-off'); ?>
            <?php foreach ($epis as $e): ?>
            <tr class="border-b border-slate-100">
              <td class="px-3 py-2 font-semibold"><?= s((string)$e['epi']) ?></td>
              <td class="px-3 py-2 text-secondary text-[12px]"><?= s(gob_date_es($e['fecha_entrega'])) ?></td>
              <td class="px-3 py-2"><?= !empty($e['fecha_caducidad']) ? gob_countdown_chip((string)$e['fecha_caducidad']) : '<span class="text-secondary text-[11px]">Sin caducidad</span>' ?></td>
              <td class="px-3 py-2 text-secondary text-[12px] truncate max-w-[220px]"><?= s((string)($e['notas'] ?: '—')) ?></td>
              <td class="px-3 py-2 text-right"><button type="button" onclick="gobhEpiDelete(<?= (int)$e['id'] ?>)" class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?> inline-flex"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
      </div>
      <div class="bg-surface rounded-xl border border-slate-200 p-4">
        <p class="text-[12px] font-semibold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="plus-circle" class="w-3.5 h-3.5 text-indigo-500"></i>Registrar entrega de EPI</p>
        <form hx-boost="false" onsubmit="return gobhEpiSubmit(event)" class="space-y-2.5">
          <input type="hidden" name="trabajador_id" value="<?= $id ?>">
          <div><?= gob_label('EPI', true) ?><input name="epi" placeholder="Casco, guantes, arnés…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="epi" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Fecha de entrega') ?><input name="fecha_entrega" type="date" value="<?= date('Y-m-d') ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Caducidad (opcional)') ?><input name="fecha_caducidad" type="date" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Notas') ?><input name="notas" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> inline-flex w-full">Registrar EPI</button>
        </form>
      </div>
    </div>

  <?php elseif ($tab === 'prl'):
      $st = $pdo->prepare("SELECT * FROM gob_prl WHERE trabajador_id = ? ORDER BY date(fecha_caducidad) IS NULL, date(fecha_caducidad) ASC");
      $st->execute([$id]);
      $prl = $st->fetchAll();
      $stDocsPrl = $pdo->prepare("SELECT COUNT(*) FROM gob_rrhh_documentos WHERE prl_id = ?"); ?>
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
      <div class="lg:col-span-2 bg-surface rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-3.5 py-2.5 border-b border-slate-100 bg-slate-50/60"><p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="graduation-cap" class="w-3.5 h-3.5 text-indigo-500"></i>Formación PRL</p></div>
        <div class="overflow-x-auto"><table class="w-full text-[13px]">
          <thead class="bg-slate-50 border-b border-slate-200"><tr><?= gob_th_plain('Formación') ?><?= gob_th_plain('Estado') ?><?= gob_th_plain('Fecha') ?><?= gob_th_plain('Caducidad') ?><?= gob_th_plain('Certificado') ?><?= gob_th_plain('', 'right') ?></tr></thead>
          <tbody>
            <?php if (!$prl) echo gob_empty(6, 'Sin formación PRL registrada.', 'graduation-cap'); ?>
            <?php foreach ($prl as $p): $stDocsPrl->execute([$p['id']]); $nDocPrl = (int)$stDocsPrl->fetchColumn(); ?>
            <tr class="border-b border-slate-100" x-data="{adj:false}">
              <td class="px-3 py-2 font-semibold"><?= s((string)$p['formacion']) ?></td>
              <td class="px-3 py-2"><?= gob_badge(gobh_estados_prl(), $p['estado']) ?></td>
              <td class="px-3 py-2 text-secondary text-[12px]"><?= s(gob_date_es($p['fecha'])) ?></td>
              <td class="px-3 py-2"><?= gob_countdown_chip($p['fecha_caducidad']) ?></td>
              <td class="px-3 py-2"><span class="text-[11px] <?= $nDocPrl > 0 ? 'text-emerald-600' : 'text-slate-400' ?>"><i data-lucide="paperclip" class="w-3 h-3 inline"></i> <?= $nDocPrl ?></span></td>
              <td class="px-3 py-2 text-right whitespace-nowrap">
                <button type="button" @click="adj=!adj" title="Adjuntar certificado" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?> inline-flex"><i data-lucide="paperclip" class="w-3.5 h-3.5"></i></button>
                <button type="button" onclick="gobhPrlDelete(<?= (int)$p['id'] ?>)" class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?> inline-flex"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
                <div x-show="adj" x-cloak class="mt-2 text-left">
                  <form hx-boost="false" onsubmit="return gobhPrlDocSubmit(event)" enctype="multipart/form-data" class="flex flex-col gap-1.5 text-[11px]">
                    <input type="hidden" name="trabajador_id" value="<?= $id ?>">
                    <input type="hidden" name="prl_id" value="<?= (int)$p['id'] ?>">
                    <input name="nombre" placeholder="Nombre del certificado" value="Certificado <?= s((string)$p['formacion']) ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
                    <input type="file" name="fichero" class="<?= htmlspecialchars(ui_field_classes('file', 'sm'), ENT_QUOTES) ?>">
                    <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> inline-flex">Adjuntar</button>
                  </form>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
      </div>
      <div class="bg-surface rounded-xl border border-slate-200 p-4">
        <p class="text-[12px] font-semibold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="plus-circle" class="w-3.5 h-3.5 text-indigo-500"></i>Añadir formación PRL</p>
        <form hx-boost="false" onsubmit="return gobhPrlSubmit(event)" class="space-y-2.5">
          <input type="hidden" name="trabajador_id" value="<?= $id ?>">
          <div><?= gob_label('Formación', true) ?><input name="formacion" placeholder="PRL 20h construcción…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="formacion" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Fecha') ?><input name="fecha" type="date" value="<?= date('Y-m-d') ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Fecha de caducidad') ?><input name="fecha_caducidad" type="date" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> inline-flex w-full">Añadir formación</button>
        </form>
        <p class="text-[10.5px] text-slate-400 mt-2 flex items-center gap-1"><i data-lucide="info" class="w-3 h-3"></i>El estado se calcula por la fecha de caducidad (alerta ≤30 días). Usa el clip para adjuntar el certificado de cada formación.</p>
      </div>
    </div>

  <?php else: // documentos
      $stD = $pdo->prepare('SELECT * FROM gob_rrhh_documentos WHERE trabajador_id = ? AND prl_id IS NULL ORDER BY nombre, version DESC, id DESC');
      $stD->execute([$id]); $docs = $stD->fetchAll();
      $gruposDoc = [];
      foreach ($docs as $d) $gruposDoc[(string)$d['nombre']][] = $d; ?>
    <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden mb-4">
      <div class="overflow-x-auto"><table class="w-full text-[12.5px]">
        <thead class="bg-slate-50 border-b border-slate-200"><tr><?= gob_th_plain('Documento') ?><?= gob_th_plain('Tipo') ?><?= gob_th_plain('Versión') ?><?= gob_th_plain('Fichero') ?><?= gob_th_plain('Fecha') ?><?= gob_th_plain('Acciones', 'right') ?></tr></thead>
        <tbody>
          <?php if (!$gruposDoc) echo gob_empty(6, 'Sin documentos registrados para este trabajador.', 'folder-open'); ?>
          <?php foreach ($gruposDoc as $nombreDoc => $versiones): $doc = $versiones[0]; $hist = array_slice($versiones, 1); ?>
          <tr class="border-b border-slate-100 hover:bg-indigo-50/30" x-data="{hist:false,nueva:false}">
            <td class="px-3 py-2">
              <p class="font-semibold"><?= s($nombreDoc) ?></p>
              <?php if ($doc['notas']): ?><p class="text-[11px] text-secondary truncate max-w-[280px]"><?= s((string)$doc['notas']) ?></p><?php endif; ?>
              <?php if ($hist): ?>
                <button type="button" @click="hist=!hist" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm'), ENT_QUOTES) ?> inline-flex"><i data-lucide="history" class="w-3 h-3 inline"></i> <?= count($hist) ?> versión(es) anterior(es)</button>
                <div x-show="hist" x-cloak class="mt-1.5 space-y-1 border-l-2 border-slate-200 pl-2">
                  <?php foreach ($hist as $hv): ?><p class="text-[10.5px] text-secondary">v<?= (int)$hv['version'] ?> · <?= s(gob_datetime_es($hv['created_at'])) ?><?= $hv['file_name'] ? ' · ' . s($hv['file_name']) : '' ?></p><?php endforeach; ?>
                </div>
              <?php endif; ?>
            </td>
            <td class="px-3 py-2"><?= gob_badge(gobh_tipos_documento_trabajador(), $doc['tipo']) ?></td>
            <td class="px-3 py-2"><span class="px-1.5 py-0.5 rounded bg-slate-100 border border-slate-200 text-[11px] font-bold">v<?= (int)$doc['version'] ?></span></td>
            <td class="px-3 py-2 text-secondary text-[11.5px]"><?= $doc['file_name'] ? '<i data-lucide="paperclip" class="w-3 h-3 inline"></i> ' . s((string)$doc['file_name']) : '<span class="text-slate-400">solo registro</span>' ?></td>
            <td class="px-3 py-2 whitespace-nowrap text-secondary"><?= s(gob_date_es($doc['created_at'])) ?></td>
            <td class="px-3 py-2 text-right whitespace-nowrap">
              <button type="button" @click="nueva=!nueva" title="Subir nueva versión" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?> inline-flex"><i data-lucide="file-up" class="w-3.5 h-3.5"></i></button>
              <button type="button" onclick="gobhTrabDocDelete(<?= (int)$doc['id'] ?>)" title="Eliminar versión vigente" class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?> inline-flex"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
              <div x-show="nueva" x-cloak class="mt-2 flex items-center gap-1.5 justify-end text-[11.5px]">
                <form hx-boost="false" onsubmit="return gobhTrabDocSubmit(event)" enctype="multipart/form-data" class="flex items-center gap-1.5">
                  <input type="hidden" name="trabajador_id" value="<?= $id ?>"><input type="hidden" name="version_de" value="<?= (int)$doc['id'] ?>">
                  <input type="file" name="fichero" class="<?= htmlspecialchars(ui_field_classes('file', 'sm', 'auto'), ENT_QUOTES) ?> max-w-[140px]">
                  <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> inline-flex">Subir v<?= (int)$doc['version'] + 1 ?></button>
                </form>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>

    <div class="bg-surface rounded-xl border border-slate-200 p-4">
      <p class="text-[12px] font-semibold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="upload" class="w-3.5 h-3.5 text-indigo-500"></i>Registrar documento (contrato, DNI, certificados…)</p>
      <form hx-boost="false" onsubmit="return gobhTrabDocSubmit(event)" enctype="multipart/form-data" class="grid grid-cols-2 md:grid-cols-6 gap-2 items-end text-[12.5px]">
        <input type="hidden" name="trabajador_id" value="<?= $id ?>">
        <div class="col-span-2"><?= gob_label('Nombre', true) ?><input name="nombre" placeholder="Ej. Contrato laboral" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="nombre" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
        <div><?= gob_label('Tipo') ?><select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php foreach (gobh_tipos_documento_trabajador() as $kk => $vv): ?><option value="<?= s($kk) ?>"><?= s($vv['label']) ?></option><?php endforeach; ?></select></div>
        <div class="col-span-2"><?= gob_label('Fichero (opcional)') ?><input type="file" name="fichero" class="<?= htmlspecialchars(ui_field_classes('file', 'sm'), ENT_QUOTES) ?>"></div>
        <div><button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> inline-flex w-full"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Registrar</button></div>
        <div class="col-span-2 md:col-span-6"><?= gob_label('Notas') ?><input name="notas" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
      </form>
      <p class="text-[10.5px] text-slate-400 mt-2">Los ficheros se guardan en el almacenamiento persistente del CRM. Subir un fichero a un documento existente crea una nueva versión conservando el historial.</p>
    </div>
  <?php endif; ?>
  </div>
</div>
<script data-fragment-script="gobh-guide-steps-trabajador-detalle">
window.gobhGuideSteps = window.gobhGuideSteps || {};
window.gobhGuideSteps.trabajador_detalle = [
  { sel: null, title: 'Ficha del trabajador', text: 'Datos completos de este trabajador: horas imputadas, ausencias, EPIs entregados, formación PRL y documentación, todo organizado en pestañas.' },
  { sel: '#gobh-guide-kpis-detalle', title: 'Indicadores de horas', text: 'Horas totales y de los últimos 30 días imputadas por sus fichajes, y el coste resultante de multiplicarlas por su coste/hora. El contacto muestra el teléfono guardado en su ficha.' },
  { sel: 'a[href*="tab=resumen"]', title: 'Pestaña Resumen y horas', text: 'Desglosa las horas imputadas por obra y muestra los últimos 20 fichajes, con su tipo (normal/extra).' },
  { sel: 'a[href*="tab=ausencias"]', title: 'Pestaña Ausencias', text: 'Historial de vacaciones, bajas y permisos de este trabajador. El enlace «Gestionar en calendario» lleva a la vista de Ausencias y calendario, donde se dan de alta, se aprueban o se rechazan.' },
  { sel: 'a[href*="tab=epis"]', title: 'Pestaña EPIs', text: 'Equipos de protección individual entregados (casco, arnés, guantes…), con su fecha de entrega y, si aplica, de caducidad. El formulario de la derecha registra una nueva entrega.' },
  { sel: 'a[href*="tab=prl"]', title: 'Pestaña Formación PRL', text: 'Formaciones de prevención de riesgos con su estado (vigente/caducada/pendiente) calculado por la fecha de caducidad. El icono del clip adjunta el certificado de esa formación concreta; el estado se recalcula automáticamente si está a menos de 30 días de vencer.' },
  { sel: 'a[href*="tab=documentos"]', title: 'Pestaña Documentos', text: 'Contrato, DNI/NIE, certificados y otra documentación del trabajador, con control de versiones: subir un fichero a un documento existente crea una nueva versión conservando el historial.' }
];
</script>
<?= gobh_guide_engine_js() ?>
<?= gob_shared_js() ?><?= gobh_date_esc_js() ?>
<script data-fragment-script="gobh-trab-det">
(function () {
  if (window.__gobhTrabDetInit) return; window.__gobhTrabDetInit = true;
  var URL = 'router.php?view=gobh_trabajador_detalle&id=<?= $id ?>';
  function reloadTab(tab) { if (window.htmx) htmx.ajax('GET', URL + '&tab=' + tab, { target: '#main-content', swap: 'innerHTML' }); }

  window.gobhEpiSubmit = function (e) {
    e.preventDefault();
    var f = e.target; f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); });
    gobPost(URL + '&action=gobh_epi_save', new FormData(f), function (j) {
      if (j && j.ok) reloadTab('epis');
      else if (j && j.errors) Object.keys(j.errors).forEach(function (k) { var p = f.querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); } });
    });
    return false;
  };
  window.gobhEpiDelete = function (id) {
    gobConfirm('Se eliminará el registro de entrega de EPI.', function () {
      gobPost(URL + '&action=gobh_epi_delete', { id: id }, function (j) { if (j && j.ok !== false) reloadTab('epis'); });
    }, { title: '¿Eliminar EPI?' });
  };
  window.gobhPrlSubmit = function (e) {
    e.preventDefault();
    var f = e.target; f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); });
    gobPost(URL + '&action=gobh_prl_save', new FormData(f), function (j) {
      if (j && j.ok) reloadTab('prl');
      else if (j && j.errors) Object.keys(j.errors).forEach(function (k) { var p = f.querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); } });
    });
    return false;
  };
  window.gobhPrlDelete = function (id) {
    gobConfirm('Se eliminará la formación PRL.', function () {
      gobPost(URL + '&action=gobh_prl_delete', { id: id }, function (j) { if (j && j.ok !== false) reloadTab('prl'); });
    }, { title: '¿Eliminar formación?' });
  };

  // ── Certificado adjunto a una formación PRL concreta ─────────────────────
  window.gobhPrlDocSubmit = function (e) {
    e.preventDefault();
    gobPost(URL + '&action=gobh_prl_doc_save', new FormData(e.target), function (j) { if (j && j.ok !== false) reloadTab('prl'); });
    return false;
  };

  // ── Documentos generales del trabajador (contrato, DNI, certificados) ───
  window.gobhTrabDocSubmit = function (e) {
    e.preventDefault();
    var f = e.target; f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); });
    gobPost(URL + '&action=gobh_trab_doc_save', new FormData(f), function (j) {
      if (j && j.ok) reloadTab('documentos');
      else if (j && j.errors) Object.keys(j.errors).forEach(function (k) { var p = f.querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = j.errors[k]; p.classList.remove('hidden'); } });
    });
    return false;
  };
  window.gobhTrabDocDelete = function (id) {
    gobConfirm('Se eliminará esta versión del documento.', function () {
      gobPost(URL + '&action=gobh_trab_doc_delete', { id: id }, function (j) { if (j && j.ok !== false) reloadTab('documentos'); });
    }, { title: '¿Eliminar documento?' });
  };
})();
</script>
