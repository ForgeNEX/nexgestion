<?php
/**
 * Catálogo de piezas · ficha (alta y edición). Pestañas: datos, stock y
 * movimientos, tarifas de proveedor (comparativa) y uso en órdenes.
 */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/compras.php';

gtinv_ensure_schema($pdo);
$gtcId = (int) ($_GET['id'] ?? $_POST['id'] ?? $_POST['pieza_id'] ?? 0);
$gtcRes = $module_action_result ?? null;
if (is_array($gtcRes) && ($gtcRes['ok'] ?? false) === true && (int) ($gtcRes['id'] ?? 0) > 0) {
    $gtcId = (int) $gtcRes['id'];
}
if (is_array($gtcRes) && !empty($gtcRes['eliminada'])) {
    $_GET = ['view' => 'gtcat_piezas'];
    include __DIR__ . '/gtcat_piezas.php';
    return;
}
$gtcP = $gtcId > 0 ? gtcat_pieza($pdo, $gtcId) : null;
if ($gtcId > 0 && $gtcP === null) {
    echo '<div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700">No se encontró la pieza.</p></div>';
    return;
}
$gtcNueva = $gtcP === null;
if ($gtcNueva && is_array($gtcRes) && ($gtcRes['ok'] ?? true) === false) {
    $gtcP = $_POST; // repinta lo tecleado si el alta falló
} elseif ($gtcNueva) {
    $gtcP = ['nombre' => trim((string) ($_GET['nombre'] ?? '')), 'unidad' => 'ud', 'iva' => 21];
}
$gtcTabs = ['datos' => ['Datos', 'pencil'], 'stock' => ['Stock y movimientos', 'history'], 'proveedores' => ['Tarifas de proveedor', 'truck'], 'usos' => ['Uso en órdenes', 'wrench']];
$gtcTab = $gtcNueva ? 'datos' : (string) ($_GET['tab'] ?? 'datos');
if (!isset($gtcTabs[$gtcTab])) {
    $gtcTab = 'datos';
}
$gtcCostes = gtinv_ver_costes($pdo);
$gtcSrv = (int) ($gtcP['es_servicio'] ?? 0) === 1;
$gtcProveedores = gtcmp_proveedores($pdo);
$gtcP2 = ['id' => $gtcId, 'tab' => $gtcTab];
$gtcLabel = 'block ' . ui_field_label_classes('sm');
$gtcIn = ui_field_classes('text');
$gtcSel = ui_field_classes('select');
$gtcBtn = ui_button_classes('primary', 'sm') . ' inline-flex items-center gap-2';
$gtcBtn2 = ui_button_classes('secondary', 'sm') . ' inline-flex items-center gap-2';
$gtcCard = 'bg-surface rounded-lg border border-secondary/10 p-5 space-y-4';
$gtcV = static fn (string $k): string => s((string) ($gtcP[$k] ?? ''));
$gtcNum = static fn (string $k): string => isset($gtcP[$k]) && $gtcP[$k] !== '' && $gtcP[$k] !== null ? s(rtrim(rtrim(number_format((float) $gtcP[$k], 4, '.', ''), '0'), '.')) : '';
$gtcTitulo = static fn (string $eyebrow, string $titulo, string $sub = ''): string => '<div><p class="label-mono text-[10px] text-secondary">' . s($eyebrow) . '</p><h3 class="font-display font-bold text-primary uppercase tracking-tight">' . s($titulo) . '</h3>' . ($sub !== '' ? '<p class="text-xs text-secondary mt-1">' . s($sub) . '</p>' : '') . '</div>';
?>
<div class="space-y-5" data-module-root="gestion_taller" data-gtcat-ficha="<?php echo $gtcId; ?>">
    <?php echo gtinv_feedback($gtcRes); ?>

    <?php ob_start(); ?>
    <div class="flex flex-wrap items-center gap-2">
        <?php if (!$gtcNueva): ?>
            <form <?php echo gtinv_form('gtcat_ficha', 'cat_estado', $gtcP2); ?> data-guia="ficha-estado">
                <input type="hidden" name="id" value="<?php echo $gtcId; ?>"><input type="hidden" name="activo" value="<?php echo (int) $gtcP['activo'] === 1 ? '0' : '1'; ?>">
                <button type="submit" class="<?php echo s($gtcBtn2); ?>"><?php echo (int) $gtcP['activo'] === 1 ? 'Desactivar' : 'Reactivar'; ?></button>
            </form>
            <form <?php echo gtinv_form('gtcat_ficha', 'cat_eliminar', $gtcP2); ?> data-guia="ficha-borrar" hx-confirm="¿Borrar la pieza del catálogo? Solo es posible si no tiene historial.">
                <input type="hidden" name="id" value="<?php echo $gtcId; ?>">
                <button type="submit" class="<?php echo s($gtcBtn2); ?>"><i <?php echo core_icon_attrs('trash-2', 'h-4 w-4'); ?>></i>Borrar</button>
            </form>
        <?php endif; ?>
        <a <?php echo gtinv_nav('gtcat_piezas'); ?> class="<?php echo s($gtcBtn2); ?>">Volver al catálogo</a>
    </div>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = $gtcNueva ? 'Nueva pieza' : (string) $gtcP['referencia'] . ' · ' . (string) $gtcP['nombre'];
    $moduleHeroDescription = $gtcNueva ? 'Alta en el catálogo del taller.' : trim(implode(' · ', array_filter([(string) ($gtcP['marca'] ?? ''), (string) ($gtcP['familia'] ?? ''), $gtcSrv ? 'Servicio (sin existencias)' : 'Stock: ' . gtinv_cant($gtcP['stock_actual']) . ' ' . $gtcP['unidad'], (int) $gtcP['activo'] === 1 ? '' : 'Desactivada'])));
    require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gtcat_ficha'); include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <?php if (!$gtcNueva): ?>
        <nav class="flex flex-wrap gap-1 border-b border-secondary/10" aria-label="Secciones de la pieza" data-guia="ficha-pestanas">
            <?php foreach ($gtcTabs as $k => [$t, $ic]): if ($gtcSrv && $k === 'stock') { continue; } ?>
                <a <?php echo gtinv_nav('gtcat_ficha', ['id' => $gtcId, 'tab' => $k]); ?> class="inline-flex items-center gap-1.5 px-3 py-2 text-sm border-b-2 -mb-px <?php echo $gtcTab === $k ? 'border-tertiary text-tertiary font-bold' : 'border-transparent text-secondary hover:text-primary'; ?>"><i <?php echo core_icon_attrs($ic, 'h-4 w-4'); ?>></i><?php echo s($t); ?></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>

    <?php if ($gtcTab === 'datos'): ?>
        <form <?php echo gtinv_form('gtcat_ficha', 'cat_guardar', $gtcNueva ? [] : $gtcP2); ?> class="<?php echo s($gtcCard); ?>" data-gtcat-precio="1" data-guia="ficha-datos">
            <input type="hidden" name="id" value="<?php echo $gtcId; ?>">
            <?php echo $gtcTitulo('Identificación', 'Datos de la pieza'); ?>
            <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                <div><label class="<?php echo s($gtcLabel); ?>" for="gtc-ref">Referencia</label><input id="gtc-ref" name="referencia" value="<?php echo $gtcV('referencia'); ?>" maxlength="80" placeholder="Automática si la dejas vacía" class="<?php echo s($gtcIn); ?> uppercase"></div>
                <div class="md:col-span-2"><label class="<?php echo s($gtcLabel); ?>" for="gtc-nombre">Nombre *</label><input id="gtc-nombre" name="nombre" value="<?php echo $gtcV('nombre'); ?>" required maxlength="190" class="<?php echo s($gtcIn); ?>"></div>
                <div><label class="<?php echo s($gtcLabel); ?>" for="gtc-barras">Código de barras</label><input id="gtc-barras" name="codigo_barras" value="<?php echo $gtcV('codigo_barras'); ?>" maxlength="64" class="<?php echo s($gtcIn); ?>"></div>
                <div><label class="<?php echo s($gtcLabel); ?>" for="gtc-marca">Marca</label><input id="gtc-marca" name="marca" value="<?php echo $gtcV('marca'); ?>" list="gtc-marcas" maxlength="120" class="<?php echo s($gtcIn); ?>"><datalist id="gtc-marcas"><?php foreach (gtcat_marcas($pdo) as $x): ?><option value="<?php echo s($x); ?>"><?php endforeach; ?></datalist></div>
                <div><label class="<?php echo s($gtcLabel); ?>" for="gtc-familia">Familia</label><input id="gtc-familia" name="familia" value="<?php echo $gtcV('familia'); ?>" list="gtc-familias" maxlength="120" placeholder="Frenos, filtros, aceites…" class="<?php echo s($gtcIn); ?>"><datalist id="gtc-familias"><?php foreach (gtcat_familias($pdo) as $x): ?><option value="<?php echo s($x); ?>"><?php endforeach; ?></datalist></div>
                <div><label class="<?php echo s($gtcLabel); ?>" for="gtc-unidad">Unidad</label><select id="gtc-unidad" name="unidad" data-core-select data-core-select-search="false" data-core-select-engine="native" class="<?php echo s($gtcSel); ?>"><?php foreach (gtcat_unidades() as $k => [$t]): ?><option value="<?php echo s($k); ?>" <?php echo ($gtcP['unidad'] ?? 'ud') === $k ? 'selected' : ''; ?>><?php echo s($t); ?></option><?php endforeach; ?></select></div>
                <div><label class="<?php echo s($gtcLabel); ?>" for="gtc-ubic">Ubicación</label><input id="gtc-ubic" name="ubicacion" value="<?php echo $gtcV('ubicacion'); ?>" maxlength="120" placeholder="Estantería / hueco" class="<?php echo s($gtcIn); ?>"></div>
                <label class="md:col-span-4 inline-flex items-center gap-2 text-sm text-primary" data-guia="ficha-servicio"><input type="checkbox" name="es_servicio" value="1" <?php echo $gtcSrv ? 'checked' : ''; ?> class="<?php echo s(ui_field_classes('choice')); ?>"> Es un servicio o trabajo (no lleva existencias: no se descuenta ni se compra)</label>
            </div>

            <?php echo $gtcTitulo('Compra y venta', 'Precios', $gtcCostes ? 'El PVP se calcula con el margen sobre el coste si lo dejas vacío; si escribes el PVP, el margen se recalcula.' : ''); ?>
            <div class="grid grid-cols-1 md:grid-cols-4 gap-3" data-guia="ficha-precios">
                <?php if ($gtcCostes): ?>
                    <div><label class="<?php echo s($gtcLabel); ?>" for="gtc-coste">Coste de compra (€)</label><input id="gtc-coste" name="coste" inputmode="decimal" value="<?php echo $gtcNum('coste'); ?>" data-gtcat-coste="1" class="<?php echo s($gtcIn); ?>"></div>
                    <div><label class="<?php echo s($gtcLabel); ?>" for="gtc-margen">Margen (%)</label><input id="gtc-margen" name="margen" inputmode="decimal" value="<?php echo $gtcNum('margen'); ?>" data-gtcat-margen="1" class="<?php echo s($gtcIn); ?>"></div>
                <?php else: ?>
                    <input type="hidden" name="coste" value="<?php echo $gtcNum('coste'); ?>"><input type="hidden" name="margen" value="<?php echo $gtcNum('margen'); ?>">
                <?php endif; ?>
                <div><label class="<?php echo s($gtcLabel); ?>" for="gtc-pvp">PVP sin IVA (€)</label><input id="gtc-pvp" name="pvp" inputmode="decimal" value="<?php echo $gtcNum('pvp'); ?>" data-gtcat-pvp="1" class="<?php echo s($gtcIn); ?>"></div>
                <div><label class="<?php echo s($gtcLabel); ?>" for="gtc-iva">IVA (%)</label><input id="gtc-iva" name="iva" inputmode="decimal" value="<?php echo $gtcNum('iva') !== '' ? $gtcNum('iva') : '21'; ?>" class="<?php echo s($gtcIn); ?>"></div>
                <?php if (!$gtcNueva && $gtcCostes && !$gtcSrv): ?>
                    <p class="md:col-span-4 label-mono text-[10px] text-secondary">Coste medio del almacén: <?php echo s(gtinv_dinero((float) $gtcP['coste_medio'])); ?> · Último coste de compra: <?php echo $gtcP['ultimo_coste'] !== null ? s(gtinv_dinero((float) $gtcP['ultimo_coste'])) : '—'; ?></p>
                <?php endif; ?>
            </div>

            <?php echo $gtcTitulo('Aprovisionamiento', 'Proveedor y stock'); ?>
            <div class="grid grid-cols-1 md:grid-cols-4 gap-3" data-guia="ficha-stock-datos">
                <div class="md:col-span-2"><label class="<?php echo s($gtcLabel); ?>" for="gtc-prov">Proveedor habitual</label><select id="gtc-prov" name="proveedor_id" data-core-select class="<?php echo s($gtcSel); ?>"><option value="0">Sin proveedor habitual</option><?php foreach ($gtcProveedores as $pv): ?><option value="<?php echo (int) $pv['id']; ?>" <?php echo (int) ($gtcP['proveedor_id'] ?? 0) === (int) $pv['id'] ? 'selected' : ''; ?>><?php echo s((string) $pv['name']); ?><?php echo (int) $pv['is_active'] === 1 ? '' : ' (inactivo)'; ?></option><?php endforeach; ?></select></div>
                <div class="md:col-span-2"><label class="<?php echo s($gtcLabel); ?>" for="gtc-refprov">Referencia del proveedor</label><input id="gtc-refprov" name="ref_proveedor" value="<?php echo $gtcV('ref_proveedor'); ?>" maxlength="120" class="<?php echo s($gtcIn); ?>"></div>
                <div><label class="<?php echo s($gtcLabel); ?>" for="gtc-min">Stock mínimo</label><input id="gtc-min" name="stock_minimo" inputmode="decimal" value="<?php echo $gtcNum('stock_minimo'); ?>" placeholder="0 = sin alerta" class="<?php echo s($gtcIn); ?>"></div>
                <div><label class="<?php echo s($gtcLabel); ?>" for="gtc-max">Stock máximo</label><input id="gtc-max" name="stock_maximo" inputmode="decimal" value="<?php echo $gtcNum('stock_maximo'); ?>" placeholder="Reponer hasta" class="<?php echo s($gtcIn); ?>"></div>
                <?php if ($gtcNueva): ?>
                    <div><label class="<?php echo s($gtcLabel); ?>" for="gtc-ini">Stock inicial</label><input id="gtc-ini" name="stock_inicial" inputmode="decimal" value="<?php echo s((string) ($_POST['stock_inicial'] ?? '')); ?>" placeholder="Lo que hay hoy" class="<?php echo s($gtcIn); ?>"></div>
                <?php endif; ?>
            </div>

            <?php echo $gtcTitulo('Aplicación', 'Compatibilidad y notas'); ?>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3" data-guia="ficha-compat">
                <div class="md:col-span-2"><p class="<?php echo s($gtcLabel); ?>">Tipos de vehículo (sin marcar = todos)</p>
                    <div class="flex flex-wrap gap-2 mt-1">
                        <?php if (!function_exists('gtv_tipos') && is_file(__DIR__ . '/../lib/vehiculos.php')) { require_once __DIR__ . '/../lib/vehiculos.php'; } ?>
                        <?php $gtcTiposSel = array_filter(explode(',', (string) ($gtcP['tipos_vehiculo'] ?? ''))); foreach ((function_exists('gtv_tipos') ? gtv_tipos() : []) as $gtcTk => $gtcTv): ?>
                            <label class="inline-flex items-center gap-1.5 rounded-md border border-secondary/15 bg-surface px-2 py-1 text-xs text-primary"><input type="checkbox" name="tipos_vehiculo[]" value="<?php echo s($gtcTk); ?>" <?php echo in_array($gtcTk, $gtcTiposSel, true) ? 'checked' : ''; ?> class="<?php echo s(ui_field_classes('choice')); ?>"> <?php echo s((string) $gtcTv['label']); ?></label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div><label class="<?php echo s($gtcLabel); ?>" for="gtc-compat">Vehículos compatibles</label><textarea id="gtc-compat" name="compatibilidad" rows="3" placeholder="Marcas, modelos, motores o años (se busca por este texto)" class="<?php echo s(ui_field_classes('textarea')); ?>"><?php echo $gtcV('compatibilidad'); ?></textarea></div>
                <div><label class="<?php echo s($gtcLabel); ?>" for="gtc-notas">Notas internas</label><textarea id="gtc-notas" name="notas" rows="3" class="<?php echo s(ui_field_classes('textarea')); ?>"><?php echo $gtcV('notas'); ?></textarea></div>
            </div>
            <div class="flex justify-end" data-guia="ficha-guardar"><button type="submit" class="<?php echo s($gtcBtn); ?>"><i <?php echo core_icon_attrs('save', 'h-4 w-4'); ?>></i><?php echo $gtcNueva ? 'Dar de alta' : 'Guardar cambios'; ?></button></div>
        </form>

    <?php elseif ($gtcTab === 'stock'): ?>
        <?php $gtcComp = gtcat_comprometido($pdo, [$gtcId])[$gtcId] ?? 0.0; $gtcPend = gtcat_en_pedido($pdo)[$gtcId] ?? 0.0; $gtcMov = gtalm_movimientos($pdo, ['pieza_id' => $gtcId], 1, 100); ?>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
            <?php foreach ([['En almacén', gtinv_cant($gtcP['stock_actual']) . ' ' . $gtcP['unidad']], ['Apartado en órdenes', gtinv_cant($gtcComp)], ['Disponible', gtinv_cant((float) $gtcP['stock_actual'] - $gtcComp)], ['Pedido y pendiente de recibir', gtinv_cant($gtcPend)]] as [$l, $v]): ?>
                <div class="rounded-lg border border-secondary/10 bg-surface p-3"><p class="text-[11px] text-secondary"><?php echo s($l); ?></p><p class="text-xl font-bold text-primary mt-1"><?php echo s($v); ?></p></div>
            <?php endforeach; ?>
        </div>
        <form <?php echo gtinv_form('gtcat_ficha', 'alm_movimiento', $gtcP2); ?> class="<?php echo s($gtcCard); ?>" data-guia="ficha-movimiento">
            <input type="hidden" name="pieza_id" value="<?php echo $gtcId; ?>">
            <?php echo $gtcTitulo('Almacén', 'Registrar movimiento', 'Entrada (compra fuera de pedido, regalo…), salida (rotura, uso interno) o regularización a la cantidad real.'); ?>
            <div class="grid grid-cols-1 md:grid-cols-5 gap-3 items-end">
                <div><label class="<?php echo s($gtcLabel); ?>" for="gtc-mt">Tipo</label><select id="gtc-mt" name="tipo" data-core-select data-core-select-search="false" data-core-select-engine="native" class="<?php echo s($gtcSel); ?>"><option value="entrada">Entrada</option><option value="salida">Salida</option><option value="regularizar">Regularizar a…</option></select></div>
                <div><label class="<?php echo s($gtcLabel); ?>" for="gtc-mq">Cantidad</label><input id="gtc-mq" name="cantidad" inputmode="decimal" required class="<?php echo s($gtcIn); ?>"></div>
                <?php if ($gtcCostes): ?><div><label class="<?php echo s($gtcLabel); ?>" for="gtc-mc">Coste unitario (entradas)</label><input id="gtc-mc" name="coste" inputmode="decimal" class="<?php echo s($gtcIn); ?>"></div><?php endif; ?>
                <div class="<?php echo $gtcCostes ? '' : 'md:col-span-2'; ?>"><label class="<?php echo s($gtcLabel); ?>" for="gtc-mn">Motivo</label><input id="gtc-mn" name="nota" maxlength="255" class="<?php echo s($gtcIn); ?>"></div>
                <button type="submit" class="<?php echo s($gtcBtn); ?>">Registrar</button>
            </div>
        </form>
        <?php include __DIR__ . '/partials/gtalm_movimientos_tabla.php'; ?>

    <?php elseif ($gtcTab === 'proveedores'): ?>
        <?php $gtcPrecios = gtcat_precios($pdo, $gtcId); ?>
        <div class="<?php echo s($gtcCard); ?>" data-guia="ficha-tarifas">
            <?php echo $gtcTitulo('Comparativa', 'Tarifas por proveedor', 'Coste de compra de esta pieza en cada proveedor. Se actualiza solo al recibir pedidos; también puedes anotarla a mano.'); ?>
            <?php if ($gtcPrecios === []): ?>
                <p class="text-sm text-secondary">Todavía no hay tarifas de proveedor para esta pieza.</p>
            <?php else: ?>
                <div class="overflow-x-auto"><table class="w-full text-sm">
                    <thead><tr class="label-mono text-[9px] text-secondary text-left border-b border-secondary/10"><th class="px-3 py-2">Proveedor</th><th class="px-3 py-2">Ref. proveedor</th><?php if ($gtcCostes): ?><th class="px-3 py-2 text-right">Coste</th><?php endif; ?><th class="px-3 py-2 text-right">Plazo</th><th class="px-3 py-2">Actualizada</th><th class="px-3 py-2"></th></tr></thead>
                    <tbody class="divide-y divide-secondary/10">
                        <?php foreach ($gtcPrecios as $i => $pr): ?>
                            <tr>
                                <td class="px-3 py-2"><a <?php echo gtinv_nav('gtcmp_proveedor', ['id' => (int) $pr['supplier_id']]); ?> class="text-primary hover:underline"><?php echo s((string) $pr['proveedor']); ?></a><?php if ($i === 0 && count($gtcPrecios) > 1 && $gtcCostes): ?> <span class="ml-1 inline-flex rounded border px-1.5 py-0.5 label-mono text-[9px] <?php echo s(gtinv_tono('success')); ?>">Más barato</span><?php endif; ?></td>
                                <td class="px-3 py-2 text-secondary"><?php echo s((string) ($pr['ref_proveedor'] ?? '—')); ?></td>
                                <?php if ($gtcCostes): ?><td class="px-3 py-2 text-right font-bold"><?php echo s(gtinv_dinero((float) $pr['coste'])); ?></td><?php endif; ?>
                                <td class="px-3 py-2 text-right text-secondary"><?php $pl = $pr['plazo_dias'] ?? $pr['plazo_entrega_dias']; echo $pl !== null && $pl !== '' ? (int) $pl . ' días' : '—'; ?></td>
                                <td class="px-3 py-2 text-secondary"><?php echo s(gtinv_fecha($pr['updated_at'])); ?></td>
                                <td class="px-3 py-2 text-right"><form <?php echo gtinv_form('gtcat_ficha', 'cat_precio_eliminar', $gtcP2); ?>><input type="hidden" name="pieza_id" value="<?php echo $gtcId; ?>"><input type="hidden" name="precio_id" value="<?php echo (int) $pr['id']; ?>"><button type="submit" class="label-mono text-[10px] text-red-700 hover:underline">Quitar</button></form></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endif; ?>
        </div>
        <?php if ($gtcCostes): ?>
        <form <?php echo gtinv_form('gtcat_ficha', 'cat_precio_guardar', $gtcP2); ?> class="<?php echo s($gtcCard); ?>">
            <input type="hidden" name="pieza_id" value="<?php echo $gtcId; ?>">
            <?php echo $gtcTitulo('Tarifa', 'Anotar o actualizar tarifa'); ?>
            <div class="grid grid-cols-1 md:grid-cols-5 gap-3 items-end">
                <div class="md:col-span-2"><label class="<?php echo s($gtcLabel); ?>" for="gtc-ts">Proveedor</label><select id="gtc-ts" name="supplier_id" required data-core-select class="<?php echo s($gtcSel); ?>"><option value="">Elige…</option><?php foreach ($gtcProveedores as $pv): ?><option value="<?php echo (int) $pv['id']; ?>"><?php echo s((string) $pv['name']); ?></option><?php endforeach; ?></select></div>
                <div><label class="<?php echo s($gtcLabel); ?>" for="gtc-tr">Ref. proveedor</label><input id="gtc-tr" name="ref_proveedor" maxlength="120" class="<?php echo s($gtcIn); ?>"></div>
                <div><label class="<?php echo s($gtcLabel); ?>" for="gtc-tc">Coste (€)</label><input id="gtc-tc" name="coste" inputmode="decimal" required class="<?php echo s($gtcIn); ?>"></div>
                <div><label class="<?php echo s($gtcLabel); ?>" for="gtc-tp">Plazo (días)</label><input id="gtc-tp" name="plazo_dias" inputmode="numeric" class="<?php echo s($gtcIn); ?>"></div>
            </div>
            <div class="flex justify-end"><button type="submit" class="<?php echo s($gtcBtn); ?>">Guardar tarifa</button></div>
        </form>
        <?php endif; ?>

    <?php else: ?>
        <?php $gtcUsos = gtcat_usos($pdo, $gtcId); ?>
        <div class="<?php echo s($gtcCard); ?>" data-guia="ficha-usos">
            <?php echo $gtcTitulo('Historial', 'Órdenes en las que se ha usado', count($gtcUsos) . ' línea(s), las más recientes primero.'); ?>
            <?php if ($gtcUsos === []): ?>
                <p class="text-sm text-secondary">Esta pieza todavía no se ha usado en ninguna orden.</p>
            <?php else: ?>
                <div class="overflow-x-auto"><table class="w-full text-sm">
                    <thead><tr class="label-mono text-[9px] text-secondary text-left border-b border-secondary/10"><th class="px-3 py-2">Orden</th><th class="px-3 py-2">Vehículo</th><th class="px-3 py-2">Cliente</th><th class="px-3 py-2 text-right">Cant.</th><th class="px-3 py-2">Estado de la pieza</th><th class="px-3 py-2">Fecha</th></tr></thead>
                    <tbody class="divide-y divide-secondary/10">
                        <?php foreach ($gtcUsos as $u): ?>
                            <tr>
                                <td class="px-3 py-2"><a <?php echo gtinv_nav('gtot_orden', ['id' => (int) $u['work_order_id'], 'tab' => 'materiales']); ?> class="text-tertiary hover:underline"><?php echo s((string) ($u['public_code'] ?: '#' . $u['work_order_id'])); ?></a></td>
                                <td class="px-3 py-2"><?php echo s((string) ($u['plate'] ?? '—')); ?></td>
                                <td class="px-3 py-2 text-secondary"><?php echo s((string) ($u['cliente'] ?? '—')); ?></td>
                                <td class="px-3 py-2 text-right"><?php echo s(gtinv_cant($u['quantity'])); ?></td>
                                <td class="px-3 py-2"><?php echo s(gt_part_supply_status_label((string) $u['supply_status'])); ?><?php echo (float) $u['alm_descontado'] > 0 ? ' · descontada' : ''; ?></td>
                                <td class="px-3 py-2 text-secondary"><?php echo s(gtinv_fecha($u['created_at'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
<?php include __DIR__ . '/partials/gtinv_script.php'; ?>
<?php echo gtinv_select_script(); ?>
