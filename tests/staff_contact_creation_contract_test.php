<?php
declare(strict_types=1);

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$router = (string) file_get_contents($baseDir . '/api/index.php');
$capabilities = (string) file_get_contents($baseDir . '/api/StaffCapabilities.php');
$staff = (string) file_get_contents($baseDir . '/api/resources/StaffResource.php');
$clients = (string) file_get_contents($baseDir . '/api/resources/ClientsResource.php');
$prospects = (string) file_get_contents($baseDir . '/api/resources/ProspectsResource.php');
$service = (string) file_get_contents($baseDir . '/src/Application/Service/ContactCreationService.php');
$mobileSheet = (string) file_get_contents($baseDir . '/app_android_flutter/lib/features/records/contact_create_sheet.dart');
$openapi = json_decode((string) file_get_contents($baseDir . '/api/staff-openapi.json'), true);

$assert(str_contains($capabilities, "'create' => \$this->allowsCore(\$groupId, 'clientes.crear')"), 'Clientes staff expone crear con el permiso core correspondiente.');
$assert(str_contains($capabilities, "'create' => \$this->allowsCore(\$groupId, 'prospectos.crear')"), 'Prospectos staff expone crear con el permiso core correspondiente.');
$assert(str_contains($router, "'POST',   '/staff/clients'") && str_contains($router, 'clientStore()'), 'La ruta POST staff de clientes está registrada.');
$assert(str_contains($router, "'POST',   '/staff/prospects'") && str_contains($router, 'prospectStore()'), 'La ruta POST staff de prospectos está registrada.');
$assert(str_contains($staff, "require(\$session, 'clients', 'create')") && str_contains($staff, "require(\$session, 'prospects', 'create')"), 'Las dos altas staff exigen autorización de crear.');
$assert(str_contains($clients, 'ContactCreationService') && str_contains($prospects, 'ContactCreationService') && str_contains($staff, 'ContactCreationService'), 'API externa y staff reutilizan el servicio canónico de creación.');
$assert(str_contains($service, 'IdentityProfile') && str_contains($service, 'Una empresa debe identificarse con CIF.') && str_contains($service, 'La razón social es obligatoria'), 'El servicio aplica la identidad canónica y exige razón social/CIF para empresas.');
$assert(str_contains($mobileSheet, "_isCompany ? 'Razón social'") && str_contains($mobileSheet, "DropdownMenuItem(value: 'cif'") && str_contains($mobileSheet, "DropdownMenuItem(value: 'passport'"), 'La hoja móvil adapta razón social y documentos al tipo de contacto.');
$assert(str_contains($service, 'Ya existe un ') && str_contains($service, 'app_webhook') && str_contains($service, 'after_client_create'), 'El servicio conserva duplicados, webhooks y hook de cliente.');
$assert(is_array($openapi) && isset($openapi['paths']['/staff/clients']['post'], $openapi['paths']['/staff/prospects']['post']), 'OpenAPI documenta ambas altas staff.');

if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    require_once $baseDir . '/src/Application/Service/ContactCreationService.php';
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, client_type TEXT, lifecycle_stage TEXT, email TEXT, dni TEXT, document_type TEXT, nationality TEXT, created_at TEXT, updated_at TEXT)');
    $pdo->exec('CREATE TABLE prospects (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, prospect_type TEXT, status TEXT, email TEXT, dni TEXT, document_type TEXT, nationality TEXT, created_at TEXT, updated_at TEXT)');
    $service = new App\Application\Service\ContactCreationService($pdo);
    $client = $service->createClient(['name' => 'Cliente móvil', 'email' => 'movil@example.test']);
    $prospect = $service->createProspect(['name' => 'Prospecto móvil', 'email' => 'prospecto@example.test']);
    $duplicate = $service->createClient(['name' => 'Duplicado', 'email' => 'movil@example.test']);
    $company = $service->createClient(['name' => 'ForgeNEX SL', 'client_type' => 'empresa', 'document_type' => 'cif', 'dni' => 'b12345678']);
    $companyWithoutCif = $service->createClient(['name' => 'Sin CIF SL', 'client_type' => 'empresa']);
    $companyWithoutName = $service->createProspect(['prospect_type' => 'empresa', 'document_type' => 'cif', 'dni' => 'B12345678']);
    $personWithCif = $service->createProspect(['name' => 'Persona inválida', 'prospect_type' => 'persona', 'document_type' => 'cif', 'dni' => 'B12345678']);
    $assert(($client['ok'] ?? false) === true && ($client['data']['client_type'] ?? '') === 'persona', 'La creación canónica inserta un cliente con sus valores por defecto.');
    $assert(($prospect['ok'] ?? false) === true && ($prospect['data']['status'] ?? '') === 'nuevo', 'La creación canónica inserta un prospecto con sus valores por defecto.');
    $assert(($duplicate['status'] ?? 0) === 409, 'La creación canónica rechaza correos duplicados.');
    $assert(($company['ok'] ?? false) === true && ($company['data']['document_type'] ?? '') === 'cif', 'La empresa se crea con razón social y CIF.');
    $assert(($companyWithoutCif['status'] ?? 0) === 422, 'La empresa sin CIF se rechaza.');
    $assert(($companyWithoutName['status'] ?? 0) === 422, 'La empresa sin razón social se rechaza.');
    $assert(($personWithCif['status'] ?? 0) === 422, 'La persona no admite CIF.');
} else {
    echo '[SKIP] SQLite no está disponible para probar la creación canónica.' . PHP_EOL;
}

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
