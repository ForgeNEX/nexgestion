<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../includes/alert_helper.php';
$flash  = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$userId = (int)($_SESSION['user_id'] ?? 0);
$__drv  = '';
try { $__drv = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME); } catch (Throwable $e) {}

// Periodo para cambios de precios
$fDias    = in_array((int)($_GET['dias_precios'] ?? 30), [7,30,90]) ? (int)($_GET['dias_precios'] ?? 30) : 30;
$baseUrl  = 'router.php?view=inventario_resumen';

// ── Sección A — KPIs ──────────────────────────────────────────────────────────
$kpiValor = $kpiRefs = $kpiBajoMin = $kpiAgotado = $kpiMovHoy = 0;
$lastUpdate = null;
try {
    $st = $pdo->query('SELECT COALESCE(SUM(s.stock_actual * pp.precio_compra),0) FROM inv_stock s JOIN prov_proveedor_producto pp ON pp.producto_id=s.producto_id AND pp.proveedor_id=s.proveedor_habitual_id');
    $kpiValor = (float)$st->fetchColumn();
    $st = $pdo->query('SELECT COUNT(*) FROM inv_stock'); $kpiRefs = (int)$st->fetchColumn();
    $st = $pdo->query("SELECT COUNT(*) FROM inv_alertas WHERE resuelta=0 AND tipo='bajo_minimo'"); $kpiBajoMin = (int)$st->fetchColumn();
    $st = $pdo->query("SELECT COUNT(*) FROM inv_alertas WHERE resuelta=0 AND tipo='agotado'"); $kpiAgotado = (int)$st->fetchColumn();
    $hoy = date('Y-m-d');
    $st = $pdo->prepare('SELECT COUNT(*) FROM inv_movimientos WHERE created_at >= ?'); $st->execute([$hoy . ' 00:00:00']); $kpiMovHoy = (int)$st->fetchColumn();
    $st = $pdo->query('SELECT MAX(updated_at) FROM inv_stock'); $lastUpdate = $st->fetchColumn() ?: null;
} catch (Throwable $e) {}

