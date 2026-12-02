<?php

$payloadRaw = file_get_contents('php://input');
$data = json_decode((string) $payloadRaw, true);
if (!is_array($data)) {
    $data = $_POST;
}

$order = app_payments()->createOrder(is_array($data) ? $data : [], isset($current_user_id) ? (int) $current_user_id : null);
return $order;
