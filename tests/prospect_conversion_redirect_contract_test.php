<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$router = (string) file_get_contents($root . '/router.php');
$action = (string) file_get_contents($root . '/actions/prospectos/convert.php');

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(str_contains($action, "'client_id' => (int)"), 'La conversión conserva el identificador del cliente creado.');
$assert(str_contains($router, "\$action === 'convert'") && str_contains($router, "header('HX-Retarget: #main-content');"), 'Una conversión HTMX retargetea la ficha del cliente creado.');
$assert(str_contains($router, "header('HX-Reswap: innerHTML');"), 'Una conversión HTMX intercambia el fragmento del cliente creado.');
$assert(str_contains($router, "header('HX-Push-Url: admin.php?' . http_build_query(["), 'Una conversión HTMX actualiza la URL de la ficha del cliente creado.');
$assert(str_contains($router, "include __DIR__ . '/views/clientes.php';"), 'Una conversión HTMX renderiza el fragmento de la ficha del cliente creado.');
$assert(str_contains($router, "((int) (\$_GET['ajax'] ?? 0) !== 1)"), 'Las conversiones API/ajax conservan su respuesta JSON.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
