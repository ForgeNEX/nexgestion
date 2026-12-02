<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// views/prospectos_etiquetas.php - Ajuste de etiquetas de prospectos

/** @var PDO $pdo */
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/partials/config_ui.php';

$prospect_labels_hx_target = $prospect_labels_hx_target ?? '#main-content';
$prospect_labels_embedded = isset($prospect_labels_embedded) ? (bool) $prospect_labels_embedded : false;

$labels = [];
try {
    $stmt = $pdo->query('SELECT id, name, color, created_at FROM prospect_labels ORDER BY name ASC');
    $labels = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Error al listar etiquetas de prospectos: ' . $e->getMessage());
}

$action_ok = null;
$action_error = null;
if (isset($prospect_label_action_result) && is_array($prospect_label_action_result)) {
    $action_ok = $prospect_label_action_result['ok'] ?? false;
    $action_error = $prospect_label_action_result['error'] ?? null;
}
?>

<div class="animate-in fade-in duration-300 space-y-6">
    <?php if ($prospect_labels_embedded): ?>
    <section class="rounded-[1.75rem] border border-tertiary/15 bg-surface/90 px-6 py-5 shadow-[0_20px_60px_-35px_rgba(15,23,42,0.35)]">
        <div class="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
            <div class="space-y-2">
                <p class="label-mono text-secondary">Clasificación comercial</p>
                <h2 class="text-3xl font-display font-bold tracking-tight text-primary uppercase">Etiquetas de prospectos</h2>
                <?php echo crm_config_ui_tooltip('Taxonomía visual', 'Define colores y nombres para clasificar leads sin tocar el modelo principal del prospecto. Esta vista solo gobierna la taxonomía comercial.'); ?>
            </div>
            <div class="grid grid-cols-2 gap-3 xl:min-w-[22rem]">
                <?php echo crm_config_ui_stat_card('Etiquetas', (string) count($labels), 'catálogo activo'); ?>
                <?php echo crm_config_ui_stat_card('Color base', !empty($labels[0]['color']) ? strtoupper((string) $labels[0]['color']) : '#3B82F6', 'primera referencia'); ?>
            </div>
        </div>
    </section>
    <?php endif; ?>

