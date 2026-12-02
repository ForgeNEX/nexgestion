<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../includes/alert_helper.php';
require_once dirname(__DIR__, 2) . '/proveedores/includes/ui_toolbar.php';
nx_toolbar_apply_saved($pdo, 'inv_historial');
$page       = max(1, (int)($_GET['page'] ?? 1));
$perPage    = 50;
$offset     = ($page - 1) * $perPage;
$search     = trim($_GET['search'] ?? '');
$fTipo      = trim($_GET['tipo'] ?? '');
$fDesde     = trim($_GET['fecha_desde'] ?? '');
$fHasta     = trim($_GET['fecha_hasta'] ?? '');
$fProd      = (int)($_GET['producto_id'] ?? 0);
$fUser      = (int)($_GET['user_id'] ?? 0);
$fPedido    = (int)($_GET['pedido_id'] ?? 0);
$sort       = trim($_GET['sort'] ?? '');
$dir        = strtolower(trim($_GET['dir'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';
$baseUrl    = 'router.php?view=inventario_historial';

$where  = [];
$params = [];
if ($search !== '') { $like = '%'.$search.'%'; $where[] = '(p.nombre LIKE ? OR p.codigo LIKE ?)'; array_push($params, $like, $like); }
if (in_array($fTipo, ['entrada','salida','ajuste'], true)) { $where[] = 'm.tipo = ?'; $params[] = $fTipo; }
if ($fDesde !== '')  { $where[] = 'm.created_at >= ?'; $params[] = $fDesde . ' 00:00:00'; }
if ($fHasta !== '')  { $where[] = 'm.created_at <= ?'; $params[] = $fHasta . ' 23:59:59'; }
if ($fProd > 0)      { $where[] = 'm.producto_id = ?'; $params[] = $fProd; }
if ($fUser > 0)      { $where[] = 'm.user_id = ?'; $params[] = $fUser; }
if ($fPedido > 0)    { $where[] = 'm.pedido_id = ?'; $params[] = $fPedido; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// Catálogos para los filtros
$prodsConMov = $pedidosConMov = $usersConMov = [];
$countsTipo  = ['entrada' => 0, 'salida' => 0, 'ajuste' => 0];
try {
    $prodsConMov   = $pdo->query('SELECT DISTINCT p.id, p.nombre FROM inv_movimientos m JOIN prov_productos p ON p.id=m.producto_id ORDER BY p.nombre')->fetchAll(PDO::FETCH_ASSOC);
    $pedidosConMov = $pdo->query('SELECT DISTINCT ped.id, ped.numero_pedido FROM inv_movimientos m JOIN prov_pedidos ped ON ped.id=m.pedido_id ORDER BY ped.numero_pedido DESC')->fetchAll(PDO::FETCH_ASSOC);
    $usersConMov   = $pdo->query('SELECT DISTINCT m.user_id FROM inv_movimientos m WHERE m.user_id IS NOT NULL ORDER BY m.user_id')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($pdo->query('SELECT tipo, COUNT(*) n FROM inv_movimientos GROUP BY tipo')->fetchAll(PDO::FETCH_ASSOC) as $ct) {
        if (isset($countsTipo[$ct['tipo']])) $countsTipo[$ct['tipo']] = (int)$ct['n'];
    }
} catch (Throwable $e) {}

// Ordenación por columna (whitelist)
$sortMap  = ['fecha' => 'm.created_at', 'tipo' => 'm.tipo', 'producto' => 'p.nombre', 'cantidad' => 'm.cantidad', 'stock' => 'm.stock_resultante'];
$orderSql = isset($sortMap[$sort]) ? $sortMap[$sort] . ' ' . $dir . ', m.id DESC' : 'm.created_at DESC, m.id DESC';
$qsActual = $_GET; unset($qsActual['view'], $qsActual['page']);

$total = 0;
$rows  = [];
try {
    $st = $pdo->prepare("SELECT COUNT(*) FROM inv_movimientos m JOIN prov_productos p ON p.id=m.producto_id {$whereSql}");
    $st->execute($params);
    $total = (int)$st->fetchColumn();

    $st = $pdo->prepare(
        "SELECT m.id, m.created_at, m.tipo, m.cantidad, m.stock_resultante, m.motivo, m.notas,
                m.sesion_escaneo, m.user_id, m.pedido_id,
                p.nombre AS prod_nombre, p.codigo,
                ped.numero_pedido,
                pv.nombre AS prov_nombre
         FROM inv_movimientos m
         JOIN prov_productos p ON p.id = m.producto_id
         LEFT JOIN prov_pedidos ped ON ped.id = m.pedido_id
         LEFT JOIN prov_proveedores pv ON pv.id = m.proveedor_id
         {$whereSql}
         ORDER BY {$orderSql}
         LIMIT {$perPage} OFFSET {$offset}"
    );
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

$pages = max(1, (int)ceil($total / $perPage));

$tipoCls   = ['entrada'=>'text-emerald-700 bg-emerald-500/10','salida'=>'text-red-700 bg-red-500/10','ajuste'=>'text-amber-700 bg-amber-500/10'];
$tipoLabel = ['entrada'=>'Entrada','salida'=>'Salida','ajuste'=>'Ajuste'];
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Historial de Movimientos';
    $moduleHeroDescription = 'Gestión operativa de Historial de Movimientos.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div data-module-root="inventario" class="space-y-4 p-4">

<!-- Header -->
<div class="flex items-center justify-between flex-wrap gap-2">
</div>

<!-- ── Barra unificada ──────────────────────────────────────────────────────── -->
<?php
nx_toolbar([
    'id'     => 'inv-hist',
    'view'   => 'inventario_historial',
    'vista'  => 'inv_historial',
    'search' => ['name' => 'search', 'value' => $search, 'placeholder' => 'Buscar producto o código...'],
    'fields' => [
        ['type' => 'select', 'name' => 'tipo', 'label' => 'Tipo de movimiento', 'value' => $fTipo,
         'options' => [
             ['value' => 'entrada', 'label' => 'Entradas', 'count' => $countsTipo['entrada']],
             ['value' => 'salida',  'label' => 'Salidas',  'count' => $countsTipo['salida']],
             ['value' => 'ajuste',  'label' => 'Ajustes',  'count' => $countsTipo['ajuste']],
         ], 'all_label' => 'Todos los tipos'],
        ['type' => 'select', 'name' => 'producto_id', 'label' => 'Producto', 'value' => $fProd > 0 ? (string)$fProd : '',
         'options' => array_map(fn($p) => ['value' => (string)$p['id'], 'label' => $p['nombre']], $prodsConMov), 'all_label' => 'Todos los productos'],
        ['type' => 'daterange', 'label' => 'Fecha',
         'from' => ['name' => 'fecha_desde', 'value' => $fDesde], 'to' => ['name' => 'fecha_hasta', 'value' => $fHasta]],
        ['type' => 'select', 'name' => 'user_id', 'label' => 'Usuario', 'value' => $fUser > 0 ? (string)$fUser : '',
         'options' => array_map(fn($u) => ['value' => (string)$u, 'label' => 'Usuario #' . $u], $usersConMov), 'all_label' => 'Todos los usuarios'],
        ['type' => 'select', 'name' => 'pedido_id', 'label' => 'Pedido origen', 'value' => $fPedido > 0 ? (string)$fPedido : '',
         'options' => array_map(fn($p) => ['value' => (string)$p['id'], 'label' => $p['numero_pedido']], $pedidosConMov), 'all_label' => 'Todos'],
    ],
    'export'  => ['action' => 'historial_export', 'formats' => ['csv', 'excel', 'pdf'], 'periods' => true],
    'primary' => null,
    'extra'   => '<a hx-get="router.php?view=inventario_panel" hx-target="#main-content" hx-push-url="true" class="px-3 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] cursor-pointer">← Panel</a>',
]);
?>

<!-- Tabla -->
<div class="rounded-md border border-secondary/15 bg-surface overflow-x-auto">
    <table class="w-full text-xs">
        <thead>
            <tr class="border-b border-secondary/10 bg-neutral/30">
                <?php
                echo nx_th('inventario_historial', 'fecha',    'Fecha / Hora');
                echo nx_th('inventario_historial', 'tipo',     'Tipo', 'text-center');
                echo nx_th('inventario_historial', 'producto', 'Producto');
                ?>
                <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary font-normal">Código</th>
                <?php
                echo nx_th('inventario_historial', 'cantidad', 'Cantidad', 'text-right');
                echo nx_th('inventario_historial', 'stock',    'Stock resultado', 'text-right');
                ?>
                <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary font-normal">Motivo</th>
                <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary font-normal">Pedido</th>
                <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary font-normal">Proveedor</th>
                <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary font-normal">Notas</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-secondary/5">
        <?php if (empty($rows)): ?>
            <tr><td colspan="10" class="px-3 py-8 text-center text-secondary text-xs">No hay movimientos con los filtros aplicados.</td></tr>
        <?php else: ?>
        <?php foreach ($rows as $r): ?>
        <?php $tCls = $tipoCls[$r['tipo']] ?? 'text-secondary bg-neutral'; ?>
        <tr class="hover:bg-neutral/20 transition-colors cursor-pointer inv-hist-row"
            data-detail='<?php echo htmlspecialchars(json_encode($r, JSON_UNESCAPED_UNICODE), ENT_QUOTES); ?>'>
            <td class="px-3 py-2 label-mono text-[10px] text-secondary whitespace-nowrap"><?php echo htmlspecialchars(substr($r['created_at'],0,16), ENT_QUOTES); ?></td>
            <td class="px-3 py-2 text-center"><span class="inline-flex items-center px-2 py-0.5 rounded text-[9px] font-medium <?php echo $tCls; ?>"><?php echo $tipoLabel[$r['tipo']] ?? $r['tipo']; ?></span></td>
            <td class="px-3 py-2 text-primary"><?php echo htmlspecialchars(mb_substr($r['prod_nombre'],0,30), ENT_QUOTES); ?></td>
            <td class="px-3 py-2 label-mono text-[10px] text-secondary"><?php echo htmlspecialchars($r['codigo'] ?? '', ENT_QUOTES); ?></td>
            <td class="px-3 py-2 text-right font-medium <?php echo $r['tipo']==='salida'?'text-red-700':($r['tipo']==='entrada'?'text-emerald-700':'text-amber-700'); ?>"><?php
                $__c = (float)$r['cantidad'];
                // Los ajustes guardan la diferencia con signo; entradas/salidas son siempre positivas
                if ($r['tipo']==='entrada')     echo '+' . number_format($__c,2,',','.');
                elseif ($r['tipo']==='salida')  echo '-' . number_format($__c,2,',','.');
                else                            echo ($__c >= 0 ? '+' : '') . number_format($__c,2,',','.');
            ?></td>
            <td class="px-3 py-2 text-right text-secondary"><?php echo number_format((float)$r['stock_resultante'],2,',','.'); ?></td>
            <td class="px-3 py-2 text-secondary"><?php echo htmlspecialchars($r['motivo'] ?? '', ENT_QUOTES); ?></td>
            <td class="px-3 py-2">
                <?php if ($r['numero_pedido']): ?>
                <a hx-get="router.php?view=proveedores_pedidos&subview=detalle&pedido_id=<?php echo (int)$r['pedido_id']; ?>" hx-target="#main-content" class="text-tertiary label-mono text-[9px] cursor-pointer underline"><?php echo htmlspecialchars($r['numero_pedido'], ENT_QUOTES); ?></a>
                <?php else: echo '—'; endif; ?>
            </td>
            <td class="px-3 py-2 text-secondary"><?php echo htmlspecialchars(mb_substr($r['prov_nombre'] ?? '', 0, 20), ENT_QUOTES); ?></td>
            <td class="px-3 py-2 text-secondary text-[9px]"><?php echo htmlspecialchars(mb_substr($r['notas'] ?? '', 0, 40), ENT_QUOTES); ?></td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Paginación (conserva todos los filtros) -->
<?php if ($pages > 1): ?>
<div class="flex items-center gap-2 text-xs">
    <?php for ($i = 1; $i <= min($pages, 10); $i++): ?>
    <a hx-get="<?php echo s(nx_qs('inventario_historial', array_merge($qsActual, ['page' => $i]))); ?>"
       hx-target="#main-content" hx-push-url="true"
       class="px-2.5 py-1 rounded-md border <?php echo $i===$page?'bg-tertiary text-white border-tertiary':'border-secondary/20 text-secondary'; ?> cursor-pointer"><?php echo $i; ?></a>
    <?php endfor; ?>
</div>
<?php endif; ?>

<!-- Panel detalle lateral -->
<div id="inv-hist-detail-panel" class="hidden fixed right-0 top-0 h-full w-80 bg-surface border-l border-secondary/15 z-50 overflow-y-auto shadow-xl p-4 space-y-3">
    <div class="flex items-center justify-between">
        <p class="font-semibold text-primary text-sm">Detalle del movimiento</p>
        <button id="inv-hist-close-panel" class="text-secondary hover:text-primary text-lg">&times;</button>
    </div>
    <div id="inv-hist-detail-content" class="space-y-2 text-xs"></div>
</div>

</div>

<script data-fragment-script="inv-historial">
(function () {
    if (window.__invHistorialInit) return;
    window.__invHistorialInit = true;

    document.addEventListener('click', function (e) {
        // Los elementos se buscan en el momento del evento: el fragmento se
        // reemplaza con cada swap de HTMX y las referencias antiguas quedan huérfanas.
        const panel   = document.getElementById('inv-hist-detail-panel');
        const content = document.getElementById('inv-hist-detail-content');
        if (!panel || !content) return;

        if (e.target.closest('#inv-hist-close-panel')) { panel.classList.add('hidden'); return; }

        const row = e.target.closest('.inv-hist-row');
        if (row) {
            try {
                const d = JSON.parse(row.dataset.detail);
                const tipos = {entrada:'↑ Entrada',salida:'↓ Salida',ajuste:'± Ajuste'};
                content.innerHTML = [
                    '<div class="grid grid-cols-2 gap-y-2">',
                    `<span class="text-secondary">Fecha</span><span class="text-primary">${d.created_at?.substring(0,16)||'—'}</span>`,
                    `<span class="text-secondary">Tipo</span><span>${tipos[d.tipo]||d.tipo}</span>`,
                    `<span class="text-secondary">Producto</span><span class="text-primary">${d.prod_nombre||'—'}</span>`,
                    `<span class="text-secondary">Código</span><span class="font-mono">${d.codigo||'—'}</span>`,
                    `<span class="text-secondary">Cantidad</span><span class="font-semibold">${parseFloat(d.cantidad||0).toFixed(2)}</span>`,
                    `<span class="text-secondary">Stock resultado</span><span>${parseFloat(d.stock_resultante||0).toFixed(2)}</span>`,
                    `<span class="text-secondary">Motivo</span><span>${d.motivo||'—'}</span>`,
                    `<span class="text-secondary">Pedido</span><span>${d.numero_pedido||'—'}</span>`,
                    `<span class="text-secondary">Proveedor</span><span>${d.prov_nombre||'—'}</span>`,
                    `<span class="text-secondary">Sesión</span><span class="font-mono text-[9px]">${d.sesion_escaneo||'—'}</span>`,
                    `<span class="text-secondary col-span-2">Notas: ${d.notas||'—'}</span>`,
                    '</div>',
                ].join('');
                panel.classList.remove('hidden');
            } catch(e) {}
        }
    });

    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') document.getElementById('inv-hist-detail-panel')?.classList.add('hidden');
    });
})();
</script>
