<?php

require_once dirname(__DIR__) . '/lib/schema.php';

if (!function_exists('store_builder_fetch_orders_by_client')) {
    function store_builder_fetch_orders_by_client(PDO $pdo, int $clientId, int $limit = 25): array
    {
        store_builder_ensure_schema($pdo);
        if ($clientId <= 0) {
            return [];
        }

        $limit = max(1, min(100, $limit));
        $stmt = $pdo->prepare("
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
                o.updated_at
            FROM mod_store_builder_orders o
            WHERE o.client_id = :client_id
            ORDER BY o.id DESC
            LIMIT {$limit}
        ");
        $stmt->execute([':client_id' => $clientId]);
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if ($orders === []) {
            return [];
        }

        $itemStmt = $pdo->prepare("
            SELECT product_name, product_slug, sku, quantity, unit_price_cents, line_total_cents
            FROM mod_store_builder_order_items
            WHERE store_order_id = :store_order_id
            ORDER BY id ASC
        ");

        foreach ($orders as &$order) {
            $itemStmt->execute([':store_order_id' => (int) ($order['id'] ?? 0)]);
            $items = $itemStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($items as &$item) {
                $item['quantity'] = (int) ($item['quantity'] ?? 0);
                $item['unit_price_cents'] = (int) ($item['unit_price_cents'] ?? 0);
                $item['line_total_cents'] = (int) ($item['line_total_cents'] ?? 0);
            }
            unset($item);
            $order['id'] = (int) ($order['id'] ?? 0);
            $order['client_id'] = (int) ($order['client_id'] ?? 0);
            $order['payment_order_id'] = (int) ($order['payment_order_id'] ?? 0);
            $order['items_subtotal_cents'] = (int) ($order['items_subtotal_cents'] ?? 0);
            $order['shipping_amount_cents'] = (int) ($order['shipping_amount_cents'] ?? 0);
            $order['amount_total_cents'] = (int) ($order['amount_total_cents'] ?? 0);
            $order['shipping_address'] = json_decode((string) ($order['shipping_address_json'] ?? ''), true);
            if (!is_array($order['shipping_address'])) {
                $order['shipping_address'] = [];
            }
            $order['billing_address'] = json_decode((string) ($order['billing_address_json'] ?? ''), true);
            if (!is_array($order['billing_address'])) {
                $order['billing_address'] = [];
            }
            $order['metadata'] = json_decode((string) ($order['metadata_json'] ?? ''), true);
            if (!is_array($order['metadata'])) {
                $order['metadata'] = [];
            }
            $order['items'] = $items;
        }
        unset($order);

        return $orders;
    }
}
