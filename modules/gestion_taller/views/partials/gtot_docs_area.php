<?php
/**
 * Documentos de un área de la orden (diagnosis, presupuesto, control, cierre).
 * Se incluye desde views/gtot_orden.php con $gtotAreaDocs definido.
 */
$gtotAreaDocs = isset($gtotAreaDocs) ? (string) $gtotAreaDocs : 'general';
$gtotDocsLista = $gtotDocsArea($gtotAreaDocs);
$gtotAreaNombre = gtot_documento_areas()[$gtotAreaDocs] ?? 'General';
?>
<section class="<?php echo s($gtotCard); ?>">
    <?php echo $gtotTitulo('Documentos', 'Archivos de ' . mb_strtolower($gtotAreaNombre, 'UTF-8')); ?>
    <form <?php echo $gtotHx($gtotTab, 'documento_subir', true); ?> class="flex flex-wrap items-end gap-3">
        <?php echo $gtotHidden; ?><input type="hidden" name="area" value="<?php echo s($gtotAreaDocs); ?>">
        <div class="grow"><label class="<?php echo s($gtotLabel); ?>" for="gtot-doc-<?php echo s($gtotAreaDocs); ?>">Fichero</label>
            <input id="gtot-doc-<?php echo s($gtotAreaDocs); ?>" type="file" name="documento" required class="<?php echo s($gtotInput); ?>"></div>
        <button type="submit" class="<?php echo s($gtotBtn2); ?>">Subir</button>
    </form>
    <?php if ($gtotDocsLista === []): ?>
        <p class="text-xs text-secondary">Sin archivos en esta área.</p>
    <?php else: ?>
        <ul class="space-y-1">
            <?php foreach ($gtotDocsLista as $gtotDoc): ?>
                <li class="flex items-center justify-between gap-2 rounded-md border border-secondary/10 bg-neutral/30 px-3 py-2">
                    <a href="<?php echo s(app_path((string) $gtotDoc['ruta'])); ?>" target="_blank" rel="noopener" class="truncate text-xs font-semibold text-tertiary hover:underline"><?php echo s((string) $gtotDoc['nombre']); ?></a>
                    <span class="label-mono text-[9px] text-secondary shrink-0"><?php echo s(gtot_fecha((string) $gtotDoc['created_at'])); ?></span>
                    <form <?php echo $gtotHx($gtotTab, 'documento_eliminar'); ?> hx-confirm="¿Eliminar este archivo?"><?php echo $gtotHidden; ?><input type="hidden" name="documento_id" value="<?php echo (int) $gtotDoc['id']; ?>"><button type="submit" class="text-secondary hover:text-red-600" aria-label="Eliminar archivo"><i <?php echo core_icon_attrs('trash-2', 'h-4 w-4'); ?>></i></button></form>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
