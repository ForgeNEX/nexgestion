<?php
use App\UI\List\ListColumn;
use App\UI\List\ListAction;
use App\UI\List\ListDefinition;
use App\UI\List\ListFilter;
use App\UI\List\ListNavigation;
use App\UI\List\ListPagination;
use App\UI\List\ListResult;
use App\UI\List\ListSearch;
use App\UI\List\ListSort;
use App\UI\List\ListState;
use App\UI\List\ListSurface;

require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);
$sessionResult = isset($_SESSION['hospitality_ops_reservation_result']) && is_array($_SESSION['hospitality_ops_reservation_result'])
    ? $_SESSION['hospitality_ops_reservation_result']
    : [];
if ($sessionResult !== []) {
    unset($_SESSION['hospitality_ops_reservation_result']);
}
$result = is_array($module_action_result ?? null) && $module_action_result !== [] ? $module_action_result : $sessionResult;
$actionOk = ($result['ok'] ?? null) === true;
$actionError = (string) ($result['error'] ?? '');
$actionMessage = (string) ($result['message'] ?? '');
$reservationFormData = is_array($result['form_data'] ?? null) ? $result['form_data'] : [];
$baseAdminUrl = 'admin.php?view=hospitality_ops_estancias';
$baseRouteUrl = 'router.php?view=hospitality_ops_estancias';
$propertyId = hos_primary_property_id($pdo);
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$searchQuery = trim((string) ($_GET['q'] ?? ''));
$staysSortOptions = ['checkin_asc' => 'Próximas entradas', 'checkin_desc' => 'Entradas recientes', 'guest_asc' => 'Huésped'];
$staysSort = trim((string) ($_GET['sort'] ?? 'checkin_asc'));
if (!array_key_exists($staysSort, $staysSortOptions)) {
    $staysSort = 'checkin_asc';
}
$staysPage = max(1, (int) ($_GET['page'] ?? 1));
$staysPerPage = hos_core_list_size('per_page', [10, 25, 50], 10);
$openCreate = strtolower(trim((string) ($_GET['open_create'] ?? '')));
$openCreate = ($result['reopen_form'] ?? '') === 'stay' ? 'stay' : $openCreate;
$openEditId = (int) ($result['reopen_edit'] ?? ($_GET['open_edit'] ?? 0));
$openDetailId = (int) ($_POST['open_detail'] ?? ($_GET['open_detail'] ?? 0));
$prefillPropertyId = (int) ($_GET['prefill_property_id'] ?? 0);
$prefillUnitId = (int) ($_GET['prefill_unit_id'] ?? 0);
$prefillCheckin = trim((string) ($_GET['prefill_checkin'] ?? ''));
$prefillCheckout = trim((string) ($_GET['prefill_checkout'] ?? ''));
$prefillArrivalTime = trim((string) ($_GET['prefill_arrival_time'] ?? ''));
$prefillDepartureTime = trim((string) ($_GET['prefill_departure_time'] ?? ''));
$crmClients = hos_fetch_crm_clients($pdo, '', 250);
$units = hos_fetch_units($pdo, $propertyId);
$reservations = hos_fetch_reservations($pdo, [
    'property_id' => $propertyId,
    'status' => $statusFilter,
    'q' => $searchQuery,
]);
$staysList = hos_prepare_core_list_rows(
    $reservations,
    '',
    [],
    $staysSort,
    [
        'checkin_asc' => ['field' => 'checkin_date'],
        'checkin_desc' => ['field' => 'checkin_date', 'direction' => 'desc'],
        'guest_asc' => ['field' => 'guest_name'],
    ],
    $staysPage,
    $staysPerPage
);
$reservations = $staysList['rows'];
$staysPage = $staysList['page'];
$editReservation = $openEditId > 0 ? hos_fetch_reservation($pdo, $openEditId) : null;
$editReservationGuests = $editReservation ? hos_fetch_reservation_guests($pdo, (int) $editReservation['id']) : [];
$paymentLinks = $editReservation ? hos_fetch_payment_links($pdo, ['reservation_id' => (int) $editReservation['id']]) : [];
$defaultUnitId = (int) ($reservationFormData['unit_id'] ?? ($editReservation['unit_id'] ?? ($prefillUnitId > 0 ? $prefillUnitId : 0)));
$defaultCheckin = (string) ($reservationFormData['checkin_date'] ?? ($editReservation['checkin_date'] ?? ($prefillCheckin !== '' ? $prefillCheckin : date('Y-m-d'))));
$defaultCheckout = (string) ($reservationFormData['checkout_date'] ?? ($editReservation['checkout_date'] ?? ($prefillCheckout !== '' ? $prefillCheckout : date('Y-m-d', strtotime('+1 day')))));
$defaultArrivalTime = hos_parse_time((string) ($reservationFormData['arrival_time_expected'] ?? ($editReservation['arrival_time_expected'] ?? ($prefillArrivalTime !== '' ? $prefillArrivalTime : '08:00')))) ?? '08:00';
$defaultDepartureTime = hos_parse_time((string) ($reservationFormData['departure_time_expected'] ?? ($editReservation['departure_time_expected'] ?? ($prefillDepartureTime !== '' ? $prefillDepartureTime : '19:00')))) ?? '19:00';
$defaultClientId = (int) ($reservationFormData['client_id'] ?? ($editReservation['client_id'] ?? 0));
$defaultCompanionIds = is_array($reservationFormData['companion_client_ids'] ?? null)
    ? array_values(array_unique(array_filter(array_map('intval', $reservationFormData['companion_client_ids']), static fn(int $id): bool => $id > 0 && $id !== $defaultClientId)))
    : array_values(array_map(static fn(array $guest): int => (int) $guest['client_id'], array_filter($editReservationGuests, static fn(array $guest): bool => (int) ($guest['is_primary'] ?? 0) !== 1)));
