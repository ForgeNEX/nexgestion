<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../includes/alert_helper.php';
require_once dirname(__DIR__, 2) . '/proveedores/includes/ui_toolbar.php';
$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;

// ── Filtros (con filtros guardados) ─────────────────────────────────────────
nx_toolbar_apply_saved($pdo, 'inv_alertas');
$search    = trim($_GET['search'] ?? '');
$fTipo     = trim($_GET['tipo'] ?? '');
$fResuelta = trim($_GET['resuelta'] ?? '0'); // '0' activas (defecto) | '1' resueltas | '' todas
$fProv     = (int)($_GET['proveedor_id'] ?? 0);
$hlAlerta  = (int)($_GET['alerta_id'] ?? 0); // resaltado desde el detalle de pedido

// KPIs
$kpiBajoMin = $kpiAgotado = $kpiUltimos7d = 0;
try {
    $st = $pdo->query("SELECT COUNT(*) FROM inv_alertas WHERE resuelta=0 AND tipo='bajo_minimo'"); $kpiBajoMin  = (int)$st->fetchColumn();
    $st = $pdo->query("SELECT COUNT(*) FROM inv_alertas WHERE resuelta=0 AND tipo='agotado'");    $kpiAgotado  = (int)$st->fetchColumn();
    $f7 = date('Y-m-d', strtotime('-7 days'));
    $st = $pdo->prepare('SELECT COUNT(*) FROM inv_alertas WHERE created_at >= ? AND resuelta=0'); $st->execute([$f7]); $kpiUltimos7d = (int)$st->fetchColumn();
} catch (Throwable $e) {}

