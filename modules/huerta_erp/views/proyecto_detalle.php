<?php
/**
 * Grupo Huerta · Panel de obra (D3 · proyecto_detalle) con TABS (?tab=):
 *   resumen      cabecera, progreso (hue_obra_progreso), desviación financiera,
 *                presupuesto origen con partidas y certificaciones emitidas.
 *   cronograma   GANTT en CSS puro (barras posicionadas proporcionalmente por
 *                fecha), dependencias, hitos en rombo, tareas vencidas con
 *                progreso < 100 resaltadas; CRUD crono_save/crono_delete y
 *                desplazamiento ±días crono_move; export crono_export.
 *   tareas       CRUD con prioridad, estado y responsable (tarea_*).
 *   subcontratas contratos + hitos de pago (pagar un hito imputa coste vía
 *                hue_coste_add en sub_hito_save) + evaluación 1-5 (sub_eval).
 *   documentos   registro/subida a storage/, tipo y versionado (nueva fila
 *                version+1) con historial (doc_save/doc_delete).
 *   incidencias  ámbito obra: evidencias JSON, responsable, estado, timeline
 *                de acciones (inc_save/inc_estado/inc_delete).
 *   costes       planificado (partidas del presupuesto + contratos de
 *                subcontrata) vs real (hue_coste_real_obra) con chart Apex y
 *                desglose del libro hue_costes.
 * Todas las forms de tab llevan &tab=<tab> en la URL de acción (patrón docuinmo).
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/engine.php';
hue_require('ver');

$flash  = $module_action_result ?? null;
$errors = is_array($flash) ? ($flash['errors'] ?? []) : [];
$old    = is_array($flash) ? ($flash['old'] ?? []) : [];

$id   = (int)($_GET['id'] ?? 0);
$obra = $id > 0 ? hue_fetch('hue_obras', $id) : null;
if (!$obra) {
    echo '<div data-module-root="huerta_erp" class="p-8 text-center text-secondary">'
       . '<i data-lucide="search-x" class="w-8 h-8 mx-auto mb-2 text-tertiary"></i>'
       . 'La obra solicitada no existe. '
       . '<a href="router.php?view=hue_proyectos" hx-get="router.php?view=hue_proyectos" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-indigo-600 underline">Volver al listado</a></div>';
    return;
}

$validTabs = ['resumen', 'cronograma', 'tareas', 'subcontratas', 'documentos', 'incidencias', 'costes'];
$tab = (string)($_GET['tab'] ?? 'resumen');
if (!in_array($tab, $validTabs, true)) $tab = 'resumen';

// Progreso recalculado desde el cronograma (persiste en hue_obras) + desviación
$progreso = hue_obra_progreso($pdo, $id);
$obra['progreso_pct'] = $progreso;
$desv  = hue_desviacion_obra($pdo, $obra);
$real  = hue_coste_real_obra($pdo, $id);
$hoy   = date('Y-m-d');

$cliente = hue_client_name((int)$obra['client_id']);
$jefe    = !empty($obra['jefe_obra_id']) ? (hue_fetch('hue_trabajadores', (int)$obra['jefe_obra_id'])['nombre'] ?? null) : null;
$presu   = !empty($obra['presupuesto_id']) ? hue_fetch('hue_presupuestos', (int)$obra['presupuesto_id']) : null;
$cerrada = in_array($obra['estado'], ['terminada', 'entregada'], true);

// Datos compartidos por varias pestañas
$crono = $pdo->prepare('SELECT * FROM hue_crono_tareas WHERE obra_id = ? ORDER BY orden, fecha_inicio, id');
$crono->execute([$id]); $crono = $crono->fetchAll();
$cronoNombres = []; foreach ($crono as $ct) $cronoNombres[(int)$ct['id']] = (string)$ct['nombre'];

// Posicionales repetidos a proposito: MySQL con prepares nativas (el driver de
// produccion) NO admite el MISMO placeholder con nombre varias veces en una
// sentencia -> SQLSTATE[HY093] y 500 al abrir la obra. SQLite si lo admite, asi
// que el fallo solo aparece en produccion. Con '?' funciona en todos los drivers.
$stC = $pdo->prepare("SELECT
    (SELECT COUNT(*) FROM hue_tareas WHERE obra_id = ? AND estado != 'completada')                       AS tareas,
    (SELECT COUNT(*) FROM hue_subcontratas WHERE obra_id = ?)                                            AS subs,
    (SELECT COUNT(*) FROM hue_documentos WHERE obra_id = ?)                                              AS docs,
    (SELECT COUNT(*) FROM hue_incidencias WHERE obra_id = ? AND ambito = 'obra' AND estado IN ('abierta','en_curso')) AS incs");
$stC->execute([$id, $id, $id, $id]); $cnt = $stC->fetch();

// URL de acción de tab (SIEMPRE con &tab= para no rebotar) y de la propia vista
$self  = 'router.php?view=hue_proyecto_detalle&id=' . $id;
$actUrl = fn(string $a, ?string $t = null) => $self . '&tab=' . ($t ?? $tab) . '&action=' . $a;
$tabUrl = fn(string $t) => $self . '&tab=' . $t;

$tabs = [
    'resumen'      => ['label' => 'Resumen',      'url' => $tabUrl('resumen'),      'icon' => 'layout-dashboard'],
    'cronograma'   => ['label' => 'Cronograma',   'url' => $tabUrl('cronograma'),   'icon' => 'gantt-chart-square', 'count' => count($crono)],
    'tareas'       => ['label' => 'Tareas',       'url' => $tabUrl('tareas'),       'icon' => 'list-checks',        'count' => (int)$cnt['tareas']],
    'subcontratas' => ['label' => 'Subcontratas', 'url' => $tabUrl('subcontratas'), 'icon' => 'users',              'count' => (int)$cnt['subs']],
    'documentos'   => ['label' => 'Documentos',   'url' => $tabUrl('documentos'),   'icon' => 'folder-open',        'count' => (int)$cnt['docs']],
    'incidencias'  => ['label' => 'Incidencias',  'url' => $tabUrl('incidencias'),  'icon' => 'triangle-alert',     'count' => (int)$cnt['incs']],
    'costes'       => ['label' => 'Costes',       'url' => $tabUrl('costes'),       'icon' => 'euro'],
];

$smallBtn  = s(ui_button_classes('secondary', 'sm', true)) . ' w-7 h-7';
$dangerBtn = s(ui_button_classes('danger', 'sm', true)) . ' w-7 h-7';
$submitBtn = s(ui_button_classes('primary', 'sm'));
$desvBadge = ['ok' => ['emerald', 'En presupuesto'], 'riesgo' => ['amber', 'En riesgo'], 'desviada' => ['rose', 'Desviada']][$desv['estado']] ?? ['slate', $desv['estado']];
?>
<div data-module-root="huerta_erp">
  <?= hue_flash_toast($flash) ?><?= hue_saved_toast() ?>

  <?= hue_page_header(hue_type_icon($obra['tipo_obra']), s($obra['numero']) . ' <span class="font-normal text-tertiary">·</span> ' . s($obra['nombre']),
        s($cliente) . ' · ' . s(hue_type_label($obra['tipo_obra'])) . ($obra['direccion'] ? ' · ' . s($obra['direccion']) : ''),
        hue_btn('router.php?view=hue_proyecto_form&id=' . $id, 'pencil', 'Editar', 'secondary')
        . '<button type="button" aria-haspopup="dialog" aria-controls="hue-modal-cert" onclick="window.CorePines.openModal(\'hue-modal-cert\', { initialFocus: \'#hue-cert-fase\' })" class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="file-badge" class="w-3.5 h-3.5"></i>Generar certificación</button>'
        . (!$cerrada ? '<button type="button" aria-haspopup="dialog" aria-controls="hue-modal-cerrar" onclick="window.CorePines.openModal(\'hue-modal-cerrar\', { initialFocus: \'#hue-cerrar-estado\' })" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="flag" class="w-3.5 h-3.5"></i>Cerrar obra</button>' : ''),
        'router.php?view=hue_proyectos', 'Volver a obras') ?>

  <!-- Cabecera de estado: estado + progreso + desviación -->
  <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-4">
    <div class="bg-surface rounded-xl border border-secondary/15 p-3.5">
      <div class="flex items-center justify-between gap-2">
        <p class="text-[11px] text-secondary">Estado de la obra</p>
        <?= hue_badge(hue_estados_obra(), $obra['estado']) ?>
      </div>
      <form hx-post="<?= s($actUrl('obra_estado')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="mt-2 flex items-center gap-1.5">
        <input type="hidden" name="id" value="<?= $id ?>">
        <select name="estado" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?> flex-1">
          <?php foreach (hue_estados_obra() as $k => $e): ?>
            <option value="<?= s($k) ?>" <?= $obra['estado'] === $k ? 'selected' : '' ?>><?= s($e['label']) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cambiar</button>
      </form>
      <p class="text-[10.5px] text-secondary mt-2 flex items-center gap-1"><i data-lucide="calendar" class="w-3 h-3"></i>
        <?= s(hue_date_es($obra['fecha_inicio']) ?: '—') ?> → <?= s(hue_date_es($obra['fecha_fin_prevista']) ?: '—') ?>
        <?php if (!empty($obra['fecha_fin_real'])): ?> · fin real <?= s(hue_date_es($obra['fecha_fin_real'])) ?><?php endif; ?>
      </p>
    </div>
    <div class="bg-surface rounded-xl border border-secondary/15 p-3.5">
      <div class="flex items-center justify-between gap-2">
        <p class="text-[11px] text-secondary">Progreso (cronograma)</p>
        <span data-ds-accent="primary" data-ds-accent-role="value" class="text-[15px] font-bold text-primary"><?= hue_pct($progreso, 1) ?></span>
      </div>
      <div data-ds-component="progress" class="h-2.5 rounded-full bg-neutral overflow-hidden mt-2">
        <div data-ds-accent="<?= $progreso >= 100 ? 'success' : 'primary' ?>" data-ds-accent-role="indicator" class="h-full rounded-full" style="width:<?= max(0, min(100, $progreso)) ?>%"></div>
      </div>
      <p class="text-[10.5px] text-secondary mt-2 flex items-center gap-1"><i data-lucide="user" class="w-3 h-3"></i>
        Jefe de obra: <?= $jefe ? s($jefe) : '<span class="text-tertiary">sin asignar</span>' ?></p>
    </div>
    <div class="bg-surface rounded-xl border border-secondary/15 p-3.5">
      <div class="flex items-center justify-between gap-2">
        <p class="text-[11px] text-secondary">Coste real vs contratado</p>
        <?php $dc = hue_badge_tone($desvBadge[0]); ?>
        <span class="<?= s(ui_badge_classes($dc, 'soft', 'sm')) ?>"><span class="w-1.5 h-1.5 rounded-full bg-current opacity-70"></span><?= s($desvBadge[1]) ?></span>
      </div>
      <p class="text-[15px] font-bold text-primary mt-1"><?= hue_money($desv['real']) ?> <span class="text-[11px] font-medium text-secondary">de <?= hue_money($desv['baseline']) ?></span></p>
      <p data-ds-accent="<?= $desv['pct'] > 0 ? 'danger' : 'success' ?>" data-ds-accent-role="text" class="text-[10.5px] mt-1 <?= $desv['pct'] > 0 ? 'font-semibold' : '' ?>">
        Desviación <?= ($desv['desviacion'] >= 0 ? '+' : '') . hue_money($desv['desviacion']) ?> (<?= ($desv['pct'] >= 0 ? '+' : '') . hue_pct($desv['pct']) ?>) · umbral <?= hue_pct($obra['umbral_desviacion_pct'], 0) ?>
      </p>
    </div>
  </div>

  <?= hue_tabs($tabs, $tab, '#main-content') ?>

<?php // ═══════════════ TAB RESUMEN ═══════════════
if ($tab === 'resumen'):
    $certs = $pdo->prepare('SELECT * FROM hue_certificaciones WHERE obra_id = ? ORDER BY fecha DESC, id DESC');
    $certs->execute([$id]); $certs = $certs->fetchAll();
    $caps = [];
    if ($presu) {
        $stCap = $pdo->prepare('SELECT c.id, c.codigo, c.nombre, COUNT(p.id) AS n, COALESCE(SUM(p.importe),0) AS importe
                                  FROM hue_presupuesto_capitulos c LEFT JOIN hue_presupuesto_partidas p ON p.capitulo_id = c.id
                                 WHERE c.presupuesto_id = ? GROUP BY c.id, c.codigo, c.nombre, c.orden ORDER BY c.orden, c.id');
        $stCap->execute([(int)$presu['id']]); $caps = $stCap->fetchAll();
    }
?>
  <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="lg:col-span-2 space-y-4">
      <div class="bg-surface rounded-xl border border-secondary/15 p-4">
        <p class="text-[12px] font-semibold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="info" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5 text-primary"></i>Datos de la obra</p>
        <div class="grid grid-cols-2 md:grid-cols-3 gap-x-5 gap-y-3 text-[12.5px]">
          <div><p class="text-[10.5px] text-secondary uppercase tracking-wide">Cliente</p><p class="font-semibold"><?= s($cliente) ?></p></div>
          <div><p class="text-[10.5px] text-secondary uppercase tracking-wide">Tipo</p><p><?= hue_type_chip($obra['tipo_obra']) ?></p></div>
          <div><p class="text-[10.5px] text-secondary uppercase tracking-wide">Jefe de obra</p><p class="font-semibold"><?= $jefe ? s($jefe) : '—' ?></p></div>
          <div><p class="text-[10.5px] text-secondary uppercase tracking-wide">Dirección</p><p><?= s($obra['direccion'] ?: '—') ?></p></div>
          <div><p class="text-[10.5px] text-secondary uppercase tracking-wide">Geolocalización</p><p><?= s($obra['geolocalizacion'] ?: '—') ?></p></div>
          <div><p class="text-[10.5px] text-secondary uppercase tracking-wide">Importe contratado</p><p class="font-semibold"><?= hue_money($obra['importe_contratado']) ?></p></div>
          <div><p class="text-[10.5px] text-secondary uppercase tracking-wide">Inicio</p><p><?= s(hue_date_es($obra['fecha_inicio']) ?: '—') ?></p></div>
          <div><p class="text-[10.5px] text-secondary uppercase tracking-wide">Fin previsto</p><p><?= s(hue_date_es($obra['fecha_fin_prevista']) ?: '—') ?></p></div>
          <div><p class="text-[10.5px] text-secondary uppercase tracking-wide">Fin real</p><p><?= s(hue_date_es($obra['fecha_fin_real']) ?: '—') ?></p></div>
        </div>
      </div>

      <div class="bg-surface rounded-xl border border-secondary/15 overflow-hidden">
        <div class="flex items-center justify-between px-4 py-2.5 border-b border-secondary/10 bg-neutral/60">
          <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="file-check" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5 text-primary"></i>Presupuesto origen</p>
          <?php if ($presu): ?>
            <a href="router.php?view=hue_presupuesto_detalle&id=<?= (int)$presu['id'] ?>" hx-get="router.php?view=hue_presupuesto_detalle&id=<?= (int)$presu['id'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" data-ds-accent="primary" data-ds-accent-role="link" class="text-[11px] text-primary hover:underline"><?= s($presu['numero']) ?> · PEC <?= hue_money($presu['pec']) ?> →</a>
          <?php endif; ?>
        </div>
        <?php if (!$presu): ?>
          <p class="px-4 py-6 text-center text-[12px] text-secondary"><i data-lucide="file-x" class="w-5 h-5 mx-auto mb-1 text-tertiary"></i>Obra creada manualmente, sin presupuesto de origen.</p>
        <?php elseif (!$caps): ?>
          <p class="px-4 py-6 text-center text-[12px] text-secondary">El presupuesto no tiene capítulos.</p>
        <?php else: ?>
          <table class="w-full text-[12.5px]">
          <thead class="bg-neutral border-b border-secondary/15"><tr>
              <?= hue_th_plain('Capítulo') ?><?= hue_th_plain('Partidas', 'right') ?><?= hue_th_plain('Importe PEM', 'right') ?>
            </tr></thead>
            <tbody>
              <?php $sumCap = 0.0; foreach ($caps as $c): $sumCap += (float)$c['importe']; ?>
              <tr class="border-b border-secondary/10">
                <td class="px-3 py-2"><span class="text-tertiary font-mono text-[11px] mr-1.5"><?= s($c['codigo']) ?></span><?= s($c['nombre']) ?></td>
                <td class="px-3 py-2 text-right text-secondary"><?= (int)$c['n'] ?></td>
                <td class="px-3 py-2 text-right font-semibold"><?= hue_money($c['importe']) ?></td>
              </tr>
              <?php endforeach; ?>
              <tr class="bg-neutral/50"><td class="px-3 py-2 font-bold" colspan="2">Total PEM · PEC contratado</td>
                <td class="px-3 py-2 text-right font-bold"><?= hue_money($sumCap) ?> · <?= hue_money($presu['pec']) ?></td></tr>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </div>

    <div class="space-y-4">
      <div class="bg-surface rounded-xl border border-secondary/15 overflow-hidden">
        <div class="px-4 py-2.5 border-b border-secondary/10 bg-neutral/60">
          <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="file-badge" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5 text-primary"></i>Certificaciones (<?= count($certs) ?>)</p>
        </div>
        <?php if (!$certs): ?>
          <p class="px-4 py-6 text-center text-[12px] text-secondary">Aún no hay certificaciones emitidas.</p>
        <?php else: foreach ($certs as $ce): ?>
          <div class="px-4 py-2.5 border-b border-secondary/10 last:border-0">
            <div class="flex items-center justify-between gap-2">
              <span class="font-semibold text-[12.5px]"><?= s($ce['numero']) ?></span>
              <?= hue_badge(hue_estados_certificacion(), $ce['estado']) ?>
            </div>
            <p class="text-[11.5px] text-secondary mt-0.5"><?= s($ce['fase']) ?> · <?= hue_pct($ce['pct_completado'], 1) ?> · <span class="font-semibold text-primary"><?= hue_money($ce['importe']) ?></span> · <?= s(hue_date_es($ce['fecha'])) ?><?= !empty($ce['factura_ref']) ? ' · factura ' . s((string)$ce['factura_ref']) : '' ?></p>
          </div>
        <?php endforeach; endif; ?>
      </div>
      <?php
        $incRes = $pdo->prepare("SELECT COUNT(*) FROM hue_incidencias WHERE obra_id = ? AND ambito='obra'");
        $incRes->execute([$id]);
      ?>
      <div class="bg-surface rounded-xl border border-secondary/15 p-4 text-[12.5px] space-y-1.5">
        <p class="text-[12px] font-semibold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="activity" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5 text-primary"></i>Actividad de ejecución</p>
        <p class="flex justify-between"><span class="text-secondary">Fases del cronograma</span><span class="font-semibold"><?= count($crono) ?></span></p>
        <p class="flex justify-between"><span class="text-secondary">Tareas pendientes</span><span class="font-semibold"><?= (int)$cnt['tareas'] ?></span></p>
        <p class="flex justify-between"><span class="text-secondary">Subcontratas</span><span class="font-semibold"><?= (int)$cnt['subs'] ?></span></p>
        <p class="flex justify-between"><span class="text-secondary">Documentos</span><span class="font-semibold"><?= (int)$cnt['docs'] ?></span></p>
        <p class="flex justify-between"><span class="text-secondary">Incidencias abiertas</span><span data-ds-accent="<?= (int)$cnt['incs'] ? 'warning' : 'neutral' ?>" data-ds-accent-role="value" class="font-semibold"><?= (int)$cnt['incs'] ?> de <?= (int)$incRes->fetchColumn() ?></span></p>
      </div>
    </div>
  </div>

<?php // ═══════════════ TAB CRONOGRAMA (GANTT CSS) ═══════════════
elseif ($tab === 'cronograma'):
    // Rango temporal del gantt: min inicio / max fin de tareas (o fechas de obra)
    $minD = $obra['fecha_inicio'] ?: $hoy; $maxD = $obra['fecha_fin_prevista'] ?: $hoy;
    foreach ($crono as $t) {
        if ($t['fecha_inicio'] < $minD) $minD = $t['fecha_inicio'];
        if ($t['fecha_fin'] > $maxD)    $maxD = $t['fecha_fin'];
    }
    $t0 = strtotime($minD); $t1 = strtotime($maxD);
    $span = max(1, (int)round(($t1 - $t0) / 86400) + 1); // días totales
    $pos = function (string $iso) use ($t0, $span): float {
        return max(0.0, min(100.0, (strtotime($iso) - $t0) / 86400 / $span * 100));
    };
    // Marcas de mes para la regla superior
    $meses = []; $m = strtotime(date('Y-m-01', $t0));
    $mesesES = [1=>'Ene',2=>'Feb',3=>'Mar',4=>'Abr',5=>'May',6=>'Jun',7=>'Jul',8=>'Ago',9=>'Sep',10=>'Oct',11=>'Nov',12=>'Dic'];
    while ($m <= $t1) {
        $meses[] = ['left' => max(0.0, ($m - $t0) / 86400 / $span * 100), 'label' => $mesesES[(int)date('n', $m)] . ' ' . date('y', $m)];
        $m = strtotime('+1 month', $m);
    }
    $hoyPct = ($t0 <= strtotime($hoy) && strtotime($hoy) <= $t1) ? $pos($hoy) : null;
?>
  <div class="flex items-center justify-between gap-2 mb-3">
    <p class="text-[12px] text-secondary">Planificación <?= s(hue_date_es($minD)) ?> → <?= s(hue_date_es($maxD)) ?> (<?= $span ?> días) ·
      <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rotate-45 bg-violet-500 inline-block"></span> hito</span> ·
      <span class="inline-flex items-center gap-1"><span class="w-4 h-2 rounded bg-rose-400 inline-block"></span> vencida sin completar</span></p>
    <?= hue_export_menu($self . '&action=crono_export', ['obra_id' => $id], 'Exportar cronograma') ?>
  </div>

  <div class="bg-surface rounded-xl border border-secondary/15 overflow-hidden mb-4">
    <?php if (!$crono): ?>
      <p class="px-4 py-8 text-center text-[12.5px] text-secondary"><i data-lucide="gantt-chart-square" class="w-6 h-6 mx-auto mb-2 text-tertiary"></i>Sin fases en el cronograma. Añade la primera abajo.</p>
    <?php else: ?>
    <div class="overflow-x-auto"><div class="min-w-[760px]">
      <!-- Regla de meses -->
      <div class="flex border-b border-secondary/15 bg-neutral/70 text-[10.5px] font-semibold uppercase tracking-wide text-secondary">
        <div class="w-[290px] shrink-0 px-3 py-1.5 border-r border-secondary/15">Fase / tarea</div>
        <div class="flex-1 relative h-7">
          <?php foreach ($meses as $mm): ?>
            <span class="absolute top-1.5 border-l border-secondary/30 pl-1 whitespace-nowrap" style="left:<?= round($mm['left'], 2) ?>%"><?= s($mm['label']) ?></span>
          <?php endforeach; ?>
        </div>
      </div>
      <?php foreach ($crono as $t):
          $tid = (int)$t['id'];
          $left  = $pos($t['fecha_inicio']);
          $right = $pos($t['fecha_fin']);
          $width = max(0.8, $right - $left + (1 / $span * 100));
          $vencida = !$t['es_hito'] && $t['fecha_fin'] < $hoy && (float)$t['progreso_pct'] < 100;
          $prog = max(0, min(100, (float)$t['progreso_pct']));
      ?>
      <div class="flex border-b border-secondary/10 last:border-0 hover:bg-neutral/30 group" x-data="{edit:false}">
        <div class="w-[290px] shrink-0 px-3 py-2 border-r border-secondary/10">
          <div class="flex items-start justify-between gap-1">
            <div class="min-w-0">
              <p class="text-[12.5px] font-semibold truncate <?= $vencida ? 'text-rose-700' : 'text-primary' ?>">
                <?php if ($t['es_hito']): ?><span class="inline-block w-2 h-2 rotate-45 bg-violet-500 mr-1"></span><?php endif; ?>
                <?= s($t['nombre']) ?>
                <?php if ($vencida): ?><i data-lucide="alarm-clock" class="w-3 h-3 inline text-rose-500"></i><?php endif; ?>
              </p>
              <p class="text-[10.5px] text-secondary">
                <?= s(hue_date_es($t['fecha_inicio'])) ?><?= $t['es_hito'] ? '' : ' → ' . s(hue_date_es($t['fecha_fin'])) ?>
                · <?= hue_pct($prog, 0) ?><?= $t['responsable'] ? ' · ' . s($t['responsable']) : '' ?>
                <?php if (!empty($t['dependencia_id']) && isset($cronoNombres[(int)$t['dependencia_id']])): ?>
                  <span class="text-violet-600"><i data-lucide="corner-down-right" class="w-3 h-3 inline"></i> tras <?= s($cronoNombres[(int)$t['dependencia_id']]) ?></span>
                <?php endif; ?>
              </p>
            </div>
            <div class="flex items-center gap-0.5 opacity-0 group-hover:opacity-100 transition-opacity shrink-0">
              <form hx-post="<?= s($actUrl('crono_move')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="inline"><input type="hidden" name="id" value="<?= $tid ?>"><input type="hidden" name="dias" value="-1"><button type="submit" title="Adelantar 1 día" class="<?= $smallBtn ?> !w-6 !h-6"><i data-lucide="chevron-left" class="w-3 h-3"></i></button></form>
              <form hx-post="<?= s($actUrl('crono_move')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="inline"><input type="hidden" name="id" value="<?= $tid ?>"><input type="hidden" name="dias" value="1"><button type="submit" title="Retrasar 1 día" class="<?= $smallBtn ?> !w-6 !h-6"><i data-lucide="chevron-right" class="w-3 h-3"></i></button></form>
              <form hx-post="<?= s($actUrl('crono_move')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="inline"><input type="hidden" name="id" value="<?= $tid ?>"><input type="hidden" name="dias" value="7"><button type="submit" title="Retrasar 1 semana" class="<?= $smallBtn ?> !w-6 !h-6"><i data-lucide="chevrons-right" class="w-3 h-3"></i></button></form>
              <button type="button" @click="edit=!edit" title="Editar" class="<?= $smallBtn ?> !w-6 !h-6"><i data-lucide="pencil" class="w-3 h-3"></i></button>
              <form hx-post="<?= s($actUrl('crono_delete')) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar la fase «<?= s($t['nombre']) ?>» del cronograma?" class="inline"><input type="hidden" name="id" value="<?= $tid ?>"><button type="submit" title="Eliminar" class="<?= $dangerBtn ?> !w-6 !h-6"><i data-lucide="trash-2" class="w-3 h-3"></i></button></form>
            </div>
          </div>
          <!-- Edición inline de la fase -->
          <form x-show="edit" x-cloak hx-post="<?= s($actUrl('crono_save')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="mt-2 grid grid-cols-2 gap-1.5 text-[11.5px] bg-neutral/50 rounded-lg p-2 border border-secondary/15">
            <input type="hidden" name="id" value="<?= $tid ?>"><input type="hidden" name="obra_id" value="<?= $id ?>">
            <input name="nombre" value="<?= s($t['nombre']) ?>" class="col-span-2 <?= s(ui_field_classes('text', 'sm')) ?>" placeholder="Nombre">
            <input type="date" name="fecha_inicio" value="<?= s($t['fecha_inicio']) ?>" class="<?= s(ui_field_classes('text', 'sm')) ?>">
            <input type="date" name="fecha_fin" value="<?= s($t['fecha_fin']) ?>" class="<?= s(ui_field_classes('text', 'sm')) ?>">
            <input name="responsable" value="<?= s((string)$t['responsable']) ?>" placeholder="Responsable" class="<?= s(ui_field_classes('text', 'sm')) ?>">
            <input name="progreso_pct" value="<?= s((string)(float)$t['progreso_pct']) ?>" inputmode="decimal" placeholder="% progreso" class="<?= s(ui_field_classes('text', 'sm')) ?>">
            <select name="dependencia_id" class="<?= s(ui_field_classes('select', 'sm')) ?>">
              <option value="0">Sin dependencia</option>
              <?php foreach ($cronoNombres as $cid => $cn): if ($cid === $tid) continue; ?>
                <option value="<?= $cid ?>" <?= (int)$t['dependencia_id'] === $cid ? 'selected' : '' ?>><?= s($cn) ?></option>
              <?php endforeach; ?>
            </select>
            <label class="inline-flex items-center gap-1.5 text-secondary"><input type="checkbox" name="es_hito" value="1" <?= $t['es_hito'] ? 'checked' : '' ?> class="<?= s(ui_field_classes('choice', 'sm', 'auto')) ?>"> Hito</label>
            <div class="col-span-2 flex justify-end gap-1.5">
              <button type="button" @click="edit=false" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
              <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Guardar</button>
            </div>
          </form>
        </div>
        <!-- Barra Gantt -->
        <div class="flex-1 relative py-2 min-h-[42px]">
          <?php if ($hoyPct !== null): ?><span class="absolute inset-y-0 border-l-2 border-dashed border-rose-300" style="left:<?= round($hoyPct, 2) ?>%"></span><?php endif; ?>
          <?php if ($t['es_hito']): ?>
            <span class="absolute top-1/2 -translate-y-1/2 w-3.5 h-3.5 rotate-45 bg-violet-500 border border-violet-700 shadow-xs" style="left:calc(<?= round($left, 2) ?>% - 7px)" title="<?= s($t['nombre'] . ' · ' . hue_date_es($t['fecha_inicio'])) ?>"></span>
          <?php else: ?>
            <span class="absolute top-1/2 -translate-y-1/2 h-5 rounded-md overflow-hidden <?= $vencida ? 'bg-rose-200 ring-2 ring-rose-400' : 'bg-indigo-100' ?>"
                  style="left:<?= round($left, 2) ?>%;width:<?= round($width, 2) ?>%"
                  title="<?= s($t['nombre'] . ' · ' . hue_date_es($t['fecha_inicio']) . ' → ' . hue_date_es($t['fecha_fin']) . ' · ' . hue_pct($prog, 0)) ?>">
              <span class="block h-full <?= $vencida ? 'bg-rose-500' : ($prog >= 100 ? 'bg-emerald-500' : 'bg-indigo-500') ?>" style="width:<?= $prog ?>%"></span>
            </span>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div></div>
    <?php endif; ?>
  </div>

  <!-- Alta de fase / hito -->
  <div class="bg-surface rounded-xl border border-secondary/15 p-4">
        <p class="text-[12px] font-semibold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="plus-circle" class="w-3.5 h-3.5 text-tertiary"></i>Añadir fase o hito</p>
    <form hx-post="<?= s($actUrl('crono_save')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-2 md:grid-cols-7 gap-2 items-end text-[12.5px]">
      <input type="hidden" name="obra_id" value="<?= $id ?>">
      <div class="col-span-2"><?= hue_label('Nombre', true) ?><input name="nombre" value="<?= s((string)($old['nombre'] ?? '')) ?>" placeholder="Ej. Albañilería" class="<?= hue_input_cls($errors, 'nombre') ?>"><?= hue_field_error($errors, 'nombre') ?></div>
      <div><?= hue_label('Inicio', true) ?><input type="date" name="fecha_inicio" value="<?= s((string)($old['fecha_inicio'] ?? '')) ?>" class="<?= hue_input_cls($errors, 'fecha_inicio') ?>"><?= hue_field_error($errors, 'fecha_inicio') ?></div>
      <div><?= hue_label('Fin', true) ?><input type="date" name="fecha_fin" value="<?= s((string)($old['fecha_fin'] ?? '')) ?>" class="<?= hue_input_cls($errors, 'fecha_fin') ?>"><?= hue_field_error($errors, 'fecha_fin') ?></div>
      <div><?= hue_label('Responsable') ?><input name="responsable" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
      <div><?= hue_label('Depende de') ?>
        <select name="dependencia_id" class="<?= s(ui_field_classes('select', 'sm')) ?>"><option value="0">—</option>
          <?php foreach ($cronoNombres as $cid => $cn): ?><option value="<?= $cid ?>"><?= s($cn) ?></option><?php endforeach; ?>
        </select></div>
      <div class="flex items-center gap-2">
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> inline-flex items-center gap-1.5 pb-2"><input type="checkbox" name="es_hito" value="1" class="<?= s(ui_field_classes('choice', 'sm', 'auto')) ?>"> Hito</label>
        <button type="submit" class="<?= $submitBtn ?>"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Añadir</button>
      </div>
    </form>
  </div>

<?php // ═══════════════ TAB TAREAS ═══════════════
elseif ($tab === 'tareas'):
    $tareas = $pdo->prepare("SELECT t.*, w.nombre AS resp FROM hue_tareas t LEFT JOIN hue_trabajadores w ON w.id = t.responsable_id
                              WHERE t.obra_id = ? ORDER BY CASE t.estado WHEN 'completada' THEN 1 ELSE 0 END,
                                    CASE t.prioridad WHEN 'urgente' THEN 0 WHEN 'alta' THEN 1 WHEN 'media' THEN 2 ELSE 3 END, t.fecha_limite, t.id");
    $tareas->execute([$id]); $tareas = $tareas->fetchAll();
    $trabajadores = $pdo->query("SELECT id, nombre FROM hue_trabajadores WHERE estado = 'activo' ORDER BY nombre")->fetchAll();
?>
  <div class="bg-surface rounded-xl border border-secondary/15 overflow-hidden mb-4">
    <div class="overflow-x-auto"><table class="w-full text-[12.5px]">
      <thead class="bg-neutral/70 border-b border-secondary/15"><tr>
        <?= hue_th_plain('Tarea') ?><?= hue_th_plain('Responsable') ?><?= hue_th_plain('Prioridad') ?><?= hue_th_plain('Fecha límite') ?><?= hue_th_plain('Estado') ?><?= hue_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$tareas) echo hue_empty(6, 'Sin tareas en esta obra. Crea la primera abajo.', 'list-checks'); ?>
        <?php foreach ($tareas as $t):
            $venc = $t['fecha_limite'] && $t['fecha_limite'] < $hoy && $t['estado'] !== 'completada'; ?>
        <tr class="border-b border-secondary/10 hover:bg-neutral/30" x-data="{edit:false}">
          <td class="px-3 py-2">
            <p class="font-semibold <?= $t['estado'] === 'completada' ? 'line-through text-tertiary' : '' ?>"><?= s($t['titulo']) ?></p>
            <?php if ($t['descripcion']): ?><p class="text-[11px] text-secondary truncate max-w-[320px]"><?= s($t['descripcion']) ?></p><?php endif; ?>
            <?php if ($t['recursos']): ?><p class="text-[10.5px] text-tertiary"><i data-lucide="wrench" class="w-3 h-3 inline"></i> <?= s($t['recursos']) ?></p><?php endif; ?>
            <!-- Edición inline -->
            <form x-show="edit" x-cloak hx-post="<?= s($actUrl('tarea_save')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="mt-2 grid grid-cols-2 md:grid-cols-3 gap-1.5 bg-neutral/50 rounded-lg p-2 border border-secondary/15 max-w-xl">
              <input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><input type="hidden" name="obra_id" value="<?= $id ?>">
              <input name="titulo" value="<?= s($t['titulo']) ?>" class="col-span-2 md:col-span-3 <?= s(ui_field_classes('text', 'sm')) ?>">
              <input name="descripcion" value="<?= s((string)$t['descripcion']) ?>" placeholder="Descripción" class="col-span-2 <?= s(ui_field_classes('text', 'sm')) ?>">
              <input name="recursos" value="<?= s((string)$t['recursos']) ?>" placeholder="Recursos" class="<?= s(ui_field_classes('text', 'sm')) ?>">
              <select name="responsable_id" class="<?= s(ui_field_classes('select', 'sm')) ?>"><option value="0">Sin responsable</option>
                <?php foreach ($trabajadores as $w): ?><option value="<?= (int)$w['id'] ?>" <?= (int)$t['responsable_id'] === (int)$w['id'] ? 'selected' : '' ?>><?= s($w['nombre']) ?></option><?php endforeach; ?>
              </select>
              <select name="prioridad" class="<?= s(ui_field_classes('select', 'sm')) ?>">
                <?php foreach (hue_prioridades() as $k => $p): ?><option value="<?= s($k) ?>" <?= $t['prioridad'] === $k ? 'selected' : '' ?>><?= s($p['label']) ?></option><?php endforeach; ?>
              </select>
              <input type="date" name="fecha_limite" value="<?= s((string)$t['fecha_limite']) ?>" class="<?= s(ui_field_classes('text', 'sm')) ?>">
              <div class="col-span-2 md:col-span-3 flex justify-end gap-1.5">
                <button type="button" @click="edit=false" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
                <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Guardar</button>
              </div>
            </form>
          </td>
          <td class="px-3 py-2 whitespace-nowrap"><?= $t['resp'] ? '<span class="inline-flex items-center gap-1.5">' . hue_avatar((string)$t['resp'], 'w-5 h-5') . s($t['resp']) . '</span>' : '<span class="text-tertiary text-[11.5px]">Sin asignar</span>' ?></td>
          <td class="px-3 py-2"><?= hue_badge(hue_prioridades(), $t['prioridad']) ?></td>
          <td class="px-3 py-2 whitespace-nowrap <?= $venc ? 'text-rose-600 font-semibold' : 'text-secondary' ?>"><?= s(hue_date_es($t['fecha_limite']) ?: '—') ?><?= $venc ? ' <i data-lucide="alarm-clock" class="w-3 h-3 inline"></i>' : '' ?></td>
          <td class="px-3 py-2">
            <form hx-post="<?= s($actUrl('tarea_estado')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="inline">
              <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
              <select name="estado" onchange="this.form.requestSubmit()" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>">
                <?php foreach (hue_estados_tarea() as $k => $e): ?><option value="<?= s($k) ?>" <?= $t['estado'] === $k ? 'selected' : '' ?>><?= s($e['label']) ?></option><?php endforeach; ?>
              </select>
            </form>
          </td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <button type="button" @click="edit=!edit" title="Editar" class="<?= $smallBtn ?>"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
            <form hx-post="<?= s($actUrl('tarea_delete')) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar la tarea «<?= s($t['titulo']) ?>»?" class="inline">
              <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
              <button type="submit" title="Eliminar" class="<?= $dangerBtn ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>

  <div class="bg-surface rounded-xl border border-secondary/15 p-4">
    <p class="text-[12px] font-semibold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="plus-circle" class="w-3.5 h-3.5 text-tertiary"></i>Nueva tarea</p>
    <form hx-post="<?= s($actUrl('tarea_save')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-2 md:grid-cols-6 gap-2 items-end text-[12.5px]">
      <input type="hidden" name="obra_id" value="<?= $id ?>">
      <div class="col-span-2"><?= hue_label('Título', true) ?><input name="titulo" value="<?= s((string)($old['titulo'] ?? '')) ?>" placeholder="Ej. Replantear tabiquería planta 1" class="<?= hue_input_cls($errors, 'titulo') ?>"><?= hue_field_error($errors, 'titulo') ?></div>
      <div><?= hue_label('Responsable') ?>
        <select name="responsable_id" class="<?= s(ui_field_classes('select', 'sm')) ?>"><option value="0">—</option>
          <?php foreach ($trabajadores as $w): ?><option value="<?= (int)$w['id'] ?>"><?= s($w['nombre']) ?></option><?php endforeach; ?>
        </select></div>
      <div><?= hue_label('Prioridad') ?>
        <select name="prioridad" class="<?= s(ui_field_classes('select', 'sm')) ?>">
          <?php foreach (hue_prioridades() as $k => $p): ?><option value="<?= s($k) ?>" <?= $k === 'media' ? 'selected' : '' ?>><?= s($p['label']) ?></option><?php endforeach; ?>
        </select></div>
      <div><?= hue_label('Fecha límite') ?><input type="date" name="fecha_limite" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
      <div><button type="submit" class="<?= $submitBtn ?> w-full justify-center"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Crear</button></div>
      <div class="col-span-2 md:col-span-4"><?= hue_label('Descripción') ?><input name="descripcion" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
      <div class="col-span-2"><?= hue_label('Recursos') ?><input name="recursos" placeholder="Ej. andamio, hormigonera" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
    </form>
  </div>

<?php // ═══════════════ TAB SUBCONTRATAS ═══════════════
elseif ($tab === 'subcontratas'):
    $subs = $pdo->prepare('SELECT s.*, p.nombre AS proveedor FROM hue_subcontratas s LEFT JOIN hue_proveedores p ON p.id = s.proveedor_id WHERE s.obra_id = ? ORDER BY s.id');
    $subs->execute([$id]); $subs = $subs->fetchAll();
    $proveedores = $pdo->query('SELECT id, nombre FROM hue_proveedores ORDER BY nombre')->fetchAll();
    $stH = $pdo->prepare('SELECT * FROM hue_subcontrata_hitos WHERE subcontrata_id = ? ORDER BY fecha, id');
    $stars = function (?int $v): string {
        if (!$v) return '<span class="text-tertiary text-[11px]">sin evaluar</span>';
        $h = '';
        for ($i = 1; $i <= 5; $i++) $h .= '<i data-lucide="star" class="w-3 h-3 inline ' . ($i <= $v ? 'text-amber-400 fill-amber-400' : 'text-tertiary') . '"></i>';
        return $h;
    };
?>
  <div class="space-y-4 mb-4">
    <?php if (!$subs): ?>
      <div class="bg-surface rounded-xl border border-secondary/15 px-4 py-8 text-center text-[12.5px] text-secondary"><i data-lucide="users" class="w-6 h-6 mx-auto mb-2 text-tertiary"></i>Sin subcontratas en esta obra.</div>
    <?php endif; ?>
    <?php foreach ($subs as $sb): $stH->execute([(int)$sb['id']]); $hitos = $stH->fetchAll();
        $pagados = 0.0; foreach ($hitos as $h) if ($h['pagado']) $pagados += (float)$h['importe']; ?>
    <div class="bg-surface rounded-xl border border-secondary/15 overflow-hidden" x-data="{eval:false, nuevoHito:false}">
      <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 border-b border-secondary/10 bg-neutral/60">
        <div>
          <p class="text-[13px] font-bold text-primary flex items-center gap-2"><?= s($sb['proveedor'] ?: 'Proveedor #' . (int)$sb['proveedor_id']) ?> <?= hue_badge(hue_estados_subcontrata(), $sb['estado']) ?></p>
          <p class="text-[11.5px] text-secondary mt-0.5"><?= s($sb['tipo_trabajo']) ?> · contrato <?= hue_money($sb['importe']) ?> · pagado <?= hue_money($pagados) ?></p>
        </div>
        <div class="flex items-center gap-3 text-[11px]">
          <span>Puntualidad: <?= $stars($sb['puntualidad'] !== null ? (int)$sb['puntualidad'] : null) ?></span>
          <span>Calidad: <?= $stars($sb['calidad'] !== null ? (int)$sb['calidad'] : null) ?></span>
          <button type="button" @click="eval=!eval" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Evaluar</button>
          <form hx-post="<?= s($actUrl('sub_delete')) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar la subcontrata de «<?= s($sb['proveedor'] ?: '') ?>» y sus hitos? Los costes ya imputados por hitos pagados se retirarán del libro." class="inline">
            <input type="hidden" name="id" value="<?= (int)$sb['id'] ?>">
            <button type="submit" title="Eliminar" class="<?= $dangerBtn ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          </form>
        </div>
      </div>
      <!-- Evaluación 1-5 -->
      <form x-show="eval" x-cloak hx-post="<?= s($actUrl('sub_eval')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="flex flex-wrap items-end gap-2 px-4 py-2.5 bg-amber-50/50 border-b border-amber-100 text-[12px]">
        <input type="hidden" name="id" value="<?= (int)$sb['id'] ?>">
        <div><?= hue_label('Puntualidad (1-5)') ?>
        <select name="puntualidad" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?> w-24"><?php for ($i = 1; $i <= 5; $i++): ?><option value="<?= $i ?>" <?= (int)$sb['puntualidad'] === $i ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?></select></div>
        <div><?= hue_label('Calidad (1-5)') ?>
        <select name="calidad" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?> w-24"><?php for ($i = 1; $i <= 5; $i++): ?><option value="<?= $i ?>" <?= (int)$sb['calidad'] === $i ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?></select></div>
        <div><?= hue_label('Estado') ?>
        <select name="estado" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?> w-32"><?php foreach (hue_estados_subcontrata() as $k => $e): ?><option value="<?= s($k) ?>" <?= $sb['estado'] === $k ? 'selected' : '' ?>><?= s($e['label']) ?></option><?php endforeach; ?></select></div>
        <button type="submit" class="<?= $submitBtn ?>">Guardar evaluación</button>
      </form>
      <!-- Hitos de pago -->
      <table class="w-full text-[12px]">
        <thead class="bg-neutral/70 border-b border-secondary/10"><tr>
          <?= hue_th_plain('Hito de pago') ?><?= hue_th_plain('Fecha') ?><?= hue_th_plain('Importe', 'right') ?><?= hue_th_plain('Pago') ?><?= hue_th_plain('', 'right') ?>
        </tr></thead>
        <tbody>
          <?php if (!$hitos): ?><tr><td colspan="5" class="px-4 py-3 text-center text-[11.5px] text-secondary">Sin hitos de pago.</td></tr><?php endif; ?>
          <?php foreach ($hitos as $h): ?>
          <tr class="border-b border-secondary/10 last:border-0">
            <td class="px-3 py-1.5 font-medium"><?= s($h['concepto']) ?></td>
            <td class="px-3 py-1.5 text-secondary"><?= s(hue_date_es($h['fecha']) ?: '—') ?></td>
            <td class="px-3 py-1.5 text-right font-semibold"><?= hue_money($h['importe']) ?></td>
            <td class="px-3 py-1.5">
              <?php if ($h['pagado']): ?>
                <span class="inline-flex items-center gap-1 text-emerald-700 text-[11px] font-semibold"><i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i>Pagado <?= s(hue_date_es($h['pagado_at'])) ?></span>
                <form hx-post="<?= s($actUrl('sub_hito_save')) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Desmarcar el pago? Se retirará el coste imputado a la obra." class="inline ml-1">
                  <input type="hidden" name="op" value="pagado"><input type="hidden" name="id" value="<?= (int)$h['id'] ?>"><input type="hidden" name="pagado" value="0">
                  <button type="submit" class="text-[10.5px] text-tertiary underline hover:text-primary">deshacer</button>
                </form>
              <?php else: ?>
                <form hx-post="<?= s($actUrl('sub_hito_save')) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="Marcar pagado imputará <?= s(hue_money($h['importe'])) ?> como coste de subcontratas de la obra. ¿Continuar?" class="inline">
                  <input type="hidden" name="op" value="pagado"><input type="hidden" name="id" value="<?= (int)$h['id'] ?>"><input type="hidden" name="pagado" value="1">
                  <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Marcar pagado</button>
                </form>
              <?php endif; ?>
            </td>
            <td class="px-3 py-1.5 text-right"></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <div class="px-4 py-2.5 border-t border-secondary/10 bg-neutral/40">
        <button type="button" @click="nuevoHito=!nuevoHito" class="text-[11.5px] text-primary font-semibold hover:underline"><i data-lucide="plus" class="w-3 h-3 inline"></i> Añadir hito de pago</button>
        <form x-show="nuevoHito" x-cloak hx-post="<?= s($actUrl('sub_hito_save')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-2 md:grid-cols-5 gap-2 items-end mt-2 text-[12px]">
          <input type="hidden" name="subcontrata_id" value="<?= (int)$sb['id'] ?>">
          <div class="col-span-2"><?= hue_label('Concepto', true) ?><input name="concepto" placeholder="Ej. 50% a inicio de trabajos" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= hue_label('Importe (€)', true) ?><input name="importe" inputmode="decimal" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><?= hue_label('Fecha prevista') ?><input type="date" name="fecha" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          <div><button type="submit" class="<?= $submitBtn ?> w-full justify-center">Añadir hito</button></div>
        </form>
      </div>
    </div>
    <?php endforeach; ?>
  </div>

  <div class="bg-surface rounded-xl border border-secondary/15 p-4">
    <p class="text-[12px] font-semibold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="plus-circle" class="w-3.5 h-3.5 text-tertiary"></i>Nueva subcontrata</p>
    <form hx-post="<?= s($actUrl('sub_save')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-2 md:grid-cols-5 gap-2 items-end text-[12.5px]">
      <input type="hidden" name="obra_id" value="<?= $id ?>">
      <div><?= hue_label('Proveedor', true) ?>
        <select name="proveedor_id" class="<?= hue_input_cls($errors, 'proveedor_id', 'select') ?>"><option value="">— Selecciona —</option>
          <?php foreach ($proveedores as $p): ?><option value="<?= (int)$p['id'] ?>" <?= (int)($old['proveedor_id'] ?? 0) === (int)$p['id'] ? 'selected' : '' ?>><?= s($p['nombre']) ?></option><?php endforeach; ?>
        </select><?= hue_field_error($errors, 'proveedor_id') ?></div>
      <div class="col-span-2"><?= hue_label('Tipo de trabajo', true) ?><input name="tipo_trabajo" value="<?= s((string)($old['tipo_trabajo'] ?? '')) ?>" placeholder="Ej. Instalación eléctrica completa" class="<?= hue_input_cls($errors, 'tipo_trabajo') ?>"><?= hue_field_error($errors, 'tipo_trabajo') ?></div>
      <div><?= hue_label('Importe contrato (€)') ?><input name="importe" value="<?= s((string)($old['importe'] ?? '')) ?>" inputmode="decimal" class="<?= hue_input_cls($errors, 'importe') ?>"><?= hue_field_error($errors, 'importe') ?></div>
      <div><button type="submit" class="<?= $submitBtn ?> w-full justify-center"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Contratar</button></div>
    </form>
  </div>

<?php // ═══════════════ TAB DOCUMENTOS ═══════════════
elseif ($tab === 'documentos'):
    $docs = $pdo->prepare('SELECT * FROM hue_documentos WHERE obra_id = ? ORDER BY nombre, version DESC, id DESC');
    $docs->execute([$id]); $docs = $docs->fetchAll();
    // Agrupar por nombre: la primera fila de cada grupo es la versión vigente
    $grupos = [];
    foreach ($docs as $d) $grupos[(string)$d['nombre']][] = $d;
?>
  <div class="bg-surface rounded-xl border border-secondary/15 overflow-hidden mb-4">
    <div class="overflow-x-auto"><table class="w-full text-[12.5px]">
      <thead class="bg-neutral border-b border-secondary/15"><tr>
        <?= hue_th_plain('Documento') ?><?= hue_th_plain('Tipo') ?><?= hue_th_plain('Versión') ?><?= hue_th_plain('Fichero') ?><?= hue_th_plain('Portal cliente') ?><?= hue_th_plain('Fecha') ?><?= hue_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$grupos) echo hue_empty(7, 'Sin documentos registrados en esta obra.', 'folder-open'); ?>
        <?php foreach ($grupos as $nombre => $versiones): $doc = $versiones[0]; $hist = array_slice($versiones, 1); ?>
        <tr class="border-b border-secondary/10 hover:bg-neutral/30" x-data="{hist:false}">
          <td class="px-3 py-2">
            <p class="font-semibold"><?= s($nombre) ?></p>
            <?php if ($doc['notas']): ?><p class="text-[11px] text-secondary truncate max-w-[280px]"><?= s($doc['notas']) ?></p><?php endif; ?>
            <?php if ($hist): ?>
              <button type="button" @click="hist=!hist" class="text-[10.5px] text-primary hover:underline"><i data-lucide="history" class="w-3 h-3 inline"></i> <?= count($hist) ?> versión(es) anterior(es)</button>
              <div x-show="hist" x-cloak class="mt-1.5 space-y-1 border-l-2 border-secondary/15 pl-2">
                <?php foreach ($hist as $hv): ?>
                  <p class="text-[10.5px] text-secondary">v<?= (int)$hv['version'] ?> · <?= s(hue_datetime_es($hv['created_at'])) ?><?= $hv['file_name'] ? ' · ' . s($hv['file_name']) : '' ?></p>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </td>
          <td class="px-3 py-2"><?= hue_badge(hue_tipos_documento(), $doc['tipo']) ?></td>
          <td class="px-3 py-2"><span class="<?= s(ui_badge_classes('neutral', 'soft', 'xs')) ?>">v<?= (int)$doc['version'] ?></span></td>
          <td class="px-3 py-2 text-secondary text-[11.5px]"><?= $doc['file_name'] ? '<i data-lucide="paperclip" class="w-3 h-3 inline"></i> ' . s($doc['file_name']) : '<span class="text-tertiary">solo registro</span>' ?></td>
          <td class="px-3 py-2"><?= $doc['visible_cliente'] ? '<span class="text-emerald-600 text-[11px] font-semibold"><i data-lucide="eye" class="w-3 h-3 inline"></i> Visible</span>' : '<span class="text-tertiary text-[11px]">Oculto</span>' ?></td>
          <td class="px-3 py-2 whitespace-nowrap text-secondary"><?= s(hue_date_es($doc['created_at'])) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap" x-data="{nueva:false}">
            <button type="button" @click="nueva=!nueva" title="Subir nueva versión" class="<?= $smallBtn ?>"><i data-lucide="file-up" class="w-3.5 h-3.5"></i></button>
            <form hx-post="<?= s($actUrl('doc_delete')) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar la versión v<?= (int)$doc['version'] ?> de «<?= s($nombre) ?>»?" class="inline">
              <input type="hidden" name="id" value="<?= (int)$doc['id'] ?>">
              <button type="submit" title="Eliminar versión vigente" class="<?= $dangerBtn ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
            </form>
            <form x-show="nueva" x-cloak hx-post="<?= s($actUrl('doc_save')) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-encoding="multipart/form-data" class="mt-2 flex items-center gap-1.5 justify-end text-[11.5px]">
              <input type="hidden" name="obra_id" value="<?= $id ?>"><input type="hidden" name="version_de" value="<?= (int)$doc['id'] ?>">
              <div class="max-w-[160px]"><input type="file" name="fichero" data-core-filepond></div>
              <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Subir v<?= (int)$doc['version'] + 1 ?></button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>

  <div class="bg-surface rounded-xl border border-secondary/15 p-4">
    <p class="text-[12px] font-semibold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="upload" class="w-3.5 h-3.5 text-tertiary"></i>Registrar documento</p>
    <form hx-post="<?= s($actUrl('doc_save')) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-encoding="multipart/form-data" class="grid grid-cols-2 md:grid-cols-6 gap-2 items-end text-[12.5px]">
      <input type="hidden" name="obra_id" value="<?= $id ?>">
      <div class="col-span-2"><?= hue_label('Nombre', true) ?><input name="nombre" value="<?= s((string)($old['nombre'] ?? '')) ?>" placeholder="Ej. Licencia de obra mayor" class="<?= hue_input_cls($errors, 'nombre') ?>"><?= hue_field_error($errors, 'nombre') ?></div>
      <div><?= hue_label('Tipo') ?>
        <select name="tipo" class="<?= s(ui_field_classes('select', 'sm')) ?>">
          <?php foreach (hue_tipos_documento() as $k => $t): ?><option value="<?= s($k) ?>"><?= s($t['label']) ?></option><?php endforeach; ?>
        </select></div>
      <div><?= hue_label('Fichero (opcional)') ?><input type="file" name="fichero" data-core-filepond></div>
      <div class="flex items-center pb-2"><label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> inline-flex items-center gap-1.5"><input type="checkbox" name="visible_cliente" value="1" class="<?= s(ui_field_classes('choice', 'sm', 'auto')) ?>"> Visible en portal</label></div>
      <div><button type="submit" class="<?= $submitBtn ?> w-full justify-center"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Registrar</button></div>
      <div class="col-span-2 md:col-span-6"><?= hue_label('Notas') ?><input name="notas" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
    </form>
    <p class="text-[10.5px] text-tertiary mt-2">Los ficheros se guardan en el almacenamiento del módulo. Subir un fichero a un documento existente crea una nueva versión (v+1) conservando el historial.</p>
  </div>

<?php // ═══════════════ TAB INCIDENCIAS ═══════════════
elseif ($tab === 'incidencias'):
    $incs = $pdo->prepare("SELECT i.*, u.name AS resp FROM hue_incidencias i LEFT JOIN users u ON u.id = i.responsable_id
                            WHERE i.obra_id = ? AND i.ambito = 'obra'
                            ORDER BY CASE i.estado WHEN 'abierta' THEN 0 WHEN 'en_curso' THEN 1 WHEN 'resuelta' THEN 2 ELSE 3 END, i.id DESC");
    $incs->execute([$id]); $incs = $incs->fetchAll();
    $stAcc = $pdo->prepare('SELECT a.*, u.name AS quien FROM hue_incidencia_acciones a LEFT JOIN users u ON u.id = a.user_id WHERE a.incidencia_id = ? ORDER BY a.id');
    $usuarios = hue_users_options();
?>
  <div class="space-y-3 mb-4">
    <?php if (!$incs): ?>
      <div class="bg-surface rounded-xl border border-secondary/15 px-4 py-8 text-center text-[12.5px] text-secondary"><i data-lucide="shield-check" class="w-6 h-6 mx-auto mb-2 text-tertiary"></i>Sin incidencias de ejecución en esta obra.</div>
    <?php endif; ?>
    <?php foreach ($incs as $in):
        $evid = json_decode((string)$in['evidencias'], true); $evid = is_array($evid) ? $evid : [];
        $vencIn = $in['fecha_limite'] && $in['fecha_limite'] < $hoy && in_array($in['estado'], ['abierta', 'en_curso'], true); ?>
    <div class="bg-surface rounded-xl border <?= $vencIn ? 'border-rose-300' : 'border-secondary/15' ?> overflow-hidden" x-data="{det:false}">
      <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5">
        <div class="min-w-0">
          <p class="text-[12.5px] font-bold text-primary flex flex-wrap items-center gap-2">
            <span class="font-mono text-[11px] text-tertiary"><?= s($in['numero']) ?></span>
            <?= s($in['titulo']) ?>
            <?= hue_badge(hue_tipos_incidencia(), $in['tipo']) ?>
            <?= hue_badge(hue_estados_incidencia(), $in['estado']) ?>
          </p>
          <p class="text-[11px] text-secondary mt-0.5">
            <?= $in['resp'] ? 'Responsable: ' . s($in['resp']) : 'Sin responsable' ?>
            <?= $in['fecha_limite'] ? ' · límite ' . s(hue_date_es($in['fecha_limite'])) . ($vencIn ? ' <span class="text-rose-600 font-semibold">(vencida)</span>' : '') : '' ?>
            <?= $in['geolocalizacion'] ? ' · <i data-lucide="map-pin" class="w-3 h-3 inline"></i> ' . s($in['geolocalizacion']) : '' ?>
            <?= $in['fecha_resolucion'] ? ' · resuelta ' . s(hue_date_es($in['fecha_resolucion'])) : '' ?>
          </p>
        </div>
        <div class="flex items-center gap-1.5">
          <form hx-post="<?= s($actUrl('inc_estado')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="inline">
            <input type="hidden" name="id" value="<?= (int)$in['id'] ?>">
            <select name="estado" onchange="this.form.requestSubmit()" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>">
              <?php foreach (hue_estados_incidencia() as $k => $e): ?><option value="<?= s($k) ?>" <?= $in['estado'] === $k ? 'selected' : '' ?>><?= s($e['label']) ?></option><?php endforeach; ?>
            </select>
          </form>
          <button type="button" @click="det=!det" class="<?= $smallBtn ?>" title="Detalle e historial"><i data-lucide="chevron-down" class="w-3.5 h-3.5"></i></button>
          <form hx-post="<?= s($actUrl('inc_delete')) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar la incidencia <?= s($in['numero']) ?> y su historial?" class="inline">
            <input type="hidden" name="id" value="<?= (int)$in['id'] ?>">
            <button type="submit" title="Eliminar" class="<?= $dangerBtn ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          </form>
        </div>
      </div>
      <div x-show="det" x-cloak class="border-t border-secondary/10 px-4 py-3 bg-neutral/40 grid grid-cols-1 md:grid-cols-2 gap-4">
        <div class="text-[12px]">
          <?php if ($in['descripcion']): ?><p class="text-secondary mb-2"><?= nl2br(s($in['descripcion'])) ?></p><?php endif; ?>
          <p class="text-[10.5px] font-semibold uppercase tracking-wide text-tertiary mb-1">Evidencias (<?= count($evid) ?>)</p>
          <?php if (!$evid): ?><p class="text-[11px] text-tertiary">Sin evidencias adjuntas.</p><?php else: ?>
            <div class="flex flex-wrap gap-1.5">
              <?php foreach ($evid as $ev): ?><span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-surface border border-secondary/15 text-[10.5px]"><i data-lucide="image" class="w-3 h-3 text-tertiary"></i><?= s((string)$ev) ?></span><?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
        <div>
          <p class="text-[10.5px] font-semibold uppercase tracking-wide text-tertiary mb-1.5">Historial de acciones</p>
          <?php $stAcc->execute([(int)$in['id']]); $accs = $stAcc->fetchAll(); ?>
          <?php if (!$accs): ?><p class="text-[11px] text-tertiary">Sin acciones registradas.</p><?php else: ?>
          <div class="space-y-1.5 border-l-2 border-secondary/15 pl-3">
            <?php foreach ($accs as $ac): ?>
              <p class="text-[11px]"><span class="text-secondary"><?= s(hue_datetime_es($ac['created_at'])) ?></span> · <?= s($ac['accion']) ?> <span class="text-tertiary">(<?= s($ac['quien'] ?: 'Sistema') ?>)</span></p>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>

  <div class="bg-surface rounded-xl border border-secondary/15 p-4">
    <p class="text-[12px] font-semibold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="plus-circle" class="w-3.5 h-3.5 text-tertiary"></i>Registrar incidencia de obra</p>
    <form hx-post="<?= s($actUrl('inc_save')) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-encoding="multipart/form-data" class="grid grid-cols-2 md:grid-cols-6 gap-2 items-end text-[12.5px]">
      <input type="hidden" name="obra_id" value="<?= $id ?>">
      <div class="col-span-2"><?= hue_label('Título', true) ?><input name="titulo" value="<?= s((string)($old['titulo'] ?? '')) ?>" placeholder="Ej. Fisura en tabique de salón" class="<?= hue_input_cls($errors, 'titulo') ?>"><?= hue_field_error($errors, 'titulo') ?></div>
      <div><?= hue_label('Tipo') ?>
        <select name="tipo" class="<?= s(ui_field_classes('select', 'sm')) ?>">
          <?php foreach (hue_tipos_incidencia() as $k => $t): ?><option value="<?= s($k) ?>"><?= s($t['label']) ?></option><?php endforeach; ?>
        </select></div>
      <div><?= hue_label('Responsable') ?>
        <select name="responsable_id" class="<?= s(ui_field_classes('select', 'sm')) ?>"><option value="0">—</option>
          <?php foreach ($usuarios as $uid => $un): ?><option value="<?= (int)$uid ?>"><?= s($un) ?></option><?php endforeach; ?>
        </select></div>
      <div><?= hue_label('Fecha límite') ?><input type="date" name="fecha_limite" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
      <div><button type="submit" class="<?= $submitBtn ?> w-full justify-center"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Registrar</button></div>
      <div class="col-span-2 md:col-span-3"><?= hue_label('Descripción') ?><input name="descripcion" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
      <div><?= hue_label('Geolocalización') ?><input name="geolocalizacion" placeholder="Planta 1, baño ppal." class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
      <div class="col-span-2"><?= hue_label('Evidencias (fotos/ficheros)') ?><input type="file" name="evidencias[]" multiple data-core-filepond data-core-filepond-multiple="true"></div>
    </form>
  </div>

<?php // ═══════════════ TAB COSTES ═══════════════
elseif ($tab === 'costes'):
    // Planificado por categoría: partidas del presupuesto origen + contratos de subcontrata
    $plan = ['materiales' => 0.0, 'mano_obra' => 0.0, 'subcontratas' => 0.0, 'otros' => 0.0];
    if ($presu) {
        $stP = $pdo->prepare('SELECT COALESCE(SUM(cantidad*precio_material),0) m, COALESCE(SUM(cantidad*precio_mano_obra),0) mo, COALESCE(SUM(cantidad*precio_indirecto),0) ind FROM hue_presupuesto_partidas WHERE presupuesto_id = ?');
        $stP->execute([(int)$presu['id']]); $pp = $stP->fetch();
        $plan['materiales'] = round((float)$pp['m'], 2);
        $plan['mano_obra']  = round((float)$pp['mo'], 2);
        $plan['otros']      = round((float)$pp['ind'], 2);
    }
    $stS = $pdo->prepare("SELECT COALESCE(SUM(importe),0) FROM hue_subcontratas WHERE obra_id = ? AND estado != 'cancelada'");
    $stS->execute([$id]); $plan['subcontratas'] = round((float)$stS->fetchColumn(), 2);

    $cats = hue_categorias_coste();
    $chartCfg = [
        'chart'  => ['type' => 'bar', 'height' => 260, 'toolbar' => ['show' => false]],
        'series' => [
            ['name' => 'Planificado', 'data' => array_map(fn($k) => $plan[$k], array_keys($cats))],
            ['name' => 'Real',        'data' => array_map(fn($k) => $real['por_categoria'][$k] ?? 0, array_keys($cats))],
        ],
        'xaxis'   => ['categories' => array_map(fn($c) => $c['label'], array_values($cats))],
        'colors'  => ['#a5b4fc', '#4f46e5'],
        'dataLabels' => ['enabled' => false],
        'plotOptions' => ['bar' => ['columnWidth' => '55%', 'borderRadius' => 3]],
    ];
    $libro = $pdo->prepare('SELECT * FROM hue_costes WHERE obra_id = ? ORDER BY fecha DESC, id DESC LIMIT 200');
    $libro->execute([$id]); $libro = $libro->fetchAll();
    $planTotal = array_sum($plan);
?>
  <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-4">
    <div class="bg-surface rounded-xl border border-secondary/15 p-4">
      <p class="text-[12px] font-semibold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="bar-chart-3" class="w-3.5 h-3.5 text-tertiary"></i>Planificado vs real por categoría</p>
      <div data-crm-chart="echarts" data-chart-config="<?= s(json_encode($chartCfg)) ?>" style="min-height:260px"></div>
      <?php if (!$presu): ?><p class="text-[10.5px] text-amber-600 mt-1"><i data-lucide="info" class="w-3 h-3 inline"></i> Obra sin presupuesto de origen: el planificado de materiales/mano de obra es 0 (sin dato real, no se inventa).</p><?php endif; ?>
    </div>
    <div class="bg-surface rounded-xl border border-secondary/15 overflow-hidden">
      <div class="px-4 py-2.5 border-b border-secondary/10 bg-neutral/60"><p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="scale" class="w-3.5 h-3.5 text-tertiary"></i>Comparativa por categoría</p></div>
      <table class="w-full text-[12.5px]">
        <thead class="bg-neutral border-b border-secondary/15"><tr><?= hue_th_plain('Categoría') ?><?= hue_th_plain('Planificado', 'right') ?><?= hue_th_plain('Real', 'right') ?><?= hue_th_plain('Diferencia', 'right') ?></tr></thead>
        <tbody>
          <?php foreach ($cats as $k => $c): $r = $real['por_categoria'][$k] ?? 0.0; $d = $r - $plan[$k]; ?>
          <tr class="border-b border-secondary/10">
            <td class="px-3 py-2"><?= hue_badge($cats, $k) ?></td>
            <td class="px-3 py-2 text-right text-secondary"><?= hue_money($plan[$k]) ?></td>
            <td class="px-3 py-2 text-right font-semibold"><?= hue_money($r) ?></td>
            <td class="px-3 py-2 text-right font-semibold <?= $d > 0 ? 'text-rose-600' : 'text-emerald-600' ?>"><?= ($d >= 0 ? '+' : '') . hue_money($d) ?></td>
          </tr>
          <?php endforeach; ?>
          <tr class="bg-neutral/50 font-bold">
            <td class="px-3 py-2">Total</td>
            <td class="px-3 py-2 text-right"><?= hue_money($planTotal) ?></td>
            <td class="px-3 py-2 text-right"><?= hue_money($real['total']) ?></td>
            <?php $dt = $real['total'] - $planTotal; ?>
            <td class="px-3 py-2 text-right <?= $dt > 0 ? 'text-rose-600' : 'text-emerald-600' ?>"><?= ($dt >= 0 ? '+' : '') . hue_money($dt) ?></td>
          </tr>
        </tbody>
      </table>
      <p class="px-4 py-2 text-[10.5px] text-secondary border-t border-secondary/10">Baseline contratado (PEC): <strong><?= hue_money($desv['baseline']) ?></strong> · desviación real vs contratado: <strong class="<?= $desv['pct'] > 0 ? 'text-rose-600' : 'text-emerald-600' ?>"><?= ($desv['pct'] >= 0 ? '+' : '') . hue_pct($desv['pct']) ?></strong></p>
    </div>
  </div>

  <div class="bg-surface rounded-xl border border-secondary/15 overflow-hidden">
    <div class="px-4 py-2.5 border-b border-secondary/10 bg-neutral/60"><p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="book-open" class="w-3.5 h-3.5 text-tertiary"></i>Libro de costes (hue_costes · últimos 200 apuntes)</p></div>
    <div class="overflow-x-auto"><table class="w-full text-[12.5px]">
      <thead class="bg-neutral border-b border-secondary/15"><tr>
        <?= hue_th_plain('Fecha') ?><?= hue_th_plain('Categoría') ?><?= hue_th_plain('Origen') ?><?= hue_th_plain('Concepto') ?><?= hue_th_plain('Importe', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$libro) echo hue_empty(5, 'Aún no hay costes imputados a esta obra.', 'book-open'); ?>
        <?php foreach ($libro as $l): ?>
        <tr class="border-b border-secondary/10">
          <td class="px-3 py-1.5 whitespace-nowrap text-secondary"><?= s(hue_date_es($l['fecha'])) ?></td>
          <td class="px-3 py-1.5"><?= hue_badge($cats, $l['categoria']) ?></td>
          <td class="px-3 py-1.5"><?= hue_badge(hue_origenes_coste(), $l['origen']) ?></td>
          <td class="px-3 py-1.5"><?= s($l['concepto']) ?></td>
          <td class="px-3 py-1.5 text-right font-semibold"><?= hue_money($l['importe']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
<?php endif; ?>

  <!-- Modal Generar certificación -->
  <div id="hue-modal-cert" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" class="core-pines-modal core-pines-modal--settings" hidden aria-hidden="true">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
      <section role="dialog" aria-modal="true" aria-labelledby="hue-modal-cert-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
        <header class="core-pines-modal__header">
          <div>
            <h3 id="hue-modal-cert-title" class="core-pines-modal__title"><i data-lucide="file-badge" class="w-4 h-4 inline text-tertiary"></i> Generar certificación de obra</h3>
            <p class="core-pines-modal__description">Prellenada con el progreso actual (<?= hue_pct($progreso, 1) ?>) sobre el importe contratado (<?= hue_money($obra['importe_contratado']) ?>).</p>
          </div>
        </header>
        <form hx-post="<?= s($actUrl('obra_certificar')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form">
          <div class="core-pines-modal__body grid gap-3">
            <input type="hidden" name="obra_id" value="<?= $id ?>">
            <div><?= hue_label('Fase / hito certificado', true) ?><input id="hue-cert-fase" name="fase" value="Avance de obra al <?= s(hue_pct($progreso, 1)) ?>" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
            <div class="grid grid-cols-3 gap-2">
              <div><?= hue_label('% completado') ?><input name="pct_completado" value="<?= s(number_format($progreso, 2, ',', '')) ?>" inputmode="decimal" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
              <div><?= hue_label('Importe (€)') ?><input name="importe" value="<?= s(number_format(round((float)$obra['importe_contratado'] * $progreso / 100, 2), 2, ',', '')) ?>" inputmode="decimal" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
              <div><?= hue_label('Fecha') ?><input type="date" name="fecha" value="<?= s($hoy) ?>" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
            </div>
            <div><?= hue_label('Evidencias / observaciones') ?><input name="evidencias" placeholder="Ej. acta de visita, reportaje fotográfico" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
          </div>
          <div class="core-pines-modal__footer">
            <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
            <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">Emitir certificación</button>
          </div>
        </form>
      </section>
    </div>
  </div>

  <!-- Modal Cerrar obra -->
  <div id="hue-modal-cerrar" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" class="core-pines-modal core-pines-modal--settings" hidden aria-hidden="true">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
      <section role="dialog" aria-modal="true" aria-labelledby="hue-modal-cerrar-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
        <header class="core-pines-modal__header">
          <div>
            <h3 id="hue-modal-cerrar-title" class="core-pines-modal__title"><i data-lucide="flag" class="w-4 h-4 inline text-tertiary"></i> Cerrar obra</h3>
            <p class="core-pines-modal__description">Marca la obra como terminada o entregada y fija la fecha de fin real.</p>
          </div>
        </header>
        <form hx-post="<?= s($actUrl('obra_cerrar')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__form">
          <div class="core-pines-modal__body grid gap-3">
            <input type="hidden" name="id" value="<?= $id ?>">
            <div class="grid grid-cols-2 gap-2">
              <div><?= hue_label('Estado final', true) ?>
                <select id="hue-cerrar-estado" name="estado" class="<?= s(ui_field_classes('select', 'sm')) ?>">
                  <option value="terminada">Terminada</option>
                  <option value="entregada">Entregada al cliente</option>
                </select>
              </div>
              <div><?= hue_label('Fecha fin real', true) ?><input type="date" name="fecha_fin_real" value="<?= s($hoy) ?>" class="<?= s(ui_field_classes('text', 'sm')) ?>"></div>
              </div>
            </div>
            <?php if ($progreso < 100): ?>
            <p class="text-[11px] text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-2.5 py-1.5"><i data-lucide="triangle-alert" class="w-3 h-3 inline"></i> El cronograma marca <?= hue_pct($progreso, 1) ?> de progreso: revisa que no queden fases pendientes.</p>
            <?php endif; ?>
          </div>
          <div class="core-pines-modal__footer">
            <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
            <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">Cerrar obra</button>
          </div>
        </form>
      </section>
    </div>
  </div>
</div>
<?= hue_shared_js() ?>