$selectedGuestClients = hos_fetch_crm_clients_by_ids($pdo, array_merge([$defaultClientId], $defaultCompanionIds));
$crmClientsById = [];
foreach ($crmClients as $client) {
    $crmClientsById[(int) $client['id']] = $client;
}
foreach ($selectedGuestClients as $client) {
    $crmClientsById[(int) $client['id']] = $client;
}
$crmClients = array_values($crmClientsById);
$defaultGuestName = (string) ($reservationFormData['guest_name'] ?? ($editReservation['guest_name'] ?? ''));
$defaultGuestEmail = (string) ($reservationFormData['guest_email'] ?? ($editReservation['guest_email'] ?? ''));
$defaultGuestPhone = (string) ($reservationFormData['guest_phone'] ?? ($editReservation['guest_phone'] ?? ''));
$defaultGuestCount = count($defaultCompanionIds) + 1;
$defaultCompanionPayload = array_values(array_map(static fn(int $id): array => [
    'id' => $id,
    'name' => (string) ($crmClientsById[$id]['name'] ?? ('Cliente #' . $id)),
    'email' => (string) ($crmClientsById[$id]['email'] ?? ''),
    'dni' => (string) ($crmClientsById[$id]['dni'] ?? ''),
], $defaultCompanionIds));
$defaultStatus = (string) ($reservationFormData['status'] ?? ($editReservation['status'] ?? 'confirmed'));
$defaultNightlyRate = (string) ($reservationFormData['nightly_rate'] ?? ($editReservation['nightly_rate'] ?? ''));
$reservationStatusOptions = hos_reservation_status_options();
$editableReservationStatusOptions = $reservationStatusOptions;
if ($editReservation) {
    $currentReservationStatus = (string) ($editReservation['status'] ?? '');
    $editableReservationStatusOptions = array_filter(
        $reservationStatusOptions,
        static fn(string $label, string $value): bool => hos_reservation_transition_allowed($currentReservationStatus, $value),
        ARRAY_FILTER_USE_BOTH
    );
}
$paymentLinkStatusOptions = hos_payment_link_status_options();
$currentGroupId = isset($current_group_id) ? (int) $current_group_id : null;
$canViewAccessCode = isset($gestor_modulos)
    && $gestor_modulos->tienePermiso('hospitality_ops', 'hospitality_ops_estancias.ver_codigo_acceso', $currentGroupId);
