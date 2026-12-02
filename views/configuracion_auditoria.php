<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// views/configuracion_auditoria.php - Explorador de eventos de auditoría del core
require_once __DIR__ . '/partials/config_ui.php';
require_once dirname(__DIR__) . '/src/Audit/audit.php';

if (!isset($pdo) || !$pdo instanceof PDO) {
    require_once __DIR__ . '/../db.php';
}

$canManageAuditConfig = isset($gestor_modulos, $current_group_id)
    && $gestor_modulos->tienePermiso('crm_core', 'configuracion_auditoria.gestionar', $current_group_id);
$canExportAuditConfig = isset($gestor_modulos, $current_group_id)
    && (
        $gestor_modulos->tienePermiso('crm_core', 'configuracion_auditoria.exportar', $current_group_id)
        || $gestor_modulos->tienePermiso('crm_core', 'configuracion_auditoria.ver', $current_group_id)
    );
$auditMode = strtolower(trim((string) ($_GET['audit_mode'] ?? '')));
if ($auditMode === 'office') {
    include __DIR__ . '/partials/audit_observatory.php';
    return;
}
$auditFlash = null;

$filterActor = strtolower(trim((string) ($_GET['audit_actor'] ?? '')));
$auditScope = strtolower(trim((string) ($_GET['audit_scope'] ?? '')));
$filterEvent = trim((string) ($_GET['audit_event'] ?? ''));
$filterEventType = trim((string) ($_GET['audit_event_type'] ?? ''));
$filterResourceType = trim((string) ($_GET['audit_resource_type'] ?? ''));
$filterLimit = (int) ($_GET['audit_limit'] ?? 100);
$filterPage = (int) ($_GET['audit_page'] ?? 1);
$filterDateFrom = trim((string) ($_GET['audit_date_from'] ?? ''));
$filterDateTo = trim((string) ($_GET['audit_date_to'] ?? ''));
if (!in_array($filterActor, ['', 'staff', 'client', 'system', 'external', 'api'], true)) {
    $filterActor = '';
}
if (!in_array($auditScope, ['', 'labs'], true)) {
    $auditScope = '';
}
if ($filterLimit < 20 || $filterLimit > 300) {
    $filterLimit = 100;
}
if ($filterPage < 1) {
    $filterPage = 1;
}
if ($filterDateFrom !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $filterDateFrom)) {
    $filterDateFrom = '';
}
if ($filterDateTo !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $filterDateTo)) {
    $filterDateTo = '';
}
if ($auditScope === 'labs' && $filterEventType === '') {
    $filterEventType = 'labs';
}

$gridViewDefaults = [
    'sort' => 'created_desc',
    'columns' => [
        'fecha' => true,
        'actor' => true,
        'evento' => true,
        'recurso' => true,
        'ip' => true,
        'meta' => true,
    ],
];
$gridView = $gridViewDefaults;
if (isset($current_user_id) && (int) $current_user_id > 0) {
    try {
        $gridStmt = $pdo->prepare('SELECT setting_value FROM user_settings WHERE user_id = :user_id AND setting_key = :setting_key LIMIT 1');
        $gridStmt->execute([
            ':user_id' => (int) $current_user_id,
            ':setting_key' => 'audit_grid_view_v1',
        ]);
        $gridRaw = (string) ($gridStmt->fetchColumn() ?: '');
        if ($gridRaw !== '') {
            $decoded = json_decode($gridRaw, true);
            if (is_array($decoded)) {
                $sort = strtolower(trim((string) ($decoded['sort'] ?? '')));
                if (in_array($sort, ['created_desc', 'actor_asc', 'event_asc'], true)) {
                    $gridView['sort'] = $sort;
                }
                $cols = isset($decoded['columns']) && is_array($decoded['columns']) ? $decoded['columns'] : [];
                foreach (array_keys($gridViewDefaults['columns']) as $colKey) {
                    if (array_key_exists($colKey, $cols)) {
                        $gridView['columns'][$colKey] = (bool) $cols[$colKey];
                    }
                }
            }
        }
    } catch (Throwable $e) {
        $gridView = $gridViewDefaults;
    }
}

$rows = [];
$error = '';
$auditTotal = 0;
$auditPages = 1;
$auditOffset = 0;
$auditStaff = 0;
$auditClient = 0;
$auditSystem = 0;
$auditExternal = 0;
$auditApi = 0;

$buildAuditRouterUrl = static function (array $overrides = []) use (
    $filterActor,
    $auditScope,
    $filterEvent,
    $filterEventType,
    $filterResourceType,
    $filterLimit,
    $filterPage,
    $filterDateFrom,
    $filterDateTo
): string {
    $params = [
        'view' => 'configuracion_auditoria',
        'audit_actor' => $filterActor,
        'audit_scope' => $auditScope,
        'audit_event' => $filterEvent,
        'audit_event_type' => $filterEventType,
        'audit_resource_type' => $filterResourceType,
        'audit_limit' => $filterLimit,
        'audit_page' => $filterPage,
        'audit_date_from' => $filterDateFrom,
        'audit_date_to' => $filterDateTo,
    ];
    foreach ($overrides as $key => $value) {
        if ($value === null || $value === '') {
            unset($params[$key]);
            continue;
        }
        $params[$key] = $value;
    }
    return 'router.php?' . http_build_query($params);
};

