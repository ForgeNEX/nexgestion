<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/CustomFields/CustomFieldService.php';

use App\CustomFields\CustomFieldService;

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . "\n";
    if (!$condition) {
        $failures++;
    }
};

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "[SKIP] SQLite PDO no está disponible.\n";
    exit(0);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE custom_field_definitions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    owner_module_slug TEXT NOT NULL,
    entity_type TEXT NOT NULL,
    field_key TEXT NOT NULL,
    label TEXT NOT NULL,
    field_type TEXT NOT NULL,
    is_required INTEGER NOT NULL DEFAULT 0,
    options_json TEXT,
    settings_json TEXT,
    is_active INTEGER NOT NULL DEFAULT 1,
    sort_order INTEGER NOT NULL DEFAULT 100,
    created_at TEXT,
    updated_at TEXT
)');
$pdo->exec('CREATE TABLE custom_field_values (
    field_id INTEGER NOT NULL,
    entity_type TEXT NOT NULL,
    entity_id INTEGER NOT NULL,
    value_text TEXT,
    value_number REAL,
    value_date TEXT,
    value_datetime TEXT,
    value_json TEXT,
    created_at TEXT,
    updated_at TEXT,
    PRIMARY KEY (field_id, entity_type, entity_id)
)');

$insert = $pdo->prepare('INSERT INTO custom_field_definitions
    (owner_module_slug, entity_type, field_key, label, field_type, is_required, options_json, settings_json, is_active, sort_order, created_at, updated_at)
    VALUES (?, ?, ?, ?, ?, 0, ?, ?, 1, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
$insert->execute(['crm_core', 'client', 'tipo_documento', 'Tipo de documento', 'select', '["DNI","NIE","Pasaporte","CIF"]', '{}', 10]);
$documentFieldId = (int) $pdo->lastInsertId();
$insert->execute(['crm_core', 'client', 'nacionalidad', 'Nacionalidad', 'text', null, '{}', 20]);

$pdo->exec("INSERT INTO custom_field_definitions
    (owner_module_slug, entity_type, field_key, label, field_type, is_required, options_json, settings_json, is_active, sort_order, created_at, updated_at)
    VALUES
    ('energia', 'client', 'iban_cliente', 'IBAN habitual del cliente', 'text', 1, NULL, '{}', 1, 30, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP),
    ('otro_modulo', 'client', 'codigo_operativo', 'Código operativo', 'text', 1, NULL, '{}', 1, 40, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");

$assert(CustomFieldService::identityKind([
    'field_key' => 'iban_cliente',
    'label' => 'IBAN habitual del cliente',
]) === 'iban', 'El IBAN histórico se reconoce como identidad trasladada al perfil core.');

$clientSaved = CustomFieldService::saveEntityValues($pdo, 'client', 7, [
    'codigo_operativo' => 'OP-7',
]);
$assert(($clientSaved['ok'] ?? false) === true, 'Un IBAN custom legado obligatorio no bloquea el guardado del perfil core.');
$clientValues = CustomFieldService::getEntityValues($pdo, 'client', 7);
$assert(($clientValues['codigo_operativo'] ?? '') === 'OP-7' && !isset($clientValues['iban_cliente']), 'Sólo se persisten custom fields vigentes; el IBAN legado queda fuera del payload custom.');

$prospectDefinitions = CustomFieldService::getDefinitionsForEntity($pdo, 'prospect', true);
$prospectKeys = array_map(static fn (array $definition): string => (string) $definition['field_key'], $prospectDefinitions);
$assert(!in_array('tipo_documento', $prospectKeys, true) && !in_array('nacionalidad', $prospectKeys, true), 'La identidad no se comparte como custom field entre Clientes y Prospectos.');

$saved = CustomFieldService::saveEntityValues($pdo, 'prospect', 41, [
    'tipo_documento' => 'NIE',
    'nacionalidad' => 'España',
]);
$assert(($saved['ok'] ?? false) === true, 'Los campos históricos de identidad se ignoran sin romper el guardado del prospecto.');
$values = CustomFieldService::getEntityValues($pdo, 'prospect', 41);
$assert(!isset($values['tipo_documento']) && !isset($values['nacionalidad']), 'Los valores de identidad ya no se persisten como custom fields.');
$storedField = (int) $pdo->query('SELECT COUNT(*) FROM custom_field_values WHERE entity_type = "prospect" AND entity_id = 41')->fetchColumn();
$assert($storedField === 0, 'La persistencia no crea valores custom de identidad.');

/*
 * EL DESCARTE YA NO ES SILENCIOSO: SE RECHAZA AL CREAR.
 *
 * Todo lo de arriba caracteriza la TOLERANCIA con lo heredado y no cambia: una
 * definicion de identidad que ya estaba no rompe el guardado. Lo que se cierra
 * aqui es la puerta de entrada, que era por donde se colaba el dano: crear hoy
 * "IBAN de la empresa" devolvia ok, pintaba el campo y perdia el valor.
 */

$ibanCreation = CustomFieldService::upsertDefinition($pdo, [
    'entity_type' => 'client',
    'field_key' => 'iban_de_la_empresa',
    'label' => 'IBAN de la empresa',
    'field_type' => 'text',
]);
$assert(($ibanCreation['ok'] ?? true) === false, 'Crear "IBAN de la empresa" se RECHAZA en vez de aceptarse y perder el valor.');
$assert(str_contains((string) ($ibanCreation['error'] ?? ''), 'IBAN'), 'El rechazo dice CUAL es la identidad que se ha pisado.');
$assert(str_contains((string) ($ibanCreation['error'] ?? ''), 'perfil de identidad del core'), 'El rechazo explica donde vive ese dato de verdad.');
$ibanRows = (int) $pdo->query('SELECT COUNT(*) FROM custom_field_definitions WHERE field_key = "iban_de_la_empresa"')->fetchColumn();
$assert($ibanRows === 0, 'La definicion rechazada NO se escribe.');

// La trampa tambien se cierra por la ETIQUETA sola: la clave era inocente.
$labelOnly = CustomFieldService::upsertDefinition($pdo, [
    'entity_type' => 'client',
    'field_key' => 'dato_bancario',
    'label' => 'IBAN secundario',
    'field_type' => 'text',
]);
$assert(($labelOnly['ok'] ?? true) === false, 'Una clave inocente con etiqueta de identidad tambien se rechaza.');

// Y una definicion legitima sigue creandose, guardando y leyendose. Recorrido
// entero: definicion -> valor -> lectura.
$valid = CustomFieldService::upsertDefinition($pdo, [
    'entity_type' => 'client',
    'field_key' => 'preferencia_contacto',
    'label' => 'Preferencia de contacto',
    'field_type' => 'select',
    'options_json' => '["Email","Telefono"]',
    'is_active' => 1,
]);
$assert(($valid['ok'] ?? false) === true, 'Una definicion legitima se crea sin estorbo.');
// `codigo_operativo` viaja porque la fixture lo declara OBLIGATORIO: sin el, el
// guardado se para en la validacion de obligatoriedad y no llegaria a probar nada.
$validSave = CustomFieldService::saveEntityValues($pdo, 'client', 91, ['preferencia_contacto' => 'Email', 'codigo_operativo' => 'OP-91']);
$assert(($validSave['ok'] ?? false) === true, 'La definicion legitima acepta su valor.');
$validRead = CustomFieldService::getEntityValues($pdo, 'client', 91);
$assert(($validRead['preferencia_contacto'] ?? '') === 'Email', 'Y ese valor se lee de vuelta: el recorrido completo funciona.');

// RENOMBRAR una definicion vigente HACIA la trampa es el mismo dano por la otra
// puerta, y se rechaza igual.
$renameIntoTrap = CustomFieldService::upsertDefinition($pdo, [
    'id' => (int) ($valid['id'] ?? 0),
    'entity_type' => 'client',
    'field_key' => 'preferencia_contacto',
    'label' => 'IBAN de contacto',
    'field_type' => 'text',
]);
$assert(($renameIntoTrap['ok'] ?? true) === false, 'Renombrar un campo vigente hacia la identidad tambien se rechaza.');
$stillThere = CustomFieldService::getEntityValues($pdo, 'client', 91);
$assert(($stillThere['preferencia_contacto'] ?? '') === 'Email', 'El rechazo del renombrado no toca el valor ya guardado.');

// LO HEREDADO NO SE ROMPE: la fila de IBAN que ya existia se puede seguir
// editando -desactivar, renombrar hacia fuera- o su administrador se quedaria
// sin forma de sacarla.
$legacyId = (int) $pdo->query('SELECT id FROM custom_field_definitions WHERE field_key = "iban_cliente"')->fetchColumn();
$assert($legacyId > 0, 'La fila heredada de IBAN sigue en la tabla.');
$legacyEdit = CustomFieldService::upsertDefinition($pdo, [
    'id' => $legacyId,
    'entity_type' => 'client',
    'field_key' => 'iban_cliente',
    'label' => 'IBAN habitual del cliente',
    'field_type' => 'text',
    'is_active' => 0,
]);
$assert(($legacyEdit['ok'] ?? false) === true, 'Una definicion de identidad HEREDADA se puede seguir editando y desactivar.');
$legacyRename = CustomFieldService::upsertDefinition($pdo, [
    'id' => $legacyId,
    'entity_type' => 'client',
    'field_key' => 'referencia_bancaria',
    'label' => 'Referencia bancaria',
    'field_type' => 'text',
    'is_active' => 1,
]);
$assert(($legacyRename['ok'] ?? false) === true, 'Y se puede renombrar HACIA FUERA de la identidad, que es la salida del atasco.');

exit($failures === 0 ? 0 : 1);
