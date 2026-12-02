<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../includes/ui_toolbar.php';
// El esquema (precio_anterior, usuario_nombre, etc.) se crea en install/migrate.

// ── Cargar configuración del historial ───────────────────────────────────────
$histCols   = ['precio_anterior' => true, 'variacion' => true, 'usuario' => true];
$histPeriod = 'full';
try {
    $__st = $pdo->query("SELECT clave, valor FROM prov_module_settings WHERE clave IN ('hist_cols_visible','hist_periodo_defecto','hist_alerta_umbral')");
    foreach ($__st->fetchAll(PDO::FETCH_ASSOC) as $__r) {
        if ($__r['clave'] === 'hist_cols_visible')    { $__d = json_decode($__r['valor'], true); if (is_array($__d)) $histCols = $__d; }
        if ($__r['clave'] === 'hist_periodo_defecto') $histPeriod = $__r['valor'];
        if ($__r['clave'] === 'hist_alerta_umbral')   $histUmbral = (float)$__r['valor'];
    }
} catch (Throwable $e) {}
$histUmbral = $histUmbral ?? 0;

// ── Historial de precios — respuesta completa ─────────────────────────────────
if (isset($_GET['_hist_pp']) && (int)$_GET['_hist_pp'] > 0) {
    $__ppId    = (int)$_GET['_hist_pp'];
    $__prodNom = '';
    $__provNom = '';
    $__hist    = [];
    try {
        $__st = $pdo->prepare('SELECT p.nombre AS prod_nombre, pr.nombre AS prov_nombre FROM prov_proveedor_producto pp JOIN prov_productos p ON p.id=pp.producto_id JOIN prov_proveedores pr ON pr.id=pp.proveedor_id WHERE pp.id=? LIMIT 1');
        $__st->execute([$__ppId]);
        $__row2    = $__st->fetch(PDO::FETCH_ASSOC);
        $__prodNom = (string)($__row2['prod_nombre'] ?? '');
        $__provNom = (string)($__row2['prov_nombre'] ?? '');
    } catch (Throwable $e) {}
    try {
        $__st = $pdo->prepare('SELECT COALESCE(fecha_cambio, fecha_registro) AS fecha_registro, precio, precio_anterior, moneda, usuario_nombre FROM prov_historial_precios WHERE proveedor_producto_id = ? ORDER BY id DESC LIMIT 200');
        $__st->execute([$__ppId]);
        $__hist = $__st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}
    ?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Catálogo de Productos';
    $moduleHeroDescription = 'Gestión operativa de Catálogo de Productos.';
    $moduleHeroActionsHtml = '';
    $__heroPartial = __DIR__ . '/../../../views/partials/module_hero.php';
    if (is_file($__heroPartial)) { include $__heroPartial; }
    else { echo '<div class="flex flex-wrap items-start justify-between gap-3 mb-4"><div><h1 class="text-xl font-bold text-slate-900">' . htmlspecialchars((string)$moduleHeroTitle, ENT_QUOTES, 'UTF-8') . '</h1>' . (!empty($moduleHeroDescription) ? '<p class="text-sm text-slate-500 mt-0.5">' . htmlspecialchars((string)$moduleHeroDescription, ENT_QUOTES, 'UTF-8') . '</p>' : '') . '</div><div class="flex flex-wrap items-center gap-2">' . ($moduleHeroActionsHtml ?? '') . '</div></div>'; }
?>
<div data-module-root="proveedores_historial" class="space-y-5">
    <div class="flex items-center justify-between gap-3">
        <a hx-get="router.php?view=proveedores_productos" hx-target="#main-content"
           class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary cursor-pointer inline-flex items-center gap-1" hx-push-url="true">
            <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Volver
        </a>
    </div>

    <?php if (empty($__hist)): ?>
        <div class="bg-surface rounded-lg border border-secondary/10 p-5">
            <p class="label-mono text-[10px] text-secondary italic text-center">Aún no hay registros de precio. Actualiza el precio para comenzar el historial.</p>
        </div>
    <?php else: ?>
        <div class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-xs">
                    <thead>
                        <tr class="border-b border-secondary/10 bg-neutral/30">
                            <th class="px-4 py-3 text-left label-mono text-[9px] text-secondary font-normal">Fecha</th>
                            <th class="px-4 py-3 text-right label-mono text-[9px] text-secondary font-normal">Precio anterior</th>
                            <th class="px-4 py-3 text-right label-mono text-[9px] text-secondary font-normal">Precio nuevo</th>
                            <th class="px-4 py-3 text-right label-mono text-[9px] text-secondary font-normal">Variación</th>
                            <th class="px-4 py-3 text-left label-mono text-[9px] text-secondary font-normal">Usuario</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-secondary/5">
                        <?php
                        $__cnt = count($__hist);
                        for ($__i = 0; $__i < $__cnt; $__i++) {
                            $__h     = $__hist[$__i];
                            $__nuevo = (float)$__h['precio'];
                            $__mon   = htmlspecialchars((string)($__h['moneda'] ?? 'EUR'), ENT_QUOTES);

                            if ($__h['precio_anterior'] !== null) {
                                $__ant = (float)$__h['precio_anterior'];
                            } elseif (isset($__hist[$__i + 1])) {
                                $__ant = (float)$__hist[$__i + 1]['precio'];
                            } else {
                                $__ant = null;
                            }

                            $__ts       = strtotime((string)$__h['fecha_registro']);
                            $__fechaFmt = $__ts ? date('d/m/Y H:i', $__ts) : htmlspecialchars((string)$__h['fecha_registro'], ENT_QUOTES);

                            if ($__ant !== null) {
                                $__diff = $__nuevo - $__ant;
                                $__pct  = $__ant > 0 ? round($__diff / $__ant * 100, 1) : 0;
                                $__sign = $__diff >= 0 ? '+' : '';
                                if ($__diff > 0.001) {
                                    $__varHtml = '<span class="inline-flex items-center gap-1 font-semibold text-red-600"><i data-lucide="trending-up" class="w-3 h-3"></i> ' . $__sign . number_format($__pct, 1, ',', '.') . '% <span class="text-red-400/70 font-normal">(' . $__sign . number_format($__diff, 2, ',', '.') . ' ' . $__mon . ')</span></span>';
                                } elseif ($__diff < -0.001) {
                                    $__varHtml = '<span class="inline-flex items-center gap-1 font-semibold text-emerald-600"><i data-lucide="trending-down" class="w-3 h-3"></i> ' . number_format($__pct, 1, ',', '.') . '% <span class="text-emerald-400/70 font-normal">(' . number_format($__diff, 2, ',', '.') . ' ' . $__mon . ')</span></span>';
                                } else {
                                    $__varHtml = '<span class="text-secondary label-mono text-[9px]">Sin cambio</span>';
                                }
                                $__antHtml = number_format($__ant, 2, ',', '.') . ' ' . $__mon;
                            } else {
                                $__varHtml = '<span class="label-mono text-[9px] text-secondary/50 italic">Registro inicial</span>';
                                $__antHtml = '—';
                            }

                            $__uname = $__h['usuario_nombre'] ? htmlspecialchars((string)$__h['usuario_nombre'], ENT_QUOTES) : '—';

                            echo '<tr class="hover:bg-neutral/20 transition-colors">';
                            echo '<td class="px-4 py-3 label-mono text-[9px] text-secondary whitespace-nowrap">' . $__fechaFmt . '</td>';
                            echo '<td class="px-4 py-3 text-right font-mono text-secondary">' . $__antHtml . '</td>';
                            echo '<td class="px-4 py-3 text-right font-mono text-primary font-semibold">' . number_format($__nuevo, 2, ',', '.') . ' ' . $__mon . '</td>';
                            echo '<td class="px-4 py-3 text-right whitespace-nowrap">' . $__varHtml . '</td>';
                            echo '<td class="px-4 py-3 label-mono text-[9px] text-secondary">' . $__uname . '</td>';
                            echo '</tr>';
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>
    <?php
    return;
}

// ── Referencia de precio para pedidos (AJAX) ─────────────────────────────────
if (isset($_GET['_precio_ref']) && (int)$_GET['_precio_ref'] > 0) {
    $__provId  = (int)$_GET['_precio_ref'];
    $__prodId  = (int)($_GET['prod_id'] ?? 0);
    header('Content-Type: application/json');
    $__result  = ['precio' => null, 'moneda' => 'EUR', 'fecha_precio' => null];
    if ($__prodId > 0) {
        try {
            $__st = $pdo->prepare('SELECT pp.precio_compra, pp.moneda, MAX(h.fecha_registro) AS ult FROM prov_proveedor_producto pp LEFT JOIN prov_historial_precios h ON h.proveedor_producto_id=pp.id WHERE pp.proveedor_id=? AND pp.producto_id=? GROUP BY pp.id LIMIT 1');
            $__st->execute([$__provId, $__prodId]);
            $__r = $__st->fetch(PDO::FETCH_ASSOC);
            if ($__r) {
                $__result['precio'] = $__r['precio_compra'];
                $__result['moneda'] = $__r['moneda'];
                if ($__r['ult']) $__result['fecha_precio'] = date('d/m/Y', strtotime($__r['ult']));
            }
        } catch (Throwable $e) {}
    }
    echo json_encode($__result);
    return;
}

$flash   = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
nx_toolbar_apply_saved($pdo, 'productos');
$search  = trim($_GET['search'] ?? '');
$fProv   = (int)($_GET['proveedor_id'] ?? 0);
$fDisp   = trim($_GET['disponibilidad'] ?? '');
$fCat    = trim($_GET['categoria'] ?? '');
$fPMin   = trim($_GET['precio_min'] ?? '');
$fPMax   = trim($_GET['precio_max'] ?? '');
$fEtiq   = array_filter(array_map('intval', (array)($_GET['etiquetas'] ?? [])));
$sort    = trim($_GET['sort'] ?? '');
$dir     = strtolower(trim($_GET['dir'] ?? 'asc')) === 'desc' ? 'DESC' : 'ASC';
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 30;
$offset  = ($page - 1) * $perPage;

// Listado de proveedores y etiquetas para filtros
$proveedores = [];
$etiquetas   = [];
try {
    $st = $pdo->query('SELECT id, nombre FROM prov_proveedores WHERE estado="activo" ORDER BY nombre');
    $proveedores = $st->fetchAll(PDO::FETCH_ASSOC);
    $etiquetas = $pdo->query('SELECT * FROM prov_etiquetas ORDER BY orden ASC, nombre ASC')->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Query principal
$where  = [];
$params = [];
if ($search !== '') {
    $like = "%{$search}%";
    $where[] = '(p.nombre LIKE ? OR p.codigo LIKE ? OR p.descripcion LIKE ?)';
    array_push($params, $like, $like, $like);
}
if ($fProv > 0)    { $where[] = 'pp.proveedor_id = ?'; $params[] = $fProv; }
if ($fDisp !== '')  { $where[] = 'pp.disponibilidad = ?'; $params[] = $fDisp; }
if ($fCat !== '')   { $where[] = 'p.categoria = ?'; $params[] = $fCat; }
if ($fPMin !== '')  { $where[] = 'pp.precio_compra >= ?'; $params[] = (float)$fPMin; }
if ($fPMax !== '')  { $where[] = 'pp.precio_compra <= ?'; $params[] = (float)$fPMax; }
if ($fEtiq) {
    $ph = implode(',', array_fill(0, count($fEtiq), '?'));
    $where[] = "p.id IN (SELECT producto_id FROM prov_producto_etiquetas WHERE etiqueta_id IN ({$ph}))";
    foreach ($fEtiq as $e) $params[] = $e;
}
array_unshift($where, 'p.activo = 1'); // catálogo completo: con y sin proveedor
$whereSql = 'WHERE ' . implode(' AND ', $where);

// Ordenación por columna (whitelist)
$sortMap  = ['producto' => 'p.nombre', 'categoria' => 'p.categoria', 'proveedor' => 'pr.nombre',
             'precio' => 'pp.precio_compra', 'disponibilidad' => 'pp.disponibilidad'];
$orderSql = isset($sortMap[$sort]) ? $sortMap[$sort] . ' ' . $dir . ', p.nombre ASC' : 'p.nombre ASC, pr.nombre ASC';

$total = 0;
try {
    $st = $pdo->prepare("SELECT COUNT(*) FROM prov_productos p LEFT JOIN prov_proveedor_producto pp ON pp.producto_id=p.id LEFT JOIN prov_proveedores pr ON pr.id=pp.proveedor_id {$whereSql}");
    $st->execute($params); $total = (int)$st->fetchColumn();
} catch (Throwable $e) {}
$pages = max(1, (int)ceil($total / $perPage));

$rows = [];
try {
    $st = $pdo->prepare("SELECT pp.id pp_id, pp.precio_compra, pp.moneda, pp.stock_minimo, pp.plazo_entrega_dias, pp.disponibilidad, pp.ultima_actualizacion_precio, pp.favorito, p.id prod_id, p.codigo, p.nombre prod_nombre, p.categoria, pr.id prov_id, pr.nombre prov_nombre FROM prov_productos p LEFT JOIN prov_proveedor_producto pp ON pp.producto_id=p.id LEFT JOIN prov_proveedores pr ON pr.id=pp.proveedor_id {$whereSql} ORDER BY {$orderSql} LIMIT {$perPage} OFFSET {$offset}");
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Etiquetas de los productos de la página (concepto transversal)
$prodEtq = [];
if ($rows) {
    try {
        $prodIds = implode(',', array_unique(array_map(fn($r) => (int)$r['prod_id'], $rows)));
        foreach ($pdo->query("SELECT producto_id, etiqueta_id FROM prov_producto_etiquetas WHERE producto_id IN ({$prodIds})")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $prodEtq[(int)$r['producto_id']][] = (int)$r['etiqueta_id'];
        }
    } catch (Throwable $e) {}
}
$qsActual = $_GET; unset($qsActual['view'], $qsActual['page']);

// Cargar historial de precios completo para los productos visibles en esta página
$fechaPrecios  = [];
$historialJson = [];   // pp_id => [ {fecha, precio, precio_anterior, moneda, usuario_nombre}, ... ]
$__ppIds = array_values(array_filter(array_map('intval', array_column($rows, 'pp_id'))));
if (!empty($__ppIds)) {
    try {
        $__in    = implode(',', array_fill(0, count($__ppIds), '?'));
        $__st    = $pdo->prepare("SELECT proveedor_producto_id, COALESCE(fecha_cambio, fecha_registro) AS fecha_registro, precio, precio_anterior, moneda, usuario_nombre FROM prov_historial_precios WHERE proveedor_producto_id IN ({$__in}) ORDER BY proveedor_producto_id, id DESC");
        $__st->execute($__ppIds);
        foreach ($__st->fetchAll(PDO::FETCH_ASSOC) as $__h) {
            $__pid = (int)$__h['proveedor_producto_id'];
            // Fecha del precio más reciente para la columna de la tabla
            if (!isset($fechaPrecios[$__pid])) {
                $__ts = strtotime((string)$__h['fecha_registro']);
                $fechaPrecios[$__pid] = $__ts ? date('d/m/Y', $__ts) : (string)$__h['fecha_registro'];
            }
            // Acumular historial (máx. 100 por producto)
            if (!isset($historialJson[$__pid])) $historialJson[$__pid] = [];
            if (count($historialJson[$__pid]) < 100) {
                $historialJson[$__pid][] = [
                    'f' => $__h['fecha_registro'],
                    'p' => (float)$__h['precio'],
                    'a' => $__h['precio_anterior'] !== null ? (float)$__h['precio_anterior'] : null,
                    'm' => $__h['moneda'] ?? 'EUR',
                    'u' => $__h['usuario_nombre'] ?? '',
                ];
            }
        }
        // Calcular precio_anterior por posición cuando no está almacenado
        foreach ($historialJson as $__pid => &$__entries) {
            for ($__i = 0; $__i < count($__entries); $__i++) {
                if ($__entries[$__i]['a'] === null && isset($__entries[$__i + 1])) {
                    $__entries[$__i]['a'] = $__entries[$__i + 1]['p'];
                }
            }
        }
        unset($__entries);
    } catch (Throwable $e) {}
}

$dispColors = ['disponible'=>'text-emerald-700 bg-emerald-500/10','no_disponible'=>'text-red-700 bg-red-500/10','descatalogado'=>'text-secondary bg-neutral'];
$dispLabels = ['disponible'=>'Disponible','no_disponible'=>'No disponible','descatalogado'=>'Descatalogado'];
$baseUrl    = 'router.php?view=proveedores_productos';

// KPIs del catálogo
$kpiTotalProds = $kpiDisp = $kpiNoDisp = $kpiProvConProds = 0;
try {
    $st = $pdo->query('SELECT COUNT(*) FROM prov_productos WHERE activo = 1'); $kpiTotalProds = (int)$st->fetchColumn();
    $st = $pdo->query("SELECT COUNT(DISTINCT producto_id) FROM prov_proveedor_producto WHERE disponibilidad='disponible'"); $kpiDisp = (int)$st->fetchColumn();
    $st = $pdo->query("SELECT COUNT(DISTINCT producto_id) FROM prov_proveedor_producto WHERE disponibilidad IN ('no_disponible','descatalogado')"); $kpiNoDisp = (int)$st->fetchColumn();
    $st = $pdo->query('SELECT COUNT(DISTINCT proveedor_id) FROM prov_proveedor_producto'); $kpiProvConProds = (int)$st->fetchColumn();
} catch (Throwable $e) {}

// Categorías para filtro
$categorias = [];
try {
    $st = $pdo->query("SELECT DISTINCT categoria FROM prov_productos WHERE categoria IS NOT NULL AND categoria <> '' ORDER BY categoria");
    $categorias = array_column($st->fetchAll(PDO::FETCH_ASSOC), 'categoria');
} catch (Throwable $e) {}
$fTrend = trim($_GET['tendencia'] ?? '');
?>
<div data-module-root="proveedores" class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="label-mono text-secondary mb-1">Módulo · Proveedores</p>
        </div>
        <a hx-get="router.php?view=proveedores_panel" hx-target="#main-content" hx-push-url="true" class="px-3 py-1.5 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary cursor-pointer inline-flex items-center gap-1"><i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Panel</a>
    </div>

    <!-- KPIs (clicables → lista filtrada) -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <a hx-get="<?php echo s(nx_qs('proveedores_productos', [])); ?>" hx-target="#main-content" hx-push-url="true"
           class="bg-surface rounded-lg border border-secondary/10 p-4 cursor-pointer hover:border-tertiary/40 transition-colors block">
            <p class="label-mono text-[10px] text-secondary">Productos en catálogo</p>
            <p class="text-2xl font-display font-bold text-primary"><?php echo $kpiTotalProds; ?></p>
        </a>
        <a hx-get="<?php echo s(nx_qs('proveedores_productos', ['disponibilidad' => 'disponible'])); ?>" hx-target="#main-content" hx-push-url="true"
           class="bg-surface rounded-lg border border-secondary/10 p-4 cursor-pointer hover:border-tertiary/40 transition-colors block">
            <p class="label-mono text-[10px] text-secondary">Disponibles</p>
            <p class="text-2xl font-display font-bold text-emerald-700"><?php echo $kpiDisp; ?></p>
        </a>
        <a hx-get="<?php echo s(nx_qs('proveedores_productos', ['disponibilidad' => 'no_disponible'])); ?>" hx-target="#main-content" hx-push-url="true"
           class="bg-surface rounded-lg border border-secondary/10 p-4 cursor-pointer hover:border-tertiary/40 transition-colors block">
            <p class="label-mono text-[10px] text-secondary">No disponibles</p>
            <p class="text-2xl font-display font-bold <?php echo $kpiNoDisp > 0 ? 'text-red-700' : 'text-secondary'; ?>"><?php echo $kpiNoDisp; ?></p>
        </a>
        <a hx-get="router.php?view=proveedores_panel" hx-target="#main-content" hx-push-url="true"
           class="bg-surface rounded-lg border border-secondary/10 p-4 cursor-pointer hover:border-tertiary/40 transition-colors block">
            <p class="label-mono text-[10px] text-secondary">Proveedores con productos</p>
            <p class="text-2xl font-display font-bold text-primary"><?php echo $kpiProvConProds; ?></p>
        </a>
    </div>

    <?php if ($flash && ($flash['ok'] ?? false)): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-emerald-700"><?php echo s((string)($flash['message'] ?? 'OK')); ?></div>
    <?php elseif ($flash && ($flash['error'] ?? '') !== ''): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3 label-mono text-[10px] text-red-700"><?php echo s((string)($flash['error'] ?? 'Error')); ?></div>
    <?php endif; ?>

    <!-- ── Barra unificada: búsqueda + Filtros ▾ + Exportar ▾ + acción primaria ── -->
    <?php
    nx_toolbar([
        'id'     => 'prov-prod',
        'view'   => 'proveedores_productos',
        'vista'  => 'productos',
        'search' => ['name' => 'search', 'value' => $search, 'placeholder' => 'Buscar por nombre, código o descripción...'],
        'fields' => [
            ['type' => 'select', 'name' => 'proveedor_id', 'label' => 'Proveedor', 'value' => $fProv > 0 ? (string)$fProv : '',
             'options' => array_map(fn($p) => ['value' => (string)$p['id'], 'label' => $p['nombre']], $proveedores), 'all_label' => 'Todos los proveedores'],
            ['type' => 'select', 'name' => 'categoria', 'label' => 'Categoría', 'value' => $fCat,
             'options' => array_combine($categorias, $categorias) ?: [], 'all_label' => 'Todas las categorías'],
            ['type' => 'select', 'name' => 'disponibilidad', 'label' => 'Disponibilidad', 'value' => $fDisp,
             'options' => $dispLabels, 'all_label' => 'Cualquier disponibilidad'],
            ['type' => 'numrange', 'label' => 'Precio compra (€)',
             'from' => ['name' => 'precio_min', 'value' => $fPMin], 'to' => ['name' => 'precio_max', 'value' => $fPMax]],
            ['type' => 'multiselect', 'name' => 'etiquetas', 'label' => 'Etiquetas', 'values' => $fEtiq,
             'options' => array_map(fn($e) => ['value' => (string)$e['id'], 'label' => $e['nombre'], 'color_class' => $e['color_class']], $etiquetas),
             'create' => ['action' => 'etiqueta_save', 'label' => '+ Nueva etiqueta', 'extra' => ['op' => 'save']]],
        ],
        'export'  => ['action' => 'export_productos', 'formats' => ['csv', 'excel', 'pdf'], 'periods' => false],
        'primary' => ['label' => '+ Añadir producto', 'onclick' => "var f=document.getElementById('prov-add-prod-global');document.getElementById('prov-add-prod-id').value='0';f.classList.toggle('hidden');"],
    ]);
    ?>

    <!-- Modal añadir producto -->
    <div id="prov-add-prod-global" class="hidden fixed inset-0 z-50" role="dialog" aria-modal="true" aria-labelledby="prov-add-prod-title" data-prov-modal>
      <div class="absolute inset-0 bg-black/40 backdrop-blur-[2px]" onclick="document.getElementById('prov-add-prod-global').classList.add('hidden')"></div>
      <div class="absolute inset-0 overflow-y-auto p-4 md:p-8">
        <div class="relative bg-surface rounded-xl border border-secondary/20 shadow-2xl w-full max-w-3xl mx-auto mt-[6vh] p-6">
        <div class="flex items-center justify-between mb-4">
            <h3 id="prov-add-prod-title" class="font-display font-bold text-primary uppercase inline-flex items-center gap-2"><i data-lucide="package" class="w-4 h-4"></i> Nuevo producto en catálogo</h3>
            <button type="button" onclick="document.getElementById('prov-add-prod-global').classList.add('hidden')"
                    class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>" title="Cerrar">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>
        <form hx-post="<?php echo $baseUrl; ?>&action=add_producto" hx-target="#main-content">
            <input type="hidden" name="producto_id" id="prov-add-prod-id" value="0">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div><label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Nombre *</label><input type="text" name="producto_nombre" required class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>"></div>
                <div><label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Código / SKU (código de barras)</label><input type="text" name="producto_codigo" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>"></div>
                <div><label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Categoría</label><input type="text" name="categoria" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>"></div>
                <div><label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Unidad de medida</label><input type="text" name="unidad_medida" placeholder="ud, kg, m, caja..." class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>"></div>
                <div class="md:col-span-2"><label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Descripción</label><textarea name="descripcion" rows="2" class="<?= htmlspecialchars(ui_field_classes('textarea', 'md'), ENT_QUOTES) ?>"></textarea></div>
            </div>
            <div class="mt-4 pt-3 border-t border-secondary/10">
                <p class="label-mono text-[10px] text-secondary mb-2">Enlazar a proveedor (opcional)</p>
                <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                    <div class="md:col-span-2">
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Proveedor</label>
                        <select name="proveedor_id" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?>">
                            <option value="0">— Sin enlazar (solo catálogo) —</option>
                            <?php foreach ($proveedores as $pr): ?>
                                <option value="<?php echo (int)$pr['id']; ?>"><?php echo s((string)$pr['nombre']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Precio compra €</label>
                        <input type="number" name="precio_compra" step="0.0001" min="0" placeholder="0,00" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                    </div>
                    <div>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Disponibilidad</label>
                        <select name="disponibilidad" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?>">
                            <option value="disponible">Disponible</option>
                            <option value="no_disponible">No disponible</option>
                            <option value="descatalogado">Descatalogado</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="flex justify-end gap-2 mt-4">
                <button type="button" onclick="document.getElementById('prov-add-prod-global').classList.add('hidden')" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary">Cancelar</button>
                <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar producto</button>
            </div>
        </form>
        </div>
      </div>
    </div>

    <!-- Tabla -->
    <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
        <?php if (empty($rows)): ?>
            <p class="p-6 label-mono text-[10px] text-secondary">No hay productos con los filtros aplicados.</p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="border-b border-secondary/10 bg-neutral/40">
                        <?php
                        echo nx_th('proveedores_productos', 'producto',  'Producto');
                        echo nx_th('proveedores_productos', 'categoria', 'Categoría');
                        echo nx_th('proveedores_productos', 'proveedor', 'Proveedor');
                        echo nx_th('proveedores_productos', 'precio',    'Precio compra', 'text-right');
                        ?>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary font-normal hidden md:table-cell">Fecha precio</th>
                        <?php echo nx_th('proveedores_productos', 'disponibilidad', 'Disponibilidad'); ?>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary font-normal">Etiquetas</th>
                        <th class="px-4 py-3 text-right label-mono text-[10px] text-secondary font-normal">Acciones</th>
                    </tr></thead>
                    <tbody class="divide-y divide-secondary/5">
                        <?php
                        foreach ($rows as $r):
                            $__ppId2      = (int)$r['pp_id'];
                            $__fPrecio    = $fechaPrecios[$__ppId2] ?? '—';
                            $__alertaHtml = '';
                        ?>
                        <tr class="hover:bg-neutral/20 transition-colors">
                            <td class="px-4 py-3">
                                <p class="font-medium text-primary"><?php echo s((string)$r['prod_nombre']); ?></p>
                                <?php if ($r['codigo']??''): ?><p class="label-mono text-[9px] text-secondary"><?php echo s((string)$r['codigo']); ?></p><?php endif; ?>
                                <?php if ($r['favorito']): ?><span class="label-mono text-[8px] text-amber-600 inline-flex items-center gap-1"><i data-lucide="star" class="w-3 h-3"></i> favorito</span><?php endif; ?>
                            </td>
                            <td class="px-4 py-3 hidden lg:table-cell">
                                <?php if ($r['categoria']??''): ?>
                                <span class="inline-block px-2 py-0.5 rounded-full label-mono text-[9px] text-secondary bg-neutral"><?php echo s((string)$r['categoria']); ?></span>
                                <?php else: ?><span class="text-secondary/40 label-mono text-[9px]">—</span><?php endif; ?>
                            </td>
                            <td class="px-4 py-3">
                                <?php if ($r['prov_id'] !== null): ?>
                                <a hx-get="router.php?view=proveedores_perfil&id=<?php echo (int)$r['prov_id']; ?>" hx-target="#main-content"
                                   class="text-tertiary underline cursor-pointer label-mono text-[10px]" hx-push-url="true"><?php echo s((string)$r['prov_nombre']); ?></a>
                                <?php else: ?>
                                <span class="inline-block px-2 py-0.5 rounded-full label-mono text-[9px] text-amber-700 bg-amber-500/10">Sin proveedor</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-right font-mono text-primary whitespace-nowrap">
                                <?php echo $r['precio_compra'] !== null ? number_format((float)$r['precio_compra'],2,',','.') . ' ' . s($r['moneda']) : '—'; ?>
                                <?php echo $__alertaHtml; ?>
                            </td>
                            <td class="px-4 py-3 text-secondary label-mono text-[10px] hidden md:table-cell"><?php echo $__fPrecio; ?></td>
                            <td class="px-4 py-3">
                                <?php if ($r['pp_id'] !== null): ?>
                                <span class="inline-block px-2 py-0.5 rounded-full label-mono text-[9px] <?php echo $dispColors[$r['disponibilidad']] ?? ''; ?>">
                                    <?php echo $dispLabels[$r['disponibilidad']] ?? s((string)$r['disponibilidad']); ?>
                                </span>
                                <?php else: ?><span class="text-secondary/40 label-mono text-[9px]">—</span><?php endif; ?>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap items-center gap-1">
                                    <?php
                                    $__misEtq = $prodEtq[(int)$r['prod_id']] ?? [];
                                    foreach ($etiquetas as $et) {
                                        if (in_array((int)$et['id'], $__misEtq, true)) {
                                            echo '<span class="inline-block px-1.5 py-0.5 rounded-full label-mono text-[9px] ' . s((string)$et['color_class']) . '">' . s((string)$et['nombre']) . '</span>';
                                        }
                                    }
                                    ?>
                                    <button type="button" class="prov-prod-etq-btn px-1.5 py-0.5 rounded-xs border border-dashed border-secondary/30 text-secondary label-mono text-[9px]"
                                            data-prod-id="<?php echo (int)$r['prod_id']; ?>"
                                            data-prod-nombre="<?php echo s((string)$r['prod_nombre']); ?>"
                                            data-etqs="<?php echo s(implode(',', $__misEtq)); ?>"
                                            title="Editar etiquetas del producto"><i data-lucide="tag" class="w-3 h-3"></i></button>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <?php if ($r['pp_id'] === null): ?>
                                <button type="button"
                                        onclick="document.getElementById('prov-add-prod-id').value='<?php echo (int)$r['prod_id']; ?>';var f=document.getElementById('prov-add-prod-global');f.querySelector('[name=producto_nombre]').value='<?php echo s((string)$r['prod_nombre']); ?>';f.classList.remove('hidden');f.querySelector('[name=proveedor_id]').focus();f.scrollIntoView({behavior:'smooth',block:'center'});"
                                        class="px-2 py-0.5 rounded-xs border border-tertiary/30 text-tertiary label-mono text-[9px] inline-flex items-center gap-1"><i data-lucide="plus" class="w-3 h-3"></i> Enlazar proveedor</button>
                                <?php else: ?>
                                <button type="button"
                                        onclick="provOpenUpdatePrecio(<?php echo $__ppId2; ?>, <?php echo s(json_encode((string)$r['prod_nombre'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>, <?php echo json_encode($r['precio_compra'] !== null ? (float)$r['precio_compra'] : null); ?>, <?php echo s(json_encode((string)($r['moneda'] ?: 'EUR'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>)"
                                        class="px-2 py-0.5 rounded-xs border border-tertiary/30 text-tertiary label-mono text-[9px] mr-1">Actualizar precio</button>
                                <button type="button"
                                        onclick="provAbrirHistorial(<?php echo $__ppId2; ?>, <?php echo s(json_encode((string)$r['prod_nombre'] . ' · ' . (string)$r['prov_nombre'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>)"
                                        class="px-2 py-0.5 rounded-xs border border-secondary/20 text-secondary label-mono text-[9px] mr-1 inline-flex items-center gap-1"><i data-lucide="line-chart" class="w-3 h-3"></i> Historial</button>
                                <form hx-post="<?php echo $baseUrl.'&action=toggle_disponibilidad'; ?>" hx-target="#main-content" class="inline">
                                    <input type="hidden" name="pp_id" value="<?php echo (int)$r['pp_id']; ?>">
                                    <input type="hidden" name="disponibilidad" value="<?php echo $r['disponibilidad']==='disponible'?'no_disponible':'disponible'; ?>">
                                    <button class="px-2 py-0.5 rounded-xs border border-secondary/20 label-mono text-[9px] text-secondary mr-1 inline-flex items-center gap-1"><?php echo $r['disponibilidad']==='disponible'?'<i data-lucide="pause" class="w-3 h-3"></i> Pausar':'<i data-lucide="play" class="w-3 h-3"></i> Activar'; ?></button>
                                </form>
                                <form hx-post="<?php echo $baseUrl.'&action=delete_producto_rel'; ?>" hx-target="#main-content" hx-confirm="¿Eliminar esta relación proveedor-producto?" class="inline">
                                    <input type="hidden" name="pp_id" value="<?php echo (int)$r['pp_id']; ?>">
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
                <p class="label-mono text-[10px] text-secondary"><?php echo $total; ?> producto(s)-proveedor · Página <?php echo $page; ?> de <?php echo $pages; ?></p>
                <div class="flex gap-1">
                    <?php if ($page > 1): ?><a hx-get="<?php echo s(nx_qs('proveedores_productos', array_merge($qsActual, ['page' => $page - 1]))); ?>" hx-target="#main-content" hx-push-url="true" class="px-3 py-1 rounded-xs border border-secondary/20 label-mono text-[10px] cursor-pointer inline-flex items-center gap-1"><i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Ant.</a><?php endif; ?>
                    <?php if ($page < $pages): ?><a hx-get="<?php echo s(nx_qs('proveedores_productos', array_merge($qsActual, ['page' => $page + 1]))); ?>" hx-target="#main-content" hx-push-url="true" class="px-3 py-1 rounded-xs border border-secondary/20 label-mono text-[10px] cursor-pointer inline-flex items-center gap-1">Sig. <i data-lucide="chevron-right" class="w-3.5 h-3.5"></i></a><?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</div>

<!-- Modal etiquetas de producto -->
<div id="prov-prod-etq-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center">
    <div class="absolute inset-0 bg-black/40" onclick="document.getElementById('prov-prod-etq-modal').classList.add('hidden')"></div>
    <div class="relative bg-surface rounded-xl border border-secondary/15 shadow-xl w-full max-w-sm mx-4 p-6">
        <div class="flex items-center justify-between mb-4">
            <div>
                <h3 class="font-display font-bold text-primary uppercase text-sm inline-flex items-center gap-1"><i data-lucide="tag" class="w-3.5 h-3.5"></i> Etiquetas del producto</h3>
                <p id="prov-prod-etq-nombre" class="label-mono text-[10px] text-secondary mt-0.5"></p>
            </div>
            <button type="button" onclick="document.getElementById('prov-prod-etq-modal').classList.add('hidden')" class="text-secondary hover:text-primary text-lg leading-none"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div id="prov-prod-etq-lista" class="space-y-1.5 max-h-60 overflow-y-auto">
            <?php if (empty($etiquetas)): ?>
            <p class="label-mono text-[9px] text-secondary/70" data-prov-etq-empty>No hay etiquetas: créalas desde «Filtros → + Nueva etiqueta».</p>
            <?php endif; ?>
            <?php foreach ($etiquetas as $et): ?>
            <div class="prov-prod-etq-row flex items-center gap-1.5 hover:bg-neutral/40 rounded px-1.5 py-1" data-etq-id="<?php echo (int)$et['id']; ?>">
                <label class="flex items-center gap-2 cursor-pointer flex-1 min-w-0">
                    <input type="checkbox" class="prov-prod-etq-chk w-3.5 h-3.5 rounded border-secondary/30 shrink-0" value="<?php echo (int)$et['id']; ?>">
                    <span class="prov-prod-etq-label inline-block px-1.5 py-0.5 rounded-full label-mono text-[9px] truncate <?php echo s((string)$et['color_class']); ?>"><?php echo s((string)$et['nombre']); ?></span>
                </label>
                <button type="button" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?> prov-prod-etq-edit-btn shrink-0"
                        data-id="<?php echo (int)$et['id']; ?>" data-nombre="<?php echo s((string)$et['nombre']); ?>" data-color="<?php echo s((string)$et['color_class']); ?>"
                        title="Editar etiqueta"><i data-lucide="pencil" class="w-3 h-3"></i></button>
                <button type="button" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?> prov-prod-etq-del-btn shrink-0"
                        data-id="<?php echo (int)$et['id']; ?>" data-nombre="<?php echo s((string)$et['nombre']); ?>"
                        title="Eliminar etiqueta"><i data-lucide="trash-2" class="w-3 h-3"></i></button>
            </div>
            <?php endforeach; ?>
        </div>
        <div id="prov-prod-etq-editform" class="hidden mt-3 p-3 rounded-md border border-tertiary/30 bg-tertiary/5 space-y-2">
            <input type="hidden" id="prov-prod-etq-edit-id">
            <input type="text" id="prov-prod-etq-edit-nombre" maxlength="100" placeholder="Nombre..."
                   class="w-full bg-surface px-2 py-1.5 rounded-md text-xs border border-secondary/20">
            <div class="flex items-center gap-1.5">
                <select id="prov-prod-etq-edit-color" class="flex-1 bg-surface px-2 py-1.5 rounded-md text-xs border border-secondary/20">
                    <?php foreach (nx_color_palette() as $cls => $cname): ?>
                    <option value="<?php echo s($cls); ?>"><?php echo s($cname); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="button" id="prov-prod-etq-edit-cancel" class="px-2.5 py-1.5 rounded-md border border-secondary/20 text-secondary label-mono text-[9px]">Cancelar</button>
                <button type="button" id="prov-prod-etq-edit-save" class="px-2.5 py-1.5 rounded-md bg-tertiary text-white label-mono text-[9px]">Guardar</button>
            </div>
        </div>
        <div class="flex justify-end gap-2 mt-4">
            <button type="button" onclick="document.getElementById('prov-prod-etq-modal').classList.add('hidden')" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary">Cancelar</button>
            <button type="button" id="prov-prod-etq-guardar" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?>">Guardar etiquetas</button>
        </div>
    </div>
</div>

<!-- Modal Historial de Precios -->
<div id="prov-historial-modal" data-core-pines-modal-root="1" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="prov-hist-titulo" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog max-h-[90vh]">
        <header class="core-pines-modal__header flex items-center justify-between gap-3 px-6 py-4 border-b border-secondary/10 bg-neutral/20">
            <div>
                <p class="label-mono text-[9px] text-secondary uppercase font-semibold tracking-wide">Historial de Precios</p>
                <p id="prov-hist-titulo" class="text-lg font-display font-bold text-primary mt-1"></p>
            </div>
            <button type="button" aria-label="Cerrar historial" onclick="provCerrarHistorial()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </header>
        <div id="prov-hist-contenido" class="core-pines-modal__body p-6">
            <p class="label-mono text-[10px] text-secondary">Cargando...</p>
        </div>
    </section>
    </div>
</div>

<!-- Modal actualizar precio -->
<div id="prov-upd-precio-modal" data-core-pines-modal-root="1" hidden aria-hidden="true" class="core-pines-modal">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="prov-upd-precio-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog bg-surface rounded-xl border border-secondary/15 shadow-xl w-full max-w-sm mx-4 p-6">
        <header class="core-pines-modal__header flex items-center justify-between gap-3 mb-5">
            <div>
                <h3 id="prov-upd-precio-title" class="font-display font-bold text-primary uppercase text-sm">Actualizar precio</h3>
                <p id="prov-upd-prod-nombre" class="label-mono text-[10px] text-secondary mt-0.5"></p>
            </div>
            <button type="button" aria-label="Cerrar actualización de precio" onclick="provCloseUpdatePrecio()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </header>
        <form id="prov-upd-precio-form" class="core-pines-modal__form" hx-post="<?php echo $baseUrl . '&action=update_precio'; ?>" hx-target="#main-content">
            <input type="hidden" name="pp_id" id="prov-upd-pp-id">
            <div class="core-pines-modal__body space-y-4">
                <div>
                    <p class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Precio actual</p>
                    <p id="prov-upd-precio-actual" class="font-mono text-primary text-sm"></p>
                </div>
                <div>
                    <label for="prov-upd-nuevo-precio" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Nuevo precio (EUR) *</label>
                    <input type="number" name="nuevo_precio" id="prov-upd-nuevo-precio"
                           step="0.01" min="0" required
                           class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?>">
                </div>
            </div>
            <footer class="core-pines-modal__footer flex justify-end gap-2 mt-5 pt-3 border-t border-secondary/10">
                <button type="button" onclick="provCloseUpdatePrecio()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?> core-pines-modal__secondary-action">Cancelar</button>
                <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?> core-pines-modal__primary-action">Guardar cambio de precio</button>
            </footer>
        </form>
    </section>
    </div>
</div>

<script data-fragment-script="proveedores-productos-1">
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

(function() {
    if (!window.__provModalEsc) {
        window.__provModalEsc = true;
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                document.querySelectorAll('[data-prov-modal]').forEach(function (m) { m.classList.add('hidden'); });
            }
        });
    }
    // ── Editor de etiquetas de producto (delegado: sobrevive a swaps de HTMX) ──
    if (!window.__provProdEtqInit) {
        window.__provProdEtqInit = true;
        var etqProdActual = 0;
        document.addEventListener('click', function (e) {
            var btn = e.target.closest('.prov-prod-etq-btn');
            if (btn) {
                etqProdActual = parseInt(btn.dataset.prodId, 10);
                var modal = document.getElementById('prov-prod-etq-modal');
                if (!modal) return;
                document.getElementById('prov-prod-etq-nombre').textContent = btn.dataset.prodNombre || '';
                var activas = (btn.dataset.etqs || '').split(',').filter(Boolean);
                modal.querySelectorAll('.prov-prod-etq-chk').forEach(function (chk) {
                    chk.checked = activas.indexOf(chk.value) !== -1;
                });
                modal.classList.remove('hidden');
                return;
            }
            if (e.target.closest('#prov-prod-etq-guardar')) {
                var modal2 = document.getElementById('prov-prod-etq-modal');
                var fd = new FormData();
                fd.append('producto_id', etqProdActual);
                modal2.querySelectorAll('.prov-prod-etq-chk:checked').forEach(function (chk) {
                    fd.append('etiquetas[]', chk.value);
                });
                fetch('router.php?view=proveedores_productos&action=producto_etiquetas_save', { method: 'POST', body: fd })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: d.message || d.error || 'Hecho', type: d.ok ? 'success' : 'error' } }));
                        modal2.classList.add('hidden');
                        if (d.ok && window.htmx) htmx.ajax('GET', window.location.search.indexOf('view=') !== -1 ? 'router.php' + window.location.search : 'router.php?view=proveedores_productos', { target: '#main-content', swap: 'innerHTML' });
                    })
                    .catch(function (err) { alert('Error de red al guardar etiquetas: ' + (err && err.message ? err.message : err)); });
                return;
            }

            // Editar etiqueta (abre mini-formulario inline)
            var editBtn = e.target.closest('.prov-prod-etq-edit-btn');
            if (editBtn) {
                var ef = document.getElementById('prov-prod-etq-editform');
                document.getElementById('prov-prod-etq-edit-id').value = editBtn.dataset.id;
                document.getElementById('prov-prod-etq-edit-nombre').value = editBtn.dataset.nombre || '';
                document.getElementById('prov-prod-etq-edit-color').value = editBtn.dataset.color || '';
                ef.classList.remove('hidden');
                ef.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                return;
            }
            if (e.target.closest('#prov-prod-etq-edit-cancel')) {
                document.getElementById('prov-prod-etq-editform').classList.add('hidden');
                return;
            }
            if (e.target.closest('#prov-prod-etq-edit-save')) {
                var editId = document.getElementById('prov-prod-etq-edit-id').value;
                var editNombre = document.getElementById('prov-prod-etq-edit-nombre').value.trim();
                var editColor = document.getElementById('prov-prod-etq-edit-color').value;
                if (!editNombre) { alert('Escribe un nombre.'); return; }
                var fdE = new FormData();
                fdE.append('op', 'save');
                fdE.append('id', editId);
                fdE.append('nombre', editNombre);
                fdE.append('color_class', editColor);
                fetch('router.php?view=proveedores_productos&action=etiqueta_save', { method: 'POST', body: fdE })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: d.message || d.error || 'Hecho', type: d.ok ? 'success' : 'error' } }));
                        if (d.ok) {
                            var row = document.querySelector('.prov-prod-etq-row[data-etq-id="' + editId + '"]');
                            if (row) {
                                var lbl = row.querySelector('.prov-prod-etq-label');
                                lbl.textContent = editNombre;
                                lbl.className = 'prov-prod-etq-label inline-block px-1.5 py-0.5 rounded-full label-mono text-[9px] truncate ' + editColor;
                                var eb = row.querySelector('.prov-prod-etq-edit-btn');
                                eb.dataset.nombre = editNombre;
                                eb.dataset.color = editColor;
                                var db = row.querySelector('.prov-prod-etq-del-btn');
                                if (db) db.dataset.nombre = editNombre;
                            }
                            document.getElementById('prov-prod-etq-editform').classList.add('hidden');
                        }
                    })
                    .catch(function (err) { alert('Error de red al editar la etiqueta: ' + (err && err.message ? err.message : err)); });
                return;
            }

            // Eliminar etiqueta
            var delBtn = e.target.closest('.prov-prod-etq-del-btn');
            if (delBtn) {
                if (!delBtn.dataset.nxConfirmed) {
                nxConfirm('¿Eliminar la etiqueta «' + (delBtn.dataset.nombre || '') + '»? Se quitará de todos los productos que la tengan asignada.', { tone: 'danger' }).then(function (ok) { if (!ok) return; delBtn.dataset.nxConfirmed = '1'; delBtn.click(); delete delBtn.dataset.nxConfirmed; });
                return;
            }
                var fdD = new FormData();
                fdD.append('op', 'delete');
                fdD.append('id', delBtn.dataset.id);
                fetch('router.php?view=proveedores_productos&action=etiqueta_save', { method: 'POST', body: fdD })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        window.dispatchEvent(new CustomEvent('cp-toast', { detail: { msg: d.message || d.error || 'Hecho', type: d.ok ? 'success' : 'error' } }));
                        if (d.ok) {
                            var row = document.querySelector('.prov-prod-etq-row[data-etq-id="' + delBtn.dataset.id + '"]');
                            if (row) row.remove();
                            document.getElementById('prov-prod-etq-editform').classList.add('hidden');
                            var lista = document.getElementById('prov-prod-etq-lista');
                            if (lista && !lista.querySelector('.prov-prod-etq-row')) {
                                var p = document.createElement('p');
                                p.className = 'label-mono text-[9px] text-secondary/70';
                                p.textContent = 'No hay etiquetas: créalas desde «Filtros → + Nueva etiqueta».';
                                lista.appendChild(p);
                            }
                        }
                    })
                    .catch(function (err) { alert('Error de red al eliminar la etiqueta: ' + (err && err.message ? err.message : err)); });
                return;
            }
        });
    }

    // Historial precargado desde PHP — sin ninguna llamada al router
    var HIST = <?php echo json_encode($historialJson, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE); ?>;

    function fmt2(n) { return n.toFixed(2).replace('.', ','); }
    function fmtFecha(s) {
        var d = new Date(s.replace(' ', 'T'));
        if (isNaN(d)) return s;
        return ('0'+d.getDate()).slice(-2)+'/'+('0'+(d.getMonth()+1)).slice(-2)+'/'+d.getFullYear()+' '+('0'+d.getHours()).slice(-2)+':'+('0'+d.getMinutes()).slice(-2);
    }

    function historyText(tag, classes, value) {
        var node = document.createElement(tag);
        if (classes) node.className = classes;
        node.textContent = value == null ? '' : String(value);
        return node;
    }

    function renderHistorial(ppId) {
        var rows = HIST[ppId] || [];
        if (!rows.length) {
            return historyText('p', 'label-mono text-[10px] text-secondary italic py-6 text-center', 'Sin registros de precio. Actualiza el precio para iniciar el historial.');
        }
        var wrapper = document.createElement('div');
        wrapper.className = 'overflow-x-auto';
        var table = document.createElement('table');
        table.className = 'w-full text-xs';
        var thead = document.createElement('thead');
        var heading = document.createElement('tr');
        heading.className = 'border-b border-secondary/10 bg-neutral/30';
        [['Fecha', 'text-left'], ['Precio anterior', 'text-right'], ['Precio nuevo', 'text-right'], ['Variación', 'text-right'], ['Usuario', 'text-left']].forEach(function(item) {
            heading.appendChild(historyText('th', 'px-3 py-2 ' + item[1] + ' label-mono text-[9px] text-secondary font-normal', item[0]));
        });
        thead.appendChild(heading);
        table.appendChild(thead);
        var tbody = document.createElement('tbody');
        tbody.className = 'divide-y divide-secondary/5';

        for (var i = 0; i < rows.length; i++) {
            var r = rows[i];
            var mon = r.m || 'EUR';
            var nuevo = parseFloat(r.p);
            var ant = r.a;
            var variation;
            var previous;

            if (ant !== null && ant !== undefined) {
                ant = parseFloat(ant);
                var diff = nuevo - ant;
                var pct = ant > 0 ? (diff / ant * 100) : 0;
                var sign = diff >= 0 ? '+' : '';
                if (diff > 0.001) {
                    variation = historyText('span', 'font-semibold', '↑ ' + sign + pct.toFixed(1).replace('.',',') + '% (' + sign + fmt2(diff) + ' ' + mon + ')');
                    variation.setAttribute('data-ds-accent', 'danger');
                    variation.setAttribute('data-ds-accent-role', 'text');
                } else if (diff < -0.001) {
                    variation = historyText('span', 'font-semibold', '↓ ' + pct.toFixed(1).replace('.',',') + '% (' + fmt2(diff) + ' ' + mon + ')');
                    variation.setAttribute('data-ds-accent', 'success');
                    variation.setAttribute('data-ds-accent-role', 'text');
                } else {
                    variation = historyText('span', 'text-secondary label-mono text-[9px]', 'Sin cambio');
                }
                previous = fmt2(ant) + ' ' + mon;
            } else {
                variation = historyText('span', 'text-secondary/50 text-xs italic', 'Registro inicial');
                previous = '—';
            }

            var row = document.createElement('tr');
            row.className = 'hover:bg-neutral/20';
            row.appendChild(historyText('td', 'px-3 py-2 label-mono text-secondary whitespace-nowrap text-[10px]', fmtFecha(r.f)));
            row.appendChild(historyText('td', 'px-3 py-2 text-right font-mono text-secondary', previous));
            row.appendChild(historyText('td', 'px-3 py-2 text-right font-mono text-primary font-semibold', fmt2(nuevo) + ' ' + mon));
            var variationCell = document.createElement('td');
            variationCell.className = 'px-3 py-2 text-right whitespace-nowrap';
            variationCell.appendChild(variation);
            row.appendChild(variationCell);
            row.appendChild(historyText('td', 'px-3 py-2 label-mono text-secondary text-[10px]', r.u || '—'));
            tbody.appendChild(row);
        }
        table.appendChild(tbody);
        wrapper.appendChild(table);
        return wrapper;
    }

    window.provAbrirHistorial = function(ppId, titulo) {
        var modal = document.getElementById('prov-historial-modal');
        var tit   = document.getElementById('prov-hist-titulo');
        var cont  = document.getElementById('prov-hist-contenido');
        if (tit)  tit.textContent = titulo || '';
        if (cont) cont.replaceChildren(renderHistorial(ppId));
        if (modal) window.CorePines.openModal(modal, { initialFocus: '[aria-label="Cerrar historial"]' });
    };

    window.provCerrarHistorial = function() {
        var modal = document.getElementById('prov-historial-modal');
        if (modal) window.CorePines.closeModal(modal);
    };

    window.provOpenUpdatePrecio = function(ppId, nombre, precioActual, moneda) {
        document.getElementById('prov-upd-pp-id').value              = ppId;
        document.getElementById('prov-upd-prod-nombre').textContent  = nombre;
        document.getElementById('prov-upd-precio-actual').textContent = precioActual !== null
            ? parseFloat(precioActual).toFixed(2).replace('.', ',') + ' ' + moneda : '—';
        document.getElementById('prov-upd-nuevo-precio').value       = precioActual !== null ? parseFloat(precioActual).toFixed(2) : '';
        window.CorePines.openModal('prov-upd-precio-modal', { initialFocus: '#prov-upd-nuevo-precio' });
        sessionStorage.setItem('prov_hist_after_update', ppId + '|' + (nombre || ''));
    };

    window.provCloseUpdatePrecio = function() {
        window.CorePines.closeModal('prov-upd-precio-modal');
    };

    // Tras guardar precio, la página recarga vía HTMX — auto-abrir historial del producto actualizado
    (function() {
        var pending = sessionStorage.getItem('prov_hist_after_update');
        if (pending) {
            sessionStorage.removeItem('prov_hist_after_update');
            var parts  = pending.split('|');
            var ppId   = parseInt(parts[0], 10);
            var titulo = parts.slice(1).join('|');
            if (ppId > 0) setTimeout(function() { provAbrirHistorial(ppId, titulo); }, 150);
        }
    })();
})();
</script>

<?php require_once __DIR__ . '/../includes/ui_enter_tab.php'; prov_enter_tab_js(); ?>
