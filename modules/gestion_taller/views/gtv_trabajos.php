<?php
/**
 * Vehículos · trabajos habituales: plantillas de operaciones y piezas que se
 * aplican a una orden abierta con un clic (revisiones, cambios de aceite,
 * puesta a punto de bici…). También se crean desde una visita del historial.
 */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/vehiculos.php';

gtv_ensure_schema($pdo);
$gtvOk = null;
$gtvError = null;
$gtvMensaje = '';
if (isset($module_action_result) && is_array($module_action_result)) {
    $gtvOk = ($module_action_result['ok'] ?? false) === true;
    $gtvError = $module_action_result['error'] ?? null;
    $gtvMensaje = (string) ($module_action_result['message'] ?? '');
}
$gtvLista = gtv_trabajos($pdo);
$gtvTipos = gtv_tipos();
$gtvUrl = static fn (string $op): string => s('router.php?view=gtv_trabajos&action=' . $op);
$gtvForm = static fn (string $op): string => 'method="post" action="' . $gtvUrl($op) . '" hx-post="' . $gtvUrl($op) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gtv_trabajos"';
$gtvLabel = 'block ' . ui_field_label_classes('sm');
$gtvTexto = static function (array $filas, array $campos): string {
    return implode("\n", array_map(static fn ($f) => implode(' | ', array_map(static fn ($c) => is_float($f[$c] ?? null) ? rtrim(rtrim(number_format((float) $f[$c], 2, '.', ''), '0'), '.') : (string) ($f[$c] ?? ''), $campos)), $filas));
};
$gtvCampos = static function (array $t) use ($gtvLabel, $gtvTipos, $gtvTexto): string {
    ob_start(); ?>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div class="md:col-span-2"><label class="<?php echo s($gtvLabel); ?>">Nombre</label><input name="nombre" required value="<?php echo s((string) ($t['nombre'] ?? '')); ?>" placeholder="Revisión 30.000 km · Puesta a punto de bici…" class="<?php echo s(ui_field_classes('text')); ?>"></div>
        <div><label class="<?php echo s($gtvLabel); ?>">Para</label><select name="tipo_vehiculo" class="<?php echo s(ui_field_classes('select')); ?>"><option value="">Cualquier vehículo</option><?php foreach ($gtvTipos as $k => $tv): ?><option value="<?php echo s($k); ?>" <?php echo ($t['tipo_vehiculo'] ?? '') === $k ? 'selected' : ''; ?>><?php echo s($tv['label']); ?></option><?php endforeach; ?></select></div>
        <div class="md:col-span-3"><label class="<?php echo s($gtvLabel); ?>">Descripción</label><input name="descripcion" value="<?php echo s((string) ($t['descripcion'] ?? '')); ?>" class="<?php echo s(ui_field_classes('text')); ?>"></div>
        <div class="md:col-span-3"><label class="<?php echo s($gtvLabel); ?>">Mano de obra — una por línea: <code>operación | minutos | tarifa €/h</code></label><textarea name="mano_obra" rows="4" class="<?php echo s(ui_field_classes('textarea')); ?> font-mono text-xs" placeholder="Cambio de aceite y filtro | 30 | 45"><?php echo s($gtvTexto($t['mano_obra'] ?? [], ['concepto', 'minutos', 'tarifa'])); ?></textarea></div>
        <div class="md:col-span-3"><label class="<?php echo s($gtvLabel); ?>">Piezas — una por línea: <code>pieza | cantidad | precio € | referencia</code></label><textarea name="piezas" rows="4" class="<?php echo s(ui_field_classes('textarea')); ?> font-mono text-xs" placeholder="Filtro de aceite | 1 | 12,50 | W712"><?php echo s($gtvTexto($t['piezas'] ?? [], ['nombre', 'cantidad', 'precio', 'referencia'])); ?></textarea></div>
    </div>
    <?php return (string) ob_get_clean();
};
?>
<div class="space-y-5" data-module-root="gestion_taller">
    <?php if ($gtvOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($gtvMensaje); ?>"><p class="label-mono text-[10px] text-emerald-700" data-feedback-text="1"><?php echo s($gtvMensaje); ?></p></div>
    <?php elseif ($gtvError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $gtvError); ?>"><p class="label-mono text-[10px] text-red-700" data-feedback-text="1"><?php echo s((string) $gtvError); ?></p></div>
    <?php endif; ?>
    <?php ob_start(); ?>
    <a href="admin.php?view=gtv_vehiculos" hx-get="router.php?view=gtv_vehiculos" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gtv_vehiculos" data-guia="trabajos-volver" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Volver a vehículos</a>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Trabajos habituales';
    $moduleHeroDescription = 'Plantillas de operaciones y piezas que se añaden de golpe a la orden abierta de un vehículo desde su ficha.';
    require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gtv_trabajos'); include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <?php if ($gtvLista === []): ?>
        <p class="text-sm text-secondary" data-guia="trabajos-vacio">Aún no hay trabajos habituales. Créalos aquí o desde el historial de un vehículo («Guardar como trabajo habitual»).</p>
    <?php endif; ?>
    <?php foreach ($gtvLista as $t): ?>
        <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3" data-guia="trabajos-plantilla">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h3 class="font-display font-bold text-primary uppercase tracking-tight"><?php echo s((string) $t['nombre']); ?></h3>
                    <p class="label-mono text-[9px] text-secondary"><?php echo s($t['tipo_vehiculo'] ? ($gtvTipos[$t['tipo_vehiculo']]['label'] ?? $t['tipo_vehiculo']) : 'Cualquier vehículo'); ?> · <?php echo (int) $t['minutos']; ?> min · <?php echo s(gtv_dinero($t['importe'])); ?> sin impuestos · usado <?php echo (int) $t['usos']; ?> vez/veces</p>
                    <?php if (trim((string) ($t['descripcion'] ?? '')) !== ''): ?><p class="text-xs text-secondary mt-1"><?php echo s((string) $t['descripcion']); ?></p><?php endif; ?>
                </div>
                <form <?php echo $gtvForm('trab_eliminar'); ?> hx-confirm="¿Retirar este trabajo habitual?" data-guia="trabajos-retirar"><input type="hidden" name="trabajo_id" value="<?php echo (int) $t['id']; ?>"><button type="submit" class="label-mono text-[10px] text-secondary hover:text-red-600">Retirar</button></form>
            </div>
            <ul class="text-sm text-primary list-disc ml-5">
                <?php foreach ($t['mano_obra'] as $l): ?><li><?php echo s((string) $l['concepto']); ?> <span class="text-secondary text-xs">(<?php echo (int) $l['minutos']; ?> min)</span></li><?php endforeach; ?>
                <?php foreach ($t['piezas'] as $p): ?><li><?php echo s((string) $p['nombre']); ?> × <?php echo s(rtrim(rtrim(number_format((float) $p['cantidad'], 2, ',', ''), '0'), ',')); ?><?php echo ($p['referencia'] ?? '') !== '' ? ' <span class="text-secondary text-xs">' . s((string) $p['referencia']) . '</span>' : ''; ?></li><?php endforeach; ?>
            </ul>
            <details data-guia="trabajos-editar"><summary class="cursor-pointer label-mono text-[10px] text-tertiary">Editar</summary>
                <form <?php echo $gtvForm('trab_guardar'); ?> class="mt-3 space-y-3"><input type="hidden" name="trabajo_id" value="<?php echo (int) $t['id']; ?>"><?php echo $gtvCampos($t); ?><button type="submit" class="<?php echo s(ui_button_classes('primary', 'sm')); ?> inline-flex">Guardar</button></form>
            </details>
        </section>
    <?php endforeach; ?>

    <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3" data-guia="trabajos-nuevo">
        <h3 class="font-display font-bold text-primary uppercase tracking-tight">Nuevo trabajo habitual</h3>
        <form <?php echo $gtvForm('trab_guardar'); ?> class="space-y-3"><?php echo $gtvCampos([]); ?><button type="submit" class="<?php echo s(ui_button_classes('primary', 'sm')); ?> inline-flex">Crear</button></form>
    </section>
</div>
