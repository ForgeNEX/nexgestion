<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/client.php';

function wp_connector_get_checkpoint(PDO $pdo, int $siteId, string $entity): ?string
{
    $stmt = $pdo->prepare('SELECT checkpoint_value FROM wp_connector_checkpoints WHERE site_id = :site_id AND entity = :entity LIMIT 1');
    $stmt->execute([':site_id' => $siteId, ':entity' => $entity]);
    $value = $stmt->fetchColumn();
    return $value !== false ? (string) $value : null;
}

function wp_connector_set_checkpoint(PDO $pdo, int $siteId, string $entity, ?string $value): void
{
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $stmt = $pdo->prepare('INSERT INTO wp_connector_checkpoints (site_id, entity, checkpoint_value, updated_at) VALUES (:site_id, :entity, :checkpoint_value, CURRENT_TIMESTAMP) ON CONFLICT(site_id, entity) DO UPDATE SET checkpoint_value = excluded.checkpoint_value, updated_at = CURRENT_TIMESTAMP');
    } else {
        $stmt = $pdo->prepare('INSERT INTO wp_connector_checkpoints (site_id, entity, checkpoint_value, updated_at) VALUES (:site_id, :entity, :checkpoint_value, CURRENT_TIMESTAMP) ON DUPLICATE KEY UPDATE checkpoint_value = VALUES(checkpoint_value), updated_at = CURRENT_TIMESTAMP');
    }
    $stmt->execute([':site_id' => $siteId, ':entity' => $entity, ':checkpoint_value' => $value]);
}

function wp_connector_find_client_by_email(PDO $pdo, string $email): ?int
{
    if ($email === '') {
        return null;
    }
    $stmt = $pdo->prepare('SELECT id FROM clients WHERE LOWER(email) = LOWER(:email) LIMIT 1');
    $stmt->execute([':email' => $email]);
    $id = (int) ($stmt->fetchColumn() ?: 0);
    return $id > 0 ? $id : null;
}

function wp_connector_upsert_client_from_customer(PDO $pdo, int $siteId, array $customer): ?int
{
    $externalId = (string) ($customer['id'] ?? '');
    if ($externalId === '') {
        return null;
    }

    $email = strtolower(trim((string) ($customer['email'] ?? '')));
    $firstName = trim((string) ($customer['first_name'] ?? ''));
    $lastName = trim((string) ($customer['last_name'] ?? ''));
    $company = trim((string) ($customer['billing']['company'] ?? ''));
    $fullName = trim($firstName . ' ' . $lastName);
    if ($fullName === '') {
        $fullName = $company !== '' ? $company : ('Cliente WP #' . $externalId);
    }
    $phone = trim((string) ($customer['billing']['phone'] ?? ''));
    $address = trim((string) ($customer['billing']['address_1'] ?? ''));
    $zipCode = trim((string) ($customer['billing']['postcode'] ?? ''));
    $city = trim((string) ($customer['billing']['city'] ?? ''));
    $province = trim((string) ($customer['billing']['state'] ?? ''));

    $stmtMap = $pdo->prepare('SELECT client_id FROM wp_connector_client_map WHERE site_id = :site_id AND external_customer_id = :external_customer_id LIMIT 1');
    $stmtMap->execute([':site_id' => $siteId, ':external_customer_id' => $externalId]);
    $mappedClientId = (int) ($stmtMap->fetchColumn() ?: 0);

    $clientId = $mappedClientId > 0 ? $mappedClientId : (wp_connector_find_client_by_email($pdo, $email) ?? 0);

    if ($clientId > 0) {
        $stmtUpdate = $pdo->prepare('UPDATE clients SET name = :name, phone = :phone, address = :address, zip_code = :zip_code, city = :city, province = :province WHERE id = :id');
        $stmtUpdate->execute([
            ':name' => $fullName,
            ':phone' => $phone !== '' ? $phone : null,
            ':address' => $address !== '' ? $address : null,
            ':zip_code' => $zipCode !== '' ? $zipCode : null,
            ':city' => $city !== '' ? $city : null,
            ':province' => $province !== '' ? $province : null,
            ':id' => $clientId,
        ]);
    } else {
        $stmtInsert = $pdo->prepare('INSERT INTO clients (name, client_type, lifecycle_stage, phone, email, address, zip_code, city, province, created_at) VALUES (:name, :client_type, :lifecycle_stage, :phone, :email, :address, :zip_code, :city, :province, CURRENT_TIMESTAMP)');
        $stmtInsert->execute([
            ':name' => $fullName,
            ':client_type' => 'persona',
            ':lifecycle_stage' => 'cliente',
            ':phone' => $phone !== '' ? $phone : null,
            ':email' => $email !== '' ? $email : null,
            ':address' => $address !== '' ? $address : null,
            ':zip_code' => $zipCode !== '' ? $zipCode : null,
            ':city' => $city !== '' ? $city : null,
            ':province' => $province !== '' ? $province : null,
        ]);
        $clientId = (int) $pdo->lastInsertId();
    }

    if ($clientId <= 0) {
        return null;
    }

    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $stmtUpsert = $pdo->prepare('INSERT INTO wp_connector_client_map (site_id, external_customer_id, client_id, email, updated_at) VALUES (:site_id, :external_customer_id, :client_id, :email, CURRENT_TIMESTAMP) ON CONFLICT(site_id, external_customer_id) DO UPDATE SET client_id = excluded.client_id, email = excluded.email, updated_at = CURRENT_TIMESTAMP');
    } else {
        $stmtUpsert = $pdo->prepare('INSERT INTO wp_connector_client_map (site_id, external_customer_id, client_id, email, updated_at) VALUES (:site_id, :external_customer_id, :client_id, :email, CURRENT_TIMESTAMP) ON DUPLICATE KEY UPDATE client_id = VALUES(client_id), email = VALUES(email), updated_at = CURRENT_TIMESTAMP');
    }
    $stmtUpsert->execute([
        ':site_id' => $siteId,
        ':external_customer_id' => $externalId,
        ':client_id' => $clientId,
        ':email' => $email !== '' ? $email : null,
    ]);

    return $clientId;
}

