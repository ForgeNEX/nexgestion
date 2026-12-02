<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · Bandeja «Scrapeados» (capt_scrapeados) · v1.5.2.
 *
 * Reparto de lo que entra por el importador del scrapper SIN «Agente Asignado»
 * resoluble: esas captaciones nacen sin dueño (comercial_id NULL,
 * asignacion_pendiente = 1) y esperan aquí hasta que alguien las asigna.
 *
 * Lista en modo tabla con lo que pidió el usuario: NOMBRE del propietario
 * (enlace a la ficha completa con toda la información importada), TELÉFONO,
 * COCHE (marca modelo · año · km) y FECHA DE ENTRADA, más portal, precio pedido
 * y provincia/población. Cada fila que tenga el teléfono ya registrado en el
 * sistema (otra captación viva, liberada o archivada, o un cliente del CRM)
 * luce un chip ROJO «Ya registrado» que despliega el detalle (quién la
 * gestiona, desde cuándo, estado, vehículo, plataforma y último contacto) con
 * la acción scrapeados_dup.
 *
 * Asignación: casillas por fila + «seleccionar todo» + selector de comercial y
 * botón Asignar (acción scrapeados_asignar), y asignación individual por fila.
 * Al asignar, la captación entra directa en el pipeline del comercial.
 *
 * Patrón de listado del módulo: formulario de filtros FUERA de la región
 * recargable (#cv-scrap-region), recarga por ?partial=table, orden por columna,
 * cv_pagination y cv_empty.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
cv_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';
$pdo     = $GLOBALS['pdo'];

$urlFn = fn(array $over = [], array $remove = []) => cv_qs(['partial' => 'table'] + $over, $remove);

// ── Base: pendientes de asignar y vivas ──────────────────────────────────────
$base = 'c.deleted_at IS NULL AND c.archivado_en IS NULL AND c.asignacion_pendiente = 1';

// ── Quiénes tienen aviso de «teléfono ya registrado» ─────────────────────────
// Motor único del módulo (cv_dup_tel_marcar, includes/dominio.php): misma regla
// que cv_telefono_registrado —otra captación viva, liberada, archivada o en la
// bandeja, o un cliente del CRM— resuelta en bloque para todo el listado. Es la
// misma función que marca el aviso en el panel, el tablero, el archivo y la ficha.
$pend = [];
try {
    $pend = $pdo->query('SELECT id, prop_tel1_norm, prop_tel2_norm FROM cv_captaciones c
                          WHERE ' . $base . ' ORDER BY id DESC LIMIT 5000')->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) { $pend = []; }
$avisoIds = array_map('intval', array_keys(cv_dup_tel_marcar($pend)));
$totalPend = 0;
try {
    $st = $pdo->query('SELECT COUNT(*) FROM cv_captaciones c WHERE ' . $base);
    $totalPend = (int)$st->fetchColumn();
} catch (Throwable $e) { $totalPend = 0; }

// ── Filtros → WHERE + chips ──────────────────────────────────────────────────
$where = $base; $params = []; $chips = [];

$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (c.prop_nombre LIKE ? OR c.prop_tel1 LIKE ? OR c.prop_tel2 LIKE ?
                     OR c.matricula LIKE ? OR c.marca LIKE ? OR c.modelo LIKE ?)';
    $like = "%$q%";
    array_push($params, $like, $like, $like, $like, $like, $like);
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$plat = trim((string)($_GET['plat'] ?? ''));
if ($plat !== '') {
    $where .= ' AND c.plataforma = ?'; $params[] = $plat;
    $chips[] = ['k' => 'plat', 'label' => 'Portal: ' . cv_opt_label('plataforma', $plat)];
}
$prov = trim((string)($_GET['prov'] ?? ''));
if ($prov !== '') {
    $where .= ' AND c.provincia = ?'; $params[] = $prov;
    $chips[] = ['k' => 'prov', 'label' => 'Provincia: ' . $prov];
}
$da = trim((string)($_GET['da'] ?? ''));
if ($da !== '') {
    $where .= ' AND c.created_at >= ?'; $params[] = $da . ' 00:00:00';
    $chips[] = ['k' => 'da', 'label' => 'Entrada desde ' . cv_date_es($da)];
}
$dh = trim((string)($_GET['dh'] ?? ''));
if ($dh !== '') {
    $where .= ' AND c.created_at <= ?'; $params[] = $dh . ' 23:59:59';
    $chips[] = ['k' => 'dh', 'label' => 'Entrada hasta ' . cv_date_es($dh)];
}
$soloDup = (string)($_GET['dup'] ?? '') === '1';
if ($soloDup) {
    if ($avisoIds) {
        $where .= ' AND c.id IN (' . implode(',', $avisoIds) . ')';
    } else {
        $where .= ' AND 1 = 0';                       // ninguna tiene aviso
    }
    $chips[] = ['k' => 'dup', 'label' => 'Solo con aviso de duplicado'];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = cv_sort(
    ['nombre', 'telefono', 'coche', 'entrada', 'portal', 'pedido', 'provincia'], 'entrada', 'desc');
$sortMap = [
    'nombre'    => 'c.prop_nombre', 'telefono' => 'c.prop_tel1', 'coche' => 'c.marca',
    'entrada'   => 'c.created_at',  'portal'   => 'c.plataforma', 'pedido' => 'c.precio_pedido',
    'provincia' => 'c.provincia',
];
$orderBy = $sortMap[$sortCol] . ' ' . ($sortDir === 'asc' ? 'asc' : 'desc');

$perPage = cv_per_page();
$countSt = $pdo->prepare("SELECT COUNT(*) FROM cv_captaciones c WHERE $where");
$countSt->execute($params);
$total = (int)$countSt->fetchColumn();
[$page, $lastPage, $offset] = cv_paginate($total, $perPage);

$st = $pdo->prepare("SELECT c.* FROM cv_captaciones c
                      WHERE $where ORDER BY $orderBy, c.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

// ── KPIs ─────────────────────────────────────────────────────────────────────
$kAviso = count($avisoIds);
$hace7  = date('Y-m-d H:i:s', strtotime(cv_now() . ' -7 days'));
$k7 = 0;
try {
    $st7 = $pdo->prepare('SELECT COUNT(*) FROM cv_captaciones c WHERE ' . $base . ' AND c.created_at >= ?');
    $st7->execute([$hace7]);
    $k7 = (int)$st7->fetchColumn();
} catch (Throwable $e) { $k7 = 0; }

// ── Catálogos de los desplegables ────────────────────────────────────────────
$portales = $pdo->query("SELECT DISTINCT plataforma FROM cv_captaciones c
                          WHERE $base AND plataforma IS NOT NULL AND plataforma <> ''
                          ORDER BY plataforma")->fetchAll(PDO::FETCH_COLUMN) ?: [];
$provincias = $pdo->query("SELECT DISTINCT provincia FROM cv_captaciones c
                            WHERE $base AND provincia IS NOT NULL AND provincia <> ''
                            ORDER BY provincia")->fetchAll(PDO::FETCH_COLUMN) ?: [];
$comerciales = cv_users_options();

// ── Región recargable ────────────────────────────────────────────────────────
ob_start(); ?>
<div id="cv-scrap-region" data-url="<?= s($urlFn()) ?>">
  <?php
  echo '<div id="cv-scrap-guide-kpis">' . cv_kpis([
      ['label' => 'Pendientes de asignar', 'value' => $totalPend, 'color' => 'indigo', 'icon' => 'inbox',
       'url' => $urlFn(['p' => 1], ['dup', 'q', 'plat', 'prov', 'da', 'dh']), 'sub' => 'importadas sin comercial'],
      ['label' => 'Con aviso de duplicado', 'value' => $kAviso, 'color' => 'red', 'icon' => 'octagon-alert',
       'url' => $urlFn(['dup' => 1, 'p' => 1], []), 'sub' => 'el teléfono ya está en el sistema'],
      ['label' => 'Entradas últimos 7 días', 'value' => $k7, 'color' => 'emerald', 'icon' => 'calendar-plus',
       'sub' => 'del scrapper'],
  ], '#cv-scrap-region', 'outerHTML') . '</div>';
  ?>

  <?= cv_chips($chips, $urlFn, '#cv-scrap-region', 'router.php?view=capt_scrapeados') ?>

  <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
    <p class="text-[12px] text-secondary"><?= $total ?> captación<?= $total === 1 ? '' : 'es' ?> en la bandeja</p>
  </div>

  <!-- Reparto masivo: aparece solo al marcar filas -->
  <div id="cv-bulk-bar" class="hidden flex flex-wrap items-center gap-2 mb-2 px-3 py-2 rounded-xl border border-indigo-200 bg-indigo-50">
    <span class="text-[12px] font-semibold text-indigo-700"><span id="cv-bulk-count">0</span> seleccionadas</span>
    <select id="cv-scrap-comercial" class="rounded-lg border border-indigo-300 px-2 py-1.5 text-[12.5px] bg-white">
      <option value="">Asignar a…</option>
      <?php foreach ($comerciales as $uid => $uname): ?>
      <option value="<?= (int)$uid ?>"><?= s((string)$uname) ?></option>
      <?php endforeach; ?>
    </select>
    <button type="button" onclick="cvScrapAsignarSeleccion()"
            class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border border-indigo-300 bg-white text-[12px] font-semibold text-indigo-700 hover:bg-indigo-100">
      <i data-lucide="user-round-check" class="w-3.5 h-3.5"></i>Asignar</button>
  </div>

  <div id="cv-scrap-guide-tabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-slate-900 border-b border-slate-700"><tr>
          <th class="px-3 py-2 text-left" style="width:28px">
            <input type="checkbox" data-cv-check-all title="Seleccionar todas" class="rounded border-slate-300">
          </th>
          <?= cv_th('nombre',    'Nombre',          $sortCol, $sortDir, $urlFn, '#cv-scrap-region') ?>
          <?= cv_th('telefono',  'Teléfono',        $sortCol, $sortDir, $urlFn, '#cv-scrap-region') ?>
          <?= cv_th('coche',     'Coche',           $sortCol, $sortDir, $urlFn, '#cv-scrap-region') ?>
          <?= cv_th('entrada',   'Fecha de entrada', $sortCol, $sortDir, $urlFn, '#cv-scrap-region') ?>
          <?= cv_th('portal',    'Portal',          $sortCol, $sortDir, $urlFn, '#cv-scrap-region') ?>
          <?= cv_th('pedido',    'Precio pedido',   $sortCol, $sortDir, $urlFn, '#cv-scrap-region') ?>
          <?= cv_th('provincia', 'Provincia',       $sortCol, $sortDir, $urlFn, '#cv-scrap-region') ?>
          <?= cv_th_plain('Aviso') ?>
          <?= cv_th_plain('Acciones', 'right') ?>
        </tr></thead>
        <tbody>
          <?php if (!$rows) echo cv_empty(10, 'No hay captaciones pendientes de repartir con estos filtros.', 'inbox'); ?>
          <?php foreach ($rows as $r):
              $id       = (int)$r['id'];
              // `from=scrapeados` para que el «volver» de la ficha traiga de vuelta
              // aquí y no al panel de captaciones (donde aún no aparece).
              $fichaUrl = 'router.php?view=capt_ficha&id=' . $id . '&from=scrapeados';
              $nombre   = trim((string)($r['prop_nombre'] ?? ''));
              if ($nombre === '') $nombre = 'Sin nombre';
              $coche    = trim((string)($r['marca'] ?? '') . ' ' . (string)($r['modelo'] ?? ''));
              $aviso    = in_array($id, $avisoIds, true);
              $etiqueta = cv_captacion_label($r); ?>
          <tr class="border-b border-slate-100 hover:bg-indigo-50/40 transition-colors<?= $aviso ? ' bg-red-50/40' : '' ?>">
            <td class="px-3 py-2">
              <!-- Los teléfonos viajan en la fila: «Asignar» y «Pasar a captación»
                   los leen de aquí para preguntar a `telefono_check` ANTES de
                   mover nada (1.5.9). -->
              <input type="checkbox" class="cv-row-check rounded border-slate-300" value="<?= $id ?>"
                     data-label="<?= s($etiqueta) ?>"
                     data-tel1="<?= s(trim((string)($r['prop_tel1'] ?? ''))) ?>"
                     data-tel2="<?= s(trim((string)($r['prop_tel2'] ?? ''))) ?>">
            </td>
            <td class="px-3 py-2">
              <a href="<?= s($fichaUrl) ?>" hx-get="<?= s($fichaUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"
                 title="Ver la ficha con toda la información importada"
                 class="font-semibold text-indigo-700 hover:underline"><?= s($nombre) ?></a>
              <?php if (!empty($r['poblacion'])): ?>
              <p class="text-[11px] text-secondary"><?= s((string)$r['poblacion']) ?></p>
              <?php endif; ?>
            </td>
            <td class="px-3 py-2 whitespace-nowrap">
              <?php $t1 = trim((string)($r['prop_tel1'] ?? '')); ?>
              <span class="font-mono text-[12.5px] text-primary"><?= s($t1 !== '' ? $t1 : '—') ?></span>
              <?php if (!empty($r['prop_tel2'])): ?>
              <p class="font-mono text-[11px] text-secondary"><?= s((string)$r['prop_tel2']) ?></p>
              <?php endif; ?>
            </td>
            <td class="px-3 py-2">
              <p class="font-semibold text-primary"><?= s($coche !== '' ? $coche : '—') ?></p>
              <p class="text-[11px] text-secondary whitespace-nowrap">
                <?= $r['anio'] ? (int)$r['anio'] : '—' ?> · <?= s(cv_km($r['km'])) ?>
                <?php if (!empty($r['matricula'])): ?> · <span class="font-mono"><?= s((string)$r['matricula']) ?></span><?php endif; ?>
              </p>
            </td>
            <td class="px-3 py-2 whitespace-nowrap">
              <span class="text-primary font-medium"><?= s(cv_date_es($r['created_at'])) ?></span>
              <p class="text-[10.5px] text-secondary"><?= s(substr((string)$r['created_at'], 11, 5)) ?></p>
            </td>
            <td class="px-3 py-2 whitespace-nowrap"><?= cv_opt_badge('plataforma', (string)($r['plataforma'] ?? '')) ?></td>
            <td class="px-3 py-2 whitespace-nowrap font-semibold text-primary"><?= s(cv_money($r['precio_pedido'])) ?></td>
            <td class="px-3 py-2 whitespace-nowrap text-secondary"><?= s((string)($r['provincia'] ?: '—')) ?></td>
            <td class="px-3 py-2 whitespace-nowrap">
              <?php if ($aviso): ?>
              <button type="button" onclick="cvScrapVerDup(<?= $id ?>)"
                      title="Este teléfono ya está registrado: ver quién lo gestiona"
                      class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full border border-red-300 bg-red-100 text-[11px] font-bold text-red-700 hover:bg-red-200">
                <i data-lucide="octagon-alert" class="w-3 h-3"></i>Ya registrado</button>
              <?php else: ?>
              <span class="text-[11px] text-secondary">—</span>
              <?php endif; ?>
            </td>
            <td class="px-3 py-2 text-right whitespace-nowrap">
              <a href="<?= s($fichaUrl) ?>" hx-get="<?= s($fichaUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"
                 title="Ver ficha"
                 class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300"><i data-lucide="eye" class="w-3.5 h-3.5"></i></a>
              <button type="button" onclick="cvScrapAsignarUna(<?= $id ?>, <?= s(json_encode($nombre . ' · ' . $etiqueta)) ?>)"
                 title="Asignar esta captación a otro comercial"
                 class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-emerald-600 hover:border-emerald-300"><i data-lucide="user-round-check" class="w-3.5 h-3.5"></i></button>
              <button type="button" onclick="cvScrapPasarACaptacion(<?= $id ?>, <?= s(json_encode($nombre . ' · ' . $etiqueta)) ?>)"
                 title="Quedártela tú y abrir la ficha"
                 class="inline-flex items-center gap-1 px-2 h-7 rounded-lg border border-indigo-200 bg-indigo-50 text-[11px] font-semibold text-indigo-700 hover:bg-indigo-100"><i data-lucide="arrow-right-circle" class="w-3.5 h-3.5"></i>Pasar a captación</button>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?= cv_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#cv-scrap-region', 'captaciones') ?>
  </div>
</div>
<?php
$regionHtml = ob_get_clean();
if ($partial) { echo $regionHtml; return; }

echo cv_flash_toast($flash) . cv_saved_toast();
?>
<div data-module-root="captacion_vehiculos" hx-history="false">
  <style>
    /* Igual que en el panel: el display de la barra masiva no depende de que el
       Tailwind compilado del core traiga `flex` junto a `hidden`. */
    #cv-bulk-bar{display:none}
    #cv-bulk-bar:not(.hidden){display:flex;flex-wrap:wrap;align-items:center}
  </style>
  <?php
  echo cv_page_header('inbox', 'Scrapeados',
      'Captaciones importadas del scrapper que aún no tienen comercial. Repártelas y entran directas en su pipeline.',
      '<span id="cv-scrap-guide-volver">' . cv_btn('router.php?view=capt_panel', 'layout-dashboard', 'Volver a captaciones', 'secondary') . '</span>'
      . cv_btn('router.php?view=capt_importar', 'cloud-upload', 'Importar', 'secondary')
      . cv_guide_button('scrapeados'),
      'router.php?view=capt_panel', 'Captaciones');
  ?>

  <!-- Filtros FUERA de la región recargable: la búsqueda no pierde el foco.
       Sin el modificador `changed` en hx-trigger y con hx-sync para que la
       pulsación nueva cancele la petición en vuelo. El hidden `view` no se
       incluye: ya viaja en la URL del hx-get. -->
  <form id="cv-scrap-filtros" hx-get="router.php?view=capt_scrapeados" hx-target="#cv-scrap-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input delay:400ms"
        hx-sync="this:replace"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <div class="relative flex-1" style="min-width:220px">
      <i data-lucide="search" class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar nombre, teléfono, matrícula, marca o modelo…"
             style="padding-left:2.25rem"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pr-3">
    </div>
    <select name="plat" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Portal: todos</option>
      <?php foreach ($portales as $p): ?>
      <option value="<?= s((string)$p) ?>" <?= $plat === (string)$p ? 'selected' : '' ?>><?= s(cv_opt_label('plataforma', (string)$p)) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="prov" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Provincia: todas</option>
      <?php foreach ($provincias as $p): ?>
      <option value="<?= s((string)$p) ?>" <?= $prov === (string)$p ? 'selected' : '' ?>><?= s((string)$p) ?></option>
      <?php endforeach; ?>
    </select>
    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> inline-flex items-center gap-1">Entrada
      <input type="date" name="da" value="<?= s($da) ?>" class="rounded-lg border border-slate-300 px-2 py-1.5 text-[12px]" title="Entrada desde">
      –
      <input type="date" name="dh" value="<?= s($dh) ?>" class="rounded-lg border border-slate-300 px-2 py-1.5 text-[12px]" title="Entrada hasta">
    </label>
    <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> inline-flex items-center gap-1.5">
      <input type="checkbox" name="dup" value="1" <?= $soloDup ? 'checked' : '' ?> class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">
      Solo con aviso
    </label>
  </form>

  <?= $regionHtml ?>

  <!-- Detalle del aviso «Ya registrado» (lo rellena scrapeados_dup) -->
  <div id="cv-scrap-dup" class="mt-3"></div>
</div>

<script data-fragment-script="cv-guide-steps-scrapeados">
window.cvGuideSteps = window.cvGuideSteps || {};
window.cvGuideSteps.scrapeados = [
  { sel: null, title: 'Bandeja de Scrapeados', text: 'Aquí caen las captaciones que entran por el importador del scrapper sin un «Agente Asignado» que el sistema pueda reconocer. No tienen dueño todavía: esperan en esta bandeja hasta que tú las repartes. Al asignarlas entran directas en el pipeline del comercial como «Nuevo lead».' },
  { sel: '#cv-scrap-guide-kpis', title: 'De un vistazo', text: 'Cuántas quedan por repartir, cuántas traen un aviso rojo porque el teléfono ya está en el sistema y cuántas han entrado en los últimos siete días. Las dos primeras tarjetas filtran la tabla al pulsarlas.' },
  { sel: '#cv-scrap-filtros', title: 'Buscador y filtros', text: 'Busca por nombre, teléfono, matrícula, marca o modelo, y acota por portal, provincia y rango de fechas de entrada. La casilla «Solo con aviso» deja únicamente las que ya están registradas en el sistema. La tabla se actualiza sola.' },
  { sel: '#cv-scrap-guide-tabla', title: 'Listado', text: 'Nombre del propietario, teléfono, coche (marca, modelo, año, kilómetros y matrícula) y fecha de entrada, más portal, precio pedido y provincia. Pulsa el nombre para abrir la ficha con toda la información importada. Cualquier cabecera ordena la tabla.' },
  { sel: '#cv-scrap-guide-tabla tbody tr:first-child', title: 'Aviso «Ya registrado»', text: 'El chip rojo avisa de que ese teléfono ya está en el sistema: otra captación (viva, liberada o archivada) o un cliente del CRM. Púlsalo y verás quién la gestiona, desde cuándo, en qué estado está, el vehículo, el portal y el último contacto, con acceso directo a la ficha existente.' },
  { sel: '#cv-bulk-bar', title: 'Repartir varias a la vez', text: 'Marca las filas que quieras con las casillas de la izquierda (o la de la cabecera para todas), elige el comercial en el desplegable y pulsa Asignar. Se les sella el comercial y la fecha, pasan a «Nuevo lead» y el comercial recibe el aviso.' },
  { sel: '#cv-scrap-guide-tabla tbody tr:first-child td:last-child', title: 'Trabajar una sola', text: 'El ojo abre la ficha con todo lo importado. El muñeco con el visto la asigna al comercial que elijas. «Pasar a captación» es el camino corto: te la quedas tú, entra en tu pipeline como «Nuevo lead» y se abre la ficha para empezar a trabajarla.' }
];
</script>
<?= cv_guide_engine_js() ?>
<?= cv_shared_js() ?>
<script data-fragment-script="cv-scrapeados">
(function () {
  if (window.__cvScrapInit) return;
  window.__cvScrapInit = true;

  var ACTION = function (a) { return 'router.php?view=capt_scrapeados&action=' + a; };
  var COMERCIALES = <?= json_encode(array_map(fn($k, $v) => ['id' => (int)$k, 'nombre' => (string)$v],
                                              array_keys($comerciales), array_values($comerciales)),
                                    JSON_UNESCAPED_UNICODE) ?>;

  function selectorComercial() {
    window.__cvScrapDestino = '';
    var opts = '<option value="">— Elige comercial —</option>';
    COMERCIALES.forEach(function (c) {
      opts += '<option value="' + c.id + '">' + String(c.nombre).replace(/[<>&]/g, '') + '</option>';
    });
    return '<label style="display:block;margin-top:10px;font-size:12px;color:#475569;font-weight:600">Comercial al que se asigna:' +
           '<select onchange="window.__cvScrapDestino=this.value" style="display:block;margin-top:4px;width:100%;padding:6px 8px;border:1px solid #cbd5e1;border-radius:8px;font-size:12.5px">' +
           opts + '</select></label>';
  }

  /**
   * Recarga la bandeja y COMPRUEBA que las filas asignadas han desaparecido.
   * La recarga puede quedarse por el camino (una petición de filtros en vuelo la
   * aborta, o el servidor responde 503), y entonces el contador y la fila seguían
   * en pantalla como si la asignación no se hubiera hecho. Si siguen ahí, se
   * reintenta una vez.
   */
  function recargarBandeja(ids, intento) {
    intento = intento || 0;
    var listo = false;
    function comprobar() {
      if (listo) return;
      listo = true;
      document.body.removeEventListener('htmx:afterSettle', comprobar);
      setTimeout(function () {
        var reg = document.getElementById('cv-scrap-region');
        if (!reg) return;
        var quedan = (ids || []).some(function (id) {
          return !!reg.querySelector('.cv-row-check[value="' + id + '"]');
        });
        if (quedan && intento < 1) recargarBandeja(ids, intento + 1);
      }, 60);
    }
    document.body.addEventListener('htmx:afterSettle', comprobar);
    cvReload('#cv-scrap-region');
    setTimeout(comprobar, 1800);            // por si la recarga nunca llega a asentar
  }

  function asignar(ids, comercialId) {
    cvPost(ACTION('scrapeados_asignar'), { ids: ids, comercial_id: comercialId }, function (j) {
      if (j && j.ok !== false) {
        var det = document.getElementById('cv-scrap-dup');
        if (det) det.innerHTML = '';
        recargarBandeja(ids);
      }
    });
  }

  // ── Aviso de duplicado ANTES de mover nada (1.5.9) ────────────────────────
  // El chip rojo «Ya registrado» de la fila era un aviso pasivo: se asignaba
  // sin verlo y dos comerciales acababan trabajando el mismo propietario. Ahora
  // «Asignar» y «Pasar a captación» preguntan primero a `telefono_check` con
  // los teléfonos de las filas implicadas y, si alguno está registrado, sale el
  // pop-up rojo con quién lo gestiona y desde cuándo. Si el usuario cancela, no
  // se asigna nada; solo se continúa si lo confirma explícitamente.
  // Las filas de la bandeja YA son captaciones: cada teléfono viaja con la
  // exclusión de su propia fila para no avisar de que coincide consigo mismo.
  function telsDe(ids) {
    var out = [], vistos = {};
    (ids || []).forEach(function (id) {
      var chk = document.querySelector('.cv-row-check[value="' + String(id) + '"]');
      if (!chk) return;
      ['data-tel1', 'data-tel2'].forEach(function (a) {
        var t = (chk.getAttribute(a) || '').trim();
        if (t === '' || vistos[t]) return;
        vistos[t] = true;
        out.push({ tel: t, excluir_id: parseInt(id, 10) || 0 });
      });
    });
    return out;
  }
  function conAvisoDuplicado(ids, intro, alSeguir) {
    if (!window.cvDupComprobarTels) { alSeguir(); return; }
    window.cvDupComprobarTels(telsDe(ids), {
      intro: intro,
      permitirContinuar: true,
      okLabel: 'Sí, asignar de todas formas'
    }, alSeguir);
  }

  window.cvScrapAsignarSeleccion = function () {
    var ids = cvSelectedIds();
    if (!ids.length) { cvToast('No has seleccionado ninguna captación.', 'error'); return; }
    var sel = document.getElementById('cv-scrap-comercial');
    var comercialId = sel ? sel.value : '';
    if (!comercialId) { cvToast('Elige primero el comercial al que asignarlas.', 'error'); return; }
    var nombre = sel.options[sel.selectedIndex].text;
    conAvisoDuplicado(ids,
      'Alguno de los teléfonos de las ' + ids.length + ' captaciones seleccionadas ya está en el sistema. '
      + 'Si sigues, se asignarán igualmente y habrá dos comerciales sobre el mismo propietario.',
      function () {
        cvConfirm('Se asignarán <strong>' + ids.length + '</strong> captaciones a <strong>' + nombre +
                  '</strong>. Entrarán en su pipeline como «Nuevo lead» y se le avisará.', function () {
          asignar(ids, comercialId);
        }, { title: '¿Asignar las seleccionadas?', okLabel: 'Sí, asignar', danger: false });
      });
  };

  window.cvScrapAsignarUna = function (id, label) {
    conAvisoDuplicado([id],
      'El teléfono de «' + String(label).replace(/[<>&]/g, '') + '» ya está en el sistema. '
      + 'Si sigues, se asignará igualmente y habrá dos comerciales sobre el mismo propietario.',
      function () {
        cvConfirm('La captación <strong>' + label + '</strong> pasará al pipeline del comercial que elijas como «Nuevo lead».'
                  + selectorComercial(), function () {
          var comercialId = window.__cvScrapDestino || '';
          if (!comercialId) { cvToast('No has elegido comercial: no se ha asignado nada.', 'error'); return; }
          asignar([id], comercialId);
        }, { title: '¿Asignar esta captación?', okLabel: 'Sí, asignar', danger: false });
      });
  };

  // «Pasar a captación»: el comercial se la queda él mismo y entra en la ficha.
  window.cvScrapPasarACaptacion = function (id, label) {
    conAvisoDuplicado([id],
      'El teléfono de «' + String(label).replace(/[<>&]/g, '') + '» ya está en el sistema. '
      + 'Si te la quedas, estarás trabajando un propietario que ya lleva otra persona.',
      function () {
        cvConfirm('<strong>' + label + '</strong> pasará a tu pipeline como «Nuevo lead» y se abrirá su ficha para que la trabajes.',
          function () {
            cvPost(ACTION('scrapeados_asignar'), { ids: [id], para_mi: '1' }, function (j) {
              if (!j || j.ok === false) return;
              if (j.ficha_url && window.htmx) {
                htmx.ajax('GET', j.ficha_url, { target: '#main-content', swap: 'innerHTML' });
                if (window.history && history.pushState) history.pushState(null, '', j.ficha_url);
                return;
              }
              recargarBandeja([id]);
            });
          }, { title: '¿Pasarla a captación?', okLabel: 'Sí, es mía', danger: false });
      });
  };

  window.cvScrapVerDup = function (id) {
    if (!window.htmx) return;
    htmx.ajax('GET', ACTION('scrapeados_dup') + '&id=' + id,
              { target: '#cv-scrap-dup', swap: 'innerHTML' });
    var det = document.getElementById('cv-scrap-dup');
    if (det && det.scrollIntoView) setTimeout(function () { det.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); }, 120);
  };

  // Evita repetir la misma consulta de filtros (el `change` al salir del campo
  // repetía la que el `input` ya había lanzado).
  var ultimaQuery = null;
  document.body.addEventListener('htmx:configRequest', function (evt) {
    var d = evt.detail || {};
    if (!d.elt || d.elt.id !== 'cv-scrap-filtros') return;
    var pares = Object.keys(d.parameters || {}).sort().map(function (k) { return k + '=' + d.parameters[k]; }).join('&');
    if (pares === ultimaQuery) { evt.preventDefault(); return; }
    ultimaQuery = pares;
  });

  // Tras cada swap, sincronizar los campos del formulario con los parámetros
  // vivos de la región (los KPIs y los chips cambian filtros por su cuenta).
  document.body.addEventListener('htmx:afterSettle', function () {
    var reg = document.getElementById('cv-scrap-region');
    var form = document.getElementById('cv-scrap-filtros');
    if (!reg || !form) return;
    var qs = new URLSearchParams((reg.getAttribute('data-url') || '').split('?')[1] || '');
    ['plat', 'prov', 'da', 'dh'].forEach(function (k) {
      var el = form.querySelector('[name="' + k + '"]');
      if (el && el !== document.activeElement) el.value = qs.get(k) || '';
    });
    var dup = form.querySelector('input[name="dup"]');
    if (dup) dup.checked = qs.get('dup') === '1';
  });
})();
</script>
