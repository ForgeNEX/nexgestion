<?php
/** @var PDO $pdo */

// ── Evolución histórica — endpoint JSON ───────────────────────────────────────
if (isset($_GET['_hist_evol']) && (int)$_GET['_hist_evol'] > 0) {
    $__prodId = (int)$_GET['_hist_evol'];
    $__byProv = [];
    try {
        $__st = $pdo->prepare('SELECT h.fecha_registro, h.precio, pr.nombre AS prov_nombre FROM prov_historial_precios h JOIN prov_proveedor_producto pp ON pp.id = h.proveedor_producto_id JOIN prov_proveedores pr ON pr.id = pp.proveedor_id WHERE pp.producto_id = ? ORDER BY pr.id ASC, h.fecha_registro ASC, h.id ASC');
        $__st->execute([$__prodId]);
        foreach ($__st->fetchAll(PDO::FETCH_ASSOC) as $__r) {
            $__n = (string)$__r['prov_nombre'];
            if (!isset($__byProv[$__n])) $__byProv[$__n] = [];
            $__byProv[$__n][] = ['x' => substr((string)$__r['fecha_registro'], 0, 10), 'y' => (float)$__r['precio']];
        }
    } catch (Throwable $__e) {}
    $__series = [];
    foreach ($__byProv as $__name => $__pts) {
        $__series[] = ['label' => $__name, 'data' => $__pts];
    }
    header('Content-Type: application/json');
    echo json_encode($__series);
    return;
}

// ── Comparativa inline — endpoint HTML ───────────────────────────────────────
if (isset($_GET['_cmp_prod']) && (int)$_GET['_cmp_prod'] > 0) {
    $cpId    = (int)$_GET['_cmp_prod'];
    $cmpRows = [];
    try {
        $st = $pdo->prepare('SELECT pp.id pp_id, pp.precio_compra, pp.moneda, pp.plazo_entrega_dias, pp.disponibilidad, pp.stock_minimo, pr.nombre prov_nombre, pr.calificacion FROM prov_proveedor_producto pp JOIN prov_proveedores pr ON pr.id=pp.proveedor_id WHERE pp.producto_id=? ORDER BY pp.precio_compra ASC');
        $st->execute([$cpId]);
        $cmpRows = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}
    if (empty($cmpRows)) {
        echo '<p class="label-mono text-[10px] text-secondary italic mt-2">Sin datos de proveedores para este producto.</p>';
        return;
    }
    $minPrecio = min(array_filter(array_column($cmpRows, 'precio_compra'), fn($v) => $v !== null) ?: [0]);
    $minLead   = min(array_filter(array_column($cmpRows, 'plazo_entrega_dias'), fn($v) => $v !== null) ?: [0]);
    echo '<div class="overflow-x-auto mt-3"><table class="w-full text-xs">';
    echo '<thead><tr class="border-b border-secondary/10 bg-neutral/30">';
    echo '<th class="px-3 py-2 text-left label-mono text-[9px] text-secondary font-normal">Proveedor</th>';
    echo '<th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">Precio</th>';
    echo '<th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">Estimado 100 ud.</th>';
    echo '<th class="px-3 py-2 text-center label-mono text-[9px] text-secondary font-normal">Lead time</th>';
    echo '<th class="px-3 py-2 text-center label-mono text-[9px] text-secondary font-normal">Disponibilidad</th>';
    echo '</tr></thead><tbody class="divide-y divide-secondary/5">';
    foreach ($cmpRows as $cr) {
        $isBest  = ($cr['precio_compra'] !== null && (float)$cr['precio_compra'] === (float)$minPrecio);
        $isFast  = ($cr['plazo_entrega_dias'] !== null && (int)$cr['plazo_entrega_dias'] === (int)$minLead && $minLead > 0);
        $rowCls  = $isBest ? 'bg-emerald-500/5' : '';
        $precio  = $cr['precio_compra'] !== null ? number_format((float)$cr['precio_compra'],2,',','.') . ' ' . htmlspecialchars($cr['moneda'] ?? 'EUR', ENT_QUOTES) : '—';
        $est100  = $cr['precio_compra'] !== null ? number_format((float)$cr['precio_compra'] * 100,2,',','.') . ' ' . htmlspecialchars($cr['moneda'] ?? 'EUR', ENT_QUOTES) : '—';
        $lead    = $cr['plazo_entrega_dias'] ? (int)$cr['plazo_entrega_dias'] . ' días' : '—';
        $dispCls = ['disponible'=>'text-emerald-700','no_disponible'=>'text-red-700','descatalogado'=>'text-secondary'][$cr['disponibilidad']] ?? 'text-secondary';
        $dispLbl = ['disponible'=>'Disponible','no_disponible'=>'No disponible','descatalogado'=>'Descatalogado'][$cr['disponibilidad']] ?? $cr['disponibilidad'];
        echo "<tr class=\"{$rowCls}\">";
        echo '<td class="px-3 py-2 font-medium text-primary">' . htmlspecialchars($cr['prov_nombre'], ENT_QUOTES) . ($isBest ? ' <span class="label-mono text-[8px] text-emerald-600 inline-flex items-center gap-1"><i data-lucide="check" class="w-3 h-3"></i>mejor precio</span>' : '') . '</td>';
        echo '<td class="px-3 py-2 text-right font-mono text-primary' . ($isBest ? ' font-bold text-emerald-700' : '') . '">' . $precio . '</td>';
        echo '<td class="px-3 py-2 text-right font-mono text-secondary">' . $est100 . '</td>';
        echo '<td class="px-3 py-2 text-center text-secondary' . ($isFast ? ' text-blue-700 font-bold' : '') . '">' . $lead . '</td>';
        echo '<td class="px-3 py-2 text-center ' . $dispCls . ' label-mono text-[9px]">' . $dispLbl . '</td>';
        echo '</tr>';
    }
    echo '</tbody></table></div>';
    return;
}

// ── Parámetros del dashboard ──────────────────────────────────────────────────
$periodo  = trim($_GET['periodo'] ?? 'mes');
$fProvId  = (int)($_GET['prov_id'] ?? 0);
$dateFrom = '';
$dateTo   = date('Y-m-d');