$buildAuditAdminUrl = static function (array $overrides = []) use (
    $filterActor,
    $auditScope,
    $filterEvent,
    $filterEventType,
    $filterResourceType,
    $filterLimit,
    $filterPage,
    $filterDateFrom,
    $filterDateTo
): string {
    $params = [
        'view' => 'configuracion',
        'section' => 'configuracion_auditoria',
        'audit_actor' => $filterActor,
        'audit_scope' => $auditScope,
        'audit_event' => $filterEvent,
        'audit_event_type' => $filterEventType,
        'audit_resource_type' => $filterResourceType,
        'audit_limit' => $filterLimit,
        'audit_page' => $filterPage,
        'audit_date_from' => $filterDateFrom,
        'audit_date_to' => $filterDateTo,
    ];
    foreach ($overrides as $key => $value) {
        if ($value === null || $value === '') {
            unset($params[$key]);
            continue;
        }
        $params[$key] = $value;
    }
    return 'admin.php?' . http_build_query($params);
};

$auditGeneralRouterUrl = $buildAuditRouterUrl([
    'audit_scope' => null,
    'audit_event_type' => null,
    'audit_page' => 1,
]);
$auditGeneralAdminUrl = $buildAuditAdminUrl([
    'audit_scope' => null,
    'audit_event_type' => null,
    'audit_page' => 1,
]);
$auditLabsRouterUrl = $buildAuditRouterUrl([
    'audit_scope' => 'labs',
    'audit_event_type' => 'labs',
    'audit_page' => 1,
]);
$auditLabsAdminUrl = $buildAuditAdminUrl([
    'audit_scope' => 'labs',
    'audit_event_type' => 'labs',
    'audit_page' => 1,
]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $auditAction = strtolower(trim((string) ($_POST['_action'] ?? '')));
    if ($auditAction === 'purge_audit_range' && $canManageAuditConfig) {
        $purgeFrom = trim((string) ($_POST['purge_date_from'] ?? ''));
        $purgeTo = trim((string) ($_POST['purge_date_to'] ?? ''));
        if (($purgeFrom !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $purgeFrom)) || ($purgeTo !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $purgeTo))) {
            $auditFlash = ['ok' => false, 'msg' => 'Las fechas de limpieza no son válidas.'];
        } elseif ($purgeFrom === '' && $purgeTo === '') {
            $auditFlash = ['ok' => false, 'msg' => 'Indica al menos una fecha para borrar auditoría.'];
        } else {
            try {
                $purgeSql = 'DELETE FROM core_audit_log WHERE 1=1';
                $purgeParams = [];
                if ($purgeFrom !== '') {
                    $purgeSql .= ' AND created_at >= :purge_from';
                    $purgeParams[':purge_from'] = $purgeFrom . ' 00:00:00';
                }
                if ($purgeTo !== '') {
                    $purgeSql .= ' AND created_at <= :purge_to';
                    $purgeParams[':purge_to'] = $purgeTo . ' 23:59:59';
                }
                $purgeStmt = $pdo->prepare($purgeSql);
                $purgeStmt->execute($purgeParams);
                $auditFlash = ['ok' => true, 'msg' => 'Eventos eliminados: ' . (int) $purgeStmt->rowCount() . '.'];
            } catch (Throwable $e) {
                $auditFlash = ['ok' => false, 'msg' => 'No se pudo limpiar la auditoría por fechas.'];
            }
        }
    } elseif ($auditAction === 'purge_audit_keep_latest' && $canManageAuditConfig) {
        $keepLatest = max(0, (int) ($_POST['keep_latest'] ?? 0));
        try {
            if ($keepLatest <= 0) {
                $purgeStmt = $pdo->prepare('DELETE FROM core_audit_log');
                $purgeStmt->execute();
            } elseif ((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                $purgeStmt = $pdo->prepare('DELETE FROM core_audit_log WHERE id NOT IN (SELECT id FROM core_audit_log ORDER BY id DESC LIMIT :keep_latest)');
                $purgeStmt->bindValue(':keep_latest', $keepLatest, PDO::PARAM_INT);
                $purgeStmt->execute();
            } else {
                $purgeStmt = $pdo->prepare('DELETE FROM core_audit_log WHERE id NOT IN (SELECT id FROM (SELECT id FROM core_audit_log ORDER BY id DESC LIMIT :keep_latest) keep_rows)');
                $purgeStmt->bindValue(':keep_latest', $keepLatest, PDO::PARAM_INT);
                $purgeStmt->execute();
            }
            $auditFlash = ['ok' => true, 'msg' => $keepLatest > 0
                ? ('Auditoría compactada. Conservados los últimos ' . $keepLatest . ' eventos.')
                : 'Auditoría vaciada por completo.'];
        } catch (Throwable $e) {
            $auditFlash = ['ok' => false, 'msg' => 'No se pudo compactar la auditoría.'];
        }
    }
}

