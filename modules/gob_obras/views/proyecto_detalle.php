<?php
/**
 * NEX Obras · gob_obras · Panel de obra (D3 · proyecto_detalle) con TABS (?tab=):
 *   resumen      cabecera, progreso (gobo_obra_progreso), desviación financiera,
 *                presupuesto origen con partidas y certificaciones emitidas.
 *   cronograma   GANTT en CSS puro (barras posicionadas proporcionalmente por
 *                fecha), dependencias, hitos en rombo, tareas vencidas con
 *                progreso < 100 resaltadas; CRUD crono_save/crono_delete y
 *                desplazamiento ±días crono_move; export crono_export.
 *   tareas       CRUD con prioridad, estado y responsable (tarea_*).
 *   subcontratas contratos + hitos de pago (pagar un hito imputa coste vía
 *                gob_coste_add en sub_hito_save) + evaluación 1-5 (sub_eval).
 *   documentos   registro/subida a storage/, tipo y versionado (nueva fila
 *                version+1) con historial (doc_save/doc_delete).
 *   incidencias  ámbito obra: evidencias JSON, responsable, estado, timeline
 *                de acciones (inc_save/inc_estado/inc_delete).
 *   costes       planificado (partidas del presupuesto + contratos de
 *                subcontrata) vs real (gobo_coste_real_obra) con chart Apex y
 *                desglose del libro gob_costes.
 * Todas las forms de tab llevan &tab=<tab> en la URL de acción (patrón docuinmo).
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/_ui.php';
gob_require('ver');

$flash  = $module_action_result ?? null;
$errors = is_array($flash) ? ($flash['errors'] ?? []) : [];
$old    = is_array($flash) ? ($flash['old'] ?? []) : [];

$id   = (int)($_GET['id'] ?? 0);
$obra = $id > 0 ? gob_fetch('gob_obras', $id) : null;
if (!$obra) {
    echo '<div data-module-root="gob_obras" class="p-8 text-center text-secondary">'
       . '<i data-lucide="search-x" class="w-8 h-8 mx-auto mb-2 text-slate-300"></i>'
       . 'La obra solicitada no existe. '
       . '<a' . gob_nav_attrs('router.php?view=gobo_proyectos') . ' class="text-indigo-600 underline">Volver al listado</a></div>';
    return;
}

$validTabs = ['resumen', 'cronograma', 'tareas', 'subcontratas', 'documentos', 'incidencias', 'costes'];
$tab = (string)($_GET['tab'] ?? 'resumen');
if (!in_array($tab, $validTabs, true)) $tab = 'resumen';

// Probes de módulos hermanos (BUILD_SPEC §2): cada bloque cross-módulo se
// oculta si su tabla no está; la vista funciona igual con menos datos.
$hasTrab = gob_table_exists($pdo, 'gob_trabajadores');    // gob_rrhh
$hasProv = gob_table_exists($pdo, 'gob_proveedores');     // gob_compras
$hasPed  = gob_table_exists($pdo, 'gob_pedidos');         // gob_compras
$hasPre  = gob_table_exists($pdo, 'gob_presupuestos');    // gob_presupuestos
$hasFin  = gob_table_exists($pdo, 'gob_certificaciones'); // gob_finanzas
$hasRrhh = gob_table_exists($pdo, 'gob_fichajes');        // gob_rrhh

// Progreso recalculado desde el cronograma (persiste en gob_obras) + desviación
$progreso = gobo_obra_progreso($pdo, $id);
$obra['progreso_pct'] = $progreso;
$desv  = gobo_desviacion_obra($pdo, $obra);
$real  = gobo_coste_real_obra($pdo, $id);
$hoy   = date('Y-m-d');

$cliente = gob_client_name((int)$obra['client_id']);
$jefe    = !empty($obra['jefe_obra_id']) ? (gob_fetch('gob_trabajadores', (int)$obra['jefe_obra_id'])['nombre'] ?? null) : null;
$presu   = ($hasPre && !empty($obra['presupuesto_id'])) ? gob_fetch('gob_presupuestos', (int)$obra['presupuesto_id']) : null;
$cerrada = in_array($obra['estado'], ['terminada', 'entregada'], true);

// Datos compartidos por varias pestañas
$crono = $pdo->prepare('SELECT * FROM gob_crono_tareas WHERE obra_id = ? ORDER BY orden, fecha_inicio, id');
$crono->execute([$id]); $crono = $crono->fetchAll();
$cronoNombres = []; foreach ($crono as $ct) $cronoNombres[(int)$ct['id']] = (string)$ct['nombre'];

// ⚠️ Parámetros POSICIONALES repetidos, NO un `:id` reutilizado: con
// PDO::ATTR_EMULATE_PREPARES=false (MySQL de producción) el driver nativo NO
// admite el mismo placeholder con nombre varias veces en la misma sentencia y
// lanza «Invalid parameter number» → fatal 500 al abrir la ficha. SQLite sí lo
// admite, por eso el fallo solo se veía en producción.
$stC = $pdo->prepare("SELECT
    (SELECT COUNT(*) FROM gob_tareas WHERE obra_id = ? AND estado != 'completada')                       AS tareas,
    (SELECT COUNT(*) FROM gob_subcontratas WHERE obra_id = ?)                                            AS subs,
    (SELECT COUNT(*) FROM gob_documentos WHERE obra_id = ?)                                              AS docs,
    (SELECT COUNT(*) FROM gob_incidencias WHERE obra_id = ? AND ambito = 'obra' AND estado IN ('abierta','en_curso')) AS incs");
$stC->execute([$id, $id, $id, $id]); $cnt = $stC->fetch();

// URL de acción de tab (SIEMPRE con &tab= para no rebotar) y de la propia vista
$self  = 'router.php?view=gobo_proyecto_detalle&id=' . $id;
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

$inputCls = gobo_view_field_cls([], '', 'text');
$selectCls = gobo_view_field_cls([], '', 'select');
$selectAutoCls = gobo_view_field_cls([], '', 'select', 'auto');
$desvBadge = $desv['sin_datos']
    ? ['slate', 'Sin datos']
    : (['ok' => ['emerald', 'En presupuesto'], 'riesgo' => ['amber', 'En riesgo'], 'desviada' => ['rose', 'Desviada']][$desv['estado']] ?? ['slate', $desv['estado']]);
?>
<div data-module-root="gob_obras" x-data="{modalCert:false, modalCerrar:false}">
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast('saved', match ((string)($_GET['saved'] ?? '')) {
        'creada'  => 'Obra creada correctamente.',
        'editada' => 'Cambios de la obra guardados.',
        default   => 'Guardado correctamente.',
      }) ?>

  <?= gob_page_header(gob_type_icon($obra['tipo_obra']), s($obra['numero']) . ' <span class="font-normal text-slate-400">·</span> ' . s($obra['nombre']),
        s($cliente) . ' · ' . s(gob_type_label($obra['tipo_obra'])) . ($obra['direccion'] ? ' · ' . s($obra['direccion']) : ''),
        '<span id="gobo-guide-editar">' . gob_btn('router.php?view=gobo_proyecto_form&id=' . $id, 'pencil', 'Editar', 'secondary') . '</span>'
        . (gob_module_active('gob_finanzas') ? '<button type="button" id="gobo-guide-certificar" @click="modalCert=true" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-indigo-300 bg-indigo-50 text-indigo-700 text-[12.5px] font-semibold hover:bg-indigo-100"><i data-lucide="file-badge" class="w-3.5 h-3.5"></i>Generar certificación</button>' : '')
        . (!$cerrada ? '<button type="button" id="gobo-guide-cerrarobra" @click="modalCerrar=true" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-900 text-white text-[12.5px] font-semibold hover:bg-slate-700"><i data-lucide="flag" class="w-3.5 h-3.5"></i>Cerrar obra</button>' : '')
        . gobo_guide_button('detalle'),
        'router.php?view=gobo_proyectos', 'Obras y proyectos') ?>

  <!-- Cabecera de estado: estado + progreso + desviación -->
  <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-4">
    <div id="gobo-guide-card-estado" class="bg-surface rounded-xl border border-slate-200 p-3.5">
      <div class="flex items-center justify-between gap-2">
        <p class="text-[11px] text-secondary">Estado de la obra</p>
        <?= gob_badge(gobo_estados_obra(), $obra['estado']) ?>
      </div>
      <form hx-post="<?= s($actUrl('gobo_obra_estado')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="mt-2 flex items-center gap-1.5">
        <input type="hidden" name="id" value="<?= $id ?>">
        <select name="estado" class="flex-1 <?= s(ui_field_classes('select', 'sm', 'auto')) ?>">
          <?php foreach (gobo_estados_obra() as $k => $e): ?>
            <option value="<?= s($k) ?>" <?= $obra['estado'] === $k ? 'selected' : '' ?>><?= s($e['label']) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cambiar</button>
      </form>
      <p class="text-[10.5px] text-secondary mt-2 flex items-center gap-1"><i data-lucide="calendar" class="w-3 h-3"></i>
        <?= s(gob_date_es($obra['fecha_inicio']) ?: '—') ?> → <?= s(gob_date_es($obra['fecha_fin_prevista']) ?: '—') ?>
        <?php if (!empty($obra['fecha_fin_real'])): ?> · fin real <?= s(gob_date_es($obra['fecha_fin_real'])) ?><?php endif; ?>
      </p>
    </div>
    <div id="gobo-guide-card-progreso" class="bg-surface rounded-xl border border-slate-200 p-3.5">
      <div class="flex items-center justify-between gap-2">
        <p class="text-[11px] text-secondary">Progreso (cronograma)</p>
        <span class="text-[15px] font-bold text-indigo-600"><?= gob_pct($progreso, 1) ?></span>
      </div>
      <div class="h-2.5 rounded-full bg-slate-100 overflow-hidden mt-2">
        <div class="h-full rounded-full <?= $progreso >= 100 ? 'bg-emerald-500' : 'bg-indigo-500' ?>" style="width:<?= max(0, min(100, $progreso)) ?>%"></div>
      </div>
      <p class="text-[10.5px] text-secondary mt-2 flex items-center gap-1"><i data-lucide="user" class="w-3 h-3"></i>
        Jefe de obra: <?= $jefe ? s($jefe) : '<span class="text-slate-400">sin asignar</span>' ?></p>
    </div>
    <div id="gobo-guide-card-coste" class="bg-surface rounded-xl border border-slate-200 p-3.5">
      <div class="flex items-center justify-between gap-2">
        <p class="text-[11px] text-secondary">Coste real vs contratado</p>
        <span class="<?= s(ui_badge_classes(gob_badge_tone($desvBadge[0]), 'soft', 'sm')) ?> inline-flex items-center gap-1.5"><span class="w-1.5 h-1.5 rounded-full bg-current opacity-70"></span><?= s($desvBadge[1]) ?></span>
      </div>
      <p class="text-[15px] font-bold text-primary mt-1"><?= gob_money($desv['real']) ?> <span class="text-[11px] font-medium text-secondary">de <?= gob_money($desv['baseline']) ?></span></p>
      <?php if ($desv['sin_datos']): ?>
      <p class="text-[10.5px] mt-1 text-secondary">Aún no hay coste real imputado a esta obra · umbral <?= gob_pct($obra['umbral_desviacion_pct'], 0) ?></p>
      <?php else: ?>
      <p class="text-[10.5px] mt-1 <?= $desv['pct'] > 0 ? 'text-rose-600 font-semibold' : 'text-emerald-600' ?>">
        Desviación <?= ($desv['desviacion'] >= 0 ? '+' : '') . gob_money($desv['desviacion']) ?> (<?= ($desv['pct'] >= 0 ? '+' : '') . gob_pct($desv['pct']) ?>) · umbral <?= gob_pct($obra['umbral_desviacion_pct'], 0) ?>
      </p>
      <?php endif; ?>
    </div>
  </div>

  <div id="gobo-guide-tabs"><?= gob_tabs($tabs, $tab, '#main-content') ?></div>

<?php
// Red de seguridad: un fallo inesperado en el contenido de UNA pestaña (dato
// corrupto, query cruzada con un módulo hermano en un estado imprevisto…) no
// debe tumbar la vista entera con un 500 — degrada a un aviso en esa pestaña.
try { ?>
<?php // ═══════════════ TAB RESUMEN ═══════════════
if ($tab === 'resumen'):
    $certs = []; // gob_certificaciones es de gob_finanzas: bloque oculto si falta
    if ($hasFin) {
        try {
            $stCe = $pdo->prepare('SELECT * FROM gob_certificaciones WHERE obra_id = ? ORDER BY fecha DESC, id DESC');
            $stCe->execute([$id]); $certs = $stCe->fetchAll();
        } catch (Throwable $e) { $certs = []; }
    }
    $caps = [];
    if ($presu && gob_table_exists($pdo, 'gob_presupuesto_capitulos')) {
        try {
            $stCap = $pdo->prepare('SELECT c.id, c.codigo, c.nombre, COUNT(p.id) AS n, COALESCE(SUM(p.importe),0) AS importe
                                      FROM gob_presupuesto_capitulos c LEFT JOIN gob_presupuesto_partidas p ON p.capitulo_id = c.id
                                     WHERE c.presupuesto_id = ? GROUP BY c.id ORDER BY c.orden, c.id');
            $stCap->execute([(int)$presu['id']]); $caps = $stCap->fetchAll();
        } catch (Throwable $e) { $caps = []; }
    }
    $pedidos = []; // gob_pedidos es de gob_compras: bloque oculto si falta
    if ($hasPed) {
        try {
            $stPd = $pdo->prepare('SELECT numero, estado, importe, fecha FROM gob_pedidos WHERE obra_id = ? ORDER BY id DESC LIMIT 4');
            $stPd->execute([$id]); $pedidos = $stPd->fetchAll();
        } catch (Throwable $e) { $pedidos = []; }
    }
    $horasFich = null; $nPartes = null; // gob_rrhh opcional
    if ($hasRrhh) {
        try {
            $stF = $pdo->prepare('SELECT COALESCE(SUM(horas),0) FROM gob_fichajes WHERE obra_id = ?');
            $stF->execute([$id]); $horasFich = (float)$stF->fetchColumn();
            if (gob_table_exists($pdo, 'gob_partes')) {
                $stP = $pdo->prepare('SELECT COUNT(*) FROM gob_partes WHERE obra_id = ?');
                $stP->execute([$id]); $nPartes = (int)$stP->fetchColumn();
            }
        } catch (Throwable $e) { $horasFich = null; $nPartes = null; }
    }
?>
  <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="lg:col-span-2 space-y-4">
      <div class="bg-surface rounded-xl border border-slate-200 p-4">
        <p class="text-[12px] font-semibold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="info" class="w-3.5 h-3.5 text-indigo-500"></i>Datos de la obra</p>
        <div class="grid grid-cols-2 md:grid-cols-3 gap-x-5 gap-y-3 text-[12.5px]">
          <div><p class="text-[10.5px] text-secondary uppercase tracking-wide">Cliente</p><p class="font-semibold"><?= s($cliente) ?></p></div>
          <div><p class="text-[10.5px] text-secondary uppercase tracking-wide">Tipo</p><p><?= gob_type_chip($obra['tipo_obra']) ?></p></div>
          <div><p class="text-[10.5px] text-secondary uppercase tracking-wide">Jefe de obra</p><p class="font-semibold"><?= $jefe ? s($jefe) : '—' ?></p></div>
          <?php $goboMapUrl = gobo_map_url($obra['geolocalizacion'] ?? '', $obra['direccion'] ?? ''); $goboEmbed = gobo_map_embed_url($obra['geolocalizacion'] ?? ''); ?>
          <div><p class="text-[10.5px] text-secondary uppercase tracking-wide">Dirección</p><p><?= s($obra['direccion'] ?: '—') ?></p></div>
          <div>
            <p class="text-[10.5px] text-secondary uppercase tracking-wide">Geolocalización</p>
            <p><?= s($obra['geolocalizacion'] ?: '—') ?></p>
            <?php if ($goboMapUrl): ?>
            <a href="<?= s($goboMapUrl) ?>" target="_blank" rel="noopener noreferrer" hx-boost="false"
               class="inline-flex items-center gap-1 text-[11px] font-semibold text-indigo-600 hover:underline mt-0.5">
              <i data-lucide="map-pin" class="w-3 h-3"></i>Ver en mapa</a>
            <?php endif; ?>
          </div>
          <div><p class="text-[10.5px] text-secondary uppercase tracking-wide">Importe contratado</p><p class="font-semibold"><?= gob_money($obra['importe_contratado']) ?></p></div>
          <div><p class="text-[10.5px] text-secondary uppercase tracking-wide">Inicio</p><p><?= s(gob_date_es($obra['fecha_inicio']) ?: '—') ?></p></div>
          <div><p class="text-[10.5px] text-secondary uppercase tracking-wide">Fin previsto</p><p><?= s(gob_date_es($obra['fecha_fin_prevista']) ?: '—') ?></p></div>
          <div><p class="text-[10.5px] text-secondary uppercase tracking-wide">Fin real</p><p><?= s(gob_date_es($obra['fecha_fin_real']) ?: '—') ?></p></div>
        </div>
        <?php if ($goboEmbed): // mapa de solo lectura (iframe de OpenStreetMap, sin librerías JS ni clave API) ?>
        <div class="mt-3 rounded-lg border border-slate-200 overflow-hidden">
          <iframe src="<?= s($goboEmbed) ?>" title="Ubicación de la obra" loading="lazy" referrerpolicy="no-referrer"
                  class="w-full block" style="height:240px;border:0"></iframe>
        </div>
        <?php endif; ?>
      </div>

      <?php if ($hasPre): // bloque del módulo Presupuestos (oculto si falta) ?>
      <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
        <div class="flex items-center justify-between px-4 py-2.5 border-b border-slate-100 bg-slate-50/60">
          <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="file-check" class="w-3.5 h-3.5 text-indigo-500"></i>Presupuesto origen</p>
          <?php if ($presu): ?>
            <a<?= gob_nav_attrs('router.php?view=gobp_presupuesto_detalle&id=' . (int)$presu['id']) ?> class="text-[11px] text-indigo-600 hover:underline"><?= s($presu['numero']) ?> · PEC <?= gob_money($presu['pec']) ?> →</a>
          <?php endif; ?>
        </div>
        <?php if (!$presu): ?>
          <p class="px-4 py-6 text-center text-[12px] text-secondary"><i data-lucide="file-x" class="w-5 h-5 mx-auto mb-1 text-slate-300"></i>Obra creada manualmente, sin presupuesto de origen.</p>
        <?php elseif (!$caps): ?>
          <p class="px-4 py-6 text-center text-[12px] text-secondary">El presupuesto no tiene capítulos.</p>
        <?php else: ?>
          <table class="w-full text-[12.5px]">
            <thead class="bg-slate-50 border-b border-slate-200"><tr>
              <?= gob_th_plain('Capítulo') ?><?= gob_th_plain('Partidas', 'right') ?><?= gob_th_plain('Importe PEM', 'right') ?>
            </tr></thead>
            <tbody>
              <?php $sumCap = 0.0; foreach ($caps as $c): $sumCap += (float)$c['importe']; ?>
              <tr class="border-b border-slate-100">
                <td class="px-3 py-2"><span class="text-slate-400 font-mono text-[11px] mr-1.5"><?= s($c['codigo']) ?></span><?= s($c['nombre']) ?></td>
                <td class="px-3 py-2 text-right text-secondary"><?= (int)$c['n'] ?></td>
                <td class="px-3 py-2 text-right font-semibold"><?= gob_money($c['importe']) ?></td>
              </tr>
              <?php endforeach; ?>
              <tr class="bg-indigo-50/50"><td class="px-3 py-2 font-bold" colspan="2">Total PEM · PEC contratado</td>
                <td class="px-3 py-2 text-right font-bold"><?= gob_money($sumCap) ?> · <?= gob_money($presu['pec']) ?></td></tr>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </div>

    <div class="space-y-4">
      <?php if ($hasFin): // bloque del módulo Control financiero (oculto si falta) ?>
      <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-4 py-2.5 border-b border-slate-100 bg-slate-50/60">
          <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="file-badge" class="w-3.5 h-3.5 text-indigo-500"></i>Certificaciones (<?= count($certs) ?>)</p>
        </div>
        <?php if (!$certs): ?>
          <p class="px-4 py-6 text-center text-[12px] text-secondary">Aún no hay certificaciones emitidas.</p>
        <?php else: foreach ($certs as $ce): ?>
          <div class="px-4 py-2.5 border-b border-slate-100 last:border-0">
            <div class="flex items-center justify-between gap-2">
              <span class="font-semibold text-[12.5px]"><?= s($ce['numero']) ?></span>
              <?= gob_badge(gobo_estados_certificacion_ref(), $ce['estado']) ?>
            </div>
            <p class="text-[11.5px] text-secondary mt-0.5"><?= s($ce['fase']) ?> · <?= gob_pct($ce['pct_completado'], 1) ?> · <span class="font-semibold text-primary"><?= gob_money($ce['importe']) ?></span> · <?= s(gob_date_es($ce['fecha'])) ?></p>
          </div>
        <?php endforeach; endif; ?>
      </div>
      <?php endif; ?>
      <?php if ($hasPed): // bloque del módulo Compras (oculto si falta) ?>
      <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
        <div class="flex items-center justify-between px-4 py-2.5 border-b border-slate-100 bg-slate-50/60">
          <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="shopping-cart" class="w-3.5 h-3.5 text-indigo-500"></i>Pedidos de compra (<?= count($pedidos) ?>)</p>
          <a<?= gob_nav_attrs('router.php?view=gobk_pedidos&obra=' . $id) ?> class="text-[11px] text-indigo-600 hover:underline">Ver todos →</a>
        </div>
        <?php if (!$pedidos): ?>
          <p class="px-4 py-6 text-center text-[12px] text-secondary">Sin pedidos de compra en esta obra.</p>
        <?php else: foreach ($pedidos as $pd): ?>
          <div class="px-4 py-2 border-b border-slate-100 last:border-0 flex items-center justify-between gap-2 text-[12px]">
            <span class="font-mono text-[11px] text-indigo-600"><?= s($pd['numero']) ?></span>
            <span class="text-secondary"><?= s(ucfirst((string)$pd['estado'])) ?></span>
            <span class="font-semibold"><?= gob_money($pd['importe']) ?></span>
          </div>
        <?php endforeach; endif; ?>
      </div>
      <?php endif; ?>
      <?php
        $incRes = $pdo->prepare("SELECT COUNT(*) FROM gob_incidencias WHERE obra_id = ? AND ambito='obra'");
        $incRes->execute([$id]);
      ?>
      <div class="bg-surface rounded-xl border border-slate-200 p-4 text-[12.5px] space-y-1.5">
        <p class="text-[12px] font-semibold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="activity" class="w-3.5 h-3.5 text-indigo-500"></i>Actividad de ejecución</p>
        <p class="flex justify-between"><span class="text-secondary">Fases del cronograma</span><span class="font-semibold"><?= count($crono) ?></span></p>
        <p class="flex justify-between"><span class="text-secondary">Tareas pendientes</span><span class="font-semibold"><?= (int)$cnt['tareas'] ?></span></p>
        <p class="flex justify-between"><span class="text-secondary">Subcontratas</span><span class="font-semibold"><?= (int)$cnt['subs'] ?></span></p>
        <p class="flex justify-between"><span class="text-secondary">Documentos</span><span class="font-semibold"><?= (int)$cnt['docs'] ?></span></p>
        <p class="flex justify-between"><span class="text-secondary">Incidencias abiertas</span><span class="font-semibold <?= (int)$cnt['incs'] ? 'text-amber-600' : '' ?>"><?= (int)$cnt['incs'] ?> de <?= (int)$incRes->fetchColumn() ?></span></p>
        <?php if ($horasFich !== null): // datos del módulo RRHH (oculto si falta) ?>
        <p class="flex justify-between"><span class="text-secondary">Horas fichadas</span>
          <?php if (gob_module_active('gob_rrhh')): ?>
            <a<?= gob_nav_attrs('router.php?view=gobh_fichajes&obra=' . $id) ?> class="font-semibold text-indigo-600 hover:underline"><?= gob_money($horasFich, '') ?> h</a>
          <?php else: ?><span class="font-semibold"><?= gob_money($horasFich, '') ?> h</span><?php endif; ?>
        </p>
        <?php endif; ?>
        <?php if ($nPartes !== null): ?>
        <p class="flex justify-between"><span class="text-secondary">Partes diarios</span><span class="font-semibold"><?= $nPartes ?></span></p>
        <?php endif; ?>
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
    <p class="text-[12px] text-secondary">Planificación <?= s(gob_date_es($minD)) ?> → <?= s(gob_date_es($maxD)) ?> (<?= $span ?> días) ·
      <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rotate-45 bg-violet-500 inline-block"></span> hito</span> ·
      <span class="inline-flex items-center gap-1"><span class="w-4 h-2 rounded bg-rose-400 inline-block"></span> vencida sin completar</span></p>
    <?= gob_export_menu($self . '&action=gobo_crono_export', ['obra_id' => $id], 'Exportar cronograma') ?>
  </div>

  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden mb-4">
    <?php if (!$crono): ?>
      <p class="px-4 py-8 text-center text-[12.5px] text-secondary"><i data-lucide="gantt-chart-square" class="w-6 h-6 mx-auto mb-2 text-slate-300"></i>Sin fases en el cronograma. Añade la primera abajo.</p>
    <?php else: ?>
    <div class="overflow-x-auto"><div class="min-w-[760px]">
      <!-- Regla de meses -->
      <div class="flex border-b border-slate-200 bg-slate-50/70 text-[10.5px] font-semibold uppercase tracking-wide text-secondary">
        <div class="w-[290px] shrink-0 px-3 py-1.5 border-r border-slate-200">Fase / tarea</div>
        <div class="flex-1 relative h-7">
          <?php foreach ($meses as $mm): ?>
            <span class="absolute top-1.5 border-l border-slate-300 pl-1 whitespace-nowrap" style="left:<?= round($mm['left'], 2) ?>%"><?= s($mm['label']) ?></span>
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
      <div class="flex border-b border-slate-100 last:border-0 hover:bg-indigo-50/30 group" x-data="{edit:false}">
        <div class="w-[290px] shrink-0 px-3 py-2 border-r border-slate-100">
          <div class="flex items-start justify-between gap-1">
            <div class="min-w-0">
              <p class="text-[12.5px] font-semibold truncate <?= $vencida ? 'text-rose-700' : 'text-primary' ?>">
                <?php if ($t['es_hito']): ?><span class="inline-block w-2 h-2 rotate-45 bg-violet-500 mr-1"></span><?php endif; ?>
                <?= s($t['nombre']) ?>
                <?php if ($vencida): ?><i data-lucide="alarm-clock" class="w-3 h-3 inline text-rose-500"></i><?php endif; ?>
              </p>
              <p class="text-[10.5px] text-secondary">
                <?= s(gob_date_es($t['fecha_inicio'])) ?><?= $t['es_hito'] ? '' : ' → ' . s(gob_date_es($t['fecha_fin'])) ?>
                · <?= gob_pct($prog, 0) ?><?= $t['responsable'] ? ' · ' . s($t['responsable']) : '' ?>
                <?php if (!empty($t['dependencia_id']) && isset($cronoNombres[(int)$t['dependencia_id']])): ?>
                  <span class="text-violet-600"><i data-lucide="corner-down-right" class="w-3 h-3 inline"></i> tras <?= s($cronoNombres[(int)$t['dependencia_id']]) ?></span>
                <?php endif; ?>
              </p>
            </div>
            <div class="flex items-center gap-0.5 opacity-0 group-hover:opacity-100 transition-opacity shrink-0">
              <form hx-post="<?= s($actUrl('gobo_crono_move')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="inline"><input type="hidden" name="id" value="<?= $tid ?>"><input type="hidden" name="dias" value="-1"><button type="submit" title="Adelantar 1 día" class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="chevron-left" class="w-3 h-3"></i></button></form>
              <form hx-post="<?= s($actUrl('gobo_crono_move')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="inline"><input type="hidden" name="id" value="<?= $tid ?>"><input type="hidden" name="dias" value="1"><button type="submit" title="Retrasar 1 día" class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="chevron-right" class="w-3 h-3"></i></button></form>
              <form hx-post="<?= s($actUrl('gobo_crono_move')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="inline"><input type="hidden" name="id" value="<?= $tid ?>"><input type="hidden" name="dias" value="7"><button type="submit" title="Retrasar 1 semana" class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="chevrons-right" class="w-3 h-3"></i></button></form>
              <button type="button" @click="edit=!edit" title="Editar" class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="pencil" class="w-3 h-3"></i></button>
              <form hx-post="<?= s($actUrl('gobo_crono_delete')) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar la fase «<?= s($t['nombre']) ?>» del cronograma?" class="inline"><input type="hidden" name="id" value="<?= $tid ?>"><button type="submit" title="Eliminar" class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-3 h-3"></i></button></form>
            </div>
          </div>
          <!-- Edición inline de la fase -->
          <form x-show="edit" x-cloak hx-post="<?= s($actUrl('gobo_crono_save')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="mt-2 grid grid-cols-2 gap-1.5 text-[11.5px] bg-slate-50 rounded-lg p-2 border border-slate-200">
            <input type="hidden" name="id" value="<?= $tid ?>"><input type="hidden" name="obra_id" value="<?= $id ?>">
            <input name="nombre" value="<?= s($t['nombre']) ?>" class="col-span-2 <?= $inputCls ?> !text-[11.5px]" placeholder="Nombre">
            <input type="date" name="fecha_inicio" value="<?= s($t['fecha_inicio']) ?>" class="<?= $inputCls ?> !text-[11.5px]">
            <input type="date" name="fecha_fin" value="<?= s($t['fecha_fin']) ?>" class="<?= $inputCls ?> !text-[11.5px]">
            <input name="responsable" value="<?= s((string)$t['responsable']) ?>" placeholder="Responsable" class="<?= $inputCls ?> !text-[11.5px]">
            <input name="progreso_pct" value="<?= s((string)(float)$t['progreso_pct']) ?>" inputmode="decimal" placeholder="% progreso" class="<?= $inputCls ?> !text-[11.5px]">
            <select name="dependencia_id" class="<?= s($selectCls) ?> !text-[11.5px]">
              <option value="0">Sin dependencia</option>
              <?php foreach ($cronoNombres as $cid => $cn): if ($cid === $tid) continue; ?>
                <option value="<?= $cid ?>" <?= (int)$t['dependencia_id'] === $cid ? 'selected' : '' ?>><?= s($cn) ?></option>
              <?php endforeach; ?>
            </select>
            <label class="inline-flex items-center gap-1.5 text-secondary"><input type="checkbox" name="es_hito" value="1" <?= $t['es_hito'] ? 'checked' : '' ?> class="<?= s(gobo_view_field_cls([], '', 'choice', 'auto')) ?>"> Hito</label>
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
            <span class="absolute top-1/2 -translate-y-1/2 w-3.5 h-3.5 rotate-45 bg-violet-500 border border-violet-700 shadow-xs" style="left:calc(<?= round($left, 2) ?>% - 7px)" title="<?= s($t['nombre'] . ' · ' . gob_date_es($t['fecha_inicio'])) ?>"></span>
          <?php else: ?>
            <span class="absolute top-1/2 -translate-y-1/2 h-5 rounded-md overflow-hidden <?= $vencida ? 'bg-rose-200 ring-2 ring-rose-400' : 'bg-indigo-100' ?>"
                  style="left:<?= round($left, 2) ?>%;width:<?= round($width, 2) ?>%"
                  title="<?= s($t['nombre'] . ' · ' . gob_date_es($t['fecha_inicio']) . ' → ' . gob_date_es($t['fecha_fin']) . ' · ' . gob_pct($prog, 0)) ?>">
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
  <div class="bg-surface rounded-xl border border-slate-200 p-4">
    <p class="text-[12px] font-semibold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="plus-circle" class="w-3.5 h-3.5 text-indigo-500"></i>Añadir fase o hito</p>
    <form hx-post="<?= s($actUrl('gobo_crono_save')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-2 md:grid-cols-7 gap-2 items-end text-[12.5px]">
      <input type="hidden" name="obra_id" value="<?= $id ?>">
      <div class="col-span-2"><?= gob_label('Nombre', true) ?><input name="nombre" value="<?= s((string)($old['nombre'] ?? '')) ?>" placeholder="Ej. Albañilería" class="<?= s(ui_field_classes('text', 'sm') . (isset($errors['nombre']) ? ' gob-invalid' : '')) ?>"><?= gob_field_error($errors, 'nombre') ?></div>
      <div><?= gob_label('Inicio', true) ?><input type="date" name="fecha_inicio" value="<?= s((string)($old['fecha_inicio'] ?? '')) ?>" class="<?= s(ui_field_classes('text', 'sm') . (isset($errors['fecha_inicio']) ? ' gob-invalid' : '')) ?>"><?= gob_field_error($errors, 'fecha_inicio') ?></div>
      <div><?= gob_label('Fin', true) ?><input type="date" name="fecha_fin" value="<?= s((string)($old['fecha_fin'] ?? '')) ?>" class="<?= s(ui_field_classes('text', 'sm') . (isset($errors['fecha_fin']) ? ' gob-invalid' : '')) ?>"><?= gob_field_error($errors, 'fecha_fin') ?></div>
      <div><?= gob_label('Responsable') ?><input name="responsable" class="<?= $inputCls ?>"></div>
      <div><?= gob_label('Depende de') ?>
        <select name="dependencia_id" class="<?= s($selectCls) ?>"><option value="0">—</option>
          <?php foreach ($cronoNombres as $cid => $cn): ?><option value="<?= $cid ?>"><?= s($cn) ?></option><?php endforeach; ?>
        </select></div>
      <div class="flex items-center gap-2">
        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> inline-flex items-center gap-1.5 pb-2"><input type="checkbox" name="es_hito" value="1" class="<?= s(gobo_view_field_cls([], '', 'choice', 'auto')) ?>"> Hito</label>
        <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Añadir</button>
      </div>
    </form>
  </div>

<?php // ═══════════════ TAB TAREAS ═══════════════
elseif ($tab === 'tareas'):
    $joinTrab = $hasTrab ? ' LEFT JOIN gob_trabajadores w ON w.id = t.responsable_id' : '';
    $selTrab  = $hasTrab ? 'w.nombre AS resp' : 'NULL AS resp';
    $tareas = $pdo->prepare("SELECT t.*, $selTrab FROM gob_tareas t$joinTrab
                              WHERE t.obra_id = ? ORDER BY CASE t.estado WHEN 'completada' THEN 1 ELSE 0 END,
                                    CASE t.prioridad WHEN 'urgente' THEN 0 WHEN 'alta' THEN 1 WHEN 'media' THEN 2 ELSE 3 END, t.fecha_limite, t.id");
    $tareas->execute([$id]); $tareas = $tareas->fetchAll();
    $trabajadores = []; // [] sin el módulo RRHH (select de responsable vacío)
    if ($hasTrab) {
        try { $trabajadores = $pdo->query("SELECT id, nombre FROM gob_trabajadores WHERE estado = 'activo' ORDER BY nombre")->fetchAll(); } catch (Throwable $e) {}
    }
?>
  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden mb-4">
    <div class="overflow-x-auto"><table class="w-full text-[12.5px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= gob_th_plain('Tarea') ?><?= gob_th_plain('Responsable') ?><?= gob_th_plain('Prioridad') ?><?= gob_th_plain('Fecha límite') ?><?= gob_th_plain('Estado') ?><?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$tareas) echo gob_empty(6, 'Sin tareas en esta obra. Crea la primera abajo.', 'list-checks'); ?>
        <?php foreach ($tareas as $t):
            $venc = $t['fecha_limite'] && $t['fecha_limite'] < $hoy && $t['estado'] !== 'completada'; ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/30" x-data="{edit:false}">
          <td class="px-3 py-2">
            <p class="font-semibold <?= $t['estado'] === 'completada' ? 'line-through text-slate-400' : '' ?>"><?= s($t['titulo']) ?></p>
            <?php if ($t['descripcion']): ?><p class="text-[11px] text-secondary truncate max-w-[320px]"><?= s($t['descripcion']) ?></p><?php endif; ?>
            <?php if ($t['recursos']): ?><p class="text-[10.5px] text-slate-400"><i data-lucide="wrench" class="w-3 h-3 inline"></i> <?= s($t['recursos']) ?></p><?php endif; ?>
            <!-- Edición inline -->
            <form x-show="edit" x-cloak hx-post="<?= s($actUrl('gobo_tarea_save')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="mt-2 grid grid-cols-2 md:grid-cols-3 gap-1.5 bg-slate-50 rounded-lg p-2 border border-slate-200 max-w-xl">
              <input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><input type="hidden" name="obra_id" value="<?= $id ?>">
              <input name="titulo" value="<?= s($t['titulo']) ?>" class="col-span-2 md:col-span-3 <?= $inputCls ?> !text-[11.5px]">
              <input name="descripcion" value="<?= s((string)$t['descripcion']) ?>" placeholder="Descripción" class="col-span-2 <?= $inputCls ?> !text-[11.5px]">
              <input name="recursos" value="<?= s((string)$t['recursos']) ?>" placeholder="Recursos" class="<?= $inputCls ?> !text-[11.5px]">
              <select name="responsable_id" class="<?= s($selectCls) ?> !text-[11.5px]"><option value="0">Sin responsable</option>
                <?php foreach ($trabajadores as $w): ?><option value="<?= (int)$w['id'] ?>" <?= (int)$t['responsable_id'] === (int)$w['id'] ? 'selected' : '' ?>><?= s($w['nombre']) ?></option><?php endforeach; ?>
              </select>
              <select name="prioridad" class="<?= s($selectCls) ?> !text-[11.5px]">
                <?php foreach (gobo_prioridades() as $k => $p): ?><option value="<?= s($k) ?>" <?= $t['prioridad'] === $k ? 'selected' : '' ?>><?= s($p['label']) ?></option><?php endforeach; ?>
              </select>
              <input type="date" name="fecha_limite" value="<?= s((string)$t['fecha_limite']) ?>" class="<?= $inputCls ?> !text-[11.5px]">
              <div class="col-span-2 md:col-span-3 flex justify-end gap-1.5">
                <button type="button" @click="edit=false" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
                <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Guardar</button>
              </div>
            </form>
          </td>
          <td class="px-3 py-2 whitespace-nowrap"><?= $t['resp'] ? '<span class="inline-flex items-center gap-1.5">' . gob_avatar((string)$t['resp'], 'w-5 h-5') . s($t['resp']) . '</span>' : '<span class="text-slate-400 text-[11.5px]">Sin asignar</span>' ?></td>
          <td class="px-3 py-2"><?= gob_badge(gobo_prioridades(), $t['prioridad']) ?></td>
          <td class="px-3 py-2 whitespace-nowrap <?= $venc ? 'text-rose-600 font-semibold' : 'text-secondary' ?>"><?= s(gob_date_es($t['fecha_limite']) ?: '—') ?><?= $venc ? ' <i data-lucide="alarm-clock" class="w-3 h-3 inline"></i>' : '' ?></td>
          <td class="px-3 py-2">
            <form hx-post="<?= s($actUrl('gobo_tarea_estado')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="inline">
              <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
              <select name="estado" onchange="this.form.requestSubmit()" class="<?= s($selectAutoCls) ?>">
                <?php foreach (gobo_estados_tarea() as $k => $e): ?><option value="<?= s($k) ?>" <?= $t['estado'] === $k ? 'selected' : '' ?>><?= s($e['label']) ?></option><?php endforeach; ?>
              </select>
            </form>
          </td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
              <button type="button" @click="edit=!edit" title="Editar" class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
            <form hx-post="<?= s($actUrl('gobo_tarea_delete')) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar la tarea «<?= s($t['titulo']) ?>»?" class="inline">
              <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
              <button type="submit" title="Eliminar" class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>

  <div class="bg-surface rounded-xl border border-slate-200 p-4">
    <p class="text-[12px] font-semibold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="plus-circle" class="w-3.5 h-3.5 text-indigo-500"></i>Nueva tarea</p>
    <form hx-post="<?= s($actUrl('gobo_tarea_save')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-2 md:grid-cols-6 gap-2 items-end text-[12.5px]">
      <input type="hidden" name="obra_id" value="<?= $id ?>">
      <div class="col-span-2"><?= gob_label('Título', true) ?><input name="titulo" value="<?= s((string)($old['titulo'] ?? '')) ?>" placeholder="Ej. Replantear tabiquería planta 1" class="<?= s(ui_field_classes('text', 'sm') . (isset($errors['titulo']) ? ' gob-invalid' : '')) ?>"><?= gob_field_error($errors, 'titulo') ?></div>
      <div><?= gob_label('Responsable') ?>
        <select name="responsable_id" class="<?= s($selectCls) ?>"><option value="0">—</option>
          <?php foreach ($trabajadores as $w): ?><option value="<?= (int)$w['id'] ?>"><?= s($w['nombre']) ?></option><?php endforeach; ?>
        </select></div>
      <div><?= gob_label('Prioridad') ?>
        <select name="prioridad" class="<?= s($selectCls) ?>">
          <?php foreach (gobo_prioridades() as $k => $p): ?><option value="<?= s($k) ?>" <?= $k === 'media' ? 'selected' : '' ?>><?= s($p['label']) ?></option><?php endforeach; ?>
        </select></div>
      <div><?= gob_label('Fecha límite') ?><input type="date" name="fecha_limite" class="<?= $inputCls ?>"></div>
      <div><button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> w-full justify-center"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Crear</button></div>
      <div class="col-span-2 md:col-span-4"><?= gob_label('Descripción') ?><input name="descripcion" class="<?= $inputCls ?>"></div>
      <div class="col-span-2"><?= gob_label('Recursos') ?><input name="recursos" placeholder="Ej. andamio, hormigonera" class="<?= $inputCls ?>"></div>
    </form>
  </div>

<?php // ═══════════════ TAB SUBCONTRATAS ═══════════════
elseif ($tab === 'subcontratas'):
    $joinProv = $hasProv ? ' LEFT JOIN gob_proveedores p ON p.id = s.proveedor_id' : '';
    $selProv  = $hasProv ? 'p.nombre AS proveedor' : 'NULL AS proveedor';
    $subs = $pdo->prepare("SELECT s.*, $selProv FROM gob_subcontratas s$joinProv WHERE s.obra_id = ? ORDER BY s.id");
    $subs->execute([$id]); $subs = $subs->fetchAll();
    $proveedores = []; // [] sin el módulo Compras (alta degradada, ver form)
    if ($hasProv) {
        try { $proveedores = $pdo->query('SELECT id, nombre FROM gob_proveedores ORDER BY nombre')->fetchAll(); } catch (Throwable $e) {}
    }
    $stH = $pdo->prepare('SELECT * FROM gob_subcontrata_hitos WHERE subcontrata_id = ? ORDER BY fecha, id');
    $stars = function (?int $v): string {
        if (!$v) return '<span class="text-slate-400 text-[11px]">sin evaluar</span>';
        $h = '';
        for ($i = 1; $i <= 5; $i++) $h .= '<i data-lucide="star" class="w-3 h-3 inline ' . ($i <= $v ? 'text-amber-400 fill-amber-400' : 'text-slate-300') . '"></i>';
        return $h;
    };
?>
  <div class="space-y-4 mb-4">
    <?php if (!$subs): ?>
      <div class="bg-surface rounded-xl border border-slate-200 px-4 py-8 text-center text-[12.5px] text-secondary"><i data-lucide="users" class="w-6 h-6 mx-auto mb-2 text-slate-300"></i>Sin subcontratas en esta obra.</div>
    <?php endif; ?>
    <?php foreach ($subs as $sb): $stH->execute([(int)$sb['id']]); $hitos = $stH->fetchAll();
        $pagados = 0.0; foreach ($hitos as $h) if ($h['pagado']) $pagados += (float)$h['importe']; ?>
    <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden" x-data="{eval:false, nuevoHito:false}">
      <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 border-b border-slate-100 bg-slate-50/60">
        <div>
          <p class="text-[13px] font-bold text-primary flex items-center gap-2"><?= s($sb['proveedor'] ?: ((int)$sb['proveedor_id'] > 0 ? 'Proveedor #' . (int)$sb['proveedor_id'] : 'Subcontrata externa')) ?> <?= gob_badge(gobo_estados_subcontrata(), $sb['estado']) ?></p>
          <p class="text-[11.5px] text-secondary mt-0.5"><?= s($sb['tipo_trabajo']) ?> · contrato <?= gob_money($sb['importe']) ?> · pagado <?= gob_money($pagados) ?></p>
        </div>
        <div class="flex items-center gap-3 text-[11px]">
          <span>Puntualidad: <?= $stars($sb['puntualidad'] !== null ? (int)$sb['puntualidad'] : null) ?></span>
          <span>Calidad: <?= $stars($sb['calidad'] !== null ? (int)$sb['calidad'] : null) ?></span>
          <button type="button" @click="eval=!eval" class="px-2 py-1 rounded-lg border border-slate-300 text-[11px] font-semibold hover:bg-slate-50">Evaluar</button>
          <form hx-post="<?= s($actUrl('gobo_sub_delete')) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar la subcontrata de «<?= s($sb['proveedor'] ?: '') ?>» y sus hitos? Los costes ya imputados por hitos pagados se retirarán del libro." class="inline">
            <input type="hidden" name="id" value="<?= (int)$sb['id'] ?>">
            <button type="submit" title="Eliminar" class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          </form>
        </div>
      </div>
      <!-- Evaluación 1-5 -->
      <form x-show="eval" x-cloak hx-post="<?= s($actUrl('gobo_sub_eval')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="flex flex-wrap items-end gap-2 px-4 py-2.5 bg-amber-50/50 border-b border-amber-100 text-[12px]">
        <input type="hidden" name="id" value="<?= (int)$sb['id'] ?>">
        <div><?= gob_label('Puntualidad (1-5)') ?>
          <select name="puntualidad" class="<?= s($selectAutoCls) ?> w-24"><?php for ($i = 1; $i <= 5; $i++): ?><option value="<?= $i ?>" <?= (int)$sb['puntualidad'] === $i ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?></select></div>
        <div><?= gob_label('Calidad (1-5)') ?>
          <select name="calidad" class="<?= s($selectAutoCls) ?> w-24"><?php for ($i = 1; $i <= 5; $i++): ?><option value="<?= $i ?>" <?= (int)$sb['calidad'] === $i ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?></select></div>
        <div><?= gob_label('Estado') ?>
          <select name="estado" class="<?= s($selectAutoCls) ?> w-32"><?php foreach (gobo_estados_subcontrata() as $k => $e): ?><option value="<?= s($k) ?>" <?= $sb['estado'] === $k ? 'selected' : '' ?>><?= s($e['label']) ?></option><?php endforeach; ?></select></div>
        <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Guardar evaluación</button>
      </form>
      <!-- Hitos de pago -->
      <table class="w-full text-[12px]">
        <thead class="bg-slate-50/70 border-b border-slate-100"><tr>
          <?= gob_th_plain('Hito de pago') ?><?= gob_th_plain('Fecha') ?><?= gob_th_plain('Importe', 'right') ?><?= gob_th_plain('Pago') ?><?= gob_th_plain('', 'right') ?>
        </tr></thead>
        <tbody>
          <?php if (!$hitos): ?><tr><td colspan="5" class="px-4 py-3 text-center text-[11.5px] text-secondary">Sin hitos de pago.</td></tr><?php endif; ?>
          <?php foreach ($hitos as $h): ?>
          <tr class="border-b border-slate-100 last:border-0">
            <td class="px-3 py-1.5 font-medium"><?= s($h['concepto']) ?></td>
            <td class="px-3 py-1.5 text-secondary"><?= s(gob_date_es($h['fecha']) ?: '—') ?></td>
            <td class="px-3 py-1.5 text-right font-semibold"><?= gob_money($h['importe']) ?></td>
            <td class="px-3 py-1.5">
              <?php if ($h['pagado']): ?>
                <span class="inline-flex items-center gap-1 text-emerald-700 text-[11px] font-semibold"><i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i>Pagado <?= s(gob_date_es($h['pagado_at'])) ?></span>
                <form hx-post="<?= s($actUrl('gobo_sub_hito_save')) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Desmarcar el pago? Se retirará el coste imputado a la obra." class="inline ml-1">
                  <input type="hidden" name="op" value="pagado"><input type="hidden" name="id" value="<?= (int)$h['id'] ?>"><input type="hidden" name="pagado" value="0">
                  <button type="submit" class="text-[10.5px] text-slate-400 underline hover:text-slate-600">deshacer</button>
                </form>
              <?php else: ?>
                <form hx-post="<?= s($actUrl('gobo_sub_hito_save')) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="Marcar pagado imputará <?= s(gob_money($h['importe'])) ?> como coste de subcontratas de la obra. ¿Continuar?" class="inline">
                  <input type="hidden" name="op" value="pagado"><input type="hidden" name="id" value="<?= (int)$h['id'] ?>"><input type="hidden" name="pagado" value="1">
                  <button type="submit" class="px-2 py-0.5 rounded-lg border border-emerald-300 bg-emerald-50 text-emerald-700 text-[11px] font-semibold hover:bg-emerald-100">Marcar pagado</button>
                </form>
              <?php endif; ?>
            </td>
            <td class="px-3 py-1.5 text-right"></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <div class="px-4 py-2.5 border-t border-slate-100 bg-slate-50/40">
        <button type="button" @click="nuevoHito=!nuevoHito" class="text-[11.5px] text-indigo-600 font-semibold hover:underline"><i data-lucide="plus" class="w-3 h-3 inline"></i> Añadir hito de pago</button>
        <form x-show="nuevoHito" x-cloak hx-post="<?= s($actUrl('gobo_sub_hito_save')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-2 md:grid-cols-5 gap-2 items-end mt-2 text-[12px]">
          <input type="hidden" name="subcontrata_id" value="<?= (int)$sb['id'] ?>">
          <div class="col-span-2"><?= gob_label('Concepto', true) ?><input name="concepto" placeholder="Ej. 50% a inicio de trabajos" class="<?= $inputCls ?>"></div>
          <div><?= gob_label('Importe (€)', true) ?><input name="importe" inputmode="decimal" class="<?= $inputCls ?>"></div>
          <div><?= gob_label('Fecha prevista') ?><input type="date" name="fecha" class="<?= $inputCls ?>"></div>
          <div><button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> w-full justify-center">Añadir hito</button></div>
        </form>
      </div>
    </div>
    <?php endforeach; ?>
  </div>

  <div class="bg-surface rounded-xl border border-slate-200 p-4">
    <p class="text-[12px] font-semibold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="plus-circle" class="w-3.5 h-3.5 text-indigo-500"></i>Nueva subcontrata</p>
    <form hx-post="<?= s($actUrl('gobo_sub_save')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-2 md:grid-cols-5 gap-2 items-end text-[12.5px]">
      <input type="hidden" name="obra_id" value="<?= $id ?>">
      <?php if ($hasProv): ?>
      <div><?= gob_label('Proveedor', true) ?>
        <select name="proveedor_id" class="<?= s(ui_field_classes('select', 'sm') . (isset($errors['proveedor_id']) ? ' gob-invalid' : '')) ?>"><option value="">— Selecciona —</option>
          <?php foreach ($proveedores as $p): ?><option value="<?= (int)$p['id'] ?>" <?= (int)($old['proveedor_id'] ?? 0) === (int)$p['id'] ? 'selected' : '' ?>><?= s($p['nombre']) ?></option><?php endforeach; ?>
        </select><?= gob_field_error($errors, 'proveedor_id') ?></div>
      <?php else: ?>
      <div><?= gob_label('Proveedor') ?>
        <input type="hidden" name="proveedor_id" value="0">
        <p class="text-[11px] text-secondary pt-1.5">Sin módulo Compras: la subcontrata se registra sin proveedor ligado. Indica la empresa en el tipo de trabajo.</p></div>
      <?php endif; ?>
      <div class="col-span-2"><?= gob_label('Tipo de trabajo', true) ?><input name="tipo_trabajo" value="<?= s((string)($old['tipo_trabajo'] ?? '')) ?>" placeholder="Ej. Instalación eléctrica completa" class="<?= s(ui_field_classes('text', 'sm') . (isset($errors['tipo_trabajo']) ? ' gob-invalid' : '')) ?>"><?= gob_field_error($errors, 'tipo_trabajo') ?></div>
      <div><?= gob_label('Importe contrato (€)') ?><input name="importe" value="<?= s((string)($old['importe'] ?? '')) ?>" inputmode="decimal" class="<?= s(ui_field_classes('text', 'sm') . (isset($errors['importe']) ? ' gob-invalid' : '')) ?>"><?= gob_field_error($errors, 'importe') ?></div>
      <div><button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> w-full justify-center"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Contratar</button></div>
    </form>
  </div>

<?php // ═══════════════ TAB DOCUMENTOS ═══════════════
elseif ($tab === 'documentos'):
    $docs = $pdo->prepare('SELECT * FROM gob_documentos WHERE obra_id = ? ORDER BY nombre, version DESC, id DESC');
    $docs->execute([$id]); $docs = $docs->fetchAll();
    // Agrupar por nombre: la primera fila de cada grupo es la versión vigente
    $grupos = [];
    foreach ($docs as $d) $grupos[(string)$d['nombre']][] = $d;
?>
  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden mb-4">
    <div class="overflow-x-auto"><table class="w-full text-[12.5px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= gob_th_plain('Documento') ?><?= gob_th_plain('Tipo') ?><?= gob_th_plain('Versión') ?><?= gob_th_plain('Fichero') ?><?= gob_th_plain('Portal cliente') ?><?= gob_th_plain('Fecha') ?><?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$grupos) echo gob_empty(7, 'Sin documentos registrados en esta obra.', 'folder-open'); ?>
        <?php foreach ($grupos as $nombre => $versiones): $doc = $versiones[0]; $hist = array_slice($versiones, 1); ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/30" x-data="{hist:false}">
          <td class="px-3 py-2">
            <p class="font-semibold"><?= s($nombre) ?></p>
            <?php if ($doc['notas']): ?><p class="text-[11px] text-secondary truncate max-w-[280px]"><?= s($doc['notas']) ?></p><?php endif; ?>
            <?php if ($hist): ?>
              <button type="button" @click="hist=!hist" class="text-[10.5px] text-indigo-600 hover:underline"><i data-lucide="history" class="w-3 h-3 inline"></i> <?= count($hist) ?> versión(es) anterior(es)</button>
              <div x-show="hist" x-cloak class="mt-1.5 space-y-1 border-l-2 border-slate-200 pl-2">
                <?php foreach ($hist as $hv): ?>
                  <p class="text-[10.5px] text-secondary">v<?= (int)$hv['version'] ?> · <?= s(gob_datetime_es($hv['created_at'])) ?><?= $hv['file_name'] ? ' · ' . s($hv['file_name']) : '' ?></p>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </td>
          <td class="px-3 py-2"><?= gob_badge(gobo_tipos_documento(), $doc['tipo']) ?></td>
          <td class="px-3 py-2"><span class="<?= s(ui_badge_classes('neutral', 'soft', 'sm')) ?>">v<?= (int)$doc['version'] ?></span></td>
          <td class="px-3 py-2 text-secondary text-[11.5px]"><?= $doc['file_name'] ? '<i data-lucide="paperclip" class="w-3 h-3 inline"></i> ' . s($doc['file_name']) : '<span class="text-slate-400">solo registro</span>' ?></td>
          <td class="px-3 py-2"><?= $doc['visible_cliente'] ? '<span class="text-emerald-600 text-[11px] font-semibold"><i data-lucide="eye" class="w-3 h-3 inline"></i> Visible</span>' : '<span class="text-slate-400 text-[11px]">Oculto</span>' ?></td>
          <td class="px-3 py-2 whitespace-nowrap text-secondary"><?= s(gob_date_es($doc['created_at'])) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap" x-data="{nueva:false}">
            <button type="button" @click="nueva=!nueva" title="Subir nueva versión" class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="file-up" class="w-3.5 h-3.5"></i></button>
            <form hx-post="<?= s($actUrl('gobo_doc_delete')) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar la versión v<?= (int)$doc['version'] ?> de «<?= s($nombre) ?>»?" class="inline">
              <input type="hidden" name="id" value="<?= (int)$doc['id'] ?>">
            <button type="submit" title="Eliminar versión vigente" class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
            </form>
            <form x-show="nueva" x-cloak hx-post="<?= s($actUrl('gobo_doc_save')) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-encoding="multipart/form-data" class="mt-2 flex items-center gap-1.5 justify-end text-[11.5px]">
              <input type="hidden" name="obra_id" value="<?= $id ?>"><input type="hidden" name="version_de" value="<?= (int)$doc['id'] ?>">
              <input type="file" name="fichero" class="<?= s(gobo_view_field_cls([], '', 'file', 'auto')) ?> max-w-[160px]">
              <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Subir v<?= (int)$doc['version'] + 1 ?></button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>

  <div class="bg-surface rounded-xl border border-slate-200 p-4">
    <p class="text-[12px] font-semibold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="upload" class="w-3.5 h-3.5 text-indigo-500"></i>Registrar documento</p>
    <form hx-post="<?= s($actUrl('gobo_doc_save')) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-encoding="multipart/form-data" class="grid grid-cols-2 md:grid-cols-6 gap-2 items-end text-[12.5px]">
      <input type="hidden" name="obra_id" value="<?= $id ?>">
      <div class="col-span-2"><?= gob_label('Nombre', true) ?><input name="nombre" value="<?= s((string)($old['nombre'] ?? '')) ?>" placeholder="Ej. Licencia de obra mayor" class="<?= s(ui_field_classes('text', 'sm') . (isset($errors['nombre']) ? ' gob-invalid' : '')) ?>"><?= gob_field_error($errors, 'nombre') ?></div>
      <div><?= gob_label('Tipo') ?>
        <select name="tipo" class="<?= s($selectCls) ?>">
          <?php foreach (gobo_tipos_documento() as $k => $t): ?><option value="<?= s($k) ?>"><?= s($t['label']) ?></option><?php endforeach; ?>
        </select></div>
      <div><?= gob_label('Fichero (opcional)') ?><input type="file" name="fichero" class="<?= s(gobo_view_field_cls([], '', 'file')) ?>"></div>
      <div class="flex items-center pb-2"><label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> inline-flex items-center gap-1.5"><input type="checkbox" name="visible_cliente" value="1" class="<?= s(gobo_view_field_cls([], '', 'choice', 'auto')) ?>"> Visible en portal</label></div>
      <div><button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> w-full justify-center"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Registrar</button></div>
      <div class="col-span-2 md:col-span-6"><?= gob_label('Notas') ?><input name="notas" class="<?= $inputCls ?>"></div>
    </form>
    <p class="text-[10.5px] text-slate-400 mt-2">Los ficheros se guardan en el almacenamiento del módulo. Subir un fichero a un documento existente crea una nueva versión (v+1) conservando el historial.</p>
  </div>

<?php // ═══════════════ TAB INCIDENCIAS ═══════════════
elseif ($tab === 'incidencias'):
    $incs = $pdo->prepare("SELECT i.*, u.name AS resp FROM gob_incidencias i LEFT JOIN users u ON u.id = i.responsable_id
                            WHERE i.obra_id = ? AND i.ambito = 'obra'
                            ORDER BY CASE i.estado WHEN 'abierta' THEN 0 WHEN 'en_curso' THEN 1 WHEN 'resuelta' THEN 2 ELSE 3 END, i.id DESC");
    $incs->execute([$id]); $incs = $incs->fetchAll();
    $stAcc = $pdo->prepare('SELECT a.*, u.name AS quien FROM gob_incidencia_acciones a LEFT JOIN users u ON u.id = a.user_id WHERE a.incidencia_id = ? ORDER BY a.id');
    $usuarios = gob_users_options();
?>
  <div class="space-y-3 mb-4">
    <?php if (!$incs): ?>
      <div class="bg-surface rounded-xl border border-slate-200 px-4 py-8 text-center text-[12.5px] text-secondary"><i data-lucide="shield-check" class="w-6 h-6 mx-auto mb-2 text-slate-300"></i>Sin incidencias de ejecución en esta obra.</div>
    <?php endif; ?>
    <?php foreach ($incs as $in):
        $evid = json_decode((string)$in['evidencias'], true); $evid = is_array($evid) ? $evid : [];
        $vencIn = $in['fecha_limite'] && $in['fecha_limite'] < $hoy && in_array($in['estado'], ['abierta', 'en_curso'], true); ?>
    <div class="bg-surface rounded-xl border <?= $vencIn ? 'border-rose-300' : 'border-slate-200' ?> overflow-hidden" x-data="{det:false}">
      <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5">
        <div class="min-w-0">
          <p class="text-[12.5px] font-bold text-primary flex flex-wrap items-center gap-2">
            <span class="font-mono text-[11px] text-slate-400"><?= s($in['numero']) ?></span>
            <?= s($in['titulo']) ?>
            <?= gob_badge(gobo_tipos_incidencia(), $in['tipo']) ?>
            <?= gob_badge(gobo_estados_incidencia(), $in['estado']) ?>
          </p>
          <p class="text-[11px] text-secondary mt-0.5">
            <?= $in['resp'] ? 'Responsable: ' . s($in['resp']) : 'Sin responsable' ?>
            <?= $in['fecha_limite'] ? ' · límite ' . s(gob_date_es($in['fecha_limite'])) . ($vencIn ? ' <span class="text-rose-600 font-semibold">(vencida)</span>' : '') : '' ?>
            <?= $in['geolocalizacion'] ? ' · <i data-lucide="map-pin" class="w-3 h-3 inline"></i> ' . s($in['geolocalizacion']) : '' ?>
            <?= $in['fecha_resolucion'] ? ' · resuelta ' . s(gob_date_es($in['fecha_resolucion'])) : '' ?>
          </p>
        </div>
        <div class="flex items-center gap-1.5">
          <form hx-post="<?= s($actUrl('gobo_inc_estado')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="inline">
            <input type="hidden" name="id" value="<?= (int)$in['id'] ?>">
            <select name="estado" onchange="this.form.requestSubmit()" class="<?= s($selectAutoCls) ?>">
              <?php foreach (gobo_estados_incidencia() as $k => $e): ?><option value="<?= s($k) ?>" <?= $in['estado'] === $k ? 'selected' : '' ?>><?= s($e['label']) ?></option><?php endforeach; ?>
            </select>
          </form>
          <button type="button" @click="det=!det" class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>" title="Detalle e historial"><i data-lucide="chevron-down" class="w-3.5 h-3.5"></i></button>
          <form hx-post="<?= s($actUrl('gobo_inc_delete')) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar la incidencia <?= s($in['numero']) ?> y su historial?" class="inline">
            <input type="hidden" name="id" value="<?= (int)$in['id'] ?>">
            <button type="submit" title="Eliminar" class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          </form>
        </div>
      </div>
      <div x-show="det" x-cloak class="border-t border-slate-100 px-4 py-3 bg-slate-50/40 grid grid-cols-1 md:grid-cols-2 gap-4">
        <div class="text-[12px]">
          <?php if ($in['descripcion']): ?><p class="text-secondary mb-2"><?= nl2br(s($in['descripcion'])) ?></p><?php endif; ?>
          <p class="text-[10.5px] font-semibold uppercase tracking-wide text-slate-400 mb-1">Evidencias (<?= count($evid) ?>)</p>
          <?php if (!$evid): ?><p class="text-[11px] text-slate-400">Sin evidencias adjuntas.</p><?php else: ?>
            <div class="flex flex-wrap gap-1.5">
              <?php foreach ($evid as $ev): ?><span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-white border border-slate-200 text-[10.5px]"><i data-lucide="image" class="w-3 h-3 text-indigo-400"></i><?= s((string)$ev) ?></span><?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
        <div>
          <p class="text-[10.5px] font-semibold uppercase tracking-wide text-slate-400 mb-1.5">Historial de acciones</p>
          <?php $stAcc->execute([(int)$in['id']]); $accs = $stAcc->fetchAll(); ?>
          <?php if (!$accs): ?><p class="text-[11px] text-slate-400">Sin acciones registradas.</p><?php else: ?>
          <div class="space-y-1.5 border-l-2 border-indigo-100 pl-3">
            <?php foreach ($accs as $ac): ?>
              <p class="text-[11px]"><span class="text-secondary"><?= s(gob_datetime_es($ac['created_at'])) ?></span> · <?= s($ac['accion']) ?> <span class="text-slate-400">(<?= s($ac['quien'] ?: 'Sistema') ?>)</span></p>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>

  <div class="bg-surface rounded-xl border border-slate-200 p-4">
    <p class="text-[12px] font-semibold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="plus-circle" class="w-3.5 h-3.5 text-indigo-500"></i>Registrar incidencia de obra</p>
    <form hx-post="<?= s($actUrl('gobo_inc_save')) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-encoding="multipart/form-data" class="grid grid-cols-2 md:grid-cols-6 gap-2 items-end text-[12.5px]">
      <input type="hidden" name="obra_id" value="<?= $id ?>">
      <div class="col-span-2"><?= gob_label('Título', true) ?><input name="titulo" value="<?= s((string)($old['titulo'] ?? '')) ?>" placeholder="Ej. Fisura en tabique de salón" class="<?= s(ui_field_classes('text', 'sm') . (isset($errors['titulo']) ? ' gob-invalid' : '')) ?>"><?= gob_field_error($errors, 'titulo') ?></div>
      <div><?= gob_label('Tipo') ?>
        <select name="tipo" class="<?= s($selectCls) ?>">
          <?php foreach (gobo_tipos_incidencia() as $k => $t): ?><option value="<?= s($k) ?>"><?= s($t['label']) ?></option><?php endforeach; ?>
        </select></div>
      <div><?= gob_label('Responsable') ?>
        <select name="responsable_id" class="<?= s($selectCls) ?>"><option value="0">—</option>
          <?php foreach ($usuarios as $uid => $un): ?><option value="<?= (int)$uid ?>"><?= s($un) ?></option><?php endforeach; ?>
        </select></div>
      <div><?= gob_label('Fecha límite') ?><input type="date" name="fecha_limite" class="<?= $inputCls ?>"></div>
      <div><button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> w-full justify-center"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Registrar</button></div>
      <div class="col-span-2 md:col-span-3"><?= gob_label('Descripción') ?><input name="descripcion" class="<?= $inputCls ?>"></div>
      <div><?= gob_label('Geolocalización') ?><input name="geolocalizacion" placeholder="Planta 1, baño ppal." class="<?= $inputCls ?>"></div>
      <div class="col-span-2"><?= gob_label('Evidencias (fotos/ficheros)') ?><input type="file" name="evidencias[]" multiple class="<?= s(gobo_view_field_cls([], '', 'file')) ?>"></div>
    </form>
  </div>

<?php // ═══════════════ TAB COSTES ═══════════════
elseif ($tab === 'costes'):
    // Planificado por categoría: partidas del presupuesto origen + contratos de subcontrata
    $plan = ['materiales' => 0.0, 'mano_obra' => 0.0, 'subcontratas' => 0.0, 'otros' => 0.0];
    if ($presu && gob_table_exists($pdo, 'gob_presupuesto_partidas')) {
        try {
            $stP = $pdo->prepare('SELECT COALESCE(SUM(cantidad*precio_material),0) m, COALESCE(SUM(cantidad*precio_mano_obra),0) mo, COALESCE(SUM(cantidad*precio_indirecto),0) ind FROM gob_presupuesto_partidas WHERE presupuesto_id = ?');
            $stP->execute([(int)$presu['id']]); $pp = $stP->fetch();
            $plan['materiales'] = round((float)$pp['m'], 2);
            $plan['mano_obra']  = round((float)$pp['mo'], 2);
            $plan['otros']      = round((float)$pp['ind'], 2);
        } catch (Throwable $e) { /* sin partidas: planificado 0, no se inventa */ }
    }
    $stS = $pdo->prepare("SELECT COALESCE(SUM(importe),0) FROM gob_subcontratas WHERE obra_id = ? AND estado != 'cancelada'");
    $stS->execute([$id]); $plan['subcontratas'] = round((float)$stS->fetchColumn(), 2);

    $cats = gob_categorias_coste();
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
    $libro = $pdo->prepare('SELECT * FROM gob_costes WHERE obra_id = ? ORDER BY fecha DESC, id DESC LIMIT 200');
    $libro->execute([$id]); $libro = $libro->fetchAll();
    $planTotal = array_sum($plan);
