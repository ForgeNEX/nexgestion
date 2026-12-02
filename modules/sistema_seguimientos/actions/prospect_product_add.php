<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$pid = (int)gpc_post('prospect_id', 0);
$prodId = (int)gpc_post('product_id', 0);
if ($pid <= 0 || $prodId <= 0) return ['ok' => false, 'error' => 'Datos requeridos.'];
$qty = max(1, (float)gpc_post('qty', 1));
$discount = max(0, min(100, (float)gpc_post('discount_pct', 0)));
try {
    // Obtener precio base del producto
    $stP = $pdo->prepare("SELECT price FROM mod_gpc_products WHERE id = ? LIMIT 1");
    $stP->execute([$prodId]);
    $price = (float)($stP->fetchColumn() ?: 0);
    $unitPrice = (float)gpc_post('unit_price', $price) ?: $price;
    $pdo->prepare("INSERT INTO mod_gpc_prospect_products (prospect_id, product_id, qty, unit_price, discount_pct) VALUES (?,?,?,?,?)")
        ->execute([$pid, $prodId, $qty, $unitPrice, $discount]);
    gpc_log_event($pdo, $pid, 'product_added', "Producto añadido", ['product_id' => $prodId, 'qty' => $qty]);
    $_GET['mode'] = 'detail'; $_GET['id'] = $pid;
    return ['ok' => true, 'message' => 'Producto añadido al prospecto.'];
} catch (Throwable $e) { return ['ok' => false, 'error' => 'Error: ' . $e->getMessage()]; }
