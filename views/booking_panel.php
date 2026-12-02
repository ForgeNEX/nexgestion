<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

use App\UI\List\ListColumn;
use App\UI\List\ListDefinition;
use App\UI\List\ListFilter;
use App\UI\List\ListNavigation;
use App\UI\List\ListPagination;
use App\UI\List\ListResult;
use App\UI\List\ListSearch;
use App\UI\List\ListSort;
use App\UI\List\ListState;
use App\UI\List\ListSurface;

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../src/Application/Service/BookingService.php';
require_once __DIR__ . '/../src/Booking/BookingProfileManager.php';
require_once __DIR__ . '/../src/Booking/BookingResourceService.php';

$actionOk = null;
$actionError = null;
$actionMessage = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = $module_action_result['message'] ?? null;
}

$services = [];
$schedules = [];
$bookingBlocks = [];
$appointments = [];
$appointmentsTotal = 0;
$appointmentsPage = 1;
$appointmentsPages = 1;
$profilePayload = [
    'profile' => 'generic',
    'label' => 'Reservas genéricas',
    'features' => [],
];
$capabilities = [
    'profiles' => [],
    'active_capabilities' => [],
    'ui' => [],
];
$resourceGroups = [];
$resources = [];
$diary = ['rows' => [], 'unassigned' => []];
$diaryDate = isset($_GET['booking_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $_GET['booking_date']) === 1
    ? (string) $_GET['booking_date']
    : date('Y-m-d');
$bookingDate = $diaryDate;
$driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
$resourceSchemaReady = table_exists($pdo, $driver, 'booking_resource_groups')
    && table_exists($pdo, $driver, 'booking_resources');
$reservationResourceReady = $resourceSchemaReady
    && column_exists($pdo, $driver, 'booking_reservations', 'resource_id');

// LA PESTAÑA LA MANDA QUIEN ACTÚA. Cada acción del panel -guardar un
// servicio, borrar un bloqueo- recarga la vista entera en `#main-content`, así
// que si nadie dice en qué pestaña estaba el usuario, el panel vuelve a
// «Agenda» y parece que la acción no hizo nada: el servicio recién creado no
// se ve, el borrado tampoco. Las pestañas las conmuta Alpine sin ir al
// servidor, de modo que la URL puede estar desfasada: por eso manda el POST,
// que lleva la pestaña VIVA, y la URL queda de respaldo para los enlaces.
$bookingTab = strtolower(trim((string) ($_POST['booking_tab'] ?? $_GET['booking_tab'] ?? 'agenda')));
if (!in_array($bookingTab, ['agenda', 'diary', 'resources', 'services', 'settings', 'blocks'], true)) {
    $bookingTab = 'agenda';
}
$bookingSearch = trim((string) ($_GET['search'] ?? ''));
$bookingStatusFilter = strtolower(trim((string) ($_GET['status'] ?? '')));
if (!in_array($bookingStatusFilter, ['', 'pending', 'confirmed', 'rejected', 'completed', 'cancelled'], true)) {
    $bookingStatusFilter = '';
}
$bookingServiceFilter = max(0, (int) ($_GET['service_id'] ?? 0));
$bookingDateFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['date_from'] ?? '')) === 1 ? (string) $_GET['date_from'] : date('Y-m-d', strtotime('-7 days'));
$bookingDateTo = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['date_to'] ?? '')) === 1 ? (string) $_GET['date_to'] : '';
$bookingSort = strtolower(trim((string) ($_GET['sort'] ?? 'id_desc')));
$bookingAllowedSorts = ['id_desc', 'id_asc', 'date_asc', 'date_desc', 'status_asc', 'status_desc', 'client_asc', 'service_asc'];
if (!in_array($bookingSort, $bookingAllowedSorts, true)) {
    $bookingSort = 'id_desc';
}
$bookingPerPage = (int) ($_GET['per_page'] ?? 10);
if (!in_array($bookingPerPage, [10, 25, 50, 100], true)) {
    $bookingPerPage = 10;
}
$bookingPage = max(1, (int) ($_GET['page'] ?? 1));
$bookingColumns = [
    'fecha' => true,
    'cliente' => true,
    'servicio' => true,
    'recurso' => true,
    'estado' => true,
    'acciones' => true,
];

$bookingPanelAdminUrl = static function (array $params = []) use ($bookingDate, $bookingTab, $bookingSearch, $bookingStatusFilter, $bookingServiceFilter, $bookingDateFrom, $bookingDateTo, $bookingSort, $bookingPerPage, $bookingPage): string {
    $base = [
        'view' => 'booking_panel',
        'booking_tab' => $bookingTab,
        'booking_date' => $bookingDate,
        'search' => $bookingSearch,
        'status' => $bookingStatusFilter,
        'service_id' => $bookingServiceFilter,
        'date_from' => $bookingDateFrom,
        'date_to' => $bookingDateTo,
        'sort' => $bookingSort,
        'per_page' => $bookingPerPage,
        'page' => $bookingPage,
    ];
    foreach ($params as $key => $value) {
        $base[$key] = $value;
    }
    return 'admin.php?' . http_build_query($base);
};
$bookingPanelRouterUrl = static function (array $params = []) use ($bookingDate, $bookingTab, $bookingSearch, $bookingStatusFilter, $bookingServiceFilter, $bookingDateFrom, $bookingDateTo, $bookingSort, $bookingPerPage, $bookingPage): string {
    $base = [
        'view' => 'booking_panel',
        'booking_tab' => $bookingTab,
        'booking_date' => $bookingDate,
        'search' => $bookingSearch,
        'status' => $bookingStatusFilter,
        'service_id' => $bookingServiceFilter,
        'date_from' => $bookingDateFrom,
        'date_to' => $bookingDateTo,
        'sort' => $bookingSort,
        'per_page' => $bookingPerPage,
        'page' => $bookingPage,
    ];
    foreach ($params as $key => $value) {
        $base[$key] = $value;
    }
    return 'router.php?' . http_build_query($base);
};
$bookingPanelHtmxAttrs = static function (array $params = []) use ($bookingPanelAdminUrl, $bookingPanelRouterUrl): string {
    return 'hx-get="' . s($bookingPanelRouterUrl($params)) . '" hx-target="#main-content" hx-swap="innerHTML" href="' . s($bookingPanelAdminUrl($params)) . '"';
};

try {
    $bookingService = new \App\Application\Service\BookingService($pdo);
    $servicesResult = $bookingService->listServices(false);
    $services = (array) ($servicesResult['data']['items'] ?? []);

    $schedulesResult = $bookingService->listSchedules(false);
    $schedules = (array) ($schedulesResult['data']['items'] ?? []);
    $blocksResult = $bookingService->listBookingBlocks();
    $bookingBlocks = (array) ($blocksResult['data']['items'] ?? []);

    $appointmentsResult = $bookingService->listAppointments([
        'date_from' => $bookingDateFrom,
        'date_to' => $bookingDateTo,
        'status' => $bookingStatusFilter,
        'service_id' => $bookingServiceFilter,
        'q' => $bookingSearch,
        'sort' => $bookingSort,
        'limit' => $bookingPerPage,
        'page' => $bookingPage,
    ]);
    $appointments = (array) ($appointmentsResult['data']['items'] ?? []);
    $appointmentsTotal = (int) ($appointmentsResult['data']['total'] ?? count($appointments));
    $appointmentsPage = max(1, (int) ($appointmentsResult['data']['page'] ?? $bookingPage));
    $appointmentsPages = max(1, (int) ($appointmentsResult['data']['pages'] ?? 1));
} catch (Throwable $e) {
    $actionError = 'Error al cargar los datos de reservas.';
}

try {
    $profileManager = new \App\Booking\BookingProfileManager($pdo);
    $profilePayload = $profileManager->getProfilePayload();
    $capabilities = $profileManager->getCapabilitiesPayload();

    if (($profilePayload['profile'] ?? 'generic') === 'restaurant') {
        $resourceService = new \App\Booking\BookingResourceService($pdo);
        $resourceGroups = (array) (($resourceService->listGroups('restaurant', false)['data']['items'] ?? []));
        $resources = (array) (($resourceService->listResources('restaurant', false)['data']['items'] ?? []));
        $diary = (array) (($resourceService->fetchDiary($diaryDate, 'restaurant')['data'] ?? ['rows' => [], 'unassigned' => []]));
    }
} catch (Throwable $e) {
    if (!$actionError) {
        $actionError = 'Error al cargar la configuración avanzada de reservas.';
    }
}

