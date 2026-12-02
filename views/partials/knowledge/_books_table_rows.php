<?php
/**
 * Filas de libros para CoreList v2.
 *
 * El compositor posee la tabla y su ciclo de vida; Knowledge conserva sus
 * enlaces HTMX y sus acciones de lectura/edición.
 */
?>
<?php foreach ($knowledgeBookRows as $bookRow): ?>
    <?php
    $rowBookId = (int) ($bookRow['id'] ?? 0);
    $rowReadParams = [
        'modo' => 'leer',
        'book_id' => $rowBookId,
        'article_id' => (int) ($bookRow['first_article_id'] ?? 0),
        'page_id' => (int) ($bookRow['first_page_id'] ?? 0),
    ];
    ?>
    <tr data-core-list-row="<?php echo $rowBookId; ?>" class="group transition hover:bg-neutral/30">
        <td data-core-list-column="id" class="px-6 py-5"><span data-core-list-cell="identifier">#<?php echo $rowBookId; ?></span></td>
        <td data-core-list-column="libro" class="px-6 py-5 align-top">
            <div data-core-list-cell="meta">
                <a
                    <?php echo $knowledgeHtmxAttrs($rowReadParams); ?>
                    href="<?php echo s($knowledgeAdminUrl($rowReadParams)); ?>"
                    data-core-list-cell="primary"
                    class="block transition hover:text-tertiary"
                ><?php echo s((string) ($bookRow['title'] ?? 'Biblioteca')); ?></a>
                <p data-core-list-cell="secondary"><?php echo s(trim((string) ($bookRow['description'] ?? '')) !== '' ? (string) ($bookRow['description'] ?? '') : 'Libro sin descripción todavía.'); ?></p>
            </div>
        </td>
        <td data-core-list-column="resumen" class="px-6 py-5 align-top">
            <div class="space-y-1 text-sm text-secondary">
                <p><?php echo s((string) ($bookRow['owner_name_resolved'] ?? 'Sin responsable')); ?></p>
                <p class="label-mono text-[10px] uppercase tracking-[0.18em] text-secondary/80"><?php echo strtolower((string) ($bookRow['visibility'] ?? 'internal')) === 'portal_shared' ? 'Visible en portal' : 'Uso interno'; ?></p>
            </div>
        </td>
        <td data-core-list-column="indices" class="px-6 py-5 text-sm text-primary"><?php echo (int) ($bookRow['article_count_visible'] ?? 0); ?></td>
        <td data-core-list-column="paginas" class="px-6 py-5 text-sm text-primary"><?php echo (int) ($bookRow['page_count_visible'] ?? 0); ?></td>
        <td data-core-list-column="estado" class="px-6 py-5">
            <div class="flex flex-wrap gap-2">
                <?php if (!empty($knowledgeCanEditContent)): ?>
                    <form
                        method="post"
                        action="<?php echo s($knowledgeBookStatusActionUrl); ?>"
                        hx-post="<?php echo s($knowledgeBookStatusActionUrl); ?>"
                        hx-target="#main-content"
                        hx-swap="innerHTML"
                        hx-push-url="<?php echo s($knowledgeListAdminUrl); ?>"
                    >
                        <input type="hidden" name="id" value="<?php echo $rowBookId; ?>">
                        <label class="sr-only" for="knowledge-book-status-<?php echo $rowBookId; ?>">Estado de la biblioteca</label>
                        <select id="knowledge-book-status-<?php echo $rowBookId; ?>" name="status" data-core-select data-core-select-search="false" class="w-36 <?php echo ui_field_classes('select', 'md', 'auto'); ?>" onchange="this.form.requestSubmit()">
                            <?php foreach (knowledge_status_options() as $statusValue => $statusLabel): ?>
                                <option value="<?php echo s($statusValue); ?>" <?php echo knowledge_normalize_status((string) ($bookRow['status'] ?? 'draft')) === $statusValue ? 'selected' : ''; ?>><?php echo s($statusLabel); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                <?php else: ?>
                    <span class="w-fit <?php echo s($statusChipMap[strtolower((string) ($bookRow['status'] ?? 'draft'))] ?? ui_badge_classes('slate', 'soft', 'sm')); ?>">
                        <?php echo s(knowledge_status_label((string) ($bookRow['status'] ?? 'draft'))); ?>
                    </span>
                <?php endif; ?>
                <span class="w-fit <?php echo s($visibilityChipMap[strtolower((string) ($bookRow['visibility'] ?? 'internal'))] ?? ui_badge_classes('slate', 'soft', 'sm')); ?>">
                    <?php echo s(knowledge_visibility_label((string) ($bookRow['visibility'] ?? 'internal'))); ?>
                </span>
            </div>
        </td>
        <td data-core-list-column="actualizado" class="px-6 py-5 text-secondary"><span data-core-list-cell="identifier"><?php echo s((string) ($bookRow['updated_sort'] ?? '')); ?></span></td>
        <td data-core-list-column="acciones" class="px-6 py-5">
            <div class="knowledge-row-actions">
                <a
                    <?php echo $knowledgeHtmxAttrs($rowReadParams); ?>
                    href="<?php echo s($knowledgeAdminUrl($rowReadParams)); ?>"
                    class="knowledge-row-action-btn"
                    title="Abrir libro"
                    aria-label="Abrir libro"
                ><svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12Z"></path><circle cx="12" cy="12" r="3"></circle></svg></a>
                <a
                    <?php echo $knowledgeHtmxAttrs(['modo' => 'paginas', 'book_id' => $rowBookId]); ?>
                    href="<?php echo s($knowledgeAdminUrl(['modo' => 'paginas', 'book_id' => $rowBookId])); ?>"
                    class="knowledge-row-action-btn"
                    title="Editar páginas"
                    aria-label="Editar páginas"
                ><svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"></path><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"></path></svg></a>
            </div>
        </td>
    </tr>
<?php endforeach; ?>
