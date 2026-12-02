<?php

require_once __DIR__ . '/../src/Forms/lib.php';

$clientId = (int) ($module_mount_client_id ?? 0);
if ($clientId <= 0) {
    return;
}

$submissions = formularios_get_client_context_submissions($pdo, $clientId);
?>
<section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
    <div class="flex items-center justify-between gap-3">
        <div>
            <p class="label-mono text-[10px] text-secondary">FORMULARIOS</p>
            <h3 class="font-display font-bold text-primary uppercase tracking-tight">Respuestas asociadas</h3>
        </div>
        <button
            hx-get="router.php?view=formularios_submissions"
            hx-target="#main-content"
            hx-push-url="admin.php?view=formularios_submissions"
            class="<?php echo ui_button_classes('secondary', 'sm'); ?>"
        >Abrir módulo</button>
    </div>

    <?php if ($submissions === []): ?>
        <p class="text-sm text-secondary">Este cliente todavía no tiene formularios públicos asociados ni heredados desde un prospecto convertido.</p>
    <?php else: ?>
        <div class="space-y-3">
            <?php foreach (array_slice($submissions, 0, 5) as $submission): ?>
                <article class="rounded-lg border border-secondary/10 bg-neutral/20 p-3">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="font-semibold text-primary"><?php echo s((string) ($submission['form_name'] ?? 'Formulario')); ?></p>
                            <p class="label-mono text-[10px] text-secondary mt-1"><?php echo s((string) ($submission['submitted_at'] ?? '')); ?></p>
                            <p class="text-sm text-secondary mt-2"><?php echo s((string) (($submission['submitter_email'] ?? '') !== '' ? $submission['submitter_email'] : 'Sin email capturado')); ?></p>
                        </div>
                        <span class="<?php echo ui_badge_classes('success', 'soft', 'md', true); ?>">
                            Vinculado
                        </span>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
