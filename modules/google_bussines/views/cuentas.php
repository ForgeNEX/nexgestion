<?php
/**
 * GOOGLE BUSINESS · Cuentas y conexiones (gb_cuentas).
 * Tabla de conexiones multi-cuenta (modo agencia): nombre, método (chip),
 * cuenta Google, cliente CRM, nº fichas vinculadas, estado (chip), salud del
 * token (gb_countdown_chip sobre token_expira) y último sync (gb_ago), con
 * toggle "agrupar por cliente". Wizard [Añadir conexión] en modal Alpine de
 * 2 pasos: 1) elegir método (3 tarjetas) 2) formulario según método — el
 * botón «Autorizar con Google» SIMULA el OAuth (cuenta conectada, token +60d).
 * Acciones por fila: sincronizar (cuenta_sync, simulado), reconectar
 * (cuenta_reconnect), editar (mismo modal) y eliminar (cuenta_delete, soft
 * delete con aviso de fichas vinculadas). Exportar vía cuenta_export.
 * ?partial=table re-renderiza solo #gb-cuentas-region (búsqueda sin perder foco).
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

$metodos  = gb_metodos_conexion();
$estados  = gb_estados_cuenta();
$clientes = gb_clients_options();

$urlFn = fn(array $over = [], array $remove = []) => gb_qs(['partial' => 'table'] + $over, $remove);

// ── Filtros → WHERE + chips (SIEMPRE deleted_at IS NULL, regla §9) ───────────
$where = 'c.deleted_at IS NULL'; $params = []; $chips = [];

$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (c.nombre LIKE ? OR c.google_email LIKE ? OR cl.name LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%");
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$estadoGet = trim((string)($_GET['estado'] ?? ''));
if ($estadoGet !== '' && isset($estados[$estadoGet])) {
    $where .= ' AND c.estado = ?'; $params[] = $estadoGet;
    $chips[] = ['k' => 'estado', 'label' => 'Estado: ' . $estados[$estadoGet]['label']];
}
$metodoGet = trim((string)($_GET['metodo'] ?? ''));
if ($metodoGet !== '' && isset($metodos[$metodoGet])) {
    $where .= ' AND c.metodo = ?'; $params[] = $metodoGet;
    $chips[] = ['k' => 'metodo', 'label' => 'Método: ' . $metodos[$metodoGet]['label']];
}
$clienteGet = (int)($_GET['cliente'] ?? 0);
if ($clienteGet > 0) {
    $where .= ' AND c.cliente_id = ?'; $params[] = $clienteGet;
    $chips[] = ['k' => 'cliente', 'label' => 'Cliente: ' . gb_client_name($clienteGet)];
}
$agrupar = ($_GET['g'] ?? '') === '1';

// ── Orden + paginación (solo en modo lista plana) ────────────────────────────
[$sortCol, $sortDir] = gb_sort(['nombre', 'metodo', 'cliente', 'fichas', 'estado', 'token', 'sync'], 'nombre', 'asc');
$sortMap = [
    'nombre' => 'c.nombre', 'metodo' => 'c.metodo', 'cliente' => 'cl.name',
    'fichas' => 'num_fichas', 'estado' => 'c.estado', 'token' => 'c.token_expira', 'sync' => 'c.ultimo_sync',
];
$orderBy = $sortMap[$sortCol] . ' ' . $sortDir;

$selectSql = "SELECT c.*, cl.name AS cliente_nombre,
                     (SELECT COUNT(*) FROM gb_listings l WHERE l.cuenta_id = c.id AND l.deleted_at IS NULL) AS num_fichas
                FROM gb_cuentas c
                LEFT JOIN clients cl ON cl.id = c.cliente_id
               WHERE $where";

$countSt = $pdo->prepare("SELECT COUNT(*) FROM gb_cuentas c LEFT JOIN clients cl ON cl.id = c.cliente_id WHERE $where");
$countSt->execute($params);
$total = (int)$countSt->fetchColumn();

if ($agrupar) {
    // Agrupado por cliente: todas las filas del filtro, sin paginar.
    $st = $pdo->prepare("$selectSql ORDER BY cl.name IS NULL, cl.name, c.nombre, c.id");
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    $page = 1; $lastPage = 1; $offset = 0; $perPage = max(1, $total);
} else {
    $perPage = gb_per_page();
    [$page, $lastPage, $offset] = gb_paginate($total, $perPage);
    $st = $pdo->prepare("$selectSql ORDER BY $orderBy, c.id LIMIT $perPage OFFSET $offset");
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
}

// ── KPIs (sobre el total sin filtrar) ────────────────────────────────────────
$kTotal   = (int)$pdo->query('SELECT COUNT(*) FROM gb_cuentas WHERE deleted_at IS NULL')->fetchColumn();
$kPorEst  = [];
foreach ($pdo->query("SELECT estado, COUNT(*) n FROM gb_cuentas WHERE deleted_at IS NULL GROUP BY estado")->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r0) {
    $kPorEst[$r0['estado']] = (int)$r0['n'];
}
$kFichas = (int)$pdo->query('SELECT COUNT(*) FROM gb_listings l JOIN gb_cuentas c ON c.id = l.cuenta_id AND c.deleted_at IS NULL WHERE l.deleted_at IS NULL')->fetchColumn();

// Filtros actuales → hidden del menú Exportar (mismos nombres que el listado)
$filtrosActuales = [];
foreach (['q', 'estado', 'metodo', 'cliente'] as $fk) {
    if (($v = trim((string)($_GET[$fk] ?? ''))) !== '') $filtrosActuales[$fk] = $v;
}

// ── Fragmentos de fila ───────────────────────────────────────────────────────
$filaHtml = function (array $c) use ($metodos, $estados): string {
    $id     = (int)$c['id'];
    $esMan  = $c['metodo'] === 'manual';
    $json   = s(json_encode([
        'id' => $id, 'nombre' => $c['nombre'], 'metodo' => $c['metodo'],
        'google_email' => $c['google_email'], 'cliente_id' => $c['cliente_id'],
        'grupo_ubicaciones' => $c['grupo_ubicaciones'], 'notas' => $c['notas'],
    ], JSON_UNESCAPED_UNICODE));
    $nombreJs = s(addslashes((string)$c['nombre']));
    $h  = '<tr class="border-b border-slate-100 hover:bg-indigo-50/40 transition-colors">';
    $h .= '<td class="px-3 py-2"><p class="font-semibold text-primary">' . s((string)$c['nombre']) . '</p>'
        . (!empty($c['notas']) ? '<p class="text-[11px] text-secondary truncate max-w-[220px]" title="' . s((string)$c['notas']) . '">' . s((string)$c['notas']) . '</p>' : '')
        . '</td>';
    $h .= '<td class="px-3 py-2 whitespace-nowrap">' . gb_type_chip($c['metodo'], $metodos) . '</td>';
    $h .= '<td class="px-3 py-2">' . (!empty($c['google_email'])
            ? '<p class="text-[12.5px] text-primary">' . s((string)$c['google_email']) . '</p>'
              . (!empty($c['grupo_ubicaciones']) ? '<p class="text-[10.5px] text-secondary">Grupo: ' . s((string)$c['grupo_ubicaciones']) . '</p>' : '')
            : '<span class="text-secondary text-xs">—</span>') . '</td>';
    $h .= '<td class="px-3 py-2 whitespace-nowrap">' . (!empty($c['cliente_nombre'])
            ? '<span class="inline-flex items-center gap-1.5 text-[12px] font-medium text-primary">' . gb_avatar((string)$c['cliente_nombre'], 'w-5 h-5') . s((string)$c['cliente_nombre']) . '</span>'
            : '<span class="text-secondary text-xs">—</span>') . '</td>';
    $h .= '<td class="px-3 py-2 text-center"><span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-slate-100 border border-slate-200 text-[11px] font-semibold text-slate-700">'
        . '<i data-lucide="map-pin" class="w-3 h-3 text-indigo-500"></i>' . (int)$c['num_fichas'] . '</span></td>';
    $h .= '<td class="px-3 py-2 whitespace-nowrap">' . gb_badge($estados, (string)$c['estado']) . '</td>';
    $h .= '<td class="px-3 py-2 whitespace-nowrap">' . ($esMan ? '<span class="text-secondary text-xs" title="Las conexiones manuales no usan token">—</span>' : gb_countdown_chip($c['token_expira'])) . '</td>';
    $h .= '<td class="px-3 py-2 whitespace-nowrap text-[12px] text-secondary" title="' . s(gb_datetime_es($c['ultimo_sync'])) . '">' . s($esMan ? '—' : gb_ago($c['ultimo_sync'])) . '</td>';
    $h .= '<td class="px-3 py-2 text-right whitespace-nowrap">';
    if (!$esMan) {
        $h .= '<button type="button" onclick="gbCuentaSync(' . $id . ', \'' . $nombreJs . '\')" title="Sincronizar ahora (simulado)"
                 class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300"><i data-lucide="refresh-ccw" class="w-3.5 h-3.5"></i></button> ';
        $reconCls = $c['estado'] === 'expirada'
            ? 'border-amber-300 bg-amber-50 text-amber-600 hover:text-amber-700'
            : 'border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300';
        $h .= '<button type="button" onclick="gbCuentaReconnect(' . $id . ', \'' . $nombreJs . '\')" title="Reconectar / renovar token (simulado)"
                 class="inline-flex items-center justify-center w-7 h-7 rounded-lg border ' . $reconCls . '"><i data-lucide="plug-zap" class="w-3.5 h-3.5"></i></button> ';
    }
    $h .= '<button type="button" data-gb-cuenta-edit=\'' . $json . '\' title="Editar conexión"
             class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button> ';
    $h .= '<button type="button" onclick="gbCuentaDelete(' . $id . ', \'' . $nombreJs . '\', ' . (int)$c['num_fichas'] . ')" title="Eliminar"
             class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-red-600 hover:border-red-300"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>';
    $h .= '</td></tr>';
    return $h;
};

// ── Región de resultados ─────────────────────────────────────────────────────
ob_start(); ?>
<div id="gb-cuentas-region" data-url="<?= s($urlFn()) ?>">
  <?= gb_kpis([
      ['label' => 'Conexiones',       'value' => $kTotal,                     'color' => 'indigo',  'icon' => 'plug-zap',       'url' => $urlFn(['p' => 1], ['q', 'estado', 'metodo', 'cliente'])],
      ['label' => 'Conectadas',       'value' => $kPorEst['conectada'] ?? 0,  'color' => 'emerald', 'icon' => 'check-circle-2', 'url' => $urlFn(['estado' => 'conectada', 'p' => 1], [])],
      ['label' => 'Token caducado',   'value' => $kPorEst['expirada'] ?? 0,   'color' => 'amber',   'icon' => 'timer-off',      'url' => $urlFn(['estado' => 'expirada', 'p' => 1], [])],
      ['label' => 'Manuales',         'value' => $kPorEst['manual'] ?? 0,     'color' => 'sky',     'icon' => 'hand',           'url' => $urlFn(['estado' => 'manual', 'p' => 1], [])],
      ['label' => 'Fichas vinculadas','value' => $kFichas,                    'color' => 'violet',  'icon' => 'map-pin',        'sub' => 'en todas las conexiones'],
  ], '#gb-cuentas-region', 'outerHTML') ?>

  <?= gb_chips($chips, $urlFn, '#gb-cuentas-region', 'router.php?view=gb_cuentas') ?>

  <p class="text-[12px] text-secondary mb-2"><?= $total ?> conexi<?= $total === 1 ? 'ón' : 'ones' ?> en el resultado<?= $agrupar ? ' · agrupadas por cliente' : '' ?></p>

  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-[13px]">
        <thead class="bg-slate-50 border-b border-slate-200"><tr>
          <?php if ($agrupar): ?>
            <?= gb_th_plain('Conexión') . gb_th_plain('Método') . gb_th_plain('Cuenta Google') . gb_th_plain('Cliente CRM') ?>
            <?= gb_th_plain('Fichas', 'center') . gb_th_plain('Estado') . gb_th_plain('Salud token') . gb_th_plain('Último sync') ?>
          <?php else: ?>
            <?= gb_th('nombre', 'Conexión', $sortCol, $sortDir, $urlFn, '#gb-cuentas-region') ?>
            <?= gb_th('metodo', 'Método', $sortCol, $sortDir, $urlFn, '#gb-cuentas-region') ?>
            <?= gb_th_plain('Cuenta Google') ?>
            <?= gb_th('cliente', 'Cliente CRM', $sortCol, $sortDir, $urlFn, '#gb-cuentas-region') ?>
            <?= gb_th('fichas', 'Fichas', $sortCol, $sortDir, $urlFn, '#gb-cuentas-region') ?>
            <?= gb_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#gb-cuentas-region') ?>
            <?= gb_th('token', 'Salud token', $sortCol, $sortDir, $urlFn, '#gb-cuentas-region') ?>
            <?= gb_th('sync', 'Último sync', $sortCol, $sortDir, $urlFn, '#gb-cuentas-region') ?>
          <?php endif; ?>
          <?= gb_th_plain('Acciones', 'right') ?>
        </tr></thead>
        <tbody>
          <?php if (!$rows): ?>
            <?= gb_empty(9, 'No hay conexiones que coincidan con los filtros. Crea la primera con «Añadir conexión».', 'plug-zap') ?>
          <?php elseif ($agrupar): ?>
            <?php
            $grupos = [];
            foreach ($rows as $r) $grupos[$r['cliente_nombre'] ?? ''][] = $r;
            foreach ($grupos as $gNombre => $gRows):
                $gFichas = array_sum(array_map(fn($x) => (int)$x['num_fichas'], $gRows)); ?>
            <tr class="bg-indigo-50/60 border-b border-indigo-100">
              <td colspan="9" class="px-3 py-1.5">
                <span class="inline-flex items-center gap-2 text-[12px] font-semibold text-indigo-800">
                  <?php if ($gNombre !== ''): ?>
                    <?= gb_avatar($gNombre, 'w-5 h-5') ?><?= s($gNombre) ?>
                  <?php else: ?>
                    <i data-lucide="user-x" class="w-3.5 h-3.5 text-slate-400"></i><span class="text-slate-500">Sin cliente asignado</span>
                  <?php endif; ?>
                  <span class="text-[10.5px] font-medium text-indigo-500"><?= count($gRows) ?> conexi<?= count($gRows) === 1 ? 'ón' : 'ones' ?> · <?= $gFichas ?> ficha<?= $gFichas === 1 ? '' : 's' ?></span>
                </span>
              </td>
            </tr>
            <?php foreach ($gRows as $r) echo $filaHtml($r); ?>
            <?php endforeach; ?>
          <?php else: ?>
            <?php foreach ($rows as $r) echo $filaHtml($r); ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    <?php if (!$agrupar) echo gb_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#gb-cuentas-region', 'conexiones'); ?>
  </div>
</div>
<?php
$regionHtml = ob_get_clean();
if ($partial) { echo $regionHtml; return; }

echo gb_flash_toast($flash) . gb_saved_toast();
?>
<div data-module-root="google_bussines" x-data="gbCuentasWizard()"
     @gb-cuenta-edit.window="editar($event.detail)" @gb-wizard-close.window="cerrar()">
  <style>[x-cloak]{display:none !important}</style>
  <?php
  echo gb_page_header('plug-zap', 'Cuentas y conexiones',
      'Conecta una o muchas cuentas de Google Business Profile: API OAuth, acceso de agencia o gestión manual asistida',
      '<button type="button" @click="nuevo()"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-900 bg-slate-900 text-white text-[12.5px] font-semibold hover:bg-slate-700 transition-colors">
         <i data-lucide="plus" class="w-3.5 h-3.5"></i>Añadir conexión</button>'
      . gb_export_menu('router.php?view=gb_cuentas&action=cuenta_export', $filtrosActuales));
  ?>

  <!-- Barra de búsqueda + filtros (FUERA de la región: no pierde el foco) -->
  <form id="gb-cuentas-filters" hx-get="router.php?view=gb_cuentas" hx-target="#gb-cuentas-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="view" value="gb_cuentas">
    <input type="hidden" name="partial" value="table">
    <div class="relative flex-1 min-w-[220px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar conexión, email de Google o cliente…"
             style="padding-left:2.25rem"
             class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pr-3">
    </div>
    <select name="estado" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Estado: todos</option>
      <?php foreach ($estados as $k => $e): ?>
      <option value="<?= s($k) ?>" <?= $estadoGet === $k ? 'selected' : '' ?>><?= s($e['label']) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="metodo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Método: todos</option>
      <?php foreach ($metodos as $k => $m): ?>
      <option value="<?= s($k) ?>" <?= $metodoGet === $k ? 'selected' : '' ?>><?= s($m['label']) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="cliente" class="rounded-lg border border-slate-300 px-2 py-1.5 text-[12.5px] max-w-[180px]">
      <option value="">Cliente: todos</option>
      <?php foreach ($clientes as $cid => $cname): ?>
      <option value="<?= (int)$cid ?>" <?= $clienteGet === (int)$cid ? 'selected' : '' ?>><?= s((string)$cname) ?></option>
      <?php endforeach; ?>
    </select>
    <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> inline-flex items-center gap-1.5">
      <input type="checkbox" name="g" value="1" <?= $agrupar ? 'checked' : '' ?> class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      Agrupar por cliente
    </label>
  </form>

  <?= $regionHtml ?>

  <!-- ── Wizard "Añadir conexión" (modal Alpine 2 pasos) ─────────────────── -->
  <div x-show="open" x-cloak class="fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto"
       @keydown.escape.window="cerrar()">
    <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-2xl my-8" @click.outside="cerrar()">
      <div class="flex items-center justify-between px-5 py-3.5 border-b border-slate-100">
        <div class="flex items-center gap-2">
          <span class="w-8 h-8 rounded-lg bg-indigo-50 border border-indigo-100 flex items-center justify-center">
            <i data-lucide="plug-zap" class="w-4 h-4 text-indigo-600"></i></span>
          <div>
            <p class="text-[14px] font-bold text-primary" x-text="editId ? 'Editar conexión' : 'Añadir conexión'"></p>
            <p class="text-[11px] text-secondary" x-text="step === 1 ? 'Paso 1 de 2 · Elige cómo quieres conectar' : 'Paso 2 de 2 · Datos de la conexión'"></p>
          </div>
        </div>
        <button type="button" @click="cerrar()" class="w-7 h-7 rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-600 flex items-center justify-center">✕</button>
      </div>

      <!-- Paso 1 · método -->
      <div x-show="step === 1" class="p-5 grid grid-cols-1 sm:grid-cols-3 gap-3">
        <?php
        $descMetodos = [
            'oauth'   => 'Conexión directa con la API oficial de Google Business Profile con tu propia cuenta. Sincronización automática de datos, reseñas y métricas.',
            'agencia' => 'Acceso como administrador o agencia a un grupo de ubicaciones de tus clientes. Ideal para gestionar muchas fichas desde una sola cuenta.',
            'manual'  => 'Sin conexión con Google: gestiona todo desde el CRM y aplica los cambios a mano con el checklist de tareas pendientes.',
        ];
        foreach ($metodos as $mk => $m): $mc = gb_color_classes($m['color']); ?>
        <button type="button" @click="elegir('<?= s($mk) ?>')"
                class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?> group">
          <span class="w-9 h-9 rounded-lg border flex items-center justify-center mb-2 <?= s($mc['badge']) ?>">
            <i data-lucide="<?= s($m['icon']) ?>" class="w-4.5 h-4.5" style="width:18px;height:18px"></i></span>
          <p class="text-[13px] font-bold text-primary group-hover:text-indigo-700"><?= s($m['label']) ?></p>
          <p class="text-[11px] text-secondary mt-1 leading-snug"><?= s($descMetodos[$mk]) ?></p>
        </button>
        <?php endforeach; ?>
      </div>

      <!-- Paso 2 · formulario según método -->
      <form x-show="step === 2" id="gb-cuenta-form" class="p-5 space-y-3.5" autocomplete="off">
        <input type="hidden" name="id" :value="editId">
        <input type="hidden" name="metodo" :value="metodo">
        <div class="flex items-center justify-between">
          <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>">
            <i data-lucide="workflow" class="w-3.5 h-3.5 text-indigo-500"></i>
            Método: <span x-text="{oauth:'API oficial (OAuth)',agencia:'Administrador / Agencia',manual:'Manual / asistida'}[metodo] || metodo"></span>
          </span>
          <button type="button" x-show="!editId" @click="step = 1" class="text-[11.5px] text-indigo-600 hover:underline">← Cambiar método</button>
        </div>

        <div>
          <?= gb_label('Nombre de la conexión', true) ?>
          <input type="text" name="nombre" maxlength="120" placeholder="p. ej. Agencia · Cuentas Sevilla"
                 class="<?= s(gb_input_cls([], 'nombre')) ?>">
          <p data-err-for="nombre" class="text-[11px] text-red-600 mt-1"></p>
        </div>

        <div x-show="metodo !== 'manual'" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <?= gb_label('Cuenta de Google (email)', true) ?>
            <input type="email" name="google_email" placeholder="negocio@gmail.com" class="<?= s(gb_input_cls([], 'google_email')) ?>">
            <p data-err-for="google_email" class="text-[11px] text-red-600 mt-1"></p>
          </div>
          <div>
            <?= gb_label('Grupo de ubicaciones') ?>
            <input type="text" name="grupo_ubicaciones" placeholder="p. ej. Clientes Andalucía" class="<?= s(gb_input_cls([], 'grupo_ubicaciones')) ?>">
            <p class="text-[10.5px] text-slate-400 mt-1">Opcional · location group del modo agencia.</p>
          </div>
        </div>

        <div>
          <?= gb_label('Cliente del CRM') ?>
          <select name="cliente_id" class="<?= s(gb_input_cls([], 'cliente_id')) ?>">
            <option value="">— Sin cliente asignado —</option>
            <?php foreach ($clientes as $cid => $cname): ?>
            <option value="<?= (int)$cid ?>"><?= s((string)$cname) ?></option>
            <?php endforeach; ?>
          </select>
          <p data-err-for="cliente_id" class="text-[11px] text-red-600 mt-1"></p>
        </div>

        <div>
          <?= gb_label('Notas') ?>
          <textarea name="notas" rows="2" placeholder="Notas internas de la conexión…" class="<?= s(gb_input_cls([], 'notas')) ?>"></textarea>
        </div>

        <div x-show="metodo !== 'manual' && !editId" class="rounded-lg bg-sky-50 border border-sky-200 px-3 py-2 text-[11.5px] text-sky-800 flex items-start gap-2">
          <i data-lucide="info" class="w-3.5 h-3.5 mt-0.5 shrink-0"></i>
          <span>Al pulsar «Autorizar con Google» se simula el consentimiento OAuth del entorno de demostración: la cuenta quedará <strong>conectada</strong> con un token válido durante 60 días.</span>
        </div>

        <div class="flex justify-end gap-2 pt-1">
          <button type="button" @click="cerrar()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <!-- manual: guardar directo · oauth/agencia nueva: autorizar · edición: guardar (+ re-autorizar opcional) -->
          <button type="submit" x-show="metodo === 'manual' || editId > 0"
                  class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-900 text-white text-[12.5px] font-semibold hover:bg-slate-700">
            <i data-lucide="save" class="w-3.5 h-3.5"></i><span x-text="editId ? 'Guardar cambios' : 'Crear conexión manual'"></span>
          </button>
          <button type="submit" name="autorizar" value="1" x-show="metodo !== 'manual'"
                  class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-indigo-600 text-white text-[12.5px] font-semibold hover:bg-indigo-500">
            <i data-lucide="key-round" class="w-3.5 h-3.5"></i><span x-text="editId ? 'Guardar y re-autorizar' : 'Autorizar con Google'"></span>
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<?= gb_shared_js() ?>
<script data-fragment-script="gb-cuentas">
// Factoría del wizard (SIEMPRE redefinible: Alpine la evalúa en cada carga/swap)
window.gbCuentasWizard = function () {
  return {
    open: false, step: 1, metodo: '', editId: 0,
    nuevo() { this.editId = 0; this.metodo = ''; this.step = 1; this.open = true; this.resetForm(); },
    elegir(m) {
      this.metodo = m; this.step = 2;
      this.$nextTick(function () {
        var f = document.getElementById('gb-cuenta-form');
        var i = f && f.querySelector('[name=nombre]');
        if (i) i.focus();
      });
    },
    editar(c) {
      this.editId = parseInt(c.id, 10) || 0; this.metodo = c.metodo || 'manual';
      this.step = 2; this.open = true;
      this.$nextTick(function () {
        var f = document.getElementById('gb-cuenta-form');
        if (!f) return;
        ['nombre', 'google_email', 'grupo_ubicaciones', 'notas', 'cliente_id'].forEach(function (k) {
          var el = f.querySelector('[name="' + k + '"]');
          if (el) el.value = c[k] === null || c[k] === undefined ? '' : c[k];
        });
        f.querySelectorAll('[data-err-for]').forEach(function (el) { el.textContent = ''; });
      });
    },
    resetForm() {
      var f = document.getElementById('gb-cuenta-form');
      if (f) { f.reset(); f.querySelectorAll('[data-err-for]').forEach(function (el) { el.textContent = ''; }); }
    },
    cerrar() { this.open = false; }
  };
};

(function () {
  if (window.__gbCuentasInit) return;
  window.__gbCuentasInit = true;

  var ACTION = function (a) { return 'router.php?view=gb_cuentas&action=' + a; };

  // Envío del wizard (delegado en document: sobrevive a los swaps de HTMX)
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f || f.id !== 'gb-cuenta-form') return;
    e.preventDefault();
    var fd = new FormData(f);
    if (e.submitter && e.submitter.name) fd.append(e.submitter.name, e.submitter.value || '1');
    f.querySelectorAll('[data-err-for]').forEach(function (el) { el.textContent = ''; });
    gbPost(ACTION('cuenta_save'), fd, function (j) {
      if (j && j.errors) {
        Object.keys(j.errors).forEach(function (k) {
          var el = f.querySelector('[data-err-for="' + k + '"]');
          if (el) el.textContent = j.errors[k];
        });
        return;
      }
      if (j && j.ok !== false) {
        window.dispatchEvent(new CustomEvent('gb-wizard-close'));
        gbReload('#gb-cuentas-region');
      }
    });
  });

  // Editar: el botón de la fila lleva la fila serializada en data-gb-cuenta-edit
  document.addEventListener('click', function (e) {
    var btn = e.target.closest ? e.target.closest('[data-gb-cuenta-edit]') : null;
    if (!btn) return;
    try {
      var c = JSON.parse(btn.getAttribute('data-gb-cuenta-edit'));
      window.dispatchEvent(new CustomEvent('gb-cuenta-edit', { detail: c }));
    } catch (err) { console.error('gb-cuenta-edit', err); }
  });

  window.gbCuentaSync = function (id, nombre) {
    gbPost(ACTION('cuenta_sync'), { id: id }, function (j) {
      if (j && j.ok !== false) gbReload('#gb-cuentas-region');
    });
  };

  window.gbCuentaReconnect = function (id, nombre) {
    gbConfirm('Se renovará la autorización de <strong>' + nombre + '</strong> con Google (OAuth simulado): el token quedará válido 60 días más.', function () {
      gbPost(ACTION('cuenta_reconnect'), { id: id }, function (j) {
        if (j && j.ok !== false) gbReload('#gb-cuentas-region');
      });
    }, { danger: false, title: '¿Reconectar cuenta?', okLabel: 'Sí, reconectar' });
  };

  window.gbCuentaDelete = function (id, nombre, nFichas) {
    var aviso = nFichas > 0
      ? '<br><br><span class="text-red-600 font-semibold">Atención:</span> tiene <strong>' + nFichas + ' ficha' + (nFichas === 1 ? '' : 's') + '</strong> vinculada' + (nFichas === 1 ? '' : 's') + ' que se archivará' + (nFichas === 1 ? '' : 'n') + ' con ella.'
      : '';
    gbConfirm('Se eliminará la conexión <strong>' + nombre + '</strong> (baja lógica: el historial se conserva).' + aviso, function () {
      gbPost(ACTION('cuenta_delete'), { id: id }, function (j) {
        if (j && j.ok !== false) gbReload('#gb-cuentas-region');
      });
    }, { title: '¿Eliminar conexión?', okLabel: 'Sí, eliminar' });
  };
})();
</script>
