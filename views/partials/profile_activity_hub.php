<?php
declare(strict_types=1);

$profileActivityType = strtolower(trim((string) ($profile_activity_entity_type ?? '')));
$profileActivityId = (int) ($profile_activity_entity_id ?? 0);
$profileActivityItems = is_array($profile_activity_items ?? null) ? $profile_activity_items : [];
$profileActivityNotes = is_array($profile_activity_notes ?? null) ? $profile_activity_notes : [];
$profileActivityInteractions = is_array($profile_activity_interactions ?? null) ? $profile_activity_interactions : [];
$profileActivityName = trim((string) ($profile_activity_entity_name ?? 'Perfil')) ?: 'Perfil';
$profileActivityNoteUrl = (string) ($profile_activity_note_url ?? '#');
$profileActivityInteractionTarget = (string) ($profile_activity_interaction_target ?? '');
$profileActivityPage = max(1, (int) ($profile_activity_page ?? 1));
$profileActivityPageSize = max(1, (int) ($profile_activity_page_size ?? 8));
$profileActivityNotesTotal = max(0, (int) ($profile_activity_notes_total ?? count($profileActivityNotes)));
$profileActivityInteractionsTotal = max(0, (int) ($profile_activity_interactions_total ?? count($profileActivityInteractions)));
$profileActivityPaginationUrl = trim((string) ($profile_activity_pagination_url ?? ''));
$profileActivityAsTab = !empty($profile_activity_as_tab);
$profileActivityMode = strtolower(trim((string) ($profile_activity_mode ?? 'all')));
$profileActivityMode = in_array($profileActivityMode, ['all', 'notes', 'interactions'], true) ? $profileActivityMode : 'all';
$profileActivityTotal = $profileActivityMode === 'notes' ? $profileActivityNotesTotal : ($profileActivityMode === 'interactions' ? $profileActivityInteractionsTotal : $profileActivityNotesTotal + $profileActivityInteractionsTotal);
$profileActivityPages = max(1, (int) ceil(max(1, $profileActivityTotal) / $profileActivityPageSize));
$profileActivityTitle = $profileActivityMode === 'notes' ? 'Notas del perfil' : ($profileActivityMode === 'interactions' ? 'Interacciones del perfil' : 'Centro de actividad');
$profileActivityDescription = $profileActivityMode === 'notes'
    ? 'Notas creadas en el módulo Notas y asociadas a ' . $profileActivityName . '.'
    : ($profileActivityMode === 'interactions'
        ? 'Interacciones registradas por el equipo o por Agentico sobre ' . $profileActivityName . '.'
        : 'Notas, interacciones y decisiones vinculadas a ' . $profileActivityName . '.');
$profileActivityKey = $profileActivityType . '-' . $profileActivityId;
$profileActivityDialogId = 'profile-note-dialog-' . preg_replace('/[^a-zA-Z0-9_-]+/', '-', $profileActivityKey);
$profileActivityEsc = static function ($value): string {
    return function_exists('s') ? s((string) $value) : htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};
