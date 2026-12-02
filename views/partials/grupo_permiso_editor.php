<?php
/**
 * Editor agrupado de las capacidades de un área dentro de un grupo.
 */

require_once __DIR__ . '/permission_language.php';

$permission_editor_group_id = (int) ($permission_editor_group_id ?? ($_REQUEST['group_id'] ?? 0));
$permission_editor_slug = strtolower(trim((string) ($permission_editor_slug ?? ($_REQUEST['permission_module'] ?? 'crm_core'))));
$permission_editor_key = strtolower(trim((string) ($permission_editor_key ?? ($_REQUEST['permission_key'] ?? ''))));
$permission_editor_domain = strtolower(trim((string) ($permission_editor_domain ?? ($_REQUEST['permission_domain'] ?? ''))));
$permission_editor_result = is_array($permission_editor_result ?? null) ? $permission_editor_result : [];

$permission_editor_matrix = $gestor_modulos->obtenerMatrizPermisos();
$permission_editor_groups = is_array($permission_editor_matrix['groups'] ?? null) ? $permission_editor_matrix['groups'] : [];
$permission_editor_modules = is_array($permission_editor_matrix['modules'] ?? null) ? $permission_editor_matrix['modules'] : [];
$permission_editor_group_name = 'Grupo';
foreach ($permission_editor_groups as $permission_editor_group) {
    if ((int) ($permission_editor_group['id'] ?? 0) === $permission_editor_group_id) {
        $permission_editor_group_name = (string) ($permission_editor_group['name'] ?? 'Grupo');
        break;
    }
}

$permission_editor_module_name = $permission_editor_slug;
$permission_editor_rows = [];
foreach ($permission_editor_modules as $permission_editor_module) {
    if (strtolower((string) ($permission_editor_module['slug'] ?? '')) !== $permission_editor_slug) {
        continue;
    }
    $permission_editor_module_name = (string) ($permission_editor_module['name'] ?? $permission_editor_slug);
    foreach ((array) ($permission_editor_module['permissions'] ?? []) as $permission_editor_permission) {
        $key = strtolower(trim((string) ($permission_editor_permission['permission_key'] ?? '')));
        if ($key === '') {
            continue;
        }
        $dot = strpos($key, '.');
        $domain = $dot === false ? $key : substr($key, 0, $dot);
        if ($permission_editor_key !== '' && $key !== $permission_editor_key) {
            continue;
        }
        if ($permission_editor_domain !== '' && $permission_editor_domain !== 'all' && $domain !== $permission_editor_domain) {
            continue;
        }

        $allowed = false;
        foreach ((array) ($permission_editor_permission['groups'] ?? []) as $permission_editor_group_row) {
            if ((int) ($permission_editor_group_row['group_id'] ?? 0) === $permission_editor_group_id) {
                $allowed = (bool) ($permission_editor_group_row['is_allowed'] ?? false);
                break;
            }
        }
        $permission_editor_rows[] = [
            'key' => $key,
            'domain' => $domain,
            'domain_label' => crm_permission_humanize($domain),
            'action_label' => crm_permission_action_label($dot === false ? $key : substr($key, $dot + 1)),
            'allowed' => $allowed,
        ];
    }
    break;
}

if ($permission_editor_domain === '' && $permission_editor_rows !== []) {
    $permission_editor_domain = (string) $permission_editor_rows[0]['domain'];
}
$permission_editor_domain_label = $permission_editor_domain === '' || $permission_editor_domain === 'all'
    ? $permission_editor_module_name
    : crm_permission_humanize($permission_editor_domain);
$permission_editor_is_protected = method_exists($gestor_modulos, 'esGrupoAdministradorProtegido')
    ? $gestor_modulos->esGrupoAdministradorProtegido($permission_editor_group_id)
    : false;
$permission_editor_is_clients = strtolower(trim($permission_editor_group_name)) === 'clientes';
$permission_editor_can_edit = $gestor_modulos->tienePermiso('crm_core', 'modulos.permisos', $current_group_id)
    && !$permission_editor_is_protected
    && !$permission_editor_is_clients
    && $permission_editor_rows !== [];
