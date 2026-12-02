<?php
require_once __DIR__ . '/_guard.php';
$guard = store_builder_action_bootstrap(__FILE__, ['store_builder_orders.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
require_once dirname(__DIR__) . '/lib/schema.php';
require_once dirname(__DIR__) . '/lib/orders.php';
store_builder_ensure_schema($pdo);

try {
    $rows = $pdo->query("
        SELECT
            o.id,
            o.order_code,
            o.payment_order_id,
            o.client_id,
            o.customer_name,
            o.customer_email,
            o.customer_phone,
            o.currency,
            o.items_subtotal_cents,
            o.shipping_amount_cents,
            o.amount_total_cents,
            o.status,
            o.staff_status,
            o.provider_code,
            o.payment_method,
            o.shipping_method_code,
            o.shipping_method_label,
            o.shipping_address_json,
            o.billing_address_json,
            o.customer_notes,
            o.internal_notes,
            o.metadata_json,
            o.paid_at,
            o.created_at,
            o.updated_at,
            p.status AS payment_status,
            p.provider_code AS payment_provider_code,
            p.payment_method AS payment_payment_method,
            p.paid_at AS payment_paid_at,
            c.name AS client_name
        FROM mod_store_builder_orders o
        LEFT JOIN payment_orders p ON p.id = o.payment_order_id
        LEFT JOIN clients c ON c.id = o.client_id
        ORDER BY o.id DESC
        LIMIT 200
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $orders = [];
    foreach ($rows as $row) {
        $paymentStatus = strtolower(trim((string) ($row['payment_status'] ?? '')));
        $status = (string) ($row['status'] ?? 'pending');
        if ($paymentStatus === 'paid') {
            $status = 'paid';
        } elseif ($paymentStatus === 'failed') {
            $status = 'failed';
        }

        $providerCode = trim((string) ($row['payment_provider_code'] ?? $row['provider_code'] ?? ''));
        $paymentMethod = trim((string) ($row['payment_payment_method'] ?? $row['payment_method'] ?? ''));
        $paidAt = trim((string) ($row['payment_paid_at'] ?? $row['paid_at'] ?? ''));

        if (
            $status !== (string) ($row['status'] ?? '') ||
            $providerCode !== (string) ($row['provider_code'] ?? '') ||
            $paymentMethod !== (string) ($row['payment_method'] ?? '') ||
            $paidAt !== trim((string) ($row['paid_at'] ?? ''))
        ) {
            $update = $pdo->prepare("
                UPDATE mod_store_builder_orders
                SET status = :status,
                    provider_code = :provider_code,
                    payment_method = :payment_method,
                    paid_at = :paid_at,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ");
            $update->execute([
                ':status' => $status,
                ':provider_code' => $providerCode !== '' ? $providerCode : null,
                ':payment_method' => $paymentMethod !== '' ? $paymentMethod : null,
                ':paid_at' => $paidAt !== '' ? $paidAt : null,
                ':id' => (int) ($row['id'] ?? 0),
            ]);
        }

        $itemStmt = $pdo->prepare("
            SELECT product_name, product_slug, sku, quantity, unit_price_cents, line_total_cents
            FROM mod_store_builder_order_items
            WHERE store_order_id = :store_order_id
            ORDER BY id ASC
        ");
        $itemStmt->execute([':store_order_id' => (int) ($row['id'] ?? 0)]);
        $items = $itemStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        foreach ($items as &$item) {
            $item['quantity'] = (int) ($item['quantity'] ?? 0);
            $item['unit_price_cents'] = (int) ($item['unit_price_cents'] ?? 0);
            $item['line_total_cents'] = (int) ($item['line_total_cents'] ?? 0);
        }
        unset($item);

        $orders[] = [
            'id' => (int) ($row['id'] ?? 0),
            'order_code' => (string) ($row['order_code'] ?? ''),
            'payment_order_id' => (int) ($row['payment_order_id'] ?? 0),
            'client_id' => (int) ($row['client_id'] ?? 0),
            'client_name' => (string) ($row['client_name'] ?? ''),
            'customer_name' => (string) ($row['customer_name'] ?? ''),
            'customer_email' => (string) ($row['customer_email'] ?? ''),
            'customer_phone' => (string) ($row['customer_phone'] ?? ''),
            'currency' => (string) ($row['currency'] ?? 'EUR'),
            'items_subtotal_cents' => (int) ($row['items_subtotal_cents'] ?? 0),
            'shipping_amount_cents' => (int) ($row['shipping_amount_cents'] ?? 0),
            'amount_total_cents' => (int) ($row['amount_total_cents'] ?? 0),
            'status' => $status,
            'staff_status' => (string) ($row['staff_status'] ?? 'new'),
            'provider_code' => $providerCode,
            'payment_method' => $paymentMethod,
            'shipping_method_code' => (string) ($row['shipping_method_code'] ?? ''),
            'shipping_method_label' => (string) ($row['shipping_method_label'] ?? ''),
            'shipping_address' => (($shipping = json_decode((string) ($row['shipping_address_json'] ?? ''), true)) && is_array($shipping)) ? $shipping : [],
            'billing_address' => (($billing = json_decode((string) ($row['billing_address_json'] ?? ''), true)) && is_array($billing)) ? $billing : [],
            'customer_notes' => (string) ($row['customer_notes'] ?? ''),
            'internal_notes' => (string) ($row['internal_notes'] ?? ''),
            'metadata' => (($metadata = json_decode((string) ($row['metadata_json'] ?? ''), true)) && is_array($metadata)) ? $metadata : [],
            'paid_at' => $paidAt,
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
            'items' => $items,
        ];
    }

    return ['ok' => true, 'orders' => $orders];
} catch (Throwable $e) {
    error_log('store_builder list_orders: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudieron cargar los pedidos.'];
}
