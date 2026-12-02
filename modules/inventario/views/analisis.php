<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../includes/alert_helper.php';
require_once dirname(__DIR__, 2) . '/proveedores/includes/ui_toolbar.php';
nx_toolbar_apply_saved($pdo, 'inv_analisis');
$periodo  = in_array((int)($_GET['periodo'] ?? 30), [7,30,90,180,365]) ? (int)($_GET['periodo'] ?? 30) : 30;
$baseUrl  = 'router.php?view=inventario_analisis';
$fDesde   = date('Y-m-d', strtotime("-{$periodo} days"));

// Evolución valor inventario por mes (últimos 6 meses)
$evolucion = [];
$__drv = '';
try { $__drv = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME); } catch (Throwable $e) {}
try {
    if ($__drv === 'mysql') {
        $st = $pdo->query("SELECT DATE_FORMAT(m.created_at,'%Y-%m') AS mes, SUM(CASE WHEN m.tipo='entrada' THEN m.cantidad ELSE -m.cantidad END) AS delta FROM inv_movimientos m WHERE m.created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH) GROUP BY mes ORDER BY mes ASC");
    } else {
        $st = $pdo->query("SELECT strftime('%Y-%m',m.created_at) AS mes, SUM(CASE WHEN m.tipo='entrada' THEN m.cantidad ELSE -m.cantidad END) AS delta FROM inv_movimientos m WHERE m.created_at >= date('now','-6 months') GROUP BY mes ORDER BY mes ASC");
    }
    $evolucion = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Top 10 más movidos
$topMovidos = [];
try {
    $st = $pdo->prepare("SELECT p.nombre, SUM(m.cantidad) AS total FROM inv_movimientos m JOIN prov_productos p ON p.id=m.producto_id WHERE m.created_at >= ? GROUP BY m.producto_id, p.nombre ORDER BY total DESC LIMIT 10");
    $st->execute([$fDesde]);
    $topMovidos = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Top 10 más consumidos (salidas)
$topConsumidos = [];
try {
    $st = $pdo->prepare("SELECT p.nombre, SUM(m.cantidad) AS total FROM inv_movimientos m JOIN prov_productos p ON p.id=m.producto_id WHERE m.tipo='salida' AND m.created_at >= ? GROUP BY m.producto_id, p.nombre ORDER BY total DESC LIMIT 10");
    $st->execute([$fDesde]);
    $topConsumidos = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Productos inactivos >90 días
$inactivos = [];
try {
    $f90 = date('Y-m-d', strtotime('-90 days'));
    $st = $pdo->prepare("SELECT p.nombre, p.codigo, COALESCE(s.stock_actual,0) AS stock_actual, s.updated_at, MAX(m.created_at) AS ultimo_mov FROM prov_productos p LEFT JOIN inv_stock s ON s.producto_id=p.id LEFT JOIN inv_movimientos m ON m.producto_id=p.id WHERE p.activo=1 GROUP BY p.id, p.nombre, p.codigo, s.stock_actual, s.updated_at HAVING ultimo_mov IS NULL OR MAX(m.created_at) < ? ORDER BY p.nombre ASC LIMIT 50");
    $st->execute([$f90]);
    $inactivos = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Recepción por proveedor
$porProveedor = [];
try {
    $st = $pdo->prepare("SELECT pv.nombre AS prov_nombre, COUNT(DISTINCT ped.id) AS n_pedidos, SUM(ped.total) AS total_comprado FROM prov_pedidos ped JOIN prov_proveedores pv ON pv.id=ped.proveedor_id WHERE ped.estado='recibido' AND ped.fecha_pedido >= ? GROUP BY ped.proveedor_id, pv.nombre ORDER BY total_comprado DESC LIMIT 15");
    $st->execute([$fDesde]);
    $porProveedor = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Historial de alertas
$histAlertas = [];
try {
    $st = $pdo->prepare("SELECT a.tipo, COUNT(*) AS total FROM inv_alertas a WHERE a.created_at >= ? GROUP BY a.tipo");
    $st->execute([$fDesde]);
    $histAlertas = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Impacto precios
$impactoPrecios = [];
try {
    $st = $pdo->prepare("SELECT hp.fecha_registro, p.nombre AS prod_nombre, pv.nombre AS prov_nombre, hp.precio_anterior, hp.precio AS precio_nuevo, COALESCE(s.stock_actual,0) AS stock_actual, ((hp.precio - COALESCE(hp.precio_anterior,hp.precio)) * COALESCE(s.stock_actual,0)) AS impacto FROM prov_historial_precios hp JOIN prov_proveedor_producto pp ON pp.id=hp.proveedor_producto_id JOIN prov_productos p ON p.id=pp.producto_id JOIN prov_proveedores pv ON pv.id=pp.proveedor_id LEFT JOIN inv_stock s ON s.producto_id=p.id WHERE hp.fecha_registro >= ? AND hp.precio_anterior IS NOT NULL ORDER BY ABS((hp.precio - COALESCE(hp.precio_anterior,hp.precio)) * COALESCE(s.stock_actual,0)) DESC LIMIT 20");
    $st->execute([$fDesde]);
    $impactoPrecios = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Charts
$chartEvolConfig = json_encode([
    'chart'  => ['type'=>'line','height'=>200,'toolbar'=>['show'=>false]],
    'series' => [['name'=>'Movimiento neto','data'=>array_map(fn($r)=>(float)$r['delta'],$evolucion)]],
    'xaxis'  => ['categories'=>array_map(fn($r)=>$r['mes'],$evolucion)],
    'colors' => ['#6366f1'],
    'stroke' => ['curve'=>'smooth'],
    'dataLabels'=>['enabled'=>false],
]);
$chartMovConfig = json_encode([
    'chart'  => ['type'=>'bar','height'=>200,'toolbar'=>['show'=>false]],
    'series' => [['name'=>'Total movido','data'=>array_map(fn($r)=>(float)$r['total'],$topMovidos)]],
    'xaxis'  => ['categories'=>array_map(fn($r)=>mb_substr($r['nombre'],0,15),$topMovidos)],
    'colors' => ['#6366f1'],'dataLabels'=>['enabled'=>false],
]);
$chartConsuConfig = json_encode([
    'chart'  => ['type'=>'bar','height'=>200,'toolbar'=>['show'=>false]],
    'series' => [['name'=>'Total salidas','data'=>array_map(fn($r)=>(float)$r['total'],$topConsumidos)]],
    'xaxis'  => ['categories'=>array_map(fn($r)=>mb_substr($r['nombre'],0,15),$topConsumidos)],
    'colors' => ['#ef4444'],'dataLabels'=>['enabled'=>false],
]);
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Análisis de Inventario';
    $moduleHeroDescription = 'Gestión operativa de Análisis de Inventario.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div data-module-root="inventario" class="space-y-5 p-4">

<!-- Header -->

<!-- ── Barra unificada ──────────────────────────────────────────────────────── -->
<?php
$atajos = '';
foreach ([7, 30, 90, 180, 365] as $d) {
    $atajos .= '<a hx-get="' . s(nx_qs('inventario_analisis', ['periodo' => $d])) . '" hx-target="#main-content" hx-push-url="true"'
             . ' class="px-2.5 py-2 rounded-md label-mono text-[10px] border cursor-pointer ' . ($periodo === $d ? 'bg-tertiary text-white border-tertiary' : 'border-secondary/20 text-secondary') . '">' . $d . 'd</a>';
}
$atajos .= '<a hx-get="router.php?view=inventario_panel" hx-target="#main-content" hx-push-url="true" class="px-3 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] cursor-pointer">← Panel</a>';

nx_toolbar([
    'id'     => 'inv-ana',
    'view'   => 'inventario_analisis',
    'vista'  => 'inv_analisis',
    'fields' => [
        ['type' => 'select', 'name' => 'periodo', 'label' => 'Periodo de análisis', 'value' => (string)$periodo,
         'options' => ['7' => 'Últimos 7 días', '30' => 'Últimos 30 días', '90' => 'Últimos 90 días', '180' => 'Últimos 180 días', '365' => 'Último año'],
         'all_label' => 'Últimos 30 días (defecto)'],
    ],
    'export'  => ['action' => 'analisis_export', 'formats' => ['csv', 'excel', 'pdf'], 'periods' => false],
    'primary' => null,
    'extra'   => $atajos,
]);
?>

<!-- Gráficas principales -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="rounded-md border border-secondary/15 bg-surface p-4">
        <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em] mb-2">Movimiento neto por mes</p>
        <?php if (!empty($evolucion)): ?>
        <div data-crm-chart="echarts" data-chart-config='<?php echo htmlspecialchars($chartEvolConfig,ENT_QUOTES); ?>'></div>
        <?php else: ?><p class="text-xs text-secondary italic py-8 text-center">Sin datos en el período.</p><?php endif; ?>
    </div>
    <div class="rounded-md border border-secondary/15 bg-surface p-4">
        <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em] mb-2">Top 10 más movidos</p>
        <?php if (!empty($topMovidos)): ?>
        <div data-crm-chart="echarts" data-chart-config='<?php echo htmlspecialchars($chartMovConfig,ENT_QUOTES); ?>'></div>
        <?php else: ?><p class="text-xs text-secondary italic py-8 text-center">Sin movimientos.</p><?php endif; ?>
    </div>
    <div class="rounded-md border border-secondary/15 bg-surface p-4">
        <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em] mb-2">Top 10 más consumidos (salidas)</p>
        <?php if (!empty($topConsumidos)): ?>
        <div data-crm-chart="echarts" data-chart-config='<?php echo htmlspecialchars($chartConsuConfig,ENT_QUOTES); ?>'></div>
        <?php else: ?><p class="text-xs text-secondary italic py-8 text-center">Sin salidas.</p><?php endif; ?>
    </div>
</div>

<!-- Productos inactivos >90 días -->
<div class="rounded-md border border-secondary/15 bg-surface overflow-hidden">
    <div class="px-4 py-3 border-b border-secondary/10">
        <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Productos sin movimiento >90 días</p>
    </div>
    <?php if (empty($inactivos)): ?>
    <p class="px-4 py-4 text-xs text-secondary italic">No hay productos inactivos con los criterios actuales.</p>
    <?php else: ?>
    <div class="overflow-x-auto">
    <table class="w-full text-xs">
        <thead><tr class="bg-neutral/30">
            <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary font-normal">Producto</th>
            <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary font-normal">Código</th>
            <th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">Stock actual</th>
            <th class="px-3 py-2 text-center label-mono text-[9px] text-secondary font-normal">Último movimiento</th>
        </tr></thead>
        <tbody class="divide-y divide-secondary/5">
        <?php foreach ($inactivos as $in): ?>
        <tr>
            <td class="px-3 py-1.5 text-primary">
                <a hx-get="router.php?view=inventario_historial&search=<?php echo urlencode((string)$in['nombre']); ?>" hx-target="#main-content" hx-push-url="true"
                   class="hover:text-tertiary cursor-pointer underline decoration-dotted"><?php echo htmlspecialchars($in['nombre'], ENT_QUOTES); ?></a>
            </td>
            <td class="px-3 py-1.5 label-mono text-[10px] text-secondary"><?php echo htmlspecialchars($in['codigo'] ?? '', ENT_QUOTES); ?></td>
            <td class="px-3 py-1.5 text-right text-secondary"><?php echo number_format((float)$in['stock_actual'],2,',','.'); ?></td>
            <td class="px-3 py-1.5 text-center text-secondary"><?php echo $in['ultimo_mov'] ? substr($in['ultimo_mov'],0,10) : 'Sin movimientos'; ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

<!-- Recepción por proveedor -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    <div class="rounded-md border border-secondary/15 bg-surface overflow-hidden">
        <div class="px-4 py-3 border-b border-secondary/10">
            <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Recepción de pedidos por proveedor</p>
        </div>
        <?php if (empty($porProveedor)): ?>
        <p class="px-4 py-4 text-xs text-secondary italic">Sin pedidos recibidos en el período.</p>
        <?php else: ?>
        <table class="w-full text-xs">
            <thead><tr class="bg-neutral/30">
                <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary font-normal">Proveedor</th>
                <th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">Pedidos</th>
                <th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">Total €</th>
            </tr></thead>
            <tbody class="divide-y divide-secondary/5">
            <?php foreach ($porProveedor as $pp): ?>
            <tr>
                <td class="px-3 py-1.5">
                    <a hx-get="router.php?view=proveedores_pedidos&search=<?php echo urlencode((string)$pp['prov_nombre']); ?>" hx-target="#main-content" hx-push-url="true"
                       class="text-tertiary underline cursor-pointer" title="Ver sus pedidos"><?php echo htmlspecialchars($pp['prov_nombre'], ENT_QUOTES); ?></a>
                </td>
                <td class="px-3 py-1.5 text-right text-secondary"><?php echo $pp['n_pedidos']; ?></td>
                <td class="px-3 py-1.5 text-right font-medium"><?php echo number_format((float)$pp['total_comprado'],2,',','.'); ?> €</td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

    <!-- Historial alertas -->
    <div class="rounded-md border border-secondary/15 bg-surface overflow-hidden">
        <div class="px-4 py-3 border-b border-secondary/10">
            <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Alertas generadas en el período</p>
        </div>
        <?php if (empty($histAlertas)): ?>
        <p class="px-4 py-4 text-xs text-secondary italic">Sin alertas en el período.</p>
        <?php else: ?>
        <table class="w-full text-xs">
            <thead><tr class="bg-neutral/30">
                <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary font-normal">Tipo</th>
                <th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">Total</th>
            </tr></thead>
            <tbody class="divide-y divide-secondary/5">
            <?php foreach ($histAlertas as $ha): ?>
            <tr>
                <td class="px-3 py-1.5"><span class="inline-flex items-center px-2 py-0.5 rounded text-[9px] font-medium <?php echo $ha['tipo']==='agotado'?'text-red-700 bg-red-500/10':'text-amber-700 bg-amber-500/10'; ?>"><?php echo $ha['tipo']==='agotado'?'Agotado':'Bajo mínimo'; ?></span></td>
                <td class="px-3 py-1.5 text-right font-medium text-primary"><?php echo $ha['total']; ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

<!-- Impacto cambios de precio -->
<?php if (!empty($impactoPrecios)): ?>
<div class="rounded-md border border-secondary/15 bg-surface overflow-hidden">
    <div class="px-4 py-3 border-b border-secondary/10">
        <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Impacto de cambios de precio sobre inventario actual</p>
    </div>
    <div class="overflow-x-auto">
    <table class="w-full text-xs">
        <thead><tr class="bg-neutral/30">
            <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary font-normal">Producto</th>
            <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary font-normal">Proveedor</th>
            <th class="px-3 py-2 text-center label-mono text-[9px] text-secondary font-normal">Fecha</th>
            <th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">P.Anterior</th>
            <th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">P.Nuevo</th>
            <th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">Stock</th>
            <th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">Impacto €</th>
        </tr></thead>
        <tbody class="divide-y divide-secondary/5">
        <?php foreach ($impactoPrecios as $ip): ?>
        <?php $imp = (float)$ip['impacto']; $impCls = $imp < 0 ? 'text-emerald-700' : ($imp > 0 ? 'text-red-700' : 'text-secondary'); ?>
        <tr>
            <td class="px-3 py-1.5 text-primary"><?php echo htmlspecialchars(mb_substr($ip['prod_nombre'],0,30), ENT_QUOTES); ?></td>
            <td class="px-3 py-1.5 text-secondary"><?php echo htmlspecialchars($ip['prov_nombre'], ENT_QUOTES); ?></td>
            <td class="px-3 py-1.5 text-center text-secondary"><?php echo substr($ip['fecha_registro'],0,10); ?></td>
            <td class="px-3 py-1.5 text-right text-secondary"><?php echo $ip['precio_anterior'] !== null ? number_format((float)$ip['precio_anterior'],2,',','.') . ' €' : '—'; ?></td>
            <td class="px-3 py-1.5 text-right font-medium"><?php echo number_format((float)$ip['precio_nuevo'],2,',','.'); ?> €</td>
            <td class="px-3 py-1.5 text-right text-secondary"><?php echo number_format((float)$ip['stock_actual'],2,',','.'); ?></td>
            <td class="px-3 py-1.5 text-right font-medium <?php echo $impCls; ?>"><?php echo ($imp>=0?'+':'').number_format($imp,2,',','.'); ?> €</td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php endif; ?>

</div>