$publicUrl = app_public_url('cita');
$daysMap = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];
$defaultSchedule = [
    'work_days' => '1,2,3,4,5',
    'start_time' => '09:00:00',
    'end_time' => '18:00:00',
    'timezone' => 'Europe/Madrid',
];
$defaultScheduleId = 0;
foreach ($schedules as $scheduleCandidate) {
    if (!empty($scheduleCandidate['is_default'])) {
        $defaultScheduleId = (int) ($scheduleCandidate['id'] ?? 0);
        $defaultSchedule = array_replace($defaultSchedule, $scheduleCandidate);
        break;
    }
}
if ($defaultScheduleId <= 0 && !empty($schedules[0]['id'])) {
    $defaultScheduleId = (int) $schedules[0]['id'];
    $defaultSchedule = array_replace($defaultSchedule, $schedules[0]);
}
$defaultScheduleDays = array_map('intval', explode(',', (string) $defaultSchedule['work_days']));
$isRestaurantProfile = ($profilePayload['profile'] ?? 'generic') === 'restaurant';
$activeCapabilities = (array) ($capabilities['active_capabilities'] ?? []);
$availableProfiles = (array) ($capabilities['profiles'] ?? []);
$restaurantTurnoverMinutes = 15;
if ($isRestaurantProfile) {
    try {
        $stmtTurnover = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = :key LIMIT 1");
        $stmtTurnover->execute([':key' => 'booking_restaurant_turnover_minutes']);
        $rawTurnover = $stmtTurnover->fetchColumn();
        if (is_string($rawTurnover) || is_numeric($rawTurnover)) {
            $restaurantTurnoverMinutes = max(0, min(120, (int) $rawTurnover));
        }
    } catch (Throwable) {
    }
}
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">
    <?php if ($actionOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?>">
            <p class="label-mono text-[10px] text-emerald-700" data-feedback-text="1"><?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?></p>
        </div>
    <?php elseif ($actionError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $actionError); ?>">
            <p class="label-mono text-[10px] text-red-700" data-feedback-text="1"><?php echo s((string) $actionError); ?></p>
        </div>
    <?php endif; ?>

    <?php if ($isRestaurantProfile && !$resourceSchemaReady): ?>
        <div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-amber-800">El perfil restaurant está activo, pero la capa de zonas/mesas aún no está desplegada en la base de datos. La agenda general sigue operativa.</p>
        </div>
    <?php endif; ?>

    <?php ob_start(); ?>
        <a href="<?php echo s($publicUrl); ?>" target="_blank" class="px-4 py-2 rounded-md border border-tertiary/50 text-tertiary bg-tertiary/10 font-display font-bold text-sm uppercase tracking-tight shadow-xs hover:bg-tertiary hover:text-white transition-all inline-flex items-center">
            <i data-core-icon="link" class="w-4 h-4 mr-2"></i> Ver Página Pública
        </a>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
        $moduleHeroKey = 'calendario';
        $moduleHeroTitle = 'Reservas Online';
        $moduleHeroDescription = 'Los huecos visibles ya son reservables. Gestiona bloqueos, citas y comunicaciones desde una única agenda.';
        $moduleHeroOnCanvas = true;
        include __DIR__ . '/partials/module_hero.php';
    ?>

    <section class="bg-surface rounded-2xl border border-secondary/10 p-4 md:p-5">
        <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4">
            <div class="flex items-start gap-3">
                <span class="inline-flex items-center px-2.5 py-1 rounded-full label-mono text-[10px] uppercase <?php echo ui_badge_skin_classes('neutral'); ?>">
                    Perfil: <?php echo s((string) ($profilePayload['profile'] ?? 'generic')); ?>
                </span>
            </div>

            <form hx-post="router.php?view=booking_panel&action=save_profile" hx-target="#main-content" hx-swap="innerHTML" class="flex flex-col md:flex-row gap-3 md:items-end lg:min-w-[360px]">
                <div class="flex-1">
                    <label class="label-mono text-[10px] text-secondary block mb-1">Modo operativo</label>
                    <select name="profile" class="<?php echo ui_field_classes('select'); ?>">
                        <?php foreach ($availableProfiles as $profileOption): ?>
                            <option value="<?php echo s((string) ($profileOption['code'] ?? 'generic')); ?>" <?php echo !empty($profileOption['is_active']) ? 'selected' : ''; ?>>
                                <?php echo s((string) ($profileOption['label'] ?? $profileOption['code'] ?? 'Perfil')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">
                    Guardar Perfil
                </button>
            </form>
        </div>
    </section>

    <div
        x-data="{
            tab: '<?php echo s($bookingTab); ?>',
            srvModal: false,
            groupModal: false,
            resourceModal: false,
            activeSrv: {},
            activeGroup: {},
            activeResource: {}
        }"
    >
        <div class="bg-surface rounded-lg border border-secondary/10 p-3 mb-6">
        <div class="flex flex-wrap border-b border-secondary/10 gap-6">
            <button @click="tab = 'agenda'" role="tab" :aria-selected="tab === 'agenda'" class="<?php echo ui_selectable_classes('tab'); ?> pb-2 font-display font-bold uppercase transition-all">Agenda</button>
            <?php if ($isRestaurantProfile && !empty($activeCapabilities['supports_diary'] ?? $capabilities['ui']['supports_diary'] ?? false)): ?>
                <button @click="tab = 'diary'" role="tab" :aria-selected="tab === 'diary'" class="<?php echo ui_selectable_classes('tab'); ?> pb-2 font-display font-bold uppercase transition-all">Diario</button>
            <?php endif; ?>
            <?php if ($isRestaurantProfile && !empty($activeCapabilities['resources'])): ?>
                <button @click="tab = 'resources'" role="tab" :aria-selected="tab === 'resources'" class="<?php echo ui_selectable_classes('tab'); ?> pb-2 font-display font-bold uppercase transition-all">Mesas y Zonas</button>
            <?php endif; ?>
            <button @click="tab = 'services'" role="tab" :aria-selected="tab === 'services'" class="<?php echo ui_selectable_classes('tab'); ?> pb-2 font-display font-bold uppercase transition-all">Servicios</button>
            <button @click="tab = 'blocks'" role="tab" :aria-selected="tab === 'blocks'" class="<?php echo ui_selectable_classes('tab'); ?> pb-2 font-display font-bold uppercase transition-all">Bloqueos</button>
            <button @click="tab = 'settings'" role="tab" :aria-selected="tab === 'settings'" class="<?php echo ui_selectable_classes('tab'); ?> pb-2 font-display font-bold uppercase transition-all">Ajustes Horarios</button>
        </div>
        </div>

        <section x-show="tab === 'agenda'" class="space-y-4">
            <?php if ($isRestaurantProfile): ?>
                <div class="bg-surface rounded-lg border border-secondary/10 px-4 py-3 flex flex-wrap items-center gap-3">
                    <span class="inline-flex items-center px-2.5 py-1 rounded-full label-mono text-[10px] uppercase <?php echo ui_badge_skin_classes('neutral'); ?>">
                        Buffer operativo: <?php echo (int) $restaurantTurnoverMinutes; ?> min
                    </span>
                    <span class="label-mono text-[10px] text-secondary">Los huecos ya se calculan con margen entre reservas y combinacion de mesas cuando hace falta.</span>
                </div>
            <?php endif; ?>
            <?php
            ob_start();
            ?>
            <div class="grid grid-cols-1 gap-3">
                <select name="status" data-core-select data-core-select-search="false" data-core-select-placeholder="Estado" class="<?php echo ui_field_classes('select'); ?>">
                    <option value="">Todos los estados</option>
                    <option value="pending" <?php echo $bookingStatusFilter === 'pending' ? 'selected' : ''; ?>>Solicitada</option>
                    <option value="confirmed" <?php echo $bookingStatusFilter === 'confirmed' ? 'selected' : ''; ?>>Reservada</option>
                    <option value="rejected" <?php echo $bookingStatusFilter === 'rejected' ? 'selected' : ''; ?>>Rechazada</option>
                    <option value="completed" <?php echo $bookingStatusFilter === 'completed' ? 'selected' : ''; ?>>Completada</option>
                    <option value="cancelled" <?php echo $bookingStatusFilter === 'cancelled' ? 'selected' : ''; ?>>Cancelada</option>
                </select>
                <select name="service_id" data-core-select data-core-select-placeholder="Servicio" class="<?php echo ui_field_classes('select'); ?>">
                    <option value="0">Todos los servicios</option>
                    <?php foreach ($services as $bookingServiceOption): ?>
                        <option value="<?php echo (int) ($bookingServiceOption['id'] ?? 0); ?>" <?php echo $bookingServiceFilter === (int) ($bookingServiceOption['id'] ?? 0) ? 'selected' : ''; ?>>
                            <?php echo s((string) ($bookingServiceOption['name'] ?? 'Servicio')); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="grid grid-cols-2 gap-3">
                    <input type="text" name="date_from" value="<?php echo s($bookingDateFrom); ?>" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" data-core-datepicker-placeholder="Desde" class="<?php echo ui_field_classes('text'); ?>">
                    <input type="text" name="date_to" value="<?php echo s($bookingDateTo); ?>" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" data-core-datepicker-placeholder="Hasta" class="<?php echo ui_field_classes('text'); ?>">
                </div>
            </div>
            <?php
            $coreListFilterControlsHtml = trim((string) ob_get_clean());
            ob_start();
            ?>
                            <?php if (!empty($appointments)): ?>
                                <?php foreach ($appointments as $apt):
                                    $statusColorMap = ['pending' => 'amber', 'confirmed' => 'indigo', 'rejected' => 'red', 'completed' => 'emerald', 'cancelled' => 'red'];
                                    $statusClass = ui_badge_classes($statusColorMap[$apt['status']] ?? 'slate', 'soft', 'sm');
                                    $aptDateTs = strtotime((string) ($apt['start_at'] ?? ''));
                                    $aptEndTs = strtotime((string) ($apt['end_at'] ?? ''));
                                    $aptDuration = ($aptDateTs !== false && $aptEndTs !== false && $aptEndTs > $aptDateTs)
                                        ? (int) round(($aptEndTs - $aptDateTs) / 60)
                                        : (int) ($apt['duration_minutes'] ?? 30);
                                ?>
                                    <tr data-core-list-row="<?php echo (int) ($apt['id'] ?? 0); ?>" class="group hover:bg-neutral/20 transition-colors <?php echo ($aptDateTs !== false && date('Y-m-d', $aptDateTs) < date('Y-m-d')) ? 'opacity-60' : ''; ?>">
                                        <td data-core-list-column="fecha" class="px-4 py-3">
                                            <?php if ($aptDateTs !== false): ?>
                                                <a href="admin.php?view=calendario&initial_date=<?php echo urlencode(date('Y-m-d', $aptDateTs)); ?>" hx-get="router.php?view=calendario&initial_date=<?php echo urlencode(date('Y-m-d', $aptDateTs)); ?>" hx-target="#main-content" hx-push-url="admin.php?view=calendario&initial_date=<?php echo urlencode(date('Y-m-d', $aptDateTs)); ?>" class="block text-left hover:text-tertiary" title="Abrir esta fecha en Calendario">
                                                    <p class="font-bold text-sm text-primary"><?php echo date('d/m/Y', $aptDateTs); ?></p>
                                                    <p class="label-mono text-[10px] text-tertiary"><i data-core-icon="clock" class="w-4 h-4"></i> <?php echo date('H:i', $aptDateTs); ?></p>
                                                </a>
                                            <?php else: ?>
                                                <p class="font-bold text-sm text-primary">---</p>
                                                <p class="label-mono text-[10px] text-tertiary">--:--</p>
                                            <?php endif; ?>
                                        </td>
                                        <td data-core-list-column="cliente" class="px-4 py-3">
                                            <?php
                                            $bookingContactType = (int) ($apt['client_id'] ?? 0) > 0 ? 'client' : ((int) ($apt['prospect_id'] ?? 0) > 0 ? 'prospect' : '');
                                            $bookingContactId = $bookingContactType === 'client' ? (int) $apt['client_id'] : ($bookingContactType === 'prospect' ? (int) $apt['prospect_id'] : 0);
                                            $bookingContactUrl = $bookingContactType === 'client'
                                                ? 'router.php?view=clientes&modo=detalle&id=' . $bookingContactId
                                                : ($bookingContactType === 'prospect' ? 'router.php?view=prospectos&modo=detalle&id=' . $bookingContactId : '');
                                            ?>
                                            <?php if ($bookingContactUrl !== ''): ?>
                                                <a href="<?php echo s($bookingContactUrl); ?>" hx-get="<?php echo s($bookingContactUrl); ?>" hx-target="#main-content" hx-push-url="<?php echo s(str_replace('router.php?', 'admin.php?', $bookingContactUrl)); ?>" class="font-bold text-sm text-primary hover:text-tertiary hover:underline" title="Abrir ficha vinculada" data-core-hover-card="1" data-hover-entity-type="<?php echo s($bookingContactType); ?>" data-hover-entity-id="<?php echo $bookingContactId; ?>"><?php echo s((string) ($apt[$bookingContactType . '_name'] ?? $apt['guest_name'] ?? '')); ?></a>
                                            <?php else: ?>
                                                <p class="font-bold text-sm text-primary"><?php echo s((string) ($apt['guest_name'] ?? '')); ?></p>
                                            <?php endif; ?>
                                            <p class="label-mono text-[9px] text-secondary"><?php echo s((string) ($apt['guest_email'] ?? '')); ?><?php echo !empty($apt['guest_phone']) ? ' · ' . s((string) $apt['guest_phone']) : ''; ?></p>
                                        </td>
                                        <td data-core-list-column="servicio" class="px-4 py-3">
                                            <p class="text-sm text-secondary"><?php echo s((string) ($apt['service_name'] ?? '')); ?></p>
                                            <p class="label-mono text-[9px] text-secondary"><?php echo $aptDuration; ?> min</p>
                                        </td>
                                        <?php if ($isRestaurantProfile): ?>
                                            <td data-core-list-column="recurso" class="px-4 py-3">
                                                <?php if ($reservationResourceReady): ?>
                                                    <form hx-post="<?php echo s($bookingPanelRouterUrl(['action' => 'assign_resource'])); ?>" hx-target="#main-content" hx-swap="innerHTML" class="flex items-center gap-2">
                                                        <input type="hidden" name="booking_tab" :value="tab">
                                                        <input type="hidden" name="legacy_appointment_id" value="<?php echo (int) ($apt['id'] ?? 0); ?>">
                                                        <select name="resource_id" class="<?php echo ui_field_classes('select', 'sm', 'auto'); ?> min-w-[180px]">
                                                            <option value="0">Sin asignar</option>
                                                            <?php foreach ($resources as $resource): ?>
                                                                <option value="<?php echo (int) ($resource['id'] ?? 0); ?>" <?php echo (int) ($apt['resource_id'] ?? 0) === (int) ($resource['id'] ?? 0) ? 'selected' : ''; ?>>
                                                                    <?php echo s((string) ($resource['name'] ?? 'Recurso')); ?>
                                                                    <?php echo !empty($resource['group_name']) ? ' · ' . s((string) $resource['group_name']) : ''; ?>
                                                                </option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                        <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Asignar</button>
                                                    </form>
                                                <?php else: ?>
                                                    <span class="label-mono text-[9px] text-secondary">Pendiente de migración</span>
                                                <?php endif; ?>
                                                <?php if (!empty($apt['resource_name'])): ?>
                                                    <p class="label-mono text-[9px] text-tertiary mt-1"><?php echo s((string) $apt['resource_name']); ?><?php echo !empty($apt['resource_group_name']) ? ' · ' . s((string) $apt['resource_group_name']) : ''; ?></p>
                                                <?php endif; ?>
                                                <?php if (!empty($apt['resource_bundle_names'])): ?>
                                                    <p class="label-mono text-[9px] text-secondary mt-1">Bundle: <?php echo s(implode(' + ', (array) $apt['resource_bundle_names'])); ?></p>
                                                <?php endif; ?>
                                            </td>
                                        <?php endif; ?>
                                        <td data-core-list-column="estado" class="px-4 py-3">
                                            <span class="<?php echo $statusClass; ?> uppercase">
                                                <?php echo s(['pending' => 'SOLICITADA', 'confirmed' => 'RESERVADA', 'rejected' => 'RECHAZADA', 'completed' => 'COMPLETADA', 'cancelled' => 'CANCELADA'][(string) ($apt['status'] ?? 'pending')] ?? (string) ($apt['status'] ?? 'pending')); ?>
                                            </span>
                                        </td>
                                        <td data-core-list-column="acciones" class="px-4 py-3 text-right">
                                            <div data-core-list-actions="1" class="inline-flex items-center justify-end gap-1 opacity-100 transition-opacity duration-200 md:opacity-0 md:group-hover:opacity-100 md:group-focus-within:opacity-100">
                                                <?php if (($apt['status'] ?? '') === 'pending'): ?>
                                                    <span class="label-mono text-[9px] text-amber-700">Revisión histórica</span>
                                                <?php endif; ?>
                                                <?php if (in_array(($apt['status'] ?? ''), ['confirmed', 'pending'], true)): ?>
                                                    <details class="relative text-left">
                                                        <summary class="<?php echo ui_button_classes('secondary', 'sm', true); ?> cursor-pointer list-none" title="Configurar videollamada" aria-label="Configurar videollamada">
                                                            <svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 10 4.5-2.5v9L15 14"></path><rect x="3" y="6" width="12" height="12" rx="2"></rect></svg>
                                                        </summary>
                                                        <form hx-post="<?php echo s($bookingPanelRouterUrl(['action' => 'update_appointment'])); ?>" hx-target="#main-content" hx-swap="innerHTML" class="absolute right-0 z-10 mt-2 w-72 rounded-lg border border-secondary/20 bg-surface p-3 shadow-xl">
                                                            <input type="hidden" name="booking_tab" :value="tab">
                                                            <input type="hidden" name="id" value="<?php echo (int) ($apt['id'] ?? 0); ?>">
                                                            <label class="label-mono text-[9px] text-secondary block mb-1">Enlace de videollamada</label>
                                                            <input type="url" name="meeting_link" value="<?php echo s((string) ($apt['meeting_link'] ?? '')); ?>" placeholder="https://..." class="<?php echo ui_field_classes('text', 'sm'); ?>">
                                                            <label class="label-mono text-[9px] text-secondary block mt-2 mb-1">Canal</label>
                                                            <select name="meeting_channel" class="<?php echo ui_field_classes('select', 'sm'); ?>">
                                                                <option value="">Sin canal</option>
                                                                <?php foreach (['online' => 'Online', 'presencial' => 'Presencial', 'telefono' => 'Teléfono'] as $channelValue => $channelLabel): ?>
                                                                    <option value="<?php echo $channelValue; ?>" <?php echo (string) ($apt['meeting_channel'] ?? '') === $channelValue ? 'selected' : ''; ?>><?php echo $channelLabel; ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                            <button type="submit" class="<?php echo ui_button_classes('primary', 'sm'); ?> mt-2 w-full">Guardar videollamada</button>
                                                        </form>
                                                    </details>
                                                <?php endif; ?>
                                                <?php if (($apt['status'] ?? '') === 'confirmed'): ?>
                                                    <button type="button" data-booking-reschedule-open="1" data-booking-id="<?php echo (int) ($apt['id'] ?? 0); ?>" data-booking-start="<?php echo s($aptDateTs !== false ? date('Y-m-d\\TH:i', $aptDateTs) : ''); ?>" data-booking-name="<?php echo s((string) ($apt['guest_name'] ?? '')); ?>" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Cambiar cita y avisar al cliente" aria-label="Cambiar cita y avisar al cliente"><i data-core-icon="calendar" class="h-4 w-4"></i></button>
                                                <?php endif; ?>
                                                <?php if (($apt['status'] ?? '') === 'confirmed'): ?>
                                                    <form hx-post="<?php echo s($bookingPanelRouterUrl(['action' => 'update_appointment'])); ?>" hx-target="#main-content" class="inline" hx-confirm="¿Cancelar esta cita?">
                                                        <input type="hidden" name="booking_tab" :value="tab">
                                                        <input type="hidden" name="id" value="<?php echo (int) ($apt['legacy_appointment_id'] ?? $apt['id'] ?? 0); ?>">
                                                        <input type="hidden" name="status" value="cancelled">
                                                        <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Cancelar reserva y avisar al cliente" aria-label="Cancelar reserva y avisar al cliente">
                                                            <svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m18 6-12 12"></path><path d="m6 6 12 12"></path></svg>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                                <?php if (($apt['status'] ?? '') === 'confirmed'): ?>
                                                    <form hx-post="<?php echo s($bookingPanelRouterUrl(['action' => 'update_appointment'])); ?>" hx-target="#main-content" class="inline">
                                                        <input type="hidden" name="booking_tab" :value="tab">
                                                        <input type="hidden" name="id" value="<?php echo (int) ($apt['legacy_appointment_id'] ?? $apt['id'] ?? 0); ?>">
                                                        <input type="hidden" name="status" value="completed">
                                                        <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Completar" aria-label="Completar">
                                                            <svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 6v6l4 2"></path><circle cx="12" cy="12" r="9"></circle></svg>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                                <?php if (in_array(($apt['status'] ?? ''), ['pending', 'rejected', 'completed', 'cancelled'], true)): ?>
                                                    <form hx-post="<?php echo s($bookingPanelRouterUrl(['action' => 'delete_appointment'])); ?>" hx-target="#main-content" class="inline" hx-confirm="¿Eliminar definitivamente esta cita? Esta acción no envía ningún correo.">
                                                        <input type="hidden" name="booking_tab" :value="tab">
                                                        <input type="hidden" name="id" value="<?php echo (int) ($apt['id'] ?? 0); ?>">
                                                        <input type="hidden" name="reservation_id" value="<?php echo (int) ($apt['reservation_id'] ?? 0); ?>">
                                                        <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" title="Eliminar cita" aria-label="Eliminar cita"><i data-core-icon="trash" class="h-4 w-4"></i></button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
            <?php
            $coreListRowsHtml = trim((string) ob_get_clean());
            $bookingColumnsDefinition = [
                new ListColumn('fecha', 'Fecha y hora', static fn(array $row): string => '', headerClass: 'px-4 py-4 label-mono text-secondary w-32', sortValues: ['asc' => 'date_asc', 'desc' => 'date_desc']),
                new ListColumn('cliente', 'Cliente', static fn(array $row): string => '', headerClass: 'px-4 py-4 label-mono text-secondary', sortValues: ['asc' => 'client_asc']),
                new ListColumn('servicio', 'Servicio', static fn(array $row): string => '', headerClass: 'px-4 py-4 label-mono text-secondary', sortValues: ['asc' => 'service_asc']),
            ];
            if ($isRestaurantProfile) {
                $bookingColumnsDefinition[] = new ListColumn('recurso', 'Mesa / Recurso', static fn(array $row): string => '', headerClass: 'px-4 py-4 label-mono text-secondary');
            }
            $bookingColumnsDefinition[] = new ListColumn('estado', 'Estado', static fn(array $row): string => '', headerClass: 'px-4 py-4 label-mono text-secondary', sortValues: ['asc' => 'status_asc', 'desc' => 'status_desc']);
            $bookingColumnsDefinition[] = new ListColumn('acciones', 'Acciones', static fn(array $row): string => '', align: 'right', headerClass: 'px-4 py-4 label-mono text-secondary');

            $bookingServiceOptions = ['0' => 'Todos los servicios'];
            foreach ($services as $bookingServiceOption) {
                $bookingServiceOptions[(string) ((int) ($bookingServiceOption['id'] ?? 0))] = (string) ($bookingServiceOption['name'] ?? 'Servicio');
            }
            $coreListDefinition = new ListDefinition(
                'agenda',
                'Agenda de reservas',
                $bookingColumnsDefinition,
                [
                    new ListFilter('status', 'Estado', 'select', ['' => 'Todos', 'pending' => 'Solicitada', 'confirmed' => 'Reservada', 'rejected' => 'Rechazada', 'completed' => 'Completada', 'cancelled' => 'Cancelada']),
                    new ListFilter('service_id', 'Servicio', 'select', $bookingServiceOptions),
                    new ListFilter('date_from', 'Desde', 'date'),
                    new ListFilter('date_to', 'Hasta', 'date'),
                ],
                search: ListSearch::server('search', 'Buscar cliente, email, teléfono o servicio...', ['guest_name', 'guest_email', 'guest_phone', 'service_name']),
                sort: new ListSort([
                    'id_desc' => 'ID desc',
                    'id_asc' => 'ID asc',
                    'date_asc' => 'Fecha asc',
                    'date_desc' => 'Fecha desc',
                    'status_asc' => 'Estado asc',
                    'status_desc' => 'Estado desc',
                    'client_asc' => 'Cliente',
                    'service_asc' => 'Servicio',
                ], 'id_desc'),
                pagination: ListPagination::paged([10, 25, 50, 100], 10),
                navigation: new ListNavigation(
                    'router.php?view=booking_panel&booking_tab=agenda&booking_date=' . rawurlencode($bookingDate),
                    'admin.php?view=booking_panel&booking_tab=agenda&booking_date=' . rawurlencode($bookingDate)
                ),
                surface: new ListSurface('agenda', 'booking-grid-columns-v2', contractVersion: 'v2')
            );
            $coreListState = new ListState(
                search: $bookingSearch,
                filters: [
                    'status' => $bookingStatusFilter,
                    'service_id' => $bookingServiceFilter,
                    'date_from' => $bookingDateFrom,
                    'date_to' => $bookingDateTo,
                ],
                sort: $bookingSort,
                page: $appointmentsPage,
                perPage: $bookingPerPage
            );
            $coreListResult = new ListResult($appointments, $appointmentsTotal, 'No hay citas con los filtros actuales.');
            // CRMUI-040: columnas flexibles (fecha con w-32 fija); ancho de confort reducido de 1000 a 760px.
            $coreListTableClass = 'w-full min-w-[760px] text-left border-collapse';
            include __DIR__ . '/partials/core_list_complete.php';
            ?>
        </section>

        <div id="booking-reschedule-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
            <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
            <div class="core-pines-modal__frame">
                <section role="dialog" aria-modal="true" aria-labelledby="booking-reschedule-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                    <header class="core-pines-modal__header">
                        <div><p class="label-mono text-[10px] text-secondary">AGENDA</p><h2 id="booking-reschedule-modal-title" class="font-display text-lg font-bold text-primary">Cambiar cita</h2></div>
                        <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar cambio de cita">×</button>
                    </header>
                    <form hx-post="<?php echo s($bookingPanelRouterUrl(['action' => 'move_appointment'])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-on::after-request="if (event.detail.successful) window.CorePines.closeModal('booking-reschedule-modal')" class="core-pines-modal__form">
                        <input type="hidden" name="booking_tab" :value="tab">
                        <input type="hidden" name="id" value="" data-booking-reschedule-id>
                        <p class="text-sm text-secondary" data-booking-reschedule-copy>El cliente recibirá el nuevo día y hora por correo.</p>
                        <label class="block"><span class="label-mono text-[10px] text-secondary">NUEVA FECHA Y HORA</span><input type="datetime-local" name="start_at" required data-booking-reschedule-start class="<?php echo ui_field_classes('text'); ?> mt-1"></label>
                        <footer class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button><button type="submit" class="core-pines-modal__primary-action <?php echo ui_button_classes('primary', 'md'); ?>">Guardar y avisar</button></footer>
                    </form>
                </section>
            </div>
        </div>
        <script>
        (() => {
            const root = document.querySelector('[data-core-list="agenda"]');
            const modal = document.getElementById('booking-reschedule-modal');
            if (!root || !modal || root.dataset.bookingRescheduleMounted === '1') return;
            root.dataset.bookingRescheduleMounted = '1';
            root.addEventListener('click', (event) => {
                const trigger = event.target.closest('[data-booking-reschedule-open]');
                if (!(trigger instanceof HTMLElement)) return;
                event.preventDefault();
                const id = String(trigger.dataset.bookingId || '');
                const start = String(trigger.dataset.bookingStart || '');
                if (id === '' || start === '' || !window.CorePines?.openModal) return;
                modal.querySelector('[data-booking-reschedule-id]').value = id;
                modal.querySelector('[data-booking-reschedule-start]').value = start;
                const copy = modal.querySelector('[data-booking-reschedule-copy]');
                if (copy) copy.textContent = `El cliente ${trigger.dataset.bookingName || ''} recibirá el nuevo día y hora por correo.`;
                window.CorePines.openModal(modal, { initialFocus: '[data-booking-reschedule-start]' });
            });
        })();
        </script>

        <?php if ($isRestaurantProfile): ?>
            <section x-show="tab === 'diary'" style="display: none;" class="space-y-4">
                <div class="bg-surface rounded-lg border border-secondary/10 p-5">
                    <div class="flex flex-col lg:flex-row lg:items-end lg:justify-between gap-4">
                        <form
                            class="flex flex-col md:flex-row gap-3 md:items-end"
                            hx-get="router.php"
                            hx-target="#main-content"
                            hx-swap="innerHTML"
                            method="get"
                            action="admin.php"
                        >
                            <input type="hidden" name="view" value="booking_panel">
                            <input type="hidden" name="booking_tab" value="diary">
                            <div>
                                <label class="label-mono text-[10px] text-secondary block mb-1">Fecha del diario</label>
                                <input type="text" name="booking_date" value="<?php echo s($diaryDate); ?>" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-presets="today,+1d,+7d,clear" data-core-datepicker-placeholder="Selecciona fecha" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?php echo ui_field_classes('text'); ?>">
                            </div>
                            <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Ver Diario</button>
                        </form>
                        <div class="flex flex-wrap items-center gap-3">
                            <span class="inline-flex items-center px-2.5 py-1 rounded-full label-mono text-[10px] uppercase <?php echo ui_badge_skin_classes('neutral'); ?>">
                                Buffer operativo: <?php echo (int) $restaurantTurnoverMinutes; ?> min
                            </span>
                            <span class="label-mono text-[10px] text-secondary">Las mesas en bundle quedan bloqueadas juntas para evitar solapes.</span>
                        </div>
                    </div>
                </div>

                <?php if (!$reservationResourceReady): ?>
                    <div class="bg-surface rounded-lg border border-dashed border-secondary/20 p-10 text-center">
                        <p class="label-mono text-[10px] text-secondary">El diario por mesas se activará cuando exista la columna `booking_reservations.resource_id`.</p>
                    </div>
                <?php else: ?>
                    <?php if (!empty($diary['unassigned'])): ?>
                        <div class="bg-amber-500/10 border border-amber-500/30 rounded-lg p-4">
                            <p class="font-display font-bold text-amber-800 uppercase tracking-tight mb-3">Reservas sin mesa asignada</p>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <?php foreach ((array) $diary['unassigned'] as $reservation): ?>
                                    <article class="rounded-lg border border-amber-500/20 bg-white/70 p-3">
                                        <p class="font-bold text-primary"><?php echo s((string) ($reservation['guest_name'] ?? 'Reserva')); ?></p>
                                        <p class="label-mono text-[10px] text-secondary"><?php echo s(substr((string) ($reservation['starts_at'] ?? ''), 11, 5)); ?> - <?php echo s(substr((string) ($reservation['ends_at'] ?? ''), 11, 5)); ?></p>
                                        <p class="text-xs text-secondary mt-1"><?php echo s((string) ($reservation['title'] ?? '')); ?></p>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
                        <?php if (empty($diary['rows'])): ?>
                            <div class="xl:col-span-2 bg-surface rounded-lg border border-dashed border-secondary/20 p-10 text-center">
                                <p class="label-mono text-[10px] text-secondary">No hay mesas o recursos configurados todavía.</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ((array) $diary['rows'] as $row): ?>
                                <?php
                                $resource = (array) ($row['resource'] ?? []);
                                $group = (array) ($row['group'] ?? []);
                                $reservations = (array) ($row['reservations'] ?? []);
                                ?>
                                <article class="bg-surface rounded-lg border border-secondary/10 p-5">
                                    <div class="flex items-start justify-between gap-4 mb-4">
                                        <div>
                                            <h3 class="font-display font-bold text-lg text-primary uppercase"><?php echo s((string) ($resource['name'] ?? 'Recurso')); ?></h3>
                                            <p class="label-mono text-[10px] text-secondary">
                                                <?php echo !empty($group['name']) ? s((string) $group['name']) . ' · ' : ''; ?>
                                                Capacidad <?php echo (int) ($resource['capacity'] ?? 0); ?>
                                            </p>
                                        </div>
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full label-mono text-[10px] uppercase <?php echo ui_badge_skin_classes('neutral'); ?>">
                                            <?php echo s((string) ($resource['status'] ?? 'available')); ?>
                                        </span>
                                    </div>
                                    <?php if (empty($reservations)): ?>
                                        <div class="rounded-md border border-dashed border-secondary/20 px-4 py-6 text-center">
                                            <p class="label-mono text-[10px] text-secondary">Sin reservas para este día.</p>
                                        </div>
                                    <?php else: ?>
                                        <div class="space-y-3">
                                            <?php foreach ($reservations as $reservation): ?>
                                                <div class="rounded-md border border-secondary/10 bg-neutral/30 px-4 py-3">
                                                    <div class="flex items-start justify-between gap-3">
                                                        <div>
                                                            <p class="font-bold text-primary"><?php echo s((string) ($reservation['guest_name'] ?? 'Reserva')); ?></p>
                                                            <p class="label-mono text-[10px] text-secondary"><?php echo s(substr((string) ($reservation['starts_at'] ?? ''), 11, 5)); ?> - <?php echo s(substr((string) ($reservation['ends_at'] ?? ''), 11, 5)); ?></p>
                                                        </div>
                                                        <span class="inline-flex px-2 py-0.5 rounded-xs label-mono text-[9px] uppercase <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo s((string) ($reservation['status'] ?? 'pending')); ?></span>
                                                    </div>
                                                    <?php if (!empty($reservation['title'])): ?>
                                                        <p class="text-xs text-secondary mt-2"><?php echo s((string) $reservation['title']); ?></p>
                                                    <?php endif; ?>
                                                    <?php if (!empty($reservation['resource_bundle_names'])): ?>
                                                        <p class="label-mono text-[9px] text-tertiary mt-2">Bundle: <?php echo s(implode(' + ', (array) $reservation['resource_bundle_names'])); ?></p>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </section>

            <section x-show="tab === 'resources'" style="display: none;" class="space-y-4">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
                    <div>
                        <p class="label-mono text-secondary">Restaurant Toolkit</p>
                        <h3 class="font-display font-bold text-primary uppercase tracking-tight">Mesas, zonas y recursos</h3>
                    </div>
                    <div class="flex gap-2">
                        <button type="button" @click="activeGroup = {id:0, profile_code:'restaurant', name:'', slug:'', color:'emerald', sort_order:100, is_active:1}; groupModal = true;" class="<?php echo ui_button_classes('secondary', 'md'); ?>">
                            + Zona
                        </button>
                        <button type="button" @click="activeResource = {id:0, profile_code:'restaurant', group_id:0, name:'', slug:'', capacity:2, status:'available', color:'emerald', sort_order:100, is_active:1}; resourceModal = true;" class="<?php echo ui_button_classes('primary', 'md'); ?>">
                            + Mesa / Recurso
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-1 xl:grid-cols-[320px_minmax(0,1fr)] gap-4">
                    <aside class="bg-surface rounded-lg border border-secondary/10 p-5">
                        <div class="flex items-center justify-between mb-4">
                            <p class="font-display font-bold text-primary uppercase tracking-tight">Zonas</p>
                            <span class="label-mono text-[10px] text-secondary"><?php echo count($resourceGroups); ?></span>
                        </div>
                        <div class="space-y-3">
                            <?php if (empty($resourceGroups)): ?>
                                <div class="rounded-md border border-dashed border-secondary/20 px-4 py-6 text-center">
                                    <p class="label-mono text-[10px] text-secondary">No hay zonas definidas.</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($resourceGroups as $group): ?>
                                    <article class="rounded-md border border-secondary/10 p-4">
                                        <div class="flex items-start justify-between gap-3">
                                            <div>
                                                <p class="font-bold text-primary"><?php echo s((string) ($group['name'] ?? 'Zona')); ?></p>
                                                <p class="label-mono text-[10px] text-secondary"><?php echo s((string) ($group['slug'] ?? '')); ?></p>
                                            </div>
                                            <div class="flex gap-2">
                                                <button type="button" @click='activeGroup = <?php echo json_encode($group, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>; groupModal = true;' class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Editar</button>
                                                <form hx-post="router.php?view=booking_panel&action=delete_group" hx-target="#main-content" hx-swap="innerHTML" class="inline" hx-confirm="¿Eliminar esta zona?">
                                                    <input type="hidden" name="booking_tab" :value="tab">
                                                    <input type="hidden" name="id" value="<?php echo (int) ($group['id'] ?? 0); ?>">
                                                    <button type="submit" class="<?php echo ui_button_classes('danger', 'sm'); ?>">Eliminar</button>
                                                </form>
                                            </div>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </aside>

                    <section class="bg-surface rounded-lg border border-secondary/10 p-5">
                        <div class="flex items-center justify-between mb-4">
                            <p class="font-display font-bold text-primary uppercase tracking-tight">Mesas / Recursos</p>
                            <span class="label-mono text-[10px] text-secondary"><?php echo count($resources); ?></span>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <?php if (empty($resources)): ?>
                                <div class="md:col-span-2 rounded-md border border-dashed border-secondary/20 px-4 py-10 text-center">
                                    <p class="label-mono text-[10px] text-secondary">Todavía no has creado mesas o recursos.</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($resources as $resource): ?>
                                    <article class="rounded-lg border border-secondary/10 p-4">
                                        <div class="flex items-start justify-between gap-3 mb-3">
                                            <div>
                                                <h4 class="font-bold text-primary"><?php echo s((string) ($resource['name'] ?? 'Recurso')); ?></h4>
                                                <p class="label-mono text-[10px] text-secondary">
                                                    <?php echo !empty($resource['group_name']) ? s((string) $resource['group_name']) . ' · ' : ''; ?>
                                                    Capacidad <?php echo (int) ($resource['capacity'] ?? 0); ?>
                                                </p>
                                            </div>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-xs label-mono text-[9px] uppercase <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo s((string) ($resource['status'] ?? 'available')); ?></span>
                                        </div>
                                        <div class="flex items-center justify-between pt-3 border-t border-secondary/10">
                                            <span class="label-mono text-[9px] text-secondary"><?php echo !empty($resource['is_active']) ? 'Activo' : 'Oculto'; ?></span>
                                            <div class="flex gap-2">
                                                <button type="button" @click='activeResource = <?php echo json_encode($resource, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>; resourceModal = true;' class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Editar</button>
                                                <form hx-post="router.php?view=booking_panel&action=delete_resource" hx-target="#main-content" hx-swap="innerHTML" class="inline" hx-confirm="¿Eliminar esta mesa/recurso?">
                                                    <input type="hidden" name="booking_tab" :value="tab">
                                                    <input type="hidden" name="id" value="<?php echo (int) ($resource['id'] ?? 0); ?>">
                                                    <button type="submit" class="<?php echo ui_button_classes('danger', 'sm'); ?>">Eliminar</button>
                                                </form>
                                            </div>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </section>
                </div>
            </section>
        <?php endif; ?>

        <section x-show="tab === 'blocks'" style="display: none;" class="space-y-4">
            <div class="bg-surface rounded-lg border border-secondary/10 p-5">
                <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-3 mb-5">
                    <div>
                        <p class="label-mono text-secondary">Disponibilidad</p>
                        <h3 class="font-display font-bold text-primary uppercase tracking-tight">Bloquear horas o días</h3>
                        <p class="text-xs text-secondary mt-1">Los huecos se pueden reservar directamente. Usa bloqueos solo para excepciones, vacaciones, reuniones internas o cierres puntuales.</p>
                    </div>
                    <a
                        hx-get="router.php?view=calendario"
                        hx-target="#main-content"
                        hx-swap="innerHTML"
                        hx-push-url="admin.php?view=calendario"
                        href="admin.php?view=calendario"
                        class="<?php echo ui_button_classes('secondary', 'sm'); ?>"
                    >Abrir calendario</a>
                </div>
                <form hx-post="router.php?view=booking_panel&action=create_block" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-12 gap-3 rounded-lg border border-secondary/10 bg-neutral/60 p-4">
                    <input type="hidden" name="booking_tab" :value="tab">
                    <div class="md:col-span-3">
                        <label class="label-mono text-[10px] text-secondary block mb-1">Motivo</label>
                        <input type="text" name="title" value="Bloqueo de citas" required class="<?php echo ui_field_classes('text'); ?>">
                    </div>
                    <div class="md:col-span-3">
                        <label class="label-mono text-[10px] text-secondary block mb-1">Inicio</label>
                        <input type="datetime-local" name="start_at" required class="<?php echo ui_field_classes('text'); ?>">
                    </div>
                    <div class="md:col-span-3">
                        <label class="label-mono text-[10px] text-secondary block mb-1">Fin</label>
                        <input type="datetime-local" name="end_at" required class="<?php echo ui_field_classes('text'); ?>">
                    </div>
                    <div class="md:col-span-3 flex flex-col justify-end gap-2">
                        <label class="inline-flex items-center gap-2 label-mono text-[10px] text-primary">
                            <input type="checkbox" name="all_day" value="1" class="<?php echo ui_field_classes('choice'); ?>">
                            Día completo / rango
                        </label>
                        <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?> w-full">Crear bloqueo</button>
                    </div>
                </form>
            </div>

            <div class="bg-surface rounded-lg border border-secondary/10 p-5">
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <p class="label-mono text-secondary">Excepciones activas</p>
                        <h3 class="font-display font-bold text-primary uppercase tracking-tight">Próximos bloqueos</h3>
                    </div>
                    <span class="label-mono text-[10px] text-secondary"><?php echo count($bookingBlocks); ?></span>
                </div>
                <?php if (empty($bookingBlocks)): ?>
                    <div class="rounded-md border border-dashed border-secondary/20 px-4 py-8 text-center">
                        <p class="label-mono text-[10px] text-secondary">No hay bloqueos futuros.</p>
                    </div>
                <?php else: ?>
                    <div class="space-y-2">
                        <?php foreach ($bookingBlocks as $block): ?>
                            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 rounded-md border border-secondary/10 px-4 py-3">
                                <div>
                                    <p class="font-bold text-sm text-primary"><?php echo s((string) ($block['title'] ?? 'Bloqueo de citas')); ?></p>
                                    <p class="label-mono text-[10px] text-secondary">
                                        <?php echo s(date('d/m/Y H:i', strtotime((string) ($block['start_at'] ?? '')))); ?>
                                        · <?php echo s(date('d/m/Y H:i', strtotime((string) ($block['end_at'] ?? '')))); ?>
                                        <?php echo !empty($block['all_day']) ? ' · Día completo' : ''; ?>
                                    </p>
                                </div>
                                <form hx-post="router.php?view=booking_panel&action=delete_block" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar este bloqueo?">
                                    <input type="hidden" name="booking_tab" :value="tab">
                                    <input type="hidden" name="id" value="<?php echo (int) ($block['id'] ?? 0); ?>">
                                    <button type="submit" class="<?php echo ui_button_classes('danger', 'sm'); ?>">Eliminar</button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <section x-show="tab === 'services'" style="display: none;" class="space-y-4">
            <div class="flex justify-end">
                <button @click="activeSrv = {id:0, name:'', description:'', duration_minutes:30, price:0, is_active:1, sort_order:100, schedule_id:<?php echo (int) $defaultScheduleId; ?>, meeting_channel:'', meeting_link:''}; srvModal = true;" class="<?php echo ui_button_classes('primary', 'md'); ?>">
                    + Añadir Servicio
                </button>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                <?php if (empty($services)): ?>
                    <div class="col-span-full p-10 border border-dashed border-secondary/20 rounded-lg text-center">
                        <p class="label-mono text-[10px] text-secondary">Aún no has añadido servicios ofertados.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($services as $srv): ?>
                        <article class="bg-surface rounded-lg border border-secondary/10 p-4 flex flex-col hover:border-tertiary/30 transition-colors <?php echo empty($srv['is_active']) ? 'opacity-60' : ''; ?>">
                            <div class="flex justify-between items-start mb-2">
                                <h3 class="font-bold text-primary leading-tight flex-1 mr-2"><?php echo s((string) ($srv['name'] ?? '')); ?></h3>
                                <p class="text-sm font-bold text-tertiary whitespace-nowrap"><?php echo number_format((float) ($srv['price'] ?? 0), 2); ?> €</p>
                            </div>
                            <p class="text-xs text-secondary mb-3 flex-1"><?php echo s((string) ($srv['description'] ?? '')); ?></p>
                            <div class="flex items-center justify-between mt-auto pt-3 border-t border-secondary/10">
                                <span class="label-mono text-[9px] text-secondary"><i data-core-icon="clock" class="w-4 h-4"></i> <?php echo (int) ($srv['duration_minutes'] ?? 0); ?> min · <?php echo s((string) ($srv['schedule_name'] ?? 'Horario general')); ?></span>
                                <div class="flex gap-2">
                                    <button type="button" @click="activeSrv = JSON.parse($el.dataset.srv); srvModal = true;" data-srv="<?php echo htmlspecialchars(json_encode($srv), ENT_QUOTES, 'UTF-8'); ?>" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Editar</button>
                                    <form hx-post="router.php?view=booking_panel&action=delete_service" hx-target="#main-content" class="inline" hx-confirm="¿Borrar este servicio?">
                                        <input type="hidden" name="booking_tab" :value="tab">
                                        <input type="hidden" name="id" value="<?php echo (int) ($srv['id'] ?? 0); ?>">
                                        <button type="submit" class="<?php echo ui_button_classes('danger', 'sm'); ?>">Eliminar</button>
                                    </form>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>

        <section x-show="tab === 'settings'" style="display: none;" class="bg-surface rounded-lg border border-secondary/10 p-6 max-w-5xl">
            <div class="space-y-5">
                <div>
                    <h3 class="font-display font-bold text-primary uppercase tracking-tight">Horarios de atención</h3>
                    <p class="text-xs text-secondary mt-1">Crea horarios nombrados y asígnalos desde cada servicio. El marcado como defecto se aplica a los servicios que aún no tengan uno asignado.</p>
                </div>

                <form hx-post="router.php?view=booking_panel&action=save_schedule" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-12 gap-3 rounded-lg border border-secondary/10 bg-neutral/60 p-4">
                    <input type="hidden" name="booking_tab" :value="tab">
                    <input type="hidden" name="id" value="0">
                    <div class="md:col-span-3">
                        <label class="label-mono text-[10px] text-secondary block mb-1">Nombre</label>
                        <input type="text" name="name" placeholder="Ej. Atención mañanas" required class="<?php echo ui_field_classes('text'); ?>">
                    </div>
                    <div class="md:col-span-3">
                        <label class="label-mono text-[10px] text-secondary block mb-1">Días</label>
                        <div class="flex flex-wrap gap-1.5">
                            <?php foreach ($daysMap as $num => $dayName): ?>
                                <label class="inline-flex items-center gap-1 text-[11px] text-primary">
                                    <input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" name="work_days[]" value="<?php echo $num; ?>" <?php echo in_array($num, $defaultScheduleDays, true) ? 'checked' : ''; ?>>
                                    <?php echo s(mb_substr($dayName, 0, 2)); ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="md:col-span-2">
                        <label class="label-mono text-[10px] text-secondary block mb-1">Inicio</label>
                        <input type="text" name="start_time" value="<?php echo s(substr((string) $defaultSchedule['start_time'], 0, 5)); ?>" required class="<?php echo ui_field_classes('text'); ?>">
                    </div>
                    <div class="md:col-span-2">
                        <label class="label-mono text-[10px] text-secondary block mb-1">Fin</label>
                        <input type="text" name="end_time" value="<?php echo s(substr((string) $defaultSchedule['end_time'], 0, 5)); ?>" required class="<?php echo ui_field_classes('text'); ?>">
                    </div>
                    <div class="md:col-span-2 flex items-end">
                        <input type="hidden" name="timezone" value="<?php echo s((string) $defaultSchedule['timezone']); ?>">
                        <input type="hidden" name="is_active" value="1">
                        <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?> w-full">Crear horario</button>
                    </div>
                </form>

                <div class="space-y-3">
                    <?php foreach ($schedules as $schedule): ?>
                        <?php $scheduleDays = array_map('intval', explode(',', (string) ($schedule['work_days'] ?? '1,2,3,4,5'))); ?>
                        <form hx-post="router.php?view=booking_panel&action=save_schedule" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-12 gap-3 rounded-lg border border-secondary/10 p-4">
                            <input type="hidden" name="booking_tab" :value="tab">
                            <input type="hidden" name="id" value="<?php echo (int) ($schedule['id'] ?? 0); ?>">
                            <div class="md:col-span-3">
                                <label class="label-mono text-[10px] text-secondary block mb-1">Nombre</label>
                                <input type="text" name="name" value="<?php echo s((string) ($schedule['name'] ?? 'Horario')); ?>" required class="<?php echo ui_field_classes('text'); ?>">
                            </div>
                            <div class="md:col-span-3">
                                <label class="label-mono text-[10px] text-secondary block mb-1">Días</label>
                                <div class="flex flex-wrap gap-1.5">
                                    <?php foreach ($daysMap as $num => $dayName): ?>
                                        <label class="inline-flex items-center gap-1 text-[11px] text-primary">
                                            <input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" name="work_days[]" value="<?php echo $num; ?>" <?php echo in_array($num, $scheduleDays, true) ? 'checked' : ''; ?>>
                                            <?php echo s(mb_substr($dayName, 0, 2)); ?>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="md:col-span-1">
                                <label class="label-mono text-[10px] text-secondary block mb-1">Inicio</label>
                                <input type="text" name="start_time" value="<?php echo s(substr((string) ($schedule['start_time'] ?? '09:00:00'), 0, 5)); ?>" required class="<?php echo ui_field_classes('text'); ?>">
                            </div>
                            <div class="md:col-span-1">
                                <label class="label-mono text-[10px] text-secondary block mb-1">Fin</label>
                                <input type="text" name="end_time" value="<?php echo s(substr((string) ($schedule['end_time'] ?? '18:00:00'), 0, 5)); ?>" required class="<?php echo ui_field_classes('text'); ?>">
                            </div>
                            <div class="md:col-span-2">
                                <label class="label-mono text-[10px] text-secondary block mb-1">Timezone</label>
                                <input type="text" name="timezone" value="<?php echo s((string) ($schedule['timezone'] ?? 'Europe/Madrid')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                            </div>
                            <div class="md:col-span-1 flex flex-col justify-end gap-1">
                                <label class="inline-flex items-center gap-1 label-mono text-[10px] text-primary">
                                    <input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" name="is_default" value="1" <?php echo !empty($schedule['is_default']) ? 'checked' : ''; ?>>
                                    Defecto
                                </label>
                                <label class="inline-flex items-center gap-1 label-mono text-[10px] text-primary">
                                    <input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" name="is_active" value="1" <?php echo !empty($schedule['is_active']) ? 'checked' : ''; ?>>
                                    Activo
                                </label>
                            </div>
                            <div class="md:col-span-1 flex items-end">
                                <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?> w-full">Guardar</button>
                            </div>
                        </form>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <div x-show="srvModal" @keydown.escape.window="srvModal = false" style="display: none;" class="fixed inset-0 bg-black/60 z-50 flex items-center justify-center backdrop-blur-xs p-4">
            <div class="bg-surface rounded-xl shadow-2xl w-full max-w-md border border-secondary/20 p-6">
                <div class="flex justify-between items-center mb-6">
                    <h3 class="font-display font-bold text-xl text-primary" x-text="activeSrv.id > 0 ? 'Editar Servicio' : 'Nuevo Servicio'"></h3>
                    <button @click="srvModal = false" class="text-secondary hover:text-primary"><i data-core-icon="x" class="w-5 h-5"></i></button>
                </div>
                <form hx-post="router.php?view=booking_panel&action=save_service" hx-target="#main-content" hx-swap="innerHTML" class="space-y-4">
                    <input type="hidden" name="booking_tab" :value="tab">
                    <input type="hidden" name="id" :value="activeSrv.id">
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Nombre del Servicio *</label>
                        <input type="text" name="name" x-model="activeSrv.name" required class="<?php echo ui_field_classes('text'); ?>">
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Descripción</label>
                        <textarea name="description" x-model="activeSrv.description" rows="3" class="<?php echo ui_field_classes('textarea'); ?>"></textarea>
                    </div>
                    <div>
                        <label class="label-mono text-[10px] text-secondary block mb-1">Horario asignado</label>
                        <select name="schedule_id" x-model="activeSrv.schedule_id" required class="<?php echo ui_field_classes('select'); ?>">
                            <?php foreach ($schedules as $schedule): ?>
                                <?php
                                // Los horarios inactivos siguen en la lista, marcados. Ocultarlos
                                // dejaba sin opcion al servicio que YA tenia uno asignado: el
                                // select se quedaba en blanco, `required` bloqueaba el envio y
                                // «Guardar» no hacia nada sin decir por que.
                                $scheduleInactivo = empty($schedule['is_active']);
                                ?>
                                <option value="<?php echo (int) ($schedule['id'] ?? 0); ?>">
                                    <?php echo s((string) ($schedule['name'] ?? 'Horario')); ?><?php echo !empty($schedule['is_default']) ? ' · defecto' : ''; ?><?php echo $scheduleInactivo ? ' · sin usar' : ''; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">Duración (minutos) *</label>
                            <input type="number" name="duration_minutes" x-model="activeSrv.duration_minutes" required min="5" step="5" class="<?php echo ui_field_classes('text'); ?>">
                        </div>
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">Precio (€)</label>
                            <input type="number" step="0.01" name="price" x-model="activeSrv.price" class="<?php echo ui_field_classes('text'); ?>">
                        </div>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">Canal predeterminado</label>
                            <select name="meeting_channel" x-model="activeSrv.meeting_channel" class="<?php echo ui_field_classes('select'); ?>">
                                <option value="">Sin canal</option>
                                <option value="online">Online</option>
                                <option value="presencial">Presencial</option>
                                <option value="telefono">Teléfono</option>
                            </select>
                        </div>
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">Enlace predeterminado</label>
                            <input type="url" name="meeting_link" x-model="activeSrv.meeting_link" placeholder="https://..." class="<?php echo ui_field_classes('text'); ?>">
                        </div>
                    </div>
                    <div class="flex items-center justify-between pt-2">
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" name="is_active" value="1" :checked="activeSrv.is_active == 1" class="<?php echo ui_field_classes('choice'); ?>">
                            <span class="label-mono text-[10px] text-primary">Disponible al público</span>
                        </label>
                        <div class="flex items-center gap-2">
                            <label class="label-mono text-[10px] text-secondary">Orden:</label>
                            <input type="number" name="sort_order" x-model="activeSrv.sort_order" class="<?php echo ui_field_classes('text', 'sm', 'auto'); ?> w-16 text-center">
                        </div>
                    </div>
                    <div class="flex justify-end gap-2 pt-4 border-t border-secondary/10">
                        <button type="button" @click="srvModal = false" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                        <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Guardar</button>
                    </div>
                </form>
            </div>
        </div>

        <?php if ($isRestaurantProfile): ?>
            <div x-show="groupModal" @keydown.escape.window="groupModal = false" style="display: none;" class="fixed inset-0 bg-black/60 z-50 flex items-center justify-center backdrop-blur-xs p-4">
                <div class="bg-surface rounded-xl shadow-2xl w-full max-w-md border border-secondary/20 p-6">
                    <div class="flex justify-between items-center mb-6">
                        <h3 class="font-display font-bold text-xl text-primary" x-text="activeGroup.id > 0 ? 'Editar Zona' : 'Nueva Zona'"></h3>
                        <button @click="groupModal = false" class="text-secondary hover:text-primary"><i data-core-icon="x" class="w-5 h-5"></i></button>
                    </div>
                    <form hx-post="router.php?view=booking_panel&action=save_group" hx-target="#main-content" hx-swap="innerHTML" class="space-y-4">
                        <input type="hidden" name="booking_tab" :value="tab">
                        <input type="hidden" name="id" :value="activeGroup.id">
                        <input type="hidden" name="profile_code" value="restaurant">
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">Nombre de zona *</label>
                            <input type="text" name="name" x-model="activeGroup.name" required class="<?php echo ui_field_classes('text'); ?>">
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="label-mono text-[10px] text-secondary block mb-1">Slug</label>
                                <input type="text" name="slug" x-model="activeGroup.slug" class="<?php echo ui_field_classes('text'); ?>">
                            </div>
                            <div>
                                <label class="label-mono text-[10px] text-secondary block mb-1">Color</label>
                                <input type="text" name="color" x-model="activeGroup.color" class="<?php echo ui_field_classes('text'); ?>">
                            </div>
                        </div>
                        <div class="flex items-center justify-between pt-2">
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" name="is_active" value="1" :checked="activeGroup.is_active == 1" class="<?php echo ui_field_classes('choice'); ?>">
                                <span class="label-mono text-[10px] text-primary">Zona visible</span>
                            </label>
                            <div class="flex items-center gap-2">
                                <label class="label-mono text-[10px] text-secondary">Orden:</label>
                                <input type="number" name="sort_order" x-model="activeGroup.sort_order" class="<?php echo ui_field_classes('text', 'sm', 'auto'); ?> w-16 text-center">
                            </div>
                        </div>
                        <div class="flex justify-end gap-2 pt-4 border-t border-secondary/10">
                            <button type="button" @click="groupModal = false" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                            <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Guardar</button>
                        </div>
                    </form>
                </div>
            </div>

            <div x-show="resourceModal" @keydown.escape.window="resourceModal = false" style="display: none;" class="fixed inset-0 bg-black/60 z-50 flex items-center justify-center backdrop-blur-xs p-4">
                <div class="bg-surface rounded-xl shadow-2xl w-full max-w-lg border border-secondary/20 p-6">
                    <div class="flex justify-between items-center mb-6">
                        <h3 class="font-display font-bold text-xl text-primary" x-text="activeResource.id > 0 ? 'Editar Mesa / Recurso' : 'Nueva Mesa / Recurso'"></h3>
                        <button @click="resourceModal = false" class="text-secondary hover:text-primary"><i data-core-icon="x" class="w-5 h-5"></i></button>
                    </div>
                    <form hx-post="router.php?view=booking_panel&action=save_resource" hx-target="#main-content" hx-swap="innerHTML" class="space-y-4">
                        <input type="hidden" name="booking_tab" :value="tab">
                        <input type="hidden" name="id" :value="activeResource.id">
                        <input type="hidden" name="profile_code" value="restaurant">
                        <div class="grid grid-cols-2 gap-4">
                            <div class="col-span-2">
                                <label class="label-mono text-[10px] text-secondary block mb-1">Nombre *</label>
                                <input type="text" name="name" x-model="activeResource.name" required class="<?php echo ui_field_classes('text'); ?>">
                            </div>
                            <div>
                                <label class="label-mono text-[10px] text-secondary block mb-1">Slug</label>
                                <input type="text" name="slug" x-model="activeResource.slug" class="<?php echo ui_field_classes('text'); ?>">
                            </div>
                            <div>
                                <label class="label-mono text-[10px] text-secondary block mb-1">Zona</label>
                                <select name="group_id" x-model="activeResource.group_id" class="<?php echo ui_field_classes('select'); ?>">
                                    <option value="0">Sin zona</option>
                                    <?php foreach ($resourceGroups as $group): ?>
                                        <option value="<?php echo (int) ($group['id'] ?? 0); ?>"><?php echo s((string) ($group['name'] ?? 'Zona')); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="label-mono text-[10px] text-secondary block mb-1">Capacidad</label>
                                <input type="number" min="1" name="capacity" x-model="activeResource.capacity" class="<?php echo ui_field_classes('text'); ?>">
                            </div>
                            <div>
                                <label class="label-mono text-[10px] text-secondary block mb-1">Estado</label>
                                <select name="status" x-model="activeResource.status" class="<?php echo ui_field_classes('select'); ?>">
                                    <option value="available">Disponible</option>
                                    <option value="busy">Ocupada</option>
                                    <option value="maintenance">Mantenimiento</option>
                                </select>
                            </div>
                            <div>
                                <label class="label-mono text-[10px] text-secondary block mb-1">Color</label>
                                <input type="text" name="color" x-model="activeResource.color" class="<?php echo ui_field_classes('text'); ?>">
                            </div>
                        </div>
                        <div class="flex items-center justify-between pt-2">
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" name="is_active" value="1" :checked="activeResource.is_active == 1" class="<?php echo ui_field_classes('choice'); ?>">
                                <span class="label-mono text-[10px] text-primary">Recurso visible</span>
                            </label>
                            <div class="flex items-center gap-2">
                                <label class="label-mono text-[10px] text-secondary">Orden:</label>
                                <input type="number" name="sort_order" x-model="activeResource.sort_order" class="<?php echo ui_field_classes('text', 'sm', 'auto'); ?> w-16 text-center">
                            </div>
                        </div>
                        <div class="flex justify-end gap-2 pt-4 border-t border-secondary/10">
                            <button type="button" @click="resourceModal = false" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                            <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Guardar</button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
<script>
(() => {
    const root = document.querySelector('[data-core-booking-grid-root], .animate-in.fade-in.slide-in-from-bottom-2');
    if (!root) return;

    if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
        window.requestAnimationFrame(() => window.CoreSelect.mount(root));
    }
    if (window.CoreDatepicker && typeof window.CoreDatepicker.mount === 'function') {
        window.requestAnimationFrame(() => window.CoreDatepicker.mount(root));
    }

})();
</script>
