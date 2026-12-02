<?php
declare(strict_types=1);

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$guard = $baseDir . '/tools/refactor-audit/core-list-guard.php';
$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};
$run = static function (string $file, array $extraArgs = []) use ($guard, $baseDir): array {
    $command = escapeshellarg(PHP_BINARY)
        . ' ' . escapeshellarg($guard)
        . ' --require-v2 --files=' . escapeshellarg($file);
    foreach ($extraArgs as $arg) {
        $command .= ' ' . $arg;
    }
    $lines = [];
    $status = 0;
    exec('cd ' . escapeshellarg($baseDir) . ' && ' . $command . ' 2>&1', $lines, $status);
    return [$status, implode("\n", $lines)];
};

[$validStatus, $validOutput] = $run('tests/fixtures/core_list_v2_valid.php');
$assert($validStatus === 0, 'El guard acepta una vista que delega todo el chrome al compositor v2.');

[$manualStatus, $manualOutput] = $run('tests/fixtures/core_list_v2_manual_chrome.php');
$assert($manualStatus !== 0 && str_contains($manualOutput, 'chrome local'), 'El guard rechaza partials de chrome local en una vista v2.');

[$incompleteStatus, $incompleteOutput] = $run('tests/fixtures/core_list_v2_incomplete.php');
$assert($incompleteStatus !== 0 && str_contains($incompleteOutput, 'contrato completo'), 'El guard rechaza una superficie v2 sin definición, estado, resultado y compositor.');

[$columnsStatus, $columnsOutput] = $run(
    'tests/fixtures/core_list_v2_columns_valid.php',
    ['--require-columns-surface=guard_fixture']
);
$assert($columnsStatus === 0 && str_contains($columnsOutput, 'contrato CoreList v2 completo'), 'El guard acepta una superficie v2 que adopta rows mode columns.');

[$columnsMissingStatus, $columnsMissingOutput] = $run(
    'tests/fixtures/core_list_v2_columns_missing.php',
    ['--require-columns-surface=guard_fixture']
);
$assert($columnsMissingStatus !== 0 && str_contains($columnsMissingOutput, 'modo columns'), 'El guard rechaza una superficie v2 declarativa sin modo columns.');

[$tasksStatus, $tasksOutput] = $run('views/tareas.php');
$assert($tasksStatus === 0 && str_contains($tasksOutput, 'modos no tabla'), 'El guard permite chrome v1 marcado y acotado a modos no tabulares de una vista v2.');

[$notesStatus, $notesOutput] = $run('views/notas.php');
$assert($notesStatus === 0 && str_contains($notesOutput, 'modos no tabla'), 'El guard admite la variable de modo de un dominio al acotar chrome no tabular.');

[$roomsStatus, $roomsOutput] = $run(
    'modules/hospitality_ops/views/habitaciones.php',
    ['--require-columns-surface=hospitality-units']
);
$assert($roomsStatus === 0 && str_contains($roomsOutput, 'contrato CoreList v2 completo'), 'El guard valida el piloto columns de Habitaciones.');

[$staysStatus, $staysOutput] = $run(
    'modules/hospitality_ops/views/estancias.php',
    ['--require-columns-surface=hospitality-stays']
);
$assert($staysStatus === 0 && str_contains($staysOutput, 'contrato CoreList v2 completo'), 'El guard valida el piloto columns de Estancias sin inspeccionar su sublistado de cobros.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