// ── Sección B — Charts data ───────────────────────────────────────────────────
$top10valor     = [];
$pieCategoria   = [];
$topMovidos     = [];
try {
    $st = $pdo->query('SELECT p.nombre, s.stock_actual * COALESCE(pp.precio_compra,0) AS valor FROM inv_stock s JOIN prov_productos p ON p.id=s.producto_id LEFT JOIN prov_proveedor_producto pp ON pp.producto_id=s.producto_id AND pp.proveedor_id=s.proveedor_habitual_id ORDER BY valor DESC LIMIT 10');
    $top10valor = $st->fetchAll(PDO::FETCH_ASSOC);

    $st = $pdo->query('SELECT p.categoria, SUM(s.stock_actual * COALESCE(pp.precio_compra,0)) AS valor FROM inv_stock s JOIN prov_productos p ON p.id=s.producto_id LEFT JOIN prov_proveedor_producto pp ON pp.producto_id=s.producto_id AND pp.proveedor_id=s.proveedor_habitual_id WHERE p.categoria IS NOT NULL GROUP BY p.categoria');
    $pieCategoria = $st->fetchAll(PDO::FETCH_ASSOC);

    $fechaMov = date('Y-m-d', strtotime('-30 days'));
    $st = $pdo->prepare('SELECT p.nombre, SUM(m.cantidad) AS total FROM inv_movimientos m JOIN prov_productos p ON p.id=m.producto_id WHERE m.created_at >= ? GROUP BY m.producto_id, p.nombre ORDER BY total DESC LIMIT 5');
    $st->execute([$fechaMov]);
    $topMovidos = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

$chartTop10Config = json_encode([
    'chart' => ['type' => 'bar', 'height' => 220, 'toolbar' => ['show' => false]],
    'series' => [['name' => 'Valor (€)', 'data' => array_map(fn($r) => round((float)$r['valor'], 2), $top10valor)]],
    'xaxis'  => ['categories' => array_map(fn($r) => mb_substr($r['nombre'], 0, 20), $top10valor)],
    'colors' => ['#6366f1'],
    'dataLabels' => ['enabled' => false],
]);
$chartPieConfig = json_encode([
    'chart'  => ['type' => 'pie', 'height' => 220],
    'series' => array_map(fn($r) => round((float)$r['valor'], 2), $pieCategoria),
    'labels' => array_map(fn($r) => $r['categoria'], $pieCategoria),
]);

// ── Sección C — Pedidos activos con estado factura ───────────────────────────
$pedidosActivos = [];
try {
    $st = $pdo->query(
        "SELECT ped.id, ped.numero_pedido, ped.estado, ped.fecha_pedido, ped.total,
                COALESCE(ped.factura_estado,'sin_factura') AS factura_estado,
                ped.factura_ref, pv.nombre AS proveedor_nombre
         FROM prov_pedidos ped
         JOIN prov_proveedores pv ON pv.id = ped.proveedor_id
         WHERE ped.estado IN ('enviado','confirmado','parcial')
         ORDER BY ped.fecha_pedido DESC
         LIMIT 20"
    );
    $pedidosActivos = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

$facturaEstadoClases = [
    'sin_factura'       => 'text-secondary bg-neutral',
    'factura_pendiente' => 'text-amber-700 bg-amber-500/10',
    'factura_recibida'  => 'text-blue-700 bg-blue-500/10',
    'conciliada'        => 'text-emerald-700 bg-emerald-500/10',
];
$facturaEstadoLabels = [
    'sin_factura'       => 'Sin factura',
    'factura_pendiente' => 'Pendiente',
    'factura_recibida'  => 'Recibida',
    'conciliada'        => 'Conciliada',
];

// ── Sección D — Impacto cambios de precio ────────────────────────────────────
$cambiosPrecios = [];
try {
    $fechaHp = date('Y-m-d', strtotime("-{$fDias} days"));
    $st = $pdo->prepare(
        "SELECT hp.fecha_registro, p.nombre AS prod_nombre, p.id AS prod_id,
                pv.nombre AS prov_nombre, hp.precio_anterior, hp.precio AS precio_nuevo,
                (hp.precio - COALESCE(hp.precio_anterior,hp.precio)) AS diferencia,
                COALESCE(s.stock_actual, 0) AS stock_actual,
                ((hp.precio - COALESCE(hp.precio_anterior,hp.precio)) * COALESCE(s.stock_actual,0)) AS impacto_valor
         FROM prov_historial_precios hp
         JOIN prov_proveedor_producto pp ON pp.id = hp.proveedor_producto_id
         JOIN prov_productos p ON p.id = pp.producto_id
         JOIN prov_proveedores pv ON pv.id = pp.proveedor_id
         LEFT JOIN inv_stock s ON s.producto_id = p.id
         WHERE hp.fecha_registro >= ? AND hp.precio_anterior IS NOT NULL
         ORDER BY hp.fecha_registro DESC
         LIMIT 50"
    );
    $st->execute([$fechaHp]);
    $cambiosPrecios = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// ── Sección E — Última sugerencia IA ─────────────────────────────────────────
$ultimaSugerencia = null;
try {
    $st = $pdo->prepare("SELECT * FROM inv_ai_sugerencias WHERE estado = 'pendiente' AND user_id = ? ORDER BY generada_at DESC LIMIT 1");
    $st->execute([$userId]);
    $ultimaSugerencia = $st->fetch(PDO::FETCH_ASSOC);
    if ($ultimaSugerencia) $ultimaSugerencia['resultado'] = json_decode($ultimaSugerencia['resultado_json'] ?? '{}', true);
} catch (Throwable $e) {}

// Sin gestor de permisos (entorno standalone/preview) → acceso completo
$isAdmin  = isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')
    ? $gestor_modulos->tienePermiso('inventario', 'inventario_resumen.gestionar', (int)($_SESSION['group_id'] ?? 0))
    : true;
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Resumen de Inventario';
    $moduleHeroDescription = 'Gestión operativa de Resumen de Inventario.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div data-module-root="inventario" class="space-y-6 p-4">

<?php if ($flash): ?>
<div class="rounded-md px-4 py-2.5 text-sm <?php echo ($flash['ok']??false)?'text-emerald-700 bg-emerald-500/10 border border-emerald-500/20':'text-red-700 bg-red-500/10 border border-red-500/20'; ?>">
    <?php echo htmlspecialchars($flash['ok'] ? ($flash['message']??'OK') : ($flash['error']??'Error'), ENT_QUOTES); ?>
</div>
<?php endif; ?>

<!-- Header -->
<div class="flex items-center justify-between">
    <div class="flex gap-2">
        <a hx-get="router.php?view=inventario_panel" hx-target="#main-content" class="px-3 py-1.5 rounded-md border border-secondary/20 text-secondary text-xs cursor-pointer">← Panel</a>
        <a hx-get="router.php?view=inventario_alertas" hx-target="#main-content" class="px-3 py-1.5 rounded-md border border-amber-500/20 text-amber-700 text-xs cursor-pointer">Alertas <?php if ($kpiBajoMin+$kpiAgotado>0): echo '(' . ($kpiBajoMin + $kpiAgotado) . ')'; endif; ?></a>
    </div>
</div>

<!-- Sección A — KPIs visuales -->
<div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-6 gap-3">
    <div class="rounded-md border border-secondary/15 bg-surface px-4 py-3 col-span-2 xl:col-span-1">
        <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Valor total</p>
        <p class="text-2xl font-display font-bold text-primary mt-1"><?php echo number_format($kpiValor, 2, ',', '.'); ?> €</p>
    </div>
    <div class="rounded-md border border-secondary/15 bg-surface px-4 py-3">
        <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Referencias activas</p>
        <p class="text-2xl font-display font-bold text-primary mt-1"><?php echo $kpiRefs; ?></p>
    </div>
    <a hx-get="router.php?view=inventario_alertas" hx-target="#main-content" class="rounded-md border border-amber-500/20 bg-amber-500/5 px-4 py-3 cursor-pointer">
        <p class="label-mono text-[10px] text-amber-700 uppercase tracking-[0.16em]">Bajo mínimo</p>
        <p class="text-2xl font-display font-bold text-amber-700 mt-1"><?php echo $kpiBajoMin; ?></p>
    </a>
    <a hx-get="router.php?view=inventario_alertas" hx-target="#main-content" class="rounded-md border border-red-500/20 bg-red-500/5 px-4 py-3 cursor-pointer">
        <p class="label-mono text-[10px] text-red-700 uppercase tracking-[0.16em]">Agotados</p>
        <p class="text-2xl font-display font-bold text-red-700 mt-1"><?php echo $kpiAgotado; ?></p>
    </a>
    <div class="rounded-md border border-secondary/15 bg-surface px-4 py-3">
        <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Movimientos hoy</p>
        <p class="text-2xl font-display font-bold text-primary mt-1"><?php echo $kpiMovHoy; ?></p>
    </div>
</div>

<!-- Sección B — Distribución visual -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="rounded-md border border-secondary/15 bg-surface p-4 lg:col-span-1">
        <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em] mb-3">Top 10 por valor (€)</p>
        <?php if (!empty($top10valor)): ?>
        <div data-crm-chart="echarts" data-chart-config='<?php echo htmlspecialchars($chartTop10Config, ENT_QUOTES); ?>'></div>
        <?php else: ?><p class="text-xs text-secondary italic">Sin datos suficientes.</p><?php endif; ?>
    </div>
    <div class="rounded-md border border-secondary/15 bg-surface p-4">
        <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em] mb-3">Distribución por categoría</p>
        <?php if (!empty($pieCategoria)): ?>
        <div data-crm-chart="echarts" data-chart-config='<?php echo htmlspecialchars($chartPieConfig, ENT_QUOTES); ?>'></div>
        <?php else: ?><p class="text-xs text-secondary italic">Sin datos suficientes.</p><?php endif; ?>
    </div>
    <div class="rounded-md border border-secondary/15 bg-surface p-4">
        <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em] mb-3">Más movidos (30 días)</p>
        <?php if (!empty($topMovidos)): ?>
        <table class="w-full text-xs">
            <tbody class="divide-y divide-secondary/5">
            <?php foreach ($topMovidos as $tm): ?>
            <tr>
                <td class="py-1.5 text-primary"><?php echo htmlspecialchars(mb_substr($tm['nombre'],0,28), ENT_QUOTES); ?></td>
                <td class="py-1.5 text-right font-medium text-tertiary"><?php echo number_format((float)$tm['total'], 2, ',', '.'); ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?><p class="text-xs text-secondary italic">Sin movimientos en 30 días.</p><?php endif; ?>
    </div>
