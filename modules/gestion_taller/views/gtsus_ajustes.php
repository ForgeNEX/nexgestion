<?php
/**
 * Sustitución coche · ajustes: condiciones de serie de la cesión y firma del
 * taller que se imprime en todos los documentos (se puede dejar vacía y
 * firmar a mano).
 */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/sustitucion.php';

gtsus_ensure_schema($pdo);
$gtsusOk = null;
$gtsusError = null;
$gtsusMensaje = '';
if (isset($module_action_result) && is_array($module_action_result)) {
    $gtsusOk = ($module_action_result['ok'] ?? false) === true;
    $gtsusError = $module_action_result['error'] ?? null;
    $gtsusMensaje = (string) ($module_action_result['message'] ?? '');
}
$gtsusAj = gtsus_ajustes($pdo);
$gtsusUrl = s('router.php?view=gtsus_ajustes&action=sus_ajustes_guardar');
$gtsusLabel = 'block ' . ui_field_label_classes('sm');
$gtsusCard = 'bg-surface rounded-lg border border-secondary/10 p-5 space-y-4';
?>
<div class="space-y-5" data-module-root="gestion_taller" data-gtsus-ajustes="1">
    <?php if ($gtsusOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($gtsusMensaje); ?>"><p class="label-mono text-[10px] text-emerald-700" data-feedback-text="1"><?php echo s($gtsusMensaje); ?></p></div>
    <?php elseif ($gtsusError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $gtsusError); ?>"><p class="label-mono text-[10px] text-red-700" data-feedback-text="1"><?php echo s((string) $gtsusError); ?></p></div>
    <?php endif; ?>

    <?php ob_start(); ?>
    <a href="admin.php?view=gtsus_lista" hx-get="router.php?view=gtsus_lista" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gtsus_lista" data-guia="sus-aj-volver" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Volver a cesiones</a>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Ajustes de la cesión';
    $moduleHeroDescription = 'Texto de las condiciones que firma el cliente y firma del taller para el documento.';
    require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gtsus_ajustes'); include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <form method="post" action="<?php echo $gtsusUrl; ?>" hx-post="<?php echo $gtsusUrl; ?>" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 xl:grid-cols-3 gap-5 items-start">
        <section class="<?php echo s($gtsusCard); ?> xl:col-span-2" data-guia="sus-aj-condiciones">
            <label for="gtsus-condiciones" class="<?php echo s($gtsusLabel); ?>">Condiciones de la cesión (de serie en cada documento nuevo)</label>
            <textarea id="gtsus-condiciones" name="condiciones" rows="16" class="<?php echo s(ui_field_classes('textarea')); ?> text-sm"><?php echo s($gtsusAj['condiciones']); ?></textarea>
            <p class="text-[11px] text-secondary">Déjalo vacío para volver al texto de serie. Los documentos ya creados conservan el texto con el que se firmaron.</p>
        </section>
        <section class="<?php echo s($gtsusCard); ?>">
            <div><label for="gtsus-firmante" class="<?php echo s($gtsusLabel); ?>">Firma en nombre del taller</label><input id="gtsus-firmante" name="firmante_taller" value="<?php echo s($gtsusAj['firmante_taller']); ?>" placeholder="Nombre y cargo" class="<?php echo s(ui_field_classes('text')); ?>"></div>
            <?php if ($gtsusAj['firma_taller'] !== ''): ?>
                <div class="space-y-1" data-guia="sus-aj-firma-guardada">
                    <p class="<?php echo s($gtsusLabel); ?>">Firma guardada</p>
                    <img src="<?php echo s($gtsusAj['firma_taller']); ?>" alt="Firma del taller" class="h-20 rounded border border-secondary/20 bg-white">
                    <label class="inline-flex items-center gap-2 text-xs text-secondary"><input type="checkbox" name="firma_borrar" value="1"> Quitar la firma (se firmará a mano)</label>
                </div>
            <?php endif; ?>
            <div data-gtsus-firma="taller" class="space-y-2">
                <p class="<?php echo s($gtsusLabel); ?>"><?php echo $gtsusAj['firma_taller'] !== '' ? 'Firmar de nuevo' : 'Firma del taller'; ?></p>
                <div class="rounded-lg border border-dashed border-secondary/30 bg-white overflow-hidden"><canvas class="block w-full h-[150px] touch-none" data-gtsus-firma-canvas="1" aria-label="Recuadro de firma del taller"></canvas></div>
                <input type="hidden" name="firma_taller" value="" data-gtsus-firma-dato="1">
                <button type="button" data-gtsus-firma-limpiar="1" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Borrar</button>
            </div>
            <p class="text-[11px] text-secondary">Se copia en cada cesión nueva. Sin firma guardada, el documento sale con el hueco para firmar a mano.</p>
            <button type="submit" data-guia="sus-aj-guardar" class="<?php echo s(ui_button_classes('primary', 'sm')); ?> inline-flex items-center gap-2 w-full justify-center"><i <?php echo core_icon_attrs('save', 'h-4 w-4'); ?>></i>Guardar ajustes</button>
        </section>
    </form>
</div>
<?php include __DIR__ . '/partials/gtsus_js.php'; ?>