function wp_connector_upsert_order(PDO $pdo, int $siteId, array $order): void
{
    $externalOrderId = (string) ($order['id'] ?? '');
    if ($externalOrderId === '') {
        return;
    }

    $externalCustomerId = (string) ($order['customer_id'] ?? '');
    $localClientId = null;
    if ($externalCustomerId !== '' && $externalCustomerId !== '0') {
        $stmtMap = $pdo->prepare('SELECT client_id FROM wp_connector_client_map WHERE site_id = :site_id AND external_customer_id = :external_customer_id LIMIT 1');
        $stmtMap->execute([':site_id' => $siteId, ':external_customer_id' => $externalCustomerId]);
        $mapped = (int) ($stmtMap->fetchColumn() ?: 0);
        $localClientId = $mapped > 0 ? $mapped : null;
    }

    $payloadJson = json_encode($order, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $orderNumber = (string) ($order['number'] ?? $externalOrderId);
    $orderStatus = (string) ($order['status'] ?? 'unknown');
    $totalAmount = is_numeric($order['total'] ?? null) ? (float) $order['total'] : null;
    $currency = (string) ($order['currency'] ?? '');

    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $stmt = $pdo->prepare('INSERT INTO wp_connector_order_map (site_id, external_order_id, external_customer_id, local_client_id, order_number, order_status, total_amount, currency, payload_json, updated_at) VALUES (:site_id, :external_order_id, :external_customer_id, :local_client_id, :order_number, :order_status, :total_amount, :currency, :payload_json, CURRENT_TIMESTAMP) ON CONFLICT(site_id, external_order_id) DO UPDATE SET external_customer_id = excluded.external_customer_id, local_client_id = excluded.local_client_id, order_number = excluded.order_number, order_status = excluded.order_status, total_amount = excluded.total_amount, currency = excluded.currency, payload_json = excluded.payload_json, updated_at = CURRENT_TIMESTAMP');
    } else {
        $stmt = $pdo->prepare('INSERT INTO wp_connector_order_map (site_id, external_order_id, external_customer_id, local_client_id, order_number, order_status, total_amount, currency, payload_json, updated_at) VALUES (:site_id, :external_order_id, :external_customer_id, :local_client_id, :order_number, :order_status, :total_amount, :currency, :payload_json, CURRENT_TIMESTAMP) ON DUPLICATE KEY UPDATE external_customer_id = VALUES(external_customer_id), local_client_id = VALUES(local_client_id), order_number = VALUES(order_number), order_status = VALUES(order_status), total_amount = VALUES(total_amount), currency = VALUES(currency), payload_json = VALUES(payload_json), updated_at = CURRENT_TIMESTAMP');
    }
    $stmt->execute([
        ':site_id' => $siteId,
        ':external_order_id' => $externalOrderId,
        ':external_customer_id' => $externalCustomerId !== '' ? $externalCustomerId : null,
        ':local_client_id' => $localClientId,
        ':order_number' => $orderNumber,
        ':order_status' => $orderStatus,
        ':total_amount' => $totalAmount,
        ':currency' => $currency !== '' ? $currency : null,
        ':payload_json' => $payloadJson !== false ? $payloadJson : null,
    ]);
}

