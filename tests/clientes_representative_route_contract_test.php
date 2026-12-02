<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$router = (string) file_get_contents($root . '/router.php');
$list = (string) file_get_contents($root . '/views/partials/clientes/lista.php');
$action = $root . '/actions/clients/create_representative.php';

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(
    str_contains($router, "'create_representative' => 'clientes.crear'"),
    'El alta rápida de representantes desde Clientes exige permiso de crear clientes.'
);
$assert(
    str_contains($list, "router.php?view=clientes&action=create_representative&ajax=1"),
    'El modal de Clientes usa su propia ruta autorizada para crear representantes.'
);
$assert(is_file($action), 'La ruta de Clientes dispone de su acción de representante.');
$assert(
    !is_file($root . '/actions/clients/toggle_portal_login.php'),
    'La acción de portal sin control visible no permanece publicada en Clientes.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
