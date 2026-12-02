<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "core_identity_profile_migration_test: SKIPPED\n";
    exit(0);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT NOT NULL, dni TEXT)');
$pdo->exec('CREATE TABLE prospects (id INTEGER PRIMARY KEY, name TEXT NOT NULL, dni TEXT)');
$pdo->exec('CREATE TABLE custom_field_definitions (id INTEGER PRIMARY KEY AUTOINCREMENT, owner_module_slug TEXT NOT NULL, entity_type TEXT NOT NULL, field_key TEXT NOT NULL, label TEXT NOT NULL, field_type TEXT NOT NULL, is_required INTEGER NOT NULL DEFAULT 0, options_json TEXT, settings_json TEXT, is_active INTEGER NOT NULL DEFAULT 1, sort_order INTEGER NOT NULL DEFAULT 100)');
$pdo->exec('CREATE TABLE custom_field_values (field_id INTEGER NOT NULL, entity_type TEXT NOT NULL, entity_id INTEGER NOT NULL, value_text TEXT, FOREIGN KEY(field_id) REFERENCES custom_field_definitions(id) ON DELETE CASCADE)');
$pdo->exec("INSERT INTO clients (id, name, dni) VALUES (7, 'Titular legado', 'X1234567L')");
$insertDefinition = $pdo->prepare('INSERT INTO custom_field_definitions (owner_module_slug, entity_type, field_key, label, field_type) VALUES (?,?,?,?,?)');
$insertValue = $pdo->prepare('INSERT INTO custom_field_values (field_id, entity_type, entity_id, value_text) VALUES (?,?,?,?)');
foreach ([
    ['tipo_documento_identidad', 'NIE', 'select'],
    ['nacionalidad', 'España', 'text'],
    ['iban_cliente', 'es91 2100 0418 4502 0005 1332', 'text'],
] as [$key, $value, $type]) {
    $insertDefinition->execute(['energia', 'client', $key, $key, $type]);
    $insertValue->execute([(int) $pdo->lastInsertId(), 'client', 7, $value]);
}
$insertDefinition->execute(['energia', 'client', 'clasificacion_energia', 'Clasificación energética del titular', 'select']);

$sql = (string) file_get_contents($root . '/db/migrations/sqlite/20260810_000142_add_core_identity_profile.sql');
foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
    $pdo->exec($statement);
}

$row = $pdo->query('SELECT document_type, nationality, iban FROM clients WHERE id = 7')->fetch(PDO::FETCH_ASSOC);
$assert(($row['document_type'] ?? '') === 'nie', 'El backfill debe normalizar NIE desde el custom field histórico.');
$assert(($row['nationality'] ?? '') === 'España', 'El backfill debe mover la nacionalidad al core.');
$assert(($row['iban'] ?? '') === 'ES9121000418450200051332', 'El backfill debe normalizar el IBAN al core.');
$assert((int) $pdo->query("SELECT COUNT(*) FROM custom_field_definitions WHERE field_key IN ('tipo_documento_identidad','nacionalidad','iban_cliente')")->fetchColumn() === 0, 'Los campos históricos de identidad deben desaparecer del catálogo custom.');
$assert((int) $pdo->query("SELECT COUNT(*) FROM custom_field_definitions WHERE field_key = 'clasificacion_energia'")->fetchColumn() === 1, 'La clasificación energética debe permanecer como custom field de Energia.');

echo "core_identity_profile_migration_test: OK\n";
