<?php
declare(strict_types=1);

define('HOSPITALITY_OPS_TESTING', true);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;

foreach (['db/install.sqlite.sql', 'db/migrations/sqlite/20260811_000001_access_bundles.sql'] as $relative) {
    $sql = (string) file_get_contents(__DIR__ . '/../' . $relative);
    foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [] as $statement) {
        $statement = trim($statement);
        if ($statement !== '') {
            try {
                $pdo->exec($statement);
            } catch (Throwable $e) {
                if (!str_contains(strtolower($e->getMessage()), 'duplicate column')) {
                    throw $e;
                }
            }
        }
    }
}
$pdo->exec("CREATE TABLE IF NOT EXISTS clients (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT NULL, phone TEXT NULL, dni TEXT NULL, document_type TEXT NULL)");
$pdo->exec("CREATE TABLE IF NOT EXISTS prospects (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT NULL, phone TEXT NULL, converted_client_id INTEGER NULL)");

require_once __DIR__ . '/../lib.php';

$pdo->exec("INSERT INTO res_properties (name, code, timezone) VALUES ('Hotel render', 'RENDER', 'Europe/Madrid')");
$propertyId = (int) $pdo->lastInsertId();
$stmt = $pdo->prepare("INSERT INTO res_units (property_id, unit_code, name) VALUES (?, '1', 'Habitación 1')");
$stmt->execute([$propertyId]);

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo '[PASS] ' . $message . PHP_EOL;
};

$views = [
    'habitaciones' => ['hospitality_ops_habitaciones', 'Habitaciones'],
    'bloqueos' => ['hospitality_ops_bloqueos', 'Bloqueos'],
    'limpieza' => ['hospitality_ops_limpieza', 'Limpieza'],
    'estancias' => ['hospitality_ops_estancias', 'Reservas'],
    'llegadas_salidas' => ['hospitality_ops_llegadas_salidas', 'Llegadas y salidas'],
    'calendario' => ['hospitality_ops_calendario', 'Reservas'],
    'accesos' => ['hospitality_ops_accesos', 'Resumen'],
];
$standaloneViews = ['dashboard', 'comunicaciones', 'cobros'];

$allModuleViews = [
    'dashboard',
    'habitaciones',
    'bloqueos',
    'limpieza',
    'estancias',
    'llegadas_salidas',
    'calendario',
    'accesos',
    'comunicaciones',
    'cobros',
];

foreach ($allModuleViews as $moduleView) {
    $source = (string) file_get_contents(__DIR__ . '/../views/' . $moduleView . '.php');
    $assert(str_contains($source, '$moduleHeroSectionClass = \'mb-6\';'), $moduleView . ' declara separación visual de 24px después del hero.');
}

$renderOnly = trim((string) getenv('HOSPITALITY_OPS_RENDER_VIEW'));
if ($renderOnly !== '') {
    if (!isset($views[$renderOnly]) && !in_array($renderOnly, $standaloneViews, true)) {
        throw new RuntimeException('Vista no permitida para render aislado: ' . $renderOnly);
    }
    $_GET = [];
    if ($renderOnly === 'estancias' && getenv('HOSPITALITY_OPS_RENDER_OPEN_CREATE') === '1') {
        $_GET['open_create'] = 'stay';
    }
    if ($renderOnly === 'accesos') {
        $accessTab = trim((string) getenv('HOSPITALITY_OPS_ACCESS_TAB'));
        if ($accessTab !== '') {
            $_GET['access_tab'] = $accessTab;
        }
    }
    $_POST = [];
    $module_action_result = [];
    ob_start();
    require __DIR__ . '/../views/' . $renderOnly . '.php';
    echo (string) ob_get_clean();
    exit;
}