$profileActivitySourceLabel = static function (string $source): string {
    $normalized = strtolower(trim($source));
    if ($normalized === 'ai' || str_starts_with($normalized, 'agent')) return 'IA';
    if ($normalized === 'sistema' || $normalized === 'system') return 'Sistema';
    if ($normalized === 'manual') return 'Humano';
    return ucfirst($normalized !== '' ? $normalized : 'Equipo');
};
?>
<?php include __DIR__ . '/profile_collection_styles.php'; ?>
<style data-profile-activity-styles="1">
    [data-profile-activity] .profile-note-card {
        --profile-note-color: #FDE68A;
        position: relative;
        overflow: hidden;
        border-color: color-mix(in srgb, var(--profile-note-color) 52%, var(--color-secondary) 18%);
        background: color-mix(in srgb, var(--profile-note-color) 17%, var(--color-surface, #fff));
        box-shadow: 0 12px 24px -22px color-mix(in srgb, var(--profile-note-color) 75%, var(--color-primary));
        transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
    }
    [data-profile-activity] .profile-note-card::before {
        content: '';
        position: absolute;
        inset: 0 auto 0 0;
        width: .35rem;
        background: var(--profile-note-color);
    }
    [data-profile-activity] .profile-note-card:hover,
    [data-profile-activity] .profile-note-card:focus-within {
        transform: translateY(-1px);
        box-shadow: 0 18px 28px -24px color-mix(in srgb, var(--profile-note-color) 82%, var(--color-primary));
    }
    [data-profile-activity] .profile-note-title {
        color: var(--color-primary);
        text-decoration: underline;
        text-decoration-color: color-mix(in srgb, var(--profile-note-color) 78%, transparent);
        text-decoration-thickness: .14em;
        text-underline-offset: .2em;
    }
    dialog[data-profile-note-dialog] {
        width: min(42rem, calc(100vw - 2rem));
        max-width: none;
        padding: 0;
        border: 0;
        background: transparent;
        overflow: visible;
    }
    dialog[data-profile-note-dialog]::backdrop { background: rgba(15, 23, 42, .46); backdrop-filter: blur(4px); }
    [data-profile-note-surface] {
        position: relative;
        max-height: min(42rem, calc(100dvh - 2rem));
        overflow: auto;
        overscroll-behavior: contain;
        transform: rotate(.25deg);
        box-shadow: 0 28px 70px -34px rgba(15, 23, 42, .62), 0 8px 20px -12px rgba(15, 23, 42, .24);
    }
    [data-profile-note-surface]::before {
        content: '';
        position: absolute;
        top: .85rem;
        left: 50%;
        width: 6.5rem;
        height: 1.35rem;
        transform: translateX(-50%) rotate(-2deg);
        border: 1px solid rgba(148, 163, 184, .22);
        background: rgba(255, 255, 255, .55);
        box-shadow: 0 3px 8px rgba(15, 23, 42, .08);
    }
    [data-profile-note-surface].profile-note-surface-dark,
    [data-profile-note-surface].profile-note-surface-dark [data-profile-note-modal-title],
    [data-profile-note-surface].profile-note-surface-dark [data-profile-note-modal-body] { color: #fff; }
    [data-profile-note-surface].profile-note-surface-dark [data-profile-note-modal-category],
    [data-profile-note-surface].profile-note-surface-dark [data-profile-note-modal-created],
    [data-profile-note-surface].profile-note-surface-dark [data-profile-note-modal-actor] { color: rgba(255,255,255,.82); }
    [data-profile-note-surface].profile-note-surface-dark [data-profile-note-close] { color: #fff; border-color: rgba(255,255,255,.42); background: rgba(255,255,255,.16); }
    @media (prefers-reduced-motion: reduce) {
        [data-profile-activity] .profile-note-card,
        [data-profile-note-surface] { transition: none; transform: none; }
    }
</style>
<section <?php if (!$profileActivityAsTab): ?>data-layout-item="activity_hub" data-layout-span-desktop="2" data-layout-span-tablet="2" data-layout-span-mobile="1" <?php endif; ?>class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4" data-profile-activity="<?php echo $profileActivityEsc($profileActivityKey); ?>">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <p class="label-mono text-[10px] text-tertiary">CONTEXTO DEL PERFIL</p>
            <h3 class="font-display font-bold text-primary uppercase tracking-tight"><?php echo $profileActivityEsc($profileActivityTitle); ?></h3>
            <p class="mt-1 text-xs text-secondary"><?php echo $profileActivityEsc($profileActivityDescription); ?></p>
        </div>
        <div class="flex flex-wrap gap-2">
            <?php if (in_array($profileActivityMode, ['all', 'notes'], true)): ?>
                <a href="<?php echo $profileActivityEsc($profileActivityNoteUrl); ?>" hx-get="<?php echo $profileActivityEsc($profileActivityNoteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>"><?php echo $profileActivityMode === 'notes' ? 'Nueva nota' : '+ Nota'; ?></a>
            <?php endif; ?>
            <?php if (in_array($profileActivityMode, ['all', 'interactions'], true) && $profileActivityInteractionTarget !== ''): ?>
                <button type="button" data-profile-activity-open-interaction="<?php echo $profileActivityEsc($profileActivityInteractionTarget); ?>" class="<?php echo ui_button_classes('primary', 'sm'); ?>">+ Interacción</button>
            <?php endif; ?>
        </div>
    </div>

    <?php
    /*
     * SELECCION UNICA. `applyFilter()` pone `aria-pressed="true"` en UNO y lo
     * apaga en el resto (ver mas abajo en este mismo fichero): nunca hay dos
     * encendidos. Es una barra de seleccion unica, asi que su forma es
     * `segment` sobre pista y no `chip`.
     */
    ?>
    <div class="flex flex-wrap items-center gap-2 border-y border-secondary/10 py-3" role="toolbar" aria-label="Filtrar actividad del perfil">
        <div class="ui-selectable-track inline-flex max-w-full flex-wrap items-center gap-1 rounded-md p-1">
        <?php
        $profileActivityFilters = match ($profileActivityMode) {
            'notes' => ['all' => 'Todas'],
            'interactions' => ['all' => 'Todas', 'interaction' => 'Interacciones', 'ai' => 'IA'],
            default => ['all' => 'Todo', 'note' => 'Notas', 'interaction' => 'Interacciones', 'ai' => 'IA'],
        };
        ?>
        <?php foreach ($profileActivityFilters as $filterKey => $filterLabel): ?>
            <button type="button" data-profile-activity-filter="<?php echo $profileActivityEsc($filterKey); ?>" <?php echo ui_selected_attribute($filterKey === 'all', 'pressed'); ?> class="<?php echo ui_selectable_classes('segment'); ?> rounded-md px-2.5 py-1.5 label-mono text-[9px]"><?php echo $profileActivityEsc($filterLabel); ?></button>
        <?php endforeach; ?>
        </div>
        <span class="ml-auto label-mono text-[9px] text-secondary"><?php echo count($profileActivityItems); ?> registros recientes</span>
    </div>

    <?php if ($profileActivityItems === []): ?>
        <div class="rounded-md border border-dashed border-secondary/20 bg-neutral/30 px-4 py-7 text-center">
            <p class="font-display font-semibold text-primary"><?php echo $profileActivityMode === 'notes' ? 'Aún no hay notas asociadas' : ($profileActivityMode === 'interactions' ? 'Aún no hay interacciones registradas' : 'Aún no hay actividad vinculada'); ?></p>
            <p class="mt-1 label-mono text-[9px] text-secondary"><?php echo $profileActivityMode === 'notes' ? 'Crea una nota desde aquí y quedará asociada también en el módulo Notas.' : ($profileActivityMode === 'interactions' ? 'La próxima interacción humana o agentica aparecerá aquí.' : 'La próxima nota o interacción quedará registrada en este perfil.'); ?></p>
        </div>
    <?php else: ?>
        <div class="space-y-2 max-h-[30rem] overflow-auto pr-1" data-profile-activity-list>
            <?php foreach ($profileActivityItems as $item): ?>
                <?php
                $itemKind = (string) ($item['kind'] ?? 'interaction');
                $itemSource = (string) ($item['source'] ?? 'manual');
                $itemSourceLabel = $profileActivitySourceLabel($itemSource);
                $itemSearch = mb_strtolower(trim(implode(' ', [(string) ($item['title'] ?? ''), (string) ($item['body'] ?? ''), (string) ($item['actor'] ?? '')])), 'UTF-8');
                $itemIsNote = $itemKind === 'note';
                $itemNoteColor = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($item['category_color'] ?? '')) === 1
                    ? strtoupper((string) $item['category_color'])
                    : '#FDE68A';
                $itemNoteRgb = [hexdec(substr($itemNoteColor, 1, 2)), hexdec(substr($itemNoteColor, 3, 2)), hexdec(substr($itemNoteColor, 5, 2))];
                $itemNoteIsDark = ((0.299 * $itemNoteRgb[0]) + (0.587 * $itemNoteRgb[1]) + (0.114 * $itemNoteRgb[2])) < 150;
                $itemNoteCategory = trim((string) ($item['category'] ?? '')) ?: 'Sin categoría';
                $itemInteractionColor = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($item['interaction_color'] ?? '')) === 1
                    ? strtoupper((string) $item['interaction_color'])
                    : '#CBD5E1';
                $itemInteractionType = trim((string) ($item['interaction_type'] ?? 'general')) ?: 'general';
                ?>
                <article data-profile-activity-item="1" data-profile-activity-kind="<?php echo $profileActivityEsc($itemKind); ?>" data-profile-activity-source="<?php echo $profileActivityEsc($itemSourceLabel === 'IA' ? 'ai' : $itemSource); ?>" data-profile-activity-search="<?php echo $profileActivityEsc($itemSearch); ?>" style="--profile-<?php echo $itemIsNote ? 'note' : 'collection'; ?>-color:<?php echo $profileActivityEsc($itemIsNote ? $itemNoteColor : $itemInteractionColor); ?>" class="rounded-md border p-3 space-y-2 <?php echo $itemIsNote ? 'profile-note-card pl-5' : 'profile-collection-card pl-5'; ?>">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <?php if ($itemIsNote): ?>
                                <span class="rounded-md px-2 py-0.5 label-mono text-[9px] uppercase <?php echo ui_badge_skin_classes('neutral'); ?>">Nota</span>
                                <span class="rounded-md px-2 py-0.5 label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo $profileActivityEsc($itemNoteCategory); ?></span>
                            <?php else: ?>
                                <span class="profile-collection-badge rounded-md border px-2 py-0.5 label-mono text-[9px] uppercase"><?php echo $profileActivityEsc($itemInteractionType); ?></span>
                                <span class="rounded-md px-2 py-0.5 label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo $profileActivityEsc($itemSourceLabel); ?></span>
                                <?php if (trim((string) ($item['category'] ?? '')) !== ''): ?><span class="label-mono text-[9px] text-secondary"><?php echo $profileActivityEsc((string) $item['category']); ?></span><?php endif; ?>
                            <?php endif; ?>
                        </div>
                        <span class="label-mono text-[9px] text-secondary"><?php echo $profileActivityEsc((string) ($item['created_at'] ?? 'Ahora')); ?></span>
                    </div>
                    <?php if ($itemIsNote): ?>
                        <button
                            type="button"
                            data-profile-note-trigger="1"
                            data-profile-note-dialog="<?php echo $profileActivityEsc($profileActivityDialogId); ?>"
                            data-profile-note-title="<?php echo $profileActivityEsc((string) ($item['title'] ?? 'Nota del perfil')); ?>"
                            data-profile-note-body="<?php echo $profileActivityEsc((string) ($item['body'] ?? '')); ?>"
                            data-profile-note-category="<?php echo $profileActivityEsc($itemNoteCategory); ?>"
                            data-profile-note-color="<?php echo $profileActivityEsc($itemNoteColor); ?>"
                            data-profile-note-dark="<?php echo $itemNoteIsDark ? '1' : '0'; ?>"
                            data-profile-note-created="<?php echo $profileActivityEsc((string) ($item['created_at'] ?? 'Ahora')); ?>"
                            data-profile-note-actor="<?php echo $profileActivityEsc((string) ($item['actor'] ?? 'Sistema')); ?>"
                            aria-haspopup="dialog"
                            aria-controls="<?php echo $profileActivityEsc($profileActivityDialogId); ?>"
                            aria-expanded="false"
                            class="profile-note-title block w-full text-left text-base font-semibold tracking-tight focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-tertiary"
                        ><?php echo $profileActivityEsc((string) ($item['title'] ?? 'Nota del perfil')); ?></button>
                    <?php else: ?>
                        <p class="text-sm font-semibold text-primary"><?php echo $profileActivityEsc((string) ($item['title'] ?? 'Actividad')); ?></p>
                    <?php endif; ?>
                    <p class="text-sm text-primary whitespace-pre-line <?php echo $itemIsNote ? 'line-clamp-3 break-words' : ''; ?>"><?php echo $profileActivityEsc((string) ($item['body'] ?? '')); ?></p>
                    <?php if (trim((string) ($item['next_step'] ?? '')) !== ''): ?><p class="label-mono text-[9px] text-secondary">Siguiente paso: <?php echo $profileActivityEsc((string) $item['next_step']); ?></p><?php endif; ?>
                    <?php if (trim((string) ($item['source_url'] ?? '')) !== ''): ?>
                        <a
                            href="<?php echo $profileActivityEsc((string) $item['source_url']); ?>"
                            <?php if (in_array((string) ($item['source_entity_type'] ?? ''), ['mail_message', 'mail_thread'], true)): ?>
                                data-mail-thread-open="1"
                                data-mail-thread-url="<?php echo $profileActivityEsc((string) $item['source_url']); ?>"
                                data-mail-thread-subject="<?php echo $profileActivityEsc((string) ($item['title'] ?? 'Hilo de correo')); ?>"
                            <?php endif; ?>
                            class="inline-flex items-center gap-1 text-xs font-semibold text-tertiary hover:underline"
                        ><?php echo $profileActivityEsc((string) ($item['source_label'] ?? 'Ver origen')); ?> ↗</a>
                    <?php endif; ?>
                    <p class="label-mono text-[9px] text-secondary">Registrado por <?php echo $profileActivityEsc((string) ($item['actor'] ?? 'Sistema')); ?></p>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($profileActivityItems !== [] && $profileActivityPaginationUrl !== '' && $profileActivityPages > 1): ?>
        <?php
        $profile_pagination_page = $profileActivityPage;
        $profile_pagination_pages = $profileActivityPages;
        $profile_pagination_total = $profileActivityTotal;
        $profile_pagination_items = count($profileActivityItems);
        $profile_pagination_per_page = $profileActivityPageSize;
        $profile_pagination_label = $profileActivityMode === 'notes' ? 'notas' : 'interacciones';
        $profile_pagination_base_url = $profileActivityPaginationUrl;
        $profile_pagination_target = '#main-content';
        $profile_pagination_select = '';
        $profile_pagination_swap = 'innerHTML';
        include __DIR__ . '/profile_pagination.php';
        unset($profile_pagination_page, $profile_pagination_pages, $profile_pagination_total, $profile_pagination_items, $profile_pagination_per_page, $profile_pagination_label, $profile_pagination_base_url, $profile_pagination_target, $profile_pagination_select, $profile_pagination_swap);
        ?>
    <?php endif; ?>

    <dialog id="<?php echo $profileActivityEsc($profileActivityDialogId); ?>" data-profile-note-dialog="1" aria-labelledby="<?php echo $profileActivityEsc($profileActivityDialogId); ?>-title">
        <div data-profile-note-surface="1" class="rounded-xl border-2 p-6 sm:p-8 text-primary">
            <div class="relative z-[1] flex items-start justify-between gap-4 pt-3">
                <div class="min-w-0">
                    <p class="label-mono text-[9px] uppercase tracking-[.18em] text-secondary">Nota del perfil</p>
                    <p data-profile-note-modal-category class="mt-2 inline-flex rounded-full border border-black/10 bg-white/45 px-2.5 py-1 label-mono text-[9px] text-secondary">Sin categoría</p>
                </div>
                <button type="button" data-profile-note-close aria-label="Cerrar nota" class="shrink-0 rounded-full border border-black/15 bg-white/50 px-3 py-1.5 label-mono text-[9px] text-primary transition hover:bg-white/75 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-tertiary">Cerrar</button>
            </div>
            <div class="relative z-[1] mt-8">
                <h3 id="<?php echo $profileActivityEsc($profileActivityDialogId); ?>-title" data-profile-note-modal-title class="font-display text-2xl font-bold tracking-tight sm:text-3xl">Nota del perfil</h3>
                <p data-profile-note-modal-body class="mt-5 whitespace-pre-line text-base leading-7 text-primary"></p>
            </div>
            <div class="relative z-[1] mt-8 flex flex-wrap items-center justify-between gap-3 border-t border-black/10 pt-4">
                <p class="label-mono text-[9px] text-secondary">Creada <span data-profile-note-modal-created>Ahora</span> · Registrada por <span data-profile-note-modal-actor>Sistema</span></p>
                <span class="label-mono text-[9px] uppercase tracking-[.16em] text-secondary">Sticky 360</span>
            </div>
        </div>
    </dialog>

    <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
        <p class="label-mono text-[9px] text-secondary"><?php echo (int) $profileActivityNotesTotal; ?> notas · <?php echo (int) $profileActivityInteractionsTotal; ?> interacciones</p>
        <p class="label-mono text-[9px] text-secondary">La actividad técnica permanece en auditoría.</p>
    </div>
</section>
<script data-fragment-script="profile-activity-<?php echo $profileActivityEsc($profileActivityKey); ?>">
(() => {
    const root = document.querySelector('[data-profile-activity="<?php echo $profileActivityEsc($profileActivityKey); ?>"]');
    if (!root || root.dataset.bound === '1') return;
    root.dataset.bound = '1';
    const items = Array.from(root.querySelectorAll('[data-profile-activity-item="1"]'));
    const buttons = Array.from(root.querySelectorAll('[data-profile-activity-filter]'));
    const noteTriggers = Array.from(root.querySelectorAll('[data-profile-note-trigger="1"]'));
    const noteDialog = root.querySelector('[data-profile-note-dialog="1"]');
    const noteSurface = noteDialog?.querySelector('[data-profile-note-surface]');
    const noteModalTitle = noteDialog?.querySelector('[data-profile-note-modal-title]');
    const noteModalBody = noteDialog?.querySelector('[data-profile-note-modal-body]');
    const noteModalCategory = noteDialog?.querySelector('[data-profile-note-modal-category]');
    const noteModalCreated = noteDialog?.querySelector('[data-profile-note-modal-created]');
    const noteModalActor = noteDialog?.querySelector('[data-profile-note-modal-actor]');
    const closeNoteDialog = () => {
        if (!(noteDialog instanceof HTMLDialogElement)) return;
        if (typeof noteDialog.close === 'function') noteDialog.close();
        else noteDialog.removeAttribute('open');
        noteTriggers.forEach((trigger) => trigger.setAttribute('aria-expanded', 'false'));
    };
    const openNoteDialog = (trigger) => {
        if (!(noteDialog instanceof HTMLDialogElement)) return;
        const color = /^#[0-9A-Fa-f]{6}$/.test(String(trigger.getAttribute('data-profile-note-color') || ''))
            ? String(trigger.getAttribute('data-profile-note-color'))
            : '#FDE68A';
        if (noteSurface) {
            noteSurface.style.backgroundColor = color;
            noteSurface.style.borderColor = color;
            noteSurface.classList.toggle('profile-note-surface-dark', trigger.getAttribute('data-profile-note-dark') === '1');
        }
        if (noteModalTitle) noteModalTitle.textContent = String(trigger.getAttribute('data-profile-note-title') || 'Nota del perfil');
        if (noteModalBody) noteModalBody.textContent = String(trigger.getAttribute('data-profile-note-body') || '');
        if (noteModalCategory) noteModalCategory.textContent = String(trigger.getAttribute('data-profile-note-category') || 'Sin categoría');
        if (noteModalCreated) noteModalCreated.textContent = String(trigger.getAttribute('data-profile-note-created') || 'Ahora');
        if (noteModalActor) noteModalActor.textContent = String(trigger.getAttribute('data-profile-note-actor') || 'Sistema');
        noteTriggers.forEach((candidate) => candidate.setAttribute('aria-expanded', candidate === trigger ? 'true' : 'false'));
        if (typeof noteDialog.showModal === 'function') noteDialog.showModal();
        else noteDialog.setAttribute('open', '');
    };
    noteTriggers.forEach((trigger) => trigger.addEventListener('click', () => openNoteDialog(trigger)));
    noteDialog?.querySelector('[data-profile-note-close]')?.addEventListener('click', closeNoteDialog);
    noteDialog?.addEventListener('click', (event) => {
        if (event.target === noteDialog) closeNoteDialog();
    });
    noteDialog?.addEventListener('close', () => noteTriggers.forEach((trigger) => trigger.setAttribute('aria-expanded', 'false')));
    const applyFilter = (filter) => {
        items.forEach((item) => {
            const kind = String(item.getAttribute('data-profile-activity-kind') || '');
            const source = String(item.getAttribute('data-profile-activity-source') || '');
            item.classList.toggle('hidden', filter !== 'all' && filter !== kind && !(filter === 'ai' && source === 'ai'));
        });
        // El estado es el atributo; la piel la pone `.ui-selectable` desde el CSS.
        buttons.forEach((button) => button.setAttribute('aria-pressed', button.getAttribute('data-profile-activity-filter') === filter ? 'true' : 'false'));
    };
    buttons.forEach((button) => button.addEventListener('click', () => applyFilter(String(button.getAttribute('data-profile-activity-filter') || 'all'))));
    root.querySelector('[data-profile-activity-open-interaction]')?.addEventListener('click', (event) => {
        const targetId = String(event.currentTarget.getAttribute('data-profile-activity-open-interaction') || '');
        document.getElementById(targetId)?.click();
    });
})();
</script>
<?php include __DIR__ . '/mail_thread_slideover_bindings.php'; ?>
