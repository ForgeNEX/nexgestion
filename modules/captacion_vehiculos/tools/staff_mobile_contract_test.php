<?php

declare(strict_types=1);

$manifest = json_decode(
    (string) file_get_contents(__DIR__ . '/../manifest.json'),
    true,
    512,
    JSON_THROW_ON_ERROR
);
$contract = $manifest['staff_mobile'] ?? null;
if (!is_array($contract) || ($contract['screen_type'] ?? '') !== 'vehicle_capture_v1') {
    throw new RuntimeException('El manifest no declara vehicle_capture_v1.');
}

$requiredOperations = [
    'board', 'detail', 'new_schema', 'duplicate_check', 'duplicate_confirm',
    'create', 'update_status', 'claim', 'transfer_request', 'activity_schema',
    'contact_create', 'followup_create', 'followup_complete',
];
$declaredOperations = array_column($contract['operations'] ?? [], 'id');
foreach ($requiredOperations as $operation) {
    if (!in_array($operation, $declaredOperations, true)) {
        throw new RuntimeException('Falta la operación móvil: ' . $operation);
    }
}

$adapterPath = __DIR__ . '/../' . (string) ($contract['adapter'] ?? '');
if (!is_file($adapterPath)) {
    throw new RuntimeException('No existe el adaptador staff_mobile.');
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['current_user'] = ['id' => 27, 'group_id' => 8, 'name' => 'Prueba móvil'];

// El contrato se prueba aislado del arranque web del core; estas dos funciones
// evitan que el include de helpers intente abrir la sesión web del preview.
if (!function_exists('s')) {
    function s(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('auth_get_current_user')) {
    function auth_get_current_user(?PDO $unused = null): ?array { return $GLOBALS['current_user'] ?? null; }
}
$pdo->exec('CREATE TABLE cv_opciones (id INTEGER PRIMARY KEY AUTOINCREMENT, lista TEXT, clave TEXT, etiqueta TEXT, color TEXT, icono TEXT, orden INTEGER DEFAULT 0, es_defecto INTEGER DEFAULT 0, oculto INTEGER DEFAULT 0, es_sistema INTEGER DEFAULT 0, created_at TEXT)');
$pdo->exec('CREATE TABLE cv_campos (clave TEXT PRIMARY KEY, obligatorio INTEGER DEFAULT 0)');

require_once __DIR__ . '/../includes/dominio.php';
$fingerprint = cv_dup_huella([
    'tel1' => '600 000 001',
    'nombre' => 'Propietario Móvil',
]);
$token = cv_dup_token_crear('confirmado', $fingerprint);
if (!cv_dup_token_valido($token, 'confirmado', $fingerprint)) {
    throw new RuntimeException('El token HMAC de duplicados no se valida.');
}
if (cv_dup_token_valido($token, 'confirmado', sha1('otra huella'))) {
    throw new RuntimeException('El token HMAC acepta una huella distinta.');
}

$adapter = require $adapterPath;
if (!is_callable($adapter)) {
    throw new RuntimeException('El adaptador staff_mobile no devuelve un callable.');
}

echo "captacion_vehiculos_staff_mobile_contract_test: OK\n";
