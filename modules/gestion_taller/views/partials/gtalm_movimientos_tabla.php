<?php
/**
 * Tabla del historial de movimientos de almacén. Espera $gtcMov = ['filas', 'total']
 * (gtalm_movimientos) y, opcionalmente, $gtcCostes (bool) y $gtcConPieza (bool).
 */
$gtcConPieza = $gtcConPieza ?? false;
$gtcCostes = $gtcCostes ?? true;
?>
<div class="bg-surface rounded-lg border border-secondary/10 overflow-x-auto">
    <?php if (($gtcMov['filas'] ?? []) === []): ?>
        <p class="p-5 text-sm text-secondary">Sin movimientos.</p>
    <?php else: ?>
        <table class="w-full text-sm">
            <thead><tr class="label-mono text-[9px] text-secondary text-left border-b border-secondary/10">
                <th class="px-3 py-2">Fecha</th><?php if ($gtcConPieza): ?><th class="px-3 py-2">Pieza</th><?php endif; ?><th class="px-3 py-2">Movimiento</th>
                <th class="px-3 py-2 text-right">Cantidad</th><th class="px-3 py-2 text-right">Stock tras</th><?php if ($gtcCostes): ?><th class="px-3 py-2 text-right">Coste ud.</th><?php endif; ?>
                <th class="px-3 py-2">Origen</th><th class="px-3 py-2">Nota</th>
            </tr></thead>
            <tbody class="divide-y divide-secondary/10">
                <?php foreach ($gtcMov['filas'] as $m): [$mt, $mtono] = gtalm_tipos()[$m['tipo']] ?? [$m['tipo'], 'neutral']; $q = (float) $m['cantidad']; ?>
                    <tr>
                        <td class="px-3 py-2 whitespace-nowrap text-secondary"><?php echo s(gtinv_fecha($m['created_at'], true)); ?></td>
                        <?php if ($gtcConPieza): ?><td class="px-3 py-2"><a <?php echo gtinv_nav('gtcat_ficha', ['id' => (int) $m['pieza_id'], 'tab' => 'stock']); ?> class="text-primary hover:underline"><?php echo s((string) $m['referencia']); ?></a> <span class="text-xs text-secondary"><?php echo s((string) $m['nombre']); ?></span></td><?php endif; ?>
                        <td class="px-3 py-2"><span class="inline-flex rounded border px-1.5 py-0.5 label-mono text-[9px] <?php echo s(gtinv_tono($mtono)); ?>"><?php echo s($mt); ?></span></td>
                        <td class="px-3 py-2 text-right font-bold <?php echo $q < 0 ? 'text-red-700' : 'text-emerald-700'; ?>"><?php echo ($q > 0 ? '+' : '') . s(gtinv_cant($q)); ?></td>
                        <td class="px-3 py-2 text-right"><?php echo s(gtinv_cant($m['stock_resultante'])); ?></td>
                        <?php if ($gtcCostes): ?><td class="px-3 py-2 text-right text-secondary"><?php echo $m['coste_unitario'] !== null ? s(gtinv_dinero((float) $m['coste_unitario'])) : '—'; ?></td><?php endif; ?>
                        <td class="px-3 py-2 whitespace-nowrap">
                            <?php if ((int) ($m['work_order_id'] ?? 0) > 0): ?><a <?php echo gtinv_nav('gtot_orden', ['id' => (int) $m['work_order_id'], 'tab' => 'materiales']); ?> class="text-tertiary hover:underline">OT <?php echo s((string) ($m['public_code'] ?: '#' . $m['work_order_id'])); ?></a>
                            <?php elseif ((int) ($m['pedido_id'] ?? 0) > 0): ?><a <?php echo gtinv_nav('gtcmp_pedido', ['id' => (int) $m['pedido_id']]); ?> class="text-tertiary hover:underline"><?php echo s((string) ($m['pedido_codigo'] ?: 'Pedido #' . $m['pedido_id'])); ?></a>
                            <?php elseif ((int) ($m['recuento_id'] ?? 0) > 0): ?><a <?php echo gtinv_nav('gtalm_recuento', ['id' => (int) $m['recuento_id']]); ?> class="text-tertiary hover:underline">Recuento</a>
                            <?php elseif ((int) ($m['devolucion_id'] ?? 0) > 0): ?><a <?php echo gtinv_nav('gtcmp_devoluciones'); ?> class="text-tertiary hover:underline">Devolución</a>
                            <?php else: ?><span class="text-secondary">Manual</span><?php endif; ?>
                        </td>
                        <td class="px-3 py-2 text-secondary"><?php echo s((string) ($m['nota'] ?? '')); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
