<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$modulePath = $root . '/modules/contracts';
$manifest = json_decode((string) file_get_contents($modulePath . '/manifest.json'), true);
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(is_array($manifest), 'contracts: manifest JSON válido');
if (!is_array($manifest)) {
    exit(1);
}

$assert(in_array('crm.signatures.core', (array) ($manifest['consumes'] ?? []), true), 'contracts declara consumo de crm.signatures.core');

$expectedActions = [
    'create_signature_envelope' => 'create_signature_envelope.php',
    'start_signature_envelope' => 'start_signature_envelope.php',
    'get_signature_envelope_status' => 'get_signature_envelope_status.php',
    'validate_signature_envelope' => 'validate_signature_envelope.php',
    'get_signature_evidence' => 'get_signature_evidence.php',
];
$declared = [];
foreach ((array) ($manifest['actions'] ?? []) as $action) {
    if (is_array($action)) {
        $declared[(string) ($action['id'] ?? '')] = $action;
    }
}
foreach ($expectedActions as $actionId => $file) {
    $entry = $declared[$actionId] ?? [];
    $assert(($entry['file'] ?? '') === $file, 'contracts declara la acción ' . $actionId);
    $assert(is_file($modulePath . '/actions/' . $file), 'contracts implementa ' . $file);
}

$invokerSource = (string) file_get_contents($root . '/src/Modulos/CapabilityInvoker.php');
$consumerSource = implode("\n", [
    (string) file_get_contents($modulePath . '/actions/_signature_core.php'),
    (string) file_get_contents($modulePath . '/actions/create_signature_envelope.php'),
]);
$panelSource = (string) file_get_contents($modulePath . '/views/panel.php');
$assert(str_contains($invokerSource, 'obtenerAccionPorCapacidad'), 'El core expone resolución de acciones por capability');
$assert(str_contains($consumerSource, "'crm.signatures.core'"), 'contracts invoca la capability por contrato');
$assert(!str_contains($consumerSource, '/modules/firmas_digitales/'), 'contracts no carga rutas del proveedor de firmas');
$assert(!str_contains($consumerSource, 'mod_signatures_'), 'contracts no consulta tablas internas del proveedor');
$assert(str_contains($panelSource, "module_hero.php") && str_contains($panelSource, "core_list_surface.php"), 'contracts reutiliza hero y superficie CoreList');
$assert(str_contains($panelSource, "core_table_toolbar.php") && str_contains($panelSource, "core_table_footer.php"), 'contracts reutiliza toolbar y paginador del core');
$assert(str_contains($panelSource, "'data-core-list-contract' => 'v1'"), 'contracts declara el contrato CoreList v1');
$assert(str_contains($panelSource, "ob_start();\n        \$tableToolbarAttributes = ['data-core-list-toolbar' => 'contracts'];"), 'contracts aísla el toolbar en su propio buffer de salida');
$assert(!str_contains($panelSource, 'LIMIT 250'), 'contracts no mantiene el límite fijo legacy de 250 filas');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