</div>

<!-- Sección C — Pedidos activos y facturas -->
<div class="rounded-md border border-secondary/15 bg-surface overflow-hidden">
    <div class="px-4 py-3 border-b border-secondary/10 flex items-center justify-between">
        <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Pedidos activos — seguimiento (la gestión vive en Proveedores · Pedidos)</p>
        <a hx-get="router.php?view=proveedores_pedidos" hx-target="#main-content" class="label-mono text-[9px] text-tertiary cursor-pointer">Ver todos los pedidos →</a>
    </div>
    <?php if (empty($pedidosActivos)): ?>
    <p class="px-4 py-4 text-xs text-secondary italic">No hay pedidos activos (enviados/confirmados/parciales).</p>
    <?php else: ?>
    <div class="overflow-x-auto">
    <table class="w-full text-xs">
        <thead><tr class="bg-neutral/30">
            <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary font-normal">Pedido</th>
            <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary font-normal">Proveedor</th>
            <th class="px-3 py-2 text-center label-mono text-[9px] text-secondary font-normal">Fecha</th>
            <th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">Total</th>
            <th class="px-3 py-2 text-center label-mono text-[9px] text-secondary font-normal">Estado</th>
            <th class="px-3 py-2 text-center label-mono text-[9px] text-secondary font-normal">Factura</th>
            <th class="px-3 py-2 text-center label-mono text-[9px] text-secondary font-normal">Ref. Factura</th>
            <th class="px-3 py-2 text-center label-mono text-[9px] text-secondary font-normal">Pedido</th>
        </tr></thead>
        <tbody class="divide-y divide-secondary/5">
        <?php foreach ($pedidosActivos as $ped): ?>
        <?php $feCls = $facturaEstadoClases[$ped['factura_estado']] ?? 'text-secondary bg-neutral'; ?>
        <tr>
            <td class="px-3 py-2 label-mono text-[10px]"><?php echo htmlspecialchars($ped['numero_pedido'], ENT_QUOTES); ?></td>
            <td class="px-3 py-2 text-primary"><?php echo htmlspecialchars($ped['proveedor_nombre'], ENT_QUOTES); ?></td>
            <td class="px-3 py-2 text-center text-secondary"><?php echo substr($ped['fecha_pedido'],0,10); ?></td>
            <td class="px-3 py-2 text-right font-medium"><?php echo number_format((float)$ped['total'],2,',','.'); ?> €</td>
            <td class="px-3 py-2 text-center"><span class="inline-flex items-center px-2 py-0.5 rounded text-[9px] font-medium text-blue-700 bg-blue-500/10"><?php echo htmlspecialchars($ped['estado'], ENT_QUOTES); ?></span></td>
            <td class="px-3 py-2 text-center">
                <span class="inline-flex items-center px-2 py-0.5 rounded text-[9px] font-medium <?php echo $feCls; ?>">
                    <?php echo $facturaEstadoLabels[$ped['factura_estado']] ?? $ped['factura_estado']; ?>
                </span>
            </td>
            <td class="px-3 py-2 text-center text-secondary label-mono text-[9px]"><?php echo htmlspecialchars($ped['factura_ref'] ?? '—', ENT_QUOTES); ?></td>
            <td class="px-3 py-2 text-center">
                <a hx-get="router.php?view=proveedores_pedidos&subview=detalle&pedido_id=<?php echo (int)$ped['id']; ?>" hx-target="#main-content"
                   class="px-2 py-1 rounded border border-tertiary/30 text-tertiary text-[9px] cursor-pointer" title="Recepción, estado y factura se gestionan en Proveedores · Pedidos">
                    Gestionar →
                </a>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

