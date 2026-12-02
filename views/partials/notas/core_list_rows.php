<?php
/**
 * Filas ricas de Notas para CoreList v2.
 *
 * El compositor aporta tabla, toolbar y paginación; este partial conserva las
 * interacciones, hover cards y acciones que pertenecen al dominio Notas.
 * Variables de entrada: $items, $deleteUrl, $managedCategoryColorByName.
 */
?>
<?php foreach ($items as $item): ?>
    <?php
    $itemId = (int) ($item['item_id'] ?? 0);
    $itemType = (string) ($item['item_type'] ?? 'core');
    $assigneeIdsCsv = implode(',', array_map(static fn (array $assignee): string => (string) ((int) ($assignee['id'] ?? 0)), (array) ($item['assignees'] ?? [])));
    $catPalette = notas_view_category_palette((string) ($item['category'] ?? 'General'), $managedCategoryColorByName);
    $relatedParts = [];
    if ((int) ($item['task_id'] ?? 0) > 0) {
        $taskLabel = trim((string) ($item['task_title'] ?? '')) ?: '#' . (int) $item['task_id'];
        $relatedParts[] = 'Tarea: ' . $taskLabel;
    }
    if ((int) ($item['client_id'] ?? 0) > 0) $relatedParts[] = 'Cliente: ' . (string) ($item['client_name'] ?? ('#' . (int) $item['client_id']));
    if ((int) ($item['prospect_id'] ?? 0) > 0) $relatedParts[] = 'Prospecto: ' . (string) ($item['prospect_name'] ?? ('#' . (int) $item['prospect_id']));
    if ($relatedParts === []) $relatedParts[] = 'Sin relación directa';
    $relatedSummary = implode(' · ', $relatedParts);
    $tooltipLines = $relatedParts;
    $sourceModule = trim((string) ($item['source_module'] ?? ''));
    $sourceRef = trim((string) ($item['source_ref'] ?? ''));
    if ($sourceModule !== '' || $sourceRef !== '') {
        $tooltipLines[] = 'Módulo: ' . ($sourceModule !== '' ? $sourceModule : '-');
        $tooltipLines[] = 'Referencia: ' . ($sourceRef !== '' ? $sourceRef : '-');
    }
    $tooltipText = implode("\n", $tooltipLines);
    ?>
    <tr id="note-anchor-<?php echo $itemId; ?>" data-core-list-row="<?php echo s($itemType . ':' . $itemId); ?>" data-note-anchor-id="<?php echo $itemId; ?>" data-note-context="1" data-note-id="<?php echo $itemId; ?>" data-note-type="<?php echo s($itemType); ?>" data-note-deletable="<?php echo (!empty($item['is_deletable']) && $itemType === 'core') ? '1' : '0'; ?>" class="group transition-all hover:bg-neutral/20 <?php echo !empty($item['is_manual']) ? '' : 'bg-neutral/10'; ?>">
        <td data-core-list-column="fecha" class="px-4 py-4 align-top">
            <?php $notaCreatedTs = strtotime((string) ($item['created_at'] ?? '')); ?>
            <?php if ($notaCreatedTs !== false): ?>
                <div data-core-list-cell="meta" data-core-list-cell-variant="datetime">
                    <p data-core-list-cell="primary"><?php echo s(date('d/m/Y', $notaCreatedTs)); ?></p>
                    <p data-core-list-cell="secondary"><?php echo s(date('H:i', $notaCreatedTs)); ?></p>
                </div>
            <?php else: ?>
                <span data-core-list-cell="identifier"><?php echo s((string) ($item['created_at'] ?? '')); ?></span>
            <?php endif; ?>
        </td>
        <td data-core-list-column="titulo" class="px-4 py-4">
            <div data-core-list-cell="meta">
                <button type="button" data-core-list-cell="primary" data-note-title-preview="1" class="relative text-left transition-colors hover:text-tertiary focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40" aria-haspopup="dialog" title="Abrir vista previa">
                    <span aria-hidden="true" class="absolute -left-4 top-1/2 h-3 w-3 -translate-y-1/2 rounded-full <?php echo s((string) ($catPalette['dot'] ?? 'bg-secondary')); ?>"></span>
                    <?php echo s((string) ($item['title'] ?? 'Nota')); ?>
                </button>
                <p data-core-list-cell="secondary"><?php echo s(notas_view_preview((string) ($item['content'] ?? ''), 150)); ?></p>
            </div>
            <?php $noteAssigneesLabel = notas_view_assignees_label((array) ($item['assignees'] ?? [])); ?>
            <?php if ($noteAssigneesLabel !== ''): ?><p class="mt-1 text-[10px] text-secondary">Asignados: <?php echo s($noteAssigneesLabel); ?></p><?php endif; ?>
        </td>
        <td data-core-list-column="categoria" class="px-4 py-4 align-top"><span class="inline-flex items-center rounded-md px-2 py-0.5 text-[11px] font-bold uppercase tracking-wide <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo s(notas_view_category_label((string) ($item['category'] ?? 'General'))); ?></span></td>
        <td data-core-list-column="vinculo" class="px-4 py-4">
            <p class="label-mono text-[9px] text-secondary"><?php echo s((string) ($item['origin_label'] ?? 'Notas')); ?></p>
            <div class="mt-1 flex items-center gap-2"><span class="max-w-[260px] truncate label-mono text-[9px] text-secondary"><?php echo s($relatedSummary); ?></span><span class="relative inline-flex items-center"><span class="peer inline-flex h-4 w-4 cursor-help items-center justify-center rounded-full border border-secondary/30 bg-white/70 text-[10px] text-secondary">i</span><span class="pointer-events-none absolute bottom-[130%] left-1/2 z-20 w-[260px] -translate-x-1/2 whitespace-pre-line rounded-md border border-secondary/20 bg-surface px-3 py-2 text-[10px] text-secondary opacity-0 shadow-xl transition-opacity duration-150 peer-hover:opacity-100"><?php echo s($tooltipText); ?></span></span></div>
            <div class="mt-2 flex flex-wrap gap-2">
                <?php if ((int) ($item['client_id'] ?? 0) > 0): ?><button type="button" hx-get="router.php?view=clientes&modo=detalle&id=<?php echo (int) $item['client_id']; ?>" hx-target="#main-content" class="<?php echo ui_button_classes('secondary', 'sm'); ?>" data-core-hover-card="1" data-hover-entity-type="client" data-hover-entity-id="<?php echo (int) $item['client_id']; ?>">Cliente</button><?php endif; ?>
                <?php if ((int) ($item['prospect_id'] ?? 0) > 0): ?><button type="button" hx-get="router.php?view=prospectos&modo=detalle&id=<?php echo (int) $item['prospect_id']; ?>" hx-target="#main-content" class="<?php echo ui_button_classes('secondary', 'sm'); ?>" data-core-hover-card="1" data-hover-entity-type="prospect" data-hover-entity-id="<?php echo (int) $item['prospect_id']; ?>">Prospecto</button><?php endif; ?>
            </div>
        </td>
        <td data-core-list-column="acciones" class="px-4 py-4 align-top text-right"><div class="flex items-center justify-end gap-2 opacity-100 transition-opacity duration-200 md:opacity-0 md:group-hover:opacity-100">
            <?php if ($itemType === 'core'): ?><button type="button" data-core-media-picker-open="1" data-core-media-entity-type="note" data-core-media-entity-id="<?php echo $itemId; ?>" data-core-media-target-label="Archivos de la nota #<?php echo $itemId; ?>" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Medios" aria-label="Abrir medios de la nota"><svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21.44 11.05 12.25 20.24a6 6 0 01-8.49-8.49l9.19-9.19a4 4 0 115.66 5.66l-9.2 9.19a2 2 0 11-2.83-2.83l8.49-8.48"></path></svg></button><?php endif; ?>
            <button type="button" data-note-action="view" data-item-id="<?php echo $itemId; ?>" data-item-type="<?php echo s($itemType); ?>" data-title="<?php echo s((string) ($item['title'] ?? '')); ?>" data-content="<?php echo s((string) ($item['content'] ?? '')); ?>" data-content-json="<?php echo s((string) ($item['content_json'] ?? '')); ?>" data-category-raw="<?php echo s((string) ($item['category'] ?? 'General')); ?>" data-created-at="<?php echo s((string) ($item['created_at'] ?? '')); ?>" data-origin-label="<?php echo s((string) ($item['origin_label'] ?? 'Notas')); ?>" data-media-ids="<?php echo s(implode(',', array_map('intval', $item['media_ids'] ?? []))); ?>" data-assignee-names="<?php echo s(notas_view_assignees_label((array) ($item['assignees'] ?? []))); ?>" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Vista previa" aria-label="Vista previa"><svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.27 2.943 9.542 7-1.273 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg></button>
            <button type="button" data-note-action="edit" data-editable="<?php echo !empty($item['is_editable']) ? '1' : '0'; ?>" data-item-id="<?php echo $itemId; ?>" data-item-type="<?php echo s($itemType); ?>" data-title="<?php echo s((string) ($item['title'] ?? '')); ?>" data-content="<?php echo s((string) ($item['content'] ?? '')); ?>" data-content-json="<?php echo s((string) ($item['content_json'] ?? '')); ?>" data-category="<?php echo s((string) ($item['category'] ?? 'General')); ?>" data-client-id="<?php echo (int) ($item['client_id'] ?? 0); ?>" data-prospect-id="<?php echo (int) ($item['prospect_id'] ?? 0); ?>" data-task-id="<?php echo (int) ($item['task_id'] ?? 0); ?>" data-media-id="<?php echo (int) ($item['media_id'] ?? 0); ?>" data-media-ids="<?php echo s(implode(',', array_map('intval', $item['media_ids'] ?? []))); ?>" data-assignee-ids="<?php echo s($assigneeIdsCsv); ?>" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Editar" aria-label="Editar"><svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 00-2-2v-5M16.5 3.5a2.121 2.121 0 113 3L12 14l-4 1 1-4 7.5-7.5z"></path></svg></button>
            <?php if (!empty($item['is_deletable']) && $itemType === 'core'): ?><form hx-post="<?php echo s($deleteUrl); ?>" hx-target="#main-content" onsubmit="return confirm('¿Eliminar esta nota?');"><input type="hidden" name="id" value="<?php echo $itemId; ?>"><button type="submit" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Eliminar" aria-label="Eliminar"><svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M9 7V4a1 1 0 011-1h4a1 1 0 011 1v3m-7 0h8"></path></svg></button></form><?php endif; ?>
        </div></td>
    </tr>
<?php endforeach; ?>