<div class="bg-surface border border-secondary/10 rounded-[1.5rem] p-6">
    <?php if ($action_ok === true): ?>
        <div class="mb-6 rounded-2xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 shadow-[0_18px_40px_-34px_rgba(16,185,129,0.45)]">
            <p class="label-mono text-[10px] text-emerald-700">Operación ejecutada correctamente.</p>
        </div>
    <?php elseif ($action_error): ?>
        <div class="mb-6 rounded-2xl border border-red-500/30 bg-red-500/10 px-4 py-3 shadow-[0_18px_40px_-34px_rgba(239,68,68,0.35)]">
            <p class="label-mono text-[10px] text-red-700"><?php echo s($action_error); ?></p>
        </div>
    <?php endif; ?>

    <div class="flex items-center justify-between mb-6">
        <div>
            <h3 class="text-xl font-display font-bold text-primary uppercase">Etiquetas de Prospectos</h3>
            <div class="mt-1">
                <?php echo crm_config_ui_tooltip('Catálogo visual', 'Crea y edita etiquetas cromáticas para segmentar prospectos. El objetivo aquí es mantener una taxonomía corta, clara y reutilizable en CRM.'); ?>
            </div>
        </div>
        <button
            type="button"
            id="label-new-button"
            class="<?php echo ui_button_classes('primary', 'md'); ?>"
        >Nueva etiqueta</button>
    </div>

    <div class="space-y-3">
        <?php if (empty($labels)): ?>
            <p class="label-mono text-[10px] text-secondary">Aún no hay etiquetas creadas.</p>
        <?php else: ?>
            <?php foreach ($labels as $label): ?>
                <?php $color = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($label['color'] ?? '')) ? strtoupper((string) $label['color']) : '#3B82F6'; ?>
                <div class="flex flex-col justify-between gap-3 rounded-2xl border border-secondary/10 bg-white/70 p-4 shadow-[0_18px_40px_-34px_rgba(15,23,42,0.2)] md:flex-row md:items-center">
                    <div class="flex items-center gap-3">
                        <span class="<?php echo ui_label_dot_classes('md'); ?> rounded-xl border border-secondary/10 bg-white/70 px-3 py-1.5" style="<?php echo s(ui_label_dot_style($color)); ?>">
                            <?php echo s((string) $label['name']); ?>
                        </span>
                        <span class="label-mono text-[10px] text-secondary"><?php echo s($color); ?></span>
                    </div>
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            data-label-action="edit"
                            data-id="<?php echo (int) $label['id']; ?>"
                            data-name="<?php echo s((string) $label['name']); ?>"
                            data-color="<?php echo s($color); ?>"
                            class="<?php echo ui_button_classes('secondary', 'sm'); ?>"
                        >Editar</button>
                        <form
                            hx-post="router.php?view=prospectos_etiquetas&action=delete"
                            hx-target="<?php echo s($prospect_labels_hx_target); ?>"
                            hx-swap="innerHTML"
                            hx-confirm="¿Seguro que quieres eliminar esta etiqueta?"
                            class="inline"
                        >
                            <input type="hidden" name="id" value="<?php echo (int) $label['id']; ?>">
                            <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Eliminar</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div id="label-modal" data-core-pines-modal-root="1" hidden aria-hidden="true" class="core-pines-modal">
        <div id="label-modal-backdrop" data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="label-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                <div class="flex items-center justify-between border-b border-secondary/10 px-6 py-4">
                    <h3 id="label-modal-title" class="text-xl font-display font-bold tracking-tight text-primary uppercase">Etiqueta</h3>
                    <button type="button" id="label-modal-close" data-core-pines-modal-close="1" aria-label="Cerrar diálogo" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                </div>

                <form id="label-modal-form" hx-post="router.php?view=prospectos_etiquetas&action=create" hx-target="<?php echo s($prospect_labels_hx_target); ?>" hx-swap="innerHTML" class="p-6 grid grid-cols-1 gap-4">
                    <input type="hidden" name="id" id="label-id">
                    <div>
                        <label for="label-name" class="label-mono text-[10px] text-secondary block mb-2">Nombre</label>
                        <input id="label-name" type="text" name="name" required class="<?php echo ui_field_classes('text'); ?>">
                    </div>
                    <div>
                        <label for="label-color" class="label-mono text-[10px] text-secondary block mb-2">Color</label>
                        <input id="label-color" type="color" name="color" value="#3B82F6" class="h-12 <?php echo ui_field_classes('color'); ?>">
                    </div>
                    <div class="flex justify-end gap-3 pt-2">
                        <button type="button" id="label-modal-cancel" data-core-pines-modal-close="1" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                        <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Guardar</button>
                    </div>
                </form>
            </section>
        </div>
    </div>
</div>

<script>
(function () {
    const modal = document.getElementById('label-modal');
    if (!modal) return;

    const modalForm = document.getElementById('label-modal-form');
    const modalTitle = document.getElementById('label-modal-title');
    const idField = document.getElementById('label-id');
    const nameField = document.getElementById('label-name');
    const colorField = document.getElementById('label-color');

    const closeModal = () => {
        if (window.CorePines && typeof window.CorePines.closeModal === 'function') {
            window.CorePines.closeModal(modal);
            return;
        }
        modal.hidden = true;
    };
    const openModal = () => {
        if (window.CorePines && typeof window.CorePines.openModal === 'function') {
            window.CorePines.openModal(modal, { initialFocus: nameField });
            return;
        }
        modal.hidden = false;
        nameField?.focus();
    };
    const setFormAction = (url) => {
        modalForm.setAttribute('hx-post', url);
        if (window.htmx && typeof window.htmx.process === 'function') {
            window.htmx.process(modalForm);
        }
    };

    const openCreate = () => {
        idField.value = '';
        nameField.value = '';
        colorField.value = '#3B82F6';
        modalTitle.textContent = 'Crear Etiqueta';
        setFormAction('router.php?view=prospectos_etiquetas&action=create');
        openModal();
    };

    const openEdit = (button) => {
        idField.value = button.dataset.id || '';
        nameField.value = button.dataset.name || '';
        colorField.value = button.dataset.color || '#3B82F6';
        modalTitle.textContent = 'Editar Etiqueta';
        setFormAction('router.php?view=prospectos_etiquetas&action=update');
        openModal();
    };

    document.getElementById('label-new-button')?.addEventListener('click', openCreate);
    document.querySelectorAll('[data-label-action="edit"]').forEach((button) => {
        button.addEventListener('click', () => openEdit(button));
    });
})();
</script>
</div>
