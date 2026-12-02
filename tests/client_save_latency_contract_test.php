<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$service = (string) file_get_contents($root . '/src/Geo/AddressAutocompleteService.php');
$create = (string) file_get_contents($root . '/actions/clients/create.php');
$update = (string) file_get_contents($root . '/actions/clients/update.php');
$prospectCreate = (string) file_get_contents($root . '/actions/prospectos/create.php');
$prospectUpdate = (string) file_get_contents($root . '/actions/prospectos/update.php');
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(
    str_contains($service, 'float $timeoutSeconds = 6.0')
        && str_contains($service, "'timeout' => \$timeoutSeconds"),
    'El servicio permite acotar el timeout por consumidor sin alterar el valor general del autocompletado.'
);

foreach (['crear' => $create, 'editar' => $update] as $operation => $source) {
    $assert(
        str_contains($source, "search(\$geoQuery, 1, 'es', 0.75)")
            && !str_contains($source, '$geoQueries')
            && !str_contains($source, "search(\$geoQuery, 1, '')"),
        "Al {$operation} un cliente, la geocodificación es un único intento de hasta 750 ms."
    );
}

foreach ([
    'crear cliente' => $create,
    'editar cliente' => $update,
    'crear prospecto' => $prospectCreate,
    'editar prospecto' => $prospectUpdate,
] as $operation => $source) {
    $assert(
        preg_match("/core_notif_push_users\\([\\s\\S]*?'in_app'\\s*\\);/", $source) === 1,
        "Al {$operation}, la notificación operativa no espera un correo SMTP síncrono."
    );
}

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
