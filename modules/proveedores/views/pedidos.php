<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../includes/pedidos_helper.php';
require_once __DIR__ . '/../includes/ui_toolbar.php';

$flash   = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$baseUrl = 'router.php?view=proveedores_pedidos';

// ── Endpoint JSON: comparativa de precios de un producto entre proveedores ──
if (isset($_GET['_cmp_prod'])) {
    $__pid = (int)$_GET['_cmp_prod'];
    $__cmp = [];
    try {
        $st = $pdo->prepare('SELECT pp.proveedor_id, pv.nombre, pp.precio_compra, pp.moneda, pp.plazo_entrega_dias, pp.favorito, pp.disponibilidad
                             FROM prov_proveedor_producto pp
                             JOIN prov_proveedores pv ON pv.id = pp.proveedor_id
                             WHERE pp.producto_id = ? AND pp.precio_compra IS NOT NULL
                             ORDER BY pp.precio_compra ASC');
        $st->execute([$__pid]);
        $__cmp = $st->fetchAll(PDO::FETCH_ASSOC);

        // Si no hay precios para este id exacto, puede haber un producto
        // duplicado (mismo nombre/código, distinto id) que sí tenga el precio
        // registrado — se busca también por código para no dar un falso
        // "ningún proveedor ofrece este producto" cuando en realidad sí existe.
        if (!$__cmp) {
            $__st2 = $pdo->prepare('SELECT codigo FROM prov_productos WHERE id = ?');
            $__st2->execute([$__pid]);
            $__codigo = trim((string)($__st2->fetchColumn() ?: ''));
            if ($__codigo !== '') {
                $st2 = $pdo->prepare('SELECT pp.proveedor_id, pv.nombre, pp.precio_compra, pp.moneda, pp.plazo_entrega_dias, pp.favorito, pp.disponibilidad
                                     FROM prov_proveedor_producto pp
                                     JOIN prov_proveedores pv ON pv.id = pp.proveedor_id
                                     JOIN prov_productos p2 ON p2.id = pp.producto_id
                                     WHERE p2.codigo = ? AND pp.precio_compra IS NOT NULL
                                     ORDER BY pp.precio_compra ASC');
                $st2->execute([$__codigo]);
                $__cmp = $st2->fetchAll(PDO::FETCH_ASSOC);
            }
        }
    } catch (Throwable $e) {}
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true, 'proveedores' => $__cmp]);
    exit;
}

// ── Filtros (con soporte de filtros guardados) ──────────────────────────────
nx_toolbar_apply_saved($pdo, 'pedidos');