$permission_editor_error = (string) ($permission_editor_result['error'] ?? '');
$permission_editor_success = !empty($permission_editor_result['ok']);
?>

<div class="group-permission-editor-modal-root" data-group-permission-editor="1">
    <button type="button" data-group-permission-editor-close="1" class="group-permission-editor-backdrop" aria-label="Cerrar editor de permisos"></button>
    <section class="group-permission-editor-panel" role="dialog" aria-modal="true" aria-labelledby="group-permission-editor-title">
        <header class="flex items-start justify-between gap-4 border-b border-secondary/10 px-5 py-4">
            <div>
                <p class="label-mono text-[9px] uppercase tracking-[0.18em] text-tertiary">Editar permisos del área</p>
                <h2 id="group-permission-editor-title" class="mt-1 text-lg font-semibold text-primary">Permisos de <?php echo s($permission_editor_domain_label); ?></h2>
                <p class="mt-1 text-xs text-secondary"><?php echo s($permission_editor_group_name . ' · ' . $permission_editor_module_name); ?></p>
            </div>
            <button type="button" data-group-permission-editor-close="1" class="<?php echo ui_button_classes('secondary', 'md', true); ?> shrink-0" aria-label="Cerrar">×</button>
        </header>

        <div class="group-permission-editor-body p-5">
            <?php if ($permission_editor_success): ?>
                <div class="mb-4 rounded-xl border border-emerald-500/25 bg-emerald-500/5 px-3 py-2 label-mono text-[9px] text-emerald-700" role="status">Cambios aplicados.</div>
            <?php elseif ($permission_editor_error !== ''): ?>
                <div class="mb-4 rounded-xl border border-red-500/25 bg-red-500/5 px-3 py-2 label-mono text-[9px] text-red-700" role="alert"><?php echo s($permission_editor_error); ?></div>
            <?php endif; ?>

            <?php if ($permission_editor_rows === []): ?>
                <p class="text-sm text-secondary">No se encontraron permisos para esta área.</p>
            <?php elseif (!$permission_editor_can_edit): ?>
                <div class="rounded-xl border border-secondary/15 bg-neutral/30 px-4 py-3 text-sm text-secondary">Estos permisos son de solo lectura para este grupo.</div>
            <?php else: ?>
                <form
                    hx-post="router.php?view=configuracion_modulos&action=apply_permission_bundle"
                    hx-target="#group-permission-modal-container"
                    hx-swap="innerHTML"
                    hx-indicator="#hx-global-loading"
                    data-group-permission-editor-form="1"
                >
                    <input type="hidden" name="permission_editor" value="1">
                    <input type="hidden" name="slug" value="<?php echo s($permission_editor_slug); ?>">
                    <input type="hidden" name="group_id" value="<?php echo $permission_editor_group_id; ?>">
                    <input type="hidden" name="permission_domain" value="<?php echo s($permission_editor_domain); ?>">

                    <div class="mb-3 flex items-center justify-between gap-3">
                        <p class="text-sm text-secondary">¿Qué puede hacer este grupo?</p>
                        <div class="flex items-center gap-1.5">
                            <button type="button" data-group-permission-editor-set-all="1" data-value="1" class="label-mono text-[9px] text-tertiary hover:underline">Permitir todo</button>
                            <span class="text-secondary/30">·</span>
                            <button type="button" data-group-permission-editor-set-all="1" data-value="0" class="label-mono text-[9px] text-secondary hover:underline">Bloquear todo</button>
                        </div>
                    </div>

                    <div class="space-y-2 pr-1" data-group-permission-editor-list="1">
                        <?php foreach ($permission_editor_rows as $permission_editor_row): ?>
                            <div class="rounded-xl border border-secondary/10 bg-neutral/20 px-3 py-3" data-group-permission-editor-row="1" data-permission-key="<?php echo s($permission_editor_row['key']); ?>">
                                <input type="hidden" name="permission_values[<?php echo s($permission_editor_row['key']); ?>]" value="<?php echo $permission_editor_row['allowed'] ? '1' : '0'; ?>" data-group-permission-editor-value="1">
                                <div class="mb-2 flex items-baseline justify-between gap-3">
                                    <span class="text-sm font-semibold text-primary"><?php echo s($permission_editor_row['action_label']); ?></span>
                                    <span class="text-xs text-secondary"><?php echo s($permission_editor_row['domain_label']); ?></span>
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <button type="button" data-group-permission-editor-choice="1" data-value="1" class="rounded-lg border px-3 py-2 label-mono text-[9px] font-semibold transition <?php echo $permission_editor_row['allowed'] ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-700' : 'border-secondary/15 bg-surface text-secondary'; ?>">Sí, permitido</button>
                                    <button type="button" data-group-permission-editor-choice="1" data-value="0" class="rounded-lg border px-3 py-2 label-mono text-[9px] font-semibold transition <?php echo !$permission_editor_row['allowed'] ? 'border-red-500/40 bg-red-500/10 text-red-700' : 'border-secondary/15 bg-surface text-secondary'; ?>">No, bloqueado</button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="mt-5 flex items-center justify-end gap-2">
                        <button type="button" hx-post="router.php?view=configuracion_modulos&action=reset_permission_bundle" hx-include="closest form" hx-target="#group-permission-modal-container" hx-swap="innerHTML" hx-indicator="#hx-global-loading" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Restablecer</button>
                        <button type="submit" class="<?php echo ui_button_classes('primary', 'sm'); ?>">Aplicar</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </section>