<!-- Sección D — Impacto cambios de precio -->
<div class="rounded-md border border-secondary/15 bg-surface overflow-hidden">
    <div class="px-4 py-3 border-b border-secondary/10 flex items-center gap-4">
        <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Impacto cambios de precio en inventario</p>
        <div class="flex gap-1 ml-auto">
            <?php foreach ([7, 30, 90] as $d): ?>
            <a hx-get="<?php echo $baseUrl; ?>&dias_precios=<?php echo $d; ?>" hx-target="#main-content"
               class="px-2 py-0.5 rounded text-[9px] border <?php echo $fDias===$d?'bg-tertiary text-white border-tertiary':'border-secondary/20 text-secondary'; ?> cursor-pointer"><?php echo $d; ?>d</a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php if (empty($cambiosPrecios)): ?>
    <p class="px-4 py-4 text-xs text-secondary italic">Sin cambios de precio en los últimos <?php echo $fDias; ?> días.</p>
    <?php else: ?>
    <div class="overflow-x-auto">
    <table class="w-full text-xs">
        <thead><tr class="bg-neutral/30">
            <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary font-normal">Fecha</th>
            <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary font-normal">Producto</th>
            <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary font-normal">Proveedor</th>
            <th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">P.Anterior</th>
            <th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">P.Nuevo</th>
            <th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">Diferencia</th>
            <th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">Stock</th>
            <th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">Impacto valor</th>
        </tr></thead>
        <tbody class="divide-y divide-secondary/5">
        <?php foreach ($cambiosPrecios as $cp): ?>
        <?php
        $dif   = (float)$cp['diferencia'];
        $pct   = $cp['precio_anterior'] > 0 ? round(($dif / (float)$cp['precio_anterior']) * 100, 1) : 0;
        $difCls = $dif > 0 ? 'text-red-700' : ($dif < 0 ? 'text-emerald-700' : 'text-secondary');
        $impCls = (float)$cp['impacto_valor'] < 0 ? 'text-emerald-700' : ((float)$cp['impacto_valor'] > 0 ? 'text-red-700' : 'text-secondary');
        ?>
        <tr>
            <td class="px-3 py-1.5 text-secondary"><?php echo substr($cp['fecha_registro'],0,10); ?></td>
            <td class="px-3 py-1.5 text-primary"><?php echo htmlspecialchars(mb_substr($cp['prod_nombre'],0,30), ENT_QUOTES); ?></td>
            <td class="px-3 py-1.5 text-secondary"><?php echo htmlspecialchars($cp['prov_nombre'], ENT_QUOTES); ?></td>
            <td class="px-3 py-1.5 text-right"><?php echo $cp['precio_anterior'] !== null ? number_format((float)$cp['precio_anterior'],2,',','.') . ' €' : '—'; ?></td>
            <td class="px-3 py-1.5 text-right font-medium"><?php echo number_format((float)$cp['precio_nuevo'],2,',','.'); ?> €</td>
            <td class="px-3 py-1.5 text-right <?php echo $difCls; ?>"><?php echo ($dif>=0?'+':'') . number_format($dif,2,',','.'); ?> € (<?php echo ($pct>=0?'+':'').$pct; ?>%)</td>
            <td class="px-3 py-1.5 text-right text-secondary"><?php echo number_format((float)$cp['stock_actual'],2,',','.'); ?></td>
            <td class="px-3 py-1.5 text-right font-medium <?php echo $impCls; ?>"><?php $iv=(float)$cp['impacto_valor']; echo ($iv>=0?'+':'').number_format($iv,2,',','.'); ?> €</td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

