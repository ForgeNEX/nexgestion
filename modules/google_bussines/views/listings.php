<?php
/**
 * GOOGLE BUSINESS · Fichas / ubicaciones (gb_listings) — OLA 1B.
 * Listado de fichas con: KPIs, búsqueda en tiempo real (negocio/dirección/
 * cliente/categoría), filtros (cliente, estado, rango de completitud, método
 * de conexión de la cuenta), orden por columnas, paginación 25 y chips.
 * Indicador de salud por ficha (festivo próximo sin confirmar, sin fotos
 * recientes >60d, reseñas sin responder, sin posts >30d).
 * Botones: Nueva ficha (modal → listing_save), Importar CSV (modal 2 pasos:
 * listing_import_template + listing_import_preview + listing_import_commit)
 * y Exportar (listing_export vía gb_export_menu).
 * ?partial=table re-renderiza solo #gb-listings-region (la búsqueda no pierde foco).
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
gb_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';
$pdo     = $GLOBALS['pdo'];

$estados  = gb_estados_listing();
$metodos  = gb_metodos_conexion();
$clientes = gb_clients_options();
$hoy      = date('Y-m-d');

$urlFn = fn(array $over = [], array $remove = []) => gb_qs(['partial' => 'table'] + $over, $remove);

// ── Filtros → WHERE + chips (SIEMPRE deleted_at IS NULL) ─────────────────────
$where = 'l.deleted_at IS NULL'; $params = []; $chips = [];

$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (l.nombre LIKE ? OR l.direccion LIKE ? OR l.categoria_principal LIKE ? OR c.name LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$fCliente = (int)($_GET['cliente'] ?? 0);
if ($fCliente > 0) {
    $where .= ' AND l.cliente_id = ?'; $params[] = $fCliente;
    $chips[] = ['k' => 'cliente', 'label' => 'Cliente: ' . gb_client_name($fCliente)];
}
$fEstado = trim((string)($_GET['estado'] ?? ''));
if ($fEstado !== '' && isset($estados[$fEstado])) {
    $where .= ' AND l.estado = ?'; $params[] = $fEstado;
    $chips[] = ['k' => 'estado', 'label' => 'Estado: ' . $estados[$fEstado]['label']];
}
$fComp = trim((string)($_GET['comp'] ?? ''));
$compRangos = [
    'baja'  => ['label' => 'Completitud < 50%',    'sql' => 'l.completitud < 50'],
    'media' => ['label' => 'Completitud 50–79%',   'sql' => 'l.completitud >= 50 AND l.completitud < 80'],
    'alta'  => ['label' => 'Completitud ≥ 80%',    'sql' => 'l.completitud >= 80'],
];
if ($fComp !== '' && isset($compRangos[$fComp])) {
    $where .= ' AND ' . $compRangos[$fComp]['sql'];
    $chips[] = ['k' => 'comp', 'label' => $compRangos[$fComp]['label']];
}
$fMetodo = trim((string)($_GET['metodo'] ?? ''));
if ($fMetodo !== '' && isset($metodos[$fMetodo])) {
    $where .= ' AND cu.metodo = ?'; $params[] = $fMetodo;
    $chips[] = ['k' => 'metodo', 'label' => 'Conexión: ' . $metodos[$fMetodo]['label']];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = gb_sort(['nombre', 'cliente', 'categoria', 'estado', 'comp', 'act', 'metodo'], 'nombre', 'asc');
$sortMap = [
    'nombre' => 'l.nombre', 'cliente' => 'c.name', 'categoria' => 'l.categoria_principal',
    'estado' => 'l.estado', 'comp' => 'l.completitud', 'act' => 'l.updated_at', 'metodo' => 'cu.metodo',
];
$orderBy = $sortMap[$sortCol] . ' ' . $sortDir;

$perPage = gb_per_page();
$joins   = 'FROM gb_listings l
            LEFT JOIN clients c ON c.id = l.cliente_id
            LEFT JOIN gb_cuentas cu ON cu.id = l.cuenta_id';
$countSt = $pdo->prepare("SELECT COUNT(*) $joins WHERE $where");
$countSt->execute($params);
$total = (int)$countSt->fetchColumn();
[$page, $lastPage, $offset] = gb_paginate($total, $perPage);

$st = $pdo->prepare("SELECT l.*, c.name AS cliente_nombre, cu.nombre AS cuenta_nombre, cu.metodo AS cuenta_metodo
                     $joins WHERE $where ORDER BY $orderBy, l.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

// ── KPIs ─────────────────────────────────────────────────────────────────────
$kTotal   = (int)$pdo->query('SELECT COUNT(*) FROM gb_listings WHERE deleted_at IS NULL')->fetchColumn();
$kActivas = (int)$pdo->query("SELECT COUNT(*) FROM gb_listings WHERE deleted_at IS NULL AND estado = 'activa'")->fetchColumn();
$kPend    = (int)$pdo->query("SELECT COUNT(*) FROM gb_listings WHERE deleted_at IS NULL AND estado = 'pendiente'")->fetchColumn();
$kComp    = (int)round((float)$pdo->query('SELECT COALESCE(AVG(completitud),0) FROM gb_listings WHERE deleted_at IS NULL')->fetchColumn());
$kBajas   = (int)$pdo->query('SELECT COUNT(*) FROM gb_listings WHERE deleted_at IS NULL AND completitud < 50')->fetchColumn();

// ── Salud de ficha (avisos por fila, solo para la página actual) ─────────────
$festivos = gb_festivos_proximos(30);
if (!function_exists('gb_listing_salud')) {
    /** Avisos de salud de una ficha: [['icon','label','color'], …]. */
    function gb_listing_salud(PDO $pdo, int $lid, array $festivos, string $hoy): array {
        $out = [];
        try {
            if ($festivos) {
                $st = $pdo->prepare('SELECT fecha FROM gb_horarios_especiales WHERE listing_id = ?');
                $st->execute([$lid]);
                $tiene = array_flip($st->fetchAll(PDO::FETCH_COLUMN) ?: []);
                foreach ($festivos as $f) {
                    if (!isset($tiene[$f['fecha']])) {
                        $out[] = ['icon' => 'calendar-x', 'color' => 'text-amber-500',
                                  'label' => 'Festivo próximo sin horario confirmado: ' . $f['nombre'] . ' (' . gb_date_es($f['fecha']) . ')'];
                        break; // un aviso basta
                    }
                }
            }
            $st = $pdo->prepare("SELECT MAX(COALESCE(fecha_subida, created_at)) FROM gb_fotos WHERE listing_id = ? AND estado = 'subida'");
            $st->execute([$lid]);
            $ultFoto = (string)($st->fetchColumn() ?: '');
            if ($ultFoto === '' || substr($ultFoto, 0, 10) < date('Y-m-d', strtotime($hoy . ' -60 days'))) {
                $out[] = ['icon' => 'camera-off', 'color' => 'text-orange-500',
                          'label' => $ultFoto === '' ? 'Sin fotos subidas' : 'Sin fotos recientes (más de 60 días)'];
            }
            $st = $pdo->prepare('SELECT COUNT(*) FROM gb_reviews WHERE listing_id = ? AND respondida = 0');
            $st->execute([$lid]);
            $sinResp = (int)$st->fetchColumn();
            if ($sinResp > 0) {
                $out[] = ['icon' => 'message-square-warning', 'color' => 'text-red-500',
                          'label' => $sinResp . ' reseña' . ($sinResp === 1 ? '' : 's') . ' sin responder'];
            }
            $st = $pdo->prepare("SELECT MAX(fecha_publicado) FROM gb_posts WHERE listing_id = ? AND estado = 'publicado'");
            $st->execute([$lid]);
            $ultPost = (string)($st->fetchColumn() ?: '');
            if ($ultPost === '' || substr($ultPost, 0, 10) < date('Y-m-d', strtotime($hoy . ' -30 days'))) {
                $out[] = ['icon' => 'megaphone-off', 'color' => 'text-slate-400',
                          'label' => $ultPost === '' ? 'Sin publicaciones' : 'Sin publicaciones en los últimos 30 días'];
            }
        } catch (Throwable $e) { /* tablas aún no pobladas */ }
        return $out;
    }
}

