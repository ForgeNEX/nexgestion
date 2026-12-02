<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Este script solo puede ejecutarse por CLI.\n");
    exit(1);
}

require dirname(__DIR__) . '/config.php';
require dirname(__DIR__) . '/db.php';
require dirname(__DIR__) . '/helpers.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    fwrite(STDERR, "No se pudo inicializar PDO.\n");
    exit(1);
}

if (!defined('APP_CRYPTO_KEY') || strlen((string) APP_CRYPTO_KEY) < 32) {
    fwrite(STDERR, "APP_CRYPTO_KEY no configurada o menor de 32 caracteres.\n");
    exit(1);
}

$opts = getopt('', ['dry-run']);
$dryRun = isset($opts['dry-run']);

$targetKeys = ['smtp_password', 'captcha_secret_key'];
$params = [];
foreach ($targetKeys as $idx => $key) {
    $params[':k' . $idx] = $key;
}

$stmt = $pdo->prepare('SELECT `key`, `value` FROM settings WHERE `key` IN (' . implode(', ', array_keys($params)) . ')');
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

$toUpdate = [];
foreach ($rows as $row) {
    $k = (string) ($row['key'] ?? '');
    $v = (string) ($row['value'] ?? '');
    if ($k === '' || $v === '') {
        continue;
    }
    if (str_starts_with($v, 'enc:v1:')) {
        continue;
    }
    $enc = app_secret_encrypt_string($v);
    if ($enc === '' || $enc === $v) {
        continue;
    }
    $toUpdate[$k] = $enc;
}

if ($toUpdate === []) {
    fwrite(STDOUT, "No hay secretos legacy para migrar.\n");
    exit(0);
}

fwrite(STDOUT, "Se migrarán " . count($toUpdate) . " clave(s): " . implode(', ', array_keys($toUpdate)) . "\n");
if ($dryRun) {
    fwrite(STDOUT, "Dry-run activo: no se escribieron cambios.\n");
    exit(0);
}

try {
    $pdo->beginTransaction();
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $upsert = $pdo->prepare("
            INSERT INTO settings (key, value)
            VALUES (:key, :value)
            ON CONFLICT(key) DO UPDATE SET value = excluded.value
        ");
    } else {
        $upsert = $pdo->prepare("
            INSERT INTO settings (`key`, `value`)
            VALUES (:key, :value)
            ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)
        ");
    }

    foreach ($toUpdate as $key => $value) {
        $upsert->execute([':key' => $key, ':value' => $value]);
    }
    $pdo->commit();
    fwrite(STDOUT, "Migración completada.\n");
    exit(0);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Error en migración: " . $e->getMessage() . "\n");
    exit(1);
}

