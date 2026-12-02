<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// views/usuarios.php - Gestión de usuarios (MVP funcional)

use App\UI\List\ListColumn;
use App\UI\List\ListDefinition;
use App\UI\List\ListNavigation;
use App\UI\List\ListPagination;
use App\UI\List\ListResult;
use App\UI\List\ListSearch;
use App\UI\List\ListSort;
use App\UI\List\ListState;
use App\UI\List\ListSurface;

/** @var PDO $pdo */
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/partials/config_ui.php';

$usuarios_hx_target = $usuarios_hx_target ?? '#main-content';
$usuarios_action_view = $usuarios_action_view ?? 'usuarios';
$usuarios_embed_mode = $usuarios_embed_mode ?? 'default';
$usuarios_is_config_mode = $usuarios_embed_mode === 'config';
$canCreateUsers = isset($gestor_modulos, $current_group_id)
    && $gestor_modulos->tienePermiso('crm_core', $usuarios_is_config_mode ? 'configuracion_usuarios.crear' : 'usuarios.crear', $current_group_id);
$canEditUsers = isset($gestor_modulos, $current_group_id)
    && $gestor_modulos->tienePermiso('crm_core', $usuarios_is_config_mode ? 'configuracion_usuarios.editar' : 'usuarios.editar', $current_group_id);
$canDeleteUsers = isset($gestor_modulos, $current_group_id)
    && $gestor_modulos->tienePermiso('crm_core', $usuarios_is_config_mode ? 'configuracion_usuarios.eliminar' : 'usuarios.eliminar', $current_group_id);

$groups = [];

try {
    $groups_stmt = $pdo->query("SELECT id, name FROM groups ORDER BY name ASC");
    $groups = $groups_stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error al listar grupos en usuarios: " . $e->getMessage());
}

$administrativeGroupIds = isset($gestor_modulos)
    ? $gestor_modulos->obtenerIdsGruposAdministrativos(array_map(static fn (array $group): int => (int) ($group['id'] ?? 0), $groups))
    : [];

$action_ok = null;
$action_error = null;
if (isset($user_action_result) && is_array($user_action_result)) {
    $action_ok = $user_action_result['ok'] ?? false;
    $action_error = $user_action_result['error'] ?? null;
}

$usuarios_list_include_transfer_candidates = $canDeleteUsers;
$usuarios_list_administrative_group_ids = $administrativeGroupIds;
$usersList = require __DIR__ . '/../actions/usuarios/list.php';
unset($usuarios_list_include_transfer_candidates, $usuarios_list_administrative_group_ids);

