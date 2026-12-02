<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../includes/alert_helper.php';
require_once dirname(__DIR__, 2) . '/proveedores/includes/ui_toolbar.php';
$flash  = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$userId = (int)($_SESSION['user_id'] ?? 0);
// El esquema se crea/migra en el paso de instalación (db/install + db/migrate);
// esta pantalla nunca repara estructuras en tiempo de ejecución.

// KPIs
$kpiTotal = $kpiNormal = $kpiBajoMin = $kpiAgotado = $kpiValor = 0;
try {
    $st = $pdo->query('SELECT COUNT(*) FROM inv_stock');                                                              $kpiTotal   = (int)$st->fetchColumn();
    $st = $pdo->query('SELECT COUNT(*) FROM inv_stock WHERE stock_actual > stock_minimo AND stock_minimo > 0');       $kpiNormal  = (int)$st->fetchColumn();
    $st = $pdo->query('SELECT COUNT(*) FROM inv_stock WHERE stock_actual <= stock_minimo AND stock_actual > 0 AND stock_minimo > 0'); $kpiBajoMin = (int)$st->fetchColumn();
    $st = $pdo->query('SELECT COUNT(*) FROM inv_stock WHERE stock_actual <= 0');                                      $kpiAgotado = (int)$st->fetchColumn();
    $st = $pdo->query('SELECT COALESCE(SUM(s.stock_actual * pp.precio_compra),0) FROM inv_stock s JOIN prov_proveedor_producto pp ON pp.producto_id = s.producto_id AND pp.proveedor_id = s.proveedor_habitual_id'); $kpiValor = (float)($st->fetchColumn() ?: 0);
} catch (Throwable $e) {}

// Filtros y paginación (con soporte de filtros guardados)
nx_toolbar_apply_saved($pdo, 'inv_panel');
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;
$offset  = ($page - 1) * $perPage;
$search  = trim($_GET['search'] ?? '');
$fStatus = trim($_GET['estado_stock'] ?? '');
$fCat    = trim($_GET['categoria'] ?? '');
$fProv   = (int)($_GET['proveedor_id'] ?? 0);
$fUbi    = (int)($_GET['ubicacion_id'] ?? 0);
$fEtiq   = array_filter(array_map('intval', (array)($_GET['etiquetas'] ?? [])));
$sort    = trim($_GET['sort'] ?? '');
$dir     = strtolower(trim($_GET['dir'] ?? 'asc')) === 'desc' ? 'DESC' : 'ASC';

// Subquery: proveedor preferido del catálogo (favorito > primero disponible)
// Se usa como fallback cuando inv_stock no tiene proveedor_habitual_id configurado
$sqPpFav = "(SELECT producto_id,
              COALESCE(MAX(CASE WHEN favorito=1 THEN proveedor_id END), MIN(proveedor_id)) AS proveedor_id,
              COALESCE(MAX(CASE WHEN favorito=1 THEN stock_minimo  END), MIN(stock_minimo))  AS stock_minimo,
              COALESCE(MAX(CASE WHEN favorito=1 THEN precio_compra END), MIN(precio_compra)) AS precio_compra
           FROM prov_proveedor_producto
           WHERE disponibilidad != 'descatalogado'
           GROUP BY producto_id) pp_fav";

$where  = ['p.activo = 1']; // Solo productos activos del catálogo
$params = [];
if ($search !== '') {
    $like = '%' . $search . '%';
    $where[] = '(p.nombre LIKE ? OR p.codigo LIKE ?)';
    array_push($params, $like, $like);
}
if ($fCat  !== '') { $where[] = 'p.categoria = ?'; $params[] = $fCat; }
if ($fProv > 0)    { $where[] = 'COALESCE(s.proveedor_habitual_id, pp_fav.proveedor_id) = ?'; $params[] = $fProv; }
if ($fUbi  > 0)    { $where[] = 's.ubicacion_id = ?'; $params[] = $fUbi; }
if ($fEtiq) {
    $ph = implode(',', array_fill(0, count($fEtiq), '?'));
    $where[] = "p.id IN (SELECT producto_id FROM prov_producto_etiquetas WHERE etiqueta_id IN ({$ph}))";
    foreach ($fEtiq as $e) $params[] = $e;
}
if ($fStatus === 'normal')      { $where[] = 'COALESCE(s.stock_actual,0) > COALESCE(s.stock_minimo,0) AND COALESCE(s.stock_minimo,0) > 0'; }
elseif ($fStatus === 'bajo')    { $where[] = 'COALESCE(s.stock_actual,0) <= COALESCE(s.stock_minimo,0) AND COALESCE(s.stock_actual,0) > 0 AND COALESCE(s.stock_minimo,0) > 0'; }
elseif ($fStatus === 'agotado') { $where[] = 'COALESCE(s.stock_actual,0) <= 0 AND s.id IS NOT NULL'; }
elseif ($fStatus === 'sin_stock'){ $where[] = 's.id IS NULL'; }