$__drv = '';
try { $__drv = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME); } catch (Throwable $e) {}

switch ($periodo) {
    case '7d':    $dateFrom = date('Y-m-d', strtotime('-7 days')); break;
    case 'mes':   $dateFrom = date('Y-m-01'); break;
    case 'mes_ant': $dateFrom = date('Y-m-01', strtotime('first day of last month')); $dateTo = date('Y-m-t', strtotime('last day of last month')); break;
    case 'trim':  $dateFrom = date('Y-m-d', strtotime('-3 months')); break;
    case 'anyo':  $dateFrom = date('Y-01-01'); break;
    case 'anyo_ant': $dateFrom = date('Y-01-01', strtotime('-1 year')); $dateTo = date('Y-12-31', strtotime('-1 year')); break;
    case 'custom':
        $dateFrom = trim($_GET['desde'] ?? date('Y-m-01'));
        $dateTo   = trim($_GET['hasta'] ?? date('Y-m-d'));
        break;
    default: $dateFrom = date('Y-m-01');
}

$periodoLabels = ['7d'=>'Últimos 7 días','mes'=>'Este mes','mes_ant'=>'Mes anterior','trim'=>'Este trimestre','anyo'=>'Este año','anyo_ant'=>'Año anterior','custom'=>'Rango personalizado'];

// ── KPIs principales ──────────────────────────────────────────────────────────
$kpiGasto = $kpiPedidos = $kpiProvActivos = $kpiMediaCalif = $kpiIncAbiertas = $kpiProductos = 0;
$kpiGastoPrev = 0;
$totalProveedores = 0;

try {
    $__pWhere = $fProvId > 0 ? ' AND proveedor_id = ?' : '';
    $__pParam = $fProvId > 0 ? [$fProvId] : [];

    if ($__drv === 'mysql') {
        $__q = "SELECT COALESCE(SUM(total),0) FROM prov_pedidos WHERE fecha_pedido BETWEEN ? AND ? AND estado NOT IN ('cancelado','borrador'){$__pWhere}";
        $st = $pdo->prepare($__q); $st->execute(array_merge([$dateFrom,$dateTo], $__pParam)); $kpiGasto = (float)$st->fetchColumn();

        $__q = "SELECT COUNT(*) FROM prov_pedidos WHERE fecha_pedido BETWEEN ? AND ? AND estado NOT IN ('cancelado'){$__pWhere}";
        $st = $pdo->prepare($__q); $st->execute(array_merge([$dateFrom,$dateTo], $__pParam)); $kpiPedidos = (int)$st->fetchColumn();

        $__q = "SELECT COUNT(DISTINCT proveedor_id) FROM prov_pedidos WHERE fecha_pedido BETWEEN ? AND ?{$__pWhere}";
        $st = $pdo->prepare($__q); $st->execute(array_merge([$dateFrom,$dateTo], $__pParam)); $kpiProvActivos = (int)$st->fetchColumn();

        $__q = "SELECT COUNT(DISTINCT pl.producto_id) FROM prov_pedido_lineas pl JOIN prov_pedidos pe ON pe.id=pl.pedido_id WHERE pe.fecha_pedido BETWEEN ? AND ?" . ($fProvId > 0 ? ' AND pe.proveedor_id = ?' : '');
        $st = $pdo->prepare($__q); $st->execute(array_merge([$dateFrom,$dateTo], $__pParam)); $kpiProductos = (int)$st->fetchColumn();
    } else {
        $__q = "SELECT COALESCE(SUM(total),0) FROM prov_pedidos WHERE fecha_pedido BETWEEN ? AND ? AND estado NOT IN ('cancelado','borrador')" . ($fProvId > 0 ? ' AND proveedor_id = ?' : '');
        $st = $pdo->prepare($__q); $st->execute(array_merge([$dateFrom,$dateTo], $__pParam)); $kpiGasto = (float)$st->fetchColumn();

        $__q = "SELECT COUNT(*) FROM prov_pedidos WHERE fecha_pedido BETWEEN ? AND ? AND estado NOT IN ('cancelado')" . ($fProvId > 0 ? ' AND proveedor_id = ?' : '');
        $st = $pdo->prepare($__q); $st->execute(array_merge([$dateFrom,$dateTo], $__pParam)); $kpiPedidos = (int)$st->fetchColumn();

        $__q = "SELECT COUNT(DISTINCT proveedor_id) FROM prov_pedidos WHERE fecha_pedido BETWEEN ? AND ?" . ($fProvId > 0 ? ' AND proveedor_id = ?' : '');
        $st = $pdo->prepare($__q); $st->execute(array_merge([$dateFrom,$dateTo], $__pParam)); $kpiProvActivos = (int)$st->fetchColumn();

        $__q = "SELECT COUNT(DISTINCT pl.producto_id) FROM prov_pedido_lineas pl JOIN prov_pedidos pe ON pe.id=pl.pedido_id WHERE pe.fecha_pedido BETWEEN ? AND ?" . ($fProvId > 0 ? ' AND pe.proveedor_id = ?' : '');
        $st = $pdo->prepare($__q); $st->execute(array_merge([$dateFrom,$dateTo], $__pParam)); $kpiProductos = (int)$st->fetchColumn();
    }

    $st = $pdo->query("SELECT COALESCE(AVG(calificacion),0) FROM prov_proveedores WHERE estado='activo'"); $kpiMediaCalif = round((float)$st->fetchColumn(), 1);
    // "Abiertas" = todo lo no terminado (abierta/en_gestion/escalada); compatible con el ENUM legacy abierta/resuelta
    $st = $pdo->query("SELECT COUNT(*) FROM prov_incidencias WHERE estado NOT IN ('resuelta','cerrada')"); $kpiIncAbiertas = (int)$st->fetchColumn();
    $st = $pdo->query('SELECT COUNT(*) FROM prov_proveedores'); $totalProveedores = (int)$st->fetchColumn();
} catch (Throwable $e) {}