<!-- Sección E — Asistente IA de compras -->
<div class="rounded-md border border-secondary/15 bg-surface overflow-hidden" id="inv-seccion-ia">
    <div class="px-4 py-3 border-b border-secondary/10 flex items-center justify-between">
        <div>
            <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Asistente IA — Sugerencia de compra</p>
            <p class="text-xs text-secondary mt-0.5">Análisis automático de stock, rotación y precios para generar un pedido optimizado.</p>
        </div>
        <button id="inv-btn-ai-generar" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-tertiary text-white text-xs">
            <i data-core-icon="wand-sparkles" class="w-4 h-4"></i> Generar análisis
        </button>
    </div>
    <div id="inv-ia-loading" class="hidden px-4 py-6 text-center">
        <div class="inline-block h-6 w-6 animate-spin rounded-full border-2 border-tertiary border-t-transparent"></div>
        <p class="text-xs text-secondary mt-2">Analizando inventario con IA...</p>
    </div>
    <div id="inv-ia-resultado" class="<?php echo $ultimaSugerencia ? '' : 'hidden'; ?>">
        <?php if ($ultimaSugerencia && is_array($ultimaSugerencia['resultado'])): ?>
        <?php $res = $ultimaSugerencia['resultado']; ?>
        <div class="px-4 py-4 space-y-4">
            <?php if (!empty($res['alertas_criticas'])): ?>
            <div class="flex flex-wrap gap-2">
                <?php foreach ($res['alertas_criticas'] as $ac): ?>
                <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs text-red-700 bg-red-500/10 border border-red-500/20">
                    <i data-core-icon="triangle-alert" class="w-2.5 h-2.5"></i> <?php echo htmlspecialchars($ac, ENT_QUOTES); ?>
                </span>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <p class="text-sm text-primary"><?php echo htmlspecialchars($res['resumen_texto'] ?? '', ENT_QUOTES); ?></p>

            <?php if (!empty($res['productos_sugeridos'])): ?>
            <div class="overflow-x-auto rounded-md border border-secondary/10">
            <table class="w-full text-xs">
                <thead><tr class="bg-neutral/30">
                    <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary font-normal">Producto</th>
                    <th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">Stock</th>
                    <th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">Mínimo</th>
                    <th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">Cantidad</th>
                    <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary font-normal">Proveedor</th>
                    <th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">P.Unit.</th>
                    <th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">Total</th>
                    <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary font-normal">Motivo</th>
                </tr></thead>
                <tbody class="divide-y divide-secondary/5">
                <?php foreach ($res['productos_sugeridos'] as $idx => $ps): ?>
                <tr>
                    <td class="px-3 py-1.5 text-primary"><?php echo htmlspecialchars($ps['nombre'] ?? '', ENT_QUOTES); ?></td>
                    <td class="px-3 py-1.5 text-right text-secondary"><?php echo number_format((float)($ps['stock_actual']??0),2,',','.'); ?></td>
                    <td class="px-3 py-1.5 text-right text-secondary"><?php echo number_format((float)($ps['stock_minimo']??0),2,',','.'); ?></td>
                    <td class="px-3 py-1.5 text-right">
                        <input type="number" name="lineas[<?php echo $idx; ?>][cantidad]" value="<?php echo (float)($ps['cantidad_sugerida']??1); ?>"
                               min="0.001" step="0.001"
                               class="w-20 rounded border border-secondary/20 bg-surface px-1.5 py-0.5 text-xs text-right inv-sug-qty"
                               data-idx="<?php echo $idx; ?>">
                        <input type="hidden" name="lineas[<?php echo $idx; ?>][producto_id]" value="<?php echo (int)($ps['producto_id']??0); ?>">
                        <input type="hidden" name="lineas[<?php echo $idx; ?>][proveedor_id]" value="<?php echo (int)($ps['proveedor_id']??0); ?>">
                        <input type="hidden" name="lineas[<?php echo $idx; ?>][precio_unitario]" value="<?php echo (float)($ps['precio_unitario']??0); ?>">
                    </td>
                    <td class="px-3 py-1.5 text-secondary"><?php echo htmlspecialchars($ps['proveedor_nombre']??'', ENT_QUOTES); ?></td>
                    <td class="px-3 py-1.5 text-right"><?php echo number_format((float)($ps['precio_unitario']??0),2,',','.'); ?> €</td>
                    <td class="px-3 py-1.5 text-right font-medium"><?php echo number_format((float)($ps['total_estimado']??0),2,',','.'); ?> €</td>
                    <td class="px-3 py-1.5 text-secondary text-[9px]"><?php echo htmlspecialchars(mb_substr($ps['motivo']??'',0,50), ENT_QUOTES); ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <div class="flex items-center justify-between">
                <p class="text-sm font-semibold text-primary">Total estimado: <?php echo number_format((float)($res['total_pedido_estimado']??0),2,',','.'); ?> €</p>
                <div class="flex gap-2">
                    <button id="inv-btn-ai-regenerar" class="px-3 py-1.5 rounded-md border border-secondary/20 text-secondary text-xs">↺ Regenerar</button>
                    <button id="inv-btn-ai-descartar" data-sug-id="<?php echo (int)($ultimaSugerencia['id']??0); ?>" class="px-3 py-1.5 rounded-md border border-red-500/20 text-red-700 text-xs">Descartar</button>
                    <button id="inv-btn-ai-ejecutar" data-sug-id="<?php echo (int)($ultimaSugerencia['id']??0); ?>" class="px-4 py-1.5 rounded-md bg-tertiary text-white text-xs font-medium">
                        <i data-core-icon="shopping-cart" class="w-4 h-4 mr-1"></i> Generar pedidos
                    </button>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
    <div id="inv-ia-empty" class="<?php echo $ultimaSugerencia ? 'hidden' : ''; ?> px-4 py-6 text-center text-secondary text-xs">
        Haz clic en "Generar análisis" para obtener una sugerencia de compra basada en tu stock actual y rotación.
    </div>