$whereSql = 'WHERE ' . implode(' AND ', $where);

// Ordenación por columna (whitelist)
$sortMap = ['producto' => 'p.nombre', 'codigo' => 'p.codigo', 'categoria' => 'p.categoria',
            'proveedor' => 'pv.nombre', 'stock' => 's.stock_actual', 'minimo' => 'stock_minimo', 'coste' => 'precio_coste'];
$orderSql = isset($sortMap[$sort]) ? $sortMap[$sort] . ' ' . $dir : '(s.id IS NULL) ASC, s.stock_actual ASC, p.nombre ASC';

$totalRows = 0;
$rows      = [];
try {
    $st = $pdo->prepare(
        "SELECT COUNT(*) FROM prov_productos p
         LEFT JOIN inv_stock s ON s.producto_id = p.id
         LEFT JOIN {$sqPpFav} ON pp_fav.producto_id = p.id
         {$whereSql}"
    );
    $st->execute($params);
    $totalRows = (int)$st->fetchColumn();

    $st = $pdo->prepare(
        "SELECT p.id, p.nombre, p.codigo, p.categoria, p.unidad_medida,
                COALESCE(s.stock_actual, 0) AS stock_actual,
                COALESCE(s.stock_minimo, COALESCE(pp_fav.stock_minimo, 0)) AS stock_minimo,
                s.stock_maximo, s.updated_at AS stock_updated,
                COALESCE(s.proveedor_habitual_id, pp_fav.proveedor_id) AS proveedor_habitual_id,
                pv.nombre AS proveedor_nombre,
                COALESCE(pp.precio_compra, pp_fav.precio_compra) AS precio_coste,
                last_e.created_at AS ultima_entrada,
                last_s.created_at AS ultima_salida,
                CASE WHEN s.id IS NULL THEN 1 ELSE 0 END AS sin_stock
         FROM prov_productos p
         LEFT JOIN inv_stock s ON s.producto_id = p.id
         LEFT JOIN {$sqPpFav} ON pp_fav.producto_id = p.id
         LEFT JOIN prov_proveedores pv ON pv.id = COALESCE(s.proveedor_habitual_id, pp_fav.proveedor_id)
         LEFT JOIN prov_proveedor_producto pp
                ON pp.producto_id = p.id
               AND pp.proveedor_id = COALESCE(s.proveedor_habitual_id, pp_fav.proveedor_id)
         LEFT JOIN (SELECT producto_id, MAX(created_at) AS created_at FROM inv_movimientos WHERE tipo='entrada' GROUP BY producto_id) last_e ON last_e.producto_id = p.id
         LEFT JOIN (SELECT producto_id, MAX(created_at) AS created_at FROM inv_movimientos WHERE tipo='salida'  GROUP BY producto_id) last_s ON last_s.producto_id = p.id
         {$whereSql}
         ORDER BY {$orderSql}
         LIMIT {$perPage} OFFSET {$offset}"
    );
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

$pages = max(1, (int)ceil($totalRows / $perPage));

// Catálogos para los filtros y modales
$categorias  = [];
$proveedores = [];
$ubicaciones = [];
$etiquetas   = [];
$allProducts = []; // Todos los productos del catálogo para los selects de los modales
try {
    $st = $pdo->query("SELECT DISTINCT categoria FROM prov_productos WHERE categoria IS NOT NULL AND categoria != '' AND activo=1 ORDER BY categoria");
    $categorias = $st->fetchAll(PDO::FETCH_COLUMN);
    $st = $pdo->query("SELECT id, nombre FROM prov_proveedores WHERE estado = 'activo' ORDER BY nombre");
    $proveedores = $st->fetchAll(PDO::FETCH_ASSOC);
    $ubicaciones = $pdo->query('SELECT id, nombre FROM inv_ubicaciones WHERE activo = 1 ORDER BY nombre')->fetchAll(PDO::FETCH_ASSOC);
    $etiquetas   = $pdo->query('SELECT * FROM prov_etiquetas ORDER BY orden ASC, nombre ASC')->fetchAll(PDO::FETCH_ASSOC);
    // Lista completa de productos activos para los modales (sin paginación)
    $st = $pdo->query('SELECT p.id, p.nombre, p.codigo FROM prov_productos p WHERE p.activo = 1 ORDER BY p.nombre');
    $allProducts = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}
$qsActual = $_GET; unset($qsActual['view'], $qsActual['page']);

$baseUrl = 'router.php?view=inventario_panel';

function inv_badge_stock(float $actual, float $minimo): string {
    if ($actual <= 0)                      return '<span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-medium text-red-700 bg-red-500/10">Agotado</span>';
    if ($minimo > 0 && $actual <= $minimo) return '<span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-medium text-amber-700 bg-amber-500/10">Bajo mínimo</span>';
    return '<span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-medium text-emerald-700 bg-emerald-500/10">Normal</span>';
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Panel de Inventario';
    $moduleHeroDescription = 'Gestión operativa de Panel de Inventario.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div data-module-root="inventario" class="space-y-5 p-4">

<?php if ($flash): ?>
<div class="rounded-md px-4 py-2.5 text-sm <?php echo ($flash['ok'] ?? false) ? 'text-emerald-700 bg-emerald-500/10 border border-emerald-500/20' : 'text-red-700 bg-red-500/10 border border-red-500/20'; ?>">
    <?php echo htmlspecialchars($flash['ok'] ? ($flash['message'] ?? 'OK') : ($flash['error'] ?? 'Error'), ENT_QUOTES); ?>
</div>
<?php endif; ?>

<!-- KPIs (clicables → lista filtrada) -->
<div class="grid grid-cols-2 sm:grid-cols-4 xl:grid-cols-5 gap-3">
    <a hx-get="<?php echo s(nx_qs('inventario_panel', [])); ?>" hx-target="#main-content" hx-push-url="true"
       class="rounded-md border border-secondary/15 bg-surface px-4 py-3 cursor-pointer hover:border-tertiary/40 transition-colors block">
        <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Referencias</p>
        <p class="text-3xl font-display font-bold text-primary mt-1"><?php echo $kpiTotal; ?></p>
    </a>
    <a hx-get="<?php echo s(nx_qs('inventario_panel', ['estado_stock' => 'normal'])); ?>" hx-target="#main-content" hx-push-url="true"
       class="rounded-md border border-emerald-500/20 bg-emerald-500/5 px-4 py-3 cursor-pointer hover:border-emerald-500/50 transition-colors block">
        <p class="label-mono text-[10px] text-emerald-700 uppercase tracking-[0.16em]">Normal</p>
        <p class="text-3xl font-display font-bold text-emerald-700 mt-1"><?php echo $kpiNormal; ?></p>
    </a>
    <a hx-get="<?php echo s(nx_qs('inventario_panel', ['estado_stock' => 'bajo'])); ?>" hx-target="#main-content" hx-push-url="true"
       class="rounded-md border border-amber-500/20 bg-amber-500/5 px-4 py-3 cursor-pointer hover:border-amber-500/50 transition-colors block">
        <p class="label-mono text-[10px] text-amber-700 uppercase tracking-[0.16em]">Bajo mínimo</p>
        <p class="text-3xl font-display font-bold text-amber-700 mt-1"><?php echo $kpiBajoMin; ?></p>
    </a>
    <a hx-get="<?php echo s(nx_qs('inventario_panel', ['estado_stock' => 'agotado'])); ?>" hx-target="#main-content" hx-push-url="true"
       class="rounded-md border border-red-500/20 bg-red-500/5 px-4 py-3 cursor-pointer hover:border-red-500/50 transition-colors block">
        <p class="label-mono text-[10px] text-red-700 uppercase tracking-[0.16em]">Agotados</p>
        <p class="text-3xl font-display font-bold text-red-700 mt-1"><?php echo $kpiAgotado; ?></p>
    </a>
    <div class="rounded-md border border-secondary/15 bg-surface px-4 py-3 col-span-2 xl:col-span-1">
        <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Valor estimado</p>
        <p class="text-2xl font-display font-bold text-primary mt-1"><?php echo number_format($kpiValor, 2, ',', '.'); ?> €</p>
    </div>
</div>

<!-- ── Barra unificada: búsqueda + Filtros ▾ + Exportar ▾ + acciones ───────── -->
<?php
$extraBotones = '<button type="button" onclick="document.getElementById(\'inv-modal-entrada\').classList.remove(\'hidden\')" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-md border border-emerald-500/30 text-emerald-700 label-mono text-[10px]"><i data-core-icon="arrow-up" class="w-4 h-4"></i> Entrada</button>'
    . '<button type="button" onclick="document.getElementById(\'inv-modal-salida\').classList.remove(\'hidden\')" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-md border border-red-500/30 text-red-700 label-mono text-[10px]"><i data-core-icon="arrow-down" class="w-4 h-4"></i> Salida</button>'
    . '<button type="button" onclick="document.getElementById(\'inv-modal-ajuste\').classList.remove(\'hidden\')" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-md border border-secondary/30 text-secondary label-mono text-[10px]"><i data-core-icon="sliders-horizontal" class="w-4 h-4"></i> Ajuste</button>'
    . '<a hx-get="router.php?view=inventario_alertas" hx-target="#main-content" hx-push-url="true" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] cursor-pointer"><i data-core-icon="bell" class="w-4 h-4"></i> Alertas'
    . (($kpiBajoMin + $kpiAgotado) > 0 ? ' <span class="ml-1 inline-flex items-center justify-center h-4 w-4 rounded-full bg-red-500 text-white text-[9px]">' . ($kpiBajoMin + $kpiAgotado) . '</span>' : '')
    . '</a>';

nx_toolbar([
    'id'     => 'inv-panel',
    'view'   => 'inventario_panel',
    'vista'  => 'inv_panel',
    'search' => ['name' => 'search', 'value' => $search, 'placeholder' => 'Buscar producto o código...'],
    'fields' => [
        ['type' => 'select', 'name' => 'estado_stock', 'label' => 'Estado de stock', 'value' => $fStatus,
         'options' => [
             ['value' => 'normal',    'label' => 'Normal',               'count' => $kpiNormal],
             ['value' => 'bajo',      'label' => 'Bajo mínimo',          'count' => $kpiBajoMin],
             ['value' => 'agotado',   'label' => 'Agotado',              'count' => $kpiAgotado],
             ['value' => 'sin_stock', 'label' => 'Sin ficha de stock'],
         ], 'all_label' => 'Todos los estados'],
        ['type' => 'select', 'name' => 'categoria', 'label' => 'Categoría', 'value' => $fCat,
         'options' => array_combine($categorias, $categorias) ?: [], 'all_label' => 'Todas las categorías'],
        ['type' => 'select', 'name' => 'ubicacion_id', 'label' => 'Ubicación', 'value' => $fUbi > 0 ? (string)$fUbi : '',
         'options' => array_map(fn($u) => ['value' => (string)$u['id'], 'label' => $u['nombre']], $ubicaciones), 'all_label' => 'Todas las ubicaciones'],
        ['type' => 'select', 'name' => 'proveedor_id', 'label' => 'Proveedor habitual', 'value' => $fProv > 0 ? (string)$fProv : '',
         'options' => array_map(fn($p) => ['value' => (string)$p['id'], 'label' => $p['nombre']], $proveedores), 'all_label' => 'Todos los proveedores'],
        ['type' => 'multiselect', 'name' => 'etiquetas', 'label' => 'Etiquetas del producto', 'values' => $fEtiq,
         'options' => array_map(fn($e) => ['value' => (string)$e['id'], 'label' => $e['nombre'], 'color_class' => $e['color_class']], $etiquetas),
         'create' => ['action' => 'etiqueta_save', 'label' => '+ Nueva etiqueta', 'extra' => ['op' => 'save']]],
    ],
    'export'  => ['action' => 'stock_export', 'formats' => ['csv', 'excel', 'pdf'], 'periods' => false],
    'primary' => ['label' => '📷 Escáner', 'hx-get' => 'router.php?view=inventario_escanear'],
    'extra'   => $extraBotones,
]);
?>

<!-- Tabla principal -->
<div class="rounded-md border border-secondary/15 bg-surface overflow-x-auto">
    <table class="w-full text-xs">
        <thead>
            <tr class="border-b border-secondary/10 bg-neutral/30">
                <?php
                echo nx_th('inventario_panel', 'producto',  'Producto');
                echo nx_th('inventario_panel', 'codigo',    'Ref / Código');
                echo nx_th('inventario_panel', 'categoria', 'Categoría');
                echo nx_th('inventario_panel', 'proveedor', 'Proveedor');
                echo nx_th('inventario_panel', 'stock',     'Stock actual', 'text-right');
                echo nx_th('inventario_panel', 'minimo',    'Mín.', 'text-right');
                ?>
                <th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">Máx.</th>
                <th class="px-3 py-2 text-center label-mono text-[9px] text-secondary font-normal">Estado</th>
                <?php echo nx_th('inventario_panel', 'coste', 'P.Coste', 'text-right'); ?>
                <th class="px-3 py-2 text-center label-mono text-[9px] text-secondary font-normal">Ú.Entrada</th>
                <th class="px-3 py-2 text-center label-mono text-[9px] text-secondary font-normal">Ú.Salida</th>
                <th class="px-3 py-2 text-center label-mono text-[9px] text-secondary font-normal">Acciones</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-secondary/5">
        <?php if (empty($rows)): ?>
            <tr><td colspan="12" class="px-3 py-8 text-center text-secondary text-xs">No se encontraron productos con los filtros aplicados.</td></tr>
        <?php else: ?>
        <?php foreach ($rows as $r): ?>
            <?php
            $actual = (float)$r['stock_actual'];
            $min    = (float)$r['stock_minimo'];
            $max    = $r['stock_maximo'] !== null ? (float)$r['stock_maximo'] : null;
            ?>
            <tr class="hover:bg-neutral/20 transition-colors" data-inv-prod-id="<?php echo (int)$r['id']; ?>">
                <td class="px-3 py-2 font-medium text-primary">
                    <?php echo htmlspecialchars($r['nombre'], ENT_QUOTES); ?>
                    <a hx-get="router.php?view=proveedores_productos&search=<?php echo urlencode((string)$r['nombre']); ?>" hx-target="#main-content" hx-push-url="true"
                       class="ml-1 label-mono text-[8px] text-tertiary underline cursor-pointer" title="Ver proveedores y comparativa de precios">€ precios</a>
                </td>
                <td class="px-3 py-2 label-mono text-[10px] text-secondary"><?php echo htmlspecialchars($r['codigo'] ?? '—', ENT_QUOTES); ?></td>
                <td class="px-3 py-2 text-secondary"><?php echo htmlspecialchars($r['categoria'] ?? '—', ENT_QUOTES); ?></td>
                <td class="px-3 py-2">
                    <?php if (!empty($r['proveedor_habitual_id'])): ?>
                    <a hx-get="router.php?view=proveedores_perfil&id=<?php echo (int)$r['proveedor_habitual_id']; ?>" hx-target="#main-content" hx-push-url="true"
                       class="text-tertiary underline cursor-pointer"><?php echo htmlspecialchars($r['proveedor_nombre'] ?? '—', ENT_QUOTES); ?></a>
                    <?php else: ?>
                    <span class="text-secondary">—</span>
                    <?php endif; ?>
                </td>
                <td class="px-3 py-2 text-right font-medium <?php echo $r['sin_stock'] ? 'text-tertiary' : ($actual <= 0 ? 'text-red-700' : ($min > 0 && $actual <= $min ? 'text-amber-700' : 'text-emerald-700')); ?>">
                    <?php echo $r['sin_stock'] ? '—' : number_format($actual, 2, ',', '.'); ?>
                </td>
                <td class="px-3 py-2 text-right text-secondary"><?php echo $min > 0 ? number_format($min, 2, ',', '.') : '—'; ?></td>
                <td class="px-3 py-2 text-right text-secondary"><?php echo $max !== null ? number_format($max, 2, ',', '.') : '—'; ?></td>
                <td class="px-3 py-2 text-center">
                    <?php if ($r['sin_stock']): ?>
                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-medium text-secondary bg-neutral">Sin stock</span>
                    <?php else: echo inv_badge_stock($actual, $min); endif; ?>
                </td>
                <td class="px-3 py-2 text-right text-secondary"><?php echo $r['precio_coste'] !== null ? number_format((float)$r['precio_coste'], 2, ',', '.') . ' €' : '—'; ?></td>
                <td class="px-3 py-2 text-center text-secondary"><?php echo $r['ultima_entrada'] ? substr($r['ultima_entrada'], 0, 10) : '—'; ?></td>
                <td class="px-3 py-2 text-center text-secondary"><?php echo $r['ultima_salida'] ? substr($r['ultima_salida'], 0, 10) : '—'; ?></td>
                <td class="px-3 py-2">
                    <div class="flex items-center gap-1 justify-center">
                        <button class="inv-btn-entrada px-2 py-1 rounded border border-emerald-500/30 text-emerald-700 text-[9px]"
                                data-prod-id="<?php echo (int)$r['id']; ?>"
                                data-prod-nombre="<?php echo htmlspecialchars($r['nombre'], ENT_QUOTES); ?>">↑</button>
                        <button class="inv-btn-salida px-2 py-1 rounded border border-red-500/30 text-red-700 text-[9px]"
                                data-prod-id="<?php echo (int)$r['id']; ?>"
                                data-prod-nombre="<?php echo htmlspecialchars($r['nombre'], ENT_QUOTES); ?>">↓</button>
                        <a hx-get="router.php?view=inventario_historial&producto_id=<?php echo (int)$r['id']; ?>" hx-target="#main-content"
                           class="px-2 py-1 rounded border border-secondary/20 text-secondary text-[9px] cursor-pointer">≡</a>
                        <button class="inv-btn-minimos px-2 py-1 rounded border border-secondary/20 text-secondary text-[9px]"
                                data-prod-id="<?php echo (int)$r['id']; ?>"
                                data-prod-nombre="<?php echo htmlspecialchars($r['nombre'], ENT_QUOTES); ?>"
                                data-stock-min="<?php echo $min; ?>"
                                data-stock-max="<?php echo $max ?? ''; ?>"
                                data-prov-id="<?php echo (int)$r['proveedor_habitual_id']; ?>">⚙</button>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Paginación (conserva todos los filtros) -->
<?php if ($pages > 1): ?>
<div class="flex items-center gap-2 text-xs">
    <span class="text-secondary"><?php echo $totalRows; ?> productos</span>
    <?php for ($i = 1; $i <= min($pages, 10); $i++): ?>
    <a hx-get="<?php echo s(nx_qs('inventario_panel', array_merge($qsActual, ['page' => $i]))); ?>"
       hx-target="#main-content" hx-push-url="true"
       class="px-2.5 py-1 rounded-md border <?php echo $i===$page?'bg-tertiary text-white border-tertiary':'border-secondary/20 text-secondary'; ?> cursor-pointer"><?php echo $i; ?></a>
    <?php endfor; ?>
</div>
<?php endif; ?>

<!-- Modal Entrada -->
<div id="inv-modal-entrada" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50">
    <div class="bg-surface rounded-lg border border-secondary/15 w-full max-w-md p-5 space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="font-semibold text-primary text-sm">Registrar entrada de stock</h3>
            <button onclick="document.getElementById('inv-modal-entrada').classList.add('hidden')" class="text-secondary hover:text-primary">&times;</button>
        </div>
        <form id="inv-form-entrada" class="space-y-3">
            <div>
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Producto *</label>
                <select name="producto_id" id="inv-entrada-prod" required class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
                    <option value="">Seleccionar producto...</option>
                    <?php foreach ($allProducts as $ap): ?>
                    <option value="<?php echo (int)$ap['id']; ?>"><?php echo htmlspecialchars($ap['nombre'] . ($ap['codigo'] ? ' (' . $ap['codigo'] . ')' : ''), ENT_QUOTES); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Cantidad *</label>
                    <input type="number" name="cantidad" min="0.001" step="0.001" required class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
                </div>
                <div>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Motivo</label>
                    <select name="motivo" class="w-full rounded-md border border-secondary/20 bg-surface px-2 py-1.5 text-xs">
                        <option value="compra">Compra</option>
                        <option value="devolucion_cliente">Devolución cliente</option>
                        <option value="ajuste_positivo">Ajuste positivo</option>
                        <option value="inventario_inicial">Inventario inicial</option>
                        <option value="traslado">Traslado</option>
                        <option value="otro">Otro</option>
                    </select>
                </div>
            </div>
            <div>
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Notas</label>
                <input type="text" name="notas" maxlength="300" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
            </div>
            <div class="flex gap-2 justify-end pt-1">
                <button type="button" onclick="document.getElementById('inv-modal-entrada').classList.add('hidden')" class="px-4 py-1.5 rounded-md border border-secondary/20 text-secondary text-xs">Cancelar</button>
                <button type="submit" id="inv-entrada-submit" class="px-4 py-1.5 rounded-md bg-emerald-600 text-white text-xs">Registrar entrada</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Salida -->
<div id="inv-modal-salida" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50">
    <div class="bg-surface rounded-lg border border-secondary/15 w-full max-w-md p-5 space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="font-semibold text-primary text-sm">Registrar salida de stock</h3>
            <button onclick="document.getElementById('inv-modal-salida').classList.add('hidden')" class="text-secondary hover:text-primary">&times;</button>
        </div>
        <form id="inv-form-salida" class="space-y-3">
            <div>
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Producto *</label>
                <select name="producto_id" required class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
                    <option value="">Seleccionar producto...</option>
                    <?php foreach ($allProducts as $ap): ?>
                    <option value="<?php echo (int)$ap['id']; ?>"><?php echo htmlspecialchars($ap['nombre'] . ($ap['codigo'] ? ' (' . $ap['codigo'] . ')' : ''), ENT_QUOTES); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Cantidad *</label>
                    <input type="number" name="cantidad" min="0.001" step="0.001" required class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
                </div>
                <div>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Motivo</label>
                    <select name="motivo" class="w-full rounded-md border border-secondary/20 bg-surface px-2 py-1.5 text-xs">
                        <option value="venta">Venta</option>
                        <option value="merma">Merma</option>
                        <option value="devolucion_proveedor">Devolución proveedor</option>
                        <option value="ajuste_negativo">Ajuste negativo</option>
                        <option value="traslado">Traslado</option>
                        <option value="caducidad">Caducidad</option>
                        <option value="otro">Otro</option>
                    </select>
                </div>
            </div>
            <div>
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Notas</label>
                <input type="text" name="notas" maxlength="300" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
            </div>
            <div class="flex gap-2 justify-end pt-1">
                <button type="button" onclick="document.getElementById('inv-modal-salida').classList.add('hidden')" class="px-4 py-1.5 rounded-md border border-secondary/20 text-secondary text-xs">Cancelar</button>
                <button type="submit" class="px-4 py-1.5 rounded-md bg-red-600 text-white text-xs">Registrar salida</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Ajuste -->
<div id="inv-modal-ajuste" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50">
    <div class="bg-surface rounded-lg border border-secondary/15 w-full max-w-md p-5 space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="font-semibold text-primary text-sm">Ajuste de inventario</h3>
            <button onclick="document.getElementById('inv-modal-ajuste').classList.add('hidden')" class="text-secondary hover:text-primary">&times;</button>
        </div>
        <form id="inv-form-ajuste" class="space-y-3">
            <div>
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Producto *</label>
                <select name="producto_id" required class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
                    <option value="">Seleccionar producto...</option>
                    <?php foreach ($allProducts as $ap): ?>
                    <option value="<?php echo (int)$ap['id']; ?>"><?php echo htmlspecialchars($ap['nombre'] . ($ap['codigo'] ? ' (' . $ap['codigo'] . ')' : ''), ENT_QUOTES); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Nuevo stock total *</label>
                    <input type="number" name="stock_nuevo" min="0" step="0.001" required class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
                </div>
                <div>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Motivo</label>
                    <select name="motivo" class="w-full rounded-md border border-secondary/20 bg-surface px-2 py-1.5 text-xs">
                        <option value="recuento">Recuento</option>
                        <option value="correccion_error">Corrección error</option>
                        <option value="perdida">Pérdida</option>
                        <option value="rotura">Rotura</option>
                        <option value="otro">Otro</option>
                    </select>
                </div>
            </div>
            <div>
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Notas</label>
                <input type="text" name="notas" maxlength="300" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
            </div>
            <div class="flex gap-2 justify-end pt-1">
                <button type="button" onclick="document.getElementById('inv-modal-ajuste').classList.add('hidden')" class="px-4 py-1.5 rounded-md border border-secondary/20 text-secondary text-xs">Cancelar</button>
                <button type="submit" class="px-4 py-1.5 rounded-md bg-tertiary text-white text-xs">Registrar ajuste</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Configurar mínimos -->
<div id="inv-modal-minimos" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50">
    <div class="bg-surface rounded-lg border border-secondary/15 w-full max-w-md p-5 space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="font-semibold text-primary text-sm">Configurar mínimos — <span id="inv-min-prod-nombre"></span></h3>
            <button onclick="document.getElementById('inv-modal-minimos').classList.add('hidden')" class="text-secondary hover:text-primary">&times;</button>
        </div>
        <form id="inv-form-minimos" class="space-y-3">
            <input type="hidden" name="producto_id" id="inv-min-prod-id">
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Stock mínimo *</label>
                    <input type="number" name="stock_minimo" id="inv-min-stock-min" min="0" step="0.001" required class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
                </div>
                <div>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Stock máximo</label>
                    <input type="number" name="stock_maximo" id="inv-min-stock-max" min="0" step="0.001" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>" placeholder="Opcional">
                </div>
            </div>
            <div>
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Proveedor habitual</label>
                <select name="proveedor_habitual_id" id="inv-min-prov" class="w-full rounded-md border border-secondary/20 bg-surface px-2 py-1.5 text-xs">
                    <option value="0">Sin proveedor habitual</option>
                    <?php foreach ($proveedores as $pv): ?><option value="<?php echo (int)$pv['id']; ?>"><?php echo htmlspecialchars($pv['nombre'], ENT_QUOTES); ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="flex gap-2 justify-end pt-1">
                <button type="button" onclick="document.getElementById('inv-modal-minimos').classList.add('hidden')" class="px-4 py-1.5 rounded-md border border-secondary/20 text-secondary text-xs">Cancelar</button>
                <button type="submit" class="px-4 py-1.5 rounded-md bg-tertiary text-white text-xs">Guardar</button>
            </div>
        </form>
    </div>
</div>

</div>

<script data-fragment-script="inv-panel">
(function () {
    if (window.__invPanelInit) return;
    window.__invPanelInit = true;

    function invPost(action, formEl, onSuccess) {
        const fd = new FormData(formEl);
        fetch('router.php?view=inventario_panel&action=' + action, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(d => {
                if (d.ok) { onSuccess(d); } else { alert('Error: ' + (d.error || 'Error desconocido')); }
            })
            .catch(() => alert('Error de conexión.'));
    }

    // Botones de fila → abrir modales
    document.addEventListener('click', function (e) {
        const btnE = e.target.closest('.inv-btn-entrada');
        if (btnE) {
            document.getElementById('inv-entrada-prod').value = btnE.dataset.prodId;
            document.getElementById('inv-modal-entrada').classList.remove('hidden');
            return;
        }
        const btnS = e.target.closest('.inv-btn-salida');
        if (btnS) {
            document.querySelector('#inv-modal-salida select[name="producto_id"]').value = btnS.dataset.prodId;
            document.getElementById('inv-modal-salida').classList.remove('hidden');
            return;
        }
        const btnM = e.target.closest('.inv-btn-minimos');
        if (btnM) {
            document.getElementById('inv-min-prod-id').value   = btnM.dataset.prodId;
            document.getElementById('inv-min-prod-nombre').textContent = btnM.dataset.prodNombre;
            document.getElementById('inv-min-stock-min').value = btnM.dataset.stockMin;
            document.getElementById('inv-min-stock-max').value = btnM.dataset.stockMax;
            document.getElementById('inv-min-prov').value      = btnM.dataset.provId;
            document.getElementById('inv-modal-minimos').classList.remove('hidden');
            return;
        }
    });

    // Submits delegados en document: sobreviven a los swaps de HTMX
    // (los formularios se reemplazan en cada re-render del fragmento)
    const FORM_ACTION = {
        'inv-form-entrada': ['stock_entrada',      'inv-modal-entrada'],
        'inv-form-salida':  ['stock_salida',       'inv-modal-salida'],
        'inv-form-ajuste':  ['stock_ajuste',       'inv-modal-ajuste'],
        'inv-form-minimos': ['stock_minimos_save', 'inv-modal-minimos'],
    };
    document.addEventListener('submit', function (e) {
        const cfg = FORM_ACTION[e.target.id];
        if (!cfg) return;
        e.preventDefault();
        invPost(cfg[0], e.target, function () {
            document.getElementById(cfg[1])?.classList.add('hidden');
            if (window.htmx) htmx.ajax('GET', 'router.php?view=inventario_panel', '#main-content');
        });
    });

    // Cerrar modales con ESC
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            ['inv-modal-entrada','inv-modal-salida','inv-modal-ajuste','inv-modal-minimos'].forEach(id => {
                document.getElementById(id)?.classList.add('hidden');
            });
        }
    });
})();
</script>