?>
  <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-4">
    <div class="bg-surface rounded-xl border border-slate-200 p-4">
      <p class="text-[12px] font-semibold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="bar-chart-3" class="w-3.5 h-3.5 text-indigo-500"></i>Planificado vs real por categoría</p>
      <div data-crm-chart="echarts" data-chart-config="<?= s(json_encode($chartCfg)) ?>" style="min-height:260px"></div>
      <?php if (!$presu): ?><p class="text-[10.5px] text-amber-600 mt-1"><i data-lucide="info" class="w-3 h-3 inline"></i> <?= $hasPre ? 'Obra sin presupuesto de origen' : 'Sin módulo Presupuestos' ?>: el planificado de materiales/mano de obra es 0 (sin dato real, no se inventa).</p><?php endif; ?>
    </div>
    <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
      <div class="px-4 py-2.5 border-b border-slate-100 bg-slate-50/60"><p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="scale" class="w-3.5 h-3.5 text-indigo-500"></i>Comparativa por categoría</p></div>
      <table class="w-full text-[12.5px]">
        <thead class="bg-slate-50 border-b border-slate-200"><tr><?= gob_th_plain('Categoría') ?><?= gob_th_plain('Planificado', 'right') ?><?= gob_th_plain('Real', 'right') ?><?= gob_th_plain('Diferencia', 'right') ?></tr></thead>
        <tbody>
          <?php foreach ($cats as $k => $c): $r = $real['por_categoria'][$k] ?? 0.0; $d = $r - $plan[$k]; ?>
          <tr class="border-b border-slate-100">
            <td class="px-3 py-2"><?= gob_badge($cats, $k) ?></td>
            <td class="px-3 py-2 text-right text-secondary"><?= gob_money($plan[$k]) ?></td>
            <td class="px-3 py-2 text-right font-semibold"><?= gob_money($r) ?></td>
            <td class="px-3 py-2 text-right font-semibold <?= $d > 0 ? 'text-rose-600' : 'text-emerald-600' ?>"><?= ($d >= 0 ? '+' : '') . gob_money($d) ?></td>
          </tr>
          <?php endforeach; ?>
          <tr class="bg-indigo-50/50 font-bold">
            <td class="px-3 py-2">Total</td>
            <td class="px-3 py-2 text-right"><?= gob_money($planTotal) ?></td>
            <td class="px-3 py-2 text-right"><?= gob_money($real['total']) ?></td>
            <?php $dt = $real['total'] - $planTotal; ?>
            <td class="px-3 py-2 text-right <?= $dt > 0 ? 'text-rose-600' : 'text-emerald-600' ?>"><?= ($dt >= 0 ? '+' : '') . gob_money($dt) ?></td>
          </tr>
        </tbody>
      </table>
      <p class="px-4 py-2 text-[10.5px] text-secondary border-t border-slate-100">Baseline contratado (PEC): <strong><?= gob_money($desv['baseline']) ?></strong> · desviación real vs contratado: <strong class="<?= $desv['pct'] > 0 ? 'text-rose-600' : 'text-emerald-600' ?>"><?= ($desv['pct'] >= 0 ? '+' : '') . gob_pct($desv['pct']) ?></strong></p>
    </div>
  </div>

  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="px-4 py-2.5 border-b border-slate-100 bg-slate-50/60 flex items-center justify-between">
      <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="book-open" class="w-3.5 h-3.5 text-indigo-500"></i>Libro de costes (gob_costes · últimos 200 apuntes)</p>
      <p class="text-[10.5px] text-secondary">Los apuntes automáticos se corrigen en su módulo de origen; aquí se añaden costes manuales.</p>
    </div>
    <form hx-post="<?= s($actUrl('gobo_coste_save') . '&tab=costes') ?>" hx-target="#main-content" hx-swap="innerHTML"
          class="px-4 py-3 border-b border-slate-100 bg-indigo-50/30" id="gobo-coste-form">
      <input type="hidden" name="obra_id" value="<?= $id ?>">
      <input type="hidden" name="id" id="gobo-coste-id" value="0">
      <div class="grid grid-cols-2 sm:grid-cols-5 gap-2 items-end">
        <div class="sm:col-span-2"><?= gob_label('Concepto', true) ?><input name="concepto" id="gobo-coste-concepto" placeholder="Ej. Tasa de licencia, alquiler de grúa…" class="<?= $inputCls ?>"></div>
        <div><?= gob_label('Categoría') ?><select name="categoria" id="gobo-coste-cat" class="<?= s($selectCls) ?>">
          <?php foreach ($cats as $ck => $cv): ?><option value="<?= s($ck) ?>"><?= s($cv['label']) ?></option><?php endforeach; ?></select></div>
        <div><?= gob_label('Importe (€)', true) ?><input name="importe" id="gobo-coste-importe" inputmode="decimal" placeholder="0,00" class="<?= $inputCls ?>"></div>
        <div class="flex items-end gap-2"><div class="flex-1"><?= gob_label('Fecha') ?><input type="date" name="fecha" id="gobo-coste-fecha" value="<?= s(date('Y-m-d')) ?>" class="<?= $inputCls ?>"></div>
          <button type="submit" class="px-3 py-1.5 rounded-lg bg-indigo-600 text-white text-[12px] font-semibold hover:bg-indigo-700 whitespace-nowrap" id="gobo-coste-btn">+ Añadir coste</button></div>
      </div>
    </form>
    <div class="overflow-x-auto"><table class="w-full text-[12.5px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= gob_th_plain('Fecha') ?><?= gob_th_plain('Categoría') ?><?= gob_th_plain('Origen') ?><?= gob_th_plain('Concepto') ?><?= gob_th_plain('Importe', 'right') ?><?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$libro) echo gob_empty(6, 'Aún no hay costes imputados a esta obra.', 'book-open'); ?>
        <?php foreach ($libro as $l): ?>
        <tr class="border-b border-slate-100">
          <td class="px-3 py-1.5 whitespace-nowrap text-secondary"><?= s(gob_date_es($l['fecha'])) ?></td>
          <td class="px-3 py-1.5"><?= gob_badge($cats, $l['categoria']) ?></td>
          <td class="px-3 py-1.5"><?= gob_badge(gob_origenes_coste(), $l['origen']) ?></td>
          <td class="px-3 py-1.5"><?= s($l['concepto']) ?></td>
          <td class="px-3 py-1.5 text-right font-semibold"><?= gob_money($l['importe']) ?></td>
          <td class="px-3 py-1.5 text-right whitespace-nowrap">
            <?php if ((string)$l['origen'] === 'manual'): ?>
              <button type="button" class="text-indigo-600 hover:underline text-[11.5px]"
                onclick="goboCosteEdit(<?= (int)$l['id'] ?>,'<?= s(addslashes($l['concepto'])) ?>','<?= s($l['categoria']) ?>','<?= s((string)$l['importe']) ?>','<?= s(substr((string)$l['fecha'],0,10)) ?>')">Editar</button>
              <button type="button" class="ml-2 text-red-600 hover:underline text-[11.5px]"
                onclick="gobConfirm('¿Eliminar este apunte manual de <?= s(gob_money($l['importe'])) ?>?', () => gobPost('<?= s($actUrl('gobo_coste_delete') . '&tab=costes') ?>', {id: <?= (int)$l['id'] ?>}))">Borrar</button>
            <?php else: ?><span class="text-[10.5px] text-slate-400" title="Se corrige en su módulo de origen">auto</span><?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <script data-fragment-script>
      window.goboCosteEdit = function (id, concepto, cat, importe, fecha) {
        document.getElementById('gobo-coste-id').value = id;
        document.getElementById('gobo-coste-concepto').value = concepto;
        document.getElementById('gobo-coste-cat').value = cat;
        document.getElementById('gobo-coste-importe').value = importe;
        document.getElementById('gobo-coste-fecha').value = fecha;
        document.getElementById('gobo-coste-btn').textContent = 'Guardar apunte #' + id;
        document.getElementById('gobo-coste-form').scrollIntoView({behavior: 'smooth', block: 'center'});
      };
    </script>
  </div>