function wp_connector_pull_site(PDO $pdo, array $site): array
{
    $siteId = (int) ($site['id'] ?? 0);
    if ($siteId <= 0) {
        throw new InvalidArgumentException('site_id inválido.');
    }

    $stats = [
        'customers_processed' => 0,
        'customers_linked' => 0,
        'orders_processed' => 0,
        'customers_pages' => 0,
        'orders_pages' => 0,
    ];

    $customersAfter = wp_connector_get_checkpoint($pdo, $siteId, 'customers_updated_after');
    $ordersAfter = wp_connector_get_checkpoint($pdo, $siteId, 'orders_updated_after');

    $customerPage = 1;
    $maxCustomerDate = $customersAfter;
    do {
        $query = ['per_page' => 50, 'page' => $customerPage, 'orderby' => 'id', 'order' => 'asc'];
        if ($customersAfter) {
            $query['modified_after'] = $customersAfter;
        }
        $res = wp_connector_api_request($site, '/wp-json/wc/v3/customers', $query);
        if (!wp_connector_api_ok($res)) {
            throw new RuntimeException('Error al obtener customers. HTTP ' . (int) ($res['status'] ?? 0));
        }
        $items = is_array($res['body']) ? $res['body'] : [];
        $count = count($items);
        if ($count > 0) {
            $stats['customers_pages']++;
        }
        foreach ($items as $customer) {
            if (!is_array($customer)) {
                continue;
            }
            $clientId = wp_connector_upsert_client_from_customer($pdo, $siteId, $customer);
            $stats['customers_processed']++;
            if ($clientId) {
                $stats['customers_linked']++;
            }
            $updated = (string) ($customer['date_modified_gmt'] ?? $customer['date_modified'] ?? '');
            if ($updated !== '' && ($maxCustomerDate === null || strcmp($updated, (string) $maxCustomerDate) > 0)) {
                $maxCustomerDate = $updated;
            }
        }
        $customerPage++;
    } while ($count === 50 && $customerPage <= 100);

    $orderPage = 1;
    $maxOrderDate = $ordersAfter;
    do {
        $query = ['per_page' => 50, 'page' => $orderPage, 'orderby' => 'id', 'order' => 'asc'];
        if ($ordersAfter) {
            $query['modified_after'] = $ordersAfter;
        }
        $res = wp_connector_api_request($site, '/wp-json/wc/v3/orders', $query);
        if (!wp_connector_api_ok($res)) {
            throw new RuntimeException('Error al obtener orders. HTTP ' . (int) ($res['status'] ?? 0));
        }
        $items = is_array($res['body']) ? $res['body'] : [];
        $count = count($items);
        if ($count > 0) {
            $stats['orders_pages']++;
        }
        foreach ($items as $order) {
            if (!is_array($order)) {
                continue;
            }
            wp_connector_upsert_order($pdo, $siteId, $order);
            $stats['orders_processed']++;
            $updated = (string) ($order['date_modified_gmt'] ?? $order['date_modified'] ?? '');
            if ($updated !== '' && ($maxOrderDate === null || strcmp($updated, (string) $maxOrderDate) > 0)) {
                $maxOrderDate = $updated;
            }
        }
        $orderPage++;
    } while ($count === 50 && $orderPage <= 100);

    if ($maxCustomerDate !== null && $maxCustomerDate !== '') {
        wp_connector_set_checkpoint($pdo, $siteId, 'customers_updated_after', $maxCustomerDate);
    }
    if ($maxOrderDate !== null && $maxOrderDate !== '') {
        wp_connector_set_checkpoint($pdo, $siteId, 'orders_updated_after', $maxOrderDate);
    }

    $stmt = $pdo->prepare('UPDATE wp_connector_sites SET last_pull_at = CURRENT_TIMESTAMP WHERE id = :id');
    $stmt->execute([':id' => $siteId]);

    return $stats;
}