// Proveedores para el filtro
$proveedores = [];
try { $proveedores = $pdo->query("SELECT id, nombre FROM prov_proveedores WHERE estado='activo' ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}

// ── WHERE ───────────────────────────────────────────────────────────────────
$where  = [];
$params = [];
if ($fResuelta !== '') { $where[] = 'a.resuelta = ?'; $params[] = (int)$fResuelta; }
if ($fTipo !== '' && in_array($fTipo, ['bajo_minimo', 'agotado'], true)) { $where[] = 'a.tipo = ?'; $params[] = $fTipo; }
if ($search !== '') { $like = "%{$search}%"; $where[] = '(p.nombre LIKE ? OR p.codigo LIKE ?)'; array_push($params, $like, $like); }
if ($fProv > 0) { $where[] = 's.proveedor_habitual_id = ?'; $params[] = $fProv; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// Alertas (filtradas)
$alertas = [];
$sqlBase = "SELECT a.id, a.tipo, a.stock_en_alerta, a.created_at, a.pedido_borrador_id, a.resuelta,
                p.id AS prod_id, p.nombre AS prod_nombre, p.codigo,
                COALESCE(s.stock_actual,0) AS stock_actual,
                COALESCE(s.stock_minimo,0) AS stock_minimo,
                s.proveedor_habitual_id,
                pv.nombre AS prov_nombre,
                pb.numero_pedido AS borrador_num, pb.estado AS borrador_estado,
                %ULTPED%
         FROM inv_alertas a
         JOIN prov_productos p ON p.id = a.producto_id
         LEFT JOIN inv_stock s ON s.producto_id = p.id
         LEFT JOIN prov_proveedores pv ON pv.id = s.proveedor_habitual_id
         LEFT JOIN prov_pedidos pb ON pb.id = a.pedido_borrador_id
         %JOINULT%
         {$whereSql}
         ORDER BY a.resuelta ASC, a.tipo DESC, a.created_at DESC
         LIMIT 200";
try {
    $st = $pdo->prepare(str_replace(
        ['%ULTPED%', '%JOINULT%'],
        ["ult_ped.numero_pedido AS ult_num_ped, ult_ped.fecha_pedido AS ult_fecha_ped, COALESCE(ult_ped.factura_estado,'sin_factura') AS ult_factura_estado",
         "LEFT JOIN (SELECT pl.producto_id, ped.numero_pedido, ped.fecha_pedido, COALESCE(ped.factura_estado,'sin_factura') AS factura_estado,
                            ROW_NUMBER() OVER (PARTITION BY pl.producto_id ORDER BY ped.fecha_pedido DESC) AS rn
                     FROM prov_pedido_lineas pl JOIN prov_pedidos ped ON ped.id = pl.pedido_id) ult_ped
              ON ult_ped.producto_id = p.id AND ult_ped.rn = 1"],
        $sqlBase
    ));
    $st->execute($params);
    $alertas = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    // Fallback sin ROW_NUMBER para SQLite < 3.25
    try {
        $st = $pdo->prepare(str_replace(
            ['%ULTPED%', '%JOINULT%'],
            ["NULL AS ult_num_ped, NULL AS ult_fecha_ped, 'sin_factura' AS ult_factura_estado", ''],
            $sqlBase
        ));
        $st->execute($params);
        $alertas = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e2) {}
}

// Historial resueltas (solo cuando se ven las activas)
$historial = [];
if ($fResuelta === '0') {
    try {
        $st = $pdo->query(
            "SELECT a.id, a.tipo, a.stock_en_alerta, a.created_at, p.nombre AS prod_nombre
             FROM inv_alertas a JOIN prov_productos p ON p.id=a.producto_id
             WHERE a.resuelta=1
             ORDER BY a.created_at DESC LIMIT 30"
        );
        $historial = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}
}

$facturaLabels = ['sin_factura'=>'Sin factura','factura_pendiente'=>'Pendiente','factura_recibida'=>'Recibida','conciliada'=>'Conciliada'];
$facturaClases = ['sin_factura'=>'text-secondary bg-neutral','factura_pendiente'=>'text-amber-700 bg-amber-500/10','factura_recibida'=>'text-blue-700 bg-blue-500/10','conciliada'=>'text-emerald-700 bg-emerald-500/10'];
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Alertas de Stock';
    $moduleHeroDescription = 'Gestión operativa de Alertas de Stock.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div data-module-root="inventario" class="space-y-5 p-4">

<?php if ($flash): ?>
<div class="rounded-md px-4 py-2.5 text-sm <?php echo ($flash['ok']??false)?'text-emerald-700 bg-emerald-500/10 border border-emerald-500/20':'text-red-700 bg-red-500/10 border border-red-500/20'; ?>">
    <?php echo htmlspecialchars($flash['ok']?($flash['message']??'OK'):($flash['error']??'Error'), ENT_QUOTES); ?>
</div>
<?php endif; ?>

<!-- Header -->

<!-- KPIs (clicables → lista filtrada) -->
<div class="grid grid-cols-3 gap-3">
    <a hx-get="<?php echo s(nx_qs('inventario_alertas', ['tipo' => 'bajo_minimo', 'resuelta' => '0'])); ?>" hx-target="#main-content" hx-push-url="true"
       class="rounded-md border border-amber-500/20 bg-amber-500/5 px-4 py-3 cursor-pointer hover:border-amber-500/50 transition-colors block">
        <p class="label-mono text-[10px] text-amber-700 uppercase tracking-[0.16em]">Bajo mínimo</p>
        <p class="text-3xl font-display font-bold text-amber-700 mt-1"><?php echo $kpiBajoMin; ?></p>
    </a>
    <a hx-get="<?php echo s(nx_qs('inventario_alertas', ['tipo' => 'agotado', 'resuelta' => '0'])); ?>" hx-target="#main-content" hx-push-url="true"
       class="rounded-md border border-red-500/20 bg-red-500/5 px-4 py-3 cursor-pointer hover:border-red-500/50 transition-colors block">
        <p class="label-mono text-[10px] text-red-700 uppercase tracking-[0.16em]">Agotados</p>
        <p class="text-3xl font-display font-bold text-red-700 mt-1"><?php echo $kpiAgotado; ?></p>
    </a>
    <div class="rounded-md border border-secondary/15 bg-surface px-4 py-3">
        <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Nuevas (7 días)</p>
        <p class="text-3xl font-display font-bold text-primary mt-1"><?php echo $kpiUltimos7d; ?></p>
    </div>
</div>

<!-- ── Barra unificada ──────────────────────────────────────────────────────── -->
<?php
nx_toolbar([
    'id'     => 'inv-alertas',
    'view'   => 'inventario_alertas',
    'vista'  => 'inv_alertas',
    'keep'   => ['resuelta' => $fResuelta],
    'search' => ['name' => 'search', 'value' => $search, 'placeholder' => 'Buscar producto o código...'],
    'fields' => [
        ['type' => 'select', 'name' => 'tipo', 'label' => 'Tipo de alerta', 'value' => $fTipo,
         'options' => [
             ['value' => 'bajo_minimo', 'label' => 'Bajo mínimo', 'count' => $kpiBajoMin],
             ['value' => 'agotado',     'label' => 'Agotado',     'count' => $kpiAgotado],
         ], 'all_label' => 'Todos los tipos'],
        ['type' => 'select', 'name' => 'proveedor_id', 'label' => 'Proveedor habitual', 'value' => $fProv > 0 ? (string)$fProv : '',
         'options' => array_map(fn($p) => ['value' => (string)$p['id'], 'label' => $p['nombre']], $proveedores), 'all_label' => 'Todos los proveedores'],
    ],
    'export'  => null,
    'primary' => null,
    'extra'   => '<div class="flex rounded-md overflow-hidden border border-secondary/20 label-mono text-[10px]">'
        . '<a hx-get="' . s(nx_qs('inventario_alertas', ['resuelta' => '0', 'tipo' => $fTipo])) . '" hx-target="#main-content" hx-push-url="true" class="px-3 py-2 cursor-pointer ' . ($fResuelta === '0' ? 'bg-tertiary text-white' : 'bg-neutral text-secondary') . '">Sin resolver</a>'
        . '<a hx-get="' . s(nx_qs('inventario_alertas', ['resuelta' => '1', 'tipo' => $fTipo])) . '" hx-target="#main-content" hx-push-url="true" class="px-3 py-2 cursor-pointer ' . ($fResuelta === '1' ? 'bg-tertiary text-white' : 'bg-neutral text-secondary') . '">Resueltas</a>'
        . '<a hx-get="' . s(nx_qs('inventario_alertas', ['resuelta' => '', 'tipo' => $fTipo])) . '" hx-target="#main-content" hx-push-url="true" class="px-3 py-2 cursor-pointer ' . ($fResuelta === '' ? 'bg-tertiary text-white' : 'bg-neutral text-secondary') . '">Todas</a>'
        . '</div>',
]);
?>

<!-- Tabla de alertas -->
<div class="rounded-md border border-secondary/15 bg-surface overflow-hidden">
    <div class="px-4 py-3 border-b border-secondary/10">
        <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">
            <?php echo $fResuelta === '1' ? 'Alertas resueltas' : ($fResuelta === '' ? 'Todas las alertas' : 'Alertas activas'); ?>
            (<?php echo count($alertas); ?>)
        </p>
    </div>
    <?php if (empty($alertas)): ?>
    <div class="px-4 py-8 text-center">
        <p class="text-emerald-700 text-sm font-medium">No hay alertas que coincidan con los filtros.</p>
        <p class="text-secondary text-xs mt-1">Todos los productos filtrados están en stock normal.</p>
    </div>
    <?php else: ?>
    <div class="overflow-x-auto">
    <table class="w-full text-xs">
        <thead><tr class="bg-neutral/30">
            <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary font-normal">Producto</th>
            <th class="px-3 py-2 text-center label-mono text-[9px] text-secondary font-normal">Tipo</th>
            <th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">Stock actual</th>
            <th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">Mínimo</th>
            <th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">Diferencia</th>
            <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary font-normal">Proveedor habitual</th>
            <th class="px-3 py-2 text-center label-mono text-[9px] text-secondary font-normal">Último pedido</th>
            <th class="px-3 py-2 text-center label-mono text-[9px] text-secondary font-normal">Pedido vinculado</th>
            <th class="px-3 py-2 text-center label-mono text-[9px] text-secondary font-normal">Acciones</th>
        </tr></thead>
        <tbody class="divide-y divide-secondary/5">
        <?php foreach ($alertas as $al): ?>
        <?php
        $actual = (float)$al['stock_actual'];
        $minimo = (float)$al['stock_minimo'];
        $dif    = $actual - $minimo;
        $tipoCls   = $al['tipo'] === 'agotado' ? 'text-red-700 bg-red-500/10' : 'text-amber-700 bg-amber-500/10';
        $tipoLabel = $al['tipo'] === 'agotado' ? 'Agotado' : 'Bajo mínimo';
        $feCls     = $facturaClases[$al['ult_factura_estado']] ?? 'text-secondary bg-neutral';
        $esResuelta = (int)$al['resuelta'] === 1;
        $hl = $hlAlerta === (int)$al['id'] ? 'ring-2 ring-tertiary/60 bg-tertiary/5' : '';
        ?>
        <tr class="<?php echo $hl; ?> <?php echo $esResuelta ? 'opacity-60' : ''; ?>">
            <td class="px-3 py-2">
                <p class="font-medium text-primary"><?php echo htmlspecialchars($al['prod_nombre'], ENT_QUOTES); ?>
                <?php if ($hl): ?><span class="ml-1 label-mono text-[8px] px-1.5 py-0.5 rounded-full bg-tertiary text-white">alerta #<?php echo (int)$al['id']; ?></span><?php endif; ?></p>
                <p class="label-mono text-[9px] text-secondary"><?php echo htmlspecialchars($al['codigo'] ?? '', ENT_QUOTES); ?></p>
            </td>
            <td class="px-3 py-2 text-center">
                <span class="inline-flex items-center px-2 py-0.5 rounded text-[9px] font-medium <?php echo $tipoCls; ?>"><?php echo $tipoLabel; ?></span>
                <?php if ($esResuelta): ?><span class="block label-mono text-[8px] text-emerald-700 mt-0.5">✓ resuelta</span><?php endif; ?>
            </td>
            <td class="px-3 py-2 text-right font-medium <?php echo $actual <= 0 ? 'text-red-700' : 'text-amber-700'; ?>"><?php echo number_format($actual,2,',','.'); ?></td>
            <td class="px-3 py-2 text-right text-secondary"><?php echo number_format($minimo,2,',','.'); ?></td>
            <td class="px-3 py-2 text-right text-red-700 font-medium"><?php echo number_format($dif,2,',','.'); ?></td>
            <td class="px-3 py-2">
                <?php if ($al['prov_nombre']): ?>
                <a hx-get="router.php?view=proveedores_perfil&id=<?php echo (int)$al['proveedor_habitual_id']; ?>" hx-target="#main-content" hx-push-url="true"
                   class="text-tertiary underline cursor-pointer"><?php echo htmlspecialchars($al['prov_nombre'], ENT_QUOTES); ?></a>
                <?php else: ?>
                <span class="text-secondary italic text-[9px]">Sin proveedor habitual</span>
                <?php endif; ?>
            </td>
            <td class="px-3 py-2 text-center">
                <?php if ($al['ult_num_ped']): ?>
                <p class="label-mono text-[9px]"><?php echo htmlspecialchars($al['ult_num_ped'], ENT_QUOTES); ?></p>
                <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[9px] font-medium <?php echo $feCls; ?>"><?php echo $facturaLabels[$al['ult_factura_estado']] ?? ''; ?></span>
                <?php else: ?>
                <span class="text-secondary text-[9px]">—</span>
                <?php endif; ?>
            </td>
            <td class="px-3 py-2 text-center">
                <?php if (!empty($al['borrador_num']) && ($al['borrador_estado'] ?? '') !== 'cancelado'): ?>
                <a hx-get="router.php?view=proveedores_pedidos&subview=detalle&pedido_id=<?php echo (int)$al['pedido_borrador_id']; ?>" hx-target="#main-content" hx-push-url="true"
                   class="inline-flex flex-col items-center px-2 py-1 rounded border border-tertiary/30 text-tertiary text-[9px] cursor-pointer"
                   title="Generado desde esta alerta — se gestiona en Proveedores · Pedidos">
                    <span class="label-mono"><?php echo htmlspecialchars($al['borrador_num'], ENT_QUOTES); ?></span>
                    <span class="text-[8px] opacity-80">(<?php echo htmlspecialchars((string)$al['borrador_estado'], ENT_QUOTES); ?>) Ver pedido →</span>
                </a>
                <?php else: ?>
                <span class="text-secondary text-[9px]">—</span>
                <?php endif; ?>
            </td>
            <td class="px-3 py-2">
                <div class="flex items-center gap-1 justify-center">
                    <?php if (!$esResuelta): ?>
                        <?php if (empty($al['borrador_num']) || ($al['borrador_estado'] ?? '') === 'cancelado'): ?>
                        <form hx-post="router.php?view=inventario_alertas&action=alerta_crear_pedido" hx-target="#main-content"
                              hx-confirm="Se creará un borrador de pedido de reposición para el proveedor habitual agrupando los productos en alerta (cantidad hasta el stock máximo). ¿Continuar?" class="inline">
                            <input type="hidden" name="alerta_id" value="<?php echo (int)$al['id']; ?>">
                            <button type="submit" class="px-2 py-1 rounded border border-emerald-500/30 text-emerald-700 text-[9px]" title="Genera un borrador; el pedido se gestiona en Proveedores · Pedidos">
                                + Pedido
                            </button>
                        </form>
                        <?php endif; ?>
                        <form hx-post="router.php?view=inventario_alertas&action=alerta_resolver" hx-target="#main-content"
                              hx-confirm="¿Marcar esta alerta como resuelta?" class="inline">
                            <input type="hidden" name="alerta_id" value="<?php echo (int)$al['id']; ?>">
                            <button type="submit" class="px-2 py-1 rounded border border-secondary/20 text-secondary text-[9px]" title="Marcar como resuelta">✓ Resolver</button>
                        </form>
                    <?php endif; ?>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

<!-- Historial resueltas (vista por defecto) -->
<?php if (!empty($historial)): ?>
<div class="rounded-md border border-secondary/15 bg-surface overflow-hidden">
    <div class="px-4 py-3 border-b border-secondary/10 flex items-center justify-between">
        <p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Historial de alertas resueltas (últimas 30)</p>
        <a hx-get="<?php echo s(nx_qs('inventario_alertas', ['resuelta' => '1'])); ?>" hx-target="#main-content" hx-push-url="true"
           class="label-mono text-[9px] text-tertiary underline cursor-pointer">Ver todas →</a>
    </div>
    <div class="overflow-x-auto">
    <table class="w-full text-xs">
        <thead><tr class="bg-neutral/30">
            <th class="px-3 py-2 text-left label-mono text-[9px] text-secondary font-normal">Producto</th>
            <th class="px-3 py-2 text-center label-mono text-[9px] text-secondary font-normal">Tipo</th>
            <th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">Stock en alerta</th>
            <th class="px-3 py-2 text-center label-mono text-[9px] text-secondary font-normal">Fecha</th>
        </tr></thead>
        <tbody class="divide-y divide-secondary/5">
        <?php foreach ($historial as $h): ?>
        <tr class="opacity-60">
            <td class="px-3 py-1.5 text-primary"><?php echo htmlspecialchars($h['prod_nombre'], ENT_QUOTES); ?></td>
            <td class="px-3 py-1.5 text-center"><span class="inline-flex items-center px-1.5 py-0.5 rounded text-[9px] text-secondary bg-neutral"><?php echo $h['tipo']==='agotado'?'Agotado':'Bajo mínimo'; ?></span></td>
            <td class="px-3 py-1.5 text-right text-secondary"><?php echo number_format((float)$h['stock_en_alerta'],2,',','.'); ?></td>
            <td class="px-3 py-1.5 text-center text-secondary"><?php echo substr($h['created_at'],0,10); ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php endif; ?>

</div>
