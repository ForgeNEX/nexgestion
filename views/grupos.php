<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// views/grupos.php - Gestión de grupos (MVP funcional)
require_once __DIR__ . '/partials/config_ui.php';

$grupos_hx_target = $grupos_hx_target ?? '#main-content';
$grupos_action_view = $grupos_action_view ?? 'grupos';
$grupos_embed_mode = $grupos_embed_mode ?? 'default';
$grupos_is_config_mode = $grupos_embed_mode === 'config';
$canCreateGroups = isset($gestor_modulos, $current_group_id)
    && $gestor_modulos->tienePermiso('crm_core', $grupos_is_config_mode ? 'configuracion_grupos.crear' : 'grupos.crear', $current_group_id);
$canEditGroups = isset($gestor_modulos, $current_group_id)
    && $gestor_modulos->tienePermiso('crm_core', $grupos_is_config_mode ? 'configuracion_grupos.editar' : 'grupos.editar', $current_group_id);
$canDeleteGroups = isset($gestor_modulos, $current_group_id)
    && $gestor_modulos->tienePermiso('crm_core', $grupos_is_config_mode ? 'configuracion_grupos.eliminar' : 'grupos.eliminar', $current_group_id);
$canManageGroupPermissions = isset($gestor_modulos, $current_group_id)
    && $gestor_modulos->tienePermiso('crm_core', 'modulos.permisos', $current_group_id);

$groups = require __DIR__ . '/../actions/grupos/list.php';
$protectedGroupIds = [];
try {
    $settingKey = 'core_protected_group_ids_v1';
    $settingStmt = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = :key LIMIT 1");
    $settingStmt->execute([':key' => $settingKey]);
    $rawProtected = $settingStmt->fetchColumn();
    if (is_string($rawProtected) && trim($rawProtected) !== '') {
        $decoded = json_decode($rawProtected, true);
        if (is_array($decoded)) {
            foreach ($decoded as $value) {
                $candidate = (int) $value;
                if ($candidate > 0) {
                    $protectedGroupIds[] = $candidate;
                }
            }
        }
    }

    if ($protectedGroupIds === [] && is_array($groups)) {
        foreach ($groups as $groupRow) {
            $name = strtolower(trim((string) ($groupRow['name'] ?? '')));
            $groupId = (int) ($groupRow['id'] ?? 0);
            if ($groupId > 0 && in_array($name, ['administrador', 'admin', 'administrator', 'usuarios', 'clientes'], true)) {
                $protectedGroupIds[] = $groupId;
            }
        }
    }
    $protectedGroupIds = array_values(array_unique(array_filter($protectedGroupIds, static fn ($v) => (int) $v > 0)));
} catch (Throwable $e) {
    $protectedGroupIds = [];
}

$stockGroupLabels = [
    'administrador' => 'Administrador',
    'admin' => 'Administrador',
    'administrator' => 'Administrador',
    'usuarios' => 'Usuarios (base recomendada)',
];
$permissionSourceGroups = [];
$reassignmentGroups = [];
$defaultReassignmentGroupId = 0;
foreach (is_array($groups) ? $groups : [] as $groupRow) {
    $groupNameKey = strtolower(trim((string) ($groupRow['name'] ?? '')));
    $groupId = (int) ($groupRow['id'] ?? 0);
    if ($groupId > 0 && $groupNameKey === 'usuarios') {
        $defaultReassignmentGroupId = $groupId;
    }
    if ($groupId > 0 && $groupNameKey !== 'clientes') {
        $sourceLabel = isset($stockGroupLabels[$groupNameKey])
            ? $stockGroupLabels[$groupNameKey]
            : 'Personalizado · ' . (string) ($groupRow['name'] ?? 'Grupo personalizado');
        $reassignmentGroups[] = [
            'id' => $groupId,
            'label' => $sourceLabel,
        ];
        $permissionSourceGroups[] = [
            'id' => $groupId,
            'label' => $sourceLabel,
        ];
    }
}
$permissionSourceGroups = array_values(array_filter($permissionSourceGroups, static fn (array $group): bool => (int) ($group['id'] ?? 0) > 0));
$administrativeGroupIds = isset($gestor_modulos)
    ? $gestor_modulos->obtenerIdsGruposAdministrativos(array_map(static fn (array $group): int => (int) ($group['id'] ?? 0), is_array($groups) ? $groups : []))
    : [];
