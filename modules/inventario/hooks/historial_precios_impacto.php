<?php
/**
 * Hook: inv_historial_precios_impacto
 * Inyecta mini-tabla de impacto de cambios de precio en el detalle de producto.
 * Anchor: proveedores.productos.precio.detail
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

    $productoId = is_array($context) ? (int)($context['producto_id'] ?? 0) : 0;
    if ($productoId <= 0) return;

    $historial = [];
    $stockActual = 0.0;
    try {
        $st = $pdo->prepare('SELECT stock_actual FROM inv_stock WHERE producto_id = ?');
        $st->execute([$productoId]);
        $stockActual = (float)($st->fetchColumn() ?: 0);

        $st = $pdo->prepare(
            'SELECT hp.fecha_registro, pv.nombre AS prov_nombre,
                    hp.precio_anterior, hp.precio AS precio_nuevo,
                    (hp.precio - COALESCE(hp.precio_anterior, hp.precio)) AS diferencia
             FROM prov_historial_precios hp
             JOIN prov_proveedor_producto pp ON pp.id = hp.proveedor_producto_id
             JOIN prov_proveedores pv ON pv.id = pp.proveedor_id
             WHERE pp.producto_id = ?
             ORDER BY hp.fecha_registro DESC, hp.id DESC
             LIMIT 5'
        );
        $st->execute([$productoId]);
        $historial = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { return; }

    if (empty($historial)) return;

    echo '<div class="mt-3 rounded-md border border-secondary/10 overflow-hidden">';
    echo '<div class="px-3 py-2 bg-neutral/30 border-b border-secondary/10">';
    echo '<p class="label-mono text-[9px] text-secondary uppercase tracking-[0.16em]">Impacto cambios de precio (últimos 5)</p>';
    echo '</div>';
    echo '<table class="w-full text-[10px]">';
    echo '<thead><tr class="bg-neutral/20">';
    echo '<th class="px-2 py-1 text-left label-mono text-[8px] text-secondary font-normal">Fecha</th>';
    echo '<th class="px-2 py-1 text-left label-mono text-[8px] text-secondary font-normal">Proveedor</th>';
    echo '<th class="px-2 py-1 text-right label-mono text-[8px] text-secondary font-normal">Ant.</th>';
    echo '<th class="px-2 py-1 text-right label-mono text-[8px] text-secondary font-normal">Nuevo</th>';
    echo '<th class="px-2 py-1 text-right label-mono text-[8px] text-secondary font-normal">Impacto €</th>';
    echo '</tr></thead>';
    echo '<tbody class="divide-y divide-secondary/5">';

    foreach ($historial as $h) {
        $dif    = (float)$h['diferencia'];
        $impacto = round($dif * $stockActual, 2);
        $difCls = $dif > 0 ? 'text-red-700' : ($dif < 0 ? 'text-emerald-700' : 'text-secondary');
        echo '<tr>';
        echo '<td class="px-2 py-1 text-secondary">' . htmlspecialchars(substr($h['fecha_registro'], 0, 10), ENT_QUOTES) . '</td>';
        echo '<td class="px-2 py-1 text-secondary">' . htmlspecialchars(mb_substr($h['prov_nombre'], 0, 15), ENT_QUOTES) . '</td>';
        echo '<td class="px-2 py-1 text-right text-secondary">' . ($h['precio_anterior'] !== null ? number_format((float)$h['precio_anterior'], 2, ',', '.') : '—') . '</td>';
        echo '<td class="px-2 py-1 text-right font-medium">' . number_format((float)$h['precio_nuevo'], 2, ',', '.') . '</td>';
        echo '<td class="px-2 py-1 text-right font-medium ' . $difCls . '">' . ($impacto >= 0 ? '+' : '') . number_format($impacto, 2, ',', '.') . ' €</td>';
        echo '</tr>';
    }

    echo '</tbody></table>';
    echo '<div class="px-3 py-1.5 text-[9px] text-secondary bg-neutral/10">';
    echo 'Stock actual: <strong>' . number_format($stockActual, 2, ',', '.') . '</strong> unidades';
    echo '</div></div>';
};
