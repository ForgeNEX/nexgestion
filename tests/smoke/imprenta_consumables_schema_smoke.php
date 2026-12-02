<?php

declare(strict_types=1);

/**
 * Smoke manual para aplicar el SQL puntual de consumibles de imprenta.
 *
 * Este archivo es deliberadamente mutante y solo puede ejecutarse desde CLI
 * pasando --execute de forma explícita.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("CLI only.\n");
}

$usage = static function (string $script): never {
    fwrite(STDOUT, "Uso: php tests/smoke/{$script} --execute\n");
    exit(2);
};

$script = basename((string) ($argv[0] ?? 'imprenta_consumables_schema_smoke.php'));
if ($argc !== 2 || ($argv[1] ?? '') !== '--execute') {
    $usage($script);
}

$root = dirname(__DIR__, 2);
$sqlPath = $root . '/modules/imprenta_ops/db/consumables_update.sql';
$sql = is_file($sqlPath) ? file_get_contents($sqlPath) : false;
if (!is_string($sql)) {
    fwrite(STDERR, "No se encontró el SQL de consumibles: {$sqlPath}\n");
    exit(1);
}

require_once $root . '/config.php';

try {
    if (DB_DRIVER === 'sqlite') {
        $pdo = new PDO('sqlite:' . DB_PATH, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    } else {
        $pdo = new PDO(
            DB_DRIVER . ':host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME,
            DB_USER,
            DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
    }

    $statements = explode(';', $sql);
    foreach ($statements as $statement) {
        $statement = trim($statement);
        if ($statement !== '') {
            $pdo->exec($statement);
        }
    }

    fwrite(STDOUT, "SQL de consumibles ejecutado correctamente.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, "Error ejecutando el SQL de consumibles: {$exception->getMessage()}\n");
    exit(1);
}