$protectedAdminGroupIds = isset($gestor_modulos) && method_exists($gestor_modulos, 'esGrupoAdministradorProtegido')
    ? array_values(array_filter(array_map(static fn (array $group): int => (int) ($group['id'] ?? 0), is_array($groups) ? $groups : []), static fn (int $id): bool => $id > 0 && $gestor_modulos->esGrupoAdministradorProtegido($id)))
    : [];
$clientGroupIds = [];
foreach ((array) $groups as $groupRow) {
    if (strtolower(trim((string) ($groupRow['name'] ?? ''))) === 'clientes') {
        $clientGroupId = (int) ($groupRow['id'] ?? 0);
        if ($clientGroupId > 0) {
            $clientGroupIds[] = $clientGroupId;
        }
    }
}
$immutableGroupIds = array_values(array_unique(array_merge($protectedAdminGroupIds, $clientGroupIds)));

$action_ok = null;
$action_error = null;
if (isset($group_action_result) && is_array($group_action_result)) {
    $action_ok = $group_action_result['ok'] ?? false;
    $action_error = $group_action_result['error'] ?? null;
}

$groupsTotal = is_countable($groups) ? count($groups) : 0;
$protectedGroupsTotal = count($immutableGroupIds);
$editableGroupsTotal = max(0, $groupsTotal - $protectedGroupsTotal);
$requestedGroupPermissionsId = (int) ($_REQUEST['group_id'] ?? 0);
$requestedGroupPermissionsMode = strtolower(trim((string) ($_REQUEST['mode'] ?? '')));
$createdGroupPermissionsId = isset($group_action_result['group_id']) ? (int) $group_action_result['group_id'] : 0;
$showGroupPermissions = $requestedGroupPermissionsMode === 'permissions' && $requestedGroupPermissionsId > 0;
if ($grupos_is_config_mode && $action_ok === true && $createdGroupPermissionsId > 0) {
    $requestedGroupPermissionsId = $createdGroupPermissionsId;
    $showGroupPermissions = true;
}