// Cuentas disponibles para el modal de alta
$cuentasAlta = $pdo->query('SELECT id, nombre, metodo FROM gb_cuentas WHERE deleted_at IS NULL ORDER BY nombre')->fetchAll(PDO::FETCH_ASSOC) ?: [];

// Filtros actuales → hidden del menú Exportar
$filtrosActuales = [];
foreach (['q', 'cliente', 'estado', 'comp', 'metodo'] as $fk) {
    if (($v = trim((string)($_GET[$fk] ?? ''))) !== '') $filtrosActuales[$fk] = $v;
}

// ── Región de resultados ─────────────────────────────────────────────────────
ob_start(); ?>
<div id="gb-listings-region" data-url="<?= s($urlFn()) ?>">
  <?= gb_kpis([
      ['label' => 'Fichas totales',       'value' => $kTotal,        'color' => 'indigo',  'icon' => 'map-pin',        'url' => $urlFn(['p' => 1], ['q', 'cliente', 'estado', 'comp', 'metodo'])],
      ['label' => 'Activas',              'value' => $kActivas,      'color' => 'emerald', 'icon' => 'circle-check',   'url' => $urlFn(['estado' => 'activa', 'p' => 1], [])],
      ['label' => 'Pendientes de verificar', 'value' => $kPend,      'color' => 'amber',   'icon' => 'clock',          'url' => $urlFn(['estado' => 'pendiente', 'p' => 1], [])],
      ['label' => 'Completitud media',    'value' => $kComp . '%',   'color' => $kComp >= 80 ? 'emerald' : ($kComp >= 50 ? 'amber' : 'red'), 'icon' => 'gauge'],
      ['label' => 'Fichas incompletas',   'value' => $kBajas,        'color' => 'red',     'icon' => 'triangle-alert', 'url' => $urlFn(['comp' => 'baja', 'p' => 1], []), 'sub' => 'completitud < 50%'],
  ], '#gb-listings-region', 'outerHTML') ?>

  <?= gb_chips($chips, $urlFn, '#gb-listings-region', 'router.php?view=gb_listings') ?>

  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200"><tr>
          <?= gb_th('nombre', 'Negocio', $sortCol, $sortDir, $urlFn, '#gb-listings-region') ?>
          <?= gb_th('cliente', 'Cliente CRM', $sortCol, $sortDir, $urlFn, '#gb-listings-region') ?>
          <?= gb_th('categoria', 'Categoría', $sortCol, $sortDir, $urlFn, '#gb-listings-region') ?>
          <?= gb_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#gb-listings-region') ?>
          <?= gb_th('comp', 'Completitud', $sortCol, $sortDir, $urlFn, '#gb-listings-region') ?>
          <?= gb_th_plain('Salud') ?>
          <?= gb_th('metodo', 'Conexión', $sortCol, $sortDir, $urlFn, '#gb-listings-region') ?>
          <?= gb_th('act', 'Actualizada', $sortCol, $sortDir, $urlFn, '#gb-listings-region') ?>
          <?= gb_th_plain('Acciones', 'right') ?>
        </tr></thead>
        <tbody>
          <?php if (!$rows) echo gb_empty(9, 'No hay fichas que coincidan con los filtros.', 'map-pin-off'); ?>
          <?php foreach ($rows as $r):
              $fichaUrl = 'router.php?view=gb_listing&id=' . (int)$r['id'];
              $avisos = gb_listing_salud($pdo, (int)$r['id'], $festivos, $hoy); ?>
          <tr class="border-b border-slate-100 hover:bg-indigo-50/40 transition-colors">
            <td class="px-3 py-2">
              <a href="<?= s($fichaUrl) ?>" hx-get="<?= s($fichaUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                 class="font-semibold text-indigo-700 hover:underline"><?= s((string)$r['nombre']) ?></a>
              <p class="text-[11px] text-secondary truncate max-w-[240px]"><?= s((string)($r['direccion'] ?: '—')) ?></p>
            </td>
            <td class="px-3 py-2 whitespace-nowrap">
              <?php if (!empty($r['cliente_id']) && !empty($r['cliente_nombre'])): ?>
                <span class="inline-flex items-center gap-1.5 text-[12px] font-medium text-primary">
                  <?= gb_avatar((string)$r['cliente_nombre'], 'w-5 h-5') ?><?= s((string)$r['cliente_nombre']) ?></span>
              <?php else: ?><span class="text-secondary text-xs">—</span><?php endif; ?>
            </td>
            <td class="px-3 py-2 text-secondary whitespace-nowrap"><?= s((string)($r['categoria_principal'] ?: '—')) ?></td>
            <td class="px-3 py-2">
              <?= gb_badge($estados, (string)$r['estado']) ?>
              <?php if ((int)$r['verificado'] === 1): ?>
                <span class="inline-flex items-center gap-1 text-[10.5px] text-sky-600 font-medium mt-0.5" title="Ficha verificada en Google">
                  <i data-lucide="badge-check" class="w-3 h-3"></i>Verificada</span>
              <?php endif; ?>
            </td>
            <td class="px-3 py-2"><?= gb_completitud_bar((int)$r['completitud']) ?></td>
            <td class="px-3 py-2 whitespace-nowrap">
              <?php if (!$avisos): ?>
                <span class="inline-flex items-center gap-1 text-[11px] text-emerald-600" title="Sin avisos de salud">
                  <i data-lucide="shield-check" class="w-3.5 h-3.5"></i>OK</span>
              <?php else: foreach ($avisos as $a): ?>
                <i data-lucide="<?= s($a['icon']) ?>" class="w-4 h-4 inline-block mr-1 <?= s($a['color']) ?>" title="<?= s($a['label']) ?>"></i>
              <?php endforeach; endif; ?>
            </td>
            <td class="px-3 py-2 whitespace-nowrap">
              <?= gb_type_chip((string)($r['cuenta_metodo'] ?? 'manual'), $metodos) ?>
              <p class="text-[10.5px] text-secondary mt-0.5 truncate max-w-[140px]"><?= s((string)($r['cuenta_nombre'] ?: '—')) ?></p>
            </td>
            <td class="px-3 py-2 text-secondary whitespace-nowrap" title="<?= s(gb_datetime_es($r['updated_at'] ?? null)) ?>"><?= s(gb_ago($r['updated_at'] ?? null)) ?></td>
            <td class="px-3 py-2 text-right whitespace-nowrap">
              <a href="<?= s($fichaUrl) ?>" hx-get="<?= s($fichaUrl) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" title="Abrir ficha"
                 class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300"><i data-lucide="eye" class="w-3.5 h-3.5"></i></a>
              <a href="<?= s($fichaUrl . '&tab=datos') ?>" hx-get="<?= s($fichaUrl . '&tab=datos') ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" title="Editar datos"
                 class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></a>
              <button type="button" onclick="gbLstDelete(<?= (int)$r['id'] ?>, <?= s(json_encode((string)$r['nombre'], JSON_UNESCAPED_UNICODE)) ?>)" title="Eliminar" aria-label="Eliminar ficha"
                 class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?= gb_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#gb-listings-region', 'fichas') ?>
  </div>
