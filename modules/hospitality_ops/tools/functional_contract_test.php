<?php

declare(strict_types=1);

$moduleRoot = dirname(__DIR__);
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo '[PASS] ' . $message . PHP_EOL;
};

$calendar = (string) file_get_contents($moduleRoot . '/views/calendario.php');
$assert(str_contains($calendar, "load('fullCalendar')"), 'El calendario usa el cargador de assets del framework.');
$assert(str_contains($calendar, 'data-hospitality-fullcalendar-src'), 'El calendario evita duplicar la carga de FullCalendar.');
$assert(str_contains($calendar, 'role="alert"'), 'El calendario muestra un error visible si no puede inicializarse.');
$assert(!str_contains($calendar, "typeof FullCalendar === 'undefined') return"), 'El calendario no abandona silenciosamente si falta el runtime.');
$assert(str_contains($calendar, '!rsp.ok') && str_contains($calendar, "contentType.includes('application/json')"), 'El calendario valida estado y tipo de respuesta antes de interpretar el feed JSON.');
$assert(str_contains($calendar, 'window.location.assign(pushUrl)'), 'El calendario conserva navegación funcional cuando HTMX no está disponible.');
$calendarFeed = (string) file_get_contents($moduleRoot . '/actions/calendar_feed.php');
$reservationPayload = (string) file_get_contents($moduleRoot . '/actions/reservation_payload.php');
$assert(str_contains($calendarFeed, "'events' => []") && str_contains($calendarFeed, "'error' =>"), 'El feed principal mantiene JSON válido también ante errores de autorización.');
$assert(str_contains($reservationPayload, "'item' => null") && str_contains($reservationPayload, "'error' =>"), 'El payload de reserva mantiene JSON válido también ante errores de autorización.');