</div>

</div>

<script data-fragment-script="inv-resumen">
if (!window.nxConfirm) {
  // Confirmación accesible con promesa (sustituye a window.confirm): role=alertdialog, foco atrapado, Escape cancela, devuelve el foco.
  window.nxConfirm = function (msg, opts) {
    opts = opts || {};
    return new Promise(function (resolve) {
      var prev = document.activeElement;
      var ov = document.createElement('div');
      ov.setAttribute('data-nx-confirm', '1');
      ov.className = 'fixed inset-0 z-[400] flex items-center justify-center bg-slate-900/50 p-4';
      ov.innerHTML = '<div role="alertdialog" aria-modal="true" aria-labelledby="nx-confirm-msg" class="w-full max-w-sm rounded-xl bg-white p-5 shadow-xl">'
        + '<p id="nx-confirm-msg" class="text-sm text-slate-800 whitespace-pre-line"></p>'
        + '<div class="mt-4 flex justify-end gap-2">'
        + '<button type="button" data-nx-cancel class="inline-flex items-center rounded-lg border border-slate-300 px-3 py-1.5 text-[12.5px] font-medium text-slate-700 hover:bg-slate-50"></button>'
        + '<button type="button" data-nx-ok class="inline-flex items-center rounded-lg px-3 py-1.5 text-[12.5px] font-semibold text-white ' + (opts.tone === 'danger' ? 'bg-red-600 hover:bg-red-500' : 'bg-slate-900 hover:bg-slate-700') + '"></button>'
        + '</div></div>';
      ov.querySelector('#nx-confirm-msg').textContent = String(msg);
      ov.querySelector('[data-nx-cancel]').textContent = opts.cancelLabel || 'Cancelar';
      ov.querySelector('[data-nx-ok]').textContent = opts.okLabel || 'Aceptar';
      var onKey = function (e) {
        if (e.key === 'Escape') { e.preventDefault(); done(false); return; }
        if (e.key === 'Tab') {
          var b = ov.querySelectorAll('button'); var f = b[0], l = b[b.length - 1];
          if (e.shiftKey && document.activeElement === f) { e.preventDefault(); l.focus(); }
          else if (!e.shiftKey && document.activeElement === l) { e.preventDefault(); f.focus(); }
        }
      };
      var done = function (ok) {
        ov.remove(); document.removeEventListener('keydown', onKey, true);
        if (prev && prev.focus) { try { prev.focus(); } catch (e) {} }
        resolve(ok);
      };
      ov.querySelector('[data-nx-cancel]').addEventListener('click', function () { done(false); });
      ov.querySelector('[data-nx-ok]').addEventListener('click', function () { done(true); });
      ov.addEventListener('click', function (e) { if (e.target === ov) done(false); });
      document.addEventListener('keydown', onKey, true);
      document.body.appendChild(ov);
      ov.querySelector('[data-nx-ok]').focus();
    });
  };
}