foreach ($views as $viewFile => [$activeView, $expectedTab]) {
    $_GET = [];
    $_POST = [];
    $module_action_result = [];
    ob_start();
    require __DIR__ . '/../views/' . $viewFile . '.php';
    $html = (string) ob_get_clean();
    $assert($html !== '', $viewFile . ' renderiza una respuesta HTML no vacía.');
    $assert(str_contains($html, 'data-hospitality-section-nav="1"'), $viewFile . ' renderiza la navegación de CTAs del módulo.');
    $assert(str_contains($html, $expectedTab), $viewFile . ' muestra su CTA activo esperado.');
    $assert(!str_contains(strtolower($html), 'fatal error'), $viewFile . ' no expone errores PHP en la respuesta.');
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
    $xpath = new DOMXPath($dom);
    $navRoots = $xpath->query('//*[@data-hospitality-section-nav="1"]');
    $heroRoots = $xpath->query('//*[@data-ds-component="module-hero" and contains(concat(" ", normalize-space(@class), " "), " mb-6 ")]');
    $currentActions = $xpath->query('//*[@data-hospitality-section-nav="1"]//*[@aria-current="page"]');
    $corePinesTabs = $xpath->query('//*[@data-core-pines-tabs="1"]');
    $nestedForms = $xpath->query('//form//form');
    $assert($navRoots !== false && $navRoots->length === 1, $viewFile . ' renderiza una única navegación de acciones.');
    $assert($heroRoots !== false && $heroRoots->length === 1, $viewFile . ' mantiene separación vertical entre hero y contenido.');
    $assert($currentActions !== false && $currentActions->length === 1, $viewFile . ' marca un único CTA activo.');
    $assert($corePinesTabs !== false && $corePinesTabs->length === 0, $viewFile . ' no usa una barra de tabs separada.');
    $assert($nestedForms !== false && $nestedForms->length === 0, $viewFile . ' no contiene formularios HTML anidados.');
    if ($viewFile === 'habitaciones') {
        $standardTables = $xpath->query('//*[@data-core-list-presentation="standard"]');
        $actionHeaders = $xpath->query('//*[@data-core-list-presentation="standard"]//th[@data-core-list-column="actions"]');
        $editActions = $xpath->query('//*[@data-core-list-presentation="standard"]//*[@data-core-list-action="edit" and @href]');
        $assert($standardTables !== false && $standardTables->length === 1, 'Habitaciones adopta la receta estándar de CoreList columns.');
        $assert($actionHeaders !== false && $actionHeaders->length === 1, 'Habitaciones alinea la cabecera Acciones generada por CoreList.');
        $assert($editActions !== false && $editActions->length === 1, 'Habitaciones conserva Editar como enlace HTML de respaldo declarado por el dominio.');
    }
    if ($viewFile === 'estancias') {
        $staysListHtml = $html;
    }
}

foreach (['comunicaciones', 'cobros'] as $viewFile) {
    $_GET = [];
    $_POST = [];
    $module_action_result = [];
    ob_start();
    require __DIR__ . '/../views/' . $viewFile . '.php';
    $html = (string) ob_get_clean();
    $assert($html !== '' && !str_contains(strtolower($html), 'fatal error'), $viewFile . ' renderiza sin errores PHP.');
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
    $xpath = new DOMXPath($dom);
    $nestedForms = $xpath->query('//form//form');
    $assert($nestedForms !== false && $nestedForms->length === 0, $viewFile . ' no contiene formularios HTML anidados.');
}