<?php endif;
} catch (Throwable $e) {
    error_log('[gob_obras proyecto_detalle · tab=' . $tab . '] ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
    ?>
  <div class="bg-surface rounded-xl border border-rose-200 p-6 text-center text-[12.5px] text-secondary">
    <i data-lucide="triangle-alert" class="w-6 h-6 mx-auto mb-2 text-rose-400"></i>
    No se ha podido cargar esta pestaña. Prueba con otra o recarga la página.
  </div>
<?php } ?>

  <!-- Modal Generar certificación (solo con el módulo Control financiero) -->
  <?php if (gob_module_active('gob_finanzas')): ?>
  <div x-show="modalCert" x-cloak class="fixed inset-0 z-[400] bg-slate-900/50 flex items-center justify-center p-4" @click.self="modalCert=false">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-md w-full p-5">
      <p class="text-[14px] font-bold text-primary mb-1 flex items-center gap-2"><i data-lucide="file-badge" class="w-4 h-4 text-indigo-600"></i>Generar certificación de obra</p>
      <p class="text-[11.5px] text-secondary mb-3">Prellenada con el progreso actual (<?= gob_pct($progreso, 1) ?>) sobre el importe contratado (<?= gob_money($obra['importe_contratado']) ?>).</p>
      <form hx-post="<?= s($actUrl('gobo_obra_certificar')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="space-y-3 text-[12.5px]">
        <input type="hidden" name="obra_id" value="<?= $id ?>">
        <div><?= gob_label('Fase / hito certificado', true) ?><input name="fase" value="Avance de obra al <?= s(gob_pct($progreso, 1)) ?>" class="<?= $inputCls ?>"></div>
        <div class="grid grid-cols-3 gap-2">
          <div><?= gob_label('% completado') ?><input name="pct_completado" value="<?= s(number_format($progreso, 2, ',', '')) ?>" inputmode="decimal" class="<?= $inputCls ?>"></div>
          <div><?= gob_label('Importe (€)') ?><input name="importe" value="<?= s(number_format(round((float)$obra['importe_contratado'] * $progreso / 100, 2), 2, ',', '')) ?>" inputmode="decimal" class="<?= $inputCls ?>"></div>
          <div><?= gob_label('Fecha') ?><input type="date" name="fecha" value="<?= s($hoy) ?>" class="<?= $inputCls ?>"></div>
        </div>
        <div><?= gob_label('Evidencias / observaciones') ?><input name="evidencias" placeholder="Ej. acta de visita, reportaje fotográfico" class="<?= $inputCls ?>"></div>
        <div class="flex justify-end gap-2 pt-1">
          <button type="button" @click="modalCert=false" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Emitir certificación</button>
        </div>
      </form>
    </div>
  </div>
  <?php endif; ?>

  <!-- Modal Cerrar obra -->
  <div x-show="modalCerrar" x-cloak class="fixed inset-0 z-[400] bg-slate-900/50 flex items-center justify-center p-4" @click.self="modalCerrar=false">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-md w-full p-5">
      <p class="text-[14px] font-bold text-primary mb-1 flex items-center gap-2"><i data-lucide="flag" class="w-4 h-4 text-emerald-600"></i>Cerrar obra</p>
      <p class="text-[11.5px] text-secondary mb-3">Marca la obra como terminada o entregada y fija la fecha de fin real. Las garantías de postventa se activan desde el módulo de Postventa al entregar.</p>
      <form hx-post="<?= s($actUrl('gobo_obra_cerrar')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="space-y-3 text-[12.5px]">
        <input type="hidden" name="id" value="<?= $id ?>">
        <div class="grid grid-cols-2 gap-2">
          <div><?= gob_label('Estado final', true) ?>
            <select name="estado" class="<?= s($selectCls) ?>">
              <option value="terminada">Terminada</option>
              <option value="entregada">Entregada al cliente</option>
            </select></div>
          <div><?= gob_label('Fecha fin real', true) ?><input type="date" name="fecha_fin_real" value="<?= s($hoy) ?>" class="<?= $inputCls ?>"></div>
        </div>
        <?php if ($progreso < 100): ?>
        <p class="text-[11px] text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-2.5 py-1.5"><i data-lucide="triangle-alert" class="w-3 h-3 inline"></i> El cronograma marca <?= gob_pct($progreso, 1) ?> de progreso: revisa que no queden fases pendientes.</p>
        <?php endif; ?>
        <div class="flex justify-end gap-2 pt-1">
          <button type="button" @click="modalCerrar=false" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Cerrar obra</button>
        </div>
      </form>
    </div>
  </div>
</div>
<?php
$goboGuideDetalle = [
    ['sel' => null, 'title' => 'Ficha de la obra', 'text' => 'Esta ficha centraliza toda la ejecución de la obra: estado y progreso en la cabecera, y siete pestañas con cronograma, tareas, subcontratas, documentos, incidencias y el libro de coste real.'],
    ['sel' => '#gobo-guide-editar', 'title' => 'Editar', 'text' => 'Modifica los datos generales de la obra: cliente, tipo, fechas, jefe de obra, importe contratado y umbral de desviación.'],
];
if (gob_module_active('gob_finanzas')) {
    $goboGuideDetalle[] = ['sel' => '#gobo-guide-certificar', 'title' => 'Generar certificación', 'text' => 'Emite una certificación de obra prellenada con el progreso actual y el importe proporcional sobre lo contratado. Requiere el módulo de Control financiero.'];
}
if (!$cerrada) {
    $goboGuideDetalle[] = ['sel' => '#gobo-guide-cerrarobra', 'title' => 'Cerrar obra', 'text' => 'Marca la obra como terminada o entregada y fija la fecha de fin real. Si el cronograma marca menos del 100% de progreso, verás un aviso para revisar fases pendientes antes de cerrar.'];
}
$goboGuideDetalle = array_merge($goboGuideDetalle, [
    ['sel' => '#gobo-guide-card-estado', 'title' => 'Estado de la obra', 'text' => 'Cambia el estado (planificación, ejecución, parada, terminada, entregada…) directamente desde aquí, sin pasar por el formulario de edición.'],
    ['sel' => '#gobo-guide-card-progreso', 'title' => 'Progreso', 'text' => 'Se calcula automáticamente desde el cronograma (media del avance de las tareas ponderada por su duración en días). Si aún no hay cronograma se usa la última certificación emitida y, en su defecto, el valor guardado manualmente.'],
    ['sel' => '#gobo-guide-card-coste', 'title' => 'Coste real vs contratado', 'text' => 'Compara el coste real acumulado en el libro de costes contra el importe contratado (el «baseline»). El indicador de color avisa si la desviación está en presupuesto, en riesgo o desviada, según el umbral configurado en la obra.'],
    ['sel' => 'a[href*="tab=resumen"]', 'title' => 'Pestaña Resumen', 'text' => 'Vista general: datos de la obra y su ubicación en el mapa, el presupuesto de origen con sus capítulos e importes, las certificaciones emitidas (con Control financiero) y los pedidos de compra (con Compras).'],
    ['sel' => 'a[href*="tab=cronograma"]', 'title' => 'Pestaña Cronograma', 'text' => 'Diagrama de Gantt por fechas: un rombo morado marca un «hito» (fecha puntual, sin duración) y una barra roja indica una fase vencida con menos del 100% de progreso. Las flechas ◀ ▶ adelantan o retrasan una fase 1 día (⏩ 1 semana) sin abrir ningún formulario. «Depende de» encadena una fase a otra: si mueves la fase de la que depende, revisa la siguiente a mano.'],
    ['sel' => 'a[href*="tab=tareas"]', 'title' => 'Pestaña Tareas', 'text' => 'Tareas de ejecución con prioridad (urgente/alta/media/baja), responsable y fecha límite. El estado se cambia directamente desde el desplegable de cada fila; las vencidas se marcan con un reloj en rojo.'],
    ['sel' => 'a[href*="tab=subcontratas"]', 'title' => 'Pestaña Subcontratas', 'text' => 'Cada contrato con un proveedor tiene sus propios «hitos de pago». Al marcar un hito como pagado, su importe se imputa automáticamente como coste real de la obra (y se retira si lo deshaces). «Evaluar» puntúa puntualidad y calidad de 1 a 5 estrellas.'],
    ['sel' => 'a[href*="tab=documentos"]', 'title' => 'Pestaña Documentos', 'text' => 'Registra documentación de la obra (licencias, planos, actas…) con o sin fichero adjunto. Subir un fichero a un documento existente crea una nueva versión (v2, v3…) conservando el historial. «Visible en portal» lo muestra también al cliente en su portal.'],
    ['sel' => 'a[href*="tab=incidencias"]', 'title' => 'Pestaña Incidencias', 'text' => 'Problemas detectados en la ejecución, con tipo, responsable, fecha límite y evidencias adjuntas. El desplegable de la fila cambia el estado y la flecha despliega el historial de acciones. Estas incidencias alimentan también el informe de «Lecciones aprendidas» del listado de obras.'],
    ['sel' => 'a[href*="tab=costes"]', 'title' => 'Pestaña Costes', 'text' => 'Compara el coste PLANIFICADO (partidas del presupuesto + contratos de subcontrata) contra el REAL acumulado, por categoría. Debajo, el libro mayor: los apuntes automáticos vienen de otros módulos y solo se corrigen en su origen; aquí puedes añadir o editar apuntes manuales.'],
]);
?>
<script data-fragment-script="gobo-guide-steps-detalle">
window.goboGuideSteps = window.goboGuideSteps || {};
window.goboGuideSteps.detalle = <?= json_encode($goboGuideDetalle, JSON_UNESCAPED_UNICODE) ?>;
</script>
<?= gobo_guide_engine_js() ?>
<?= gob_shared_js() ?>