</div>
<?php
$regionHtml = ob_get_clean();
if ($partial) { echo $regionHtml; return; }

echo gb_flash_toast($flash) . gb_saved_toast() . gb_shared_js();

// Si listing_save devolvió errores de validación (alta desde el modal), se
// reabre el modal con old + errores inline.
$altaErrors = is_array($flash) && !empty($flash['errors']) ? $flash['errors'] : [];
$altaOld    = is_array($flash) && !empty($flash['old']) && is_array($flash['old']) ? $flash['old'] : [];
$altaAbierto = $altaErrors && empty($altaOld['id']) ? 'true' : 'false';
$oldv = fn(string $k, string $d = '') => (string)($altaOld[$k] ?? $d);
$categorias = gb_categorias_negocio();
$templateUrl = 'router.php?view=gb_listings&action=listing_import_template';
$altaLabel = static function (string $text, string $id, bool $required = false): string {
    return '<label for="' . s($id) . '" class="' . s(ui_field_label_classes('sm')) . '">' . s($text)
        . ($required ? ' <span class="text-red-500">*</span>' : '') . '</label>';
};
?>
<div data-module-root="google_bussines">
  <style>[x-cloak]{display:none !important}</style>
  <?= gb_page_header('map-pin', 'Fichas / ubicaciones',
        'Todas las fichas de Google Business Profile gestionadas desde el CRM',
        '<button type="button" onclick="gbListingsOpenModal(\'gb-listing-create-modal\')"
             class="' . s(ui_button_classes('primary', 'sm')) . '">
             <i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva ficha</button>'
        . '<button type="button" onclick="gbListingsOpenModal(\'gb-listing-import-modal\')"
             class="' . s(ui_button_classes('secondary', 'sm')) . '">
             <i data-lucide="upload" class="w-3.5 h-3.5"></i>Importar CSV</button>'
        . gb_export_menu('router.php?view=gb_listings&action=listing_export', $filtrosActuales)) ?>

  <!-- Barra de búsqueda + filtros (FUERA de la región: no pierde el foco) -->
  <form id="gb-listings-filters" hx-get="router.php?view=gb_listings" hx-target="#gb-listings-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="view" value="gb_listings">
    <input type="hidden" name="partial" value="table">
    <div class="relative flex-1 min-w-[220px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar negocio, dirección, categoría o cliente…"
             style="padding-left:2.25rem"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pr-3">
    </div>
      <select name="cliente" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Cliente: todos</option>
      <?php foreach ($clientes as $cid => $cn): ?>
      <option value="<?= (int)$cid ?>" <?= $fCliente === (int)$cid ? 'selected' : '' ?>><?= s((string)$cn) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="estado" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Estado: todos</option>
      <?php foreach ($estados as $k => $e): ?>
      <option value="<?= s($k) ?>" <?= $fEstado === $k ? 'selected' : '' ?>><?= s($e['label']) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="comp" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Completitud: todas</option>
      <?php foreach ($compRangos as $k => $cr): ?>
      <option value="<?= s($k) ?>" <?= $fComp === $k ? 'selected' : '' ?>><?= s($cr['label']) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="metodo" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Conexión: todas</option>
      <?php foreach ($metodos as $k => $m): ?>
      <option value="<?= s($k) ?>" <?= $fMetodo === $k ? 'selected' : '' ?>><?= s($m['label']) ?></option>
      <?php endforeach; ?>
    </select>
  </form>

  <?= $regionHtml ?>

  <!-- ── Modal · Nueva ficha ───────────────────────────────────────────────── -->
  <div id="gb-listing-create-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings"
       data-core-pines-modal-size="wide" hidden aria-hidden="true"
       class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="gb-listing-create-modal-title" tabindex="-1"
             data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header">
        <div>
          <h2 id="gb-listing-create-modal-title" class="text-[14px] font-bold text-primary flex items-center gap-2">
            <i data-lucide="map-pin-plus" class="w-4 h-4 text-indigo-600"></i>Nueva ficha de Google</h2>
          <p class="mt-1 text-[11.5px] text-secondary">Datos mínimos para crearla; el resto (horarios, atributos, descripción…) se completa después en su ficha.</p>
        </div>
        <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar" class="core-pines-modal__close">&times;</button>
      </header>
      <form method="POST" action="router.php?view=gb_listings&action=listing_save"
            hx-post="router.php?view=gb_listings&action=listing_save" hx-target="#main-content" hx-swap="innerHTML"
            class="core-pines-modal__form">
        <div class="core-pines-modal__body space-y-3">
        <?php if (!$cuentasAlta): ?>
          <div class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2.5 text-[12px] text-amber-700">
            No hay ninguna cuenta/conexión creada. Crea primero una en
            <a href="router.php?view=gb_cuentas" hx-get="router.php?view=gb_cuentas" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="font-semibold underline">Cuentas y conexiones</a>.
          </div>
        <?php endif; ?>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <?= $altaLabel('Cuenta / conexión', 'gb-listing-cuenta-id', true) ?>
            <select id="gb-listing-cuenta-id" name="cuenta_id" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm') . (isset($altaErrors['cuenta_id']) ? ' gb-invalid' : ''), ENT_QUOTES) ?>">
              <option value="">— Elegir —</option>
              <?php foreach ($cuentasAlta as $cta): ?>
              <option value="<?= (int)$cta['id'] ?>" <?= $oldv('cuenta_id') === (string)$cta['id'] ? 'selected' : '' ?>>
                <?= s((string)$cta['nombre']) ?> (<?= s($metodos[$cta['metodo']]['label'] ?? $cta['metodo']) ?>)</option>
              <?php endforeach; ?>
            </select>
            <?= gb_field_error($altaErrors, 'cuenta_id') ?>
          </div>
          <div>
            <?= $altaLabel('Cliente CRM', 'gb-listing-cliente-id') ?>
            <select id="gb-listing-cliente-id" name="cliente_id" data-core-select class="<?= htmlspecialchars(ui_field_classes('select', 'sm') . (isset($altaErrors['cliente_id']) ? ' gb-invalid' : ''), ENT_QUOTES) ?>">
              <option value="">— Sin cliente —</option>
              <?php foreach ($clientes as $cid => $cn): ?>
              <option value="<?= (int)$cid ?>" <?= $oldv('cliente_id') === (string)$cid ? 'selected' : '' ?>><?= s((string)$cn) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div>
          <?= $altaLabel('Nombre del negocio', 'gb-listing-nombre', true) ?>
          <input id="gb-listing-nombre" type="text" name="nombre" value="<?= s($oldv('nombre')) ?>" placeholder="Ej. Peluquería Canina Trasquilones"
                 class="<?= htmlspecialchars(ui_field_classes('text', 'sm') . (isset($altaErrors['nombre']) ? ' gb-invalid' : ''), ENT_QUOTES) ?>">
          <?= gb_field_error($altaErrors, 'nombre') ?>
        </div>
        <div x-data="{ cat: <?= s(json_encode(in_array($oldv('categoria_principal'), $categorias, true) || $oldv('categoria_principal') === '' ? $oldv('categoria_principal') : '__otra')) ?> }">
          <?= $altaLabel('Categoría principal', 'gb-listing-categoria-principal') ?>
          <select id="gb-listing-categoria-principal" name="categoria_principal" data-core-select x-model="cat" class="<?= htmlspecialchars(ui_field_classes('select', 'sm') . (isset($altaErrors['categoria_principal']) ? ' gb-invalid' : ''), ENT_QUOTES) ?>">
            <option value="">— Elegir —</option>
            <?php foreach ($categorias as $cat): ?>
            <option value="<?= s($cat) ?>"><?= s($cat) ?></option>
            <?php endforeach; ?>
            <option value="__otra">Otra (texto libre)…</option>
          </select>
          <input id="gb-listing-categoria-otra" type="text" name="categoria_principal_otra" aria-label="Otra categoría" x-show="cat === '__otra'" x-cloak
                 value="<?= s(!in_array($oldv('categoria_principal'), $categorias, true) ? $oldv('categoria_principal') : $oldv('categoria_principal_otra')) ?>"
                 placeholder="Escribe la categoría…" class="mt-1.5 <?= htmlspecialchars(ui_field_classes('text', 'sm') . (isset($altaErrors['categoria_principal']) ? ' gb-invalid' : ''), ENT_QUOTES) ?>">
          <?= gb_field_error($altaErrors, 'categoria_principal') ?>
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <?= $altaLabel('Teléfono', 'gb-listing-telefono') ?>
            <input id="gb-listing-telefono" type="tel" name="telefono" value="<?= s($oldv('telefono')) ?>" placeholder="Ej. 954 123 456"
                   class="<?= htmlspecialchars(ui_field_classes('text', 'sm') . (isset($altaErrors['telefono']) ? ' gb-invalid' : ''), ENT_QUOTES) ?>">
            <?= gb_field_error($altaErrors, 'telefono') ?>
          </div>
          <div>
            <?= $altaLabel('Sitio web', 'gb-listing-web') ?>
            <input id="gb-listing-web" type="text" name="web" value="<?= s($oldv('web')) ?>" placeholder="https://…"
                   class="<?= htmlspecialchars(ui_field_classes('text', 'sm') . (isset($altaErrors['web']) ? ' gb-invalid' : ''), ENT_QUOTES) ?>">
            <?= gb_field_error($altaErrors, 'web') ?>
          </div>
        </div>
        <div>
          <?= $altaLabel('Dirección (NAP)', 'gb-listing-direccion') ?>
          <input id="gb-listing-direccion" type="text" name="direccion" value="<?= s($oldv('direccion')) ?>" placeholder="Calle, número, CP, ciudad"
                 class="<?= htmlspecialchars(ui_field_classes('text', 'sm') . (isset($altaErrors['direccion']) ? ' gb-invalid' : ''), ENT_QUOTES) ?>">
        </div>
        </div>
        <div class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1"
                  class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> core-pines-modal__primary-action">
            <i data-lucide="check" class="w-3.5 h-3.5"></i>Crear ficha</button>
        </div>
      </form>
    </section>
    </div>
  </div>

  <!-- ── Modal · Importar CSV (2 pasos: fichero → previsualización → resultado) ── -->
  <div id="gb-listing-import-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings"
       data-core-pines-modal-size="wide" hidden aria-hidden="true" x-data="gbImportWizard()"
       class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="gb-listing-import-modal-title" tabindex="-1"
             data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <header class="core-pines-modal__header">
        <h2 id="gb-listing-import-modal-title" class="text-[14px] font-bold text-primary flex items-center gap-2">
          <i data-lucide="upload" class="w-4 h-4 text-indigo-600"></i>Importar fichas desde CSV</h2>
        <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar" class="core-pines-modal__close">&times;</button>
      </header>
      <div class="core-pines-modal__body">

      <!-- Paso 1: plantilla + fichero -->
      <div x-show="paso === 1">
        <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-4 mb-3">
          <p class="text-[12.5px] font-semibold text-primary mb-1">1 · Descarga la plantilla</p>
          <p class="text-[11.5px] text-secondary leading-relaxed mb-2">CSV separado por punto y coma. Obligatorios: <strong>cuenta</strong> (nombre o email de una conexión existente) y <strong>nombre</strong> del negocio. El estado desconocido pasa a «Activa» con aviso.</p>
          <a href="<?= s($templateUrl) ?>" hx-boost="false" target="_blank"
             class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-[12px] font-semibold text-primary hover:bg-slate-50">
            <i data-lucide="download" class="w-3.5 h-3.5"></i>Descargar plantilla CSV</a>
        </div>
        <div class="rounded-xl border border-slate-200 p-4">
          <p class="text-[12.5px] font-semibold text-primary mb-2">2 · Sube el fichero relleno</p>
          <input id="gb-listings-csv-file" type="file" x-ref="fichero" accept=".csv,.txt" data-core-filepond aria-describedby="gb-listings-csv-help"
                 data-core-filepond-accepted-file-types=".csv,.txt" data-core-filepond-allow-image-preview="false"
                 data-core-filepond-store-as-file="true" data-core-filepond-multiple="false"
                 data-core-filepond-max-files="1" data-core-filepond-max-file-size="5MB"
                 data-core-filepond-label-idle="Arrastra el CSV o <span class='filepond--label-action'>explora tu equipo</span>"
                 data-core-filepond-expected-types="Solo CSV o TXT">
          <p id="gb-listings-csv-help" class="text-[11px] text-secondary mt-1">CSV (separador ; o ,) · máx. 5 MB</p>
        </div>
      </div>

      <!-- Paso 2: previsualización -->
      <div x-show="paso === 2" x-cloak>
        <div class="grid grid-cols-3 gap-2 mb-3">
          <div class="rounded-lg border border-slate-200 p-2.5"><p class="text-[10.5px] text-secondary">Filas leídas</p><p class="text-lg font-bold text-primary" x-text="total"></p></div>
          <div class="rounded-lg border border-emerald-200 p-2.5"><p class="text-[10.5px] text-secondary">Válidas</p><p class="text-lg font-bold text-emerald-600" x-text="validas.length"></p></div>
          <div class="rounded-lg border p-2.5" :class="errores.length ? 'border-red-200' : 'border-slate-200'"><p class="text-[10.5px] text-secondary">Con errores (se omiten)</p><p class="text-lg font-bold" :class="errores.length ? 'text-red-600' : 'text-slate-400'" x-text="errores.length"></p></div>
        </div>
        <div class="rounded-xl border border-slate-200 overflow-hidden mb-3">
          <div class="overflow-x-auto max-h-72 overflow-y-auto">
            <table class="w-full text-[12px]">
              <thead class="bg-slate-50 border-b border-slate-200 sticky top-0"><tr>
                <th class="px-2.5 py-1.5 text-left text-[10.5px] font-semibold uppercase text-secondary">Fila</th>
                <th class="px-2.5 py-1.5 text-left text-[10.5px] font-semibold uppercase text-secondary">Resultado</th>
                <th class="px-2.5 py-1.5 text-left text-[10.5px] font-semibold uppercase text-secondary">Negocio</th>
                <th class="px-2.5 py-1.5 text-left text-[10.5px] font-semibold uppercase text-secondary">Cuenta</th>
                <th class="px-2.5 py-1.5 text-left text-[10.5px] font-semibold uppercase text-secondary">Categoría</th>
                <th class="px-2.5 py-1.5 text-left text-[10.5px] font-semibold uppercase text-secondary">Avisos / motivo</th>
              </tr></thead>
              <tbody>
                <template x-for="v in validas" :key="'v' + v.fila">
                  <tr class="border-b border-slate-100">
                    <td class="px-2.5 py-1.5 text-secondary" x-text="v.fila"></td>
                    <td class="px-2.5 py-1.5"><span class="<?= htmlspecialchars(ui_badge_classes('success', 'soft', 'xs'), ENT_QUOTES) ?>">✓ Válida</span></td>
                    <td class="px-2.5 py-1.5 font-medium text-primary" x-text="v.nombre"></td>
                    <td class="px-2.5 py-1.5 text-secondary" x-text="v.cuenta_nombre"></td>
                    <td class="px-2.5 py-1.5 text-secondary" x-text="v.categoria_principal || '—'"></td>
                    <td class="px-2.5 py-1.5 text-[11px] text-amber-600" x-text="(v.avisos || []).join(' · ')"></td>
                  </tr>
                </template>
                <template x-for="er in errores" :key="'e' + er.fila">
                  <tr class="border-b border-slate-100 bg-red-50/40">
                    <td class="px-2.5 py-1.5 text-secondary" x-text="er.fila"></td>
                    <td class="px-2.5 py-1.5"><span class="<?= htmlspecialchars(ui_badge_classes('danger', 'soft', 'xs'), ENT_QUOTES) ?>">✕ Error</span></td>
                    <td class="px-2.5 py-1.5 text-primary" x-text="er.nombre"></td>
                    <td class="px-2.5 py-1.5 text-secondary" colspan="2">—</td>
                    <td class="px-2.5 py-1.5 text-[11px] text-red-600 font-medium" x-text="er.motivo"></td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- Paso 3: resultado -->
      <div x-show="paso === 3" x-cloak class="text-center py-4">
        <span class="w-12 h-12 rounded-full mx-auto mb-3 flex items-center justify-center"
              :class="resultado && resultado.insertadas > 0 ? 'bg-emerald-50 border border-emerald-200' : 'bg-red-50 border border-red-200'">
          <i data-lucide="check-circle-2" class="w-6 h-6 text-emerald-600" x-show="resultado && resultado.insertadas > 0"></i>
          <i data-lucide="circle-alert" class="w-6 h-6 text-red-600" x-show="!resultado || !resultado.insertadas"></i>
        </span>
        <p class="text-[14px] font-bold text-primary mb-1">Importación finalizada</p>
        <p class="text-[12.5px] text-secondary mb-4" x-text="resultado ? resultado.msg : ''"></p>
        <div class="flex items-center justify-center gap-6 mb-4">
          <div><p class="text-2xl font-bold text-emerald-600" x-text="resultado ? resultado.insertadas : 0"></p><p class="text-[11px] text-secondary">insertadas</p></div>
          <div><p class="text-2xl font-bold text-slate-500" x-text="resultado ? resultado.omitidas : 0"></p><p class="text-[11px] text-secondary">omitidas</p></div>
        </div>
      </div>
      <footer class="core-pines-modal__footer" x-show="paso === 1">
        <button type="button" data-core-pines-modal-close="1" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
        <button type="button" @click="previsualizar()" :disabled="cargando"
                class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> justify-center core-pines-modal__primary-action">
          <i data-lucide="scan-search" class="w-3.5 h-3.5"></i>
          <span x-text="cargando ? 'Analizando fichero…' : 'Previsualizar importación'"></span></button>
      </footer>
      <footer class="core-pines-modal__footer" x-show="paso === 2" x-cloak>
        <button type="button" @click="paso = 1" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">
          <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i>Elegir otro fichero</button>
        <p x-show="!validas.length" class="text-[11.5px] text-red-600 font-medium">No hay filas válidas: corrige el fichero y vuelve a subirlo.</p>
        <button type="button" x-show="validas.length > 0" @click="confirmar()" :disabled="cargando"
                class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> core-pines-modal__primary-action">
          <i data-lucide="check-check" class="w-3.5 h-3.5"></i>
          <span x-text="cargando ? 'Importando…' : ('Confirmar e importar ' + validas.length + ' ficha' + (validas.length === 1 ? '' : 's'))"></span></button>
      </footer>
      <footer class="core-pines-modal__footer" x-show="paso === 3" x-cloak>
        <button type="button" data-core-pines-modal-close="1" onclick="gbReload('#gb-listings-region')" @click="reiniciar()"
                class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">
          <i data-lucide="map-pin" class="w-3.5 h-3.5"></i>Ver el listado</button>
        <button type="button" @click="reiniciar()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">
          <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>Importar otro fichero</button>
      </footer>
    </section>
    </div>
  </div>