</div>

<script data-fragment-script="grupo-permiso-editor">
(function () {
    const modal = document.querySelector('[data-group-permission-editor="1"]');
    if (!modal || modal.dataset.bound === '1') return;
    modal.dataset.bound = '1';
    document.body.classList.add('overflow-hidden');
    if (document.body.dataset.groupPermissionModalCleanupBound !== '1') {
        document.body.dataset.groupPermissionModalCleanupBound = '1';
        document.body.addEventListener('htmx:afterSwap', () => {
            if (!document.querySelector('[data-group-permission-editor="1"]')) {
                document.body.classList.remove('overflow-hidden');
            }
        });
    }
    const close = () => {
        modal.remove();
        document.body.classList.remove('overflow-hidden');
    };
    modal.querySelectorAll('[data-group-permission-editor-close="1"]').forEach((button) => button.addEventListener('click', close));
    const rows = Array.from(modal.querySelectorAll('[data-group-permission-editor-row="1"]'));
    const selectedClasses = ['border-emerald-500/40', 'bg-emerald-500/10', 'text-emerald-700'];
    const deniedClasses = ['border-red-500/40', 'bg-red-500/10', 'text-red-700'];
    const idleClasses = ['border-secondary/15', 'bg-surface', 'text-secondary'];
    const paintRow = (row) => {
        const value = row.querySelector('[data-group-permission-editor-value="1"]');
        const isAllowed = value?.value === '1';
        row.querySelectorAll('[data-group-permission-editor-choice="1"]').forEach((choice) => {
            choice.classList.remove(...selectedClasses, ...deniedClasses, ...idleClasses);
            const selected = choice.dataset.value === (isAllowed ? '1' : '0');
            choice.classList.add(...(selected ? (isAllowed ? selectedClasses : deniedClasses) : idleClasses));
        });
    };
    const setRowValue = (row, nextValue) => {
        const value = row.querySelector('[data-group-permission-editor-value="1"]');
        if (value) value.value = nextValue === '1' ? '1' : '0';
        paintRow(row);
    };
    rows.forEach((row) => {
        row.querySelectorAll('[data-group-permission-editor-choice="1"]').forEach((choice) => choice.addEventListener('click', () => setRowValue(row, choice.dataset.value)));
        paintRow(row);
    });
    modal.querySelectorAll('[data-group-permission-editor-set-all="1"]').forEach((button) => button.addEventListener('click', () => rows.forEach((row) => setRowValue(row, button.dataset.value))));
    const onKeydown = (event) => {
        if (!document.body.contains(modal)) {
            document.removeEventListener('keydown', onKeydown);
            return;
        }
        if (event.key === 'Escape') {
            document.removeEventListener('keydown', onKeydown);
            close();
        }
    };
    document.addEventListener('keydown', onKeydown);
})();
</script>