function wp_connector_verify_signature(string $payload, string $provided, string $secret): bool
{
    if ($provided === '' || $secret === '') {
        return false;
    }
    $expected = hash_hmac('sha256', $payload, $secret);
    return hash_equals(strtolower($expected), strtolower($provided));
}

function wp_connector_process_webhook_payload(PDO $pdo, int $siteId, string $eventType, array $payload): array
{
    $stats = ['customers' => 0, 'orders' => 0];

    if (str_starts_with($eventType, 'customer.')) {
        $customer = isset($payload['customer']) && is_array($payload['customer']) ? $payload['customer'] : $payload;
        if (is_array($customer)) {
            $clientId = wp_connector_upsert_client_from_customer($pdo, $siteId, $customer);
            if ($clientId) {
                $stats['customers'] = 1;
            }
        }
    }

    if (str_starts_with($eventType, 'order.')) {
        $order = isset($payload['order']) && is_array($payload['order']) ? $payload['order'] : $payload;
        if (is_array($order)) {
            wp_connector_upsert_order($pdo, $siteId, $order);
            $stats['orders'] = 1;
        }
    }

    return $stats;
}

function wp_connector_process_pending_webhooks(PDO $pdo, ?int $siteId = null, int $limit = 50): array
{
    $sql = 'SELECT id, site_id, event_type, payload FROM wp_connector_webhook_events WHERE status IN (\'received\', \'queued\')';
    $params = [];
    if ($siteId !== null && $siteId > 0) {
        $sql .= ' AND site_id = :site_id';
        $params[':site_id'] = $siteId;
    }
    $sql .= ' ORDER BY id ASC LIMIT ' . max(1, min(200, $limit));

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $events = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $processed = 0;
    $failed = 0;

    foreach ($events as $event) {
        $eid = (int) ($event['id'] ?? 0);
        $sid = (int) ($event['site_id'] ?? 0);
        if ($eid <= 0 || $sid <= 0) {
            continue;
        }

        try {
            $payloadRaw = (string) ($event['payload'] ?? '');
            $payload = json_decode($payloadRaw, true);
            if (!is_array($payload)) {
                $payload = [];
            }
            wp_connector_process_webhook_payload($pdo, $sid, (string) ($event['event_type'] ?? ''), $payload);

            $u = $pdo->prepare('UPDATE wp_connector_webhook_events SET status = :status, processed_at = CURRENT_TIMESTAMP, error_message = NULL WHERE id = :id');
            $u->execute([':status' => 'processed', ':id' => $eid]);
            $processed++;
        } catch (Throwable $e) {
            $u = $pdo->prepare('UPDATE wp_connector_webhook_events SET status = :status, processed_at = CURRENT_TIMESTAMP, error_message = :error WHERE id = :id');
            $u->execute([':status' => 'failed', ':error' => mb_substr($e->getMessage(), 0, 65000), ':id' => $eid]);
            $failed++;
        }
    }

    return ['processed' => $processed, 'failed' => $failed, 'total' => count($events)];
}

function wp_connector_scheduler_job_exists(PDO $pdo): bool
{
    $stmt = $pdo->prepare('SELECT id, payload FROM jobs WHERE queue = :queue AND reserved_at IS NULL AND failed_at IS NULL ORDER BY id DESC LIMIT 200');
    $stmt->execute([':queue' => 'default']);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($rows as $row) {
        $payload = json_decode((string) ($row['payload'] ?? ''), true);
        if (!is_array($payload)) {
            continue;
        }
        $class = (string) ($payload['class'] ?? '');
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        if ($class === 'App\\Jobs\\WPConnectorSyncJob' && ((string) ($data['mode'] ?? 'scheduler') === 'scheduler')) {
            return true;
        }
    }
    return false;
}

function wp_connector_enqueue_scheduler_job(PDO $pdo, int $delaySeconds = 10): bool
{
    if (wp_connector_scheduler_job_exists($pdo)) {
        return false;
    }
    if (!function_exists('app_queue')) {
        return false;
    }
    app_queue()->dispatch('App\\Jobs\\WPConnectorSyncJob', ['mode' => 'scheduler'], max(0, $delaySeconds), 'default', 5);
    return true;
}
