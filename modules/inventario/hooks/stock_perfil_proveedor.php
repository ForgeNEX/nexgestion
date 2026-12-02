<?php
/**
 * Hook: inv_stock_perfil_proveedor
 * Inyecta stock actual por producto en la pestaña Productos del perfil de proveedor.
 * Anchor: proveedores.perfil.tab.productos
 */
return static function (mixed $context = null): void {
    $pdo = null;
    if (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
        $pdo = $GLOBALS['pdo'];
    } else {
        $dbPath = dirname(__DIR__, 3) . '/db.php';
        if (is_file($dbPath)) {
            require_once $dbPath;
            if (isset($pdo) && $pdo instanceof PDO) { $GLOBALS['pdo'] = $pdo; }
        }
    }
    if (!($pdo instanceof PDO)) return;
    try { $pdo->query('SELECT 1 FROM inv_stock LIMIT 1'); } catch (Throwable $e) { return; }

    $proveedorId = is_array($context) ? (int)($context['proveedor_id'] ?? 0) : 0;
    if ($proveedorId <= 0) return;

    $productos = [];
    try {
        $st = $pdo->prepare(
            'SELECT p.id, p.nombre, p.codigo, COALESCE(s.stock_actual,0) AS stock_actual,
                    COALESCE(s.stock_minimo,0) AS stock_minimo, s.id AS stock_id
             FROM prov_proveedor_producto pp
             JOIN prov_productos p ON p.id = pp.producto_id
             LEFT JOIN inv_stock s ON s.producto_id = p.id
             WHERE pp.proveedor_id = ? AND p.activo = 1
             ORDER BY p.nombre ASC'
        );
        $st->execute([$proveedorId]);
        $productos = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { return; }

    if (empty($productos)) return;

    echo '<div class="mt-4 rounded-md border border-secondary/15 overflow-hidden">';
    echo '<div class="px-3 py-2 bg-neutral/30 border-b border-secondary/10"><p class="label-mono text-[9px] text-secondary uppercase tracking-[0.16em]">Stock actual (Inventario)</p></div>';
    echo '<table class="w-full text-xs"><thead><tr class="bg-neutral/20">';
    echo '<th class="px-3 py-1.5 text-left label-mono text-[9px] text-secondary font-normal">Producto</th>';
    echo '<th class="px-3 py-1.5 text-right label-mono text-[9px] text-secondary font-normal">Stock actual</th>';
    echo '<th class="px-3 py-1.5 text-right label-mono text-[9px] text-secondary font-normal">Mínimo</th>';
    echo '<th class="px-3 py-1.5 text-center label-mono text-[9px] text-secondary font-normal">Estado</th>';
    echo '<th class="px-3 py-1.5 text-center label-mono text-[9px] text-secondary font-normal"></th>';
    echo '</tr></thead><tbody class="divide-y divide-secondary/5">';

    foreach ($productos as $prod) {
        $actual = (float)$prod['stock_actual'];
        $min    = (float)$prod['stock_minimo'];
        $cls    = $actual <= 0 ? 'text-red-700' : ($min > 0 && $actual <= $min ? 'text-amber-700' : 'text-emerald-700');
        $badge  = $actual <= 0
            ? '<span class="px-1.5 py-0.5 rounded text-[9px] text-red-700 bg-red-500/10">Agotado</span>'
            : ($min > 0 && $actual <= $min
                ? '<span class="px-1.5 py-0.5 rounded text-[9px] text-amber-700 bg-amber-500/10">Bajo mínimo</span>'
                : '<span class="px-1.5 py-0.5 rounded text-[9px] text-emerald-700 bg-emerald-500/10">Normal</span>');

        echo '<tr>';
        echo '<td class="px-3 py-1.5 text-primary">' . htmlspecialchars(mb_substr($prod['nombre'], 0, 30), ENT_QUOTES) . '</td>';
        echo '<td class="px-3 py-1.5 text-right font-medium ' . $cls . '">' . number_format($actual, 2, ',', '.') . '</td>';
        echo '<td class="px-3 py-1.5 text-right text-secondary">' . number_format($min, 2, ',', '.') . '</td>';
        echo '<td class="px-3 py-1.5 text-center">' . $badge . '</td>';
        echo '<td class="px-3 py-1.5 text-center">';
        if (!$prod['stock_id']) {
            echo '<a hx-get="router.php?view=inventario_panel" hx-target="#main-content" class="text-[9px] text-tertiary underline cursor-pointer">Inicializar stock</a>';
        }
        echo '</td>';
        echo '</tr>';
    }

    echo '</tbody></table></div>';
};
