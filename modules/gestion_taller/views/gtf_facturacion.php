<?php
/**
 * Facturación del taller: órdenes técnicamente terminadas pendientes de
 * facturar (alerta §12.1), enviadas a Finanzas y facturadas. Ajustes de la
 * numeración correlativa y de las vistas de Finanzas del core.
 */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/facturacion.php';

gtf_ensure_schema($pdo);
$gtfFiltro = (string) ($_GET['f'] ?? 'por_facturar');
if (!in_array($gtfFiltro, ['por_facturar', 'preparadas', 'facturadas', 'todas'], true)) {
    $gtfFiltro = 'por_facturar';
}
$gtfQ = trim((string) ($_GET['q'] ?? ''));
$gtfOk = null;
$gtfError = null;
$gtfMensaje = '';
if (isset($module_action_result) && is_array($module_action_result)) {
    $gtfOk = ($module_action_result['ok'] ?? false) === true;
    $gtfError = $module_action_result['error'] ?? null;
    $gtfMensaje = (string) ($module_action_result['message'] ?? '');
}
$gtfDatos = ['filas' => [], 'cuentas' => []];
try {
    $gtfDatos = gtf_listado($pdo, $gtfFiltro, $gtfQ);
} catch (Throwable $e) {
    error_log('[gestion_taller] gtf_facturacion: ' . $e->getMessage());
}
$gtfAj = gtf_ajustes($pdo);
$gtfSettings = gt_settings_get($pdo);
$gtfEstados = gtf_estados();
// Un solo vocabulario: la columna muestra la FASE del flujo (sin flujo, el estado del taller).
require_once __DIR__ . '/../lib/panel_indicadores.php';
$gtfConFases = gtpi_fases($pdo) !== null;
$gtfFases = gtpi_fases_de_ordenes($pdo, $gtfDatos['filas'], $gtfSettings);
$gtfNav = static fn (string $qs): string => 'href="admin.php?view=gtf_facturacion' . s($qs) . '" hx-get="router.php?view=gtf_facturacion' . s($qs) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gtf_facturacion' . s($qs) . '"';
$gtfTono = static fn (string $e): string => match ($e) {
    'facturada' => 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700',
    'preparada' => 'border-tertiary/30 bg-tertiary/10 text-tertiary',
    'sin_factura' => 'border-secondary/20 bg-neutral/40 text-secondary',
    default => 'border-amber-500/30 bg-amber-500/10 text-amber-700',
};
?>
<div class="space-y-5" data-module-root="gestion_taller">
    <?php if ($gtfOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($gtfMensaje); ?>"><p class="label-mono text-[10px] text-emerald-700" data-feedback-text="1"><?php echo s($gtfMensaje); ?></p></div>
    <?php elseif ($gtfError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $gtfError); ?>"><p class="label-mono text-[10px] text-red-700" data-feedback-text="1"><?php echo s((string) $gtfError); ?></p></div>
    <?php endif; ?>
    <?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Facturación del taller';
    $moduleHeroDescription = 'Órdenes terminadas listas para facturar: la persona que factura ve qué se hizo, las horas, las piezas y lo autorizado, sin preguntar al mecánico.';
    $moduleHeroActionsHtml = '';
    require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gtf_facturacion'); include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <div class="grid grid-cols-2 md:grid-cols-4 gap-3" data-guia="gtf-contadores">
        <?php foreach (['por_facturar' => 'Terminadas sin facturar', 'preparadas' => 'Enviadas a Finanzas', 'facturadas' => 'Facturadas / cerradas', 'todas' => 'Todas'] as $k => $l): $on = $gtfFiltro === $k; ?>
            <a <?php echo $gtfNav('&f=' . $k); ?> class="rounded-lg border p-3 <?php echo $on ? 'border-tertiary/40 bg-tertiary/10 ring-1 ring-tertiary/30' : 'border-secondary/10 bg-surface hover:border-tertiary/30'; ?>">
                <p class="text-[11px] text-secondary"><?php echo s($l); ?></p>
                <p class="text-xl font-bold <?php echo $k === 'por_facturar' && (int) ($gtfDatos['cuentas'][$k] ?? 0) > 0 ? 'text-amber-700' : 'text-primary'; ?>"><?php echo (int) ($gtfDatos['cuentas'][$k] ?? 0); ?></p>
            </a>
        <?php endforeach; ?>
    </div>

    <form method="get" action="admin.php" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="flex flex-wrap items-end gap-3" data-guia="gtf-buscar">
        <input type="hidden" name="view" value="gtf_facturacion"><input type="hidden" name="f" value="<?php echo s($gtfFiltro); ?>">
        <div class="grow max-w-md"><label for="gtf-q" class="block <?php echo s(ui_field_label_classes('sm')); ?>">Buscar</label><input id="gtf-q" name="q" value="<?php echo s($gtfQ); ?>" placeholder="Nº de orden, cliente, matrícula o factura" class="<?php echo s(ui_field_classes('text')); ?>"></div>
        <button type="submit" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Buscar</button>
    </form>

    <div class="bg-surface rounded-lg border border-secondary/10 overflow-x-auto" data-guia="gtf-listado">
        <table class="w-full text-sm">
            <thead><tr class="label-mono text-[9px] text-secondary text-left border-b border-secondary/10"><th class="px-3 py-2">Orden</th><th class="px-3 py-2">Cliente / vehículo</th><th class="px-3 py-2"><?php echo $gtfConFases ? 'Fase' : 'Estado del taller'; ?></th><th class="px-3 py-2 text-right">Importe</th><th class="px-3 py-2">Facturación</th><th class="px-3 py-2"></th></tr></thead>
            <tbody class="divide-y divide-secondary/10">
                <?php if ($gtfDatos['filas'] === []): ?><tr><td colspan="6" class="px-3 py-8 text-center text-secondary text-sm">Nada por aquí.</td></tr><?php endif; ?>
                <?php foreach ($gtfDatos['filas'] as $r): ?>
                    <tr>
                        <td class="px-3 py-2"><p class="font-bold text-primary"><?php echo s((string) ($r['numero'] ?? ('#' . $r['id']))); ?></p><p class="label-mono text-[9px] text-secondary"><?php echo s((string) ($r['closed_at'] ?: $r['opened_at'])); ?></p></td>
                        <td class="px-3 py-2"><p class="text-primary"><?php echo s((string) $r['client_name']); ?></p><p class="text-xs text-secondary"><?php echo s(trim((string) $r['plate'] . ' · ' . (string) $r['brand'] . ' ' . (string) $r['model'])); ?></p></td>
                        <td class="px-3 py-2 text-xs"><?php echo s(isset($gtfFases[(int) $r['id']]) ? gtpi_etiqueta($gtfFases[(int) $r['id']]) : gt_status_label($gtfSettings, (string) $r['status'])); ?></td>
                        <td class="px-3 py-2 text-right whitespace-nowrap"><?php echo s(number_format((float) $r['importe'], 2, ',', '.')); ?> €<?php if (!empty($r['presupuesto_difiere'])): ?><span class="block label-mono text-[9px] text-amber-700" title="Se añadió algo después de aprobar el presupuesto">aprobado <?php echo s(number_format((float) $r['presupuesto_aprobado'], 2, ',', '.')); ?> €</span><?php endif; ?></td>
                        <td class="px-3 py-2"><span data-guia="gtf-estado" class="inline-flex rounded border px-1.5 py-0.5 label-mono text-[9px] <?php echo s($gtfTono((string) $r['estado'])); ?>"><?php echo s($gtfEstados[$r['estado']] ?? $r['estado']); ?><?php echo $r['factura'] !== '' ? ' · ' . s($r['factura']) : ''; ?></span></td>
                        <td class="px-3 py-2 text-right"><a href="admin.php?view=gtf_orden&amp;id=<?php echo (int) $r['id']; ?>" hx-get="router.php?view=gtf_orden&amp;id=<?php echo (int) $r['id']; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gtf_orden&amp;id=<?php echo (int) $r['id']; ?>" data-guia="gtf-preparar" class="<?php echo s(ui_button_classes($r['estado'] === 'pendiente' ? 'primary' : 'secondary', 'sm')); ?> inline-flex"><?php echo $r['estado'] === 'pendiente' ? 'Preparar factura' : 'Ver'; ?></a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <details class="bg-surface rounded-lg border border-secondary/10" data-guia="gtf-ajustes">
        <summary class="cursor-pointer px-5 py-3 font-display font-bold text-primary uppercase tracking-tight text-sm">Ajustes: numeración y Finanzas</summary>
        <form method="post" action="router.php?view=gtf_facturacion&amp;action=fact_ajustes_guardar" hx-post="router.php?view=gtf_facturacion&amp;action=fact_ajustes_guardar" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-4 gap-4 px-5 pb-5">
            <div><label for="gtf-pref" class="block <?php echo s(ui_field_label_classes('sm')); ?>">Prefijo del nº de orden</label><input id="gtf-pref" name="num_prefijo" value="<?php echo s((string) $gtfAj['num_prefijo']); ?>" maxlength="10" class="<?php echo s(ui_field_classes('text')); ?>"></div>
            <div><label for="gtf-dig" class="block <?php echo s(ui_field_label_classes('sm')); ?>">Dígitos</label><input id="gtf-dig" name="num_digitos" type="number" min="3" max="8" value="<?php echo (int) $gtfAj['num_digitos']; ?>" class="<?php echo s(ui_field_classes('text')); ?>"></div>
            <div><label for="gtf-vp" class="block <?php echo s(ui_field_label_classes('sm')); ?>">Vista de presupuestos del CRM</label><input id="gtf-vp" name="vista_presupuestos" value="<?php echo s((string) $gtfAj['vista_presupuestos']); ?>" class="<?php echo s(ui_field_classes('text')); ?>"></div>
            <div><label for="gtf-vf" class="block <?php echo s(ui_field_label_classes('sm')); ?>">Vista de facturas del CRM</label><input id="gtf-vf" name="vista_facturas" value="<?php echo s((string) $gtfAj['vista_facturas']); ?>" class="<?php echo s(ui_field_classes('text')); ?>"></div>
            <p class="md:col-span-3 text-xs text-secondary">Ejemplo con los valores actuales: <strong><?php echo s(gtf_formatear_numero((string) $gtfAj['num_prefijo'], (int) date('Y'), 1, (int) $gtfAj['num_digitos'])); ?></strong>. La serie se reinicia cada año; las órdenes ya numeradas conservan su número.</p>
            <div class="flex items-end justify-end"><button type="submit" class="<?php echo s(ui_button_classes('primary', 'sm')); ?> inline-flex">Guardar</button></div>
        </form>
    </details>
</div>