$rooms = (string) file_get_contents($moduleRoot . '/views/habitaciones.php');
$createUnit = (string) file_get_contents($moduleRoot . '/actions/create_unit.php');
$updateUnit = (string) file_get_contents($moduleRoot . '/actions/update_unit.php');
$assert(str_contains($rooms, 'method="post"'), 'Los formularios de habitaciones conservan fallback HTTP POST.');
$assert(str_contains($rooms, 'capacity_max') && str_contains($rooms, 'bed_count'), 'El formulario de habitaciones define capacidad máxima y camas.');
$assert(str_contains($rooms, 'has_air_conditioning') && str_contains($rooms, 'has_tv') && str_contains($rooms, 'has_heating') && str_contains($rooms, 'has_hot_water'), 'El formulario de habitaciones define el confort básico.');
$assert(str_contains($rooms, 'Habitación activa y disponible para nuevas reservas'), 'El formulario separa actividad de ocupación.');
$assert(str_contains($rooms, 'current_occupants'), 'El listado de habitaciones expone ocupación calculada.');
$assert(!str_contains($createUnit, 'hos_unit_status_options') && !str_contains($createUnit, 'hos_access_mode_options') && !str_contains($updateUnit, 'hos_unit_status_options') && !str_contains($updateUnit, 'hos_access_mode_options'), 'El alta y edición no exponen ni dependen de estado operativo o acceso manual.');
$assert(str_contains($createUnit, 'status, access_mode, is_active') && str_contains($updateUnit, 'status = ?, access_mode = ?, is_active = ?'), 'El dominio conserva los campos históricos sin convertirlos en edición de ocupación.');
$propertyModal = (string) file_get_contents($moduleRoot . '/views/partials/property_form_modal.php');
$assert(substr_count($rooms, 'action="router.php?view=hospitality_ops_habitaciones') >= 1, 'El formulario de habitaciones declara endpoint para fallback HTML.');
$assert(str_contains($propertyModal, 'method="post"') && str_contains($propertyModal, 'create_property'), 'El formulario de alojamiento conserva endpoint POST reutilizable.');
$assert(substr_count($rooms, 'hx-swap="innerHTML"') >= 2, 'Los formularios de habitaciones declaran el swap HTMX.');
$dashboard = (string) file_get_contents($moduleRoot . '/views/dashboard.php');
$assert(str_contains($dashboard, '&open_edit_property='), 'La edición de alojamiento vive en Operaciones.');
$assert(str_contains($dashboard, 'partials/property_form_modal.php'), 'Operaciones compone el modal de alojamiento reutilizable.');
$assert(str_contains($dashboard, '$calendarDays = 14') && str_contains($dashboard, 'Disponibilidad por habitación'), 'Operaciones muestra una agenda de 14 días organizada por habitación.');
$assert(str_contains($dashboard, '$weekdayLabels = [1 => \'LUN\'') && str_contains($dashboard, '6 => \'SÁB\'') && str_contains($dashboard, 'bg-tertiary/5'), 'La agenda muestra los días en español y diferencia visualmente los fines de semana.');
$assert(str_contains($dashboard, 'overflow-x-auto overflow-y-hidden') && str_contains($dashboard, 'min-h-20'), 'La agenda reserva altura para sus bandas y evita un scroll vertical interno.');
$assert(str_contains($dashboard, '$calendarLanesByUnit') && str_contains($dashboard, 'calendar_lane') && str_contains($dashboard, '$endIndex++;'), 'La agenda cubre el día de salida y distribuye estancias consecutivas en carriles visibles.');
$compiledCss = (string) file_get_contents($moduleRoot . '/../../assets/css/compiled.css');
$assert(str_contains($compiledCss, '.min-h-20{min-height:5rem}'), 'El CSS compilado publica la altura de las filas de agenda y evita que el navegador la ignore.');
$assert(str_contains($dashboard, 'calendar_guest_names') && str_contains($dashboard, 'data-hospitality-reservation-tooltip') && str_contains($dashboard, 'CorePines.openTooltip'), 'Las reservas de la agenda ofrecen tooltip PineUI con huéspedes y ventana de estancia sin bloquear su navegación.');
$assert(str_contains($dashboard, '&open_detail=') && str_contains($dashboard, '&prefill_unit_id='), 'La agenda abre la ficha de una reserva y precompleta la creación desde un hueco.');
$assert(str_contains($rooms, '&& !$actionOk'), 'El modal se mantiene ante errores y se cierra tras una operación correcta.');
$blocks = (string) file_get_contents($moduleRoot . '/views/bloqueos.php');
$assert(str_contains($blocks, 'method="post" action="router.php?view=hospitality_ops_bloqueos'), 'Los bloqueos conservan fallback HTTP POST.');
$assert(str_contains($blocks, 'action=delete_block') && str_contains($blocks, '¿Eliminar este bloqueo?'), 'Bloqueos permite eliminar una indisponibilidad mediante una mutación confirmada.');
$assert(str_contains($blocks, '$showBlockForm = !$actionOk') && str_contains($blocks, 'if ($showBlockForm)'), 'El modal de Bloqueos se cierra tras guardar correctamente.');
$assert(str_contains($dashboard, 'bg-red-600 text-white') && str_contains($dashboard, 'No disponible · Bloqueo'), 'Hospedaje representa los bloqueos operativos en rojo como fechas no disponibles.');
$stays = (string) file_get_contents($moduleRoot . '/views/estancias.php');
$assert(str_contains($stays, 'ListAction::post(') && str_contains($stays, "'action' => \$baseRouteUrl . '&action=complete_checkin'") && str_contains($stays, "'hx-post' => 'router.php?view=hospitality_ops_estancias&action=complete_checkin'") && str_contains($stays, "['id' => (int) (\$row['id'] ?? 0)]"), 'Las acciones principales de estancias declaran su fallback HTTP POST y contrato HTMX mediante CoreList.');
$assert(!str_contains($stays, '>Alojamiento operativo</div>') && str_contains($stays, 'name="unit_id"'), 'Nueva reserva deriva el alojamiento del tenant y solo permite elegir la habitación.');
$assert(str_contains($stays, 'data-hospitality-reservation-workspace="1"') && str_contains($stays, 'partials/reservation_planner.php') && str_contains($stays, 'reservation_calendar_feed'), 'El espacio de trabajo de reserva compone el calendario auxiliar FullCalendar y su feed autorizado.');
$assert(str_contains($stays, 'Huésped principal *') && str_contains($stays, 'Acompañantes') && str_contains($stays, 'reservation-guest-count'), 'El espacio de trabajo identifica al huésped CRM principal y calcula la ocupación desde sus acompañantes.');
$assert(str_contains($stays, 'data-client-contextual-launch="1"') && str_contains($stays, 'contextual_create=1') && str_contains($stays, "workspace.addEventListener('crm:client-created'") && str_contains($stays, 'data-client-contextual-target="companion"'), 'Nueva reserva crea y añade huéspedes CRM principal o acompañantes sin abandonar el proceso.');
$assert(substr_count($stays, 'data-core-select-engine="pines"') === 1 && str_contains($stays, 'data-core-select-placeholder="Buscar por nombre, email o DNI/NIE"') && str_contains($stays, 'window.CoreTagify.initInput'), 'El huésped principal usa CoreSelect buscable por DNI/NIE y los acompañantes usan CoreTagify.');
$assert(str_contains($stays, 'window.CoreSelect.setValue(clientSelect') && str_contains($stays, 'companion_client_ids[]'), 'La selección dinámica sincroniza el huésped principal y los acompañantes enviados en el formulario.');
$reservationPlanner = (string) file_get_contents($moduleRoot . '/views/partials/reservation_planner.php');
$assert(str_contains($reservationPlanner, "initialView: window.matchMedia") && str_contains($reservationPlanner, 'data-planner-view="dayGridMonth"'), 'El calendario auxiliar ofrece semana horaria y mes completo.');
$assert(str_contains($reservationPlanner, 'selectable: true') && str_contains($reservationPlanner, 'applyCalendarToFields') && str_contains($reservationPlanner, 'eventDrop:') && str_contains($reservationPlanner, 'eventResize:'), 'La selección, el arrastre y el redimensionado sincronizan fechas y horas del formulario.');
$assert(str_contains($reservationPlanner, 'data-hospitality-reservation-calendar-assistant="1"') && !str_contains($reservationPlanner, 'data-planner-start-selection="1"') && !str_contains($reservationPlanner, 'openReservation'), 'FullCalendar funciona como apoyo lateral y no reemplaza la vista principal de reservas.');
$createReservation = (string) file_get_contents($moduleRoot . '/actions/create_reservation.php');
$assert(str_contains($createReservation, 'hospitality_ops_reservation_result') && str_contains($createReservation, "['reopen_form'] = 'stay'"), 'Crear reserva conserva errores y datos antes de volver a la shell del CRM.');
$updateReservation = (string) file_get_contents($moduleRoot . '/actions/update_reservation.php');
$assert(str_contains($createReservation, 'hos_has_reservation_datetime_overlap') && str_contains($updateReservation, 'hos_has_reservation_datetime_overlap') && str_contains($createReservation, 'hos_lock_reservation_unit') && str_contains($updateReservation, 'hos_lock_reservation_unit'), 'Crear y editar reservas validan solapes de fecha-hora y repiten la comprobación dentro de la transacción.');
$library = (string) file_get_contents($moduleRoot . '/lib.php');
$assert(str_contains($library, 'function hos_process_overdue_checkins') && str_contains($library, "'delivery' => 'urgent'") && str_contains($library, 'core_notify('), 'El cron detecta check-ins retrasados y usa Core Notify con entrega urgente por email al staff.');
$accessArrivals = (string) file_get_contents($moduleRoot . '/views/llegadas_salidas.php');
$assert(str_contains($accessArrivals, 'method="get" action="admin.php"') && str_contains($accessArrivals, 'name="view" value="hospitality_ops_llegadas_salidas"'), 'Llegadas y salidas conserva fallback HTTP GET dentro de la shell administrativa.');
$assert(str_contains($accessArrivals, 'view=hospitality_ops_llegadas_salidas&action=complete_checkin') && str_contains($accessArrivals, 'view=hospitality_ops_llegadas_salidas&action=complete_checkout'), 'Llegadas y salidas ejecuta sus transiciones sin abandonar la superficie operativa.');
$sectionActions = (string) file_get_contents($moduleRoot . '/views/partials/section_actions.php');
$assert(str_contains($sectionActions, '($badge[\'arrivals\'] ?? 0)') && str_contains($sectionActions, '($badge[\'departures\'] ?? 0)') && str_contains($sectionActions, '($badge[\'delayed\'] ?? 0)'), 'Llegadas y salidas expone un badge con llegadas, salidas y retrasos.');
$cleaning = (string) file_get_contents($moduleRoot . '/views/limpieza.php');
$assert(str_contains($cleaning, 'method="post" action="router.php?view=hospitality_ops_limpieza&action=update_clean_status"'), 'Limpieza conserva fallback HTTP POST.');

