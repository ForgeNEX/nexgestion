<?php
/**
 * Demo HORECA -> Payments Core checkout.
 */
require_once __DIR__ . '/_guard.php';
$guard = horeca_action_bootstrap(__FILE__, ['horeca_panel.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

$itemId = (int) ($_POST['item_id'] ?? 0);
$qty = max(1, (int) ($_POST['qty'] ?? 1));
$customerEmail = trim((string) ($_POST['customer_email'] ?? ''));
$providerCode = strtolower(trim((string) ($_POST['provider_code'] ?? '')));
$paymentMethod = strtolower(trim((string) ($_POST['payment_method'] ?? '')));

if ($itemId <= 0) {
    return ['ok' => false, 'error' => 'Producto inválido para cobro.'];
}

$stmt = $pdo->prepare('SELECT i.id, i.name, i.price, i.is_active, i.is_sold_out, c.name AS category_name FROM mod_horeca_items i JOIN mod_horeca_categories c ON c.id = i.category_id WHERE i.id = :id LIMIT 1');
$stmt->execute([':id' => $itemId]);
$item = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$item) {
    return ['ok' => false, 'error' => 'Producto no encontrado.'];
}
if ((int) ($item['is_active'] ?? 0) !== 1 || (int) ($item['is_sold_out'] ?? 0) === 1) {
    return ['ok' => false, 'error' => 'Producto no disponible para venta.'];
}

$payments = app_payments();
if (!$payments->isEnabled()) {
    return ['ok' => false, 'error' => 'Payments Core está desactivado en Ajustes -> Pagos.'];
}

$unitCents = (int) round(((float) ($item['price'] ?? 0)) * 100);
$totalCents = $unitCents * $qty;
if ($totalCents <= 0) {
    return ['ok' => false, 'error' => 'Importe inválido para cobro.'];
}

$sourceRef = 'horeca:item:' . $itemId . ':ts:' . time() . ':u:' . (int) ($current_user_id ?? 0);
$orderPayload = [
    'source_module' => 'horeca',
    'source_ref' => $sourceRef,
    'title' => 'HORECA · ' . (string) ($item['name'] ?? 'Producto') . ' x' . $qty,
    'currency' => 'EUR',
    'amount_total_cents' => $totalCents,
    'customer_email' => $customerEmail,
    'metadata' => [
        'demo' => true,
        'module' => 'horeca',
        'item_id' => $itemId,
        'item_name' => (string) ($item['name'] ?? ''),
        'category_name' => (string) ($item['category_name'] ?? ''),
        'qty' => $qty,
        'unit_price_cents' => $unitCents,
    ],
];
if ($providerCode !== '') {
    $orderPayload['provider_code'] = $providerCode;
}
if ($paymentMethod !== '') {
    $orderPayload['payment_method'] = $paymentMethod;
}

$order = $payments->createOrder($orderPayload, isset($current_user_id) ? (int) $current_user_id : null);
if (!($order['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($order['error'] ?? 'No se pudo crear la orden de pago.')];
}

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
$base = rtrim(app_base_path(), '/');
$successUrl = $scheme . '://' . $host . $base . '/admin.php?view=horeca_panel&payment=ok';
$cancelUrl = $scheme . '://' . $host . $base . '/admin.php?view=horeca_panel&payment=cancel';

$checkout = $payments->createCheckoutForOrder((int) ($order['order_id'] ?? 0), [
    'success_url' => $successUrl,
    'cancel_url' => $cancelUrl,
    'payment_method' => $paymentMethod,
]);
if (!($checkout['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($checkout['error'] ?? 'No se pudo generar checkout.')];
}

return [
    'ok' => true,
    'checkout_url' => (string) ($checkout['checkout_url'] ?? ''),
    'order_id' => (int) ($order['order_id'] ?? 0),
    'result_type' => 'horeca_payment_checkout',
];