// ── Top 10 proveedores por gasto en el período ───────────────────────────────
$topProveedores = [];
try {
    $__pWhere2 = $fProvId > 0 ? ' AND pe.proveedor_id = ?' : '';
    $__pParam2 = $fProvId > 0 ? [$fProvId] : [];
    $st = $pdo->prepare("SELECT pr.id, pr.nombre, pr.calificacion, COUNT(pe.id) AS num_pedidos, COALESCE(SUM(pe.total),0) AS gasto, (SELECT COUNT(*) FROM prov_incidencias inc WHERE inc.proveedor_id=pr.id AND inc.estado NOT IN ('resuelta','cerrada')) AS inc_abiertas FROM prov_proveedores pr LEFT JOIN prov_pedidos pe ON pe.proveedor_id=pr.id AND pe.fecha_pedido BETWEEN ? AND ? AND pe.estado NOT IN ('cancelado','borrador'){$__pWhere2} GROUP BY pr.id, pr.nombre, pr.calificacion ORDER BY gasto DESC LIMIT 10");
    $st->execute(array_merge([$dateFrom,$dateTo], $__pParam2));
    $topProveedores = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}
$maxGasto = max(array_column($topProveedores, 'gasto') ?: [1]);
$totalGastoTop = array_sum(array_column($topProveedores, 'gasto'));