try {
    $whereSql = ' WHERE 1=1';
    $params = [];

    if ($filterActor !== '') {
        $whereSql .= ' AND l.actor_type = :actor_type';
        $params[':actor_type'] = $filterActor;
    }
    if ($filterEvent !== '') {
        $whereSql .= ' AND l.event_name LIKE :event_name';
        $params[':event_name'] = '%' . $filterEvent . '%';
    }
    if ($filterEventType !== '') {
        $whereSql .= ' AND l.event_type LIKE :event_type';
        $params[':event_type'] = '%' . $filterEventType . '%';
    }
    if ($filterResourceType !== '') {
        $whereSql .= ' AND l.resource_type LIKE :resource_type';
        $params[':resource_type'] = '%' . $filterResourceType . '%';
    }
    if ($filterDateFrom !== '') {
        $whereSql .= ' AND l.created_at >= :date_from';
        $params[':date_from'] = $filterDateFrom . ' 00:00:00';
    }
    if ($filterDateTo !== '') {
        $whereSql .= ' AND l.created_at <= :date_to';
        $params[':date_to'] = $filterDateTo . ' 23:59:59';
    }

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM core_audit_log l' . $whereSql);
    foreach ($params as $key => $value) {
        $countStmt->bindValue($key, $value);
    }
    $countStmt->execute();
    $auditTotal = (int) $countStmt->fetchColumn();
    $auditPages = max(1, (int) ceil($auditTotal / $filterLimit));
    if ($filterPage > $auditPages) {
        $filterPage = $auditPages;
    }
    $auditOffset = ($filterPage - 1) * $filterLimit;

    $statsStmt = $pdo->prepare('
        SELECT l.actor_type, COUNT(*) AS total
        FROM core_audit_log l
        ' . $whereSql . '
        GROUP BY l.actor_type
    ');
    foreach ($params as $key => $value) {
        $statsStmt->bindValue($key, $value);
    }
    $statsStmt->execute();
    foreach (($statsStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $statsRow) {
        $actorTypeCounter = strtolower(trim((string) ($statsRow['actor_type'] ?? '')));
        $counterTotal = (int) ($statsRow['total'] ?? 0);
        if ($actorTypeCounter === 'staff') {
            $auditStaff = $counterTotal;
        } elseif ($actorTypeCounter === 'client') {
            $auditClient = $counterTotal;
        } elseif ($actorTypeCounter === 'system') {
            $auditSystem = $counterTotal;
        } elseif ($actorTypeCounter === 'external') {
            $auditExternal = $counterTotal;
        } elseif ($actorTypeCounter === 'api') {
            $auditApi = $counterTotal;
        }
    }

    $sql = '
        SELECT
            l.id,
            l.actor_type,
            l.actor_user_id,
            l.actor_client_id,
            l.actor_label,
            l.event_type,
            l.event_name,
            l.resource_type,
            l.resource_id,
            l.ip_address,
            l.user_agent,
            l.metadata,
            l.created_at,
            u.name AS actor_user_name,
            u.email AS actor_user_email
        FROM core_audit_log l
        LEFT JOIN users u ON u.id = l.actor_user_id
        ' . $whereSql . '
        ORDER BY l.id DESC
        LIMIT :limit OFFSET :offset
    ';
    $stmt = $pdo->prepare($sql);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->bindValue(':limit', $filterLimit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $auditOffset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $error = 'No se pudo consultar la auditoría. Ejecuta migraciones pendientes.';
}

$moduleHeroTitle = 'AUDITORÍA';
$moduleHeroDescription = 'Explorador operativo del core para seguir accesos, ediciones y trazas por actor, evento y recurso.';
$moduleHeroActionsHtml = '';
$moduleHeroOnCanvas = true;
include __DIR__ . '/partials/module_hero.php';
?>

<div class="mt-4 space-y-6">
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
        <?php echo crm_config_ui_stat_card('Eventos', (string) $auditTotal, 'Filas devueltas con los filtros actuales.'); ?>
        <?php echo crm_config_ui_stat_card('Staff', (string) $auditStaff, 'Trazas ligadas a usuarios internos.', $auditStaff > 0 ? 'text-primary' : 'text-secondary'); ?>
        <?php echo crm_config_ui_stat_card('Cliente', (string) $auditClient, 'Actividad desde portal o ámbito cliente.', $auditClient > 0 ? 'text-primary' : 'text-secondary'); ?>
        <?php echo crm_config_ui_stat_card('Sistema', (string) $auditSystem, 'Lo que hace el CRM por su cuenta, sin que nadie lo pida.', $auditSystem > 0 ? 'text-tertiary' : 'text-secondary'); ?>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
        <?php echo crm_config_ui_stat_card('Externos', (string) $auditExternal, 'Invitados o actores delegados fuera del CRM.', $auditExternal > 0 ? 'text-emerald-700' : 'text-secondary'); ?>
        <?php echo crm_config_ui_stat_card('Integraciones', (string) $auditApi, 'Lo que hacen otras aplicaciones y los agentes conectados.', $auditApi > 0 ? 'text-tertiary' : 'text-secondary'); ?>
        <?php echo crm_config_ui_stat_card('Ámbito', $auditScope === 'labs' ? 'Laboratorio' : 'Todo el CRM', $auditScope === 'labs' ? 'Vista filtrada para SSO e invitaciones del laboratorio.' : 'Estás viendo la actividad de todo el CRM.', $auditScope === 'labs' ? 'text-tertiary' : 'text-secondary'); ?>
        <?php echo crm_config_ui_stat_card('Tipo evento', $filterEventType !== '' ? $filterEventType : 'Todos', 'Filtro de clasificación actualmente aplicado.', $filterEventType !== '' ? 'text-primary' : 'text-secondary'); ?>
        <?php echo crm_config_ui_stat_card('Límite', (string) $filterLimit, 'Máximo de filas consultadas en esta vista.'); ?>
    </div>

    <div data-audit-explorer="1" class="bg-surface rounded-[1.75rem] border border-secondary/10 shadow-[0_18px_60px_-40px_rgba(15,23,42,0.35)] overflow-hidden">
    <div class="p-6 space-y-4">
        <div class="flex items-center gap-2">
            <h4 class="font-display font-bold text-primary uppercase tracking-tight">Explorador de eventos</h4>
            <?php echo crm_config_ui_tooltip('Filtra por actor, evento, tipo y recurso para acotar incidencias o revisar trazabilidad operativa sin exportar toda la tabla.'); ?>
        </div>
        <div class="ui-selectable-track inline-flex flex-wrap items-center gap-1 rounded-2xl border border-secondary/10 p-1.5">
            <a
                href="<?php echo s($auditGeneralAdminUrl); ?>"
                hx-get="<?php echo s($auditGeneralRouterUrl); ?>"
                hx-target="#config-seccion"
                hx-swap="innerHTML"
                hx-push-url="<?php echo s($auditGeneralAdminUrl); ?>"
                <?php echo ui_selected_attribute($auditScope === '', 'current'); ?>
                class="<?php echo ui_selectable_classes('segment'); ?> px-3.5 py-2.5 rounded-xl label-mono text-[10px] transition-all"
            >
                Vista general
            </a>
            <a
                href="<?php echo s($auditLabsAdminUrl); ?>"
                hx-get="<?php echo s($auditLabsRouterUrl); ?>"
                hx-target="#config-seccion"
                hx-swap="innerHTML"
                hx-push-url="<?php echo s($auditLabsAdminUrl); ?>"
                <?php echo ui_selected_attribute($auditScope === 'labs', 'current'); ?>
                class="<?php echo ui_selectable_classes('segment'); ?> px-3.5 py-2.5 rounded-xl label-mono text-[10px] transition-all"
            >
                Laboratorio
            </a>
        </div>
        <form data-core-select-engine="native" hx-get="router.php" hx-target="#config-seccion" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-8 gap-3">
            <input type="hidden" name="view" value="configuracion_auditoria">
            <input type="hidden" name="audit_scope" value="<?php echo s($auditScope); ?>">
            <input type="hidden" name="audit_page" value="1">
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Actor</label>
                <select name="audit_actor" data-core-select data-core-select-search="false" data-core-select-placeholder="Actor" class="<?php echo ui_field_classes('select'); ?> text-xs">
                    <option value="" <?php echo $filterActor === '' ? 'selected' : ''; ?>>Todos</option>
                    <option value="staff" <?php echo $filterActor === 'staff' ? 'selected' : ''; ?>>Staff</option>
                    <option value="client" <?php echo $filterActor === 'client' ? 'selected' : ''; ?>>Cliente</option>
                    <option value="system" <?php echo $filterActor === 'system' ? 'selected' : ''; ?>>Sistema</option>
                    <option value="external" <?php echo $filterActor === 'external' ? 'selected' : ''; ?>>Externo</option>
                    <option value="api" <?php echo $filterActor === 'api' ? 'selected' : ''; ?>>Agente / API</option>
                </select>
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Evento</label>
                <input type="text" name="audit_event" value="<?php echo s($filterEvent); ?>" placeholder="Buscar por nombre del evento" class="<?php echo ui_field_classes('text'); ?> text-xs">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Tipo evento</label>
                <input type="text" name="audit_event_type" value="<?php echo s($filterEventType); ?>" placeholder="Acceso, cambios, avisos…" class="<?php echo ui_field_classes('text'); ?> text-xs">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Tipo recurso</label>
                <input type="text" name="audit_resource_type" value="<?php echo s($filterResourceType); ?>" placeholder="Usuarios, clientes, tareas…" class="<?php echo ui_field_classes('text'); ?> text-xs">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Desde</label>
                <input type="text" name="audit_date_from" value="<?php echo s($filterDateFrom); ?>" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Desde" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?php echo ui_field_classes('text'); ?> text-xs">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Hasta</label>
                <input type="text" name="audit_date_to" value="<?php echo s($filterDateTo); ?>" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Hasta" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?php echo ui_field_classes('text'); ?> text-xs">
            </div>
            <div>
                <label class="label-mono text-[10px] text-secondary block mb-1">Límite</label>
                <select name="audit_limit" data-core-select data-core-select-search="false" data-core-select-placeholder="Límite" class="<?php echo ui_field_classes('select'); ?> text-xs">
                    <?php foreach ([20, 50, 100, 200, 300] as $limitOption): ?>
                        <option value="<?php echo $limitOption; ?>" <?php echo $filterLimit === $limitOption ? 'selected' : ''; ?>><?php echo $limitOption; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="flex items-end">
                <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?> w-full">Filtrar</button>
            </div>
            <div class="md:col-span-8 flex items-center justify-end">
                <div class="flex flex-wrap items-center gap-2 justify-end">
                    <?php if ($canExportAuditConfig): ?>
                        <a
                            href="actions/configuracion/export_auditoria.php?audit_scope=<?php echo urlencode($auditScope); ?>&audit_actor=<?php echo urlencode($filterActor); ?>&audit_event=<?php echo urlencode($filterEvent); ?>&audit_event_type=<?php echo urlencode($filterEventType); ?>&audit_resource_type=<?php echo urlencode($filterResourceType); ?>&audit_date_from=<?php echo urlencode($filterDateFrom); ?>&audit_date_to=<?php echo urlencode($filterDateTo); ?>&audit_limit=<?php echo (int) $filterLimit; ?>"
                            class="px-4 py-2 rounded-md label-mono text-[10px] border border-tertiary/30 text-tertiary hover:bg-tertiary/10 transition-all"
                        >
                            Exportar CSV
                        </a>
                    <?php endif; ?>
                    <a
                        href="<?php echo s($buildAuditAdminUrl([
                            'audit_actor' => null,
                            'audit_scope' => null,
                            'audit_event' => null,
                            'audit_event_type' => null,
                            'audit_resource_type' => null,
                            'audit_limit' => 100,
                            'audit_page' => 1,
                            'audit_date_from' => null,
                            'audit_date_to' => null,
                        ])); ?>"
                        hx-get="<?php echo s($buildAuditRouterUrl([
                            'audit_actor' => null,
                            'audit_scope' => null,
                            'audit_event' => null,
                            'audit_event_type' => null,
                            'audit_resource_type' => null,
                            'audit_limit' => 100,
                            'audit_page' => 1,
                            'audit_date_from' => null,
                            'audit_date_to' => null,
                        ])); ?>"
                        hx-target="#config-seccion"
                        hx-swap="innerHTML"
                        hx-push-url="<?php echo s($buildAuditAdminUrl([
                            'audit_actor' => null,
                            'audit_scope' => null,
                            'audit_event' => null,
                            'audit_event_type' => null,
                            'audit_resource_type' => null,
                            'audit_limit' => 100,
                            'audit_page' => 1,
                            'audit_date_from' => null,
                            'audit_date_to' => null,
                        ])); ?>"
                        class="<?php echo ui_button_classes('secondary', 'sm'); ?>"
                    >
                        Restablecer vista
                    </a>
                </div>
            </div>
        </form>

        <?php if (is_array($auditFlash)): ?>
            <div class="<?php echo !empty($auditFlash['ok']) ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-700' : 'bg-red-500/10 border-red-500/30 text-red-700'; ?> rounded-2xl border px-4 py-3">
                <p class="label-mono text-[10px]"><?php echo s((string) ($auditFlash['msg'] ?? '')); ?></p>
            </div>
        <?php endif; ?>

        <?php if ($canManageAuditConfig): ?>
            <?php ob_start(); ?>
            <div data-audit-retention="1" class="grid grid-cols-1 xl:grid-cols-2 gap-4">
                <form method="post" hx-post="router.php?view=configuracion_auditoria" hx-target="#config-seccion" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <input type="hidden" name="_action" value="purge_audit_range">
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Borrar desde</label>
                        <input type="text" name="purge_date_from" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Desde" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?php echo ui_field_classes('text'); ?> text-xs">
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Borrar hasta</label>
                        <input type="text" name="purge_date_to" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Hasta" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?php echo ui_field_classes('text'); ?> text-xs">
                    </div>
                    <div class="flex items-end">
                        <button type="submit" hx-confirm="¿Eliminar eventos de auditoría en ese rango?" class="<?php echo ui_button_classes('danger', 'sm'); ?> w-full">Borrar por fecha</button>
                    </div>
                </form>
                <form method="post" hx-post="router.php?view=configuracion_auditoria" hx-target="#config-seccion" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <input type="hidden" name="_action" value="purge_audit_keep_latest">
                    <div class="md:col-span-2">
                        <label class="label-mono text-[10px] text-secondary block mb-1">Cuántos eventos conservar</label>
                        <input type="number" min="0" step="1" name="keep_latest" value="5000" class="<?php echo ui_field_classes('text'); ?> text-xs">
                    </div>
                    <div class="flex items-end">
                        <button type="submit" hx-confirm="Se conservarán sólo los eventos más recientes que indicas y el resto se borrará. ¿Seguir?" class="<?php echo ui_button_classes('secondary', 'sm'); ?> w-full">Borrar los más antiguos</button>
                    </div>
                </form>
            </div>
            <?php echo crm_config_ui_danger_zone(
                'Borrar eventos del historial',
                'El historial es la única prueba de quién hizo cada cambio. Lo que se borre aquí no se puede recuperar.',
                (string) ob_get_clean()
            ); ?>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
                <p class="label-mono text-[10px] text-red-700"><?php echo s($error); ?></p>
            </div>
        <?php elseif (empty($rows)): ?>
            <div class="border border-secondary/10 rounded-md p-4">
                <p class="label-mono text-[10px] text-secondary">Sin eventos para los filtros actuales.</p>
            </div>
        <?php else: ?>
            <div class="flex flex-wrap items-center gap-2">
                <select id="audit-grid-sort" data-core-select data-core-select-search="false" data-core-select-placeholder="Orden" class="<?php echo ui_field_classes('select', 'md', 'auto'); ?>">
                    <option value="created_desc" <?php echo ($gridView['sort'] ?? 'created_desc') === 'created_desc' ? 'selected' : ''; ?>>Primero los más recientes</option>
                    <option value="actor_asc" <?php echo ($gridView['sort'] ?? 'created_desc') === 'actor_asc' ? 'selected' : ''; ?>>Por quién lo hizo</option>
                    <option value="event_asc" <?php echo ($gridView['sort'] ?? 'created_desc') === 'event_asc' ? 'selected' : ''; ?>>Por tipo de evento</option>
                </select>
                <button type="button" id="audit-grid-columns" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Columnas</button>
            </div>
            <div id="audit-columns-panel" class="hidden bg-surface border border-secondary/10 rounded-md p-3">
                <div class="flex flex-wrap gap-3">
                    <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" class="<?php echo ui_field_classes('choice'); ?>" data-col-toggle="fecha"<?php echo !empty($gridView['columns']['fecha']) ? ' checked' : ''; ?>> Fecha</label>
                    <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" class="<?php echo ui_field_classes('choice'); ?>" data-col-toggle="actor"<?php echo !empty($gridView['columns']['actor']) ? ' checked' : ''; ?>> Actor</label>
                    <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" class="<?php echo ui_field_classes('choice'); ?>" data-col-toggle="evento"<?php echo !empty($gridView['columns']['evento']) ? ' checked' : ''; ?>> Evento</label>
                    <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" class="<?php echo ui_field_classes('choice'); ?>" data-col-toggle="recurso"<?php echo !empty($gridView['columns']['recurso']) ? ' checked' : ''; ?>> Recurso</label>
                    <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" class="<?php echo ui_field_classes('choice'); ?>" data-col-toggle="ip"<?php echo !empty($gridView['columns']['ip']) ? ' checked' : ''; ?>> IP</label>
                    <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" class="<?php echo ui_field_classes('choice'); ?>" data-col-toggle="meta"<?php echo !empty($gridView['columns']['meta']) ? ' checked' : ''; ?>> Meta</label>
                </div>
            </div>
            <div class="overflow-x-auto border border-secondary/10 rounded-md">
                <table class="w-full min-w-[1220px] border-collapse text-left">
                    <thead>
                        <tr class="bg-neutral/40 border-b border-secondary/10">
                            <th data-grid-col="fecha" class="px-3 py-2 label-mono text-secondary <?php echo !empty($gridView['columns']['fecha']) ? '' : 'hidden'; ?>">Fecha</th>
                            <th data-grid-col="actor" class="px-3 py-2 label-mono text-secondary <?php echo !empty($gridView['columns']['actor']) ? '' : 'hidden'; ?>">Actor</th>
                            <th data-grid-col="evento" class="px-3 py-2 label-mono text-secondary <?php echo !empty($gridView['columns']['evento']) ? '' : 'hidden'; ?>">Evento</th>
                            <th data-grid-col="recurso" class="px-3 py-2 label-mono text-secondary <?php echo !empty($gridView['columns']['recurso']) ? '' : 'hidden'; ?>">Recurso</th>
                            <th data-grid-col="ip" class="px-3 py-2 label-mono text-secondary <?php echo !empty($gridView['columns']['ip']) ? '' : 'hidden'; ?>">IP</th>
                            <th data-grid-col="meta" class="px-3 py-2 label-mono text-secondary <?php echo !empty($gridView['columns']['meta']) ? '' : 'hidden'; ?>">Meta</th>
                        </tr>
                    </thead>
                    <tbody id="audit-grid-body" class="divide-y divide-secondary/10">
                        <?php foreach ($rows as $row): ?>
                            <?php
                            $resource = trim((string) ($row['resource_type'] ?? ''));
                            $resourceId = trim((string) ($row['resource_id'] ?? ''));
                            $metaRaw = (string) ($row['metadata'] ?? '');
                            $metaDecoded = json_decode($metaRaw, true);
                            $metaPretty = is_array($metaDecoded)
                                ? (string) json_encode($metaDecoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                                : $metaRaw;
                            $actorType = trim((string) ($row['actor_type'] ?? ''));
                            $actorLabel = trim((string) ($row['actor_label'] ?? ''));
                            if ($actorLabel === '' && $actorType === 'staff') {
                                $actorLabel = trim((string) ($row['actor_user_name'] ?? ''));
                                if ($actorLabel === '') {
                                    $actorLabel = trim((string) ($row['actor_user_email'] ?? ''));
                                }
                                if ($actorLabel === '') {
                                    $actorUserId = (int) ($row['actor_user_id'] ?? 0);
                                    if ($actorUserId > 0) {
                                        $actorLabel = 'staff#' . $actorUserId;
                                    }
                                }
                            } elseif ($actorLabel === '' && $actorType === 'external') {
                                $actorLabel = 'invitado_externo';
                            }
                            if ($actorLabel === '') {
                                $actorLabel = audit_humanize_actor_type($actorType);
                            }
                            $resourceDescriptor = audit_resource_descriptor($resource, $resourceId);
                            $eventSummary = audit_humanize_event(
                                (string) ($row['event_name'] ?? ''),
                                (string) ($row['event_type'] ?? ''),
                                $resource
                            );
                            ?>
                            <tr
                                data-sort-created="<?php echo s((string) ($row['created_at'] ?? '')); ?>"
                                data-sort-actor="<?php echo s(mb_strtolower($actorType . ' ' . $actorLabel, 'UTF-8')); ?>"
                                data-sort-event="<?php echo s(mb_strtolower((string) ($row['event_name'] ?? ''), 'UTF-8')); ?>"
                            >
                                <td data-grid-col="fecha" class="px-3 py-2 label-mono text-[9px] text-secondary <?php echo !empty($gridView['columns']['fecha']) ? '' : 'hidden'; ?>"><?php echo s((string) ($row['created_at'] ?? '')); ?></td>
                                <td data-grid-col="actor" class="px-3 py-2 <?php echo !empty($gridView['columns']['actor']) ? '' : 'hidden'; ?>">
                                    <p class="label-mono text-[9px] text-primary"><?php echo s(audit_humanize_actor_type($actorType)); ?></p>
                                    <p class="label-mono text-[9px] text-secondary"><?php echo s($actorLabel); ?></p>
                                </td>
                                <td data-grid-col="evento" class="px-3 py-2 <?php echo !empty($gridView['columns']['evento']) ? '' : 'hidden'; ?>">
                                    <p class="text-xs font-semibold text-primary"><?php echo s($eventSummary); ?></p>
                                    <details class="mt-1">
                                        <summary class="label-mono cursor-pointer text-[9px] text-secondary">Ver detalle técnico</summary>
                                        <p class="mt-1 break-all font-mono text-[9px] text-secondary"><?php echo s((string) ($row['event_name'] ?? '')); ?> · <?php echo s((string) ($row['event_type'] ?? '')); ?></p>
                                    </details>
                                </td>
                                <td data-grid-col="recurso" class="px-3 py-2 label-mono text-[9px] text-secondary <?php echo !empty($gridView['columns']['recurso']) ? '' : 'hidden'; ?>">
                                    <?php if (($resourceDescriptor['url'] ?? '') !== ''): ?>
                                        <a href="<?php echo s((string) $resourceDescriptor['url']); ?>" class="text-tertiary underline-offset-2 hover:underline"><?php echo s((string) $resourceDescriptor['title']); ?></a>
                                    <?php else: ?>
                                        <?php echo s((string) $resourceDescriptor['title']); ?>
                                    <?php endif; ?>
                                </td>
                                <td data-grid-col="ip" class="px-3 py-2 label-mono text-[9px] text-secondary <?php echo !empty($gridView['columns']['ip']) ? '' : 'hidden'; ?>"><?php echo s((string) ($row['ip_address'] ?? '')); ?></td>
                                <td data-grid-col="meta" class="px-3 py-2 label-mono text-[9px] text-secondary <?php echo !empty($gridView['columns']['meta']) ? '' : 'hidden'; ?>">
                                    <?php if ($metaPretty !== ''): ?>
                                        <details>
                                            <summary class="cursor-pointer text-tertiary hover:underline">Ver datos</summary>
                                            <pre class="mt-2 max-w-[28rem] overflow-auto whitespace-pre-wrap break-words rounded-lg bg-neutral p-2 text-[9px] leading-4 text-secondary"><?php echo s($metaPretty); ?></pre>
                                        </details>
                                    <?php else: ?>
                                        —
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php
            $auditPerPageControl = '<select id="audit-footer-per-page" data-core-select data-core-select-search="false" data-core-select-placeholder="Por página" class="' . ui_field_classes('select', 'md', 'auto') . '">';
            foreach ([20, 50, 100, 200, 300] as $limitOption) {
                $selected = $filterLimit === $limitOption ? ' selected' : '';
                $auditPerPageControl .= '<option value="' . $limitOption . '"' . $selected . '>' . $limitOption . '</option>';
            }
            $auditPerPageControl .= '</select>';
            $prevPage = max(1, $filterPage - 1);
            $nextPage = min($auditPages, $filterPage + 1);
            $auditNav = '<a href="' . s($buildAuditAdminUrl(['audit_page' => $prevPage])) . '" hx-get="' . s($buildAuditRouterUrl(['audit_page' => $prevPage])) . '" hx-target="#config-seccion" hx-swap="innerHTML" class="px-4 h-10 inline-flex items-center rounded-md border border-secondary/20 label-mono text-[10px] text-primary ' . ($filterPage <= 1 ? 'pointer-events-none opacity-40' : 'hover:bg-neutral') . '">Anterior</a>';
            $auditNav .= '<span class="px-4 h-10 inline-flex items-center rounded-md border border-secondary/10 bg-surface label-mono text-[10px] text-secondary">Página ' . (int) $filterPage . ' / ' . (int) $auditPages . '</span>';
            $auditNav .= '<a href="' . s($buildAuditAdminUrl(['audit_page' => $nextPage])) . '" hx-get="' . s($buildAuditRouterUrl(['audit_page' => $nextPage])) . '" hx-target="#config-seccion" hx-swap="innerHTML" class="px-4 h-10 inline-flex items-center rounded-md border border-secondary/20 label-mono text-[10px] text-primary ' . ($filterPage >= $auditPages ? 'pointer-events-none opacity-40' : 'hover:bg-neutral') . '">Siguiente</a>';
            $tableFooterSummary = 'Mostrando ' . ($auditTotal > 0 ? (int) ($auditOffset + 1) : 0) . '-' . (int) min($auditOffset + $filterLimit, $auditTotal) . ' de ' . (int) $auditTotal . ' eventos';
            $tableFooterPerPageControl = $auditPerPageControl;
            $tableFooterNav = $auditNav;
            $tableFooterClass = 'mt-4';
            include __DIR__ . '/partials/core_table_footer.php';
            ?>
        <?php endif; ?>
    </div>
    </div>
</div>
<script>
(function () {
    const gridSortSelect = document.getElementById('audit-grid-sort');
    const gridColumnsBtn = document.getElementById('audit-grid-columns');
    const gridColumnsPanel = document.getElementById('audit-columns-panel');
    const gridBody = document.getElementById('audit-grid-body');
    const perPageSelect = document.getElementById('audit-footer-per-page');
    const gridColToggles = Array.from(document.querySelectorAll('#audit-columns-panel [data-col-toggle]'));
    const gridViewSettingKey = 'audit_grid_view_v1';
    let gridPrefSaveTimer = null;
    if (!gridBody) return;

    const saveGridPrefs = () => {
        if (!window.fetch || !gridSortSelect) return;
        const payload = { sort: String(gridSortSelect.value || 'created_desc'), columns: {} };
        gridColToggles.forEach((checkbox) => {
            const key = String(checkbox.getAttribute('data-col-toggle') || '').trim();
            if (!key) return;
            payload.columns[key] = !!checkbox.checked;
        });
        fetch('actions/usuarios/save_setting.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json; charset=UTF-8' },
            body: JSON.stringify({ key: gridViewSettingKey, value: JSON.stringify(payload) })
        }).catch(() => {});
    };
    const queueSaveGridPrefs = () => {
        if (gridPrefSaveTimer) window.clearTimeout(gridPrefSaveTimer);
        gridPrefSaveTimer = window.setTimeout(saveGridPrefs, 180);
    };
    const applyGridColumns = () => {
        gridColToggles.forEach((checkbox) => {
            const col = String(checkbox.getAttribute('data-col-toggle') || '').trim();
            if (!col) return;
            document.querySelectorAll(`[data-grid-col="${col}"]`).forEach((node) => node.classList.toggle('hidden', !checkbox.checked));
        });
    };
    const getDateValue = (value) => {
        const ts = Date.parse(String(value || ''));
        return Number.isNaN(ts) ? 0 : ts;
    };
    const applyGridSort = () => {
        if (!gridSortSelect) return;
        const rows = Array.from(gridBody.querySelectorAll('tr[data-sort-created]'));
        const mode = String(gridSortSelect.value || 'created_desc');
        rows.sort((a, b) => {
            if (mode === 'actor_asc') return String(a.dataset.sortActor || '').localeCompare(String(b.dataset.sortActor || ''));
            if (mode === 'event_asc') return String(a.dataset.sortEvent || '').localeCompare(String(b.dataset.sortEvent || ''));
            return getDateValue(String(b.dataset.sortCreated || '')) - getDateValue(String(a.dataset.sortCreated || ''));
        });
        rows.forEach((row) => gridBody.appendChild(row));
    };
    gridColumnsBtn?.addEventListener('click', () => gridColumnsPanel?.classList.toggle('hidden'));
    gridSortSelect?.addEventListener('change', () => { applyGridSort(); queueSaveGridPrefs(); });
    gridColToggles.forEach((checkbox) => checkbox.addEventListener('change', () => { applyGridColumns(); queueSaveGridPrefs(); }));
    perPageSelect?.addEventListener('change', () => {
        const value = String(perPageSelect.value || '100').trim();
        const params = new URLSearchParams(window.location.search);
        params.set('view', 'configuracion');
        params.set('section', 'configuracion_auditoria');
        params.set('audit_limit', value);
        params.set('audit_page', '1');
        const routerParams = new URLSearchParams(params);
        routerParams.set('view', 'configuracion_auditoria');
        routerParams.delete('section');
        if (window.htmx) {
            window.htmx.ajax('GET', 'router.php?' + routerParams.toString(), { target: '#config-seccion', swap: 'innerHTML' });
        }
    });
    applyGridColumns();
    applyGridSort();
})();
</script>
