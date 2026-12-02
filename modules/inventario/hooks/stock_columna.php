<?php
/**
 * Hook: inv_stock_columna
 * Inyecta columna "Stock actual" en la tabla de productos de proveedores.
 * Anchor: proveedores.productos.table.columns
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

    // Comprobar que el módulo tiene sus tablas
    try { $pdo->query('SELECT 1 FROM inv_stock LIMIT 1'); } catch (Throwable $e) { return; }

    // Cabecera de columna
    if (is_array($context) && ($context['part'] ?? '') === 'header') {
        echo '<th class="px-3 py-2 text-right label-mono text-[9px] text-secondary font-normal">Stock</th>';
        return;
    }

    // Celda de datos
    $productoId = is_array($context) ? (int)($context['producto_id'] ?? 0) : 0;
    if ($productoId <= 0) {
        echo '<td class="px-3 py-2 text-right text-secondary label-mono text-[9px]">—</td>';
        return;
    }

    $stock = null;
    try {
        $st = $pdo->prepare('SELECT stock_actual, stock_minimo FROM inv_stock WHERE producto_id = ?');
        $st->execute([$productoId]);
        $stock = $st->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}

    if (!$stock) {
        echo '<td class="px-3 py-2 text-right text-secondary label-mono text-[9px]">—</td>';
        return;
    }

    $actual = (float)$stock['stock_actual'];
    $min    = (float)$stock['stock_minimo'];
    $cls    = $actual <= 0
        ? 'text-red-700'
        : ($min > 0 && $actual <= $min ? 'text-amber-700' : 'text-emerald-700');

    echo '<td class="px-3 py-2 text-right"><span class="label-mono text-[10px] font-medium ' . $cls . '">'
        . number_format($actual, 2, ',', '.') . '</span></td>';
};
