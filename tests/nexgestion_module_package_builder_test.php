<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$temporary = sys_get_temp_dir() . '/nex_module_builder_' . bin2hex(random_bytes(6));
$module = $temporary . '/source';
$zip = $temporary . '/module.zip';
$smokeZip = $temporary . '/module-smoke.zip';
$snapshot = $temporary . '/module-devkit.json';
mkdir($module . '/views', 0775, true);
file_put_contents($module . '/manifest.json', "{\"slug\":\"builder_demo\",\"version\":\"1.0.0\"}");
file_put_contents($module . '/views/inicio.php', "<?php\ndeclare(strict_types=1);\n");
file_put_contents($snapshot, json_encode([
    'format' => 'nexgestion-module-devkit/v1',
    'contract_fingerprint' => str_repeat('a', 64),
    'package_policy' => ['format' => 'nexgestion-module-package/v1'],
    'module_spec' => ['definition' => ['properties' => ['profile' => ['enum' => ['staff_crud']]]]],
], JSON_THROW_ON_ERROR));

$run = static function (array $arguments) use ($root): array {
    $command = 'python3 ' . escapeshellarg($root . '/scripts/nexgestion-module.py');
    foreach ($arguments as $argument) $command .= ' ' . escapeshellarg($argument);
    $output = [];
    $status = 0;
    exec($command . ' 2>&1', $output, $status);
    return ['status' => $status, 'output' => implode("\n", $output)];
};

$failures = [];
$pack = $run(['pack', $module, $zip]);
if ($pack['status'] !== 0 || !is_file($zip)) $failures[] = 'pack crea un ZIP local fuera del directorio del módulo.';
$inspect = $run(['inspect', $zip]);
$inspection = json_decode($inspect['output'], true);
if ($inspect['status'] !== 0 || ($inspection['package']['slug'] ?? '') !== 'builder_demo' || !array_key_exists('attestation', $inspection) || $inspection['attestation'] !== null) {
    $failures[] = 'inspect devuelve el índice canónico y declara la ausencia de atestación.';
}
$inside = $run(['pack', $module, $module . '/forbidden.zip']);
if ($inside['status'] === 0) $failures[] = 'pack rechaza escribir el ZIP dentro de su directorio fuente.';
$validate = $run(['validate', $module, '--snapshot', $snapshot]);
if ($validate['status'] !== 0 || !str_contains($validate['output'], '"valid": true')) $failures[] = 'validate comprueba un módulo local contra el snapshot descargable.';
$smoke = $run(['smoke', $module, $smokeZip, '--snapshot', $snapshot]);
if ($smoke['status'] !== 0 || !is_file($smokeZip) || !str_contains($smoke['output'], '"attestation": null')) $failures[] = 'smoke valida, compacta e inspecciona el ZIP local sin transferirlo al MCP.';

$remove = static function (string $path) use (&$remove): void {
    if (is_dir($path) && !is_link($path)) foreach (scandir($path) ?: [] as $entry) if ($entry !== '.' && $entry !== '..') $remove($path . DIRECTORY_SEPARATOR . $entry);
    is_dir($path) && !is_link($path) ? @rmdir($path) : @unlink($path);
};
$remove($temporary);

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}
echo "nexgestion_module_package_builder_test: OK\n";