</div>

<script data-fragment-script="gb-listings">
(function () {
  var factory = function () {
    return {
      paso: 1, cargando: false, validas: [], errores: [], total: 0, resultado: null,
      previsualizar: function () {
        var input = this.$refs.fichero;
        if (!input || !input.files.length) { gbToast('Selecciona primero un fichero CSV.', 'error'); return; }
        var file = input.files[0];
        if (file.size > 5 * 1024 * 1024) { gbToast('El fichero supera el máximo de 5 MB.', 'error'); return; }
        var self = this;
        var fd = new FormData();
        fd.append('fichero', file);
        self.cargando = true;
        gbPost('router.php?view=gb_listings&action=listing_import_preview', fd, function (j) {
          self.cargando = false;
          if (!j || j.ok === false) return;
          self.validas = j.validas || [];
          self.errores = j.errores || [];
          self.total   = j.total || (self.validas.length + self.errores.length);
          self.paso = 2;
          if (window.flIcons) flIcons();
        }).then(function () { self.cargando = false; });
      },
      confirmar: function () {
        if (!this.validas.length) return;
        var self = this;
        self.cargando = true;
        gbPost('router.php?view=gb_listings&action=listing_import_commit', { rows: JSON.stringify(self.validas) }, function (j) {
          self.cargando = false;
          if (!j) return;
          self.resultado = j;
          self.paso = 3;
          if (window.flIcons) flIcons();
        }).then(function () { self.cargando = false; });
      },
      reiniciar: function () {
        this.paso = 1; this.validas = []; this.errores = []; this.total = 0;
        this.resultado = null;
        var input = this.$refs.fichero;
        var pond = input && input._coreFilePondInstance;
        if (pond && typeof pond.removeFiles === 'function') pond.removeFiles();
        else if (input) input.value = '';
      }
    };
  };
  window.gbImportWizard = factory;
  window.crmAlpineFactory('gbImportWizard', factory);

  window.gbListingsOpenModal = function (id) {
    var modal = document.getElementById(id);
    if (!modal || !window.CorePines || typeof window.CorePines.openModal !== 'function') return;
    window.CorePines.openModal(modal, {
      initialFocus: id === 'gb-listing-create-modal' ? '[name="nombre"]' : '[data-core-pines-modal-dialog="1"]'
    });
    if (id === 'gb-listing-import-modal' && window.CoreFilePond && typeof window.CoreFilePond.remount === 'function') {
      var remount = function () {
        if (modal.isConnected) window.CoreFilePond.remount(modal);
      };
      if (typeof window.requestAnimationFrame === 'function') window.requestAnimationFrame(remount);
      else window.setTimeout(remount, 0);
    }
  };
  if (<?= $altaAbierto === 'true' ? 'true' : 'false' ?>) window.gbListingsOpenModal('gb-listing-create-modal');

  if (window.__gbListingsInit) return;
  window.__gbListingsInit = true;

  // Eliminar ficha (soft delete) con confirmación
  window.gbLstDelete = function (id, label) {
    gbConfirm('Se eliminará la ficha <strong>' + label + '</strong> (baja lógica: su historial se conserva y NO se toca nada en Google).', function () {
      gbPost('router.php?view=gb_listings&action=listing_delete', { id: id }, function (j) {
        if (j && j.ok !== false) {
          if (document.getElementById('gb-listings-region')) gbReload('#gb-listings-region');
          else if (window.htmx) htmx.ajax('GET', 'router.php?view=gb_listings', { target: '#main-content', swap: 'innerHTML' });
        }
      });
    }, { title: '¿Eliminar ficha?', okLabel: 'Sí, eliminar' });
  };
})();
</script>