$detailReservation = $openDetailId > 0 ? hos_fetch_reservation($pdo, $openDetailId) : null;
if ($detailReservation && (int) ($detailReservation['property_id'] ?? 0) !== $propertyId) {
    $detailReservation = null;
}
$detailAccessContext = null;
$detailTemplate = null;
$detailPreview = null;
$detailMessageText = '';
$detailWhatsappUrl = '';
if ($detailReservation && $canViewAccessCode) {
    $detailAccessContext = hos_resolve_reservation_access_context($pdo, (int) $detailReservation['id']);
    $detailTemplate = hos_find_message_template_for_event($pdo, $propertyId, 'checkin_ready');
    if ($detailTemplate) {
        $detailPreview = hos_preview_reservation_message($pdo, (int) $detailReservation['id'], (int) $detailTemplate['id']);
        if (($detailPreview['ok'] ?? false) === true) {
            $detailMessageText = trim((string) ($detailPreview['text'] ?? ''));
        }
    }
    if ($detailMessageText === '') {
        $detailMessageText = trim(sprintf(
            "Hola %s, tu estancia en %s (%s) es del %s al %s. Tu código de acceso es %s.",
            (string) ($detailReservation['guest_name'] ?? ''),
            (string) ($detailReservation['property_name'] ?? ''),
            (string) (($detailReservation['unit_code'] ?? '') . ' · ' . ($detailReservation['unit_name'] ?? '')),
            (string) ($detailReservation['checkin_date'] ?? ''),
            (string) ($detailReservation['checkout_date'] ?? ''),
            (string) ($detailAccessContext['door_code'] ?? '')
        ));
    }
    $whatsappDigits = preg_replace('/\D+/', '', (string) ($detailReservation['guest_phone'] ?? '')) ?: '';
    if (strlen($whatsappDigits) === 9) {
        $whatsappDigits = '34' . $whatsappDigits;
    }
    if (strlen($whatsappDigits) >= 10) {
        $detailWhatsappUrl = 'https://wa.me/' . rawurlencode($whatsappDigits) . '?text=' . rawurlencode($detailMessageText);
    }
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Reservas';
    $moduleHeroDescription = 'Gestión operativa de reservas y su calendario.';
    $moduleHeroSectionClass = 'mb-6';
    $hospitalitySectionActive = 'hospitality_ops_estancias';
    $hospitalitySectionItems = hos_module_navigation_items();
    ob_start();
    include __DIR__ . '/partials/section_actions.php';
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    include __DIR__ . '/../../../views/partials/module_hero.php';
    $hospitalitySubsectionActive = 'reservas-lista';
    $hospitalitySubsectionItems = [
        ['view' => 'hospitality_ops_estancias', 'key' => 'reservas-lista', 'label' => 'Listado de reservas', 'icon' => 'list'],
        ['view' => 'hospitality_ops_calendario', 'key' => 'reservas-calendario', 'label' => 'Calendario de reservas', 'icon' => 'calendar'],
    ];
    ob_start();
    include __DIR__ . '/partials/section_icon_actions.php';
    $hospitalitySubsectionActionsHtml = trim((string) ob_get_clean());
?>
<div class="mb-4"><?php echo $hospitalitySubsectionActionsHtml; ?></div>
<div id="hospitality-stays-root" class="space-y-6" data-core-select-engine="native">
    <?php if ($actionOk): ?><div data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($actionMessage ?: 'Operación ejecutada correctamente.'); ?>" class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-emerald-700"><?php echo s($actionMessage ?: 'Operación ejecutada correctamente.'); ?></p></div><?php elseif ($actionError !== ''): ?><div data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s($actionError); ?>" class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-red-700"><?php echo s($actionError); ?></p></div><?php endif; ?>

    <?php if ($openDetailId > 0 && !$detailReservation): ?>
        <div class="rounded-md border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-700">La reserva solicitada no existe en el alojamiento activo.</div>
    <?php elseif ($detailReservation): ?>
        <?php
        $detailClientId = (int) ($detailReservation['client_id'] ?? 0);
        $detailProfileAdminUrl = $detailClientId > 0 ? 'admin.php?view=clientes&modo=detalle&id=' . $detailClientId : '';
        $detailProfileRouteUrl = $detailClientId > 0 ? 'router.php?view=clientes&modo=detalle&id=' . $detailClientId : '';
        $detailReservationGuests = hos_fetch_reservation_guests($pdo, (int) $detailReservation['id']);
        $detailDoorCode = trim((string) ($detailAccessContext['door_code'] ?? ''));
        ?>
        <template id="hospitality-reservation-detail-template" data-hospitality-reservation-detail="1">
        <section class="overflow-hidden rounded-lg border border-secondary/10 bg-surface shadow-xs" aria-labelledby="hospitality-reservation-detail-title">
            <header class="flex flex-col gap-3 border-b border-secondary/10 bg-gradient-to-r from-tertiary/10 via-surface to-surface px-5 py-4 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <p class="label-mono text-[9px] text-tertiary">Ficha operativa · Reserva #<?php echo (int) $detailReservation['id']; ?></p>
                    <h2 id="hospitality-reservation-detail-title" class="mt-1 font-display text-2xl font-bold text-primary"><?php echo s((string) $detailReservation['guest_name']); ?></h2>
                    <p class="mt-1 text-sm text-secondary"><?php echo s((string) $detailReservation['unit_code'] . ' · ' . $detailReservation['unit_name'] . ' · ' . $detailReservation['checkin_date'] . ' → ' . $detailReservation['checkout_date']); ?></p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <?php if ($detailProfileAdminUrl !== ''): ?><a href="<?php echo s($detailProfileAdminUrl); ?>" hx-get="<?php echo s($detailProfileRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($detailProfileAdminUrl); ?>" class="rounded-md border border-secondary/20 bg-surface px-3 py-2 text-xs font-semibold text-primary">Abrir perfil CRM</a><?php endif; ?>
                    <a href="<?php echo s($baseAdminUrl); ?>" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="rounded-md border border-secondary/20 bg-surface px-3 py-2 text-xs text-primary">Volver a reservas</a>
                </div>
            </header>
            <div class="grid gap-4 p-5 lg:grid-cols-[minmax(0,1fr)_minmax(300px,.9fr)]">
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="rounded-md border border-secondary/10 bg-neutral/40 p-3"><p class="label-mono text-[9px] text-secondary">CONTACTO</p><p class="mt-1 text-sm text-primary"><?php echo s((string) (($detailReservation['guest_email'] ?? '') ?: 'Sin email')); ?></p><p class="mt-1 text-sm text-primary"><?php echo s((string) (($detailReservation['guest_phone'] ?? '') ?: 'Sin teléfono')); ?></p></div>
                    <div class="rounded-md border border-secondary/10 bg-neutral/40 p-3"><p class="label-mono text-[9px] text-secondary">ESTANCIA</p><p class="mt-1 text-sm text-primary"><?php echo s((string) $detailReservation['checkin_date'] . ' ' . (hos_parse_time((string) $detailReservation['arrival_time_expected']) ?? '')); ?> → <?php echo s((string) $detailReservation['checkout_date'] . ' ' . (hos_parse_time((string) $detailReservation['departure_time_expected']) ?? '')); ?></p><p class="mt-1 text-sm text-primary"><?php echo (int) ($detailReservation['adults'] ?? 1); ?> huésped(es)</p></div>
                    <div class="rounded-md border border-secondary/10 bg-neutral/40 p-3 sm:col-span-2"><p class="label-mono text-[9px] text-secondary">HUÉSPEDES CRM</p><?php if ($detailReservationGuests !== []): ?><ul class="mt-1 space-y-1 text-sm text-primary"><?php foreach ($detailReservationGuests as $guest): ?><li><?php echo (int) ($guest['is_primary'] ?? 0) === 1 ? 'Principal · ' : 'Acompañante · '; ?><?php echo s((string) $guest['name']); ?></li><?php endforeach; ?></ul><?php else: ?><p class="mt-1 text-sm text-primary"><?php echo s((string) (($detailReservation['crm_client_name'] ?? '') ?: 'Sin perfil CRM vinculado')); ?></p><?php endif; ?></div>
                </div>
                <aside class="rounded-lg border border-tertiary/20 bg-tertiary/5 p-4">
                    <p class="label-mono text-[9px] text-tertiary">ACCESO TTLOCK</p>
                    <?php if (!$canViewAccessCode): ?>
                        <p class="mt-2 text-sm font-semibold text-primary">Código protegido</p>
                        <p class="mt-1 text-xs text-secondary">Necesitas el permiso granular <code>ver_codigo_acceso</code> para revelar, copiar o enviar este acceso.</p>
                    <?php elseif ($detailDoorCode === ''): ?>
                        <p class="mt-2 text-sm font-semibold text-primary">Acceso aún no disponible</p>
                        <p class="mt-1 text-xs text-secondary">Genera el acceso TTLock antes de enviar instrucciones al huésped.</p>
                    <?php else: ?>
                        <p class="mt-2 font-mono text-3xl font-bold tracking-[0.2em] text-primary"><?php echo s($detailDoorCode); ?></p>
                        <p class="mt-1 text-xs text-secondary">Mismo PIN para todas las cerraduras activas de este recorrido.</p>
                        <div class="mt-4 flex flex-wrap gap-2">
                            <button type="button" data-hospitality-copy="1" data-hospitality-copy-value="<?php echo s($detailDoorCode); ?>" class="rounded-md border border-tertiary/30 bg-surface px-3 py-2 text-xs font-semibold text-tertiary">Copiar PIN</button>
                            <button type="button" data-hospitality-copy="1" data-hospitality-copy-value="<?php echo s($detailMessageText); ?>" class="rounded-md border border-secondary/20 bg-surface px-3 py-2 text-xs text-primary">Copiar mensaje</button>
                            <?php if ($detailWhatsappUrl !== ''): ?><a href="<?php echo s($detailWhatsappUrl); ?>" target="_blank" rel="noopener noreferrer" class="rounded-md border border-emerald-500/30 bg-surface px-3 py-2 text-xs font-semibold text-emerald-700">Abrir WhatsApp</a><?php endif; ?>
                        </div>
                        <?php if ($detailTemplate): ?>
                            <form method="post" action="<?php echo s($baseRouteUrl . '&action=send_reservation_access_message'); ?>" hx-post="router.php?view=hospitality_ops_estancias&action=send_reservation_access_message" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&open_detail=' . (int) $detailReservation['id']); ?>" class="mt-3 flex flex-wrap gap-2">
                                <input type="hidden" name="reservation_id" value="<?php echo (int) $detailReservation['id']; ?>">
                                <input type="hidden" name="template_id" value="<?php echo (int) $detailTemplate['id']; ?>">
                                <input type="hidden" name="open_detail" value="<?php echo (int) $detailReservation['id']; ?>">
                                <button type="submit" class="rounded-md bg-tertiary px-3 py-2 text-xs font-semibold text-white">Enviar correo de acceso</button>
                            </form>
                            <p class="mt-2 text-[11px] text-secondary">Plantilla: <?php echo s((string) $detailTemplate['template_name']); ?>.</p>
                        <?php else: ?><p class="mt-3 text-xs text-amber-700">No hay plantilla activa de acceso para enviar por correo.</p><?php endif; ?>
                    <?php endif; ?>
                </aside>
            </div>
        </section>
        </template>
    <?php endif; ?>

    <?php if ($openCreate === 'stay' || $editReservation): ?>
    <section id="hospitality-reservation-workspace" data-hospitality-reservation-workspace="1" class="overflow-hidden rounded-lg border border-secondary/10 bg-surface shadow-xs">
        <header class="flex flex-col gap-3 border-b border-secondary/10 bg-gradient-to-r from-tertiary/10 via-surface to-surface px-5 py-4 sm:flex-row sm:items-start sm:justify-between">
            <div><p class="label-mono text-[9px] text-tertiary">Hospedaje · Reservas</p><h3 id="hospitality-stay-form-title" class="mt-1 text-2xl font-display font-bold text-primary"><?php echo $editReservation ? 'Editar reserva' : 'Nueva reserva'; ?></h3><p class="mt-1 text-sm text-secondary">Completa los datos a la izquierda y usa el calendario como apoyo visual.</p></div>
            <a href="<?php echo s($baseAdminUrl); ?>" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="rounded-md border border-secondary/20 bg-surface px-4 py-2 text-sm font-semibold text-primary">Volver a reservas</a>
        </header>
        <form method="post" action="<?php echo s($baseRouteUrl . '&action=' . ($editReservation ? 'update_reservation' : 'create_reservation')); ?>" hx-post="router.php?view=hospitality_ops_estancias&action=<?php echo $editReservation ? 'update_reservation' : 'create_reservation'; ?>" hx-target="#main-content" hx-swap="innerHTML" data-core-select-engine="native">
        <style>
            .hospitality-reservation-workspace-grid { display:grid; grid-template-columns:minmax(0,1fr); gap:1.25rem; align-items:start; }
            @media (min-width:1100px) { .hospitality-reservation-workspace-grid { grid-template-columns:minmax(0,1.05fr) minmax(420px,.95fr); } }
        </style>
        <div class="hospitality-reservation-workspace-grid p-5">
            <?php if ($editReservation): ?><input type="hidden" name="id" value="<?php echo (int) $editReservation['id']; ?>"><?php endif; ?>
            <div class="min-w-0 space-y-5">
            <div class="grid gap-4 md:grid-cols-2">
                <label class="grid gap-1 text-xs text-primary md:col-span-2"><span class="label-mono text-[9px] text-secondary">Habitación *</span><select name="unit_id" data-core-select required class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                    <option value="">Selecciona una habitación</option>
                    <?php foreach ($units as $unit): ?><option value="<?php echo (int) $unit['id']; ?>" data-capacity="<?php echo (int) ($unit['capacity_max'] ?? 1); ?>" <?php echo ($defaultUnitId === (int) $unit['id']) ? 'selected' : ''; ?>><?php echo s((string) $unit['unit_code'] . ' · ' . $unit['name']); ?></option><?php endforeach; ?>
                </select></label>
                <fieldset class="grid grid-cols-[minmax(0,1fr)_120px] gap-2">
                    <legend class="label-mono mb-1 text-[9px] text-secondary">Entrada *</legend>
                    <input type="text" name="checkin_date" aria-label="Fecha de entrada" required value="<?php echo s($defaultCheckin); ?>" data-core-datepicker data-core-datepicker-placeholder="Fecha" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                    <input type="time" name="arrival_time_expected" aria-label="Hora de entrada" value="<?php echo s($defaultArrivalTime); ?>" required class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                </fieldset>
                <fieldset class="grid grid-cols-[minmax(0,1fr)_120px] gap-2">
                    <legend class="label-mono mb-1 text-[9px] text-secondary">Salida *</legend>
                    <input type="text" name="checkout_date" aria-label="Fecha de salida" required value="<?php echo s($defaultCheckout); ?>" data-core-datepicker data-core-datepicker-placeholder="Fecha" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                    <input type="time" name="departure_time_expected" aria-label="Hora de salida" value="<?php echo s($defaultDepartureTime); ?>" required class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                </fieldset>
                <div class="md:col-span-2 grid gap-3 rounded-md border border-secondary/10 bg-neutral/40 p-4">
                    <div class="flex items-end gap-2">
                        <label class="grid min-w-0 flex-1 gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Huésped principal *</span><select id="hospitality-reservation-client" name="client_id" required data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Buscar por nombre, email o DNI/NIE" data-role="crm-client-select" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                            <option value="">Selecciona un huésped CRM</option>
                            <?php foreach ($crmClients as $client): ?><?php $clientIdentity = trim((string) ($client['dni'] ?? '')); ?><option value="<?php echo (int) $client['id']; ?>" data-name="<?php echo s((string) ($client['name'] ?? '')); ?>" data-email="<?php echo s((string) ($client['email'] ?? '')); ?>" data-phone="<?php echo s((string) ($client['phone'] ?? '')); ?>" data-dni="<?php echo s($clientIdentity); ?>" <?php echo $defaultClientId === (int) $client['id'] ? 'selected' : ''; ?>><?php echo s((string) $client['name'] . ($clientIdentity !== '' ? ' · DNI/NIE ' . $clientIdentity : (!empty($client['email']) ? ' · ' . $client['email'] : ''))); ?></option><?php endforeach; ?>
                        </select></label>
                        <a href="admin.php?view=clientes&modo=lista&open_create=1" data-client-contextual-launch="1" data-client-contextual-target="primary" data-client-contextual-url="router.php?view=clientes&modo=lista&open_create=1&contextual_create=1" class="shrink-0 rounded-md border border-tertiary/30 bg-tertiary/5 px-3 py-2 text-sm font-semibold text-tertiary">Crear huésped</a>
                    </div>
                    <div class="flex items-end gap-2">
                        <label class="grid min-w-0 flex-1 gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Acompañantes</span><input id="hospitality-reservation-companions" type="text" autocomplete="off" placeholder="Busca por nombre, email o DNI/NIE y añádelos" data-role="reservation-companion-input" data-initial-companions="<?php echo s((string) json_encode($defaultCompanionPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"></label>
                        <a href="admin.php?view=clientes&modo=lista&open_create=1" data-client-contextual-launch="1" data-client-contextual-target="companion" data-client-contextual-url="router.php?view=clientes&modo=lista&open_create=1&contextual_create=1" class="shrink-0 rounded-md border border-tertiary/30 bg-tertiary/5 px-3 py-2 text-sm font-semibold text-tertiary">Crear acompañante</a>
                    </div>
                    <div data-role="reservation-companion-fields"></div>
                    <input type="hidden" name="adults" value="<?php echo $defaultGuestCount; ?>" data-role="reservation-guest-count">
                    <p class="text-[11px] text-secondary" data-role="reservation-guest-summary">1 huésped registrado. El total se calcula desde el huésped principal y sus acompañantes.</p>
                </div>
            </div>
            <?php if (!$editReservation): ?><input type="hidden" name="status" value="confirmed"><?php endif; ?>
            <div class="rounded-md border border-secondary/10 bg-neutral/40 p-4">
                <p class="text-sm font-semibold text-primary">Datos de reserva</p>
                <p class="mt-1 text-xs text-secondary">El precio es opcional. Los datos de contacto proceden de la ficha CRM del huésped principal.</p>
                <div class="mt-4 grid gap-3 md:grid-cols-2">
                    <label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Precio por noche · opcional</span><input type="number" step="0.01" min="0" name="nightly_rate" value="<?php echo s($defaultNightlyRate); ?>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"></label>
                    <?php if ($editReservation): ?><label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Estado</span><select name="status" data-core-select class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                        <?php foreach ($editableReservationStatusOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $defaultStatus === $value ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?>
                    </select></label><?php endif; ?>
                </div>
            </div>
            </div>
            <?php
            $plannerFeedUrl = $baseRouteUrl . '&action=reservation_calendar_feed';
            $plannerInitialView = 'timeGridWeek';
            $plannerEditingReservationId = (int) ($editReservation['id'] ?? 0);
            $plannerDraftLabel = $editReservation ? 'Reserva en edición' : 'Nueva reserva';
            include __DIR__ . '/partials/reservation_planner.php';
            ?>
        </div>
        <div class="flex justify-end gap-3 border-t border-secondary/10 bg-neutral/30 px-5 py-4"><a href="<?php echo s($baseAdminUrl); ?>" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="rounded-md border border-secondary/20 bg-surface px-4 py-2 text-sm text-primary">Cancelar</a><button type="submit" class="rounded-md bg-tertiary px-4 py-2 text-sm font-semibold text-white"><?php echo $editReservation ? 'Guardar cambios' : 'Crear reserva'; ?></button></div>
        </form>
        <div id="hospitality-client-contextual-host" class="hidden" aria-hidden="true"></div>
    </section>

    <?php if ($editReservation): ?>
    <section class="rounded-lg border border-secondary/10 bg-surface p-4">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h3 class="font-display font-bold text-primary uppercase">Cobros y links</h3>
                <p class="mt-1 text-xs text-secondary">Base del PMS para señal, checkout del CRM o enlace manual externo.</p>
            </div>
        </div>
        <form method="post" action="<?php echo s($baseRouteUrl . '&action=create_payment_link'); ?>" hx-post="router.php?view=hospitality_ops_estancias&action=create_payment_link" hx-target="#main-content" hx-push-url="<?php echo s($baseAdminUrl . '&open_edit=' . (int) $editReservation['id']); ?>" class="mt-4 grid gap-3 md:grid-cols-3">
            <input type="hidden" name="reservation_id" value="<?php echo (int) $editReservation['id']; ?>">
            <select name="source_type" data-core-select data-core-select-search="false" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                <?php foreach (hos_payment_link_source_options() as $value => $label): ?><option value="<?php echo s($value); ?>"><?php echo s($label); ?></option><?php endforeach; ?>
            </select>
            <input type="text" name="link_label" required placeholder="Señal reserva / Pago final..." class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
            <input type="number" step="0.01" min="0" name="amount" required placeholder="Importe" value="<?php echo s((string) ($editReservation['balance_due_amount'] ?? $editReservation['total_amount'] ?? '')); ?>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
            <input type="text" name="payment_url" placeholder="URL manual si aplica" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
            <input type="text" name="currency" value="EUR" maxlength="8" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
            <select name="status" data-core-select data-core-select-search="false" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                <?php foreach (hos_payment_link_status_options() as $value => $label): ?><option value="<?php echo s($value); ?>"><?php echo s($label); ?></option><?php endforeach; ?>
            </select>
            <input type="text" name="expires_at" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" data-core-datepicker-placeholder="Caduca" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
            <input type="text" name="notes" placeholder="Notas internas" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm md:col-span-2">
            <button type="submit" class="rounded-md bg-tertiary px-4 py-2 text-sm font-semibold text-white">Crear link</button>
        </form>

        <?php ob_start(); ?>
                    <?php foreach ($paymentLinks as $link): ?>
                        <tr data-core-list-row data-core-list-row-key="<?php echo (int) ($link['id'] ?? 0); ?>" class="transition-colors hover:bg-neutral/50 focus-within:bg-neutral/50">
                            <td data-core-list-column="label" class="px-3 py-3"><?php echo s((string) $link['link_label']); ?></td>
                            <td data-core-list-column="type" class="px-3 py-3"><?php echo s(hos_payment_link_source_options()[(string) $link['source_type']] ?? (string) $link['source_type']); ?></td>
                            <td data-core-list-column="amount" class="px-3 py-3"><?php echo s(number_format((float) ($link['amount'] ?? 0), 2, ',', '.')); ?> <?php echo s((string) ($link['currency'] ?? 'EUR')); ?></td>
                            <td data-core-list-column="status" class="px-3 py-3"><?php echo s($paymentLinkStatusOptions[(string) $link['status']] ?? (string) $link['status']); ?></td>
                            <td data-core-list-column="link" class="px-3 py-3">
                                <?php if (!empty($link['payment_url'])): ?><a href="<?php echo s((string) $link['payment_url']); ?>" target="_blank" rel="noopener" class="text-tertiary underline">Abrir</a><?php else: ?><span class="text-secondary">Pendiente</span><?php endif; ?>
                            </td>
                            <td data-core-list-column="actions" class="px-3 py-3">
                                <?php foreach (['sent' => 'Enviar', 'paid' => 'Marcar pagado', 'cancelled' => 'Cancelar'] as $statusValue => $statusLabel): ?>
                                    <form method="post" action="<?php echo s($baseRouteUrl . '&action=update_payment_link_status'); ?>" hx-post="router.php?view=hospitality_ops_estancias&action=update_payment_link_status" hx-target="#main-content" hx-push-url="<?php echo s($baseAdminUrl . '&open_edit=' . (int) $editReservation['id']); ?>" class="inline">
                                        <input type="hidden" name="id" value="<?php echo (int) $link['id']; ?>">
                                        <input type="hidden" name="status" value="<?php echo s($statusValue); ?>">
                                        <button type="submit" class="mb-1 mr-1 rounded-md border border-secondary/20 px-2 py-1 text-xs text-primary"><?php echo s($statusLabel); ?></button>
                                    </form>
                                <?php endforeach; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
        <?php $coreListRowsHtml = trim((string) ob_get_clean()); ?>
        <?php
        $coreListFilterControlsHtml = '';
        $coreListDefinition = new ListDefinition(
            'hospitality-reservation-payment-links',
            'Cobros y links',
            [
                new ListColumn('label', 'Etiqueta', static fn(array $row): string => ''),
                new ListColumn('type', 'Tipo', static fn(array $row): string => ''),
                new ListColumn('amount', 'Importe', static fn(array $row): string => '', align: 'right'),
                new ListColumn('status', 'Estado', static fn(array $row): string => ''),
                new ListColumn('link', 'Link', static fn(array $row): string => ''),
                new ListColumn('actions', 'Acciones', static fn(array $row): string => '', align: 'right'),
            ],
            search: ListSearch::disabled('Los links pertenecen a la estancia abierta.'),
            sort: ListSort::disabled('El orden operativo de links lo define la consulta.'),
            pagination: ListPagination::disabled('La estancia abierta no pagina sus links.'),
            navigation: new ListNavigation($baseRouteUrl . '&open_edit=' . (int) $editReservation['id'], $baseAdminUrl . '&open_edit=' . (int) $editReservation['id']),
            surface: new ListSurface('hospitality-reservation-payment-links', 'hospitality_ops:estancias:payment-links:v2', contractVersion: 'v2')
        );
        $coreListState = new ListState();
        $coreListResult = new ListResult($paymentLinks, count($paymentLinks), 'Sin enlaces de pago todavía.');
        $coreListTableClass = 'min-w-[820px] w-full text-left border-collapse text-sm';
        include __DIR__ . '/../../../views/partials/core_list_complete.php';
        ?>
    </section>
    <?php endif; ?>
    <?php endif; ?>

    <?php if (!($openCreate === 'stay' || $editReservation)): ?>
    <div class="flex items-end justify-between gap-3 pt-2">
        <div><p class="label-mono text-[9px] text-tertiary">Registro</p><h2 class="mt-1 font-display text-xl font-bold text-primary">Reservas registradas</h2></div>
        <a href="<?php echo s($baseAdminUrl . '&open_create=stay'); ?>" hx-get="<?php echo s($baseRouteUrl . '&open_create=stay'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&open_create=stay'); ?>" class="rounded-md bg-tertiary px-4 py-2.5 text-sm font-semibold text-white transition hover:brightness-95 active:translate-y-px">Nueva reserva</a>
    </div>
    <?php ob_start(); ?>
        <label class="grid gap-1 text-xs text-primary"><span class="label-mono text-[9px] text-secondary">Estado</span><select name="status" data-core-select data-core-select-search="false" data-core-select-engine="native" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20 text-primary"><option value="">Todos los estados</option><?php foreach ($reservationStatusOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $statusFilter === $value ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select></label>
    <?php $coreListFilterControlsHtml = trim((string) ob_get_clean()); ?>

    <?php
    $coreListDefinition = new ListDefinition(
        'hospitality-stays',
        'Listado de estancias',
        [
            new ListColumn('guest', 'Huésped', static function (array $row) use ($baseAdminUrl, $baseRouteUrl): string {
                $clientId = (int) ($row['client_id'] ?? 0);
                $reservationId = (int) ($row['id'] ?? 0);
                $adminUrl = $clientId > 0 ? 'admin.php?view=clientes&modo=detalle&id=' . $clientId : $baseAdminUrl . '&open_detail=' . $reservationId;
                $routeUrl = $clientId > 0 ? 'router.php?view=clientes&modo=detalle&id=' . $clientId : $baseRouteUrl . '&open_detail=' . $reservationId;
                $html = '<div class="inline-flex items-center gap-1.5"><a href="' . \App\UI\List\CoreListRenderer::escape($adminUrl) . '" hx-get="' . \App\UI\List\CoreListRenderer::escape($routeUrl) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="' . \App\UI\List\CoreListRenderer::escape($adminUrl) . '" class="font-medium text-primary underline decoration-tertiary/30 underline-offset-4 hover:text-tertiary">' . \App\UI\List\CoreListRenderer::escape((string) ($row['guest_name'] ?? '')) . '</a>';
                if ($clientId > 0) {
                    $html .= '<button type="button" data-core-pines-tooltip="1" data-core-pines-tooltip-placement="top" data-tooltip-content="Abrir perfil CRM del huésped" aria-label="Información del perfil CRM" class="inline-flex h-5 w-5 items-center justify-center rounded-full border border-secondary/20 text-[10px] text-secondary hover:text-tertiary">i</button>';
                }
                return $html . '</div>';
            }),
            new ListColumn('crm', 'CRM', static fn(array $row): string => !empty($row['crm_client_name']) ? '<span class="text-primary">Cliente · ' . \App\UI\List\CoreListRenderer::escape((string) $row['crm_client_name']) . '</span>' : '<span class="text-secondary">Sin vincular</span>'),
            new ListColumn('unit', 'Habitación', static fn(array $row): string => \App\UI\List\CoreListRenderer::escape((string) ($row['unit_code'] ?? '') . ' · ' . (string) ($row['unit_name'] ?? ''))),
            ListColumn::text('checkin', 'Entrada', 'checkin_date'),
            ListColumn::text('checkout', 'Salida', 'checkout_date'),
            new ListColumn('status', 'Estado', static fn(array $row): string => \App\UI\List\CoreListRenderer::escape($reservationStatusOptions[(string) ($row['status'] ?? '')] ?? (string) ($row['status'] ?? ''))),
        ],
        filters: [
            new ListFilter('status', 'Estado', 'select', $reservationStatusOptions),
        ],
        rowActions: [
            new ListAction('detail', 'Ficha', attributes: static function (array $row) use ($baseAdminUrl, $baseRouteUrl): array {
                $id = (int) ($row['id'] ?? 0);
                $adminUrl = $baseAdminUrl . '&open_detail=' . $id;
                return ['href' => $adminUrl, 'hx-get' => $baseRouteUrl . '&open_detail=' . $id, 'hx-target' => '#main-content', 'hx-swap' => 'innerHTML', 'hx-push-url' => $adminUrl];
            }),
            new ListAction('edit', 'Editar', attributes: static function (array $row) use ($baseAdminUrl, $baseRouteUrl): array {
                $id = (int) ($row['id'] ?? 0);
                $adminUrl = $baseAdminUrl . '&open_edit=' . $id;
                return ['href' => $adminUrl, 'hx-get' => $baseRouteUrl . '&open_edit=' . $id, 'hx-target' => '#main-content', 'hx-swap' => 'innerHTML', 'hx-push-url' => $adminUrl];
            }),
            ListAction::post('provision-access', 'Generar acceso', static fn(array $row): array => ['action' => $baseRouteUrl . '&action=provision_access_bundle', 'hx-post' => 'router.php?view=hospitality_ops_estancias&action=provision_access_bundle', 'hx-target' => '#main-content', 'hx-confirm' => '¿Generar o reintentar el acceso en todas las cerraduras configuradas?'], static fn(array $row): array => ['reservation_id' => (int) ($row['id'] ?? 0)], static fn(array $row): bool => in_array((string) ($row['status'] ?? ''), ['confirmed', 'in_progress', 'checked_in'], true)),
            ListAction::post('checkin', 'Check-in', static fn(array $row): array => ['action' => $baseRouteUrl . '&action=complete_checkin', 'hx-post' => 'router.php?view=hospitality_ops_estancias&action=complete_checkin', 'hx-target' => '#main-content', 'hx-confirm' => '¿Marcar check-in realizado?'], static fn(array $row): array => ['id' => (int) ($row['id'] ?? 0)], static fn(array $row): bool => in_array((string) ($row['status'] ?? ''), ['confirmed', 'in_progress'], true)),
            ListAction::post('checkout', 'Check-out', static fn(array $row): array => ['action' => $baseRouteUrl . '&action=complete_checkout', 'hx-post' => 'router.php?view=hospitality_ops_estancias&action=complete_checkout', 'hx-target' => '#main-content', 'hx-confirm' => '¿Marcar check-out realizado?'], static fn(array $row): array => ['id' => (int) ($row['id'] ?? 0)], static fn(array $row): bool => in_array((string) ($row['status'] ?? ''), ['in_progress', 'checked_in'], true)),
            ListAction::post('cancel', 'Cancelar', static fn(array $row): array => ['action' => $baseRouteUrl . '&action=cancel_reservation', 'hx-post' => 'router.php?view=hospitality_ops_estancias&action=cancel_reservation', 'hx-target' => '#main-content', 'hx-confirm' => '¿Cancelar estancia?'], static fn(array $row): array => ['id' => (int) ($row['id'] ?? 0)], static fn(array $row): bool => in_array((string) ($row['status'] ?? ''), ['draft', 'pending_confirmation', 'confirmed', 'in_progress'], true), variant: 'danger'),
        ],
        search: ListSearch::server('q', 'Buscar huésped, unidad o CRM', ['guest_name', 'unit_code', 'property_name', 'crm_client_name']),
        sort: new ListSort($staysSortOptions, 'checkin_asc'),
        pagination: ListPagination::paged([10, 25, 50], 10),
        navigation: new ListNavigation($baseRouteUrl, $baseAdminUrl),
        surface: new ListSurface('hospitality-stays', 'hospitality_ops:estancias:v2', contractVersion: 'v2')
    );
    $coreListState = new ListState(
        search: $searchQuery,
        filters: ['status' => $statusFilter],
        sort: $staysSort,
        page: $staysPage,
        perPage: $staysPerPage
    );
    $coreListResult = new ListResult($reservations, $staysList['total'], 'No hay reservas que coincidan con la vista actual.');
    $coreListRowsMode = 'columns';
    $coreListTableClass = 'min-w-[1080px] w-full text-left border-collapse text-sm';
    include __DIR__ . '/../../../views/partials/core_list_complete.php';
    ?>
    <?php endif; ?>
</div>
<script data-fragment-script="hospitality-reservation-slideover">
(() => {
    const template = document.getElementById('hospitality-reservation-detail-template');
    if (!(template instanceof HTMLTemplateElement) || !window.CorePines?.openSlideover) return;
    const detail = template.content.firstElementChild;
    const title = detail?.querySelector('#hospitality-reservation-detail-title')?.textContent?.trim() || 'Ficha de reserva';
    window.CorePines.openSlideover({ title, html: template.innerHTML });
    const body = document.querySelector('#core-pines-slideover-root [data-core-pines-slideover-body="1"]');
    if (!(body instanceof HTMLElement)) return;
    window.CorePines.mountTooltips?.(body);
    if (window.htmx?.process) window.htmx.process(body);
    body.querySelectorAll('[data-hospitality-copy="1"]').forEach((trigger) => {
        trigger.addEventListener('click', async () => {
            const value = String(trigger.getAttribute('data-hospitality-copy-value') || '');
            if (!value) return;
            const label = trigger.textContent;
            try {
                await navigator.clipboard.writeText(value);
                trigger.textContent = 'Copiado';
            } catch (_) {
                trigger.textContent = 'No se pudo copiar';
            }
            window.setTimeout(() => { trigger.textContent = label; }, 1400);
        });
    });
})();
</script>
<script data-fragment-script="hospitality-reservation-access-copy">
(() => {
    const root = document.getElementById('hospitality-stays-root');
    if (!root || root.dataset.hospitalityAccessCopyBound === '1') return;
    root.dataset.hospitalityAccessCopyBound = '1';

    root.addEventListener('click', async (event) => {
        const trigger = event.target instanceof Element ? event.target.closest('[data-hospitality-copy="1"]') : null;
        if (!(trigger instanceof HTMLButtonElement)) return;
        const value = String(trigger.dataset.hospitalityCopyValue || '');
        if (!value) return;
        const label = trigger.textContent;
        try {
            await navigator.clipboard.writeText(value);
            trigger.textContent = 'Copiado';
            window.setTimeout(() => { trigger.textContent = label; }, 1400);
        } catch (_) {
            trigger.textContent = 'No se pudo copiar';
            window.setTimeout(() => { trigger.textContent = label; }, 1800);
        }
    });
})();
</script>
<?php if ($openCreate === 'stay' || $editReservation): ?>
<script data-fragment-script="hospitality-reservation-contextual-client">
(() => {
    const workspace = document.querySelector('[data-hospitality-reservation-workspace="1"]');
    if (!workspace || workspace.dataset.contextualClientBound === '1') return;
    workspace.dataset.contextualClientBound = '1';

    const host = workspace.querySelector('#hospitality-client-contextual-host');
    const clientSelect = workspace.querySelector('[data-role="crm-client-select"]');
    const companionInput = workspace.querySelector('[data-role="reservation-companion-input"]');
    const companionFields = workspace.querySelector('[data-role="reservation-companion-fields"]');
    const guestCount = workspace.querySelector('[data-role="reservation-guest-count"]');
    const guestSummary = workspace.querySelector('[data-role="reservation-guest-summary"]');
    const unitSelect = workspace.querySelector('select[name="unit_id"]');
    if (!host || !clientSelect || !companionInput || !companionFields || !guestCount || !guestSummary) return;

    let contextualTarget = 'primary';
    let companionTagify = null;
    const clientLabel = (client) => {
        const name = String(client.name || `Cliente #${client.id}`);
        const identity = String(client.dni || '');
        const email = String(client.email || '');
        return name + (identity ? ` · DNI/NIE ${identity}` : (email ? ` · ${email}` : ''));
    };
    const companionWhitelist = () => Array.from(clientSelect.options)
        .filter((option) => String(option.value || '') !== '')
        .map((option) => ({
            id: String(option.value),
            value: String(option.dataset.name || option.textContent || '').trim(),
            name: String(option.dataset.name || option.textContent || '').trim(),
            email: String(option.dataset.email || ''),
            dni: String(option.dataset.dni || ''),
            searchBy: [option.dataset.name, option.dataset.email, option.dataset.dni].filter(Boolean).join(' '),
        }));
    const companionIds = () => (companionTagify?.value || [])
        .map((tag) => String(tag?.id || ''))
        .filter((id) => /^\d+$/.test(id));
    const syncGuestCount = () => {
        const primaryId = String(window.CoreSelect?.getValue?.(clientSelect) || clientSelect.value || '');
        const uniqueCompanions = [...new Set(companionIds().filter((id) => id !== primaryId))];
        companionFields.innerHTML = '';
        uniqueCompanions.forEach((id) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'companion_client_ids[]';
            input.value = id;
            companionFields.appendChild(input);
        });
        const count = primaryId ? uniqueCompanions.length + 1 : uniqueCompanions.length;
        guestCount.value = String(count);
        const capacity = Number(unitSelect?.selectedOptions?.[0]?.dataset.capacity || 0);
        guestSummary.textContent = `${count} huésped${count === 1 ? '' : 'es'} registrado${count === 1 ? '' : 's'}`
            + (capacity > 0 ? ` · capacidad de la habitación: ${capacity}` : '')
            + (capacity > 0 && count > capacity ? ' · supera la capacidad' : '')
            + '. El total se calcula desde el huésped principal y sus acompañantes.';
    };
    const initCompanions = () => {
        if (!window.CoreTagify || companionTagify) return;
        companionTagify = window.CoreTagify.initInput(companionInput, {
            whitelist: companionWhitelist(),
            tagTextProp: 'name',
            maxTags: 100,
            dropdownEnabled: 1,
        });
        if (!companionTagify) return;
        companionTagify.settings.enforceWhitelist = true;
        let initial = [];
        try { initial = JSON.parse(String(companionInput.dataset.initialCompanions || '[]')); } catch (_) { initial = []; }
        if (Array.isArray(initial) && initial.length > 0) {
            companionTagify.addTags(initial.map((client) => ({
                id: String(client.id || ''), value: String(client.name || ''), name: String(client.name || ''),
                email: String(client.email || ''), dni: String(client.dni || ''),
                searchBy: [client.name, client.email, client.dni].filter(Boolean).join(' '),
            })));
        }
        companionTagify.on('change', syncGuestCount);
    };
    const addCompanion = (client) => {
        initCompanions();
        if (!companionTagify) return;
        const primaryId = String(window.CoreSelect?.getValue?.(clientSelect) || clientSelect.value || '');
        if (String(client.id) === primaryId) return;
        companionTagify.settings.whitelist = companionWhitelist();
        companionTagify.addTags([{ id: String(client.id), value: String(client.name), name: String(client.name), email: String(client.email || ''), dni: String(client.dni || ''), searchBy: [client.name, client.email, client.dni].filter(Boolean).join(' ') }]);
        syncGuestCount();
    };
    initCompanions();
    syncGuestCount();
    clientSelect.addEventListener('change', syncGuestCount);
    unitSelect?.addEventListener('change', syncGuestCount);

    workspace.querySelectorAll('[data-client-contextual-launch="1"]').forEach((launch) => launch.addEventListener('click', (event) => {
        if (!window.htmx) return;
        event.preventDefault();
        contextualTarget = String(launch.dataset.clientContextualTarget || 'primary');
        const existingTrigger = host.querySelector('#client-open-create');
        if (existingTrigger instanceof HTMLElement) {
            existingTrigger.click();
            return;
        }
        window.htmx.ajax('GET', String(launch.dataset.clientContextualUrl || ''), { target: host, swap: 'innerHTML' });
    }));

    workspace.addEventListener('crm:client-created', (event) => {
        const detail = event.detail || {};
        const clientId = String(detail.id || '');
        if (!/^\d+$/.test(clientId)) return;
        const client = { id: clientId, name: String(detail.name || `Cliente #${clientId}`), email: String(detail.email || ''), phone: String(detail.phone || ''), dni: String(detail.dni || '') };
        const label = clientLabel(client);
        let option = clientSelect.querySelector(`option[value="${clientId}"]`);
        if (!(option instanceof HTMLOptionElement)) {
            option = new Option(label, clientId, contextualTarget === 'primary', contextualTarget === 'primary');
            clientSelect.add(option);
        }
        option.textContent = label;
        option.dataset.name = client.name;
        option.dataset.email = client.email;
        option.dataset.phone = client.phone;
        option.dataset.dni = client.dni;
        if (contextualTarget === 'companion') {
            addCompanion(client);
        } else {
            if (window.CoreSelect && typeof window.CoreSelect.setValue === 'function') {
                window.CoreSelect.setValue(clientSelect, clientId);
            } else {
                clientSelect.value = clientId;
            }
        }
        clientSelect.dispatchEvent(new Event('change', { bubbles: true }));
    });
})();
</script>
<?php endif; ?>
