<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\CustomFields\CustomFieldService;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "custom_fields_module_uninstall_test: SKIPPED (SQLite no disponible)\n";
    exit(0);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('PRAGMA foreign_keys = ON');
$pdo->exec('CREATE TABLE custom_field_definitions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    owner_module_slug TEXT NOT NULL,
    entity_type TEXT NOT NULL,
    field_key TEXT NOT NULL
)');
$pdo->exec('CREATE TABLE custom_field_values (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    field_id INTEGER NOT NULL,
    entity_type TEXT NOT NULL,
    entity_id INTEGER NOT NULL,
    FOREIGN KEY(field_id) REFERENCES custom_field_definitions(id) ON DELETE CASCADE
)');

$pdo->exec("INSERT INTO custom_field_definitions (owner_module_slug, entity_type, field_key) VALUES ('energia', 'client', 'iban_cliente')");
$energiaFieldId = (int) $pdo->lastInsertId();
$pdo->exec("INSERT INTO custom_field_definitions (owner_module_slug, entity_type, field_key) VALUES ('otro_modulo', 'client', 'codigo_externo')");
$otherFieldId = (int) $pdo->lastInsertId();
$pdo->exec("INSERT INTO custom_field_values (field_id, entity_type, entity_id) VALUES ({$energiaFieldId}, 'client', 10)");
$pdo->exec("INSERT INTO custom_field_values (field_id, entity_type, entity_id) VALUES ({$otherFieldId}, 'client', 10)");

$cleanup = CustomFieldService::deleteDefinitionsOwnedByModule($pdo, 'energia');
$assert(($cleanup['ok'] ?? false) === true, 'La limpieza por propietario debe completarse.');
$assert((int) ($cleanup['definitions_deleted'] ?? 0) === 1, 'Debe eliminar exactamente la definición de Energía.');
$assert((int) ($cleanup['values_deleted'] ?? 0) === 1, 'Debe eliminar los valores de la definición de Energía.');
$assert((int) $pdo->query("SELECT COUNT(*) FROM custom_field_definitions WHERE owner_module_slug = 'energia'")->fetchColumn() === 0, 'La definición de Energía no debe permanecer.');
$assert((int) $pdo->query("SELECT COUNT(*) FROM custom_field_values WHERE field_id = {$energiaFieldId}")->fetchColumn() === 0, 'Los valores de Energía no deben permanecer.');
$assert((int) $pdo->query("SELECT COUNT(*) FROM custom_field_definitions WHERE owner_module_slug = 'otro_modulo'")->fetchColumn() === 1, 'No se debe eliminar la definición de otro módulo.');
$assert((int) $pdo->query("SELECT COUNT(*) FROM custom_field_values WHERE field_id = {$otherFieldId}")->fetchColumn() === 1, 'No se debe eliminar el valor de otro módulo.');

echo "custom_fields_module_uninstall_test: OK\n";