// ── Evolución de gasto ───────────────────────────────────────────────────────
$evolucionGasto = [];
try {
    if ($__drv === 'mysql') {
        $__intervalo = (strtotime($dateTo) - strtotime($dateFrom)) < 31*86400 ? '%Y-%m-%d' : ((strtotime($dateTo) - strtotime($dateFrom)) < 91*86400 ? '%Y-%u' : '%Y-%m');
        $st = $pdo->prepare("SELECT DATE_FORMAT(fecha_pedido,?) AS periodo, COALESCE(SUM(total),0) AS gasto FROM prov_pedidos WHERE fecha_pedido BETWEEN ? AND ? AND estado NOT IN ('cancelado','borrador')" . ($fProvId > 0 ? ' AND proveedor_id=?' : '') . " GROUP BY periodo ORDER BY periodo ASC");
        $__ep = array_merge([$__intervalo,$dateFrom,$dateTo], $fProvId > 0 ? [$fProvId] : []);
        $st->execute($__ep);
        $evolucionGasto = $st->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $__diff = strtotime($dateTo) - strtotime($dateFrom);
        $__fmt  = $__diff < 31*86400 ? '%Y-%m-%d' : ($__diff < 91*86400 ? '%Y-%W' : '%Y-%m');
        $st = $pdo->prepare("SELECT strftime(?,fecha_pedido) AS periodo, COALESCE(SUM(total),0) AS gasto FROM prov_pedidos WHERE fecha_pedido BETWEEN ? AND ? AND estado NOT IN ('cancelado','borrador')" . ($fProvId > 0 ? ' AND proveedor_id=?' : '') . " GROUP BY periodo ORDER BY periodo ASC");
        $__ep = array_merge([$__fmt,$dateFrom,$dateTo], $fProvId > 0 ? [$fProvId] : []);
        $st->execute($__ep);
        $evolucionGasto = $st->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) {}

// ── Análisis calidad por proveedor ───────────────────────────────────────────
$calidadRows = [];
try {
    $st = $pdo->prepare("SELECT pr.id, pr.nombre, COUNT(ev.id) AS num_evals, COALESCE(AVG(ev.calificacion),0) AS media_calif, (SELECT COUNT(*) FROM prov_incidencias inc WHERE inc.proveedor_id=pr.id AND inc.fecha_apertura BETWEEN ? AND ?) AS inc_periodo, (SELECT COUNT(*) FROM prov_incidencias inc2 WHERE inc2.proveedor_id=pr.id AND inc2.estado IN ('resuelta','cerrada') AND inc2.fecha_apertura BETWEEN ? AND ?) AS inc_resueltas FROM prov_proveedores pr LEFT JOIN prov_evaluaciones ev ON ev.proveedor_id=pr.id AND ev.created_at BETWEEN ? AND ? " . ($fProvId > 0 ? ' WHERE pr.id=?' : '') . " GROUP BY pr.id, pr.nombre ORDER BY media_calif DESC LIMIT 20");
    $__qp = [$dateFrom,$dateTo,$dateFrom,$dateTo,$dateFrom,$dateTo];
    if ($fProvId > 0) $__qp[] = $fProvId;
    $st->execute($__qp);
    $calidadRows = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// ── Alertas inteligentes ─────────────────────────────────────────────────────
$alertasInc = $alertasSinPedidos = $alertasSubidaPrecio = [];
try {
    $st = $pdo->query("SELECT pr.id, pr.nombre, COUNT(inc.id) AS dias FROM prov_proveedores pr JOIN prov_incidencias inc ON inc.proveedor_id=pr.id WHERE inc.estado NOT IN ('resuelta','cerrada') GROUP BY pr.id, pr.nombre HAVING COUNT(inc.id) > 0 ORDER BY dias DESC LIMIT 10");
    $alertasInc = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}
try {
    $__q = $__drv === 'mysql'
        ? "SELECT pr.id, pr.nombre, MAX(pe.fecha_pedido) AS ult FROM prov_proveedores pr LEFT JOIN prov_pedidos pe ON pe.proveedor_id=pr.id WHERE pr.estado='activo' GROUP BY pr.id, pr.nombre HAVING ult IS NULL OR ult < DATE_SUB(CURDATE(), INTERVAL 90 DAY) LIMIT 10"
        : "SELECT pr.id, pr.nombre, MAX(pe.fecha_pedido) AS ult FROM prov_proveedores pr LEFT JOIN prov_pedidos pe ON pe.proveedor_id=pr.id WHERE pr.estado='activo' GROUP BY pr.id, pr.nombre HAVING ult IS NULL OR ult < date('now','-90 days') LIMIT 10";
    $alertasSinPedidos = $pdo->query($__q)->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}
try {
    $__q = $__drv === 'mysql'
        ? "SELECT p.nombre AS prod_nombre, pr.nombre AS prov_nombre, h1.precio AS precio_actual, h2.precio AS precio_anterior, pr.id AS prov_id FROM prov_historial_precios h1 JOIN prov_historial_precios h2 ON h2.proveedor_producto_id=h1.proveedor_producto_id JOIN prov_proveedor_producto pp ON pp.id=h1.proveedor_producto_id JOIN prov_productos p ON p.id=pp.producto_id JOIN prov_proveedores pr ON pr.id=pp.proveedor_id WHERE h1.fecha_registro >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) AND h2.id=(SELECT MAX(id) FROM prov_historial_precios WHERE proveedor_producto_id=h1.proveedor_producto_id AND id < h1.id) AND h2.precio > 0 AND (h1.precio - h2.precio) / h2.precio > 0.10 ORDER BY (h1.precio - h2.precio) / h2.precio DESC LIMIT 10"
        : "SELECT p.nombre AS prod_nombre, pr.nombre AS prov_nombre, h1.precio AS precio_actual, h2.precio AS precio_anterior, pr.id AS prov_id FROM prov_historial_precios h1 JOIN prov_historial_precios h2 ON h2.proveedor_producto_id=h1.proveedor_producto_id JOIN prov_proveedor_producto pp ON pp.id=h1.proveedor_producto_id JOIN prov_productos p ON p.id=pp.producto_id JOIN prov_proveedores pr ON pr.id=pp.proveedor_id WHERE h1.fecha_registro >= date('now','-30 days') AND h2.id=(SELECT MAX(id) FROM prov_historial_precios WHERE proveedor_producto_id=h1.proveedor_producto_id AND id < h1.id) AND h2.precio > 0 AND (h1.precio - h2.precio) / h2.precio > 0.10 ORDER BY (h1.precio - h2.precio) / h2.precio DESC LIMIT 10";
    $alertasSubidaPrecio = $pdo->query($__q)->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Lista de proveedores para selector
$todosProveedores = [];
try {
    $st = $pdo->query('SELECT id, nombre FROM prov_proveedores ORDER BY nombre');
    $todosProveedores = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Análisis Proveedores';
    $moduleHeroDescription = 'Gestión operativa de Análisis Proveedores.';
    $moduleHeroActionsHtml = '';
    $__heroPartial = __DIR__ . '/../../../views/partials/module_hero.php';
    if (is_file($__heroPartial)) { include $__heroPartial; }
    else { echo '<div class="flex flex-wrap items-start justify-between gap-3 mb-4"><div><h1 class="text-xl font-bold text-slate-900">' . htmlspecialchars((string)$moduleHeroTitle, ENT_QUOTES, 'UTF-8') . '</h1>' . (!empty($moduleHeroDescription) ? '<p class="text-sm text-slate-500 mt-0.5">' . htmlspecialchars((string)$moduleHeroDescription, ENT_QUOTES, 'UTF-8') . '</p>' : '') . '</div><div class="flex flex-wrap items-center gap-2">' . ($moduleHeroActionsHtml ?? '') . '</div></div>'; }
?>
<div data-module-root="proveedores" class="space-y-5">

    <!-- Cabecera con selector de período -->
    <div class="bg-surface rounded-lg border border-secondary/10 p-4">
        <form hx-get="router.php?view=proveedores_analisis" hx-target="#main-content" class="flex flex-wrap gap-3 items-end" hx-push-url="true">
            <div class="flex flex-wrap gap-2 ml-auto items-end">
                <div class="flex gap-1 flex-wrap">
                    <?php foreach ($periodoLabels as $pKey => $pLabel): ?>
                    <?php if ($pKey !== 'custom'): ?>
                    <button type="submit" name="periodo" value="<?php echo $pKey; ?>" class="px-2.5 py-1.5 rounded-md label-mono text-[9px] border transition-colors <?php echo $periodo === $pKey ? 'bg-tertiary text-white border-tertiary' : 'border-secondary/20 text-secondary hover:bg-neutral/40'; ?>"><?php echo $pLabel; ?></button>
                    <?php endif; ?>
                    <?php endforeach; ?>
                </div>
                <!-- requestSubmit dispara el evento submit (HTMX lo intercepta); form.submit() haría
                     una navegación nativa fuera del shell y acababa en el dashboard del CRM -->
                <select name="prov_id" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"
                        onchange="this.form.requestSubmit ? this.form.requestSubmit() : (window.htmx && htmx.trigger(this.form, 'submit'))">
                    <option value="">Todos los proveedores</option>
                    <?php foreach ($todosProveedores as $tp): ?>
                        <option value="<?php echo (int)$tp['id']; ?>" <?php if ($fProvId === (int)$tp['id']) echo 'selected'; ?>><?php echo s((string)$tp['nombre']); ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if ($periodo === 'custom'): ?>
                <input type="text" name="desde" value="<?php echo s($dateFrom); ?>" data-core-datepicker data-core-datepicker-placeholder="Desde" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="bg-neutral px-3 py-1.5 rounded-md text-sm border border-secondary/20">
                <input type="text" name="hasta" value="<?php echo s($dateTo); ?>" data-core-datepicker data-core-datepicker-placeholder="Hasta" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="bg-neutral px-3 py-1.5 rounded-md text-sm border border-secondary/20">
                <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Aplicar</button>
                <?php else: ?>
                <input type="hidden" name="periodo" value="<?php echo s($periodo); ?>">
                <button type="submit" name="periodo" value="custom" class="px-2.5 py-1.5 rounded-md label-mono text-[9px] border border-secondary/20 text-secondary">Personalizado</button>
                <?php endif; ?>
            </div>
        </form>
        <p class="label-mono text-[9px] text-secondary/70 mt-2">Período: <?php echo s($dateFrom); ?> — <?php echo s($dateTo); ?> · Datos actualizados el <?php echo date('d/m/Y H:i'); ?></p>
    </div>

    <!-- KPIs principales (5 tarjetas) -->
    <?php
    // Enlaces con parámetros que las vistas destino realmente leen
    // (pedidos.php: fecha_desde/fecha_hasta/proveedor_id · panel.php: estado)
    $__kpiPedidosUrl = 'router.php?view=proveedores_pedidos&fecha_desde=' . urlencode($dateFrom) . '&fecha_hasta=' . urlencode($dateTo) . ($fProvId > 0 ? '&proveedor_id=' . $fProvId : '');
    ?>
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-3">
        <a hx-get="<?php echo s($__kpiPedidosUrl); ?>" hx-target="#main-content" hx-push-url="true" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?> block">
            <p class="label-mono text-[10px] text-secondary"><i data-lucide="euro" class="w-3 h-3 inline-block align-[-2px] mr-1"></i>Gasto período</p>
            <p class="text-xl font-display font-bold text-primary"><?php echo number_format($kpiGasto,0,',','.'); ?> €</p>
        </a>
        <a hx-get="<?php echo s($__kpiPedidosUrl); ?>" hx-target="#main-content" hx-push-url="true" class="block bg-surface rounded-lg border border-secondary/10 p-4 hover:border-tertiary/30 transition-colors cursor-pointer">
            <p class="label-mono text-[10px] text-secondary"><i data-lucide="clipboard-list" class="w-3 h-3 inline-block align-[-2px] mr-1"></i>Pedidos</p>
            <p class="text-2xl font-display font-bold text-primary"><?php echo $kpiPedidos; ?></p>
        </a>
        <a hx-get="router.php?view=proveedores_panel&estado=activo" hx-target="#main-content" hx-push-url="true" class="block bg-surface rounded-lg border border-secondary/10 p-4 hover:border-tertiary/30 transition-colors cursor-pointer">
            <p class="label-mono text-[10px] text-secondary"><i data-lucide="building-2" class="w-3 h-3 inline-block align-[-2px] mr-1"></i>Proveedores activos</p>
            <p class="text-2xl font-display font-bold text-primary"><?php echo $kpiProvActivos; ?></p>
            <p class="label-mono text-[9px] text-secondary/70"><?php echo $totalProveedores; ?> en total</p>
        </a>
        <div class="bg-surface rounded-lg border border-secondary/10 p-4">
            <p class="label-mono text-[10px] text-secondary"><i data-lucide="triangle-alert" class="w-3 h-3 inline-block align-[-2px] mr-1"></i>Incidencias abiertas</p>
            <p class="text-2xl font-display font-bold <?php echo $kpiIncAbiertas > 0 ? 'text-red-700' : 'text-secondary'; ?>"><?php echo $kpiIncAbiertas; ?></p>
        </div>
        <a hx-get="router.php?view=proveedores_productos" hx-target="#main-content" hx-push-url="true" class="block bg-surface rounded-lg border border-secondary/10 p-4 hover:border-tertiary/30 transition-colors cursor-pointer">
            <p class="label-mono text-[10px] text-secondary"><i data-lucide="package" class="w-3 h-3 inline-block align-[-2px] mr-1"></i>Productos pedidos</p>
            <p class="text-2xl font-display font-bold text-primary"><?php echo $kpiProductos; ?></p>
        </a>
    </div>

    <!-- Evolución de gasto (gráfico de barras vanilla JS/Canvas) -->
    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3">
        <h3 class="font-display font-bold text-primary uppercase">Evolución del gasto</h3>
        <?php if (empty($evolucionGasto)): ?>
            <p class="label-mono text-[10px] text-secondary">Sin datos de pedidos para el período seleccionado.</p>
        <?php else: ?>
            <div style="position:relative;height:180px;">
                <canvas id="prov-gasto-canvas" style="width:100%;height:180px;display:block;"></canvas>
            </div>
            <div id="prov-gasto-leyenda" class="flex flex-wrap gap-3 justify-center"></div>
            <script data-fragment-script="proveedores-analisis-1">
            (function(){
                var datos = <?php echo json_encode(array_values($evolucionGasto)); ?>;
                var canvas = document.getElementById('prov-gasto-canvas');
                if (!canvas || !datos.length) return;
                canvas.width  = canvas.offsetWidth || 600;
                canvas.height = 180;
                var ctx = canvas.getContext('2d');
                var pad = {t:15,r:10,b:40,l:60};
                var W   = canvas.width - pad.l - pad.r;
                var H   = canvas.height - pad.t - pad.b;
                var maxG = Math.max.apply(null, datos.map(function(d){ return parseFloat(d.gasto)||0; })) || 1;
                var barW = Math.max(4, (W / datos.length) - 4);
                ctx.clearRect(0,0,canvas.width,canvas.height);
                // Grid lines
                ctx.strokeStyle = 'rgba(120,120,120,0.12)';
                ctx.lineWidth   = 1;
                for (var g=0;g<=4;g++){
                    var gy = pad.t + H - (g/4)*H;
                    ctx.beginPath(); ctx.moveTo(pad.l, gy); ctx.lineTo(pad.l+W, gy); ctx.stroke();
                    ctx.fillStyle = 'rgba(120,120,120,0.6)';
                    ctx.font = '10px monospace';
                    ctx.textAlign = 'right';
                    ctx.fillText(Math.round(maxG*g/4).toLocaleString('es-ES')+'€', pad.l-6, gy+4);
                }
                // Bars
                datos.forEach(function(d, i){
                    var x  = pad.l + i*(W/datos.length) + (W/datos.length - barW)/2;
                    var h  = ((parseFloat(d.gasto)||0)/maxG)*H;
                    var y  = pad.t + H - h;
                    ctx.fillStyle = '#6366f1';
                    ctx.beginPath();
                    ctx.roundRect ? ctx.roundRect(x,y,barW,h,2) : ctx.rect(x,y,barW,h);
                    ctx.fill();
                    // Label
                    ctx.fillStyle = 'rgba(120,120,120,0.8)';
                    ctx.font = '9px monospace';
                    ctx.textAlign = 'center';
                    var lbl = (d.periodo||'').replace(/^\d{4}-/,'');
                    ctx.fillText(lbl, x + barW/2, pad.t+H+14);
                });
            })();
            </script>
        <?php endif; ?>
    </section>

    <!-- Top 10 proveedores por gasto -->
    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3">
        <h3 class="font-display font-bold text-primary uppercase">Top 10 Proveedores por Gasto</h3>
        <?php if (empty($topProveedores)): ?>
            <p class="label-mono text-[10px] text-secondary">Sin datos de pedidos para el período.</p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="border-b border-secondary/10 bg-neutral/30">
                        <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary font-normal">#</th>
                        <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary font-normal">Proveedor</th>
                        <th class="px-3 py-2 text-center label-mono text-[9px] text-secondary font-normal">Pedidos</th>
                        <th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">Gasto total</th>
                        <th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">% del total</th>
                        <th class="px-3 py-2 text-center label-mono text-[9px] text-secondary font-normal">Incid.</th>
                        <th class="px-3 py-2 label-mono text-[9px] text-secondary font-normal"></th>
                    </tr></thead>
                    <tbody class="divide-y divide-secondary/5">
                        <?php foreach ($topProveedores as $i => $tp): ?>
                        <?php $pct = $totalGastoTop > 0 ? round($tp['gasto']/$totalGastoTop*100,1) : 0; ?>
                        <tr class="hover:bg-neutral/20">
                            <td class="px-3 py-2 label-mono text-[9px] text-secondary"><?php echo $i+1; ?></td>
                            <td class="px-3 py-2 font-medium text-primary"><?php echo s((string)$tp['nombre']); ?></td>
                            <td class="px-3 py-2 text-center text-secondary"><?php echo (int)$tp['num_pedidos']; ?></td>
                            <td class="px-3 py-2 text-right font-mono text-primary font-semibold"><?php echo number_format((float)$tp['gasto'],2,',','.'); ?> €</td>
                            <td class="px-3 py-2 text-right">
                                <div class="flex items-center gap-2 justify-end">
                                    <div class="h-1.5 w-16 rounded-full bg-neutral overflow-hidden shrink-0">
                                        <div class="h-full bg-tertiary rounded-full" style="width:<?php echo $pct; ?>%"></div>
                                    </div>
                                    <span class="label-mono text-[9px] text-secondary w-8 text-right"><?php echo $pct; ?>%</span>
                                </div>
                            </td>
                            <td class="px-3 py-2 text-center label-mono text-[9px] <?php echo (int)$tp['inc_abiertas'] > 0 ? 'text-red-600 font-bold' : 'text-secondary'; ?>"><?php echo (int)$tp['inc_abiertas']; ?></td>
                            <td class="px-3 py-2 text-right">
                                <a hx-get="router.php?view=proveedores_perfil&id=<?php echo (int)$tp['id']; ?>" hx-target="#main-content" class="label-mono text-[9px] text-tertiary underline cursor-pointer" hx-push-url="true">Ver perfil</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <!-- Comparativa de precios por producto -->
    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3">
        <h3 class="font-display font-bold text-primary uppercase inline-flex items-center gap-1"><i data-lucide="git-compare" class="w-3.5 h-3.5"></i>Comparar precios de un producto entre proveedores</h3>
        <div class="flex gap-3 flex-wrap items-end">
            <select id="prov-cmp-prod" class="flex-1 min-w-[200px] bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                <option value="">Selecciona un producto...</option>
                <?php
                // Solo productos con al menos un proveedor enlazado (si no, no hay nada que comparar)
                try {
                    $st = $pdo->query('SELECT p.id, p.nombre, COUNT(pp.id) AS n_prov FROM prov_productos p JOIN prov_proveedor_producto pp ON pp.producto_id = p.id WHERE p.activo = 1 GROUP BY p.id, p.nombre ORDER BY p.nombre');
                    while ($p = $st->fetch(PDO::FETCH_ASSOC)):
                ?>
                    <option value="<?php echo (int)$p['id']; ?>"><?php echo s((string)$p['nombre']); ?> (<?php echo (int)$p['n_prov']; ?> proveedor<?php echo (int)$p['n_prov'] === 1 ? '' : 'es'; ?>)</option>
                <?php endwhile; } catch (Throwable $e) {} ?>
            </select>
            <button onclick="provCompararPrecios()" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Comparar</button>
        </div>
        <div id="prov-cmp-result" class="mt-2"></div>
    </section>

    <!-- Evolución histórica de precios (Canvas vanilla JS) -->
    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3">
        <h3 class="font-display font-bold text-primary uppercase">Evolución histórica de precios por producto</h3>
        <p class="label-mono text-[10px] text-secondary">Selecciona un producto para ver la evolución del precio por proveedor.</p>
        <div class="flex gap-3 flex-wrap items-end">
            <select id="prov-evol-prod" class="flex-1 min-w-[200px] bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                <option value="">Selecciona un producto...</option>
                <?php
                // Solo productos con historial de precios registrado
                try {
                    $st2 = $pdo->query('SELECT p.id, p.nombre, COUNT(h.id) AS n_reg FROM prov_productos p JOIN prov_proveedor_producto pp ON pp.producto_id = p.id JOIN prov_historial_precios h ON h.proveedor_producto_id = pp.id WHERE p.activo = 1 GROUP BY p.id, p.nombre ORDER BY p.nombre');
                    while ($p2 = $st2->fetch(PDO::FETCH_ASSOC)):
                ?>
                    <option value="<?php echo (int)$p2['id']; ?>"><?php echo s((string)$p2['nombre']); ?></option>
                <?php endwhile; } catch (Throwable $e) {} ?>
            </select>
            <button onclick="provLoadEvolucion()" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Ver evolución</button>
        </div>
        <div id="prov-evol-result" class="mt-2">
            <p id="prov-evol-msg" class="label-mono text-[10px] text-secondary"></p>
            <canvas id="prov-evol-canvas" class="hidden" style="width:100%;max-height:300px;display:block;"></canvas>
            <div id="prov-evol-legend" class="flex flex-wrap gap-3 mt-2"></div>
        </div>
    </section>

    <!-- Análisis de calidad por proveedor -->
    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3">
        <h3 class="font-display font-bold text-primary uppercase inline-flex items-center gap-1"><i data-lucide="star" class="w-3.5 h-3.5"></i>Análisis de calidad por proveedor</h3>
        <?php if (empty($calidadRows)): ?>
            <p class="label-mono text-[10px] text-secondary">Sin evaluaciones en el período seleccionado.</p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="border-b border-secondary/10 bg-neutral/30">
                        <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary font-normal">Proveedor</th>
                        <th class="px-3 py-2 text-center label-mono text-[9px] text-secondary font-normal">Evaluaciones</th>
                        <th class="px-3 py-2 text-center label-mono text-[9px] text-secondary font-normal">Incidencias</th>
                        <th class="px-3 py-2 text-center label-mono text-[9px] text-secondary font-normal">Resueltas</th>
                        <th class="px-3 py-2 text-center label-mono text-[9px] text-secondary font-normal">% Resolución</th>
                        <th class="px-3 py-2 label-mono text-[9px] text-secondary font-normal"></th>
                    </tr></thead>
                    <tbody class="divide-y divide-secondary/5">
                        <?php foreach ($calidadRows as $cr): ?>
                        <?php
                        $pctRes = $cr['inc_periodo'] > 0 ? round($cr['inc_resueltas']/$cr['inc_periodo']*100) : 100;
                        ?>
                        <tr class="hover:bg-neutral/20">
                            <td class="px-3 py-2 font-medium text-primary"><?php echo s((string)$cr['nombre']); ?></td>
                            <td class="px-3 py-2 text-center text-secondary"><?php echo (int)$cr['num_evals']; ?></td>
                            <td class="px-3 py-2 text-center text-secondary"><?php echo (int)$cr['inc_periodo']; ?></td>
                            <td class="px-3 py-2 text-center text-secondary"><?php echo (int)$cr['inc_resueltas']; ?></td>
                            <td class="px-3 py-2 text-center">
                                <span class="label-mono text-[9px] <?php echo $pctRes >= 80 ? 'text-emerald-700' : ($pctRes >= 50 ? 'text-amber-700' : 'text-red-700'); ?>"><?php echo $pctRes; ?>%</span>
                            </td>
                            <td class="px-3 py-2 text-right">
                                <a hx-get="router.php?view=proveedores_perfil&id=<?php echo (int)$cr['id']; ?>" hx-target="#main-content" class="label-mono text-[9px] text-tertiary underline cursor-pointer" hx-push-url="true">Ver perfil</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <!-- Alertas inteligentes -->
    <?php if (!empty($alertasInc) || !empty($alertasSinPedidos) || !empty($alertasSubidaPrecio)): ?>
    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <h3 class="font-display font-bold text-primary uppercase inline-flex items-center gap-1"><i data-lucide="bell" class="w-3.5 h-3.5"></i>Alertas del sistema</h3>

        <?php if (!empty($alertasInc)): ?>
        <div class="space-y-2">
            <h4 class="label-mono text-[10px] text-red-700 font-bold uppercase inline-flex items-center gap-1"><i data-lucide="triangle-alert" class="w-3.5 h-3.5"></i>Proveedores con incidencias abiertas</h4>
            <div class="flex flex-wrap gap-2">
                <?php foreach ($alertasInc as $al): ?>
                <div class="flex items-center gap-2 px-3 py-1.5 rounded-md border border-red-500/20 bg-red-500/5">
                    <span class="label-mono text-[10px] text-red-700"><?php echo s((string)$al['nombre']); ?> — <?php echo (int)$al['dias']; ?> incid.</span>
                    <a hx-get="router.php?view=proveedores_perfil&id=<?php echo (int)$al['id']; ?>&tab=evaluacion" hx-target="#main-content" class="label-mono text-[9px] text-tertiary underline cursor-pointer" hx-push-url="true">Ver</a>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if (!empty($alertasSinPedidos)): ?>
        <div class="space-y-2">
            <h4 class="label-mono text-[10px] text-amber-700 font-bold uppercase inline-flex items-center gap-1"><i data-lucide="bell" class="w-3.5 h-3.5"></i>Proveedores activos sin pedidos en 90 días</h4>
            <div class="flex flex-wrap gap-2">
                <?php foreach ($alertasSinPedidos as $al): ?>
                <div class="flex items-center gap-2 px-3 py-1.5 rounded-md border border-amber-500/20 bg-amber-500/5">
                    <span class="label-mono text-[10px] text-amber-700"><?php echo s((string)$al['nombre']); ?><?php if ($al['ult']??''): ?> — último: <?php echo s((string)$al['ult']); ?><?php endif; ?></span>
                    <a hx-get="router.php?view=proveedores_perfil&id=<?php echo (int)$al['id']; ?>" hx-target="#main-content" class="label-mono text-[9px] text-tertiary underline cursor-pointer" hx-push-url="true">Ver perfil</a>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if (!empty($alertasSubidaPrecio)): ?>
        <div class="space-y-2">
            <h4 class="label-mono text-[10px] text-amber-700 font-bold uppercase inline-flex items-center gap-1"><i data-lucide="triangle-alert" class="w-3.5 h-3.5"></i>Productos con subida de precio > 10% (últimos 30 días)</h4>
            <div class="overflow-x-auto">
                <table class="w-full text-xs">
                    <thead><tr class="border-b border-secondary/10">
                        <th class="px-3 py-1.5 text-left label-mono text-[9px] text-secondary font-normal">Producto</th>
                        <th class="px-3 py-1.5 text-left label-mono text-[9px] text-secondary font-normal">Proveedor</th>
                        <th class="px-3 py-1.5 text-right label-mono text-[9px] text-secondary font-normal">Anterior</th>
                        <th class="px-3 py-1.5 text-right label-mono text-[9px] text-secondary font-normal">Actual</th>
                        <th class="px-3 py-1.5 text-right label-mono text-[9px] text-secondary font-normal">Subida</th>
                        <th class="px-3 py-1.5 label-mono text-[9px] text-secondary font-normal"></th>
                    </tr></thead>
                    <tbody class="divide-y divide-secondary/5">
                    <?php foreach ($alertasSubidaPrecio as $asp): ?>
                        <?php $pctSub = $asp['precio_anterior'] > 0 ? round(($asp['precio_actual']-$asp['precio_anterior'])/$asp['precio_anterior']*100,1) : 0; ?>
                        <tr>
                            <td class="px-3 py-1.5 text-primary"><?php echo s((string)$asp['prod_nombre']); ?></td>
                            <td class="px-3 py-1.5 text-secondary"><?php echo s((string)$asp['prov_nombre']); ?></td>
                            <td class="px-3 py-1.5 text-right text-secondary"><?php echo number_format((float)$asp['precio_anterior'],2,',','.'); ?> €</td>
                            <td class="px-3 py-1.5 text-right text-red-700 font-bold"><?php echo number_format((float)$asp['precio_actual'],2,',','.'); ?> €</td>
                            <td class="px-3 py-1.5 text-right text-red-600">+<?php echo $pctSub; ?>%</td>
                            <td class="px-3 py-1.5">
                                <a hx-get="router.php?view=proveedores_perfil&id=<?php echo (int)$asp['prov_id']; ?>&tab=productos" hx-target="#main-content" class="label-mono text-[9px] text-tertiary underline cursor-pointer" hx-push-url="true">Ver</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>

</div>

<script data-fragment-script="proveedores-analisis-2">
(function() {
    // ── Comparativa de proveedores ────────────────────────────────────────────
    window.provCompararPrecios = function() {
        var prodId = document.getElementById('prov-cmp-prod').value;
        if (!prodId) return;
        var el = document.getElementById('prov-cmp-result');
        el.innerHTML = '<p class="label-mono text-[10px] text-secondary">Cargando...</p>';
        fetch('router.php?view=proveedores_analisis&_cmp_prod=' + prodId, { headers: { 'HX-Request': 'true' } })
            .then(function(r) { return r.text(); })
            .then(function(html) { el.innerHTML = html; })
            .catch(function() { el.innerHTML = '<p class="label-mono text-[10px] text-red-600">Error al cargar.</p>'; });
    };

    // ── Evolución de precios (Canvas vanilla JS) ──────────────────────────────
    var COLORS = ['#6366f1','#10b981','#f59e0b','#ef4444','#8b5cf6','#0ea5e9','#ec4899','#14b8a6'];

    window.provLoadEvolucion = function() {
        var prodId = document.getElementById('prov-evol-prod').value;
        if (!prodId) return;
        var msg    = document.getElementById('prov-evol-msg');
        var canvas = document.getElementById('prov-evol-canvas');
        var legend = document.getElementById('prov-evol-legend');
        msg.textContent = 'Cargando...';
        canvas.classList.add('hidden');
        legend.innerHTML = '';

        fetch('router.php?view=proveedores_analisis&_hist_evol=' + prodId, { headers: { 'HX-Request': 'true' } })
            .then(function(r) { return r.json(); })
            .then(function(series) { provDrawEvolChart(series, canvas, msg, legend); })
            .catch(function() { msg.textContent = 'Error al cargar los datos.'; });
    };

    function provDrawEvolChart(series, canvas, msg, legend) {
        if (!series || !series.length) {
            msg.textContent = 'Sin historial de precios para este producto.';
            canvas.classList.add('hidden');
            return;
        }
        // Recopilar todos los puntos
        var allX = [], allY = [];
        series.forEach(function(s) {
            s.data.forEach(function(pt) { allX.push(pt.x); allY.push(pt.y); });
        });
        allX = allX.filter(function(v,i,a){ return a.indexOf(v)===i; }).sort();
        var minY = Math.min.apply(null, allY) * 0.95;
        var maxY = Math.max.apply(null, allY) * 1.05;
        if (minY === maxY) { minY = minY*0.9; maxY = maxY*1.1; }

        canvas.width  = canvas.offsetWidth || 600;
        canvas.height = 280;
        canvas.classList.remove('hidden');
        msg.textContent = '';
        var ctx = canvas.getContext('2d');
        var pad = {t:15,r:15,b:50,l:65};
        var W   = canvas.width  - pad.l - pad.r;
        var H   = canvas.height - pad.t - pad.b;
        ctx.clearRect(0,0,canvas.width,canvas.height);

        // Grid
        var steps = 5;
        ctx.strokeStyle = 'rgba(120,120,120,0.12)';
        ctx.lineWidth = 1;
        for (var g=0;g<=steps;g++) {
            var gy  = pad.t + H - (g/steps)*H;
            var gv  = minY + (maxY-minY)*(g/steps);
            ctx.beginPath(); ctx.moveTo(pad.l,gy); ctx.lineTo(pad.l+W,gy); ctx.stroke();
            ctx.fillStyle = 'rgba(100,100,100,0.7)';
            ctx.font = '10px monospace';
            ctx.textAlign = 'right';
            ctx.fillText(gv.toFixed(2).replace('.',',')+'€', pad.l-6, gy+4);
        }

        // X axis labels
        var step = Math.max(1, Math.ceil(allX.length/8));
        ctx.fillStyle = 'rgba(100,100,100,0.7)';
        ctx.font = '9px monospace';
        ctx.textAlign = 'center';
        allX.forEach(function(x, xi) {
            if (xi % step === 0) {
                var px = pad.l + (xi/(allX.length-1||1))*W;
                var lbl = x.replace(/^\d{4}-/,'');
                ctx.fillText(lbl, px, pad.t+H+18);
            }
        });

        // Lines
        series.forEach(function(s, si) {
            var col = COLORS[si % COLORS.length];
            ctx.strokeStyle = col;
            ctx.lineWidth = 2;
            ctx.beginPath();
            var first = true;
            s.data.forEach(function(pt) {
                var xi = allX.indexOf(pt.x);
                var px = pad.l + (xi/(allX.length-1||1))*W;
                var py = pad.t + H - ((pt.y - minY)/(maxY - minY))*H;
                first ? ctx.moveTo(px,py) : ctx.lineTo(px,py);
                first = false;
            });
            ctx.stroke();
            // Points
            ctx.fillStyle = col;
            s.data.forEach(function(pt) {
                var xi = allX.indexOf(pt.x);
                var px = pad.l + (xi/(allX.length-1||1))*W;
                var py = pad.t + H - ((pt.y - minY)/(maxY - minY))*H;
                ctx.beginPath();
                ctx.arc(px, py, 3, 0, Math.PI*2);
                ctx.fill();
            });
            // Legend
            var item = document.createElement('div');
            item.className = 'flex items-center gap-1.5';
            item.innerHTML = '<span style="display:inline-block;width:20px;height:3px;background:'+col+';border-radius:2px;"></span>'
                           + '<span style="font-size:11px;color:rgba(100,100,100,0.9);">' + s.label + '</span>';
            legend.appendChild(item);
        });
    }
})();
</script>

<?php require_once __DIR__ . '/../includes/ui_enter_tab.php'; prov_enter_tab_js(); ?>
