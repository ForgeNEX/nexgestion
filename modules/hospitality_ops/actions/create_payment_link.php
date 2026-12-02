<?php
require_once __DIR__ . '/_guard.php';
$guard = hospitality_ops_action_bootstrap(__FILE__, ['hospitality_ops_estancias.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);

$reservationId = (int) ($_POST['reservation_id'] ?? 0);
$sourceType = trim((string) ($_POST['source_type'] ?? 'manual_url'));
$linkLabel = trim((string) ($_POST['link_label'] ?? ''));
$paymentUrl = trim((string) ($_POST['payment_url'] ?? ''));
$amount = (float) ($_POST['amount'] ?? 0);
$currency = strtoupper(trim((string) ($_POST['currency'] ?? 'EUR')));
$status = trim((string) ($_POST['status'] ?? 'draft'));
$expiresAt = trim((string) ($_POST['expires_at'] ?? ''));
$notes = trim((string) ($_POST['notes'] ?? ''));

if ($reservationId <= 0 || $linkLabel === '' || $amount <= 0) {
    return ['ok' => false, 'error' => 'Reserva, etiqueta e importe son obligatorios.'];
}
if (!isset(hos_payment_link_source_options()[$sourceType])) {
    $sourceType = 'manual_url';
}
if (!isset(hos_payment_link_status_options()[$status])) {
    $status = 'draft';
}

$reservation = hos_fetch_reservation($pdo, $reservationId);
if (!$reservation) {
    return ['ok' => false, 'error' => 'Reserva no encontrada.'];
}

$providerKey = 'manual';
$coreOrderId = null;
$externalReference = null;

if ($sourceType === 'manual_url') {
    if ($paymentUrl === '') {
        return ['ok' => false, 'error' => 'La URL manual de pago es obligatoria.'];
    }
} else {
    if (!function_exists('app_payments')) {
        return ['ok' => false, 'error' => 'Payments Core no está disponible en este entorno.'];
    }

    $externalReference = 'hos-reservation-' . $reservationId . '-' . time();
    $providerKey = method_exists(app_payments(), 'getDefaultProviderCode') ? (string) app_payments()->getDefaultProviderCode() : 'core';
    $order = app_payments()->createOrder([
        'source_module' => 'hospitality_ops',
        'source_ref' => $externalReference,
        'title' => $linkLabel,
        'currency' => $currency !== '' ? $currency : 'EUR',
        'amount_total_cents' => (int) round($amount * 100),
        'customer_email' => (string) ($reservation['guest_email'] ?? ''),
        'customer_name' => (string) ($reservation['guest_name'] ?? ''),
        'metadata' => [
            'reservation_id' => $reservationId,
            'property_id' => (int) ($reservation['property_id'] ?? 0),
            'unit_id' => (int) ($reservation['unit_id'] ?? 0),
        ],
    ], isset($current_user_id) ? (int) $current_user_id : null);
    if (($order['ok'] ?? false) !== true || empty($order['order_id'])) {
        return ['ok' => false, 'error' => (string) ($order['error'] ?? 'No se pudo crear la orden de pago.')];
    }

    $coreOrderId = (int) $order['order_id'];
    $checkout = app_payments()->createCheckoutForOrder($coreOrderId, [
        'success_url' => rtrim((string) (defined('APP_URL') ? APP_URL : ''), '/') . '/admin.php?view=hospitality_ops_estancias&open_edit=' . $reservationId . '&payment=success',
        'cancel_url' => rtrim((string) (defined('APP_URL') ? APP_URL : ''), '/') . '/admin.php?view=hospitality_ops_estancias&open_edit=' . $reservationId . '&payment=cancel',
    ]);
    if (($checkout['ok'] ?? false) !== true || empty($checkout['checkout_url'])) {
        return ['ok' => false, 'error' => (string) ($checkout['error'] ?? 'No se pudo generar el checkout de pago.')];
    }

    $paymentUrl = (string) $checkout['checkout_url'];
}

try {
    $stmt = $pdo->prepare("
        INSERT INTO res_payment_links (
            reservation_id, source_type, provider_key, link_label, payment_url, amount, currency, status, core_order_id, external_reference, expires_at, notes
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $reservationId,
        $sourceType,
        $providerKey,
        $linkLabel,
        $paymentUrl !== '' ? $paymentUrl : null,
        $amount,
        $currency !== '' ? $currency : 'EUR',
        $status,
        $coreOrderId,
        $externalReference,
        $expiresAt !== '' ? str_replace('T', ' ', $expiresAt) : null,
        $notes !== '' ? $notes : null,
    ]);
    return ['ok' => true, 'message' => 'Enlace de pago creado correctamente.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo crear el enlace de pago.'];
}