$subview   = trim($_GET['subview'] ?? 'lista');
$page      = max(1, (int)($_GET['page'] ?? 1));
$perPage   = 20;
$offset    = ($page - 1) * $perPage;
$search    = trim($_GET['search'] ?? '');
$fProv     = (int)($_GET['proveedor_id'] ?? 0);
$fEstado   = trim($_GET['estado'] ?? '');
$fFechaD   = trim($_GET['fecha_desde'] ?? '');
$fFechaH   = trim($_GET['fecha_hasta'] ?? '');
$fTotalMin = trim($_GET['total_min'] ?? '');
$fTotalMax = trim($_GET['total_max'] ?? '');
$fFactura  = trim($_GET['factura_estado'] ?? '');
$fOrigen   = trim($_GET['origen'] ?? '');
$fAtraso   = trim($_GET['atrasados'] ?? '');
$fEtiq     = array_filter(array_map('intval', (array)($_GET['etiquetas'] ?? [])));
$sort      = trim($_GET['sort'] ?? '');
$dir       = strtolower(trim($_GET['dir'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';

$estadosPed  = prov_pedido_estados();             // slug => [label, color]
$pedLabels   = array_map(fn($e) => $e[0], $estadosPed);
$pedColors   = array_map(fn($e) => $e[1], $estadosPed);
$invActivo   = prov_inventario_activo($pdo);

$facturaLabels = ['sin_factura' => 'Sin factura', 'factura_pendiente' => 'Pendiente', 'factura_recibida' => 'Recibida', 'conciliada' => 'Conciliada'];
$facturaColors = ['sin_factura' => 'text-secondary bg-neutral', 'factura_pendiente' => 'text-amber-700 bg-amber-500/10', 'factura_recibida' => 'text-blue-700 bg-blue-500/10', 'conciliada' => 'text-emerald-700 bg-emerald-500/10'];
$origenLabels  = ['manual' => 'Manual', 'alerta' => '<i data-lucide="package" class="w-3 h-3 inline-block align-[-2px] mr-1"></i>Alerta de stock', 'ia' => '<i data-lucide="bot" class="w-3 h-3 inline-block align-[-2px] mr-1"></i>Sugerencia IA', 'auto' => '<i data-lucide="package" class="w-3 h-3 inline-block align-[-2px] mr-1"></i>Auto-stock'];

// ── Catálogos para selectores ───────────────────────────────────────────────
$proveedores = [];
try { $proveedores = $pdo->query("SELECT id, nombre FROM prov_proveedores WHERE estado='activo' ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
$etiquetas = [];
try { $etiquetas = $pdo->query('SELECT * FROM prov_etiquetas ORDER BY orden ASC, nombre ASC')->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
$productosCat = [];
try { $productosCat = $pdo->query('SELECT id, nombre, codigo FROM prov_productos WHERE activo=1 ORDER BY nombre')->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}

// ── WHERE ───────────────────────────────────────────────────────────────────
$where  = [];
$params = [];
if ($search !== '')   { $like = "%{$search}%"; $where[] = '(pe.numero_pedido LIKE ? OR pr.nombre LIKE ? OR pe.factura_ref LIKE ?)'; array_push($params, $like, $like, $like); }
if ($fProv > 0)       { $where[] = 'pe.proveedor_id = ?'; $params[] = $fProv; }
if ($fEstado !== '') {
    $lista = array_values(array_intersect(array_map('trim', explode(',', $fEstado)), array_keys($estadosPed)));
    if ($lista) {
        $where[] = 'pe.estado IN (' . implode(',', array_fill(0, count($lista), '?')) . ')';
        foreach ($lista as $le) $params[] = $le;
    }
}
if ($fFechaD !== '')  { $where[] = 'pe.fecha_pedido >= ?'; $params[] = $fFechaD; }
if ($fFechaH !== '')  { $where[] = 'pe.fecha_pedido <= ?'; $params[] = $fFechaH . ' 23:59:59'; }
if ($fTotalMin !== ''){ $where[] = 'pe.total >= ?'; $params[] = (float)$fTotalMin; }
if ($fTotalMax !== ''){ $where[] = 'pe.total <= ?'; $params[] = (float)$fTotalMax; }
if ($fFactura !== '') { $where[] = "COALESCE(pe.factura_estado,'sin_factura') = ?"; $params[] = $fFactura; }
if ($fOrigen !== '')  { $where[] = "COALESCE(pe.origen, CASE WHEN pe.referencia_interna LIKE 'inventario:%' THEN substr(pe.referencia_interna, 12) ELSE 'manual' END) = ?"; $params[] = $fOrigen; }
if ($fAtraso === '1') { $where[] = "pe.estado IN ('enviado','confirmado') AND pe.updated_at < ?"; $params[] = date('Y-m-d H:i:s', strtotime('-15 days')); }
if ($fEtiq) {
    $ph = implode(',', array_fill(0, count($fEtiq), '?'));
    $where[] = "pe.id IN (SELECT pedido_id FROM prov_pedido_etiquetas WHERE etiqueta_id IN ({$ph}))";
    foreach ($fEtiq as $e) $params[] = $e;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// ── KPIs ────────────────────────────────────────────────────────────────────
$kpiMes = $kpiPendientes = $kpiBorradores = $kpiAtrasados = 0; $kpiGastoMes = 0.0;
$mesIni = date('Y-m-01'); $hoy = date('Y-m-d');
try {
    $st = $pdo->prepare('SELECT COUNT(*) FROM prov_pedidos WHERE fecha_pedido >= ?'); $st->execute([$mesIni]); $kpiMes = (int)$st->fetchColumn();
    $kpiPendientes = (int)$pdo->query("SELECT COUNT(*) FROM prov_pedidos WHERE estado IN ('enviado','confirmado','parcial')")->fetchColumn();
    $st = $pdo->prepare("SELECT COALESCE(SUM(total),0) FROM prov_pedidos WHERE fecha_pedido >= ? AND estado NOT IN ('cancelado','borrador')"); $st->execute([$mesIni]); $kpiGastoMes = (float)$st->fetchColumn();
    $kpiBorradores = (int)$pdo->query("SELECT COUNT(*) FROM prov_pedidos WHERE estado='borrador'")->fetchColumn();
    $st = $pdo->prepare("SELECT COUNT(*) FROM prov_pedidos WHERE estado IN ('enviado','confirmado') AND updated_at < ?"); $st->execute([date('Y-m-d H:i:s', strtotime('-15 days'))]); $kpiAtrasados = (int)$st->fetchColumn();
} catch (Throwable $e) {}

// Borradores generados por inventario
$borradoresInv = 0;
try {
    $borradoresInv = (int)$pdo->query("SELECT COUNT(*) FROM prov_pedidos WHERE estado='borrador' AND (origen IN ('alerta','ia','auto') OR referencia_interna LIKE 'inventario:%')")->fetchColumn();
} catch (Throwable $e) {}

// Contadores por estado (chips sincronizados con el filtro del panel)
$estadoCounts = array_fill_keys(array_keys($estadosPed), 0);
$estadoTotal  = 0;
try {
    foreach ($pdo->query('SELECT estado, COUNT(*) AS n FROM prov_pedidos GROUP BY estado')->fetchAll(PDO::FETCH_ASSOC) as $__ec) {
        if (isset($estadoCounts[$__ec['estado']])) $estadoCounts[$__ec['estado']] = (int)$__ec['n'];
        $estadoTotal += (int)$__ec['n'];
    }
} catch (Throwable $e) {}

// ── Lista de pedidos (con ordenación por columna) ───────────────────────────
$sortMap = ['numero' => 'pe.numero_pedido', 'proveedor' => 'pr.nombre', 'estado' => 'pe.estado',
            'fecha' => 'pe.fecha_pedido', 'entrega' => 'pe.fecha_entrega_prevista',
            'factura' => "COALESCE(pe.factura_estado,'sin_factura')", 'total' => 'pe.total'];
$orderSql = isset($sortMap[$sort]) ? $sortMap[$sort] . ' ' . $dir : 'pe.created_at DESC';

$total = 0;
try { $st = $pdo->prepare("SELECT COUNT(*) FROM prov_pedidos pe JOIN prov_proveedores pr ON pr.id=pe.proveedor_id {$whereSql}"); $st->execute($params); $total = (int)$st->fetchColumn(); } catch (Throwable $e) {}
$pages = max(1, (int)ceil($total / $perPage));

$pedidos = [];
try {
    $st = $pdo->prepare("SELECT pe.*, pr.nombre prov_nombre,
                (SELECT COALESCE(SUM(cantidad),0)          FROM prov_pedido_lineas WHERE pedido_id = pe.id) AS qty_total,
                (SELECT COALESCE(SUM(cantidad_recibida),0) FROM prov_pedido_lineas WHERE pedido_id = pe.id) AS qty_recibida
         FROM prov_pedidos pe JOIN prov_proveedores pr ON pr.id=pe.proveedor_id {$whereSql} ORDER BY {$orderSql} LIMIT {$perPage} OFFSET {$offset}");
    $st->execute($params);
    $pedidos = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Etiquetas de los pedidos de la página
$pedidoEtq = [];
if ($pedidos) {
    try {
        $ids = implode(',', array_map(fn($p) => (int)$p['id'], $pedidos));
        foreach ($pdo->query("SELECT pedido_id, etiqueta_id FROM prov_pedido_etiquetas WHERE pedido_id IN ({$ids})")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $pedidoEtq[(int)$r['pedido_id']][] = (int)$r['etiqueta_id'];
        }
    } catch (Throwable $e) {}
}

// ── Detalle de pedido ───────────────────────────────────────────────────────
$pedidoDetalle = null;
if ($subview === 'detalle' && (int)($_GET['pedido_id'] ?? 0) > 0) {
    $pid = (int)$_GET['pedido_id'];
    try {
        $st = $pdo->prepare('SELECT pe.*, pr.nombre prov_nombre FROM prov_pedidos pe JOIN prov_proveedores pr ON pr.id=pe.proveedor_id WHERE pe.id=?'); $st->execute([$pid]); $pedidoDetalle = $st->fetch(PDO::FETCH_ASSOC);
        if ($pedidoDetalle) {
            $st = $pdo->prepare('SELECT pl.*, p.nombre prod_nombre FROM prov_pedido_lineas pl LEFT JOIN prov_productos p ON p.id=pl.producto_id WHERE pl.pedido_id=?'); $st->execute([$pid]); $pedidoDetalle['lineas'] = $st->fetchAll(PDO::FETCH_ASSOC);
            $st = $pdo->prepare('SELECT etiqueta_id FROM prov_pedido_etiquetas WHERE pedido_id=?'); $st->execute([$pid]);
            $pedidoDetalle['etiquetas'] = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
            // Cross-links con inventario (alerta de origen y movimientos generados)
            $pedidoDetalle['alertas_origen'] = [];
            $pedidoDetalle['n_movimientos']  = 0;
            if ($invActivo) {
                try {
                    $st = $pdo->prepare('SELECT a.id, a.tipo, p.nombre prod_nombre FROM inv_alertas a JOIN prov_productos p ON p.id=a.producto_id WHERE a.pedido_borrador_id = ?');
                    $st->execute([$pid]);
                    $pedidoDetalle['alertas_origen'] = $st->fetchAll(PDO::FETCH_ASSOC);
                    $st = $pdo->prepare('SELECT COUNT(*) FROM inv_movimientos WHERE pedido_id = ?');
                    $st->execute([$pid]);
                    $pedidoDetalle['n_movimientos'] = (int)$st->fetchColumn();
                } catch (Throwable $e) {}
            }
        }
    } catch (Throwable $e) {}
}

// Params actuales (para chips de estado y paginación que conservan filtros)
$qsActual = $_GET; unset($qsActual['view'], $qsActual['page'], $qsActual['subview'], $qsActual['pedido_id']);
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Pedidos a Proveedores';
    $moduleHeroDescription = 'Gestión operativa de Pedidos a Proveedores.';
    $moduleHeroActionsHtml = '';
    $__heroPartial = __DIR__ . '/../../../views/partials/module_hero.php';
    if (is_file($__heroPartial)) { include $__heroPartial; }
    else { echo '<div class="flex flex-wrap items-start justify-between gap-3 mb-4"><div><h1 class="text-xl font-bold text-slate-900">' . htmlspecialchars((string)$moduleHeroTitle, ENT_QUOTES, 'UTF-8') . '</h1>' . (!empty($moduleHeroDescription) ? '<p class="text-sm text-slate-500 mt-0.5">' . htmlspecialchars((string)$moduleHeroDescription, ENT_QUOTES, 'UTF-8') . '</p>' : '') . '</div><div class="flex flex-wrap items-center gap-2">' . ($moduleHeroActionsHtml ?? '') . '</div></div>'; }
?>
<div data-module-root="proveedores" class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <a hx-get="router.php?view=proveedores_panel" hx-target="#main-content" hx-push-url="true" class="px-3 py-1.5 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary cursor-pointer inline-flex items-center gap-1"><i data-lucide="arrow-left" class="w-3.5 h-3.5"></i>Proveedores</a>
    </div>

    <?php if ($flash && ($flash['ok'] ?? false)): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-emerald-700"><?php echo s((string)($flash['message'] ?? 'OK')); ?></div>
    <?php elseif ($flash && ($flash['error'] ?? '') !== ''): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-red-700"><?php echo s((string)($flash['error'] ?? 'Error')); ?></div>
    <?php endif; ?>

    <!-- KPIs (clicables → lista filtrada) -->
    <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
        <a hx-get="<?php echo s(nx_qs('proveedores_pedidos', ['fecha_desde' => $mesIni, 'fecha_hasta' => $hoy])); ?>" hx-target="#main-content" hx-push-url="true"
           class="bg-surface rounded-lg border border-secondary/10 p-4 cursor-pointer hover:border-tertiary/40 transition-colors block">
            <p class="label-mono text-[10px] text-secondary">Pedidos este mes</p>
            <p class="text-2xl font-display font-bold text-primary"><?php echo $kpiMes; ?></p>
        </a>
        <a hx-get="<?php echo s(nx_qs('proveedores_pedidos', ['estado' => 'enviado,confirmado,parcial'])); ?>" hx-target="#main-content" hx-push-url="true"
           class="bg-surface rounded-lg border border-secondary/10 p-4 cursor-pointer hover:border-tertiary/40 transition-colors block">
            <p class="label-mono text-[10px] text-secondary">Pendientes recibir</p>
            <p class="text-2xl font-display font-bold text-amber-700"><?php echo $kpiPendientes; ?></p>
        </a>
        <a hx-get="<?php echo s(nx_qs('proveedores_pedidos', ['fecha_desde' => $mesIni, 'fecha_hasta' => $hoy])); ?>" hx-target="#main-content" hx-push-url="true"
           class="bg-surface rounded-lg border border-secondary/10 p-4 cursor-pointer hover:border-tertiary/40 transition-colors block">
            <p class="label-mono text-[10px] text-secondary">Gasto este mes</p>
            <p class="text-lg font-display font-bold text-primary"><?php echo number_format($kpiGastoMes, 0, ',', '.'); ?> €</p>
        </a>
        <a hx-get="<?php echo s(nx_qs('proveedores_pedidos', ['estado' => 'borrador'])); ?>" hx-target="#main-content" hx-push-url="true"
           class="bg-surface rounded-lg border border-secondary/10 p-4 cursor-pointer hover:border-tertiary/40 transition-colors block">
            <p class="label-mono text-[10px] text-secondary">Borradores</p>
            <p class="text-2xl font-display font-bold text-secondary"><?php echo $kpiBorradores; ?></p>
        </a>
        <a hx-get="<?php echo s(nx_qs('proveedores_pedidos', ['atrasados' => '1'])); ?>" hx-target="#main-content" hx-push-url="true"
           class="bg-surface rounded-lg border border-secondary/10 p-4 cursor-pointer hover:border-tertiary/40 transition-colors block">
            <p class="label-mono text-[10px] text-secondary">Atrasados (+15 días)</p>
            <p class="text-2xl font-display font-bold <?php echo $kpiAtrasados > 0 ? 'text-red-700' : 'text-secondary'; ?>"><?php echo $kpiAtrasados; ?></p>
        </a>
    </div>

    <!-- ── Barra unificada: búsqueda + Filtros ▾ + Exportar ▾ + acción primaria ── -->
    <?php
    $estadoOpts = [];
    foreach ($estadosPed as $slug => [$lbl, ]) {
        $estadoOpts[] = ['value' => $slug, 'label' => $lbl, 'count' => $estadoCounts[$slug]];
    }
    $estadoOpts[] = ['value' => 'enviado,confirmado,parcial', 'label' => 'Pendientes de recibir', 'count' => $kpiPendientes];

    nx_toolbar([
        'id'     => 'prov-ped',
        'view'   => 'proveedores_pedidos',
        'vista'  => 'pedidos',
        'search' => ['name' => 'search', 'value' => $search, 'placeholder' => 'Buscar por nº de pedido, proveedor o ref. de factura...'],
        'fields' => [
            ['type' => 'select', 'name' => 'estado', 'label' => 'Estado del pedido', 'value' => $fEstado,
             'options' => $estadoOpts, 'all_label' => 'Todos los estados'],
            ['type' => 'select', 'name' => 'proveedor_id', 'label' => 'Proveedor', 'value' => $fProv > 0 ? (string)$fProv : '',
             'options' => array_map(fn($p) => ['value' => (string)$p['id'], 'label' => $p['nombre']], $proveedores), 'all_label' => 'Todos los proveedores'],
            ['type' => 'daterange', 'label' => 'Fecha de pedido',
             'from' => ['name' => 'fecha_desde', 'value' => $fFechaD], 'to' => ['name' => 'fecha_hasta', 'value' => $fFechaH]],
            ['type' => 'numrange', 'label' => 'Total (€)',
             'from' => ['name' => 'total_min', 'value' => $fTotalMin], 'to' => ['name' => 'total_max', 'value' => $fTotalMax]],
            ['type' => 'select', 'name' => 'factura_estado', 'label' => 'Estado de factura', 'value' => $fFactura,
             'options' => $facturaLabels, 'all_label' => 'Todas'],
            ['type' => 'select', 'name' => 'origen', 'label' => 'Origen', 'value' => $fOrigen,
             'options' => ['manual' => 'Manual', 'alerta' => 'Alerta de stock', 'ia' => 'Sugerencia IA', 'auto' => 'Auto-stock'], 'all_label' => 'Todos'],
            ['type' => 'select', 'name' => 'atrasados', 'label' => 'Retraso', 'value' => $fAtraso,
             'options' => ['1' => 'Más de 15 días sin recibir'], 'all_label' => 'Sin filtro de retraso'],
            ['type' => 'multiselect', 'name' => 'etiquetas', 'label' => 'Etiquetas', 'values' => $fEtiq,
             'options' => array_map(fn($e) => ['value' => (string)$e['id'], 'label' => $e['nombre'], 'color_class' => $e['color_class']], $etiquetas),
             'create' => ['action' => 'etiqueta_save', 'label' => '+ Nueva etiqueta', 'extra' => ['op' => 'save']]],
        ],
        'export'  => ['action' => 'export_pedidos', 'formats' => ['csv', 'excel', 'pdf'], 'periods' => true],
        'primary' => ['label' => '+ Nuevo pedido', 'onclick' => "document.getElementById('prov-nuevo-pedido').classList.toggle('hidden');"],
    ]);
    ?>

    <!-- Pipeline de estados: atajos sincronizados con el filtro del panel -->
    <div class="flex flex-wrap gap-1.5 items-center">
        <a hx-get="<?php echo s(nx_qs('proveedores_pedidos', array_merge($qsActual, ['estado' => '']))); ?>" hx-target="#main-content" hx-push-url="true"
           class="px-3 py-1.5 rounded-md label-mono text-[10px] border cursor-pointer <?php echo $fEstado === '' ? 'bg-tertiary text-white border-tertiary' : 'border-secondary/20 text-secondary hover:bg-neutral/40'; ?>">
            Todos <span class="opacity-70">(<?php echo $estadoTotal; ?>)</span>
        </a>
        <?php foreach ($estadosPed as $__es => [$__lbl, ]): ?>
        <a hx-get="<?php echo s(nx_qs('proveedores_pedidos', array_merge($qsActual, ['estado' => $__es]))); ?>" hx-target="#main-content" hx-push-url="true"
           class="px-3 py-1.5 rounded-md label-mono text-[10px] border cursor-pointer <?php echo $fEstado === $__es ? 'bg-tertiary text-white border-tertiary' : 'border-secondary/20 text-secondary hover:bg-neutral/40'; ?>">
            <?php echo $__lbl; ?> <span class="opacity-70">(<?php echo $estadoCounts[$__es]; ?>)</span>
        </a>
        <?php endforeach; ?>
        <span class="label-mono text-[8px] text-secondary/60 ml-1" title="Los estados del ciclo de vida del pedido son fijos del flujo de compra y no son editables.">ciclo fijo</span>
    </div>

    <?php if ($borradoresInv > 0): ?>
    <div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3 flex items-center justify-between flex-wrap gap-2">
        <p class="label-mono text-[10px] text-amber-800">
            <i data-lucide="package" class="w-3 h-3 inline-block align-[-2px] mr-1"></i>El módulo de <strong>Inventario</strong> ha generado <strong><?php echo $borradoresInv; ?></strong> borrador(es) de reposición según el stock. Revísalos y márcalos como enviados.
        </p>
        <a hx-get="<?php echo s(nx_qs('proveedores_pedidos', ['estado' => 'borrador'])); ?>" hx-target="#main-content" hx-push-url="true"
           class="px-3 py-1.5 rounded-md bg-amber-600 text-white label-mono text-[10px] cursor-pointer inline-flex items-center gap-1">Ver borradores <i data-lucide="chevron-right" class="w-3.5 h-3.5"></i></a>
    </div>
    <?php endif; ?>

    <!-- ── Modal nuevo pedido (con comparativa de precios entre proveedores) ── -->
    <div id="prov-nuevo-pedido" class="hidden fixed inset-0 z-50" role="dialog" aria-modal="true" aria-labelledby="prov-nuevo-pedido-title" data-prov-modal>
      <div class="absolute inset-0 bg-black/40 backdrop-blur-[2px]" onclick="document.getElementById('prov-nuevo-pedido').classList.add('hidden')"></div>
      <div class="absolute inset-0 overflow-y-auto p-4 md:p-8">
        <section class="relative bg-surface rounded-xl border border-secondary/20 shadow-2xl w-full max-w-4xl mx-auto mt-[3vh] p-6 space-y-4">
        <div class="flex items-center justify-between">
            <h3 id="prov-nuevo-pedido-title" class="font-display font-bold text-primary uppercase inline-flex items-center gap-2"><i data-lucide="receipt" class="w-4 h-4"></i> Nuevo pedido</h3>
            <button type="button" onclick="document.getElementById('prov-nuevo-pedido').classList.add('hidden')"
                    class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>" title="Cerrar">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>
        <form hx-post="<?php echo $baseUrl . '&action=create_pedido'; ?>" hx-target="#main-content">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Proveedor *</label>
                    <select name="proveedor_id" id="prov-ped-proveedor" required class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?>">
                        <option value="">Seleccionar proveedor...</option>
                        <?php foreach ($proveedores as $pr): ?>
                            <option value="<?php echo (int)$pr['id']; ?>" <?php if ($fProv === (int)$pr['id']) echo 'selected'; ?>><?php echo s((string)$pr['nombre']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Estado inicial</label>
                    <select name="estado" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?>">
                        <option value="borrador">Guardar como borrador</option>
                        <option value="enviado">Marcar como enviado</option>
                    </select>
                </div>
                <div>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Fecha del pedido</label>
                    <input type="text" name="fecha_pedido" value="<?php echo date('Y-m-d'); ?>" data-core-datepicker data-core-datepicker-placeholder="Fecha pedido" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                </div>
                <div>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Fecha entrega prevista</label>
                    <input type="text" name="fecha_entrega_prevista" data-core-datepicker data-core-datepicker-placeholder="Entrega prevista" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                </div>
                <div>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Moneda</label>
                    <select name="moneda" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?>">
                        <option value="EUR">EUR</option><option value="USD">USD</option><option value="GBP">GBP</option>
                    </select>
                </div>
                <?php if (!empty($etiquetas)): ?>
                <div>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Etiquetas del pedido</label>
                    <div class="flex flex-wrap gap-1.5">
                        <?php foreach ($etiquetas as $etq): ?>
                        <label class="inline-flex items-center gap-1 px-2 py-1 rounded-md border border-secondary/20 cursor-pointer hover:bg-neutral/30">
                            <input type="checkbox" name="etiquetas[]" value="<?php echo (int)$etq['id']; ?>" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-3 h-3">
                            <span class="inline-block px-1.5 py-0.5 rounded-full label-mono text-[9px] <?php echo s((string)$etq['color_class']); ?>"><?php echo s((string)$etq['nombre']); ?></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <!-- Líneas de pedido -->
            <div class="mt-4 space-y-2" id="prov-lineas-container"
                 x-data="{
                    lineas: [{producto_id:'', descripcion_libre:'', cantidad:1, precio_unitario:0, descuento:0, comparativa:null, comparando:false}],
                    agregarLinea(){ this.lineas.push({producto_id:'', descripcion_libre:'', cantidad:1, precio_unitario:0, descuento:0, comparativa:null, comparando:false}); this.$nextTick(() => { window.lucide && window.lucide.createIcons(); }); },
                    quitarLinea(idx){ this.lineas.splice(idx,1); },
                    compararPrecios(linea){
                        if (!linea.producto_id) { linea.comparativa = null; linea.comparando = false; return; }
                        linea.comparando = true; linea.comparativa = null;
                        fetch('router.php?view=proveedores_pedidos&_cmp_prod=' + encodeURIComponent(linea.producto_id))
                            .then(r => r.json())
                            .then(d => { linea.comparativa = (d && d.proveedores) || []; linea.comparando = false; this.$nextTick(() => { window.lucide && window.lucide.createIcons(); }); })
                            .catch(() => { linea.comparativa = []; linea.comparando = false; });
                    },
                    elegirComparativa(linea, cp){
                        linea.precio_unitario = parseFloat(cp.precio_compra || 0).toFixed(2);
                        var selProv = document.getElementById('prov-ped-proveedor');
                        if (selProv) selProv.value = cp.proveedor_id;
                    }
                 }">
                <div class="flex items-center justify-between">
                    <h4 class="label-mono text-[10px] text-secondary uppercase">Líneas del pedido</h4>
                    <button type="button" @click="agregarLinea()" class="px-3 py-1 rounded-xs border border-secondary/20 label-mono text-[9px] text-secondary">+ Línea</button>
                </div>
                <p class="label-mono text-[9px] text-secondary/70">Al elegir un producto de catálogo verás la comparativa de precios entre todos los proveedores que lo ofrecen para elegir el más barato o el preferido. Las líneas de catálogo actualizan el stock del inventario al recibir.</p>
                <div id="prov-lineas">
                    <template x-for="(linea, idx) in lineas" :key="idx">
                        <div class="prov-linea space-y-1 mt-2 first:mt-0">
                            <div class="flex items-center gap-2">
                                <select :name="'lineas[' + idx + '][producto_id]'" x-model="linea.producto_id" @change="compararPrecios(linea)"
                                        class="prov-prod-ref bg-neutral px-2 py-1.5 rounded-xs text-xs border border-secondary/20 flex-1">
                                    <option value="">— Producto del catálogo (vincula la línea al inventario) —</option>
                                    <?php
                                    try {
                                        $__nProv = [];
                                        foreach ($pdo->query('SELECT producto_id, COUNT(*) n FROM prov_proveedor_producto WHERE precio_compra IS NOT NULL GROUP BY producto_id')->fetchAll(PDO::FETCH_ASSOC) as $__r) {
                                            $__nProv[(int)$__r['producto_id']] = (int)$__r['n'];
                                        }
                                        $__stProd = $pdo->query('SELECT id, nombre, codigo FROM prov_productos WHERE activo=1 ORDER BY nombre');
                                        while ($__pp = $__stProd->fetch(PDO::FETCH_ASSOC)):
                                            $__n = $__nProv[(int)$__pp['id']] ?? 0;
                                    ?>
                                        <option value="<?php echo (int)$__pp['id']; ?>"><?php echo s((string)$__pp['nombre'] . (($__pp['codigo'] ?? '') !== '' ? ' (' . $__pp['codigo'] . ')' : '') . ($__n > 0 ? ' · ' . $__n . ' proveedor(es)' : ' · sin proveedor con precio')); ?></option>
                                    <?php endwhile; } catch (Throwable $e) {} ?>
                                </select>
                                <button type="button" x-show="lineas.length > 1" @click="quitarLinea(idx)"
                                        class="px-2 py-1.5 rounded-xs border border-red-500/20 text-red-700" title="Quitar línea">
                                    <i data-lucide="x" class="w-3.5 h-3.5"></i>
                                </button>
                            </div>
                            <div class="rounded-md border border-indigo-500/20 bg-indigo-500/5 p-2" x-show="linea.comparando || linea.comparativa !== null" x-cloak>
                                <template x-if="linea.comparando">
                                    <p class="label-mono text-[9px] text-secondary">Consultando comparativa de precios…</p>
                                </template>
                                <template x-if="!linea.comparando && linea.comparativa && linea.comparativa.length === 0">
                                    <p class="label-mono text-[9px] text-secondary">Ningún proveedor del catálogo ofrece este producto con precio registrado.</p>
                                </template>
                                <template x-if="!linea.comparando && linea.comparativa && linea.comparativa.length > 0">
                                    <div>
                                        <p class="label-mono text-[9px] text-indigo-700 font-bold mb-1" x-text="'Comparativa de precios (' + linea.comparativa.length + ' proveedor/es) — pulsa para elegir:'"></p>
                                        <template x-for="(cp, cidx) in linea.comparativa" :key="cidx">
                                            <button type="button" @click="elegirComparativa(linea, cp)"
                                                    class="prov-cmp-opt flex items-center gap-2 w-full text-left px-2 py-1 rounded hover:bg-indigo-500/10">
                                                <span class="label-mono text-[9px]" :class="cidx === 0 ? 'text-emerald-700 font-bold' : 'text-secondary'"
                                                      x-text="parseFloat(cp.precio_compra || 0).toFixed(2) + ' ' + (cp.moneda || 'EUR')"></span>
                                                <span class="text-xs text-primary" x-text="cp.nombre || ''"></span>
                                                <span x-show="cidx === 0" class="label-mono text-[8px] px-1.5 py-0.5 rounded-full text-emerald-700 bg-emerald-500/10">Más barato</span>
                                                <span x-show="String(cp.favorito) === '1'" class="label-mono text-[8px] px-1.5 py-0.5 rounded-full text-amber-700 bg-amber-500/10 inline-flex items-center gap-1">
                                                    <i data-lucide="star" class="w-3 h-3"></i>Preferido
                                                </span>
                                                <span x-show="cp.plazo_entrega_dias" class="label-mono text-[8px] text-secondary ml-auto" x-text="cp.plazo_entrega_dias + ' días'"></span>
                                            </button>
                                        </template>
                                    </div>
                                </template>
                            </div>
                            <div class="grid grid-cols-5 gap-2 items-end">
                                <div class="col-span-2"><input type="text" :name="'lineas[' + idx + '][descripcion_libre]'" x-model="linea.descripcion_libre" placeholder="Descripción libre (si no es de catálogo)" class="w-full bg-neutral px-2 py-1.5 rounded-xs text-xs border border-secondary/20"></div>
                                <input type="number" :name="'lineas[' + idx + '][cantidad]'" x-model="linea.cantidad" min="0" step="0.01" placeholder="Cant." class="bg-neutral px-2 py-1.5 rounded-xs text-xs border border-secondary/20">
                                <input type="number" :name="'lineas[' + idx + '][precio_unitario]'" x-model="linea.precio_unitario" min="0" step="0.01" placeholder="P.U." class="bg-neutral px-2 py-1.5 rounded-xs text-xs border border-secondary/20">
                                <input type="number" :name="'lineas[' + idx + '][descuento]'" x-model="linea.descuento" min="0" max="100" step="0.01" placeholder="Dto%" class="bg-neutral px-2 py-1.5 rounded-xs text-xs border border-secondary/20">
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <div class="mt-3">
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Notas del pedido</label>
                <textarea name="notas" rows="2" class="<?= htmlspecialchars(ui_field_classes('textarea', 'md'), ENT_QUOTES) ?>"></textarea>
            </div>

            <div class="flex justify-end gap-2 mt-3">
                <button type="button" onclick="document.getElementById('prov-nuevo-pedido').classList.add('hidden')" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary">Cancelar</button>
                <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Crear pedido</button>
            </div>
        </form>
        </section>
      </div>
    </div>

    <!-- ── Detalle de pedido ─────────────────────────────────────────────────── -->
    <?php if ($pedidoDetalle): ?>
    <?php $__estPed = (string)$pedidoDetalle['estado']; ?>
    <section class="bg-surface rounded-lg border border-tertiary/30 p-5 space-y-4">
        <div class="flex items-center justify-between flex-wrap gap-2">
            <div>
                <p class="font-mono font-bold text-primary text-lg"><?php echo s((string)$pedidoDetalle['numero_pedido']); ?></p>
                <p class="label-mono text-[10px] text-secondary">
                    <a hx-get="router.php?view=proveedores_perfil&id=<?php echo (int)$pedidoDetalle['proveedor_id']; ?>" hx-target="#main-content" hx-push-url="true"
                       class="text-tertiary underline cursor-pointer"><?php echo s((string)$pedidoDetalle['prov_nombre']); ?></a>
                    · <?php echo s(substr((string)$pedidoDetalle['fecha_pedido'], 0, 10)); ?>
                </p>
                <?php
                $__orig = (string)($pedidoDetalle['origen'] ?? '');
                if ($__orig === '' && str_starts_with((string)($pedidoDetalle['referencia_interna'] ?? ''), 'inventario:')) {
                    $__orig = substr((string)$pedidoDetalle['referencia_interna'], 11);
                }
                ?>
                <?php if ($__orig !== '' && $__orig !== 'manual'): ?>
                <p class="label-mono text-[9px] text-indigo-600 mt-0.5"><?php echo $origenLabels[$__orig] ?? s($__orig); ?> — generado desde el módulo Inventario</p>
                <?php endif; ?>
                <?php if (!empty($pedidoDetalle['alertas_origen'])): ?>
                <p class="label-mono text-[9px] text-indigo-600 mt-0.5">
                    Origen:
                    <?php foreach ($pedidoDetalle['alertas_origen'] as $__ao): ?>
                    <a hx-get="router.php?view=inventario_alertas&alerta_id=<?php echo (int)$__ao['id']; ?>" hx-target="#main-content" hx-push-url="true"
                       class="underline cursor-pointer">alerta #<?php echo (int)$__ao['id']; ?> (<?php echo s((string)$__ao['prod_nombre']); ?>)</a><?php echo $__ao === end($pedidoDetalle['alertas_origen']) ? '' : ' · '; ?>
                    <?php endforeach; ?>
                </p>
                <?php endif; ?>
            </div>
            <div class="flex items-center gap-2 flex-wrap">
                <?php if ($invActivo && (int)$pedidoDetalle['n_movimientos'] > 0): ?>
                <a hx-get="router.php?view=inventario_historial&pedido_id=<?php echo (int)$pedidoDetalle['id']; ?>" hx-target="#main-content" hx-push-url="true"
                   class="px-3 py-1.5 rounded-md border border-emerald-500/30 text-emerald-700 label-mono text-[10px] cursor-pointer inline-flex items-center gap-1"><i data-lucide="package" class="w-3.5 h-3.5"></i><?php echo (int)$pedidoDetalle['n_movimientos']; ?> movimiento(s) de stock</a>
                <?php endif; ?>
                <button onclick="window.open('router.php?view=proveedores_pedidos&action=pdf_pedido&pedido_id=<?php echo (int)$pedidoDetalle['id']; ?>','_blank')"
                        class="px-3 py-1.5 rounded-md border border-indigo-500/30 text-indigo-700 label-mono text-[10px] inline-flex items-center gap-1"><i data-lucide="file-text" class="w-3.5 h-3.5"></i>PDF</button>
                <span class="inline-block px-3 py-1 rounded-full label-mono text-[10px] <?php echo $pedColors[$__estPed] ?? ''; ?>"><?php echo $pedLabels[$__estPed] ?? s($__estPed); ?></span>
                <a hx-get="<?php echo s(nx_qs('proveedores_pedidos', $qsActual)); ?>" hx-target="#main-content" hx-push-url="true"
                   class="px-2 py-1.5 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] cursor-pointer" title="Cerrar detalle"><i data-lucide="x" class="w-3.5 h-3.5"></i></a>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="border-b border-secondary/10 bg-neutral/30">
                    <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary font-normal">Producto</th>
                    <th class="px-3 py-2 text-right label-mono text-[10px] text-secondary font-normal">Cant.</th>
                    <th class="px-3 py-2 text-right label-mono text-[10px] text-secondary font-normal">P.U.</th>
                    <th class="px-3 py-2 text-right label-mono text-[10px] text-secondary font-normal">Dto%</th>
                    <th class="px-3 py-2 text-right label-mono text-[10px] text-secondary font-normal">Subtotal</th>
                    <th class="px-3 py-2 text-right label-mono text-[10px] text-secondary font-normal">Recibido</th>
                    <?php if ($__estPed === 'borrador'): ?><th class="px-3 py-2 text-right label-mono text-[10px] text-secondary font-normal"></th><?php endif; ?>
                </tr></thead>
                <tbody class="divide-y divide-secondary/5">
                    <?php foreach ($pedidoDetalle['lineas'] as $l): ?>
                    <tr>
                        <td class="px-3 py-2 text-primary">
                            <?php if ((int)($l['producto_id'] ?? 0) > 0): ?>
                            <a hx-get="router.php?view=proveedores_productos&search=<?php echo urlencode((string)($l['prod_nombre'] ?? '')); ?>" hx-target="#main-content" hx-push-url="true"
                               class="hover:text-tertiary cursor-pointer underline decoration-dotted"><?php echo s((string)($l['prod_nombre'] ?? '—')); ?></a>
                            <?php else: ?>
                            <?php echo s((string)($l['descripcion_libre'] ?? '—')); ?>
                            <?php endif; ?>
                        </td>
                        <td class="px-3 py-2 text-right text-secondary"><?php echo number_format((float)$l['cantidad'], 2, ',', '.'); ?></td>
                        <td class="px-3 py-2 text-right text-secondary"><?php echo number_format((float)$l['precio_unitario'], 2, ',', '.'); ?></td>
                        <td class="px-3 py-2 text-right text-secondary"><?php echo number_format((float)$l['descuento_porcentaje'], 1, ',', '.'); ?>%</td>
                        <td class="px-3 py-2 text-right font-semibold text-primary"><?php echo number_format((float)$l['subtotal'], 2, ',', '.'); ?></td>
                        <td class="px-3 py-2 text-right text-secondary"><?php echo number_format((float)$l['cantidad_recibida'], 2, ',', '.'); ?></td>
                        <?php if ($__estPed === 'borrador'): ?>
                        <td class="px-3 py-2 text-right">
                            <form hx-post="<?php echo $baseUrl . '&subview=detalle&pedido_id=' . (int)$pedidoDetalle['id'] . '&action=delete_linea_pedido'; ?>" hx-target="#main-content"
                                  hx-confirm="¿Eliminar esta línea del borrador?" class="inline">
                                <input type="hidden" name="linea_id" value="<?php echo (int)$l['id']; ?>">
                                <input type="hidden" name="pedido_id" value="<?php echo (int)$pedidoDetalle['id']; ?>">
                                <button type="submit" class="px-2 py-0.5 rounded-xs border border-red-500/20 text-red-700 label-mono text-[9px]" title="Eliminar línea">
                                    <i data-lucide="x" class="w-3 h-3"></i>
                                </button>
                            </form>
                        </td>
                        <?php endif; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot><tr class="border-t border-secondary/20">
                    <td colspan="4" class="px-3 py-2 text-right label-mono text-[10px] text-secondary font-bold">TOTAL</td>
                    <td class="px-3 py-2 text-right font-bold text-primary"><?php echo number_format((float)$pedidoDetalle['total'], 2, ',', '.'); ?> <?php echo s((string)$pedidoDetalle['moneda']); ?></td>
                    <td<?php if ($__estPed === 'borrador') echo ' colspan="2"'; ?>></td>
                </tr></tfoot>
            </table>
        </div>

        <?php if ($__estPed === 'borrador'): ?>
        <!-- Edición del borrador: añadir línea + cabecera (solo en estado borrador) -->
        <div class="rounded-md border border-dashed border-secondary/20 p-3 space-y-3">
            <h4 class="label-mono text-[10px] text-secondary uppercase inline-flex items-center gap-1"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Añadir línea al borrador</h4>
            <form hx-post="<?php echo $baseUrl . '&subview=detalle&pedido_id=' . (int)$pedidoDetalle['id'] . '&action=add_linea_pedido'; ?>" hx-target="#main-content"
                  class="grid grid-cols-2 md:grid-cols-6 gap-2 items-end">
                <input type="hidden" name="pedido_id" value="<?php echo (int)$pedidoDetalle['id']; ?>">
                <div class="col-span-2">
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Producto de catálogo</label>
                    <select name="producto_id" class="w-full bg-neutral px-2 py-1.5 rounded-xs text-xs border border-secondary/20">
                        <option value="">— Ninguno (usar descripción libre) —</option>
                        <?php foreach ($productosCat as $__pc): ?>
                        <option value="<?php echo (int)$__pc['id']; ?>"><?php echo s((string)$__pc['nombre'] . (($__pc['codigo'] ?? '') !== '' ? ' (' . $__pc['codigo'] . ')' : '')); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-span-2 md:col-span-1">
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Descripción libre</label>
                    <input type="text" name="descripcion_libre" placeholder="Si no es de catálogo" class="w-full bg-neutral px-2 py-1.5 rounded-xs text-xs border border-secondary/20">
                </div>
                <div>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Cantidad</label>
                    <input type="number" name="cantidad" value="1" min="0.01" step="0.01" required class="w-full bg-neutral px-2 py-1.5 rounded-xs text-xs border border-secondary/20">
                </div>
                <div>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">P. unitario</label>
                    <input type="number" name="precio_unitario" value="0" min="0" step="0.01" class="w-full bg-neutral px-2 py-1.5 rounded-xs text-xs border border-secondary/20">
                </div>
                <div class="flex items-end gap-2">
                    <div class="flex-1">
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Dto %</label>
                        <input type="number" name="descuento" value="0" min="0" max="100" step="0.01" class="w-full bg-neutral px-2 py-1.5 rounded-xs text-xs border border-secondary/20">
                    </div>
                    <button type="submit" class="px-3 py-1.5 rounded-md bg-tertiary text-white label-mono text-[9px] whitespace-nowrap">+ Añadir</button>
                </div>
            </form>

            <h4 class="label-mono text-[10px] text-secondary uppercase inline-flex items-center gap-1 border-t border-secondary/10 pt-3"><i data-lucide="file-pen" class="w-3.5 h-3.5"></i>Editar cabecera del borrador</h4>
            <form hx-post="<?php echo $baseUrl . '&subview=detalle&pedido_id=' . (int)$pedidoDetalle['id'] . '&action=update_pedido'; ?>" hx-target="#main-content"
                  class="flex flex-wrap gap-3 items-end">
                <input type="hidden" name="pedido_id" value="<?php echo (int)$pedidoDetalle['id']; ?>">
                <div>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Fecha del pedido</label>
                    <input type="text" name="fecha_pedido" value="<?php echo s(substr((string)$pedidoDetalle['fecha_pedido'], 0, 10)); ?>" data-core-datepicker data-core-datepicker-placeholder="Fecha pedido" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="bg-neutral px-2 py-1.5 rounded-xs text-xs border border-secondary/20">
                </div>
                <div>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Entrega prevista</label>
                    <input type="text" name="fecha_entrega_prevista" value="<?php echo s(substr((string)($pedidoDetalle['fecha_entrega_prevista'] ?? ''), 0, 10)); ?>" data-core-datepicker data-core-datepicker-placeholder="Entrega prevista" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">
                </div>
                <div class="flex-1 min-w-[200px]">
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Notas</label>
                    <input type="text" name="notas" value="<?php echo s((string)($pedidoDetalle['notas'] ?? '')); ?>" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-full">
                </div>
                <button type="submit" class="px-3 py-1.5 rounded-md border border-tertiary/40 text-tertiary label-mono text-[9px]">Guardar cabecera</button>
            </form>
        </div>
        <?php endif; ?>

        <?php echo prov_pedido_stepper_html($__estPed); ?>

        <!-- Flujo de estados (transiciones validadas por la máquina de estados) -->
        <?php $__sigEstado = ['borrador' => ['enviado', '📤 Marcar como enviado'], 'enviado' => ['confirmado', '<i data-lucide="check" class="w-3.5 h-3.5 inline-block align-[-3px] mr-1"></i>Confirmar pedido']][$__estPed] ?? null; ?>
        <?php if ($__sigEstado !== null || in_array($__estPed, ['borrador', 'enviado', 'confirmado', 'parcial'], true)): ?>
        <div class="border-t border-secondary/10 pt-4 flex flex-wrap gap-2 items-center">
            <span class="label-mono text-[10px] text-secondary uppercase mr-1">Acciones:</span>
            <?php if ($__sigEstado !== null): ?>
            <form hx-post="<?php echo $baseUrl . '&subview=detalle&pedido_id=' . (int)$pedidoDetalle['id'] . '&action=update_pedido_estado'; ?>" hx-target="#main-content" class="inline">
                <input type="hidden" name="pedido_id" value="<?php echo (int)$pedidoDetalle['id']; ?>">
                <input type="hidden" name="estado" value="<?php echo $__sigEstado[0]; ?>">
                <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>"><?php echo $__sigEstado[1]; ?></button>
            </form>
            <?php endif; ?>
            <?php if (in_array($__estPed, ['enviado', 'confirmado', 'parcial'], true)): ?>
            <button type="button" onclick="document.getElementById('prov-recepcion-form').scrollIntoView({behavior:'smooth',block:'center'});"
                    class="px-4 py-2 rounded-md bg-emerald-600 text-white label-mono text-[10px] inline-flex items-center gap-1"><i data-lucide="package" class="w-3.5 h-3.5"></i>Recibir mercancía</button>
            <?php endif; ?>
            <span class="label-mono text-[8px] text-secondary/60" title="«Recibido» y «Parcialmente recibido» solo se alcanzan registrando la recepción, para que el stock siempre quede actualizado.">ⓘ recepción = única vía a «Recibido»</span>
            <?php if (in_array($__estPed, ['borrador', 'enviado', 'confirmado', 'parcial'], true)): ?>
            <form hx-post="<?php echo $baseUrl . '&subview=detalle&pedido_id=' . (int)$pedidoDetalle['id'] . '&action=update_pedido_estado'; ?>" hx-target="#main-content"
                  hx-confirm="¿Cancelar este pedido? El stock ya recibido no se modifica." class="inline ml-auto">
                <input type="hidden" name="pedido_id" value="<?php echo (int)$pedidoDetalle['id']; ?>">
                <input type="hidden" name="estado" value="cancelado">
                <button type="submit" class="px-3 py-2 rounded-md border border-red-500/30 text-red-700 label-mono text-[10px] inline-flex items-center gap-1"><i data-lucide="x" class="w-3.5 h-3.5"></i>Cancelar pedido</button>
            </form>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Recepción de mercancía (ÚNICO camino que aumenta stock; idempotente) -->
        <?php if (in_array($__estPed, ['enviado', 'confirmado', 'parcial'], true)): ?>
        <div class="border-t border-secondary/10 pt-4" id="prov-recepcion-form">
            <div class="flex items-center justify-between mb-3 flex-wrap gap-2">
                <h4 class="label-mono text-[10px] text-secondary uppercase inline-flex items-center gap-1"><i data-lucide="package" class="w-3.5 h-3.5"></i>Recibir mercancía</h4>
                <button type="button" onclick="provRecibirTodo()" class="px-3 py-1 rounded-xs border border-emerald-500/30 text-emerald-700 label-mono text-[9px]">Recibir todo lo pendiente</button>
            </div>
            <p class="label-mono text-[9px] text-secondary/70 mb-2">Las líneas con producto de catálogo suman la cantidad recibida al stock del inventario (una sola vez, nunca duplicado) y quedan en su historial de movimientos. El estado «Parcialmente recibido» se calcula automáticamente.</p>
            <form hx-post="<?php echo $baseUrl . '&subview=detalle&pedido_id=' . (int)$pedidoDetalle['id'] . '&action=registrar_recepcion'; ?>" hx-target="#main-content">
                <input type="hidden" name="pedido_id" value="<?php echo (int)$pedidoDetalle['id']; ?>">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm mb-3">
                        <thead><tr class="border-b border-secondary/10 bg-neutral/30">
                            <th class="px-3 py-2 text-left label-mono text-[10px] text-secondary font-normal">Producto</th>
                            <th class="px-3 py-2 text-center label-mono text-[10px] text-secondary font-normal">Inventario</th>
                            <th class="px-3 py-2 text-right label-mono text-[10px] text-secondary font-normal">Pedido</th>
                            <th class="px-3 py-2 text-right label-mono text-[10px] text-secondary font-normal">Ya recibido</th>
                            <th class="px-3 py-2 text-right label-mono text-[10px] text-secondary font-normal">Pendiente</th>
                            <th class="px-3 py-2 text-right label-mono text-[10px] text-secondary font-normal">Recibir ahora</th>
                        </tr></thead>
                        <tbody class="divide-y divide-secondary/5">
                            <?php foreach ($pedidoDetalle['lineas'] as $l): ?>
                            <?php $__pend = max(0, (float)$l['cantidad'] - (float)$l['cantidad_recibida']); ?>
                            <tr>
                                <td class="px-3 py-2 text-primary"><?php echo s((string)($l['prod_nombre'] ?? $l['descripcion_libre'] ?? '—')); ?></td>
                                <td class="px-3 py-2 text-center">
                                    <?php if ((int)($l['producto_id'] ?? 0) > 0): ?>
                                    <span class="label-mono text-[9px] text-emerald-700 inline-flex items-center gap-1" title="Actualiza stock al recibir"><i data-lucide="check" class="w-3 h-3"></i>stock</span>
                                    <?php else: ?>
                                    <span class="label-mono text-[9px] text-secondary/50" title="Línea de texto libre: no afecta al inventario">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-3 py-2 text-right text-secondary"><?php echo number_format((float)$l['cantidad'], 2, ',', '.'); ?></td>
                                <td class="px-3 py-2 text-right text-secondary"><?php echo number_format((float)$l['cantidad_recibida'], 2, ',', '.'); ?></td>
                                <td class="px-3 py-2 text-right font-medium <?php echo $__pend > 0 ? 'text-amber-700' : 'text-emerald-700'; ?>"><?php echo number_format($__pend, 2, ',', '.'); ?></td>
                                <td class="px-3 py-2 text-right">
                                    <input type="number" name="recibir[<?php echo (int)$l['id']; ?>]" value="0"
                                           min="0" max="<?php echo number_format($__pend, 2, '.', ''); ?>" step="0.01"
                                           data-pendiente="<?php echo number_format($__pend, 2, '.', ''); ?>"
                                           <?php echo $__pend <= 0 ? 'disabled' : ''; ?>
                                           class="prov-recibir-input w-24 bg-neutral px-2 py-1 rounded-xs text-xs border border-secondary/20 text-right">
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <button type="submit" class="px-4 py-2 rounded-md bg-emerald-600 text-white label-mono text-[10px] inline-flex items-center gap-1"><i data-lucide="package" class="w-3.5 h-3.5"></i>Registrar recepción y actualizar stock</button>
            </form>
        </div>
        <?php endif; ?>

        <!-- Factura del proveedor (gestión PROPIA de la página de Pedidos) -->
        <div class="border-t border-secondary/10 pt-4">
            <h4 class="label-mono text-[10px] text-secondary uppercase mb-3 inline-flex items-center gap-1"><i data-lucide="receipt" class="w-3.5 h-3.5"></i>Factura del proveedor</h4>
            <form hx-post="<?php echo $baseUrl . '&subview=detalle&pedido_id=' . (int)$pedidoDetalle['id'] . '&action=update_pedido_factura'; ?>" hx-target="#main-content" class="flex flex-wrap gap-3 items-end">
                <input type="hidden" name="pedido_id" value="<?php echo (int)$pedidoDetalle['id']; ?>">
                <div>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Estado de factura</label>
                    <select name="factura_estado" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                        <?php $__feActual = (string)($pedidoDetalle['factura_estado'] ?? 'sin_factura'); ?>
                        <?php foreach ($facturaLabels as $__feV => $__feL): ?>
                        <option value="<?php echo $__feV; ?>" <?php if ($__feV === $__feActual) echo 'selected'; ?>><?php echo $__feL; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Referencia</label>
                    <input type="text" name="factura_ref" value="<?php echo s((string)($pedidoDetalle['factura_ref'] ?? '')); ?>" maxlength="100" placeholder="FAC-2026-001"
                           class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20">
                </div>
                <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar factura</button>
            </form>
        </div>

        <!-- Etiquetas del pedido -->
        <div class="border-t border-secondary/10 pt-4">
            <h4 class="label-mono text-[10px] text-secondary uppercase mb-3 inline-flex items-center gap-1"><i data-lucide="tag" class="w-3.5 h-3.5"></i>Etiquetas del pedido</h4>
            <form hx-post="<?php echo $baseUrl . '&subview=detalle&pedido_id=' . (int)$pedidoDetalle['id'] . '&action=pedido_etiquetas_save'; ?>" hx-target="#main-content" class="flex flex-wrap gap-2 items-center">
                <input type="hidden" name="pedido_id" value="<?php echo (int)$pedidoDetalle['id']; ?>">
                <?php if (empty($etiquetas)): ?>
                <p class="label-mono text-[9px] text-secondary/70">No hay etiquetas todavía: créalas desde el panel «Filtros → + Nueva etiqueta».</p>
                <?php endif; ?>
                <?php foreach ($etiquetas as $etq): ?>
                <label class="inline-flex items-center gap-1 px-2 py-1 rounded-md border border-secondary/20 cursor-pointer hover:bg-neutral/30">
                    <input type="checkbox" name="etiquetas[]" value="<?php echo (int)$etq['id']; ?>"
                           <?php if (in_array((int)$etq['id'], $pedidoDetalle['etiquetas'] ?? [], true)) echo 'checked'; ?>
                           class="w-3 h-3 rounded border-secondary/30">
                    <span class="inline-block px-1.5 py-0.5 rounded-full label-mono text-[9px] <?php echo s((string)$etq['color_class']); ?>"><?php echo s((string)$etq['nombre']); ?></span>
                </label>
                <?php endforeach; ?>
                <?php if (!empty($etiquetas)): ?>
                <button type="submit" class="px-3 py-1.5 rounded-md border border-tertiary/40 text-tertiary label-mono text-[9px]">Guardar etiquetas</button>
                <?php endif; ?>
            </form>
        </div>

        <!-- Historial de estados -->
        <?php
        $histEstados = [];
        try {
            $st = $pdo->prepare('SELECT * FROM prov_pedido_historial_estados WHERE pedido_id = ? ORDER BY created_at DESC, id DESC LIMIT 20');
            $st->execute([(int)$pedidoDetalle['id']]);
            $histEstados = $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {}
        if (!empty($histEstados)):
        ?>
        <div class="border-t border-secondary/10 pt-4">
            <h4 class="label-mono text-[10px] text-secondary uppercase mb-3">Historial de estados</h4>
            <div class="space-y-2">
                <?php foreach ($histEstados as $hs): ?>
                <div class="flex items-start gap-3">
                    <div class="w-2 h-2 mt-1.5 rounded-full bg-tertiary shrink-0"></div>
                    <div>
                        <p class="label-mono text-[10px] text-primary">
                            <?php echo $pedLabels[$hs['estado_anterior'] ?? ''] ?? s((string)($hs['estado_anterior'] ?? '—')); ?>
                            → <strong><?php echo $pedLabels[$hs['estado_nuevo'] ?? ''] ?? s((string)$hs['estado_nuevo']); ?></strong>
                        </p>
                        <p class="label-mono text-[9px] text-secondary"><?php echo s((string)$hs['created_at']); ?></p>
                        <?php if ($hs['notas'] ?? ''): ?><p class="label-mono text-[9px] text-secondary/70"><?php echo s((string)$hs['notas']); ?></p><?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($pedidoDetalle['notas'] ?? ''): ?>
        <p class="label-mono text-[10px] text-secondary border-t border-secondary/10 pt-3"><strong>Notas:</strong> <?php echo s((string)$pedidoDetalle['notas']); ?></p>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <!-- ── Lista de pedidos ──────────────────────────────────────────────────── -->
    <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
        <?php if (empty($pedidos)): ?>
            <p class="p-6 label-mono text-[10px] text-secondary">No hay pedidos que coincidan con los filtros aplicados.</p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="border-b border-secondary/10 bg-neutral/40">
                        <?php
                        echo nx_th('proveedores_pedidos', 'numero',    'Nº Pedido');
                        echo nx_th('proveedores_pedidos', 'proveedor', 'Proveedor');
                        echo nx_th('proveedores_pedidos', 'estado',    'Estado');
                        echo nx_th('proveedores_pedidos', 'fecha',     'Fecha');
                        echo nx_th('proveedores_pedidos', 'entrega',   'Entrega prev.');
                        ?>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary font-normal hidden md:table-cell">Recepción</th>
                        <?php echo nx_th('proveedores_pedidos', 'factura', 'Factura'); ?>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary font-normal">Etiquetas</th>
                        <?php echo nx_th('proveedores_pedidos', 'total', 'Total', 'text-right'); ?>
                        <th class="px-4 py-3 text-right label-mono text-[10px] text-secondary font-normal">Acciones</th>
                    </tr></thead>
                    <tbody class="divide-y divide-secondary/5">
                        <?php foreach ($pedidos as $p): ?>
                        <tr class="hover:bg-neutral/20">
                            <td class="px-4 py-3 font-mono text-primary">
                                <a hx-get="<?php echo s(nx_qs('proveedores_pedidos', array_merge($qsActual, ['subview' => 'detalle', 'pedido_id' => (int)$p['id']]))); ?>" hx-target="#main-content" hx-push-url="true"
                                   class="cursor-pointer hover:text-tertiary"><?php echo s((string)$p['numero_pedido']); ?></a>
                                <?php
                                $__o = (string)($p['origen'] ?? '');
                                if ($__o === '' && str_starts_with((string)($p['referencia_interna'] ?? ''), 'inventario:')) $__o = substr((string)$p['referencia_interna'], 11);
                                ?>
                                <?php if ($__o !== '' && $__o !== 'manual'): ?>
                                <span class="block label-mono text-[8px] text-indigo-600 mt-0.5" title="Pedido originado por el módulo de inventario"><?php echo $origenLabels[$__o] ?? s($__o); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3">
                                <a hx-get="router.php?view=proveedores_perfil&id=<?php echo (int)$p['proveedor_id']; ?>" hx-target="#main-content" hx-push-url="true"
                                   class="text-tertiary underline cursor-pointer label-mono text-[10px]"><?php echo s((string)$p['prov_nombre']); ?></a>
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-block px-2 py-0.5 rounded-full label-mono text-[9px] <?php echo $pedColors[$p['estado']] ?? ''; ?>"><?php echo $pedLabels[$p['estado']] ?? s((string)$p['estado']); ?></span>
                            </td>
                            <td class="px-4 py-3 text-secondary"><?php echo s(substr((string)$p['fecha_pedido'], 0, 10)); ?></td>
                            <td class="px-4 py-3">
                                <?php
                                $__ent = (string)($p['fecha_entrega_prevista'] ?? '');
                                $__retrasado = $__ent !== '' && $__ent < date('Y-m-d') && in_array($p['estado'], ['enviado', 'confirmado', 'parcial'], true);
                                ?>
                                <span class="label-mono text-[10px] <?php echo $__retrasado ? 'text-red-700 font-bold inline-flex items-center gap-1' : 'text-secondary'; ?>">
                                    <?php echo $__ent !== '' ? s(substr($__ent, 0, 10)) : '—'; ?><?php if ($__retrasado): ?><i data-lucide="triangle-alert" class="w-3 h-3"></i><?php endif; ?>
                                </span>
                            </td>
                            <td class="px-4 py-3 hidden md:table-cell">
                                <?php
                                $__qt  = (float)($p['qty_total'] ?? 0);
                                $__qr  = (float)($p['qty_recibida'] ?? 0);
                                $__pct = $__qt > 0 ? min(100, round($__qr / $__qt * 100)) : 0;
                                ?>
                                <?php if ($__qt > 0): ?>
                                <div class="flex items-center gap-2">
                                    <div class="h-1.5 w-14 rounded-full bg-neutral overflow-hidden shrink-0">
                                        <div class="h-full rounded-full <?php echo $__pct >= 100 ? 'bg-emerald-500' : 'bg-amber-500'; ?>" style="width:<?php echo $__pct; ?>%"></div>
                                    </div>
                                    <span class="label-mono text-[9px] text-secondary"><?php echo $__pct; ?>%</span>
                                </div>
                                <?php else: ?><span class="text-secondary/40 label-mono text-[9px]">—</span><?php endif; ?>
                            </td>
                            <td class="px-4 py-3">
                                <?php $__fe = (string)($p['factura_estado'] ?? 'sin_factura'); ?>
                                <span class="inline-block px-2 py-0.5 rounded-full label-mono text-[9px] <?php echo $facturaColors[$__fe] ?? 'text-secondary bg-neutral'; ?>"><?php echo $facturaLabels[$__fe] ?? s($__fe); ?></span>
                                <?php if ($p['factura_ref'] ?? ''): ?><span class="block label-mono text-[8px] text-secondary mt-0.5"><?php echo s(mb_substr((string)$p['factura_ref'], 0, 18)); ?></span><?php endif; ?>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-1">
                                    <?php
                                    foreach ($etiquetas as $et) {
                                        if (in_array((int)$et['id'], $pedidoEtq[(int)$p['id']] ?? [], true)) {
                                            echo '<span class="inline-block px-1.5 py-0.5 rounded-full label-mono text-[9px] ' . s((string)$et['color_class']) . '">' . s((string)$et['nombre']) . '</span>';
                                        }
                                    }
                                    ?>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right font-semibold text-primary"><?php echo number_format((float)$p['total'], 2, ',', '.'); ?></td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <a hx-get="<?php echo s(nx_qs('proveedores_pedidos', array_merge($qsActual, ['subview' => 'detalle', 'pedido_id' => (int)$p['id']]))); ?>" hx-target="#main-content" hx-push-url="true"
                                   class="inline-block px-2 py-0.5 rounded-xs border border-secondary/20 label-mono text-[9px] text-secondary cursor-pointer mr-1">Ver</a>
                                <button onclick="window.open('router.php?view=proveedores_pedidos&action=pdf_pedido&pedido_id=<?php echo (int)$p['id']; ?>','_blank')"
                                        class="px-2 py-0.5 rounded-xs border border-indigo-500/30 text-indigo-700 label-mono text-[9px] mr-1">PDF</button>
                                <?php if ($p['estado'] === 'borrador'): ?>
                                <form hx-post="<?php echo $baseUrl . '&action=delete_pedido'; ?>" hx-target="#main-content" hx-confirm="¿Eliminar este borrador de pedido? Esta acción no se puede deshacer." class="inline">
                                    <input type="hidden" name="pedido_id" value="<?php echo (int)$p['id']; ?>">
                                    <button class="px-2 py-0.5 rounded-xs border border-red-500/20 text-red-700 label-mono text-[9px]">Eliminar</button>
                                </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($pages > 1): ?>
            <div class="flex items-center justify-between px-4 py-3 border-t border-secondary/10">
                <p class="label-mono text-[10px] text-secondary"><?php echo $total; ?> pedidos · Pág <?php echo $page; ?>/<?php echo $pages; ?></p>
                <div class="flex gap-1">
                    <?php if ($page > 1): ?><a hx-get="<?php echo s(nx_qs('proveedores_pedidos', array_merge($qsActual, ['page' => $page - 1]))); ?>" hx-target="#main-content" hx-push-url="true" class="px-3 py-1 rounded-xs border border-secondary/20 label-mono text-[10px] cursor-pointer inline-flex items-center gap-1"><i data-lucide="arrow-left" class="w-3.5 h-3.5"></i>Ant.</a><?php endif; ?>
                    <?php if ($page < $pages): ?><a hx-get="<?php echo s(nx_qs('proveedores_pedidos', array_merge($qsActual, ['page' => $page + 1]))); ?>" hx-target="#main-content" hx-push-url="true" class="px-3 py-1 rounded-xs border border-secondary/20 label-mono text-[10px] cursor-pointer inline-flex items-center gap-1">Sig. <i data-lucide="chevron-right" class="w-3.5 h-3.5"></i></a><?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</div>
<script data-fragment-script="proveedores-pedidos-1">
(function() {
    window.provRecibirTodo = function() {
        document.querySelectorAll('.prov-recibir-input').forEach(function(inp) {
            if (!inp.disabled) inp.value = inp.dataset.pendiente || '0';
        });
    };
    if (!window.__provModalEsc) {
        window.__provModalEsc = true;
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                document.querySelectorAll('[data-prov-modal]').forEach(function (m) { m.classList.add('hidden'); });
            }
        });
    }
})();
</script>

<?php require_once __DIR__ . '/../includes/ui_enter_tab.php'; prov_enter_tab_js(); ?>
