<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$guard = $root . '/tools/refactor-audit/core-form-guard.php';
$run = static function (string $files) use ($guard, $root): array {
    $command = escapeshellarg(PHP_BINARY)
        . ' ' . escapeshellarg($guard)
        . ' --files=' . escapeshellarg($files)
        . ' 2>&1';
    $output = [];
    $status = 0;
    exec($command, $output, $status);
    return [$status, implode("\n", $output)];
};

[$profileStatus, $profileOutput] = $run('views/perfil.php,views/partials/core_form_field.php,views/partials/core_form_choice.php,views/partials/core_action.php');
if ($profileStatus !== 0) {
    fwrite(STDERR, "[FAIL] La superficie migrada debe pasar el guard CoreForm.\n{$profileOutput}\n");
    exit(1);
}

[$legacyStatus, $legacyOutput] = $run('tests/fixtures/core_form_guard/local_visual_control.php');
if ($legacyStatus === 0 || !str_contains($legacyOutput, 'utilidades visuales locales')) {
    fwrite(STDERR, "[FAIL] El guard debe rechazar controles y acciones con presentación local.\n{$legacyOutput}\n");
    exit(1);
}

echo "core_form_guard_test: OK\n";
