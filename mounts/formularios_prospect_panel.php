<?php

require_once __DIR__ . '/../src/Forms/lib.php';

$prospectId = (int) ($module_mount_prospect_id ?? $leadId ?? 0);
if ($prospectId <= 0) {
    return;
}

$submissions = formularios_get_submissions($pdo, ['prospect_id' => $prospectId]);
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
        <p class="text-sm text-secondary">Este prospecto todavía no tiene formularios públicos vinculados por email.</p>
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
                        <span class="<?php echo ui_badge_classes('info', 'soft', 'md', true); ?>">
                            Prospecto
                        </span>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
