<?php
$pageEditorBookId = (int) ($selectedPage['book_id'] ?? ($selectedBook['id'] ?? $bookFilter));
$pageEditorArticleId = (int) ($selectedPage['article_id'] ?? ($selectedArticle['id'] ?? $articleFilter));
$pageEditorSortOrder = (int) ($selectedPage['sort_order'] ?? 0);
$knowledgePageTypeOptions = knowledge_page_type_options();
if ($pageEditorSortOrder <= 0) {
    $lastArticlePage = $selectedArticlePages !== [] ? $selectedArticlePages[array_key_last($selectedArticlePages)] : null;
    $pageEditorSortOrder = ((int) ($lastArticlePage['sort_order'] ?? 0)) + 10;
    if ($pageEditorSortOrder <= 0) {
        $pageEditorSortOrder = 10;
    }
}
?>
<div class="space-y-6" x-data="{ tab: 'content' }">
    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-4 rounded-3xl border border-secondary/10 bg-white p-5 shadow-xs">
            <div>
                <p class="label-mono text-[10px] uppercase tracking-[0.28em] text-secondary">Paginas</p>
                <h2 class="mt-2 font-display text-2xl text-primary"><?php echo $selectedPage ? 'Editar pagina' : 'Nueva pagina'; ?></h2>
            </div>
            <?php if ($selectedPage): ?>
                <div class="ui-selectable-track flex rounded-2xl p-1">
                    <button @click="tab = 'content'" :aria-pressed="tab === 'content'" class="<?php echo ui_selectable_classes('segment'); ?> rounded-2xl px-4 py-2 text-sm transition-all">Contenido</button>
                    <button @click="tab = 'steps'" :aria-pressed="tab === 'steps'" class="<?php echo ui_selectable_classes('segment'); ?> rounded-2xl px-4 py-2 text-sm transition-all">Pasos</button>
                    <button @click="tab = 'meta'" :aria-pressed="tab === 'meta'" class="<?php echo ui_selectable_classes('segment'); ?> rounded-2xl px-4 py-2 text-sm transition-all">Meta</button>
                </div>
            <?php endif; ?>
        </div>

        <div x-show="tab === 'content'" class="space-y-6">
            <section class="rounded-3xl border border-secondary/10 bg-white p-6 shadow-xs">
                <form method="post" data-knowledge-editor-form="1" hx-post="router.php?view=knowledge&modo=paginas&book_id=<?php echo $pageEditorBookId; ?>&article_id=<?php echo $pageEditorArticleId; ?>&page_id=<?php echo (int) ($selectedPage['id'] ?? 0); ?>&action=<?php echo $selectedPage ? 'update_page' : 'create_page'; ?>" hx-target="#main-content" class="space-y-5">
                    <?php if ($selectedPage): ?>
                        <input type="hidden" name="id" value="<?php echo (int) ($selectedPage['id'] ?? 0); ?>">
                    <?php endif; ?>
                    <div class="grid gap-4 md:grid-cols-2">
                        <select name="book_id" data-core-select data-core-select-placeholder="Biblioteca" class="<?php echo ui_field_classes('select'); ?>" required>
                            <option value="0">Selecciona biblioteca</option>
                            <?php foreach ($books as $book): ?>
                                <option value="<?php echo (int) ($book['id'] ?? 0); ?>" <?php echo $pageEditorBookId === (int) ($book['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($book['title'] ?? 'Biblioteca')); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select name="article_id" data-core-select data-core-select-placeholder="Articulo" class="<?php echo ui_field_classes('select'); ?>" required>
                            <option value="0">Selecciona articulo</option>
                            <?php foreach ($articles as $article): ?>
                                <option value="<?php echo (int) ($article['id'] ?? 0); ?>" <?php echo $pageEditorArticleId === (int) ($article['id'] ?? 0) ? 'selected' : ''; ?>>
                                    <?php echo s((string) ($article['book_title'] ?? '')); ?> / <?php echo s((string) ($article['title'] ?? 'Articulo')); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <input type="text" name="title" value="<?php echo s((string) ($selectedPage['title'] ?? '')); ?>" class="font-semibold <?php echo ui_field_classes('text'); ?>" placeholder="Titulo de la pagina" required>
                    <textarea name="summary" rows="2" class="<?php echo ui_field_classes('textarea'); ?>" placeholder="Resumen breve visible en el indice"><?php echo s((string) ($selectedPage['summary'] ?? '')); ?></textarea>
                    <div id="knowledge-content-editor" class="rounded-2xl border border-secondary/20 bg-white p-4 min-h-[420px]"></div>
                    <textarea id="knowledge-content-html" name="content_html" rows="10" class="hidden"><?php echo s((string) ($selectedPage['content_html'] ?? '')); ?></textarea>
                    <input type="hidden" id="knowledge-content-json" name="content_json" value="<?php echo s((string) ($selectedPage['content_json'] ?? '')); ?>">
                    <input type="hidden" id="knowledge-content-text" name="content_text" value="<?php echo s((string) ($selectedPage['content_text'] ?? '')); ?>">
                    <div class="grid gap-4 md:grid-cols-3 xl:grid-cols-6">
                        <select name="page_type" data-core-select data-core-select-search="false" data-core-select-placeholder="Tipo documental" class="<?php echo ui_field_classes('select'); ?>">
                            <?php foreach ($knowledgePageTypeOptions as $typeKey => $typeLabel): ?>
                                <option value="<?php echo s($typeKey); ?>" <?php echo knowledge_normalize_page_type((string) ($selectedPage['page_type'] ?? 'general')) === $typeKey ? 'selected' : ''; ?>><?php echo s($typeLabel); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select name="owner_user_id" data-core-select data-core-select-placeholder="Responsable" class="<?php echo ui_field_classes('select'); ?>">
                            <option value="0">Sin responsable</option>
                            <?php foreach ($allUsers as $user): ?>
                                <option value="<?php echo (int) ($user['id'] ?? 0); ?>" <?php echo (int) ($selectedPage['owner_user_id'] ?? 0) === (int) ($user['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($user['name'] ?? 'Usuario')); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select name="status" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
                            <?php foreach (knowledge_status_options() as $statusValue => $statusLabel): ?>
                                <?php if ($statusValue === 'published' && knowledge_normalize_status((string) ($selectedPage['status'] ?? 'draft')) !== 'published') { continue; } ?>
                                <option value="<?php echo s($statusValue); ?>" <?php echo knowledge_normalize_status((string) ($selectedPage['status'] ?? 'draft')) === $statusValue ? 'selected' : ''; ?>><?php echo s($statusLabel); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select name="visibility" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
                            <?php foreach (knowledge_visibility_options() as $visibilityValue => $visibilityLabel): ?>
                                <option value="<?php echo s($visibilityValue); ?>" <?php echo knowledge_normalize_visibility((string) ($selectedPage['visibility'] ?? 'internal')) === $visibilityValue ? 'selected' : ''; ?>><?php echo s($visibilityLabel); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <label class="block">
                            <span class="mb-1 block label-mono text-[10px] uppercase tracking-[0.18em] text-secondary">Orden</span>
                            <input type="number" name="sort_order" min="1" step="1" value="<?php echo $pageEditorSortOrder; ?>" class="<?php echo ui_field_classes('text'); ?>" placeholder="10">
                        </label>
                        <label class="block">
                            <span class="mb-1 block label-mono text-[10px] uppercase tracking-[0.18em] text-secondary">Revisar antes de</span>
                            <input type="date" name="review_due_at" value="<?php echo s((string) ($selectedPage['review_due_at'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                        </label>
                        <label class="block">
                            <span class="mb-1 block label-mono text-[10px] uppercase tracking-[0.18em] text-secondary">Caduca el</span>
                            <input type="date" name="expires_at" value="<?php echo s((string) ($selectedPage['expires_at'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                        </label>
                    </div>
                    <?php if (!$selectedPage): ?>
                        <p class="text-xs leading-5 text-secondary">Al crear una página sin contenido, el tipo documental añade una estructura inicial editable para no empezar desde cero.</p>
                    <?php endif; ?>
                    <?php if ($selectedPage): ?>
                        <input type="text" name="publication_note" value="" class="<?php echo ui_field_classes('text'); ?>" placeholder="Nota opcional para esta publicación: qué cambia y por qué">
                    <?php endif; ?>
                    <div class="flex flex-wrap items-center gap-3 pt-2">
                        <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>"><?php echo $selectedPage ? 'Guardar pagina' : 'Crear pagina'; ?></button>
                        <?php if ($selectedPage): ?>
                            <button type="submit" formmethod="post" formaction="router.php?view=knowledge&modo=paginas&book_id=<?php echo $pageEditorBookId; ?>&article_id=<?php echo $pageEditorArticleId; ?>&page_id=<?php echo (int) ($selectedPage['id'] ?? 0); ?>&action=publish_page" hx-post="router.php?view=knowledge&modo=paginas&book_id=<?php echo $pageEditorBookId; ?>&article_id=<?php echo $pageEditorArticleId; ?>&page_id=<?php echo (int) ($selectedPage['id'] ?? 0); ?>&action=publish_page" hx-target="#main-content" hx-confirm="¿Publicar esta revisión? El equipo y el portal verán este contenido." name="id" value="<?php echo (int) ($selectedPage['id'] ?? 0); ?>" class="inline-flex h-11 items-center rounded-2xl bg-emerald-600 px-5 label-mono text-[11px] uppercase tracking-[0.18em] text-white">Publicar revisión</button>
                            <button type="submit" formmethod="post" formaction="router.php?view=knowledge&modo=paginas&book_id=<?php echo $pageEditorBookId; ?>&article_id=<?php echo $pageEditorArticleId; ?>&action=delete_page" hx-post="router.php?view=knowledge&modo=paginas&book_id=<?php echo $pageEditorBookId; ?>&article_id=<?php echo $pageEditorArticleId; ?>&action=delete_page" hx-target="#main-content" hx-confirm="¿Eliminar esta pagina?" name="id" value="<?php echo (int) ($selectedPage['id'] ?? 0); ?>" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Eliminar</button>
                        <?php endif; ?>
                    </div>
                    <?php if ($selectedPage): ?>
                        <p class="text-xs leading-5 text-secondary">Guardar actualiza el borrador de trabajo. Solo <strong>Publicar revisión</strong> reemplaza la versión que puede leer el equipo o el portal.</p>
                    <?php endif; ?>
                </form>
            </section>
        </div>
        <?php if ($selectedPage): ?>
            <div x-show="tab === 'steps'" class="space-y-6" style="display:none;">
                <section class="rounded-3xl border border-secondary/10 bg-white p-6 shadow-xs">
                    <div class="mb-5">
                        <p class="label-mono text-[10px] uppercase tracking-[0.28em] text-secondary">Secuencia</p>
                        <h3 class="font-display text-2xl text-primary">Pasos del articulo</h3>
                    </div>
                    <form method="post" hx-post="router.php?view=knowledge&modo=paginas&book_id=<?php echo $pageEditorBookId; ?>&article_id=<?php echo $pageEditorArticleId; ?>&page_id=<?php echo (int) ($selectedPage['id'] ?? 0); ?>&action=save_steps_bulk" hx-target="#main-content" class="space-y-4" id="knowledge-steps-form">
                        <input type="hidden" name="page_id" value="<?php echo (int) ($selectedPage['id'] ?? 0); ?>">
                        <input type="hidden" name="steps_json" id="knowledge-steps-json" value="">
                        <div id="knowledge-steps-list" class="space-y-3">
                            <?php foreach ($selectedPageSteps as $step): ?>
                                <div class="rounded-2xl border border-secondary/10 bg-white/70 p-4 space-y-3" data-step-row="1">
                                    <input type="text" data-step-title="1" class="<?php echo ui_field_classes('text'); ?>" value="<?php echo s((string) ($step['title'] ?? '')); ?>" placeholder="Titulo del paso">
                                    <textarea data-step-body="1" rows="3" class="<?php echo ui_field_classes('textarea'); ?>" placeholder="Detalle del paso"><?php echo s((string) ($step['body'] ?? '')); ?></textarea>
                                    <div class="flex items-center justify-between gap-3">
                                        <label class="inline-flex items-center gap-2 text-sm text-primary">
                                            <input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" data-step-required="1" <?php echo !empty($step['is_required']) ? 'checked' : ''; ?>>
                                            Obligatorio
                                        </label>
                                        <button type="button" class="<?php echo ui_button_classes('secondary', 'md'); ?>" data-step-remove="1">Quitar</button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="flex flex-wrap gap-3">
                            <button type="button" id="knowledge-step-add" class="inline-flex h-10 items-center rounded-2xl border border-dashed border-secondary/30 bg-surface px-4 label-mono text-[10px] uppercase tracking-[0.18em] text-primary">Añadir paso</button>
                            <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Guardar secuencia</button>
                        </div>
                    </form>
                </section>
            </div>

            <div x-show="tab === 'meta'" class="space-y-6" style="display:none;">
                <div class="grid gap-6 xl:grid-cols-2">
                    <section class="rounded-3xl border border-secondary/10 bg-white p-6 shadow-xs">
                        <div class="mb-5">
                            <p class="label-mono text-[10px] uppercase tracking-[0.28em] text-secondary">Adjuntos</p>
                            <h3 class="font-display text-2xl text-primary">Archivos de apoyo</h3>
                        </div>
                        <form method="post" enctype="multipart/form-data" hx-post="router.php?view=knowledge&modo=paginas&book_id=<?php echo $pageEditorBookId; ?>&article_id=<?php echo $pageEditorArticleId; ?>&page_id=<?php echo (int) ($selectedPage['id'] ?? 0); ?>&action=upload_attachment" hx-target="#main-content" class="space-y-4" id="knowledge-attachments-form">
                            <input type="hidden" name="page_id" value="<?php echo (int) ($selectedPage['id'] ?? 0); ?>">
                            <input
                                id="knowledge-attachments-input"
                                type="file"
                                name="attachments[]"
                                multiple
                                data-core-filepond
                                data-core-filepond-store-as-file="true"
                                data-core-filepond-multiple="true"
                                data-core-filepond-max-files="5"
                                data-core-filepond-max-file-size="15MB"
                                data-core-filepond-label-idle="Arrastra adjuntos o <span class=&quot;filepond--label-action&quot;>explora tu equipo</span>"
                                class="<?php echo ui_field_classes('file'); ?>"
                            >
                            <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Subir adjuntos</button>
                        </form>
                        <div class="mt-5 space-y-2 border-t border-secondary/10 pt-5">
                            <?php if ($selectedPageAttachments === []): ?>
                                <p class="text-sm text-secondary">Sin adjuntos todavia.</p>
                            <?php else: ?>
                                <?php foreach ($selectedPageAttachments as $attachment): ?>
                                    <a href="router.php?view=knowledge&action=download_attachment&id=<?php echo (int) ($attachment['id'] ?? 0); ?>" class="flex items-center justify-between rounded-xl border border-secondary/10 bg-surface px-4 py-3 text-sm text-primary">
                                        <span class="truncate pr-3"><?php echo s((string) ($attachment['original_name'] ?? 'Adjunto')); ?></span>
                                        <span class="text-xs text-secondary">Descargar</span>
                                    </a>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </section>

                    <section class="rounded-3xl border border-secondary/10 bg-white p-6 shadow-xs">
                        <div class="mb-5">
                            <p class="label-mono text-[10px] uppercase tracking-[0.28em] text-secondary">Tags</p>
                            <h3 class="font-display text-2xl text-primary">Clasificacion</h3>
                        </div>
                        <form method="post" hx-post="router.php?view=knowledge&modo=paginas&book_id=<?php echo $pageEditorBookId; ?>&article_id=<?php echo $pageEditorArticleId; ?>&page_id=<?php echo (int) ($selectedPage['id'] ?? 0); ?>&action=save_tags" hx-target="#main-content" class="space-y-4">
                            <input type="hidden" name="page_id" value="<?php echo (int) ($selectedPage['id'] ?? 0); ?>">
                            <input type="hidden" id="knowledge-tag-names-csv" name="tag_names_csv" value="<?php echo s(implode(', ', array_map(static fn(array $tag): string => (string) ($tag['name'] ?? ''), $selectedPageTags))); ?>">
                            <input type="text" id="knowledge-page-tags-input" class="<?php echo ui_field_classes('text'); ?>" placeholder="Añade tags">
                            <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Guardar tags</button>
                        </form>
                        <div class="mt-5 space-y-3 border-t border-secondary/10 pt-5">
                            <?php foreach ($activityFeed as $activity): ?>
                                <article class="rounded-2xl border border-secondary/10 bg-surface px-4 py-3">
                                    <div class="flex items-start justify-between gap-3">
                                        <div>
                                            <p class="text-sm font-semibold text-primary"><?php echo s((string) ($activity['event_type'] ?? 'knowledge.updated')); ?></p>
                                            <p class="text-xs text-secondary">Por <?php echo s((string) ($activity['actor_name'] ?? 'Sistema')); ?></p>
                                        </div>
                                        <span class="text-[10px] text-secondary"><?php echo s((string) ($activity['created_at'] ?? '')); ?></span>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    </section>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($selectedPage): ?>
    <section class="rounded-3xl border border-secondary/10 bg-white p-5 shadow-xs">
        <div class="space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="label-mono text-[10px] uppercase tracking-[0.28em] text-secondary">Índice del artículo</p>
                    <h3 class="mt-2 font-display text-2xl text-primary">Paginas del articulo</h3>
                    <p class="mt-2 text-sm leading-6 text-secondary">Cada pagina guarda el contenido completo del documento. Los articulos actuan como indice estructural y la pagina es la unidad principal de trabajo.</p>
                </div>
                <a
                    <?php echo $knowledgeHtmxAttrs(['modo' => 'lista', 'book_id' => $pageEditorBookId]); ?>
                    href="<?php echo s($knowledgeAdminUrl(['modo' => 'lista', 'book_id' => $pageEditorBookId])); ?>"
                    class="inline-flex h-10 items-center rounded-2xl border border-secondary/15 bg-white px-4 label-mono text-[10px] uppercase tracking-[0.18em] text-primary"
                >Volver a libros</a>
            </div>

            <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                <?php foreach ($selectedArticlePages as $page): ?>
                    <?php
                    $pageId = (int) ($page['id'] ?? 0);
                    $pageParams = [
                        'modo' => 'paginas',
                        'book_id' => (int) ($page['book_id'] ?? $pageEditorBookId),
                        'article_id' => (int) ($page['article_id'] ?? $pageEditorArticleId),
                        'page_id' => $pageId,
                    ];
                    $isCurrentPageCard = $selectedPageId === $pageId || (int) ($selectedPage['id'] ?? 0) === $pageId;
                    ?>
                    <article <?php echo ui_selected_attribute($isCurrentPageCard, 'data'); ?> class="<?php echo ui_selectable_classes('card'); ?> rounded-2xl border px-4 py-4 transition-all">
                        <a
                            <?php echo $knowledgeHtmxAttrs($pageParams); ?>
                            href="<?php echo s($knowledgeAdminUrl($pageParams)); ?>"
                            class="block"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <span class="block text-sm font-semibold text-primary"><?php echo s((string) ($page['title'] ?? 'Pagina')); ?></span>
                                    <span class="mt-1 block text-xs text-secondary"><?php echo s(trim((string) ($page['summary'] ?? '')) !== '' ? (string) ($page['summary'] ?? '') : 'Sin resumen.'); ?></span>
                                </div>
                                <span class="inline-flex rounded-full px-2 py-1 label-mono text-[9px] uppercase tracking-[0.12em] <?php echo ui_badge_skin_classes('neutral'); ?>">#<?php echo (int) ($page['sort_order'] ?? 0); ?></span>
                            </div>
                        </a>
                        <div class="mt-4 flex flex-wrap items-end gap-2 border-t border-secondary/10 pt-4">
                            <form method="post" hx-post="router.php?view=knowledge&modo=paginas&book_id=<?php echo $pageEditorBookId; ?>&article_id=<?php echo $pageEditorArticleId; ?>&page_id=<?php echo $selectedPageId; ?>&action=update_page_order" hx-target="#main-content" class="flex items-end gap-2">
                                <input type="hidden" name="id" value="<?php echo $pageId; ?>">
                                <label class="block">
                                    <span class="mb-1 block label-mono text-[9px] uppercase tracking-[0.16em] text-secondary">Orden</span>
                                    <input type="number" name="sort_order" min="1" step="1" value="<?php echo (int) ($page['sort_order'] ?? 10); ?>" class="w-20 <?php echo ui_field_classes('text', 'md', 'auto'); ?>">
                                </label>
                                <button type="submit" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Ordenar</button>
                            </form>
                            <a
                                <?php echo $knowledgeHtmxAttrs($pageParams); ?>
                                href="<?php echo s($knowledgeAdminUrl($pageParams)); ?>"
                                class="inline-flex h-10 items-center rounded-2xl border border-secondary/15 bg-white px-3 label-mono text-[10px] uppercase tracking-[0.18em] text-primary"
                            >Editar</a>
                            <form method="post" hx-post="router.php?view=knowledge&modo=paginas&book_id=<?php echo $pageEditorBookId; ?>&article_id=<?php echo $pageEditorArticleId; ?>&action=delete_page" hx-target="#main-content" hx-confirm="¿Eliminar esta pagina?" class="inline-flex">
                                <input type="hidden" name="id" value="<?php echo $pageId; ?>">
                                <button type="submit" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Eliminar</button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
                <?php if ($selectedArticle): ?>
                    <a
                        <?php echo $knowledgeHtmxAttrs([
                            'modo' => 'paginas',
                            'book_id' => $pageEditorBookId,
                            'article_id' => $pageEditorArticleId,
                        ]); ?>
                        href="<?php echo s($knowledgeAdminUrl([
                            'modo' => 'paginas',
                            'book_id' => $pageEditorBookId,
                            'article_id' => $pageEditorArticleId,
                        ])); ?>"
                        class="block rounded-2xl border border-dashed border-secondary/20 bg-surface px-4 py-3 text-sm text-secondary transition hover:border-secondary/30 hover:bg-white hover:text-primary"
                    >+ Nueva pagina en este articulo</a>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>
</div>
