<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// views/configuracion_seguridad.php
require_once __DIR__ . '/partials/config_ui.php';
require_once __DIR__ . '/../src/Security/SecurityPolicy.php';

use App\Security\SecurityPolicy;
use App\UI\List\ListColumn;
use App\UI\List\ListDefinition;
use App\UI\List\ListNavigation;
use App\UI\List\ListPagination;
use App\UI\List\ListResult;
use App\UI\List\ListSearch;
use App\UI\List\ListSort;
use App\UI\List\ListState;
use App\UI\List\ListSurface;

$userName = (string) ($current_user['name'] ?? 'Usuario');
$userEmail = (string) ($current_user['email'] ?? '');
$groupId = isset($current_user['group_id']) ? (int) ($current_user['group_id']) : 0;
$currentSessionId = session_id();
$groupName = strtolower(trim((string) ($current_user['group_name'] ?? '')));
$isAdminGroup = in_array($groupName, ['administrador', 'admin', 'administrator'], true);
$advancedSecurityPolicy = SecurityPolicy::load($pdo);
$activeSessions = [];
$moduleMigrationSummary = [
    'installed' => 0,
    'pending' => 0,
    'failed' => 0,
];

if ($isAdminGroup) {
    \App\Auth\SessionTracker::expireStale($pdo);
    try {
        $stmt = $pdo->prepare("
            SELECT
                s.session_id,
                s.user_id,
                s.ip,
                s.user_agent,
                s.started_at,
                s.last_seen_at,
                u.name AS user_name,
                u.email AS user_email
            FROM active_sessions s
            LEFT JOIN users u ON u.id = s.user_id
            WHERE s.expired_at IS NULL
            ORDER BY s.last_seen_at DESC, s.started_at DESC
            LIMIT 200
        ");
        $stmt->execute();
        $activeSessions = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        $activeSessions = [];
    }

    try {
        $gmSecurity = new \App\Modulos\GestorModulos($pdo, dirname(__DIR__));
        $mods = $gmSecurity->obtenerModulos();
        foreach ($mods as $mod) {
            if (!is_array($mod)) {
                continue;
            }
            $isCore = (bool) ($mod['is_core'] ?? false);
            $isInstalled = (bool) ($mod['installed'] ?? false);
            if ($isCore || !$isInstalled) {
                continue;
            }
            $moduleMigrationSummary['installed']++;
            $m = is_array($mod['migration_status'] ?? null) ? $mod['migration_status'] : [];
            $moduleMigrationSummary['pending'] += max(0, (int) ($m['pending'] ?? 0));
            $moduleMigrationSummary['failed'] += max(0, (int) ($m['failed'] ?? 0));
        }
    } catch (Throwable $e) {
    }
}

$activeSessionsTotal = count($activeSessions);
$migrationHealthLabel = ((int) $moduleMigrationSummary['failed'] > 0)
    ? 'Errores'
    : (((int) $moduleMigrationSummary['pending'] > 0) ? 'Pendiente' : 'OK');
$defaultSecurityTab = $isAdminGroup ? 'access' : 'sessions';

$moduleHeroTitle = 'SEGURIDAD';
$moduleHeroDescription = 'Protege el acceso, revisa sesiones y administra permisos del tenant desde Configuración.';
$moduleHeroActionsHtml = '';
$moduleHeroKey = 'default';
$moduleHeroOnCanvas = true;
include __DIR__ . '/partials/module_hero.php';
?>

<div class="mt-4 space-y-6" data-ds-component="security-shell" data-ds-surface="settings">
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
        <?php echo crm_config_ui_stat_card('Usuario', $userName !== '' ? $userName : 'Usuario', $userEmail !== '' ? $userEmail : 'Sin email definido.'); ?>
        <?php echo crm_config_ui_stat_card('Grupo', 'ID ' . (string) $groupId, 'Permisos aplicados según el grupo actual.'); ?>
        <?php echo crm_config_ui_stat_card('Sesiones', (string) $activeSessionsTotal, $isAdminGroup ? 'Visibles para cierre remoto.' : 'Vista limitada al propio contexto.', $isAdminGroup ? 'text-primary' : 'text-secondary'); ?>
        <article data-ds-component="badge" data-ds-accent="<?php echo $migrationHealthLabel === 'OK' ? 'success' : 'warning'; ?>" data-ds-accent-role="value" class="rounded-[1.5rem] border border-secondary/10 bg-surface/85 px-5 py-4 shadow-[0_18px_40px_-32px_rgba(15,23,42,0.32)]">
            <p class="label-mono text-[10px] text-secondary uppercase mb-2">Migraciones</p>
            <p class="text-3xl font-display font-bold tracking-tight"><?php echo s($migrationHealthLabel); ?></p>
            <p class="text-xs text-secondary mt-2">Core + módulos instalados en fallback manual.</p>
        </article>
    </div>

    <?php
    /*
     * PESTANAS DE SEGURIDAD: piel de la primitiva, geometria de `core-pines-tabs`.
     *
     * `core-pines-tabs` pintaba el seleccionado por su cuenta -acento solido y
     * texto blanco- en paralelo a `.ui-selectable`: era un segundo origen, y
     * cambiar la primitiva no cambiaba esta barra. Ahora el disparador declara
     * `ui_selectable_classes('segment')` y `assets/css/core-pines.css` deja de
     * pintarlo -su piel quedo acotada con `:not(.ui-selectable)` para el marcado
     * de `modules/` que aun no ha migrado-.
     *
     * La variante `buttons` no trae linea base, asi que la PISTA la pinta este
     * contenedor, como en `views/notas.php`. El estado sigue siendo
     * `aria-selected`, que es lo que ya escribia `assets/js/core-pines.js`.
     */
    ?>
    <div data-core-pines-tabs="1" data-core-pines-tabs-variant="buttons" class="core-pines-tabs" aria-label="Secciones de seguridad">
        <nav class="core-pines-tabs__list ui-selectable-track w-fit max-w-full items-center gap-1 overflow-x-auto rounded-full p-1" role="tablist" aria-label="Seguridad del tenant">
            <?php if ($isAdminGroup): ?>
                <button id="security-tab-policies" type="button" role="tab" aria-controls="security-panel-policies" aria-selected="<?php echo $defaultSecurityTab === 'policies' ? 'true' : 'false'; ?>" tabindex="<?php echo $defaultSecurityTab === 'policies' ? '0' : '-1'; ?>" data-core-pines-tab-trigger="1" class="core-pines-tabs__trigger <?php echo ui_selectable_classes('segment'); ?>">Políticas de seguridad</button>
            <?php endif; ?>
            <button id="security-tab-sessions" type="button" role="tab" aria-controls="security-panel-sessions" aria-selected="<?php echo $defaultSecurityTab === 'sessions' ? 'true' : 'false'; ?>" tabindex="<?php echo $defaultSecurityTab === 'sessions' ? '0' : '-1'; ?>" data-core-pines-tab-trigger="1" class="core-pines-tabs__trigger <?php echo ui_selectable_classes('segment'); ?>">Sesiones activas</button>
            <button id="security-tab-access" type="button" role="tab" aria-controls="security-panel-access" aria-selected="<?php echo $defaultSecurityTab === 'access' ? 'true' : 'false'; ?>" tabindex="<?php echo $defaultSecurityTab === 'access' ? '0' : '-1'; ?>" data-core-pines-tab-trigger="1" class="core-pines-tabs__trigger <?php echo ui_selectable_classes('segment'); ?>">Acceso y módulos</button>
        </nav>

        <?php if ($isAdminGroup): ?>
        <section id="security-panel-policies" role="tabpanel" aria-labelledby="security-tab-policies" data-core-pines-tabs-panel="1" <?php echo $defaultSecurityTab === 'policies' ? '' : 'hidden'; ?> class="mt-4 rounded-[1.75rem] border border-secondary/10 bg-surface p-6 shadow-[0_18px_60px_-40px_rgba(15,23,42,0.35)] space-y-6">
            <section data-security-advanced-policy="1" class="border border-secondary/10 rounded-[1.5rem] p-5 bg-surface/70 space-y-4">
                <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-3">
                    <div>
                        <div class="flex items-center gap-2">
                            <h3 class="font-display font-bold text-primary uppercase tracking-tight">Política avanzada de seguridad</h3>
                            <?php echo crm_config_ui_tooltip('Se aplica solo a las cuentas internas del CRM. El portal de clientes conserva su autenticación independiente.'); ?>
                        </div>
                        <p class="mt-1 text-xs text-secondary">Está desactivada por defecto. El interruptor maestro conserva la configuración de detalle sin hacerla operativa.</p>
                    </div>
                    <span data-ds-component="badge" data-ds-accent="<?php echo ((int) ($advancedSecurityPolicy['security_advanced_enabled'] ?? 0) === 1) ? 'success' : 'neutral'; ?>" data-ds-accent-role="badge" class="inline-flex items-center rounded-full border px-2.5 py-1 text-xs font-semibold">
                        <?php echo ((int) ($advancedSecurityPolicy['security_advanced_enabled'] ?? 0) === 1) ? 'Activa' : 'Desactivada'; ?>
                    </span>
                </div>

                <form method="post" hx-post="router.php?view=configuracion_seguridad&amp;action=save_policy" hx-target="#config-seccion" hx-swap="innerHTML" class="space-y-5">
                    <input type="hidden" name="_csrf" value="<?php echo s(app_csrf_token()); ?>">
                    <fieldset class="space-y-4">
                        <legend class="sr-only">Controles de política avanzada</legend>
                        <label class="flex items-start gap-3 rounded-md border border-secondary/10 bg-surface/70 p-3 cursor-pointer">
                            <input type="checkbox" name="security_advanced_enabled" value="1" class="mt-0.5 <?php echo ui_field_classes('choice'); ?>" <?php echo ((int) ($advancedSecurityPolicy['security_advanced_enabled'] ?? 0) === 1) ? 'checked' : ''; ?>>
                            <span>
                                <span class="block text-sm font-medium text-primary">Activar política avanzada</span>
                                <span class="mt-1 block text-xs text-secondary">Cuando está apagada, ni el cierre por inactividad ni la obligatoriedad 2FA se aplican.</span>
                            </span>
                        </label>
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                            <div class="rounded-md border border-secondary/10 bg-surface/70 p-4 space-y-3">
                                <label class="flex items-start gap-3 cursor-pointer">
                                    <input type="checkbox" name="security_idle_timeout_enabled" value="1" class="mt-0.5 <?php echo ui_field_classes('choice'); ?>" <?php echo ((int) ($advancedSecurityPolicy['security_idle_timeout_enabled'] ?? 0) === 1) ? 'checked' : ''; ?>>
                                    <span>
                                        <span class="block text-sm font-medium text-primary">Cerrar por inactividad</span>
                                        <span class="mt-1 block text-xs text-secondary">El servidor valida el vencimiento. La actividad normal de fondo no renueva la sesión.</span>
                                    </span>
                                </label>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div>
                                        <label for="security-idle-timeout" class="label-mono text-[10px] text-secondary block mb-1">Inactividad (minutos)</label>
                                        <input id="security-idle-timeout" type="number" name="security_idle_timeout_minutes" min="1" max="1440" required value="<?php echo (int) ($advancedSecurityPolicy['security_idle_timeout_minutes'] ?? 30); ?>" class="<?php echo ui_field_classes('text'); ?>">
                                    </div>
                                    <div>
                                        <label for="security-idle-warning" class="label-mono text-[10px] text-secondary block mb-1">Aviso (segundos)</label>
                                        <input id="security-idle-warning" type="number" name="security_idle_warning_seconds" min="15" max="300" required value="<?php echo (int) ($advancedSecurityPolicy['security_idle_warning_seconds'] ?? 60); ?>" class="<?php echo ui_field_classes('text'); ?>" aria-describedby="security-idle-warning-help">
                                    </div>
                                </div>
                                <p id="security-idle-warning-help" class="label-mono text-[9px] text-secondary">El aviso debe estar entre 15 y 300 segundos y ser menor que el tiempo total.</p>
                            </div>
                            <div class="rounded-md border border-secondary/10 bg-surface/70 p-4">
                                <label class="flex items-start gap-3 cursor-pointer">
                                    <input type="checkbox" name="security_force_staff_twofa" value="1" class="mt-0.5 <?php echo ui_field_classes('choice'); ?>" <?php echo ((int) ($advancedSecurityPolicy['security_force_staff_twofa'] ?? 0) === 1) ? 'checked' : ''; ?>>
                                    <span>
                                        <span class="block text-sm font-medium text-primary">Exigir 2FA al personal</span>
                                        <span class="mt-1 block text-xs text-secondary">Las cuentas staff sin un TOTP confirmado deberán completar el alta antes de abrir el CRM. Las cuentas ya inscritas mantienen su desafío actual de inicio de sesión.</span>
                                    </span>
                                </label>
                            </div>
                        </div>
                    </fieldset>
                    <div class="flex justify-end">
                        <button type="submit" data-ds-accent="primary" data-ds-accent-role="badge" class="inline-flex items-center rounded-md border px-4 py-2 font-display font-bold text-sm uppercase tracking-tight">Guardar política</button>
                    </div>
                </form>
            </section>

            <section data-security-migrations="1" class="border border-secondary/10 rounded-[1.5rem] p-5 bg-surface/70">
                <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
                    <div>
                        <div class="flex items-center gap-2">
                            <p class="label-mono text-[10px] text-secondary mb-1">Estado migraciones de módulos externos</p>
                            <?php echo crm_config_ui_tooltip('Resumen rápido del estado de migraciones no core para detectar módulos instalados con deuda técnica o fallos de despliegue.'); ?>
                        </div>
                        <p class="text-xs text-secondary">Instalados: <?php echo (int) $moduleMigrationSummary['installed']; ?> | Pendientes: <?php echo (int) $moduleMigrationSummary['pending']; ?> | Fallidas: <?php echo (int) $moduleMigrationSummary['failed']; ?></p>
                    </div>
                    <span data-ds-component="badge" data-ds-accent="<?php echo (int) $moduleMigrationSummary['failed'] > 0 ? 'danger' : ((int) $moduleMigrationSummary['pending'] > 0 ? 'warning' : 'success'); ?>" data-ds-accent-role="badge" class="inline-flex items-center rounded-full border px-2.5 py-1 text-xs font-semibold">
                        <?php echo (int) $moduleMigrationSummary['failed'] > 0 ? 'Revisar módulos: hay migraciones fallidas' : ((int) $moduleMigrationSummary['pending'] > 0 ? 'Hay migraciones pendientes' : 'Sin pendientes ni fallos'); ?>
                    </span>
                </div>
            </section>

            <section data-security-migrations-core="1" class="border border-secondary/10 rounded-[1.5rem] p-5 bg-surface/70">
                <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
                    <div>
                        <div class="flex items-center gap-2">
                            <p class="label-mono text-[10px] text-secondary mb-1">Migraciones core</p>
                            <?php echo crm_config_ui_tooltip('Úsalo solo como fallback en despliegues self-hosted donde el pipeline no dejó ejecutadas las migraciones del core o de módulos instalados.'); ?>
                        </div>
                        <p class="text-xs text-secondary">Aplica core + módulos instalados desde la misma consola.</p>
                    </div>
                    <form method="post" hx-post="router.php?view=configuracion_seguridad&action=run_migrations" hx-target="#config-seccion" hx-swap="innerHTML">
                        <button type="submit" data-ds-accent="primary" data-ds-accent-role="text" class="px-3 py-2 rounded border border-secondary/20 label-mono text-[10px]">Ejecutar migraciones core</button>
                    </form>
                </div>
            </section>

            <section data-security-runtime-cache="1" class="border border-secondary/10 rounded-[1.5rem] p-5 bg-surface/70">
                <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                    <div>
                        <div class="flex items-center gap-2">
                            <p class="label-mono text-[10px] text-secondary mb-1">Mantenimiento de caché</p>
                            <?php echo crm_config_ui_tooltip('Limpia la caché regenerable del tenant y reinicia OPCache/APCu cuando el servidor los tenga disponibles. No borra base de datos, archivos, medios, logs ni la sesión web actual. Las sesiones bearer de API y portal almacenadas en caché deberán iniciar sesión de nuevo.'); ?>
                        </div>
                        <p class="text-xs text-secondary">Úsalo después de una actualización local o cuando un cambio de código siga mostrando una versión anterior.</p>
                    </div>
                    <button type="button" data-security-runtime-cache-open="1" data-ds-accent="warning" data-ds-accent-role="text" class="px-3 py-2 rounded border border-secondary/20 label-mono text-[10px]">Limpiar la caché del sistema</button>
                </div>
            </section>
        </section>
        <?php endif; ?>

        <section id="security-panel-sessions" role="tabpanel" aria-labelledby="security-tab-sessions" data-core-pines-tabs-panel="1" <?php echo $defaultSecurityTab === 'sessions' ? '' : 'hidden'; ?> class="mt-4 rounded-[1.75rem] border border-secondary/10 bg-surface p-6 shadow-[0_18px_60px_-40px_rgba(15,23,42,0.35)] space-y-4">
            <div class="flex items-center gap-2">
                <p class="label-mono text-[10px] text-secondary">Actividad de sesiones</p>
                <?php echo crm_config_ui_tooltip('Permite revisar presencia simultánea y, si eres administrador, cerrar sesiones remotas sin abandonar Configuración.'); ?>
                <?php if ($isAdminGroup): ?>
                    <?php echo crm_config_ui_tooltip('Las acciones sobre sesiones ajenas solo están disponibles para administradores.'); ?>
                <?php endif; ?>
            </div>

            <?php if (isset($security_action_result) && is_array($security_action_result)): ?>
                <div data-action-feedback="1" data-feedback-type="<?php echo ($security_action_result['ok'] ?? false) === true ? 'success' : 'error'; ?>" data-feedback-message="<?php echo s((string) ($security_action_result['message'] ?? $security_action_result['error'] ?? 'No se pudo completar la operación.')); ?>" data-ds-component="badge" data-ds-accent="<?php echo ($security_action_result['ok'] ?? false) === true ? 'success' : 'danger'; ?>" data-ds-accent-role="indicator" class="rounded-md border px-3 py-2 text-xs">
                    <?php echo s((string) ($security_action_result['message'] ?? $security_action_result['error'] ?? 'No se pudo completar la operación.')); ?>
                </div>
            <?php endif; ?>

            <?php if (!$isAdminGroup): ?>
                <p class="text-xs text-secondary">No tienes permisos de administrador para ver o cerrar sesiones activas.</p>
            <?php else: ?>
                <?php ob_start(); ?>
                    <?php foreach ($activeSessions as $row): ?>
                        <?php
                        $rowSessionId = (string) ($row['session_id'] ?? '');
                        $isCurrentSession = $currentSessionId !== '' && hash_equals($currentSessionId, $rowSessionId);
                        $displayName = trim((string) ($row['user_name'] ?? ''));
                        if ($displayName === '') {
                            $displayName = 'Usuario #' . (int) ($row['user_id'] ?? 0);
                        }
                        $displayEmail = trim((string) ($row['user_email'] ?? ''));
                        ?>
                        <tr data-core-list-row="<?php echo s($rowSessionId); ?>">
                            <td data-core-list-column="usuario" class="px-4 py-3">
                                <p class="text-primary font-medium">
                                    <?php echo s($displayName); ?>
                                    <?php if ($isCurrentSession): ?><span data-ds-accent="success" data-ds-accent-role="text" class="label-mono text-[9px] ml-1">(actual)</span><?php endif; ?>
                                </p>
                                <?php if ($displayEmail !== ''): ?><p class="text-secondary text-[11px]"><?php echo s($displayEmail); ?></p><?php endif; ?>
                            </td>
                            <td data-core-list-column="ip" class="px-4 py-3 text-secondary"><?php echo s((string) ($row['ip'] ?? '')); ?></td>
                            <td data-core-list-column="agente" class="px-4 py-3 text-secondary max-w-[260px] truncate" title="<?php echo s((string) ($row['user_agent'] ?? '')); ?>"><?php echo s((string) ($row['user_agent'] ?? '')); ?></td>
                            <td data-core-list-column="ultima_actividad" class="px-4 py-3 text-secondary"><?php echo s((string) ($row['last_seen_at'] ?? '')); ?></td>
                            <td data-core-list-column="inicio" class="px-4 py-3 text-secondary"><?php echo s((string) ($row['started_at'] ?? '')); ?></td>
                            <td data-core-list-column="acciones" class="px-4 py-3 text-right">
                                <?php if ($isCurrentSession): ?>
                                    <span class="label-mono text-[9px] text-secondary">Sesión actual</span>
                                <?php else: ?>
                                    <form method="post" hx-post="router.php?view=configuracion_seguridad&action=close_session" hx-target="#config-seccion" hx-swap="innerHTML">
                                        <input type="hidden" name="session_id" value="<?php echo s($rowSessionId); ?>">
                                        <button type="submit" data-ds-accent="danger" data-ds-accent-role="text" class="px-2 py-1 rounded border border-secondary/20 label-mono text-[9px]">Cerrar sesión</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php
                $coreListRowsHtml = trim((string) ob_get_clean());
                $coreListDefinition = new ListDefinition(
                    'security-sessions',
                    'Actividad de sesiones',
                    [
                        new ListColumn('usuario', 'Usuario', static fn(array $row): string => ''),
                        new ListColumn('ip', 'IP', static fn(array $row): string => ''),
                        new ListColumn('agente', 'Agente', static fn(array $row): string => ''),
                        new ListColumn('ultima_actividad', 'Última actividad', static fn(array $row): string => ''),
                        new ListColumn('inicio', 'Inicio', static fn(array $row): string => ''),
                        new ListColumn('acciones', 'Acciones', static fn(array $row): string => '', align: 'right'),
                    ],
                    search: ListSearch::client('security_sessions_q', 'Buscar usuario, IP o agente…', ['active_sessions.user_name', 'active_sessions.ip', 'active_sessions.user_agent']),
                    sort: ListSort::disabled('Las sesiones se muestran por última actividad.'),
                    pagination: ListPagination::disabled('La vista carga el máximo operativo de sesiones activas.'),
                    navigation: new ListNavigation('router.php?view=configuracion_seguridad&section=configuracion_seguridad', 'admin.php?view=configuracion&section=configuracion_seguridad', '#config-seccion'),
                    surface: new ListSurface('security-sessions', 'security_sessions_grid_v2', contractVersion: 'v2')
                );
                $coreListState = new ListState(search: trim((string) ($_GET['security_sessions_q'] ?? '')));
                $coreListResult = new ListResult($activeSessions, count($activeSessions), 'No hay sesiones activas registradas en este momento.');
                $coreListFilterControlsHtml = '';
                $coreListModeNavHtml = '';
                $coreListFeedbackHtml = '';
                $coreListSurfaceClass = 'space-y-2';
                $coreListTableClass = 'w-full min-w-[900px] text-left border-collapse text-xs';
                $coreListTableBodyAttributes = ['id' => 'security-sessions-grid-body'];
                include __DIR__ . '/partials/core_list_complete.php';
                ?>
            <?php endif; ?>
        </section>

        <section id="security-panel-access" role="tabpanel" aria-labelledby="security-tab-access" data-core-pines-tabs-panel="1" <?php echo $defaultSecurityTab === 'access' ? '' : 'hidden'; ?> class="mt-4 rounded-[1.75rem] border border-secondary/10 bg-surface p-6 shadow-[0_18px_60px_-40px_rgba(15,23,42,0.35)]">
            <div class="flex items-center gap-2 mb-4">
                <h4 class="font-display font-bold text-primary uppercase tracking-tight">Matriz de acceso</h4>
                <?php echo crm_config_ui_tooltip('Este bloque hereda la consola de módulos para revisar permisos, acceso y ciclo técnico desde la misma sección de seguridad.'); ?>
            </div>
            <?php
            $modulos_hx_target = '#config-seccion';
            $modulos_action_view = 'configuracion_seguridad';
            $modulos_show_intro = false;
            $modulos_show_lifecycle = false;
            $modulos_show_access = true;
            $modulos_show_permissions = true;
            include __DIR__ . '/modulos.php';
            ?>
        </section>
    </div>
</div>

<?php if ($isAdminGroup): ?>
<div id="security-runtime-cache-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
        <section role="dialog" aria-modal="true" aria-labelledby="security-runtime-cache-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
            <header class="core-pines-modal__header">
                <div>
                    <p class="core-pines-modal__eyebrow">Seguridad · Mantenimiento</p>
                    <h3 id="security-runtime-cache-title" class="core-pines-modal__title">Limpiar la caché del sistema</h3>
                    <p class="core-pines-modal__description">Forzará la carga de código y datos regenerables actuales del tenant.</p>
                </div>
                <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar limpieza de caché" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg">×</button>
            </header>
            <form method="post" hx-post="router.php?view=configuracion_seguridad&action=clear_runtime_cache" hx-target="#config-seccion" hx-swap="innerHTML" hx-sync="#config-seccion:replace" class="core-pines-modal__form">
                <input type="hidden" name="_csrf" value="<?php echo s(app_csrf_token()); ?>">
                <input type="hidden" name="confirm_runtime_cache_clear" value="1">
                <div class="core-pines-modal__body space-y-3 text-sm text-secondary">
                    <p>Se limpiarán la caché de aplicación, metadatos de esquema, APCu y OPCache si están activos.</p>
                    <p>No se borrarán registros, documentos, medios, papelera, logs ni tu sesión actual del navegador.</p>
                    <p data-ds-component="badge" data-ds-accent="warning" data-ds-accent-role="badge" class="rounded-md border px-3 py-2">Las sesiones bearer de la API y del portal se invalidarán y deberán autenticarse de nuevo.</p>
                </div>
                <footer class="core-pines-modal__footer">
                    <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                    <button type="submit" class="core-pines-modal__primary-action <?php echo ui_button_classes('primary', 'md'); ?>">Limpiar ahora</button>
                </footer>
            </form>
        </section>
    </div>
</div>

<script data-fragment-script="security-runtime-cache-modal">
(() => {
    const root = document.getElementById('config-seccion');
    if (!(root instanceof HTMLElement) || root.dataset.securityRuntimeCacheBound === '1') return;
    root.dataset.securityRuntimeCacheBound = '1';
    root.addEventListener('click', (event) => {
        const trigger = event.target instanceof Element ? event.target.closest('[data-security-runtime-cache-open="1"]') : null;
        if (!(trigger instanceof HTMLElement) || !window.CorePines || typeof window.CorePines.openModal !== 'function') return;
        window.CorePines.openModal('security-runtime-cache-modal');
    });
})();
</script>
<?php endif; ?>
