<?php
$readerBookId = (int) ($selectedBook['id'] ?? 0);
$readerArticleId = (int) ($selectedArticle['id'] ?? 0);
$readerPageId = (int) ($selectedPage['id'] ?? 0);
$readerOutline = [];
$readerPageTypeOptions = knowledge_page_type_options();
$readerPageType = knowledge_normalize_page_type((string) ($selectedPage['page_type'] ?? 'general'));
$readerContentHtmlProcessed = trim((string) ($selectedPage['content_html'] ?? ''));
if ($readerContentHtmlProcessed !== '') {
    $headingIndex = 0;
    $readerContentHtmlProcessed = preg_replace_callback(
        '/<h([2-3])([^>]*)>(.*?)<\/h\1>/is',
        static function (array $matches) use (&$readerOutline, &$headingIndex): string {
            $level = (int) ($matches[1] ?? 2);
            $attrs = (string) ($matches[2] ?? '');
            $innerHtml = (string) ($matches[3] ?? '');
            $text = trim(html_entity_decode(strip_tags($innerHtml), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($text === '') {
                return $matches[0];
            }
            $headingIndex++;
            $id = 'knowledge-section-' . $headingIndex . '-' . knowledge_slugify($text);
            if (preg_match('/\sid=("|\')(.*?)\1/i', $attrs, $idMatch)) {
                $id = trim((string) ($idMatch[2] ?? '')) !== '' ? (string) ($idMatch[2] ?? '') : $id;
            } else {
                $attrs .= ' id="' . s($id) . '"';
            }
            $readerOutline[] = [
                'id' => $id,
                'label' => $text,
                'level' => $level,
            ];
            return '<h' . $level . $attrs . '>' . $innerHtml . '</h' . $level . '>';
        },
        $readerContentHtmlProcessed
    ) ?? $readerContentHtmlProcessed;
}
if ($readerOutline === [] && $selectedPageSteps !== []) {
    foreach ($selectedPageSteps as $index => $step) {
        $label = trim((string) ($step['title'] ?? ''));
        if ($label === '') {
            continue;
        }
        $readerOutline[] = [
            'id' => 'knowledge-step-outline-' . ($index + 1),
            'label' => $label,
            'level' => 2,
        ];
    }
}
?>

<div class="space-y-6" data-knowledge-reader="1">
    <section class="rounded-3xl border border-secondary/10 bg-white shadow-xs">
        <?php if (!$selectedBook || !$selectedArticle || !$selectedPage): ?>
            <div class="flex min-h-[480px] items-center justify-center rounded-3xl border border-dashed border-secondary/15 bg-surface px-6 text-center">
                <div class="max-w-md space-y-3">
                    <p class="label-mono text-[10px] uppercase tracking-[0.28em] text-secondary">Lector vacio</p>
                    <h3 class="font-display text-2xl text-primary">Todavia no hay contenido navegable</h3>
                    <p class="text-sm leading-6 text-secondary">Crea un libro, añade un articulo y después una pagina para trabajar la documentacion como una guia navegable.</p>
                    <div class="flex flex-wrap items-center justify-center gap-3">
                        <button type="button" data-knowledge-open="books" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Libros</button>
                        <a
                            <?php echo $knowledgeHtmxAttrs(['modo' => 'paginas']); ?>
                            href="<?php echo s($knowledgeAdminUrl(['modo' => 'paginas'])); ?>"
                            class="inline-flex h-11 items-center rounded-2xl bg-tertiary px-5 label-mono text-[11px] uppercase tracking-[0.18em] text-white"
                        >Nueva pagina</a>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <div class="space-y-8 p-6 xl:p-8">
                <header class="border-b border-secondary/10 pb-8">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex rounded-full px-3 py-1 label-mono text-[10px] uppercase tracking-[0.18em] <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo s((string) ($selectedBook['title'] ?? 'Libro')); ?></span>
                        <span class="inline-flex rounded-full px-3 py-1 label-mono text-[10px] uppercase tracking-[0.18em] <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo s((string) ($selectedArticle['title'] ?? 'Articulo')); ?></span>
                        <span class="<?php echo ui_badge_classes('success', 'soft', 'md', true); ?>"><?php echo s($readerPageTypeOptions[$readerPageType] ?? 'Documento'); ?></span>
                    </div>
                    <div class="mt-4 flex flex-col gap-5 xl:flex-row xl:items-start xl:justify-between">
                        <div class="space-y-4">
                            <h2 class="font-display text-4xl leading-tight text-primary xl:text-5xl"><?php echo s((string) ($selectedPage['title'] ?? 'Pagina')); ?></h2>
                            <?php if (trim((string) ($selectedPage['summary'] ?? '')) !== ''): ?>
                                <p class="max-w-4xl border-l-4 border-tertiary/30 pl-5 text-base leading-7 text-secondary"><?php echo s((string) ($selectedPage['summary'] ?? '')); ?></p>
                            <?php endif; ?>
                        </div>
                        <?php if ($knowledgeCanManageContent): ?>
                        <div class="flex flex-wrap items-center gap-3">
                            <a
                                <?php echo $knowledgeHtmxAttrs([
                                    'modo' => 'paginas',
                                    'book_id' => $readerBookId,
                                    'article_id' => $readerArticleId,
                                    'page_id' => $readerPageId,
                                ]); ?>
                                href="<?php echo s($knowledgeAdminUrl([
                                    'modo' => 'paginas',
                                    'book_id' => $readerBookId,
                                    'article_id' => $readerArticleId,
                                    'page_id' => $readerPageId,
                                ])); ?>"
                                class="inline-flex h-11 items-center rounded-2xl border border-secondary/15 bg-white px-5 label-mono text-[11px] uppercase tracking-[0.18em] text-primary transition hover:border-secondary/30"
                            >Editar pagina</a>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php if (trim((string) ($selectedPage['review_due_at'] ?? '')) !== '' || trim((string) ($selectedPage['expires_at'] ?? '')) !== ''): ?>
                        <div class="flex flex-wrap gap-3 text-xs text-secondary">
                            <?php if (trim((string) ($selectedPage['review_due_at'] ?? '')) !== ''): ?><span>Próxima revisión: <?php echo s((string) $selectedPage['review_due_at']); ?></span><?php endif; ?>
                            <?php if (trim((string) ($selectedPage['expires_at'] ?? '')) !== ''): ?><span>Vigencia hasta: <?php echo s((string) $selectedPage['expires_at']); ?></span><?php endif; ?>
                        </div>
                    <?php endif; ?>
                </header>

                <article class="prose prose-slate max-w-none prose-headings:font-display prose-headings:text-primary prose-p:text-secondary prose-li:text-secondary prose-strong:text-primary prose-img:rounded-2xl prose-pre:rounded-2xl">
                    <?php if ($readerContentHtmlProcessed !== ''): ?>
                        <?php echo $readerContentHtmlProcessed; ?>
                    <?php elseif ($selectedPageSteps !== []): ?>
                        <ol class="space-y-6">
                            <?php foreach ($selectedPageSteps as $index => $step): ?>
                                <li id="knowledge-step-outline-<?php echo $index + 1; ?>" class="rounded-2xl border border-secondary/10 bg-surface p-5 scroll-mt-24">
                                    <p class="label-mono text-[10px] uppercase tracking-[0.18em] text-secondary">Paso <?php echo $index + 1; ?></p>
                                    <h3 class="mt-2 text-xl font-semibold text-primary"><?php echo s((string) ($step['title'] ?? 'Paso')); ?></h3>
                                    <?php if (trim((string) ($step['body'] ?? '')) !== ''): ?>
                                        <p class="mt-2 text-sm leading-6 text-secondary"><?php echo s((string) ($step['body'] ?? '')); ?></p>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    <?php else: ?>
                        <div class="rounded-3xl border border-dashed border-secondary/15 bg-surface px-6 py-10 text-center text-secondary">
                            Esta pagina todavia no tiene contenido ni pasos.
                        </div>
                    <?php endif; ?>
                </article>
            </div>
        <?php endif; ?>
    </section>

    <button
        type="button"
        data-knowledge-reader-open="1"
        class="fixed bottom-24 right-6 z-40 inline-flex h-14 items-center gap-3 rounded-full bg-primary px-5 text-white shadow-xl transition hover:brightness-110 xl:right-8"
    >
        <i data-lucide="panel-right-open" class="h-4 w-4"></i>
        <span class="label-mono text-[10px] uppercase tracking-[0.18em]">Indice</span>
    </button>

    <template id="knowledge-reader-slideover-template">
        <div class="space-y-6">
            <section class="space-y-3">
                <div class="flex items-center justify-between">
                    <p class="label-mono text-[10px] uppercase tracking-[0.22em] text-secondary">Libro</p>
                    <span class="rounded-full px-2.5 py-1 label-mono text-[10px] uppercase tracking-[0.18em] <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo count($readerArticles); ?> articulos</span>
                </div>
                <?php if (trim((string) ($selectedBook['description'] ?? '')) !== ''): ?>
                    <p class="border-l-2 border-secondary/20 pl-4 text-sm leading-6 text-secondary"><?php echo s((string) ($selectedBook['description'] ?? '')); ?></p>
                <?php endif; ?>
            </section>

            <section class="space-y-4">
                <?php if ($readerArticles === []): ?>
                    <div class="rounded-2xl border border-dashed border-secondary/15 bg-surface px-4 py-5 text-sm text-secondary">
                        Este libro todavia no tiene articulos indice.
                    </div>
                <?php endif; ?>
                <?php foreach ($readerArticles as $article): ?>
                    <?php
                    $articleId = (int) ($article['id'] ?? 0);
                    $articlePages = $pagesByArticleId[$articleId] ?? [];
                    $isCurrentArticle = $readerArticleId === $articleId;
                    $articleReadParams = [
                        'modo' => 'leer',
                        'book_id' => $readerBookId,
                        'article_id' => $articleId,
                        'page_id' => (int) ($articlePages[0]['id'] ?? 0),
                    ];
                    ?>
                    <article class="space-y-3">
                        <a
                            <?php echo $knowledgeHtmxAttrs($articleReadParams); ?>
                            href="<?php echo s($knowledgeAdminUrl($articleReadParams)); ?>"
                            <?php echo ui_selected_attribute($isCurrentArticle, 'current'); ?>
                            class="<?php echo ui_selectable_classes('row'); ?> group block pl-4 py-1 transition"
                        >
                            <div class="flex items-start justify-between gap-4 py-1">
                                <div class="min-w-0">
                                    <span class="label-mono text-[9px] uppercase tracking-[0.18em] text-secondary">Articulo</span>
                                    <span class="mt-1 block text-sm font-semibold"><?php echo s((string) ($article['title'] ?? 'Articulo')); ?></span>
                                    <?php if (trim((string) ($article['summary'] ?? '')) !== ''): ?>
                                        <span class="mt-1 block max-w-[26rem] text-xs leading-5 text-secondary"><?php echo s((string) ($article['summary'] ?? '')); ?></span>
                                    <?php endif; ?>
                                </div>
                                <span class="mt-1 shrink-0 rounded-full px-2 py-1 label-mono text-[9px] uppercase tracking-[0.16em] <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo count($articlePages); ?> paginas</span>
                            </div>
                        </a>

                        <?php if ($articlePages !== []): ?>
                            <div class="space-y-1.5 pl-4">
                                <?php foreach ($articlePages as $page): ?>
                                    <?php
                                    $pageId = (int) ($page['id'] ?? 0);
                                    $isCurrentPage = $readerPageId === $pageId;
                                    $pageReadParams = [
                                        'modo' => 'leer',
                                        'book_id' => $readerBookId,
                                        'article_id' => $articleId,
                                        'page_id' => $pageId,
                                    ];
                                    ?>
                                    <a
                                        <?php echo $knowledgeHtmxAttrs($pageReadParams); ?>
                                        href="<?php echo s($knowledgeAdminUrl($pageReadParams)); ?>"
                                        <?php echo ui_selected_attribute($isCurrentPage, 'current'); ?>
                                        class="<?php echo ui_selectable_classes('row'); ?> group block pl-4 py-2 transition"
                                    >
                                        <div class="flex items-start justify-between gap-3">
                                            <div class="min-w-0">
                                                <span class="block truncate text-sm font-medium"><?php echo s((string) ($page['title'] ?? 'Pagina')); ?></span>
                                                <?php if (trim((string) ($page['summary'] ?? '')) !== ''): ?>
                                                    <span class="mt-1 block line-clamp-2 text-xs leading-5 text-secondary"><?php echo s((string) ($page['summary'] ?? '')); ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="flex shrink-0 items-center gap-2 pt-0.5">
                                                <?php if ((string) ($page['status'] ?? '') === 'published'): ?>
                                                    <span class="inline-flex h-2 w-2 rounded-full bg-emerald-500"></span>
                                                <?php elseif ((string) ($page['status'] ?? '') === 'draft'): ?>
                                                    <span class="inline-flex h-2 w-2 rounded-full bg-amber-400"></span>
                                                <?php else: ?>
                                                    <span class="inline-flex h-2 w-2 rounded-full bg-slate-300"></span>
                                                <?php endif; ?>
                                                <?php if ((int) ($page['steps_count'] ?? 0) > 0): ?>
                                                    <span class="label-mono text-[9px] uppercase tracking-[0.16em] text-secondary"><?php echo (int) ($page['steps_count'] ?? 0); ?> pasos</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </section>

            <?php if ($readerOutline !== []): ?>
                <section class="rounded-3xl border border-secondary/10 bg-surface p-4">
                    <p class="label-mono text-[10px] uppercase tracking-[0.22em] text-secondary">En esta pagina</p>
                    <nav class="mt-3 space-y-2" data-knowledge-outline="1">
                        <?php foreach ($readerOutline as $outlineItem): ?>
                            <?php
                            $outlineId = (string) ($outlineItem['id'] ?? '');
                            $outlineLabel = (string) ($outlineItem['label'] ?? '');
                            $outlineLevel = (int) ($outlineItem['level'] ?? 2);
                            ?>
                            <a
                                href="#<?php echo s($outlineId); ?>"
                                data-outline-link="1"
                                data-target-id="<?php echo s($outlineId); ?>"
                                aria-current="false"
                                class="<?php echo ui_selectable_classes('row'); ?> block px-3 py-2 text-sm transition <?php echo $outlineLevel >= 3 ? 'ml-4' : ''; ?>"
                            >
                                <span class="block leading-5"><?php echo s($outlineLabel); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </nav>
                </section>
            <?php endif; ?>

            <?php if ($selectedPageTags !== []): ?>
                <section class="space-y-3">
                    <p class="label-mono text-[10px] uppercase tracking-[0.22em] text-secondary">Tags</p>
                    <div class="flex flex-wrap gap-2">
                        <?php foreach ($selectedPageTags as $tag): ?>
                            <span class="inline-flex rounded-full px-3 py-1 text-xs font-medium <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo s((string) ($tag['name'] ?? 'Tag')); ?></span>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>
        </div>
    </template>