if ($showGroupPermissions) {
    $group_permissions_id = $requestedGroupPermissionsId;
    include __DIR__ . '/partials/grupo_permisos.php';
    return;
}
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500">
    <?php if ($action_ok === true): ?>
        <div class="mb-6 bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="success" data-feedback-message="Operación ejecutada correctamente.">
            <p class="label-mono text-[10px] text-emerald-700" data-feedback-text="1">Operación ejecutada correctamente.</p>
        </div>
    <?php elseif ($action_error): ?>
        <div class="mb-6 bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $action_error); ?>">
            <p class="label-mono text-[10px] text-red-700" data-feedback-text="1"><?php echo s($action_error); ?></p>
        </div>
    <?php endif; ?>

    <?php if ($grupos_is_config_mode): ?>
        <?php
        $moduleHeroTitle = 'GRUPOS';
        $moduleHeroDescription = 'Mapa de roles y permisos del tenant, con protección explícita para los perfiles base del sistema.';
        $moduleHeroActionsHtml = '<span class="inline-flex items-center gap-2 rounded-full border border-tertiary/15 bg-tertiary/10 px-3 py-2 label-mono text-[10px] uppercase tracking-[0.24em] text-tertiary"><span class="inline-flex h-2 w-2 rounded-full bg-tertiary"></span>Matriz de acceso</span>';
        $moduleHeroOnCanvas = true;
        include __DIR__ . '/partials/module_hero.php';
        ?>
        <div class="mt-4 mb-6 grid grid-cols-1 md:grid-cols-3 gap-4">
            <?php echo crm_config_ui_stat_card('Roles', (string) $groupsTotal, 'Grupos cargados en el tenant.'); ?>
            <?php echo crm_config_ui_stat_card('Base', (string) $protectedGroupsTotal, 'Perfiles protegidos para no romper el runtime.', $protectedGroupsTotal > 0 ? 'text-tertiary' : 'text-secondary'); ?>
            <?php echo crm_config_ui_stat_card('Editables', (string) $editableGroupsTotal, 'Roles disponibles para extender la matriz de acceso.'); ?>
        </div>
    <?php endif; ?>

    <div class="flex flex-col md:flex-row md:items-end justify-between gap-6 mb-10 <?php echo $grupos_is_config_mode ? 'rounded-[1.75rem] border border-secondary/10 bg-surface p-5 shadow-[0_18px_60px_-40px_rgba(15,23,42,0.35)]' : ''; ?>">
        <div>
            <div class="flex items-center gap-2">
                <p class="label-mono text-secondary mb-1"><?php echo $grupos_is_config_mode ? 'Matriz de permisos' : 'Marco de seguridad'; ?></p>
                <?php echo $grupos_is_config_mode ? crm_config_ui_tooltip('Usa esta vista para definir perfiles de acceso. Los grupos base quedan protegidos y la trazabilidad se consulta desde Auditoría.') : ''; ?>
            </div>
            <h2 class="text-3xl font-display font-bold tracking-tight text-primary uppercase">Grupos y Permisos</h2>
        </div>
        <button
            hx-get="router.php?view=configuracion_auditoria"
            hx-target="<?php echo s($grupos_hx_target); ?>"
            hx-swap="innerHTML"
            hx-push-url="admin.php?view=configuracion&section=configuracion_auditoria"
            class="<?php echo ui_button_classes('secondary', 'sm'); ?>"
        >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg>
            Auditoría de Roles
        </button>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6">
        <?php foreach ($groups as $group): ?>
            <?php
            $groupId = (int) ($group['id'] ?? 0);
            $isSystemBaseGroup = $groupId > 0 && in_array($groupId, $protectedGroupIds, true);
            $isClientsSystemGroup = strtolower(trim((string) ($group['name'] ?? ''))) === 'clientes';
            $isProtectedAdminGroup = in_array($groupId, $protectedAdminGroupIds, true);
            $isAdministrativeGroup = in_array($groupId, $administrativeGroupIds, true);
            ?>
            <div class="bg-surface p-8 rounded-lg border border-secondary/10 shadow-xs flex flex-col justify-between group hover:border-tertiary/30 transition-all duration-300 relative overflow-hidden">
                <div class="relative z-10">
                    <div class="flex items-center justify-between mb-6">
                        <div class="w-12 h-12 bg-neutral rounded-xs flex items-center justify-center text-secondary border border-secondary/10 group-hover:bg-tertiary group-hover:text-white transition-all">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg>
                        </div>
                        <span class="label-mono text-[9px] px-2 py-0.5 rounded-xs <?php echo ui_badge_skin_classes('neutral'); ?>">ID: 0<?php echo $group['id']; ?></span>
                    </div>
                    
                    <div class="flex flex-wrap items-center gap-2 mb-3">
                        <h3 class="text-xl font-display font-bold text-primary uppercase tracking-tight group-hover:text-tertiary transition-colors"><?php echo s($group['name']); ?></h3>
                        <?php if ($isAdministrativeGroup): ?>
                            <span class="gap-1 <?php echo ui_badge_classes('warning', 'soft', 'sm', true); ?>" title="Este grupo tiene capacidades administrativas efectivas">
                                <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3l7 4v5c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V7l7-4z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4"></path></svg>
                                Administrativo
                            </span>
                        <?php endif; ?>
                        <?php if ($isProtectedAdminGroup): ?>
                            <span class="gap-1 <?php echo ui_badge_classes('warning', 'soft', 'sm', true); ?>" title="Plantilla protegida con acceso total">
                                Plantilla protegida
                            </span>
                        <?php endif; ?>
                    </div>
                    <p class="text-secondary text-xs font-medium leading-relaxed mb-8 min-h-[3rem]">
                        <?php echo s($group['description']); ?>
                    </p>
                </div>

                <div class="relative z-10 flex flex-wrap items-center justify-between gap-3 pt-6 border-t border-neutral">
                    <button
                        type="button"
                        data-group-action="view"
                        data-id="<?php echo (int) $group['id']; ?>"
                        data-name="<?php echo s($group['name']); ?>"
                        data-description="<?php echo s($group['description'] ?? ''); ?>"
                        class="label-mono text-[10px] text-tertiary font-bold hover:underline underline-offset-4 transition-all uppercase"
                    >
                        Ver
                    </button>

                    <div class="flex min-w-0 max-w-full flex-wrap items-center justify-end gap-2">
                        <?php if ($canManageGroupPermissions && !$isClientsSystemGroup && !$isProtectedAdminGroup): ?>
                            <?php
                            $groupPermissionsRouterUrl = 'router.php?view=' . urlencode($grupos_action_view) . ($grupos_is_config_mode ? '&section=configuracion_grupos' : '') . '&mode=permissions&group_id=' . $groupId . '&permission_module=crm_core';
                            $groupPermissionsPushUrl = $grupos_is_config_mode
                                ? 'admin.php?view=configuracion&section=configuracion_grupos&mode=permissions&group_id=' . $groupId . '&permission_module=crm_core'
                                : 'admin.php?view=grupos&mode=permissions&group_id=' . $groupId . '&permission_module=crm_core';
                            ?>
                            <button
                                type="button"
                                hx-get="<?php echo s($groupPermissionsRouterUrl); ?>"
                                hx-target="<?php echo s($grupos_hx_target); ?>"
                                hx-swap="innerHTML"
                                hx-push-url="<?php echo s($groupPermissionsPushUrl); ?>"
                                class="rounded-xl border border-tertiary/25 px-3 py-2 label-mono text-[9px] text-tertiary hover:border-tertiary/50 hover:bg-tertiary/5 transition-all"
                            >Permisos</button>
                        <?php endif; ?>
                        <?php if ($canManageGroupPermissions && !$isClientsSystemGroup && !$isProtectedAdminGroup): ?>
                            <form
                                hx-post="router.php?view=<?php echo urlencode($grupos_action_view); ?>&action=reset_permissions"
                                hx-target="<?php echo s($grupos_hx_target); ?>"
                                hx-swap="innerHTML"
                                hx-confirm="¿Restablecer los permisos de este grupo a su configuración inicial? Se perderán los cambios actuales."
                                class="inline"
                            >
                                <input type="hidden" name="id" value="<?php echo (int) $group['id']; ?>">
                                <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>" title="Restablecer permisos iniciales">Restablecer</button>
                            </form>
                        <?php endif; ?>
                        <?php if ($canEditGroups && !$isClientsSystemGroup && !$isProtectedAdminGroup): ?>
                            <button
                                type="button"
                                data-group-action="edit"
                                data-id="<?php echo (int) $group['id']; ?>"
                                data-name="<?php echo s($group['name']); ?>"
                                data-description="<?php echo s($group['description'] ?? ''); ?>"
                                class="<?php echo ui_button_classes('secondary', 'sm', true); ?>"
                                title="Editar"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path></svg>
                            </button>
                        <?php endif; ?>
                        <?php if ($canDeleteGroups && !$isSystemBaseGroup): ?>
                            <form
                                hx-post="router.php?view=<?php echo urlencode($grupos_action_view); ?>&action=delete"
                                hx-target="<?php echo s($grupos_hx_target); ?>"
                                hx-swap="innerHTML"
                                hx-confirm="¿Seguro que quieres eliminar este grupo?"
                                class="inline-flex min-w-0 max-w-full items-center gap-2"
                            >
                                <input type="hidden" name="id" value="<?php echo (int) $group['id']; ?>">
                                <select name="reassign_group_id" class="w-[10rem] min-w-0 max-w-full overflow-hidden text-ellipsis whitespace-nowrap text-[10px] <?php echo ui_field_classes('select', 'md', 'auto'); ?>" title="Grupo al que pasarán sus miembros">
                                    <?php foreach ($reassignmentGroups as $reassignmentGroup): ?>
                                        <?php if ((int) $reassignmentGroup['id'] === $groupId): continue; endif; ?>
                                        <option value="<?php echo (int) $reassignmentGroup['id']; ?>"<?php echo (int) $reassignmentGroup['id'] === $defaultReassignmentGroupId ? ' selected' : ''; ?>><?php echo s((string) $reassignmentGroup['label']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Eliminar">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="absolute bottom-0 left-0 w-8 h-[2px] bg-neutral group-hover:bg-tertiary transition-colors mb-2 ml-2"></div>
            </div>
        <?php endforeach; ?>

        <?php if ($canCreateGroups): ?>
            <button id="group-new-button" type="button" class="bg-neutral/50 p-8 rounded-lg border-2 border-dashed border-secondary/10 flex flex-col items-center justify-center gap-4 text-secondary hover:text-tertiary hover:border-tertiary/30 hover:bg-surface transition-all duration-300 group active:scale-95">
                <div class="w-12 h-12 rounded-xs bg-surface flex items-center justify-center border border-secondary/10 group-hover:scale-110 group-hover:border-tertiary transition-all">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                </div>
                <div class="text-center">
                    <span class="block label-mono text-[10px] font-bold uppercase mb-1">Añadir rol del sistema</span>
                    <span class="label-mono text-[8px] text-secondary/60">Inicializar nuevo nodo de permisos</span>
                </div>
            </button>
        <?php endif; ?>
    </div>

    <div
        id="group-modal"
        data-core-pines-modal-root="1"
        data-core-pines-modal-variant="settings"
        hidden
        aria-hidden="true"
        class="core-pines-modal core-pines-modal--settings"
    >
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="group-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                <header class="core-pines-modal__header">
                    <div>
                        <p class="core-pines-modal__eyebrow">Configuración · Grupos</p>
                        <h3 id="group-modal-title" class="core-pines-modal__title">Grupo</h3>
                        <p class="core-pines-modal__description">Define el nombre, la descripción y la base de permisos del grupo.</p>
                    </div>
                    <button type="button" id="group-modal-close" data-core-pines-modal-close="1" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg" aria-label="Cerrar grupo">×</button>
                </header>

                <form id="group-modal-form" hx-post="router.php?view=<?php echo urlencode($grupos_action_view); ?>&action=create" hx-target="<?php echo s($grupos_hx_target); ?>" hx-swap="innerHTML" hx-on::after-request="window.CorePines.closeModal('group-modal')" class="core-pines-modal__form">
                    <input type="hidden" name="id" id="group-id">

                    <div class="core-pines-modal__body">
                    <div class="core-pines-modal__field">
                        <label for="group-name">Nombre</label>
                        <input id="group-name" type="text" name="name" required class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                    </div>

                    <div class="core-pines-modal__field">
                        <label for="group-description">Descripción</label>
                        <textarea id="group-description" name="description" rows="5" class="core-pines-modal__input <?php echo ui_field_classes('textarea'); ?>"></textarea>
                    </div>

                    <div id="group-permission-source-field" class="core-pines-modal__field">
                        <label for="group-permission-source">Base de permisos <span>(obligatoria al crear)</span></label>
                        <select id="group-permission-source" name="permission_source_group_id" required class="core-pines-modal__input <?php echo ui_field_classes('select'); ?>">
                            <option value="">Selecciona un grupo stock…</option>
                            <?php foreach ($permissionSourceGroups as $sourceGroup): ?>
                                <option value="<?php echo (int) $sourceGroup['id']; ?>"><?php echo s((string) $sourceGroup['label']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($permissionSourceGroups === []): ?>
                            <p class="mt-2 text-xs text-red-700">No hay grupos stock disponibles para copiar permisos.</p>
                        <?php else: ?>
                            <p class="mt-2 text-xs text-secondary">El nuevo grupo heredará los accesos y permisos actuales de esta base stock o personalizada.</p>
                        <?php endif; ?>
                    </div>
                    </div>

                    <footer class="core-pines-modal__footer">
                        <button type="button" id="group-modal-cancel" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                        <?php if ($canCreateGroups || $canEditGroups): ?>
                            <button type="submit" id="group-submit-button" class="core-pines-modal__primary-action <?php echo ui_button_classes('primary', 'md'); ?>">Guardar</button>
                        <?php endif; ?>
                    </footer>
                </form>
            </section>
        </div>
    </div>
</div>

<script>
(function () {
    const modal = document.getElementById('group-modal');
    if (!modal) return;

    if (window.CorePines && typeof window.CorePines.mountModals === 'function') {
        window.CorePines.mountModals(document);
    }

    const modalTitle = document.getElementById('group-modal-title');
    const modalForm = document.getElementById('group-modal-form');
    const submitButton = document.getElementById('group-submit-button');

    const fields = {
        id: document.getElementById('group-id'),
        name: document.getElementById('group-name'),
        description: document.getElementById('group-description'),
        permissionSource: document.getElementById('group-permission-source')
    };
    const permissionSourceField = document.getElementById('group-permission-source-field');

    const openModal = () => {
        if (window.CorePines && typeof window.CorePines.openModal === 'function') {
            window.CorePines.openModal('group-modal', { initialFocus: '#group-name' });
        }
    };

    const setReadOnly = (readOnly) => {
        [fields.name, fields.description, fields.permissionSource].forEach((el) => {
            if (!el) return;
            el.disabled = readOnly;
        });
        if (permissionSourceField) {
            permissionSourceField.classList.toggle('hidden', readOnly);
        }
        if (submitButton) {
            submitButton.classList.toggle('hidden', readOnly);
        }
    };

    const resetForm = () => {
        fields.id.value = '';
        fields.name.value = '';
        fields.description.value = '';
        if (fields.permissionSource) fields.permissionSource.value = '';
    };
    const setFormAction = (url) => {
        modalForm.setAttribute('hx-post', url);
        if (window.htmx && typeof window.htmx.process === 'function') {
            window.htmx.process(modalForm);
        }
    };

    const openCreate = () => {
        resetForm();
        setReadOnly(false);
        permissionSourceField?.classList.remove('hidden');
        modalTitle.textContent = 'Crear Grupo';
        setFormAction('router.php?view=<?php echo addslashes($grupos_action_view); ?>&action=create');
        openModal();
    };

    const openEditOrView = (button, mode) => {
        resetForm();
        fields.id.value = button.dataset.id || '';
        fields.name.value = button.dataset.name || '';
        fields.description.value = button.dataset.description || '';

        const isView = mode === 'view';
        setReadOnly(isView);
        if (fields.permissionSource) fields.permissionSource.disabled = true;
        permissionSourceField?.classList.add('hidden');
        if (fields.permissionSource) fields.permissionSource.value = '';
        modalTitle.textContent = isView ? 'Detalle de Grupo' : 'Editar Grupo';
        setFormAction('router.php?view=<?php echo addslashes($grupos_action_view); ?>&action=update');
        openModal();
    };

    document.getElementById('group-new-button')?.addEventListener('click', openCreate);

    document.querySelectorAll('[data-group-action="edit"]').forEach((button) => {
        button.addEventListener('click', () => openEditOrView(button, 'edit'));
    });

    document.querySelectorAll('[data-group-action="view"]').forEach((button) => {
        button.addEventListener('click', () => openEditOrView(button, 'view'));
    });
})();
</script>