$manifest = json_decode((string) file_get_contents($moduleRoot . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$visibleViews = array_values(array_filter($manifest['views'] ?? [], static fn(array $view): bool => ($view['menu'] ?? false) === true));
$assert(array_column($visibleViews, 'id') === ['hospitality_ops_dashboard'], 'El manifiesto expone una sola entrada global para Hospitality Ops.');
$clickupLinks = $manifest['clickup_show']['links'] ?? [];
$assert(count($clickupLinks) === 1 && ($clickupLinks[0]['view'] ?? '') === 'hospitality_ops_dashboard', 'ClickUp Show expone una única entrada al módulo.');
$actions = array_column(is_array($manifest['actions'] ?? null) ? $manifest['actions'] : [], null, 'id');
$assert(isset($actions['create_property']), 'La acción create_property está declarada en el manifiesto.');
$assert(($actions['create_property']['view'] ?? '') === 'hospitality_ops_habitaciones', 'create_property apunta a la vista de habitaciones.');
$assert(($actions['create_property']['methods'] ?? []) === ['POST'], 'create_property mantiene POST como método contractual.');
$assert(isset($actions['delete_access_device']) && ($actions['delete_access_device']['view'] ?? '') === 'hospitality_ops_accesos' && ($actions['delete_access_device']['methods'] ?? []) === ['POST'], 'delete_access_device queda declarado como mutación protegida de Accesos.');
$assert(isset($actions['delete_block']) && ($actions['delete_block']['view'] ?? '') === 'hospitality_ops_bloqueos' && ($actions['delete_block']['methods'] ?? []) === ['POST'], 'delete_block queda declarado como mutación protegida de Bloqueos.');
$assert(isset($actions['send_reservation_access_message']) && ($actions['send_reservation_access_message']['view'] ?? '') === 'hospitality_ops_estancias' && ($actions['send_reservation_access_message']['permission'] ?? '') === 'hospitality_ops_estancias.ver_codigo_acceso' && ($actions['send_reservation_access_message']['methods'] ?? []) === ['POST'], 'El envío de acceso de reserva exige el permiso granular de revelar código.');
$assert(($actions['reservation_calendar_feed']['view'] ?? '') === 'hospitality_ops_estancias' && ($actions['reservation_calendar_feed']['methods'] ?? []) === ['GET'], 'El feed del planificador está declarado como lectura de Estancias.');
$assert(!isset($actions['quick_create_client']) && !is_file($moduleRoot . '/actions/quick_create_client.php'), 'Hospitality no mantiene un alta paralela o reducida de clientes.');
$actionPairs = [];
foreach ($manifest['actions'] ?? [] as $manifestAction) {
    $actionPairs[(string) ($manifestAction['view'] ?? '') . ':' . (string) ($manifestAction['id'] ?? '')] = $manifestAction;
}
$assert(isset($actionPairs['hospitality_ops_llegadas_salidas:complete_checkin'], $actionPairs['hospitality_ops_llegadas_salidas:complete_checkout'], $actionPairs['hospitality_ops_llegadas_salidas:resend_message_delivery']), 'El manifiesto declara aliases operativos para permanecer en Llegadas y salidas.');
$assert(isset($actionPairs['hospitality_ops_dashboard:resend_message_delivery']), 'El dashboard puede reintentar una comunicación sin navegar a otra vista.');

$createProperty = (string) file_get_contents($moduleRoot . '/actions/create_property.php');
$assert(str_contains($createProperty, 'INSERT INTO res_properties'), 'create_property persiste en la tabla contractual.');
$assert(str_contains($createProperty, 'Nombre y código de propiedad son obligatorios.'), 'create_property valida los campos obligatorios.');
$assert(str_contains($library, 'hos_ensure_default_property'), 'El bootstrap garantiza un alojamiento operativo por tenant.');
$assert(!str_contains($library, '    hos_action_bootstrap($pdo);'), 'hos_bootstrap no ejecuta dos veces la autorización de acciones.');
$assert(str_contains($library, 'hos_redirect_after_non_htmx_success'), 'El módulo define fallback de navegación para POST tradicional.');
$guard = (string) file_get_contents($moduleRoot . '/actions/_guard.php');
$assert(str_contains($guard, 'auth_get_current_user($pdo)'), 'El guard de acciones pasa PDO a la sesión actual.');
$assert(str_contains($createProperty, 'hos_redirect_after_non_htmx_success'), 'create_property vuelve a la shell si no existe HTMX.');

$sectionActions = (string) file_get_contents($moduleRoot . '/views/partials/section_actions.php');
$assert(str_contains($sectionActions, 'data-hospitality-section-nav="1"'), 'La navegación agrupada usa CTAs de sección.');
$assert(str_contains($sectionActions, 'aria-current="page"'), 'La navegación de sección marca el CTA activo.');
$assert(str_contains($sectionActions, 'hx-push-url='), 'La navegación de sección conserva la URL HTMX.');
$assert(str_contains($sectionActions, 'justify-end') && str_contains($sectionActions, 'px-4 text-sm'), 'El Core Hero conserva navegación principal textual y compacta.');
foreach (['dashboard.php', 'estancias.php', 'calendario.php', 'llegadas_salidas.php', 'habitaciones.php', 'bloqueos.php', 'limpieza.php', 'accesos.php', 'comunicaciones.php', 'cobros.php'] as $heroView) {
    $assert(str_contains((string) file_get_contents($moduleRoot . '/views/' . $heroView), 'hos_module_navigation_items(') && str_contains((string) file_get_contents($moduleRoot . '/views/' . $heroView), 'moduleHeroActionsHtml'), 'Cada superficie Hospedaje compone la navegación principal en el Core Hero.');
}
$subsectionActions = (string) file_get_contents($moduleRoot . '/views/partials/section_icon_actions.php');
$assert(str_contains($subsectionActions, 'data-hospitality-subsection-nav="1"') && str_contains($subsectionActions, 'data-core-pines-tooltip="1"'), 'Las subnavegaciones usan iconos compactos con tooltip CorePines.');
$accessView = (string) file_get_contents($moduleRoot . '/views/accesos.php');
$assert(str_contains($accessView, "['view' => 'hospitality_ops_accesos', 'key' => 'access-cerraduras'"), 'Accesos conserva sus subrutas como acciones secundarias por icono.');
$assert(str_contains($accessView, "if (\$accessTab === 'resumen')"), 'Accesos separa el resumen operativo de la configuración.');
$assert(substr_count($accessView, 'method="post" action="<?php echo s($baseRouteUrl . \'&action=save_ttlock_settings') === 1 && substr_count($accessView, 'method="post" action="<?php echo s($baseRouteUrl . \'&action=test_ttlock_connection\'); ?>"') === 1 && substr_count($accessView, 'method="post" action="<?php echo s($baseRouteUrl . \'&action=sync_ttlock_devices_bulk\'); ?>"') === 1, 'Accesos separa configuración, prueba de conexión y sincronización masiva.');
$assert(str_contains($accessView, 'name="ttlock_password"') && !str_contains($accessView, 'Password MD5'), 'La UI solicita la contraseña TTLock y no obliga a calcular su MD5 manualmente.');
$assert(str_contains($accessView, 'id="hospitality-ttlock-settings-modal"') && str_contains($accessView, 'open_ttlock_settings'), 'La configuración TTLock se gestiona en un modal CorePines y conserva el formulario ante errores.');
$ttlockTestAction = (string) file_get_contents($moduleRoot . '/actions/test_ttlock_connection.php');
$assert(str_contains($ttlockTestAction, 'hos_ttlock_test_connection'), 'La prueba TTLock usa la configuración persistida y una acción propia.');
$assert(substr_count($accessView, 'method="post" action=') >= 12, 'Las acciones visibles de Accesos conservan fallback HTTP POST.');
$checkin = (string) file_get_contents($moduleRoot . '/actions/complete_checkin.php');
$assert(str_contains($checkin, 'hos_provision_access_bundle'), 'El check-in reintenta asegurar el paquete TTLock antes de entregar la estancia.');
$assert(str_contains($checkin, 'hos_advance_access_bundle_for_checkin') && str_contains($checkin, 'actual_checkin_at'), 'El check-in adelantado registra su hora real y adelanta la ventana TTLock antes de confirmarse.');
$assert(str_contains($accessArrivals, 'data-core-pines-tooltip="1"') && str_contains($accessArrivals, 'open_detail='), 'Llegadas y salidas ofrece tooltip y acceso a la ficha completa de cada reserva.');
$assert(str_contains($accessArrivals, 'data-hospitality-arrival-pdf') && str_contains($accessArrivals, 'jspdf.umd.min.js'), 'Llegadas y salidas permite descargar la ficha operativa en PDF sin incluir el PIN.');

$manifestViews = [];
foreach ($manifest['views'] ?? [] as $manifestView) {
    $viewId = trim((string) ($manifestView['id'] ?? ''));
    $viewFile = trim((string) ($manifestView['file'] ?? ''));
    $assert($viewId !== '' && $viewFile !== '' && is_file($moduleRoot . '/views/' . $viewFile), 'Cada vista declarada existe en el módulo.');
    $manifestViews[$viewId] = $viewFile;
}

$manifestActionPairs = [];
foreach ($manifest['actions'] ?? [] as $manifestAction) {
    $viewId = trim((string) ($manifestAction['view'] ?? ''));
    $actionId = trim((string) ($manifestAction['id'] ?? ''));
    $actionFile = trim((string) ($manifestAction['file'] ?? ''));
    $assert(isset($manifestViews[$viewId]), 'Cada acción apunta a una vista declarada.');
    $assert($actionId !== '' && is_file($moduleRoot . '/actions/' . $actionFile), 'Cada acción declarada tiene un archivo ejecutable.');
    $actionSource = (string) file_get_contents($moduleRoot . '/actions/' . $actionFile);
    $assert(str_contains($actionSource, 'hospitality_ops_action_bootstrap('), 'Cada acción usa el guard contractual del módulo.');
    $manifestActionPairs[$viewId . ':' . $actionId] = true;
}

foreach ($manifestViews as $viewFile) {
    $viewSource = (string) file_get_contents($moduleRoot . '/views/' . $viewFile);
    preg_match_all('/router\.php\?view=(hospitality_ops_[a-z_]+)&amp;action=([a-z0-9_]+)|router\.php\?view=(hospitality_ops_[a-z_]+)&action=([a-z0-9_]+)/', $viewSource, $referencedActions, PREG_SET_ORDER);
    foreach ($referencedActions as $referencedAction) {
        $targetView = (string) (($referencedAction[1] ?? '') !== '' ? $referencedAction[1] : ($referencedAction[3] ?? ''));
        $actionId = (string) (($referencedAction[2] ?? '') !== '' ? $referencedAction[2] : ($referencedAction[4] ?? ''));
        $assert(isset($manifestActionPairs[$targetView . ':' . $actionId]), 'Cada acción literal usada por una vista está declarada en el manifiesto.');
    }

    preg_match_all('/<form\b[^>]*\bhx-post=(?:"[^"]+"|\'[^\']+\')[^>]*>/i', $viewSource, $postForms);
    foreach ($postForms[0] ?? [] as $postForm) {
        $assert(preg_match('/\bmethod=(?:"post"|\'post\')/i', $postForm) === 1 && preg_match('/\baction=(?:"[^"]+"|\'[^\']+\')/i', $postForm) === 1, 'Cada formulario HTMX POST conserva method y action de respaldo.');
    }
    $assert(preg_match('/<button\b[^>]*\bhx-get=/i', $viewSource) !== 1, 'La navegación HTMX usa enlaces con href de respaldo, no botones aislados.');
}

echo "hospitality_ops_functional_contract_test: OK\n";