</div>

<script>
(() => {
    const readerRoot = document.querySelector('[data-knowledge-reader="1"]');
    if (!readerRoot) return;

    const slideoverTemplate = readerRoot.querySelector('#knowledge-reader-slideover-template');
    const openButtons = Array.from(readerRoot.querySelectorAll('[data-knowledge-reader-open="1"]'));
    const storageKey = 'knowledge_reader_panel_open_v1';
    const persistOpenState = (open) => {
        try {
            window.localStorage.setItem(storageKey, open ? '1' : '0');
        } catch (_) {}
    };
    const readOpenState = () => {
        try {
            return window.localStorage.getItem(storageKey) === '1';
        } catch (_) {
            return false;
        }
    };
    const getCoreSlideoverRoot = () => document.getElementById('core-pines-slideover-root');
    const getCoreSlideoverPanel = () => getCoreSlideoverRoot()?.querySelector('[data-core-pines-slideover-panel="1"]') || null;
    const isSlideoverVisible = () => {
        const root = getCoreSlideoverRoot();
        return root instanceof HTMLElement && !root.classList.contains('hidden') && root.dataset.knowledgeReaderOpen === '1';
    };
    let outlineObserver = null;
    const initOutline = () => {
        outlineObserver?.disconnect();
        outlineObserver = null;
        const outline = getCoreSlideoverRoot()?.querySelector('[data-knowledge-outline="1"]') || null;
        if (!(outline instanceof HTMLElement) || !window.IntersectionObserver) return;
        const links = Array.from(outline.querySelectorAll('[data-outline-link="1"]'));
        const targets = links
            .map((link) => {
                const id = String(link.getAttribute('data-target-id') || '').trim();
                const target = id ? document.getElementById(id) : null;
                return target ? { link, target, id } : null;
            })
            .filter(Boolean);
        if (targets.length === 0) return;

        const setActive = (id) => {
            links.forEach((link) => {
                const active = String(link.getAttribute('data-target-id') || '') === id;
                // El estado es el atributo; la piel la pone `.ui-selectable` desde el CSS.
                link.setAttribute('aria-current', active ? 'location' : 'false');
            });
        };

        outlineObserver = new IntersectionObserver((entries) => {
            const visible = entries
                .filter((entry) => entry.isIntersecting)
                .sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top);
            if (visible.length > 0) {
                setActive(String(visible[0].target.id || ''));
            }
        }, {
            rootMargin: '-10% 0px -70% 0px',
            threshold: [0.1, 0.4, 0.75]
        });

        targets.forEach(({ target }) => outlineObserver?.observe(target));
        setActive(String(targets[0].id || ''));
    };
    const applySlideoverChrome = () => {
        const root = getCoreSlideoverRoot();
        const panelNode = getCoreSlideoverPanel();
        const bodyNode = root?.querySelector('[data-core-pines-slideover-body="1"]') || null;
        if (!(root instanceof HTMLElement) || !(panelNode instanceof HTMLElement)) return;
        root.dataset.knowledgeReaderOpen = '1';
        panelNode.style.maxWidth = 'min(92vw, 360px)';
        panelNode.classList.remove('max-w-3xl');
        panelNode.classList.add('sm:rounded-none');
        if (bodyNode instanceof HTMLElement) {
            bodyNode.classList.add('knowledge-reader-slideover-body');
        }
        if (window.lucide && typeof window.lucide.createIcons === 'function') {
            window.lucide.createIcons({ attrs: { 'stroke-width': 1.75 } });
        }
        window.requestAnimationFrame(initOutline);
    };
    const openSlideover = () => {
        if (!window.CorePines || typeof window.CorePines.openSlideover !== 'function' || !(slideoverTemplate instanceof HTMLTemplateElement)) return;
        window.CorePines.openSlideover({
            title: '<?php echo s((string) ($selectedBook['title'] ?? 'Libro')); ?>',
            html: slideoverTemplate.innerHTML
        });
        applySlideoverChrome();
        persistOpenState(true);
    };
    const closeSlideover = () => {
        if (!window.CorePines || typeof window.CorePines.closeSlideover !== 'function') return;
        outlineObserver?.disconnect();
        outlineObserver = null;
        window.CorePines.closeSlideover();
        const root = getCoreSlideoverRoot();
        if (root instanceof HTMLElement) {
            delete root.dataset.knowledgeReaderOpen;
        }
        persistOpenState(false);
    };
    const toggleSlideover = () => {
        if (isSlideoverVisible()) {
            closeSlideover();
            return;
        }
        openSlideover();
    };

    openButtons.forEach((button) => button.addEventListener('click', toggleSlideover));
    if (readOpenState()) {
        openSlideover();
    }

    document.addEventListener('click', (event) => {
        const target = event.target;
        if (!(target instanceof Element)) return;
        // El backdrop del slideover ya no cierra (CorePines): el estado se
        // sincroniza solo con el cierre explicito.
        if (target.closest('[data-core-pines-slideover-close="1"]')) {
            const root = getCoreSlideoverRoot();
            if (root instanceof HTMLElement && root.dataset.knowledgeReaderOpen === '1') {
                persistOpenState(false);
                delete root.dataset.knowledgeReaderOpen;
            }
        }
    }, true);
})();
</script>