$_GET = [
    'open_create' => 'stay',
    'prefill_unit_id' => (string) $pdo->query('SELECT id FROM res_units LIMIT 1')->fetchColumn(),
    'prefill_checkin' => '2030-05-10',
    'prefill_checkout' => '2030-05-12',
    'prefill_arrival_time' => '08:30',
    'prefill_departure_time' => '18:45',
];
$_POST = [];
$module_action_result = [];
ob_start();
require __DIR__ . '/../views/estancias.php';
$staysPlannerHtml = (string) ob_get_clean();
$assert(str_contains($staysPlannerHtml, 'data-hospitality-reservation-workspace="1"') && str_contains($staysPlannerHtml, 'data-hospitality-reservation-calendar-assistant="1"'), 'Nueva reserva abre un espacio de trabajo con calendario auxiliar lateral.');
$assert(str_contains($staysPlannerHtml, "initialView = \"timeGridWeek\"") && str_contains($staysPlannerHtml, 'data-planner-view="dayGridMonth"'), 'El calendario auxiliar comienza por semana con horas y permite cambiar a mes.');
$assert(str_contains($staysPlannerHtml, 'se mantienen sincronizados') && str_contains($staysPlannerHtml, 'eventDrop:') && str_contains($staysPlannerHtml, 'eventResize:'), 'El calendario lateral sincroniza la selección, movimiento y duración de la reserva.');
$assert(isset($staysListHtml) && str_contains($staysListHtml, '>Nueva reserva</a>') && !str_contains($staysListHtml, 'data-hospitality-reservation-calendar-assistant="1"'), 'La vista principal conserva un CTA de nueva reserva y no muestra un planificador permanente.');
$assert(!str_contains($staysPlannerHtml, 'data-core-pines-modal-root="1"') && !str_contains($staysPlannerHtml, 'Reservas registradas'), 'El espacio de trabajo usa el ancho disponible y oculta el listado mientras se edita.');
$assert(strpos($staysPlannerHtml, 'name="unit_id"') < strpos($staysPlannerHtml, 'data-hospitality-reservation-calendar-assistant="1"'), 'El formulario se renderiza antes del calendario auxiliar en el espacio de trabajo.');
$assert(str_contains($staysPlannerHtml, '>Entrada *</legend>') && str_contains($staysPlannerHtml, '>Salida *</legend>') && str_contains($staysPlannerHtml, '>Huésped principal *</span>') && str_contains($staysPlannerHtml, '>Acompañantes</span>'), 'El espacio de trabajo identifica al huésped CRM principal y sus acompañantes.');
$assert(str_contains($staysPlannerHtml, 'value="2030-05-10"') && str_contains($staysPlannerHtml, 'value="2030-05-12"') && str_contains($staysPlannerHtml, 'value="08:30"') && str_contains($staysPlannerHtml, 'value="18:45"'), 'El espacio de trabajo conserva el intervalo elegido en el planificador.');
$assert(str_contains($staysPlannerHtml, 'Datos de reserva') && str_contains($staysPlannerHtml, 'Precio por noche · opcional') && !str_contains($staysPlannerHtml, 'Añadir datos opcionales'), 'El precio opcional permanece visible junto a los datos de reserva; el contacto procede del huésped CRM.');
$assert(str_contains($staysPlannerHtml, 'data-client-contextual-launch="1"') && str_contains($staysPlannerHtml, 'contextual_create=1') && str_contains($staysPlannerHtml, 'id="hospitality-client-contextual-host"'), 'El alta completa de cliente se carga como modal contextual sin abandonar la reserva.');
$assert(substr_count($staysPlannerHtml, 'data-core-select-engine="pines"') === 1 && str_contains($staysPlannerHtml, 'id="hospitality-reservation-client"') && str_contains($staysPlannerHtml, 'id="hospitality-reservation-companions"') && str_contains($staysPlannerHtml, 'companion_client_ids[]'), 'El huésped principal y acompañantes renderizan controles CRM estables.');
$assert(substr_count($staysPlannerHtml, '<form') === substr_count($staysPlannerHtml, '</form>'), 'El planificador y el alta rápida no introducen formularios desbalanceados.');

$_GET = [];
$_POST = [];
$module_action_result = [];
$calendarUnitId = (int) $pdo->query('SELECT id FROM res_units LIMIT 1')->fetchColumn();
$calendarArrival = new DateTimeImmutable('today');
$insertCalendarReservation = $pdo->prepare("INSERT INTO res_reservations (property_id, unit_id, guest_name, checkin_date, checkout_date, arrival_time_expected, departure_time_expected, status, stay_status, payment_status) VALUES (?, ?, ?, ?, ?, '08:00', '19:00', 'confirmed', 'booked', 'pending')");
$insertCalendarReservation->execute([$propertyId, $calendarUnitId, 'Celia Salas', $calendarArrival->format('Y-m-d'), $calendarArrival->modify('+1 day')->format('Y-m-d')]);
$insertCalendarReservation->execute([$propertyId, $calendarUnitId, 'Diego Morales', $calendarArrival->modify('+1 day')->format('Y-m-d'), $calendarArrival->modify('+2 day')->format('Y-m-d')]);
ob_start();
require __DIR__ . '/../views/dashboard.php';
$dashboardHtml = (string) ob_get_clean();
$assert($dashboardHtml !== '', 'dashboard renderiza una respuesta HTML no vacía.');
$assert(str_contains($dashboardHtml, 'Disponibilidad por habitación'), 'dashboard muestra la agenda del alojamiento único.');
$assert(!str_contains(strtolower($dashboardHtml), 'fatal error'), 'dashboard no expone errores PHP en la respuesta.');
$assert(!str_contains($dashboardHtml, 'data-hospitality-property-map="1"') && !str_contains($dashboardHtml, 'CoreGeoMap'), 'dashboard muestra el perfil operativo sin el mapa.');
$assert(str_contains($dashboardHtml, 'min-height:112px;') && str_contains($dashboardHtml, 'top:calc(.75rem + 0 * 2.75rem)') && str_contains($dashboardHtml, 'top:calc(.75rem + 1 * 2.75rem)'), 'dashboard reserva dos carriles y cubre el día de salida para estancias consecutivas.');

