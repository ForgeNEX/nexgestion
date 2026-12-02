<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$adapterPath = $root . '/modules/firmas_digitales/lib/legacy_contracts_adapter.php';
require_once $adapterPath;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('PRAGMA foreign_keys = ON');
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec("INSERT INTO clients (id, name) VALUES (7, 'Cliente Legacy')");
$pdo->exec((string) file_get_contents($root . '/modules/contracts/db/install.sqlite.sql'));

$snapshot = '<article><h1>Contrato legacy</h1></article>';
$statement = $pdo->prepare(
    "INSERT INTO mod_contracts
        (client_id, title, content, status, signer_name, signer_email, signer_ip,
         signature_data, signed_html_snapshot, signature_token_created_at, signed_at,
         signature_failed_attempts, created_at, updated_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
);
$statement->execute([
    7,
    'Contrato Legacy',
    'Contenido original',
    'signed',
    'Ana Legacy',
    'ana@example.test',
    '198.51.100.10',
    'data:image/png;base64,not-exported-by-adapter',
    $snapshot,
    '2026-07-30 10:00:00',
    '2026-07-30 10:05:00',
    0,
    '2026-07-30 09:00:00',
    '2026-07-30 10:05:00',
]);

$adapter = new FirmasDigitalesLegacyContractsAdapter();
$envelope = $adapter->findByContractId($pdo, 1);
if (!is_array($envelope)) {
    throw new RuntimeException('No se pudo adaptar el contrato legacy.');
}
if (($envelope['state'] ?? null) !== 'signed' || ($envelope['profile'] ?? null) !== 'simple') {
    throw new RuntimeException('El estado/perfil legacy no se normalizó correctamente.');
}
if (($envelope['validation']['status'] ?? null) !== 'indeterminate') {
    throw new RuntimeException('Una firma gráfica legacy no puede marcarse como válida.');
}
if (($envelope['validation']['qualification'] ?? null) !== 'simple') {
    throw new RuntimeException('La firma gráfica legacy debe conservar cualificación simple.');
}
if (($envelope['document']['content_sha256'] ?? null) !== hash('sha256', $snapshot)) {
    throw new RuntimeException('El hash del snapshot legacy no coincide.');
}
if (($envelope['source']['client_name'] ?? null) !== 'Cliente Legacy') {
    throw new RuntimeException('No se resolvió el cliente vinculado.');
}
if (array_key_exists('signature_data', $envelope)) {
    throw new RuntimeException('El adaptador no debe exportar el PNG de firma.');
}
if (($envelope['signers'][0]['evidence']['has_graphic_signature'] ?? false) !== true) {
    throw new RuntimeException('Falta la evidencia de presencia de firma gráfica.');
}

if ($adapter->findByContractId($pdo, 999) !== null) {
    throw new RuntimeException('Un contrato inexistente no debe producir envelope.');
}

$oldPdo = new PDO('sqlite::memory:');
$oldPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$oldPdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$oldPdo->exec("INSERT INTO clients (id, name) VALUES (8, 'Cliente Antiguo')");
$oldPdo->exec(
    "CREATE TABLE mod_contracts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        client_id INTEGER NOT NULL,
        title TEXT NOT NULL,
        status TEXT NOT NULL DEFAULT 'draft',
        FOREIGN KEY (client_id) REFERENCES clients(id)
    )"
);
$oldPdo->exec("INSERT INTO mod_contracts (client_id, title, status) VALUES (8, 'Contrato Antiguo', 'draft')");
$oldEnvelope = $adapter->findByContractId($oldPdo, 1);
if (!is_array($oldEnvelope) || ($oldEnvelope['state'] ?? null) !== 'draft') {
    throw new RuntimeException('El adaptador no tolera el esquema legacy mínimo.');
}
if (($oldEnvelope['document']['snapshot_status'] ?? null) !== 'missing') {
    throw new RuntimeException('El esquema legacy mínimo debe marcar snapshot ausente.');
}

echo "signatures_legacy_contract_adapter_test: OK\n";
