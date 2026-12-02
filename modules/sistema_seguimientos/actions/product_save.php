<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_config.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$name = trim((string)gpc_post('name', ''));
if ($name === '') return ['ok' => false, 'error' => 'Nombre requerido.'];
$sku = trim((string)gpc_post('sku', '')) ?: null;
$category = trim((string)gpc_post('category', '')) ?: null;
$price = (float)gpc_post('price', 0);
$currency = strtoupper(trim((string)gpc_post('currency', 'EUR'))) ?: 'EUR';
$desc = trim((string)gpc_post('description', '')) ?: null;
try {
    $pdo->prepare("INSERT INTO mod_gpc_products (name, sku, category, price, currency, description) VALUES (?,?,?,?,?,?)")
        ->execute([$name, $sku, $category, $price, $currency, $desc]);
    $_GET['tab'] = 'products';
    return ['ok' => true, 'message' => 'Producto añadido.'];
} catch (Throwable $e) { return ['ok' => false, 'error' => 'Error: ' . $e->getMessage()]; }
