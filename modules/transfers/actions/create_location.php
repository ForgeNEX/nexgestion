<?php

require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../lib.php';
require_once dirname(__DIR__, 2) . '/db.php';
require_once dirname(__DIR__, 2) . '/helpers.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/src/Modulos/GestorModulos.php';

$guard = transfers_action_bootstrap($pdo);
if (!$guard['ok']) return $guard;
$name = trim((string) ($_POST['name'] ?? ''));
$type = strtolower(trim((string) ($_POST['type'] ?? 'municipality')));
if ($name === '' || mb_strlen($name) > 190 || !in_array($type, ['airport', 'municipality'], true)) {
    transfers_action_fail(422, 'Indica un nombre y tipo de ruta válidos.');
}
$prices = [];
foreach (['1_4', '5_8', '9_11'] as $bucket) {
    $value = filter_var($_POST['price_' . $bucket] ?? 0, FILTER_VALIDATE_FLOAT);
    if ($value === false || $value < 0 || $value > 99999) transfers_action_fail(422, 'Las tarifas deben ser números positivos.');
    $prices[$bucket] = round((float) $value, 2);
}
try {
    $stmt = $pdo->prepare("INSERT INTO mod_transfers_locations (name, slug, type, price_1_4, price_5_8, price_9_11, status) VALUES (:name, :slug, :type, :price_1_4, :price_5_8, :price_9_11, 'active')");
    $stmt->execute([':name' => $name, ':slug' => transfers_slugify($name), ':type' => $type, ':price_1_4' => $prices['1_4'], ':price_5_8' => $prices['5_8'], ':price_9_11' => $prices['9_11']]);
} catch (Throwable $e) {
    transfers_action_fail(422, 'No se pudo guardar la ruta; revisa que no exista otra con el mismo nombre.');
}
transfers_action_redirect('admin.php?view=transfers_catalogo&notice=location_created');
