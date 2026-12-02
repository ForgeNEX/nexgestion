<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$moduleRoot = $root . '/modules/firmas_digitales';
$manifestPath = $moduleRoot . '/manifest.json';
$manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);

foreach (['install_sql_mysql', 'install_sql_sqlite', 'uninstall_sql_mysql', 'uninstall_sql_sqlite'] as $key) {
    $relativePath = (string) ($manifest[$key] ?? '');
    if ($relativePath === '' || !is_file($moduleRoot . '/' . $relativePath)) {
        throw new RuntimeException('Falta el script declarado en el manifiesto: ' . $key);
    }
}

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "signatures_module_schema_contract_test: SKIPPED (pdo_sqlite unavailable)\n";
    exit(0);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('PRAGMA foreign_keys = ON');

$installSql = (string) file_get_contents($moduleRoot . '/db/install.sqlite.sql');
$uninstallSql = (string) file_get_contents($moduleRoot . '/db/uninstall.sqlite.sql');
$pdo->exec($installSql);
$pdo->exec($installSql);

$tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE 'mod_signatures_%' ORDER BY name")
    ->fetchAll(PDO::FETCH_COLUMN);
$expectedTables = [
    'mod_signatures_deliveries',
    'mod_signatures_envelopes',
    'mod_signatures_events',
    'mod_signatures_evidence_packages',
    'mod_signatures_idempotency',
    'mod_signatures_provider_transactions',
    'mod_signatures_signers',
    'mod_signatures_validations',
];
if ($tables !== $expectedTables) {
    throw new RuntimeException('El esquema de firmas no coincide con el contrato base: ' . implode(', ', $tables));
}

$pdo->exec("INSERT INTO mod_signatures_envelopes
    (public_id, source_type, source_id, document_name, mime_type, document_size, content_sha256)
    VALUES ('env-test', 'contracts', '42', 'contrato.pdf', 'application/pdf', 12, '" . str_repeat('a', 64) . "')");
$envelopeId = (int) $pdo->lastInsertId();
$pdo->exec("INSERT INTO mod_signatures_signers
    (envelope_id, public_id, name, email, token_hash)
    VALUES ({$envelopeId}, 'signer-test', 'Ana', 'ana@example.test', '" . str_repeat('b', 64) . "')");
$signerId = (int) $pdo->lastInsertId();
$pdo->exec("INSERT INTO mod_signatures_events
    (envelope_id, signer_id, event_type, dedupe_key, event_hash)
    VALUES ({$envelopeId}, {$signerId}, 'envelope.created', '" . str_repeat('c', 64) . "', '" . str_repeat('d', 64) . "')");

$pdo->exec("INSERT INTO mod_signatures_validations
    (envelope_id, status, policy_version)
    VALUES ({$envelopeId}, 'indeterminate', 'draft-1')");
$validationId = (int) $pdo->lastInsertId();
$statement = $pdo->prepare('INSERT INTO mod_signatures_evidence_packages (envelope_id, validation_id, manifest_json, package_sha256) VALUES (?, ?, ?, ?)');
$statement->execute([$envelopeId, $validationId, '{}', str_repeat('e', 64)]);

$pdo->exec($uninstallSql);
$remaining = (int) $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name LIKE 'mod_signatures_%'")->fetchColumn();
if ($remaining !== 0) {
    throw new RuntimeException('La desinstalación dejó tablas del módulo.');
}

echo "signatures_module_schema_contract_test: OK\n";
