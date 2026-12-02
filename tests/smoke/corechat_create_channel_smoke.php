<?php

declare(strict_types=1);

/**
 * Smoke manual para crear un canal de CoreChat.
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

$script = basename((string) ($argv[0] ?? 'corechat_create_channel_smoke.php'));
if ($argc !== 2 || ($argv[1] ?? '') !== '--execute') {
    $usage($script);
}

$root = dirname(__DIR__, 2);
require_once $root . '/actions/corechat/_common.php';

if (!isset($pdo) || !$pdo instanceof PDO) {
    fwrite(STDERR, "No se pudo obtener la conexión PDO del CRM.\n");
    exit(1);
}

$result = corechat_create_channel(
    $pdo,
    ['id' => 1, 'group_id' => 1],
    'Test Channel 1',
    '',
    'ops'
);

fwrite(STDOUT, print_r($result, true));
exit(($result['ok'] ?? false) === true ? 0 : 1);