(function () {
    if (window.__invResumenInit) return;
    window.__invResumenInit = true;

    function invPost(action, data, onSuccess, onError) {
        fetch('router.php?view=inventario_resumen&action=' + action, {
            method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: new URLSearchParams(data)
        })
        .then(r => r.json())
        .then(d => d.ok ? onSuccess(d) : (onError ? onError(d) : alert('Error: ' + d.error)))
        .catch(() => alert('Error de conexión.'));
    }

    function recargar() {
        if (window.htmx) htmx.ajax('GET', 'router.php?view=inventario_resumen', '#main-content');
    }

    // Todos los handlers van delegados en document para sobrevivir a los swaps de HTMX
    document.addEventListener('click', function (e) {
        if (e.target.closest('#inv-btn-ai-generar') || e.target.closest('#inv-btn-ai-regenerar')) {
            generarSugerencia();
            return;
        }
        const btnDesc = e.target.closest('#inv-btn-ai-descartar');
        if (btnDesc) {
            if (!btnDesc.dataset.nxConfirmed) {
                nxConfirm('¿Descartar esta sugerencia?', { tone: 'default' }).then(function (ok) { if (!ok) return; btnDesc.dataset.nxConfirmed = '1'; btnDesc.click(); delete btnDesc.dataset.nxConfirmed; });
                return;
            }
            invPost('ai_sugerencia_descartar', { sugerencia_id: btnDesc.dataset.sugId }, recargar);
            return;
        }
        const btnEjec = e.target.closest('#inv-btn-ai-ejecutar');
        if (btnEjec) {
            ejecutarSugerencia(btnEjec.dataset.sugId);
            return;
        }
    });

    // Generar sugerencia IA
    function generarSugerencia() {
        document.getElementById('inv-ia-loading').classList.remove('hidden');
        document.getElementById('inv-ia-resultado').classList.add('hidden');
        document.getElementById('inv-ia-empty').classList.add('hidden');

        fetch('router.php?view=inventario_resumen&action=ai_sugerencia_generar', {
            method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'dias_rotacion=30'
        })
        .then(r => r.json())
        .then(d => {
            document.getElementById('inv-ia-loading').classList.add('hidden');
            if (d.ok) {
                recargar();
            } else {
                document.getElementById('inv-ia-empty').classList.remove('hidden');
                alert('Error IA: ' + (d.error || 'Error desconocido'));
            }
        })
        .catch(() => {
            document.getElementById('inv-ia-loading').classList.add('hidden');
            document.getElementById('inv-ia-empty').classList.remove('hidden');
            alert('Error de conexión con la API de IA.');
        });
    }

    function ejecutarSugerencia(sugId) {
        nxConfirm('¿Generar pedidos de compra con estas líneas? Se crearán como borradores.').then(function (ok) { if (ok) ejecutarSugerenciaConfirmada(sugId); });
    }
    function ejecutarSugerenciaConfirmada(sugId) {
        const lineas = {};
        document.querySelectorAll('.inv-sug-qty').forEach(inp => {
            const idx = inp.dataset.idx;
            lineas['lineas[' + idx + '][cantidad]']      = inp.value;
            const row = inp.closest('tr');
            lineas['lineas[' + idx + '][producto_id]']   = row.querySelector('[name$="[producto_id]"]')?.value || '';
            lineas['lineas[' + idx + '][proveedor_id]']  = row.querySelector('[name$="[proveedor_id]"]')?.value || '';
            lineas['lineas[' + idx + '][precio_unitario]'] = row.querySelector('[name$="[precio_unitario]"]')?.value || '';
        });
        fetch('router.php?view=inventario_resumen&action=ai_sugerencia_ejecutar', {
            method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: new URLSearchParams({ sugerencia_id: sugId, ...lineas })
        })
        .then(r => r.json())
        .then(d => {
            if (d.ok) {
                alert(d.message);
                recargar();
            } else { alert('Error: ' + d.error); }
        });
    }

})();
</script>
