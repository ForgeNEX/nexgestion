<?php
declare(strict_types=1);

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$guard = $baseDir . '/tools/refactor-audit/core-states-guard.php';
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$run = static function (array $args = []) use ($guard, $baseDir): array {
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($guard);
    foreach ($args as $arg) {
        $command .= ' ' . $arg;
    }

    $lines = [];
    $status = 0;
    exec('cd ' . escapeshellarg($baseDir) . ' && ' . $command . ' 2>&1', $lines, $status);

    return [$status, implode("\n", $lines)];
};

[$pilotStatus, $pilotOutput] = $run(['--surface=prospectos-list,clientes-list']);
$assert(
    $pilotStatus === 0
        && str_contains($pilotOutput, 'prospectos-list')
        && str_contains($pilotOutput, 'clientes-list'),
    'El guard acepta las superficies piloto adoptadas de Prospectos y Clientes.'
);

[$validFixtureStatus, $validFixtureOutput] = $run([
    '--surface=fixture-valid:tests/fixtures/core_states_guard/valid.php',
    '--require-error',
]);
$assert(
    $validFixtureStatus === 0 && str_contains($validFixtureOutput, 'fixture-valid'),
    'El guard acepta una fixture que delega empty/no_results/error en CoreStates.'
);

[$localMarkupStatus, $localMarkupOutput] = $run([
    '--surface=fixture-local:tests/fixtures/core_states_guard/local_markup.php',
]);
$assert(
    $localMarkupStatus !== 0 && str_contains($localMarkupOutput, 'utilidades físicas'),
    'El guard rechaza markup local de estados en una superficie adoptada.'
);

[$missingStatus, $missingOutput] = $run([
    '--surface=fixture-missing:tests/fixtures/core_states_guard/missing_core_state.php',
]);
$assert(
    $missingStatus !== 0 && str_contains($missingOutput, 'core_state.php'),
    'El guard rechaza superficies adoptadas que no delegan en core_state.php.'
);

[$unknownStatus, $unknownOutput] = $run(['--surface=desconocida']);
$assert(
    $unknownStatus !== 0 && str_contains($unknownOutput, 'Superficie CoreStates desconocida'),
    'El guard falla cerrado ante superficies no registradas.'
);

[$usageStatus, $usageOutput] = $run();
$assert(
    $usageStatus !== 0 && str_contains($usageOutput, '--surface'),
    'El guard exige opt-in explícito por superficie.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