$_GET = ['open_edit_property' => $propertyId];
ob_start();
require __DIR__ . '/../views/dashboard.php';
$dashboardEditHtml = (string) ob_get_clean();
$assert(str_contains($dashboardEditHtml, "CorePines.openModal(root"), 'dashboard abre el formulario de alojamiento con CorePines.');
$assert(str_contains($dashboardEditHtml, 'data-address-autocomplete="1"'), 'el formulario de alojamiento usa autocompletado de dirección del core.');
$assert(str_contains($dashboardEditHtml, 'id="hospitality-property-latitude"') && str_contains($dashboardEditHtml, 'id="hospitality-property-longitude"'), 'el formulario conserva coordenadas derivadas de la dirección como campos internos.');

$_GET = ['access_tab' => 'cerraduras'];
$accessTestPermissions = new class {
    public bool $canManage = true;
    public function tienePermiso(string $module, string $permission, mixed $groupId): bool
    {
        return $module === 'hospitality_ops' && $permission === 'hospitality_ops_accesos.gestionar' && $this->canManage;
    }
};
$gestor_modulos = $accessTestPermissions;
$current_group_id = 1;
ob_start();
require __DIR__ . '/../views/accesos.php';
$locksHtml = (string) ob_get_clean();
$assert(str_contains($locksHtml, 'Cerraduras'), 'Accesos renderiza la pestaña Cerraduras.');
$assert(!str_contains($locksHtml, 'Client secret (vacío = conservar)'), 'La pestaña Cerraduras no expone la configuración técnica.');

$_GET = ['access_tab' => 'configuracion', 'open_ttlock_settings' => '1'];
$_POST = [];
$module_action_result = [];
hos_set_setting($pdo, 'hospitality_ops_ttlock_client_id', 'client-visible-test');
hos_set_setting($pdo, 'hospitality_ops_ttlock_client_secret', app_secret_encrypt_string('secret-hidden-test'));
hos_set_setting($pdo, 'hospitality_ops_ttlock_username', 'user-visible-test');
hos_set_setting($pdo, 'hospitality_ops_ttlock_password_md5', app_secret_encrypt_string(md5('password-hidden-test')));
ob_start();
require __DIR__ . '/../views/accesos.php';
$ttlockSettingsHtml = (string) ob_get_clean();
$assert(str_contains($ttlockSettingsHtml, 'id="hospitality-ttlock-settings-modal"'), 'La configuración TTLock se renderiza dentro de un modal CorePines.');
$assert(str_contains($ttlockSettingsHtml, 'CorePines.openModal(settings'), 'El modal TTLock se abre tras un swap HTMX.');
$assert(str_contains($ttlockSettingsHtml, 'value="client-visible-test"') && str_contains($ttlockSettingsHtml, 'value="user-visible-test"'), 'El modal recupera los campos TTLock no sensibles al editar.');
$assert(!str_contains($ttlockSettingsHtml, 'secret-hidden-test') && !str_contains($ttlockSettingsHtml, 'password-hidden-test') && substr_count($ttlockSettingsHtml, '>Guardado<') >= 1 && substr_count($ttlockSettingsHtml, '>Guardada<') >= 1, 'El modal confirma secretos guardados sin volver a exponerlos.');
$assert(substr_count($ttlockSettingsHtml, '<form') === substr_count($ttlockSettingsHtml, '</form>'), 'La configuración TTLock no introduce formularios HTML desbalanceados.');

$accessTestPermissions->canManage = false;
$_GET = ['access_tab' => 'configuracion', 'open_ttlock_settings' => '1'];
ob_start();
require __DIR__ . '/../views/accesos.php';
$readOnlyAccessHtml = (string) ob_get_clean();
$assert(!str_contains($readOnlyAccessHtml, 'id="hospitality-ttlock-settings-modal"'), 'El usuario con permiso ver no puede abrir el modal de credenciales TTLock.');
$assert(!str_contains($readOnlyAccessHtml, 'hx-post='), 'La vista Accesos en modo lectura no publica acciones POST.');

echo "hospitality_ops_view_render_contract_test: OK\n";
