<?php

$payloadRaw = file_get_contents('php://input');
$data = json_decode((string) $payloadRaw, true);
if (!is_array($data)) {
    $data = $_POST;
}

$orderId = (int) ($data['order_id'] ?? 0);
$options = is_array($data['options'] ?? null) ? $data['options'] : [];
$result = app_payments()->createCheckoutForOrder($orderId, $options);
return $result;