$users = is_array($usersList['items'] ?? null) ? $usersList['items'] : [];
$usersTotal = (int) ($usersList['total'] ?? 0);
$usersActive = (int) ($usersList['active'] ?? 0);
$usersSearch = (string) ($usersList['search'] ?? '');
$usersSort = (string) ($usersList['sort'] ?? 'created_desc');
$usersPage = max(1, (int) ($usersList['page'] ?? 1));
$usersPerPage = (int) ($usersList['per_page'] ?? 25);
$usersListError = is_string($usersList['error'] ?? null) ? $usersList['error'] : null;
$transferCandidates = is_array($usersList['transfer_candidates'] ?? null) ? $usersList['transfer_candidates'] : [];
$protectedPrimaryAdminId = (int) ($usersList['protected_primary_admin_id'] ?? 0);
$focusUserId = max(0, (int) ($_GET['focus_id'] ?? 0));
$groupsTotal = is_countable($groups) ? count($groups) : 0;
$defaultUserGroupId = '';
foreach ($groups as $groupRow) {
    if (mb_strtolower(trim((string) ($groupRow['name'] ?? '')), 'UTF-8') === 'usuarios') {
        $defaultUserGroupId = (string) ((int) ($groupRow['id'] ?? 0));
        break;
    }
}
if ($defaultUserGroupId === '' && !empty($groups[0]['id'])) {
    $defaultUserGroupId = (string) ((int) $groups[0]['id']);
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

    <?php if ($usuarios_is_config_mode): ?>
        <?php
        $moduleHeroTitle = 'USUARIOS';
        $moduleHeroDescription = 'Directorio operativo de colaboradores, grupos asignados, estado de acceso y acciones rápidas desde Configuración.';
        $moduleHeroActionsHtml = '<span class="inline-flex items-center gap-2 rounded-full border border-tertiary/15 bg-tertiary/10 px-3 py-2 label-mono text-[10px] uppercase tracking-[0.24em] text-tertiary"><span class="inline-flex h-2 w-2 rounded-full bg-tertiary"></span>Directorio interno</span>';
        $moduleHeroOnCanvas = true;
        include __DIR__ . '/partials/module_hero.php';
        ?>
        <div class="mt-4 mb-6 grid grid-cols-1 md:grid-cols-3 gap-4">
            <?php echo crm_config_ui_stat_card('Usuarios', (string) $usersTotal, 'Directorio total actualmente visible.'); ?>
            <?php echo crm_config_ui_stat_card('Activos', (string) $usersActive, 'Accesos internos habilitados en este momento.', $usersActive > 0 ? 'text-tertiary' : 'text-secondary'); ?>
            <?php echo crm_config_ui_stat_card('Grupos', (string) $groupsTotal, 'Roles disponibles para la asignación de acceso.'); ?>
        </div>
    <?php endif; ?>

    <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <div class="flex items-center gap-2">
                <p class="label-mono text-secondary mb-1"><?php echo $usuarios_is_config_mode ? 'Operativa de acceso' : 'Consola administrativa'; ?></p>
                <?php echo $usuarios_is_config_mode ? crm_config_ui_tooltip('Gestiona altas, cambios de grupo, estado de acceso y consulta rápida del perfil operativo de cada colaborador.') : ''; ?>
            </div>
            <h2 class="text-2xl font-display font-bold tracking-tight text-primary uppercase"><?php echo $usuarios_is_config_mode ? 'Directorio de colaboradores' : 'Gestión de Usuarios'; ?></h2>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <?php if ($canCreateUsers): ?>
                <button
                    type="button"
                    id="user-new-button"
                    class="<?php echo ui_button_classes('primary', 'md'); ?>"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path></svg>
                    Nuevo Registro
                </button>
                <button
                    type="button"
                    id="user-invite-button"
                    class="<?php echo ui_button_classes('secondary', 'md'); ?>"
                >
                    Invitar por email
                </button>
            <?php endif; ?>
        </div>
    </div>

    <?php ob_start(); ?>
                        <?php foreach ($users as $user): ?>
                            <?php
                            $avatar_choice = user_avatar_choice(
                                (string) ($user['avatar_style'] ?? ''),
                                (string) ($user['avatar_seed'] ?? ''),
                                (string) ($user['email'] ?? $user['name'] ?? 'user')
                            );
                            $avatar_url = user_avatar_url($avatar_choice['style'], $avatar_choice['seed'], 64);
                            $isAdministrativeUser = in_array((int) ($user['group_id'] ?? 0), $administrativeGroupIds, true);
                            $isProtectedPrimaryAdmin = (int) ($user['id'] ?? 0) === $protectedPrimaryAdminId;
                            $isCurrentUser = isset($current_user_id) && (int) $current_user_id === (int) ($user['id'] ?? 0);
                            ?>
                            <tr data-core-list-row="<?php echo (int) $user['id']; ?>" class="group hover:bg-neutral/30 transition-all duration-200">
                                <td data-core-list-column="colaborador" class="px-6 py-4">
                                    <button
                                        type="button"
                                        data-user-action="view"
                                        data-id="<?php echo (int) $user['id']; ?>"
                                        class="flex w-full items-center gap-4 text-left rounded-md -m-2 p-2 hover:bg-neutral/60 focus:outline-hidden focus:ring-2 focus:ring-tertiary/40 transition-colors"
                                        title="Abrir perfil"
                                        aria-label="Abrir perfil de <?php echo s((string) ($user['name'] ?? 'Usuario')); ?>"
                                    >
                                        <img src="<?php echo s($avatar_url); ?>" alt="" class="w-10 h-10 rounded-xs border border-secondary/20 group-hover:border-tertiary transition-colors bg-surface object-cover">
                                        <div class="min-w-0">
                                            <p class="font-bold text-primary truncate"><?php echo s($user['name']); ?></p>
                                            <p class="label-mono text-[9px] text-secondary truncate"><?php echo s($user['email']); ?></p>
                                        </div>
                                    </button>
                                </td>
                                <td data-core-list-column="rol" class="px-6 py-4">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="inline-flex px-2 py-1 label-mono text-[9px] rounded-xs <?php echo ui_badge_skin_classes('neutral'); ?>">
                                            <?php echo s($user['group_name'] ?? 'Sin grupo'); ?>
                                        </span>
                                        <?php if ($isAdministrativeUser): ?>
                                            <span class="gap-1 <?php echo ui_badge_classes('warning', 'soft', 'sm', true); ?>" title="Miembro de un grupo con capacidades administrativas">
                                                <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3l7 4v5c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V7l7-4z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4"></path></svg>
                                                Administrativo
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td data-core-list-column="estado" class="px-6 py-4">
                                    <div class="flex items-center gap-2">
                                        <div class="w-1.5 h-1.5 rounded-full <?php echo ($user['status'] ?? 'active') === 'active' ? 'bg-tertiary' : 'bg-secondary'; ?>"></div>
                                        <span class="label-mono text-[10px] text-primary"><?php echo s(($user['status'] ?? 'active') === 'active' ? 'Activo' : 'Inactivo'); ?></span>
                                    </div>
                                </td>
                                <td data-core-list-column="registro" class="px-6 py-4">
                                    <p class="text-xs font-medium text-primary"><?php echo !empty($user['created_at']) ? date('d.M.y', strtotime($user['created_at'])) : '---'; ?></p>
                                    <p class="label-mono text-[9px] text-secondary"><?php echo !empty($user['created_at']) ? date('H:i', strtotime($user['created_at'])) . ' h' : '---'; ?></p>
                                </td>
                                <td data-core-list-column="acciones" class="px-6 py-4 text-right">
                                    <div class="flex items-center justify-end gap-2 opacity-100 md:opacity-0 md:group-hover:opacity-100 transition-opacity duration-200">
                                        <?php if ($canEditUsers): ?>
                                            <button
                                                type="button"
                                                data-user-action="edit"
                                                data-id="<?php echo (int) $user['id']; ?>"
                                                data-name="<?php echo s($user['name']); ?>"
                                                data-email="<?php echo s($user['email']); ?>"
                                                data-document-id="<?php echo s($user['document_id'] ?? ''); ?>"
                                                data-address="<?php echo s($user['address'] ?? ''); ?>"
                                                data-department="<?php echo s($user['department'] ?? ''); ?>"
                                                data-sex="<?php echo s($user['sex'] ?? ''); ?>"
                                                data-group-id="<?php echo $user['group_id'] !== null ? (int) $user['group_id'] : ''; ?>"
                                                data-status="<?php echo s($user['status'] ?? 'active'); ?>"
                                                data-created-at="<?php echo s($user['created_at'] ?? ''); ?>"
                                                class="<?php echo ui_button_classes('secondary', 'sm', true); ?>"
                                                title="Editar"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path></svg>
                                            </button>
                                        <?php endif; ?>
                                        <?php if ($canDeleteUsers): ?>
                                            <?php if ($isProtectedPrimaryAdmin || $isCurrentUser): ?>
                                                <button type="button" disabled class="p-2 bg-neutral rounded-xs text-secondary/40 border border-secondary/10 cursor-not-allowed" title="<?php echo $isCurrentUser ? 'No puedes eliminar tu propio usuario' : 'El administrador principal no se puede eliminar'; ?>" aria-label="Eliminación no disponible">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                                </button>
                                            <?php else: ?>
                                                <button type="button" data-user-action="delete" data-id="<?php echo (int) $user['id']; ?>" data-name="<?php echo s($user['name']); ?>" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Transferir y eliminar">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                                </button>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
    <?php
    $coreListRowsHtml = trim((string) ob_get_clean());
    $coreListDefinition = new ListDefinition(
        'usuarios',
        'Usuarios',
        [
            new ListColumn('colaborador', 'Colaborador', static fn(array $row): string => '', sortValues: ['asc' => 'name_asc']),
            new ListColumn('rol', 'Rol / Grupo', static fn(array $row): string => ''),
            new ListColumn('estado', 'Estado', static fn(array $row): string => '', sortValues: ['asc' => 'status_asc']),
            new ListColumn('registro', 'Registro', static fn(array $row): string => '', sortValues: ['desc' => 'created_desc']),
            new ListColumn('acciones', 'Acciones', static fn(array $row): string => '', align: 'right'),
        ],
        search: ListSearch::server(
            'search',
            'Buscar nombre, email, departamento o grupo...',
            ['users.name', 'users.email', 'users.department', 'groups.name']
        ),
        sort: new ListSort([
            'created_desc' => 'Recientes',
            'name_asc' => 'Nombre A-Z',
            'status_asc' => 'Estado',
        ], 'created_desc'),
        pagination: ListPagination::paged([10, 25, 50, 100], 25),
        navigation: new ListNavigation(
            'router.php?view=' . rawurlencode($usuarios_action_view),
            'admin.php?view=' . rawurlencode($usuarios_action_view),
            $usuarios_hx_target
        ),
        surface: new ListSurface('usuarios', 'users_grid_view_v2', contractVersion: 'v2')
    );
    $coreListState = new ListState(
        search: $usersSearch,
        sort: $usersSort,
        page: $usersPage,
        perPage: $usersPerPage
    );
    $coreListResult = new ListResult(
        $users,
        $usersTotal,
        $usersSearch !== ''
            ? 'No se encontraron usuarios que coincidan con la búsqueda.'
            : 'Sin datos en el sistema.'
    );
    $coreListFilterControlsHtml = '';
    $coreListModeNavHtml = '';
    $coreListFeedbackHtml = '';
    if ($usersListError !== null) {
        ob_start();
        ?>
        <div data-users-list-error="1" role="alert" class="rounded-md border border-red-500/20 bg-red-500/10 px-4 py-3">
            <p class="label-mono text-[10px] text-red-700"><?php echo s($usersListError); ?></p>
        </div>
        <?php
        $coreListFeedbackHtml = trim((string) ob_get_clean());
    }
    $coreListSurfaceClass = 'space-y-2';
    // CRMUI-040: sin min-w fijo; 5 columnas flexibles caben en 1280px sin scroll forzado.
    $coreListTableClass = 'w-full text-left border-collapse';
    $coreListTableBodyAttributes = ['id' => 'users-grid-body'];
    include __DIR__ . '/partials/core_list_complete.php';
    ?>

    <div
        id="user-modal"
        data-core-pines-modal-root="1"
        data-core-pines-modal-variant="settings"
        data-core-pines-modal-size="wide"
        hidden
        aria-hidden="true"
        class="core-pines-modal core-pines-modal--settings core-pines-modal--wide"
    >
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="user-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                <header class="core-pines-modal__header">
                    <div>
                        <p class="core-pines-modal__eyebrow">Configuración · Usuarios</p>
                        <h3 id="user-modal-title" class="core-pines-modal__title">Usuario</h3>
                        <p class="core-pines-modal__description">Gestiona identidad, grupo, estado y datos de acceso del usuario.</p>
                    </div>
                    <button type="button" id="user-modal-close" data-core-pines-modal-close="1" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg" aria-label="Cerrar usuario">×</button>
                </header>

                <form id="user-modal-form" hx-post="router.php?view=<?php echo urlencode($usuarios_action_view); ?>&action=create" hx-target="<?php echo s($usuarios_hx_target); ?>" hx-swap="innerHTML" hx-on::after-request="window.CorePines.closeModal('user-modal')" class="core-pines-modal__form">
                    <input type="hidden" name="id" id="user-id">

                    <div class="core-pines-modal__body grid-cols-1 md:grid-cols-2">
                    <div class="core-pines-modal__field md:col-span-2">
                        <label for="user-name">Nombre</label>
                        <input id="user-name" type="text" name="name" required class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                    </div>

                    <div class="core-pines-modal__field md:col-span-2">
                        <label for="user-email">Correo electrónico</label>
                        <input id="user-email" type="email" name="email" data-core-mask="email_sanitize" required class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                    </div>

                    <div class="core-pines-modal__field">
                        <label for="user-document-id">DNI/NIE</label>
                        <input id="user-document-id" type="text" name="document_id" data-core-mask="dni_nie" maxlength="9" class="core-pines-modal__input uppercase <?php echo ui_field_classes('text'); ?>">
                        <p id="user-document-id-help" class="label-mono text-[9px] text-secondary mt-2">Opcional. Si se informa, debe ser válido.</p>
                    </div>

                    <div class="core-pines-modal__field md:col-span-2 relative">
                        <label for="user-address">Dirección</label>
                        <input id="user-address" type="text" name="address" autocomplete="off" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                        <div id="user-address-suggestions" class="hidden absolute left-0 right-0 z-10 mt-1 bg-surface border border-secondary/20 rounded-md shadow-lg max-h-48 overflow-y-auto"></div>
                    </div>

                    <div class="core-pines-modal__field">
                        <label for="user-department">Departamento</label>
                        <input id="user-department" type="text" name="department" maxlength="120" autocomplete="organization-title" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>" placeholder="Ej. Operaciones">
                    </div>

                    <div class="core-pines-modal__field">
                        <label for="user-sex">Sexo</label>
                        <select id="user-sex" name="sex" data-core-select data-core-select-search="false" data-core-select-placeholder="No especificado" class="core-pines-modal__input <?php echo ui_field_classes('select'); ?>">
                            <option value="">No especificado</option>
                            <option value="female">Mujer</option>
                            <option value="male">Hombre</option>
                            <option value="other">Otro</option>
                            <option value="unspecified">Prefiero no indicarlo</option>
                        </select>
                    </div>

                    <div class="core-pines-modal__field">
                        <label for="user-group-id">Grupo</label>
                        <select id="user-group-id" name="group_id" data-core-select data-core-select-placeholder="Grupo obligatorio" required class="core-pines-modal__input <?php echo ui_field_classes('select'); ?>">
                            <?php foreach ($groups as $group): ?>
                                <option value="<?php echo (int) $group['id']; ?>"<?php echo (string) ((int) $group['id']) === $defaultUserGroupId ? ' selected' : ''; ?>><?php echo s($group['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="label-mono text-[9px] text-secondary mt-2">Obligatorio. Se propone <strong>Usuarios</strong> como perfil inicial.</p>
                    </div>

                    <div class="core-pines-modal__field">
                        <label for="user-status">Estado</label>
                        <select id="user-status" name="status" data-core-select data-core-select-placeholder="Estado" class="core-pines-modal__input <?php echo ui_field_classes('select'); ?>">
                            <option value="active">Activo</option>
                            <option value="inactive">Inactivo</option>
                        </select>
                    </div>

                    <div class="core-pines-modal__field md:col-span-2">
                        <label for="user-password">Contraseña</label>
                        <input id="user-password" type="password" name="password" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                        <p id="user-password-help" class="label-mono text-[9px] text-secondary mt-2">Obligatoria para crear. En edición, deja vacío para mantener la actual.</p>
                    </div>

                    <div class="core-pines-modal__field md:col-span-2" id="user-created-at-wrap">
                        <label for="user-created-at">Fecha de registro</label>
                        <input id="user-created-at" type="text" readonly class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                    </div>
                    </div>

                    <footer class="core-pines-modal__footer">
                        <button type="button" id="user-modal-cancel" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                        <?php if ($canCreateUsers || $canEditUsers): ?>
                            <button type="submit" id="user-submit-button" class="core-pines-modal__primary-action <?php echo ui_button_classes('primary', 'md'); ?>">Guardar</button>
                        <?php endif; ?>
                    </footer>
                </form>
            </section>
        </div>
    </div>

    <div
        id="user-invite-modal"
        data-core-pines-modal-root="1"
        data-core-pines-modal-variant="settings"
        hidden
        aria-hidden="true"
        class="core-pines-modal core-pines-modal--settings"
    >
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="user-invite-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                <header class="core-pines-modal__header">
                    <div>
                        <p class="core-pines-modal__eyebrow">Configuración · Usuarios</p>
                        <h3 id="user-invite-modal-title" class="core-pines-modal__title">Invitar usuario</h3>
                        <p class="core-pines-modal__description">Envía una invitación y asigna el grupo de acceso inicial.</p>
                    </div>
                    <button type="button" id="user-invite-close" data-core-pines-modal-close="1" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg" aria-label="Cerrar invitación">×</button>
                </header>

                <form id="user-invite-modal-form" hx-post="router.php?view=<?php echo urlencode($usuarios_action_view); ?>&action=invite" hx-target="<?php echo s($usuarios_hx_target); ?>" hx-swap="innerHTML" hx-on::after-request="window.CorePines.closeModal('user-invite-modal')" class="core-pines-modal__form">
                    <div class="core-pines-modal__body">
                        <div class="core-pines-modal__field">
                            <label for="user-invite-email">Correo electrónico</label>
                            <input id="user-invite-email" type="email" name="invite_email" data-core-mask="email_sanitize" required class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                        </div>
                        <div class="core-pines-modal__field">
                            <label for="user-invite-group-id">Grupo (obligatorio)</label>
                            <select id="user-invite-group-id" name="invite_group_id" data-core-select data-core-select-placeholder="Grupo obligatorio" required class="core-pines-modal__input <?php echo ui_field_classes('select'); ?>">
                                <option value="">Selecciona grupo</option>
                                <?php foreach ($groups as $group): ?>
                                    <option value="<?php echo (int) $group['id']; ?>"><?php echo s($group['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <footer class="core-pines-modal__footer">
                        <button type="button" id="user-invite-cancel" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                        <?php if ($canCreateUsers): ?>
                            <button type="submit" class="core-pines-modal__primary-action <?php echo ui_button_classes('primary', 'md'); ?>">Enviar invitación</button>
                        <?php endif; ?>
                    </footer>
                </form>
            </section>
        </div>
    </div>

    <div
        id="user-profile-modal"
        data-core-pines-modal-root="1"
        data-core-pines-modal-variant="settings"
        data-core-pines-modal-size="wide"
        hidden
        aria-hidden="true"
        class="core-pines-modal core-pines-modal--settings core-pines-modal--wide"
    >
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
            <section role="dialog" aria-modal="true" aria-labelledby="user-profile-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                <header class="core-pines-modal__header">
                    <div>
                        <p class="core-pines-modal__eyebrow">Configuración · Usuarios</p>
                        <h3 id="user-profile-modal-title" class="core-pines-modal__title">Perfil de usuario</h3>
                        <p class="core-pines-modal__description">Consulta actividad, grupos y métricas del usuario seleccionado.</p>
                    </div>
                    <button type="button" id="user-profile-close" data-core-pines-modal-close="1" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg" aria-label="Cerrar perfil de usuario">×</button>
                </header>
                <div id="user-profile-content" class="core-pines-modal__body overflow-y-auto">
                    <p class="label-mono text-[10px] text-secondary">Selecciona un usuario para ver su perfil.</p>
                </div>
            </section>
        </div>
    </div>

    <template id="user-profile-template">
        <div class="space-y-6">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="md:col-span-2 rounded-lg border border-secondary/15 bg-neutral/20 p-4">
                    <p class="label-mono text-[10px] text-secondary">Usuario</p>
                    <h4 data-user-profile-text="name" class="text-2xl font-display font-bold text-primary uppercase"></h4>
                    <p data-user-profile-text="email" class="text-sm text-secondary mt-1"></p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <span data-user-profile-text="group" class="px-2 py-1 rounded label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>"></span>
                        <span class="px-2 py-1 rounded label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>">Dpto: <span data-user-profile-text="department"></span></span>
                        <span class="px-2 py-1 rounded label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>">Sexo: <span data-user-profile-text="sex"></span></span>
                        <span data-user-profile-admin class="hidden gap-1 <?php echo ui_badge_classes('warning', 'soft', 'sm', true); ?>">Administrativo</span>
                        <span data-user-profile-text="status" class="px-2 py-1 rounded label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>"></span>
                        <span class="px-2 py-1 rounded label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>">Registro: <span data-user-profile-text="created"></span></span>
                    </div>
                </div>
                <div class="rounded-lg border border-secondary/15 bg-neutral/20 p-4">
                    <p class="label-mono text-[10px] text-secondary">Score actividad</p>
                    <p data-user-profile-text="score" class="mt-2 text-3xl font-display font-bold text-primary"></p>
                    <p class="label-mono text-[9px] text-secondary mt-1">Eventos acumulados en CRM</p>
                </div>
            </div>
            <div class="rounded-lg border border-secondary/15 bg-neutral/20 p-4">
                <div class="flex items-center justify-between mb-3">
                    <p class="font-bold text-primary uppercase">Actividad diaria (Cal-Heatmap)</p>
                    <p class="label-mono text-[9px] text-secondary">Últimos 6 meses</p>
                </div>
                <div id="user-activity-heatmap" class="overflow-x-auto"></div>
            </div>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                <div class="rounded-md border border-secondary/10 p-3"><p class="label-mono text-[9px] text-secondary">Tareas</p><p data-user-profile-text="tasks" class="text-xl font-bold text-primary"></p></div>
                <div class="rounded-md border border-secondary/10 p-3"><p class="label-mono text-[9px] text-secondary">Notas</p><p data-user-profile-text="notes" class="text-xl font-bold text-primary"></p></div>
                <div class="rounded-md border border-secondary/10 p-3"><p class="label-mono text-[9px] text-secondary">Calendario</p><p data-user-profile-text="calendar" class="text-xl font-bold text-primary"></p></div>
                <div class="rounded-md border border-secondary/10 p-3"><p class="label-mono text-[9px] text-secondary">Tickets (creados/respuestas)</p><p data-user-profile-text="tickets" class="text-xl font-bold text-primary"></p></div>
            </div>
            <div class="rounded-lg border border-secondary/15 bg-neutral/20 p-4">
                <p class="font-bold text-primary uppercase mb-2">Historial de interacciones</p>
                <div data-user-profile-history class="space-y-2"></div>
            </div>
            <div class="rounded-lg border border-secondary/15 bg-neutral/20 p-4">
                <p class="font-bold text-primary uppercase mb-2">Timeline reciente</p>
                <div data-user-profile-timeline class="space-y-2 max-h-64 overflow-y-auto pr-1"></div>
            </div>
        </div>
    </template>

    <?php if ($canDeleteUsers): ?>
        <div
            id="user-delete-modal"
            data-core-pines-modal-root="1"
            data-core-pines-modal-variant="settings"
            hidden
            aria-hidden="true"
            class="core-pines-modal core-pines-modal--settings"
        >
            <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
            <div class="core-pines-modal__viewport">
                <section role="dialog" aria-modal="true" aria-labelledby="user-delete-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                    <header class="core-pines-modal__header">
                        <div>
                            <p class="core-pines-modal__eyebrow">Transferencia obligatoria</p>
                            <h3 id="user-delete-modal-title" class="core-pines-modal__title">Eliminar usuario</h3>
                            <p class="core-pines-modal__description">Transfiere sus referencias antes de eliminar la cuenta.</p>
                        </div>
                        <button type="button" id="user-delete-close" data-core-pines-modal-close="1" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg" aria-label="Cerrar eliminación de usuario">×</button>
                    </header>
                    <form id="user-delete-form" hx-post="router.php?view=<?php echo urlencode($usuarios_action_view); ?>&action=delete" hx-target="<?php echo s($usuarios_hx_target); ?>" hx-swap="innerHTML" class="core-pines-modal__form">
                        <input type="hidden" name="id" id="user-delete-id" value="">
                        <div class="core-pines-modal__body space-y-5">
                            <p class="text-sm text-primary leading-6">Las acciones, asignaciones, historial, credenciales API y preferencias de <strong id="user-delete-name"></strong> se transferirán al usuario elegido antes de eliminar la cuenta.</p>
                            <label class="core-pines-modal__field">
                                <span>Transferir a usuario existente</span>
                                <select id="user-delete-transfer-id" name="transfer_to_user_id" required data-core-select data-core-select-search="true" data-core-select-placeholder="Selecciona un usuario" class="core-pines-modal__input <?php echo ui_field_classes('select'); ?>">
                                    <option value="">Selecciona un usuario</option>
                                    <?php foreach ($transferCandidates as $transferUser): ?>
                                        <option value="<?php echo (int) $transferUser['id']; ?>"><?php echo s((string) ($transferUser['name'] ?? 'Usuario')); ?> · <?php echo s((string) ($transferUser['email'] ?? '')); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                        </div>
                        <footer class="core-pines-modal__footer">
                            <button type="button" id="user-delete-cancel" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                            <button type="submit" class="core-pines-modal__primary-action <?php echo ui_button_classes('primary', 'md'); ?>">Transferir y eliminar</button>
                        </footer>
                    </form>
                </section>
            </div>
        </div>
    <?php endif; ?>
</div>

<link rel="stylesheet" href="<?php echo app_path('assets/vendor/cal-heatmap/cal-heatmap.css?v=1'); ?>">
<script defer src="<?php echo app_path('assets/vendor/cal-heatmap/d3.min.js?v=1'); ?>"></script>
<script defer src="<?php echo app_path('assets/vendor/cal-heatmap/cal-heatmap.min.js?v=1'); ?>"></script>

<script>
(function () {
    if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
        window.CoreSelect.mount(document);
    }
    const modal = document.getElementById('user-modal');
    if (!modal) return;

    if (window.CorePines && typeof window.CorePines.mountModals === 'function') {
        window.CorePines.mountModals(document);
    }

    const modalTitle = document.getElementById('user-modal-title');
    const modalForm = document.getElementById('user-modal-form');
    const submitButton = document.getElementById('user-submit-button');
    const createdAtWrap = document.getElementById('user-created-at-wrap');
    const passwordHelp = document.getElementById('user-password-help');
    const documentHelp = document.getElementById('user-document-id-help');
    const addressSuggestions = document.getElementById('user-address-suggestions');
    const inviteModal = document.getElementById('user-invite-modal');
    const profileModal = document.getElementById('user-profile-modal');
    const profileContent = document.getElementById('user-profile-content');
    const deleteModal = document.getElementById('user-delete-modal');
    const deleteId = document.getElementById('user-delete-id');
    const deleteName = document.getElementById('user-delete-name');
    const deleteTransferSelect = document.getElementById('user-delete-transfer-id');
    const administrativeGroupIds = new Set(<?php echo json_encode(array_values($administrativeGroupIds), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>);
    let currentHeatmap = null;

    const fields = {
        id: document.getElementById('user-id'),
        name: document.getElementById('user-name'),
        email: document.getElementById('user-email'),
        documentId: document.getElementById('user-document-id'),
        address: document.getElementById('user-address'),
        department: document.getElementById('user-department'),
        sex: document.getElementById('user-sex'),
        groupId: document.getElementById('user-group-id'),
        status: document.getElementById('user-status'),
        password: document.getElementById('user-password'),
        createdAt: document.getElementById('user-created-at')
    };
    const openModal = () => {
        if (window.CorePines && typeof window.CorePines.openModal === 'function') {
            window.CorePines.openModal('user-modal', { initialFocus: '#user-name' });
        }
    };

    const syncModalSelects = () => {
        if (!window.CoreSelect) return;
        if (typeof window.CoreSelect.remount === 'function') {
            window.requestAnimationFrame(() => window.CoreSelect.remount(modal));
            return;
        }
        if (typeof window.CoreSelect.mount === 'function') {
            window.requestAnimationFrame(() => window.CoreSelect.mount(modal));
        }
    };

    const applySelectValue = (select, value) => {
        if (!select) return;
        const normalized = value == null ? '' : String(value);
        const options = Array.from(select.options || []);
        const hasMatchingOption = options.some((option) => String(option.value) === normalized);
        const finalValue = hasMatchingOption ? normalized : '';

        options.forEach((option) => {
            option.selected = String(option.value) === finalValue;
        });
        select.value = finalValue;

        if (window.CoreSelect && typeof window.CoreSelect.setValue === 'function') {
            window.CoreSelect.setValue(select, select.multiple ? (finalValue ? [finalValue] : []) : finalValue);
        }

        select.dispatchEvent(new Event('change', { bubbles: true }));
    };

    const syncModalSelectState = (groupValue, statusValue, sexValue) => {
        window.requestAnimationFrame(() => {
            syncModalSelects();
            window.requestAnimationFrame(() => {
                applySelectValue(fields.groupId, groupValue);
                applySelectValue(fields.status, statusValue);
                applySelectValue(fields.sex, sexValue);
            });
        });
    };

    const normalizeDoc = (value) => (value || '').toUpperCase().replace(/[^A-Z0-9]/g, '');

    const isValidSpanishDniNie = (value) => {
        const normalizedInput = normalizeDoc(value);
        if (!normalizedInput) return true;

        let normalized = normalizedInput;
        if (/^[XYZ]\d{7}[A-Z]$/.test(normalized)) {
            const map = { X: '0', Y: '1', Z: '2' };
            normalized = map[normalized[0]] + normalized.slice(1);
        }

        if (!/^\d{8}[A-Z]$/.test(normalized)) return false;

        const letters = 'TRWAGMYFPDXBNJZSQVHLCKE';
        const number = parseInt(normalized.slice(0, 8), 10);
        const expected = letters[number % 23];
        const given = normalized.slice(-1);
        return expected === given;
    };

    const setDocumentValidationState = () => {
        const current = normalizeDoc(fields.documentId.value);
        fields.documentId.value = current;
        const valid = isValidSpanishDniNie(current);

        if (current === '') {
            fields.documentId.classList.remove('border-red-500');
            documentHelp.textContent = 'Opcional. Si se informa, debe ser válido.';
            documentHelp.classList.remove('text-red-700');
            documentHelp.classList.add('text-secondary');
            return true;
        }

        if (!valid) {
            fields.documentId.classList.add('border-red-500');
            documentHelp.textContent = 'DNI/NIE inválido.';
            documentHelp.classList.remove('text-secondary');
            documentHelp.classList.add('text-red-700');
            return false;
        }

        fields.documentId.classList.remove('border-red-500');
        documentHelp.textContent = 'Documento válido.';
        documentHelp.classList.remove('text-red-700');
        documentHelp.classList.add('text-secondary');
        return true;
    };

    const clearAddressSuggestions = () => {
        addressSuggestions.innerHTML = '';
        addressSuggestions.classList.add('hidden');
    };

    let addressSearchTimeout = null;
    let currentAddressController = null;

    const searchAddressSuggestions = async (query) => {
        if (!query || query.length < 3 || fields.address.disabled) {
            clearAddressSuggestions();
            return;
        }

        if (currentAddressController) {
            currentAddressController.abort();
        }
        currentAddressController = new AbortController();

        try {
            const url = `https://nominatim.openstreetmap.org/search?format=jsonv2&addressdetails=1&limit=5&countrycodes=es&q=${encodeURIComponent(query)}`;
            const response = await fetch(url, {
                method: 'GET',
                headers: { 'Accept': 'application/json' },
                signal: currentAddressController.signal
            });
            if (!response.ok) {
                clearAddressSuggestions();
                return;
            }

            const results = await response.json();
            addressSuggestions.innerHTML = '';
            if (!Array.isArray(results) || results.length === 0) {
                clearAddressSuggestions();
                return;
            }

            results.forEach((item) => {
                const option = document.createElement('button');
                option.type = 'button';
                option.className = 'w-full text-left px-3 py-2 text-sm hover:bg-neutral transition-colors';
                option.textContent = item.display_name || '';
                option.addEventListener('click', () => {
                    fields.address.value = item.display_name || '';
                    clearAddressSuggestions();
                });
                addressSuggestions.appendChild(option);
            });
            addressSuggestions.classList.remove('hidden');
        } catch (error) {
            if (error.name !== 'AbortError') {
                clearAddressSuggestions();
            }
        }
    };

    const setReadOnly = (readOnly) => {
        [fields.name, fields.email, fields.documentId, fields.address, fields.department, fields.sex, fields.groupId, fields.status, fields.password].forEach((el) => {
            el.disabled = readOnly;
        });
        if (submitButton) {
            submitButton.classList.toggle('hidden', readOnly);
        }
        if (readOnly) {
            clearAddressSuggestions();
        }
    };

    const resetForm = () => {
        fields.id.value = '';
        fields.name.value = '';
        fields.email.value = '';
        fields.documentId.value = '';
        fields.address.value = '';
        fields.department.value = '';
        fields.groupId.value = <?php echo json_encode($defaultUserGroupId, JSON_UNESCAPED_UNICODE); ?>;
        fields.sex.value = '';
        fields.status.value = 'active';
        fields.password.value = '';
        fields.createdAt.value = '';
        setDocumentValidationState();
        clearAddressSuggestions();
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
        modalTitle.textContent = 'Crear Usuario';
        setFormAction('router.php?view=<?php echo addslashes($usuarios_action_view); ?>&action=create');
        fields.password.required = true;
        passwordHelp.textContent = 'Obligatoria para crear.';
        createdAtWrap.classList.add('hidden');
        openModal();
        syncModalSelectState(<?php echo json_encode($defaultUserGroupId, JSON_UNESCAPED_UNICODE); ?>, 'active', '');
    };

    const renderProfileStatus = (message, isError = false) => {
        if (!profileContent) return;
        const statusNode = document.createElement('p');
        statusNode.className = `label-mono text-[10px] ${isError ? 'text-red-700' : 'text-secondary'}`;
        statusNode.textContent = String(message || '');
        profileContent.replaceChildren(statusNode);
    };

    const renderProfile = (payload) => {
        if (!profileContent || !payload || !payload.user || !payload.activity) return;
        const profileTemplate = document.getElementById('user-profile-template');
        if (!(profileTemplate instanceof HTMLTemplateElement)) {
            renderProfileStatus('No se pudo preparar el perfil del usuario.', true);
            return;
        }
        const u = payload.user;
        const a = payload.activity;
        const counters = a.counters || {};
        const history = Array.isArray(a.history) ? a.history : [];
        const timeline = Array.isArray(a.timeline) ? a.timeline : [];
        const isAdministrativeUser = administrativeGroupIds.has(Number(u.group_id || 0));
        const profileFragment = profileTemplate.content.cloneNode(true);
        const setProfileText = (root, field, value) => {
            const node = root.querySelector(`[data-user-profile-text="${field}"]`);
            if (node) node.textContent = String(value ?? '');
        };

        setProfileText(profileFragment, 'name', u.name);
        setProfileText(profileFragment, 'email', u.email);
        setProfileText(profileFragment, 'group', u.group_name || 'Sin grupo');
        setProfileText(profileFragment, 'department', u.department || 'Sin departamento');
        setProfileText(profileFragment, 'sex', u.sex_label || 'No especificado');
        setProfileText(profileFragment, 'status', String(u.status || 'active') === 'active' ? 'Activo' : 'Inactivo');
        setProfileText(profileFragment, 'created', String(u.created_at || '').slice(0, 10) || '---');
        setProfileText(profileFragment, 'score', Number(a.score || 0));
        setProfileText(profileFragment, 'tasks', Number(counters.tasks_created || 0));
        setProfileText(profileFragment, 'notes', Number(counters.notes_created || 0));
        setProfileText(profileFragment, 'calendar', Number(counters.calendar_events_created || 0));
        setProfileText(profileFragment, 'tickets', `${Number(counters.tickets_created || 0)} / ${Number(counters.ticket_replies || 0)}`);

        const administrativeBadge = profileFragment.querySelector('[data-user-profile-admin]');
        administrativeBadge?.classList.toggle('hidden', !isAdministrativeUser);

        const historyContainer = profileFragment.querySelector('[data-user-profile-history]');
        if (historyContainer) {
            if (history.length === 0) {
                const emptyHistory = document.createElement('p');
                emptyHistory.className = 'label-mono text-[10px] text-secondary';
                emptyHistory.textContent = 'Sin actividad registrada.';
                historyContainer.appendChild(emptyHistory);
            } else {
                history.forEach((item) => {
                    const historyRow = document.createElement('div');
                    historyRow.className = 'flex items-center justify-between border border-secondary/10 rounded-md px-3 py-2';
                    const historyDescription = document.createElement('span');
                    historyDescription.className = 'text-sm text-primary';
                    historyDescription.textContent = String(item.description || '');
                    const historyMeta = document.createElement('span');
                    historyMeta.className = 'label-mono text-[10px] text-secondary';
                    historyMeta.textContent = `${String(item.kind || '')}: ${Number(item.count || 0)}`;
                    historyRow.append(historyDescription, historyMeta);
                    historyContainer.appendChild(historyRow);
                });
            }
        }

        const timelineContainer = profileFragment.querySelector('[data-user-profile-timeline]');
        if (timelineContainer) {
            if (timeline.length === 0) {
                const emptyTimeline = document.createElement('p');
                emptyTimeline.className = 'label-mono text-[10px] text-secondary';
                emptyTimeline.textContent = 'Sin eventos recientes.';
                timelineContainer.appendChild(emptyTimeline);
            } else {
                timeline.forEach((item) => {
                    const timelineRow = document.createElement('div');
                    timelineRow.className = 'border border-secondary/10 rounded-md px-3 py-2';
                    const timelineTitle = document.createElement('p');
                    timelineTitle.className = 'text-sm text-primary';
                    timelineTitle.textContent = String(item.title || '');
                    const timelineMeta = document.createElement('p');
                    timelineMeta.className = 'label-mono text-[9px] text-secondary mt-1';
                    timelineMeta.textContent = `${String(item.kind || '')} · ${String(item.at || '').replace('T', ' ').slice(0, 16)}`;
                    timelineRow.append(timelineTitle, timelineMeta);
                    timelineContainer.appendChild(timelineRow);
                });
            }
        }

        profileContent.replaceChildren(profileFragment);

        const heatContainer = profileContent.querySelector('#user-activity-heatmap');
        const series = Array.isArray(a.heatmap) ? a.heatmap : [];
        if (!heatContainer || typeof window.CalHeatmap !== 'function') return;
        const source = {};
        series.forEach((it) => {
            if (!it || !it.date) return;
            const ts = Math.floor(new Date(String(it.date) + 'T00:00:00').getTime() / 1000);
            if (!Number.isFinite(ts)) return;
            source[ts] = Number(it.value || 0);
        });
        const start = new Date();
        start.setMonth(start.getMonth() - 5);
        start.setDate(1);
        currentHeatmap = new window.CalHeatmap();
        currentHeatmap.paint({
            itemSelector: heatContainer,
            date: { start, timezone: 'Europe/Madrid' },
            range: 6,
            domain: { type: 'month', gutter: 8 },
            subDomain: { type: 'day', radius: 2, width: 12, height: 12, gutter: 2 },
            scale: { color: { type: 'threshold', range: ['#1f2937', '#0ea5e9', '#22c55e', '#eab308', '#f97316'], domain: [1, 3, 6, 10] } },
            data: { source, type: 'json' },
        });
    };

    const openDeleteModal = (button) => {
        if (!deleteModal || !deleteTransferSelect || !window.CorePines || typeof window.CorePines.openModal !== 'function') return;
        const sourceId = String(button?.dataset?.id || '').trim();
        if (!sourceId) return;
        if (deleteId) deleteId.value = sourceId;
        if (deleteName) deleteName.textContent = String(button?.dataset?.name || 'este usuario');
        Array.from(deleteTransferSelect.options).forEach((option) => {
            const isSource = String(option.value || '') === sourceId;
            option.disabled = isSource;
            option.hidden = isSource;
        });
        const firstAvailable = Array.from(deleteTransferSelect.options).find((option) => !option.disabled && String(option.value || '') !== '');
        deleteTransferSelect.value = firstAvailable ? firstAvailable.value : '';
        window.CorePines.openModal('user-delete-modal', { initialFocus: '#user-delete-cancel' });
        window.requestAnimationFrame(() => {
            if (window.CoreSelect && typeof window.CoreSelect.remount === 'function') {
                window.CoreSelect.remount(deleteModal);
            } else if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
                window.CoreSelect.mount(deleteModal);
            }
        });
    };

    const openUserProfile = async (button) => {
        if (!profileModal || !profileContent || !window.CorePines || typeof window.CorePines.openModal !== 'function') return;
        currentHeatmap = null;
        renderProfileStatus('Cargando perfil...');
        window.CorePines.openModal('user-profile-modal', { initialFocus: '#user-profile-close' });
        const userId = String(button?.dataset?.id || '').trim();
        if (!userId) {
            renderProfileStatus('Usuario inválido.', true);
            return;
        }
        try {
            const response = await fetch(`actions/usuarios/profile.php?id=${encodeURIComponent(userId)}`, { credentials: 'same-origin' });
            const data = await response.json();
            if (!response.ok || !data?.ok) {
                throw new Error(String(data?.error || 'No se pudo cargar el perfil.'));
            }
            renderProfile(data);
        } catch (error) {
            renderProfileStatus(String(error?.message || 'No se pudo cargar el perfil.'), true);
        }
    };

    const openEditOrView = (button, mode) => {
        resetForm();
        const groupValue = button.dataset.groupId || '';
        const statusValue = button.dataset.status || 'active';
        fields.id.value = button.dataset.id || '';
        fields.name.value = button.dataset.name || '';
        fields.email.value = button.dataset.email || '';
        fields.documentId.value = button.dataset.documentId || '';
        fields.address.value = button.dataset.address || '';
        fields.department.value = button.dataset.department || '';
        fields.sex.value = button.dataset.sex || '';
        fields.groupId.value = groupValue;
        fields.status.value = statusValue;
        fields.createdAt.value = button.dataset.createdAt || '';
        setDocumentValidationState();

        const isView = mode === 'view';
        setReadOnly(isView);
        fields.password.required = false;
        fields.password.value = '';
        createdAtWrap.classList.remove('hidden');

        if (isView) {
            modalTitle.textContent = 'Detalle de Usuario';
            passwordHelp.textContent = 'Modo visualización.';
            setFormAction('router.php?view=<?php echo addslashes($usuarios_action_view); ?>&action=update');
        } else {
            modalTitle.textContent = 'Editar Usuario';
            passwordHelp.textContent = 'Opcional en edición: deja vacío para mantener la actual.';
            setFormAction('router.php?view=<?php echo addslashes($usuarios_action_view); ?>&action=update');
        }

        openModal();
        syncModalSelectState(groupValue, statusValue, button.dataset.sex || '');
    };

    document.getElementById('user-new-button')?.addEventListener('click', openCreate);

    document.querySelectorAll('[data-user-action="edit"]').forEach((button) => {
        button.addEventListener('click', () => openEditOrView(button, 'edit'));
    });

    document.querySelectorAll('[data-user-action="view"]').forEach((button) => {
        button.addEventListener('click', () => openUserProfile(button));
    });

    document.querySelectorAll('[data-user-action="delete"]').forEach((button) => {
        button.addEventListener('click', () => openDeleteModal(button));
    });

    const focusedUserId = <?php echo $focusUserId; ?>;
    if (focusedUserId > 0) {
        openUserProfile({ dataset: { id: String(focusedUserId) } });
    }

    fields.documentId.addEventListener('input', setDocumentValidationState);

    fields.address.addEventListener('input', () => {
        if (addressSearchTimeout) {
            clearTimeout(addressSearchTimeout);
        }
        addressSearchTimeout = setTimeout(() => {
            searchAddressSuggestions(fields.address.value.trim());
        }, 300);
    });

    document.addEventListener('click', (event) => {
        if (!addressSuggestions.contains(event.target) && event.target !== fields.address) {
            clearAddressSuggestions();
        }
    });

    modalForm.addEventListener('submit', (event) => {
        if (!setDocumentValidationState()) {
            event.preventDefault();
        }
    });

    const openInviteModal = () => {
        if (!inviteModal || !window.CorePines || typeof window.CorePines.openModal !== 'function') return;
        window.CorePines.openModal('user-invite-modal', { initialFocus: '#user-invite-email' });
        if (window.CoreSelect && typeof window.CoreSelect.remount === 'function') {
            window.requestAnimationFrame(() => window.CoreSelect.remount(inviteModal));
        }
    };
    document.getElementById('user-invite-button')?.addEventListener('click', openInviteModal);
})();
</script>
