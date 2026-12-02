<?php
require_once dirname(__DIR__, 3) . '/db.php';
require_once dirname(__DIR__, 3) . '/helpers.php';
require_once dirname(__DIR__, 3) . '/portal_auth.php';
require_once dirname(__DIR__) . '/lib/schema.php';
require_once dirname(__DIR__) . '/lib/customer_accounts.php';
require_once dirname(__DIR__) . '/lib/default_template.php';
store_builder_ensure_schema($pdo);

if (!function_exists('store_builder_public_defaults')) {
    function store_builder_public_defaults(): array
    {
        return [
            'store_name' => 'NEX Store',
            'store_tagline' => 'Tienda lista para publicar',
            'hero_title' => 'Diseño premium para tu tienda',
            'hero_text' => 'Publica una tienda rápida con categorías, productos destacados y checkout conectado al CRM.',
            'hero_cta_label' => 'Comprar ahora',
            'hero_cta_link' => '',
            'seo_title' => 'Tienda online',
            'seo_description' => 'Catálogo online publicado desde Store Builder.',
            'shipping_enabled' => 1,
            'shipping_flat_rate_cents' => 495,
            'shipping_free_over_cents' => 10000,
            'shipping_pickup_enabled' => 1,
            'shipping_pickup_label' => 'Recogida en tienda',
            'shipping_allowed_countries' => ['España'],
        ];
    }
}

if (!function_exists('store_builder_public_slug')) {
    function store_builder_public_slug(string $value): string
    {
        $slug = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9\-]+/', '-', $value), '-'));
        return $slug !== '' ? $slug : 'item';
    }
}

if (!function_exists('store_builder_public_svg')) {
    function store_builder_public_svg(string $label): string
    {
        return 'data:image/svg+xml;utf8,' . rawurlencode(
            '<svg xmlns="http://www.w3.org/2000/svg" width="640" height="400">'
            . '<rect width="100%" height="100%" fill="#e2e8f0"/>'
            . '<text x="50%" y="52%" dominant-baseline="middle" text-anchor="middle" font-family="Arial,sans-serif" font-size="24" fill="#64748b">'
            . htmlspecialchars($label, ENT_QUOTES, 'UTF-8')
            . '</text></svg>'
        );
    }
}

if (!function_exists('store_builder_public_load_settings')) {
    function store_builder_public_load_settings(PDO $pdo): array
    {
        $defaults = store_builder_public_defaults();
        try {
            $stmt = $pdo->prepare('SELECT content_json FROM mod_store_builder_sections WHERE section_key = ? LIMIT 1');
            $stmt->execute(['store_settings']);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$row) {
                return $defaults;
            }
            $decoded = json_decode((string) ($row['content_json'] ?? ''), true);
            if (!is_array($decoded)) {
                return $defaults;
            }
            $decoded['shipping_enabled'] = (int) (($decoded['shipping_enabled'] ?? 1) ? 1 : 0);
            $decoded['shipping_flat_rate_cents'] = max(0, (int) ($decoded['shipping_flat_rate_cents'] ?? 495));
            $decoded['shipping_free_over_cents'] = max(0, (int) ($decoded['shipping_free_over_cents'] ?? 10000));
            $decoded['shipping_pickup_enabled'] = (int) (($decoded['shipping_pickup_enabled'] ?? 1) ? 1 : 0);
            $decoded['shipping_pickup_label'] = trim((string) ($decoded['shipping_pickup_label'] ?? 'Recogida en tienda'));
            $decoded['shipping_allowed_countries'] = array_values(array_filter(array_map(static function ($value): string {
                return trim((string) $value);
            }, (array) ($decoded['shipping_allowed_countries'] ?? ['España'])), static function (string $value): bool {
                return $value !== '';
            }));
            return array_merge($defaults, $decoded);
        } catch (Throwable $e) {
            error_log('store_builder load settings: ' . $e->getMessage());
            return $defaults;
        }
    }
}

if (!function_exists('store_builder_public_order_code')) {
    function store_builder_public_order_code(): string
    {
        return 'SB-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }
}

if (!function_exists('store_builder_public_normalize_address')) {
    function store_builder_public_normalize_address(array $input): array
    {
        $country = trim((string) ($input['country'] ?? 'España'));
        if ($country === '') {
            $country = 'España';
        }

        return [
            'full_name' => trim((string) ($input['full_name'] ?? '')),
            'line1' => trim((string) ($input['line1'] ?? '')),
            'line2' => trim((string) ($input['line2'] ?? '')),
            'zip_code' => trim((string) ($input['zip_code'] ?? '')),
            'city' => trim((string) ($input['city'] ?? '')),
            'province' => trim((string) ($input['province'] ?? '')),
            'country' => $country,
        ];
    }
}

if (!function_exists('store_builder_public_shipping_methods')) {
    function store_builder_public_shipping_methods(array $settings, int $itemsSubtotalCents, array $shippingAddress): array
    {
        $methods = [];
        $country = mb_strtolower(trim((string) ($shippingAddress['country'] ?? 'España')), 'UTF-8');
        $allowedCountries = array_values(array_filter(array_map(static function ($value): string {
            return mb_strtolower(trim((string) $value), 'UTF-8');
        }, (array) ($settings['shipping_allowed_countries'] ?? ['España'])), static function (string $value): bool {
            return $value !== '';
        }));
        if ($allowedCountries === []) {
            $allowedCountries = ['españa'];
        }

        $shippingEnabled = (int) ($settings['shipping_enabled'] ?? 1) === 1;
        if ($shippingEnabled && in_array($country, $allowedCountries, true)) {
            $shippingAmountCents = max(0, (int) ($settings['shipping_flat_rate_cents'] ?? 495));
            $freeOverCents = max(0, (int) ($settings['shipping_free_over_cents'] ?? 10000));
            if ($freeOverCents > 0 && $itemsSubtotalCents >= $freeOverCents) {
                $shippingAmountCents = 0;
            }
            $methods[] = [
                'code' => 'standard',
                'label' => $shippingAmountCents > 0 ? 'Envío estándar' : 'Envío estándar gratuito',
                'amount_cents' => $shippingAmountCents,
            ];
        }

        if ((int) ($settings['shipping_pickup_enabled'] ?? 1) === 1) {
            $methods[] = [
                'code' => 'pickup',
                'label' => trim((string) ($settings['shipping_pickup_label'] ?? 'Recogida en tienda')) ?: 'Recogida en tienda',
                'amount_cents' => 0,
            ];
        }

        return $methods;
    }
}

if (!function_exists('store_builder_sync_store_order')) {
    function store_builder_sync_store_order(PDO $pdo, int $storeOrderId): ?array
    {
        if ($storeOrderId <= 0) {
            return null;
        }

        $stmt = $pdo->prepare('SELECT * FROM mod_store_builder_orders WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $storeOrderId]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$order) {
            return null;
        }

        $paymentOrderId = (int) ($order['payment_order_id'] ?? 0);
        if ($paymentOrderId <= 0) {
            return $order;
        }

        $payStmt = $pdo->prepare('SELECT status, provider_code, payment_method, paid_at FROM payment_orders WHERE id = :id LIMIT 1');
        $payStmt->execute([':id' => $paymentOrderId]);
        $payment = $payStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$payment) {
            return $order;
        }

        $paymentStatus = strtolower(trim((string) ($payment['status'] ?? 'pending')));
        $mappedStatus = match ($paymentStatus) {
            'paid' => 'paid',
            'failed' => 'failed',
            default => (string) ($order['status'] ?? 'pending'),
        };
        $providerCode = trim((string) ($payment['provider_code'] ?? ''));
        $paymentMethod = trim((string) ($payment['payment_method'] ?? ''));
        $paidAt = trim((string) ($payment['paid_at'] ?? ''));

        if (
            $mappedStatus !== (string) ($order['status'] ?? '') ||
            $providerCode !== (string) ($order['provider_code'] ?? '') ||
            $paymentMethod !== (string) ($order['payment_method'] ?? '') ||
            $paidAt !== (string) ($order['paid_at'] ?? '')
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
                ':status' => $mappedStatus,
                ':provider_code' => $providerCode !== '' ? $providerCode : null,
                ':payment_method' => $paymentMethod !== '' ? $paymentMethod : null,
                ':paid_at' => $paidAt !== '' ? $paidAt : null,
                ':id' => $storeOrderId,
            ]);
            $order['status'] = $mappedStatus;
            $order['provider_code'] = $providerCode;
            $order['payment_method'] = $paymentMethod;
            $order['paid_at'] = $paidAt;
        }

        return $order;
    }
}

$settings = store_builder_public_load_settings($pdo);
$storeUrl = app_public_url('tienda');
$checkoutUrl = app_public_url('tienda', ['checkout' => '1']);
$requestedCategory = strtolower(trim((string) ($_GET['cat'] ?? '')));
$requestedProductSlug = strtolower(trim((string) ($_GET['product'] ?? '')));
$requestedQuery = trim((string) ($_GET['q'] ?? ''));
$requestedSort = strtolower(trim((string) ($_GET['sort'] ?? 'relevance')));
$isCheckoutPage = (string) ($_GET['checkout'] ?? '') === '1';
$portalCheckoutClient = portal_auth_get_current_client($pdo);
$portalCheckoutActiveClient = portal_auth_get_active_client($pdo);
if (!in_array($requestedSort, ['relevance', 'price_asc', 'price_desc', 'name_asc'], true)) {
    $requestedSort = 'relevance';
}

$respondJson = static function (array $payload, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};

$storeMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($storeMethod, ['GET', 'POST'], true)) {
    http_response_code(405);
    echo 'Metodo HTTP no permitido.';
    exit;
}

if ($storeMethod === 'POST') {
    app_require_same_origin_for_public_write('json');
    $raw = file_get_contents('php://input');
    $data = json_decode((string) $raw, true);
    if (!is_array($data)) {
        $data = $_POST;
    }
    $intent = strtolower(trim((string) ($data['intent'] ?? '')));
    if ($intent === 'portal_login') {
        $email = trim((string) ($data['email'] ?? ''));
        $password = (string) ($data['password'] ?? '');
        $login = portal_auth_attempt_login($pdo, $email, $password);
        if (!((bool) ($login['ok'] ?? false))) {
            $error = (string) ($login['error'] ?? 'No se pudo iniciar sesión.');
            if ((bool) ($login['requires_2fa'] ?? false)) {
                $error = 'Tu cuenta requiere 2FA. Completa el acceso desde el portal principal.';
            }
            $respondJson(['ok' => false, 'error' => $error], 422);
        }
        $client = portal_auth_get_current_client($pdo);
        if (!$client) {
            $respondJson(['ok' => false, 'error' => 'La sesión del portal no quedó disponible.'], 422);
        }
        $respondJson([
            'ok' => true,
            'client' => [
                'id' => (int) ($client['id'] ?? 0),
                'name' => (string) ($client['name'] ?? ''),
                'email' => (string) ($client['email'] ?? ''),
                'phone' => (string) ($client['phone'] ?? ''),
            ],
        ]);
    }
    if ($intent === 'portal_logout') {
        portal_auth_logout($pdo);
        $respondJson(['ok' => true]);
    }
    if ($intent === 'customer_status') {
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $respondJson(['ok' => true, 'exists' => false, 'portal_ready' => false]);
        }
        $stmt = $pdo->prepare("
            SELECT c.id, c.name, c.client_type, c.lifecycle_stage, a.client_id AS has_portal
            FROM clients c
            LEFT JOIN client_portal_accounts a ON a.client_id = c.id
            WHERE LOWER(c.email) = LOWER(:email)
            LIMIT 1
        ");
        $stmt->execute([':email' => $email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$row) {
            $respondJson(['ok' => true, 'exists' => false, 'portal_ready' => false]);
        }
        $respondJson([
            'ok' => true,
            'exists' => true,
            'portal_ready' => (int) ($row['has_portal'] ?? 0) > 0
                && strtolower(trim((string) ($row['client_type'] ?? ''))) === 'persona',
            'client_type' => strtolower(trim((string) ($row['client_type'] ?? 'persona'))),
            'lifecycle_stage' => strtolower(trim((string) ($row['lifecycle_stage'] ?? ''))),
            'client_name' => (string) ($row['name'] ?? ''),
        ]);
    }
    if ($intent === 'checkout') {
        $cart = is_array($data['cart'] ?? null) ? $data['cart'] : [];
        $customerName = trim((string) ($data['customer_name'] ?? ''));
        $customerEmail = trim((string) ($data['customer_email'] ?? ''));
        $customerPhone = trim((string) ($data['customer_phone'] ?? ''));
        $customerDni = trim((string) ($data['customer_nif'] ?? ''));
        $customerNotes = trim((string) ($data['customer_notes'] ?? ''));
        $shippingAddress = store_builder_public_normalize_address(is_array($data['shipping_address'] ?? null) ? $data['shipping_address'] : []);
        $billingSame = (bool) ($data['billing_same_as_shipping'] ?? true);
        $billingAddress = $billingSame
            ? $shippingAddress
            : store_builder_public_normalize_address(is_array($data['billing_address'] ?? null) ? $data['billing_address'] : []);
        $shippingMethodCode = strtolower(trim((string) ($data['shipping_method_code'] ?? '')));
        $portalClient = portal_auth_get_current_client($pdo);
        if ($customerName === '' && $portalClient) {
            $customerName = trim((string) ($portalClient['name'] ?? ''));
        }
        if ($customerEmail === '' && $portalClient) {
            $customerEmail = trim((string) ($portalClient['email'] ?? ''));
        }
        if ($customerPhone === '' && $portalClient) {
            $customerPhone = trim((string) ($portalClient['phone'] ?? ''));
        }
        if ($customerName === '' || $customerEmail === '') {
            $respondJson(['ok' => false, 'error' => 'Nombre y email son obligatorios.'], 422);
        }
        if (!filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
            $respondJson(['ok' => false, 'error' => 'Email inválido.'], 422);
        }
        if ($cart === []) {
            $respondJson(['ok' => false, 'error' => 'El carrito está vacío.'], 422);
        }

        $qtyByProduct = [];
        foreach ($cart as $line) {
            if (!is_array($line)) {
                continue;
            }
            $pid = (int) ($line['id'] ?? 0);
            $qty = max(0, (int) ($line['qty'] ?? 0));
            if ($pid > 0 && $qty > 0) {
                $qtyByProduct[$pid] = ($qtyByProduct[$pid] ?? 0) + $qty;
            }
        }
        if ($qtyByProduct === []) {
            $respondJson(['ok' => false, 'error' => 'Carrito inválido.'], 422);
        }

        $ids = array_keys($qtyByProduct);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        try {
            $stmt = $pdo->prepare("
                SELECT id, name, slug, sku, price, status
                FROM mod_store_builder_products
                WHERE id IN ({$placeholders})
            ");
            foreach ($ids as $i => $id) {
                $stmt->bindValue($i + 1, (int) $id, PDO::PARAM_INT);
            }
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            error_log('store_builder validate cart: ' . $e->getMessage());
            $respondJson(['ok' => false, 'error' => 'No se pudo validar el carrito.'], 500);
        }

        $valid = [];
        foreach ($rows as $row) {
            $rid = (int) ($row['id'] ?? 0);
            if ($rid <= 0 || strtolower((string) ($row['status'] ?? '')) !== 'active') {
                continue;
            }
            $valid[$rid] = $row;
        }
        if ($valid === []) {
            $respondJson(['ok' => false, 'error' => 'No hay productos válidos para comprar.'], 422);
        }

        $amountCents = 0;
        $orderLines = [];
        foreach ($qtyByProduct as $pid => $qty) {
            if (!isset($valid[$pid])) {
                continue;
            }
            $row = $valid[$pid];
            $unitCents = (int) round(((float) ($row['price'] ?? 0)) * 100);
            $lineCents = $unitCents * $qty;
            $amountCents += $lineCents;
            $orderLines[] = [
                'product_id' => $pid,
                'product_slug' => (string) ($row['slug'] ?? ''),
                'sku' => (string) ($row['sku'] ?? ''),
                'name' => (string) ($row['name'] ?? ''),
                'qty' => $qty,
                'unit_price_cents' => $unitCents,
                'line_total_cents' => $lineCents,
            ];
        }
        if ($amountCents <= 0 || $orderLines === []) {
            $respondJson(['ok' => false, 'error' => 'Total inválido.'], 422);
        }

        $shippingFullName = trim((string) ($shippingAddress['full_name'] ?? ''));
        if ($shippingFullName === '') {
            $shippingAddress['full_name'] = $customerName;
        }
        foreach (['line1', 'zip_code', 'city', 'province', 'country'] as $requiredField) {
            if (trim((string) ($shippingAddress[$requiredField] ?? '')) === '') {
                $respondJson(['ok' => false, 'error' => 'Completa la dirección de envío antes de continuar.'], 422);
            }
        }
        if (!$billingSame) {
            if (trim((string) ($billingAddress['full_name'] ?? '')) === '') {
                $billingAddress['full_name'] = $customerName;
            }
            foreach (['line1', 'zip_code', 'city', 'province', 'country'] as $requiredField) {
                if (trim((string) ($billingAddress[$requiredField] ?? '')) === '') {
                    $respondJson(['ok' => false, 'error' => 'Completa la dirección de facturación antes de continuar.'], 422);
                }
            }
        }

        $shippingMethods = store_builder_public_shipping_methods($settings, $amountCents, $shippingAddress);
        if ($shippingMethods === []) {
            $respondJson(['ok' => false, 'error' => 'No hay métodos de envío disponibles para esa dirección.'], 422);
        }
        if ($shippingMethodCode === '') {
            $shippingMethodCode = (string) ($shippingMethods[0]['code'] ?? '');
        }
        $selectedShippingMethod = null;
        foreach ($shippingMethods as $method) {
            if ((string) ($method['code'] ?? '') === $shippingMethodCode) {
                $selectedShippingMethod = $method;
                break;
            }
        }
        if (!$selectedShippingMethod) {
            $respondJson(['ok' => false, 'error' => 'El método de envío seleccionado ya no está disponible.'], 422);
        }

        $itemsSubtotalCents = $amountCents;
        $shippingAmountCents = max(0, (int) ($selectedShippingMethod['amount_cents'] ?? 0));
        $amountCents = $itemsSubtotalCents + $shippingAmountCents;

        $clientRes = store_builder_resolve_customer_client($pdo, $customerName, $customerEmail, [
            'phone' => $customerPhone,
            'dni' => $customerDni,
            'address' => (string) ($billingAddress['line1'] ?? ''),
            'zip_code' => (string) ($billingAddress['zip_code'] ?? ''),
            'city' => (string) ($billingAddress['city'] ?? ''),
            'province' => (string) ($billingAddress['province'] ?? ''),
            'country' => (string) ($billingAddress['country'] ?? 'España'),
        ]);
        if (!((bool) ($clientRes['ok'] ?? false))) {
            $respondJson(['ok' => false, 'error' => (string) ($clientRes['error'] ?? 'No se pudo preparar el cliente del CRM.')], 422);
        }
        $clientId = (int) ($clientRes['client_id'] ?? 0);

        $orderCode = store_builder_public_order_code();
        $metadata = [
            'channel' => 'store_public',
            'client_id' => $clientId,
            'lines' => $orderLines,
            'customer_phone' => $customerPhone,
            'customer_nif' => $customerDni,
            'customer_notes' => $customerNotes,
            'items_subtotal_cents' => $itemsSubtotalCents,
            'shipping_amount_cents' => $shippingAmountCents,
            'shipping_method' => $selectedShippingMethod,
            'shipping_address' => $shippingAddress,
            'billing_address' => $billingAddress,
        ];
        $metadataJson = json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($metadataJson === false) {
            $metadataJson = '{}';
        }
        $shippingAddressJson = json_encode($shippingAddress, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($shippingAddressJson === false) {
            $shippingAddressJson = '{}';
        }
        $billingAddressJson = json_encode($billingAddress, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($billingAddressJson === false) {
            $billingAddressJson = '{}';
        }

        try {
            $pdo->beginTransaction();
            $insertOrder = $pdo->prepare("
                INSERT INTO mod_store_builder_orders (
                    order_code, payment_order_id, client_id, customer_name, customer_email, customer_phone, currency,
                    items_subtotal_cents, shipping_amount_cents, amount_total_cents, status, shipping_method_code,
                    shipping_method_label, shipping_address_json, billing_address_json, customer_notes, metadata_json, created_at, updated_at
                ) VALUES (
                    :order_code, NULL, :client_id, :customer_name, :customer_email, :customer_phone, 'EUR',
                    :items_subtotal_cents, :shipping_amount_cents, :amount_total_cents, 'pending', :shipping_method_code,
                    :shipping_method_label, :shipping_address_json, :billing_address_json, :customer_notes, :metadata_json, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                )
            ");
            $insertOrder->execute([
                ':order_code' => $orderCode,
                ':client_id' => $clientId > 0 ? $clientId : null,
                ':customer_name' => $customerName,
                ':customer_email' => $customerEmail,
                ':customer_phone' => $customerPhone !== '' ? $customerPhone : null,
                ':items_subtotal_cents' => $itemsSubtotalCents,
                ':shipping_amount_cents' => $shippingAmountCents,
                ':amount_total_cents' => $amountCents,
                ':shipping_method_code' => (string) ($selectedShippingMethod['code'] ?? '') !== '' ? (string) $selectedShippingMethod['code'] : null,
                ':shipping_method_label' => (string) ($selectedShippingMethod['label'] ?? '') !== '' ? (string) $selectedShippingMethod['label'] : null,
                ':shipping_address_json' => $shippingAddressJson,
                ':billing_address_json' => $billingAddressJson,
                ':customer_notes' => $customerNotes !== '' ? $customerNotes : null,
                ':metadata_json' => $metadataJson,
            ]);
            $storeOrderId = (int) $pdo->lastInsertId();

            $insertItem = $pdo->prepare("
                INSERT INTO mod_store_builder_order_items (
                    store_order_id, product_id, product_name, product_slug, sku, quantity, unit_price_cents, line_total_cents, created_at
                ) VALUES (
                    :store_order_id, :product_id, :product_name, :product_slug, :sku, :quantity, :unit_price_cents, :line_total_cents, CURRENT_TIMESTAMP
                )
            ");
            foreach ($orderLines as $line) {
                $insertItem->execute([
                    ':store_order_id' => $storeOrderId,
                    ':product_id' => (int) ($line['product_id'] ?? 0) ?: null,
                    ':product_name' => (string) ($line['name'] ?? ''),
                    ':product_slug' => (string) ($line['product_slug'] ?? '') !== '' ? (string) $line['product_slug'] : null,
                    ':sku' => (string) ($line['sku'] ?? '') !== '' ? (string) $line['sku'] : null,
                    ':quantity' => (int) ($line['qty'] ?? 1),
                    ':unit_price_cents' => (int) ($line['unit_price_cents'] ?? 0),
                    ':line_total_cents' => (int) ($line['line_total_cents'] ?? 0),
                ]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('store_builder create store order: ' . $e->getMessage());
            $respondJson(['ok' => false, 'error' => 'No se pudo registrar el pedido comercial.'], 500);
        }

        $orderPayload = [
            'source_module' => 'store_builder',
            'source_ref' => 'store_builder_order_' . $storeOrderId,
            'title' => trim((string) ($settings['store_name'] ?? '')) !== '' ? 'Pedido ' . (string) $settings['store_name'] : 'Pedido tienda',
            'currency' => 'EUR',
            'amount_total_cents' => $amountCents,
            'customer_email' => $customerEmail,
            'customer_name' => $customerName,
            'metadata' => array_merge($metadata, [
                'client_id' => $clientId,
                'store_order_id' => $storeOrderId,
                'store_order_code' => $orderCode,
            ]),
        ];
        $orderRes = app_payments()->createOrder($orderPayload, null);
        if (!((bool) ($orderRes['ok'] ?? false))) {
            $pdo->prepare("UPDATE mod_store_builder_orders SET status = 'checkout_error', updated_at = CURRENT_TIMESTAMP WHERE id = :id")
                ->execute([':id' => $storeOrderId]);
            $respondJson(['ok' => false, 'error' => (string) ($orderRes['error'] ?? 'No se pudo crear la orden de pago.')], 422);
        }

        $paymentOrderId = (int) ($orderRes['order_id'] ?? 0);
        if ($paymentOrderId <= 0) {
            $pdo->prepare("UPDATE mod_store_builder_orders SET status = 'checkout_error', updated_at = CURRENT_TIMESTAMP WHERE id = :id")
                ->execute([':id' => $storeOrderId]);
            $respondJson(['ok' => false, 'error' => 'Orden de pago inválida.'], 422);
        }

        $pdo->prepare("
            UPDATE mod_store_builder_orders
            SET payment_order_id = :payment_order_id, updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ")->execute([
            ':payment_order_id' => $paymentOrderId,
            ':id' => $storeOrderId,
        ]);

        $successUrl = app_public_url('tienda', [
            'payment' => 'success',
            'order_id' => $paymentOrderId,
            'store_order_id' => $storeOrderId,
        ]);
        $cancelUrl = app_public_url('tienda', [
            'payment' => 'cancel',
            'order_id' => $paymentOrderId,
            'store_order_id' => $storeOrderId,
        ]);

        $checkoutRes = app_payments()->createCheckoutForOrder($paymentOrderId, [
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
        ]);
        if (!((bool) ($checkoutRes['ok'] ?? false))) {
            $pdo->prepare("UPDATE mod_store_builder_orders SET status = 'checkout_error', updated_at = CURRENT_TIMESTAMP WHERE id = :id")
                ->execute([':id' => $storeOrderId]);
            $respondJson(['ok' => false, 'error' => (string) ($checkoutRes['error'] ?? 'No se pudo iniciar checkout.')], 422);
        }

        $respondJson([
            'ok' => true,
            'order_id' => $paymentOrderId,
            'store_order_id' => $storeOrderId,
            'order_code' => $orderCode,
            'checkout_url' => (string) ($checkoutRes['checkout_url'] ?? ''),
            'client_id' => $clientId,
            'items_subtotal_cents' => $itemsSubtotalCents,
            'shipping_amount_cents' => $shippingAmountCents,
            'shipping_method_code' => (string) ($selectedShippingMethod['code'] ?? ''),
            'portal_welcome_sent' => (bool) ($clientRes['welcome_sent'] ?? false),
            'portal_warning' => (string) ($clientRes['warning'] ?? ''),
        ]);
    }
}

$html = '';
$css = '';
try {
    $stmt = $pdo->prepare('SELECT content_json FROM mod_store_builder_sections WHERE section_key = ? LIMIT 1');
    $stmt->execute(['grapes_project']);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($row) {
        $decoded = json_decode((string) ($row['content_json'] ?? ''), true);
        if (is_array($decoded)) {
            $html = trim((string) ($decoded['html'] ?? ''));
            $css = trim((string) ($decoded['css'] ?? ''));
        }
    }
} catch (Throwable $e) {
    error_log('store_builder public load project: ' . $e->getMessage());
}

$productsById = [];
$productsBySlug = [];
$productsRows = [];
$homeProducts = [];
$categoriesActive = [];
$homeCategories = [];
$categoryIdsBySlug = [];
$categoryProductLinks = [];
$activeCategorySlug = '';
$activeCategoryName = '';
$frontendProducts = [];
$frontendCategories = [];
$currentProduct = null;
$portalIdentity = null;
if (is_array($portalCheckoutClient) && (int) ($portalCheckoutClient['id'] ?? 0) > 0) {
    $portalIdentity = [
        'id' => (int) ($portalCheckoutClient['id'] ?? 0),
        'name' => (string) ($portalCheckoutClient['name'] ?? ''),
        'email' => (string) ($portalCheckoutClient['email'] ?? ''),
        'phone' => (string) ($portalCheckoutClient['phone'] ?? ''),
    ];
} elseif (is_array($portalCheckoutActiveClient) && (int) ($portalCheckoutActiveClient['id'] ?? 0) > 0) {
    $portalIdentity = [
        'id' => (int) ($portalCheckoutActiveClient['id'] ?? 0),
        'name' => (string) ($portalCheckoutActiveClient['name'] ?? ''),
        'email' => (string) ($portalCheckoutActiveClient['email'] ?? ''),
        'phone' => (string) ($portalCheckoutActiveClient['phone'] ?? ''),
    ];
}

try {
    $catCount = (int) ($pdo->query('SELECT COUNT(*) FROM mod_store_builder_categories')->fetchColumn() ?: 0);
    $prodCount = (int) ($pdo->query('SELECT COUNT(*) FROM mod_store_builder_products')->fetchColumn() ?: 0);
    if ($catCount === 0 && $prodCount === 0) {
        $pdo->beginTransaction();
        $insCat = $pdo->prepare("
            INSERT INTO mod_store_builder_categories (
                parent_id, slug, name, description, image_url, status, is_featured, sort_order, created_at, updated_at
            ) VALUES (
                NULL, :slug, :name, :description, :image_url, 'active', :is_featured, :sort_order, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
            )
        ");
        $demoCategories = [
            ['slug' => 'destacados', 'name' => 'Destacados', 'description' => 'Selección curada para la portada.', 'image_url' => 'https://picsum.photos/960/720?random=301', 'is_featured' => 1, 'sort_order' => 1],
            ['slug' => 'hogar', 'name' => 'Hogar', 'description' => 'Piezas funcionales para casa y oficina.', 'image_url' => 'https://picsum.photos/960/720?random=302', 'is_featured' => 1, 'sort_order' => 2],
            ['slug' => 'tecnologia', 'name' => 'Tecnología', 'description' => 'Accesorios y gadgets con foco comercial.', 'image_url' => 'https://picsum.photos/960/720?random=303', 'is_featured' => 1, 'sort_order' => 3],
            ['slug' => 'ofertas', 'name' => 'Ofertas', 'description' => 'Promociones activas para convertir mejor.', 'image_url' => 'https://picsum.photos/960/720?random=304', 'is_featured' => 0, 'sort_order' => 4],
        ];
        foreach ($demoCategories as $cat) {
            $insCat->execute([
                ':slug' => $cat['slug'],
                ':name' => $cat['name'],
                ':description' => $cat['description'],
                ':image_url' => $cat['image_url'],
                ':is_featured' => (int) $cat['is_featured'],
                ':sort_order' => (int) $cat['sort_order'],
            ]);
            $categoryIdsBySlug[$cat['slug']] = (int) $pdo->lastInsertId();
        }

        $insProd = $pdo->prepare("
            INSERT INTO mod_store_builder_products (
                name, slug, sku, price, image_url, short_description, long_description, status, is_featured, sort_order, created_at, updated_at
            ) VALUES (
                :name, :slug, :sku, :price, :image_url, :short_description, :long_description, 'active', :is_featured, :sort_order, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
            )
        ");
        $insLink = $pdo->prepare('INSERT INTO mod_store_builder_product_categories (product_id, category_id, created_at) VALUES (:product_id, :category_id, CURRENT_TIMESTAMP)');
        $demoProducts = [
            ['name' => 'Lámpara Aura', 'slug' => 'lampara-aura', 'sku' => 'SB-001', 'price' => 39.90, 'short' => 'Iluminación cálida para escritorio y salón.', 'long' => 'Lámpara con diseño limpio para tiendas lifestyle y hogar.', 'img' => 'https://picsum.photos/900/620?random=101', 'featured' => 1, 'sort' => 1, 'cat' => ['destacados', 'hogar']],
            ['name' => 'Altavoz Mini Beat', 'slug' => 'altavoz-mini-beat', 'sku' => 'SB-002', 'price' => 59.00, 'short' => 'Bluetooth compacto con sonido limpio.', 'long' => 'Audio compacto con foco en conversión y ticket medio.', 'img' => 'https://picsum.photos/900/620?random=102', 'featured' => 1, 'sort' => 2, 'cat' => ['destacados', 'tecnologia']],
            ['name' => 'Set Organización Desk', 'slug' => 'set-organizacion-desk', 'sku' => 'SB-003', 'price' => 24.50, 'short' => 'Pack minimal para ordenar tu espacio.', 'long' => 'Ideal para oficina, regalo corporativo o teletrabajo.', 'img' => 'https://picsum.photos/900/620?random=103', 'featured' => 0, 'sort' => 3, 'cat' => ['hogar', 'ofertas']],
            ['name' => 'Power Hub USB-C', 'slug' => 'power-hub-usbc', 'sku' => 'SB-004', 'price' => 79.00, 'short' => 'Hub con carga y puertos para trabajo diario.', 'long' => 'Accesorio premium orientado a setups modernos.', 'img' => 'https://picsum.photos/900/620?random=104', 'featured' => 0, 'sort' => 4, 'cat' => ['tecnologia', 'ofertas']],
            ['name' => 'Silla Soft Pro', 'slug' => 'silla-soft-pro', 'sku' => 'SB-005', 'price' => 129.00, 'short' => 'Ergonomía y diseño para jornada completa.', 'long' => 'Producto destacado para campañas de mobiliario y oficina.', 'img' => 'https://picsum.photos/900/620?random=105', 'featured' => 1, 'sort' => 5, 'cat' => ['destacados', 'hogar']],
            ['name' => 'Teclado Flow 75', 'slug' => 'teclado-flow-75', 'sku' => 'SB-006', 'price' => 89.00, 'short' => 'Perfil bajo, tacto preciso y silencioso.', 'long' => 'Pensado para productividad y estética de escritorio.', 'img' => 'https://picsum.photos/900/620?random=106', 'featured' => 0, 'sort' => 6, 'cat' => ['tecnologia']],
        ];
        foreach ($demoProducts as $product) {
            $insProd->execute([
                ':name' => $product['name'],
                ':slug' => $product['slug'],
                ':sku' => $product['sku'],
                ':price' => $product['price'],
                ':image_url' => $product['img'],
                ':short_description' => $product['short'],
                ':long_description' => $product['long'],
                ':is_featured' => (int) $product['featured'],
                ':sort_order' => (int) $product['sort'],
            ]);
            $productId = (int) $pdo->lastInsertId();
            foreach ($product['cat'] as $slug) {
                if (!isset($categoryIdsBySlug[$slug])) {
                    continue;
                }
                $insLink->execute([
                    ':product_id' => $productId,
                    ':category_id' => (int) $categoryIdsBySlug[$slug],
                ]);
            }
        }
        $pdo->commit();
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('store_builder demo seed: ' . $e->getMessage());
}

try {
    $stmtP = $pdo->query("
        SELECT id, name, slug, sku, price, image_url, short_description, long_description, status, is_featured, sort_order, seo_title, seo_description
        FROM mod_store_builder_products
    ");
    $productsRows = $stmtP ? ($stmtP->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    foreach ($productsRows as $row) {
        $id = (int) ($row['id'] ?? 0);
        if ($id <= 0) {
            continue;
        }
        $productsById[$id] = $row;
        $slug = strtolower(trim((string) ($row['slug'] ?? '')));
        if ($slug !== '') {
            $productsBySlug[$slug] = $row;
        }
    }
} catch (Throwable $e) {
    error_log('store_builder load products: ' . $e->getMessage());
}

try {
    $stmtC = $pdo->query("
        SELECT id, parent_id, slug, name, description, image_url, status, is_featured, sort_order, seo_title, seo_description
        FROM mod_store_builder_categories
        WHERE status <> 'archived'
        ORDER BY sort_order ASC, id ASC
    ");
    $categoriesActive = $stmtC ? ($stmtC->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    foreach ($categoriesActive as $cat) {
        $slug = strtolower(trim((string) ($cat['slug'] ?? '')));
        if ($slug !== '') {
            $categoryIdsBySlug[$slug] = (int) ($cat['id'] ?? 0);
        }
    }
} catch (Throwable $e) {
    error_log('store_builder load categories: ' . $e->getMessage());
}

try {
    $stmtPC = $pdo->query('SELECT product_id, category_id FROM mod_store_builder_product_categories');
    $links = $stmtPC ? ($stmtPC->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    foreach ($links as $link) {
        $pid = (int) ($link['product_id'] ?? 0);
        $cid = (int) ($link['category_id'] ?? 0);
        if ($pid > 0 && $cid > 0) {
            $categoryProductLinks[$pid][$cid] = true;
        }
    }
} catch (Throwable $e) {
    error_log('store_builder load category links: ' . $e->getMessage());
}

$activeRows = array_values(array_filter($productsRows, static function (array $row): bool {
    return strtolower((string) ($row['status'] ?? '')) === 'active';
}));
usort($activeRows, static function (array $a, array $b): int {
    $cmp = ((int) ($a['sort_order'] ?? 0)) <=> ((int) ($b['sort_order'] ?? 0));
    if ($cmp !== 0) {
        return $cmp;
    }
    return ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0));
});

$featuredRows = array_values(array_filter($activeRows, static function (array $row): bool {
    return (int) ($row['is_featured'] ?? 0) === 1;
}));
$selectedHomeProductIds = array_values(array_filter(array_map('intval', (array) ($settings['home_product_ids'] ?? [])), static function (int $id): bool {
    return $id > 0;
}));
$homeProducts = [];
if ($selectedHomeProductIds !== []) {
    $selectedMap = array_flip($selectedHomeProductIds);
    foreach ($activeRows as $row) {
        $pid = (int) ($row['id'] ?? 0);
        if ($pid > 0 && isset($selectedMap[$pid])) {
            $homeProducts[$pid] = $row;
        }
    }
    $ordered = [];
    foreach ($selectedHomeProductIds as $id) {
        if (isset($homeProducts[$id])) {
            $ordered[] = $homeProducts[$id];
        }
    }
    $homeProducts = $ordered;
}
if ($homeProducts === []) {
    $homeProducts = $featuredRows !== [] ? array_slice($featuredRows, 0, 8) : array_slice($activeRows, 0, 8);
}

$featuredCategories = array_values(array_filter($categoriesActive, static function (array $row): bool {
    return strtolower((string) ($row['status'] ?? '')) === 'active' && (int) ($row['is_featured'] ?? 0) === 1;
}));
$selectedHomeCategoryIds = array_values(array_filter(array_map('intval', (array) ($settings['home_category_ids'] ?? [])), static function (int $id): bool {
    return $id > 0;
}));
$homeCategories = [];
if ($selectedHomeCategoryIds !== []) {
    $selectedMap = array_flip($selectedHomeCategoryIds);
    foreach ($categoriesActive as $row) {
        $cid = (int) ($row['id'] ?? 0);
        if ($cid > 0 && strtolower((string) ($row['status'] ?? '')) === 'active' && isset($selectedMap[$cid])) {
            $homeCategories[$cid] = $row;
        }
    }
    $ordered = [];
    foreach ($selectedHomeCategoryIds as $id) {
        if (isset($homeCategories[$id])) {
            $ordered[] = $homeCategories[$id];
        }
    }
    $homeCategories = $ordered;
}
if ($homeCategories === []) {
    $homeCategories = $featuredCategories !== [] ? $featuredCategories : array_values(array_filter($categoriesActive, static function (array $row): bool {
    return strtolower((string) ($row['status'] ?? '')) === 'active';
    }));
}
$homeProducts = array_slice($homeProducts, 0, 8);
$homeCategories = array_slice($homeCategories, 0, 8);

foreach ($categoriesActive as $cat) {
    $slug = (string) ($cat['slug'] ?? '');
    if ($slug === '' || strtolower((string) ($cat['status'] ?? '')) !== 'active') {
        continue;
    }
    $frontendCategories[] = [
        'id' => (int) ($cat['id'] ?? 0),
        'slug' => $slug,
        'name' => (string) ($cat['name'] ?? $slug),
        'description' => (string) ($cat['description'] ?? ''),
        'image' => trim((string) ($cat['image_url'] ?? '')) !== '' ? (string) $cat['image_url'] : store_builder_public_svg((string) ($cat['name'] ?? $slug)),
        'is_featured' => (int) ($cat['is_featured'] ?? 0),
        'product_count' => 0,
    ];
}

foreach ($activeRows as $row) {
    $pid = (int) ($row['id'] ?? 0);
    if ($pid <= 0) {
        continue;
    }
    $cats = [];
    foreach ($frontendCategories as $idx => $cat) {
        $cid = (int) ($categoryIdsBySlug[(string) ($cat['slug'] ?? '')] ?? 0);
        if ($cid > 0 && isset($categoryProductLinks[$pid][$cid])) {
            $cats[] = (string) $cat['slug'];
            $frontendCategories[$idx]['product_count'] = (int) ($frontendCategories[$idx]['product_count'] ?? 0) + 1;
        }
    }
    $fallbackSvg = store_builder_public_svg((string) ($row['sku'] ?? 'Producto'));
    $frontendProducts[] = [
        'id' => $pid,
        'name' => (string) ($row['name'] ?? ''),
        'slug' => (string) ($row['slug'] ?? ''),
        'sku' => (string) ($row['sku'] ?? ''),
        'price' => (float) ($row['price'] ?? 0),
        'desc' => (string) ($row['short_description'] ?? ''),
        'long_desc' => (string) ($row['long_description'] ?? ''),
        'image' => trim((string) ($row['image_url'] ?? '')) !== '' ? (string) ($row['image_url'] ?? '') : $fallbackSvg,
        'categories' => $cats,
    ];
}

if ($requestedCategory !== '' && isset($categoryIdsBySlug[$requestedCategory])) {
    $activeCategorySlug = $requestedCategory;
    $filterCategoryId = (int) $categoryIdsBySlug[$requestedCategory];
    foreach ($categoriesActive as $cat) {
        if ((string) ($cat['slug'] ?? '') === $requestedCategory) {
            $activeCategoryName = (string) ($cat['name'] ?? '');
            break;
        }
    }
    $homeProducts = array_values(array_filter($activeRows, static function (array $row) use ($categoryProductLinks, $filterCategoryId): bool {
        $pid = (int) ($row['id'] ?? 0);
        return $pid > 0 && isset($categoryProductLinks[$pid][$filterCategoryId]);
    }));
}

if ($requestedProductSlug !== '' && isset($productsBySlug[$requestedProductSlug])) {
    $currentProduct = $productsBySlug[$requestedProductSlug];
}

$paymentState = '';
$paymentOrderId = trim((string) ($_GET['order_id'] ?? ''));
$storeOrderId = (int) ($_GET['store_order_id'] ?? 0);
$storeOrderRow = null;
if ($storeOrderId > 0) {
    $storeOrderRow = store_builder_sync_store_order($pdo, $storeOrderId);
}
$storeOrderCode = (string) ($storeOrderRow['order_code'] ?? '');
if ($storeOrderRow) {
    $localStatus = strtolower(trim((string) ($storeOrderRow['status'] ?? 'pending')));
    if ($localStatus === 'paid') {
        $paymentState = 'success';
    } elseif (($payment = strtolower(trim((string) ($_GET['payment'] ?? ''))) ) === 'cancel') {
        $paymentState = 'cancel';
    }
} else {
    $payment = strtolower(trim((string) ($_GET['payment'] ?? '')));
    if (in_array($payment, ['success', 'cancel'], true)) {
        $paymentState = $payment;
    }
}

$templateValues = [
    '{{store_name}}' => htmlspecialchars((string) ($settings['store_name'] ?? 'NEX Store'), ENT_QUOTES, 'UTF-8'),
    '{{store_tagline}}' => htmlspecialchars((string) ($settings['store_tagline'] ?? ''), ENT_QUOTES, 'UTF-8'),
    '{{hero_title}}' => htmlspecialchars((string) ($settings['hero_title'] ?? ''), ENT_QUOTES, 'UTF-8'),
    '{{hero_text}}' => htmlspecialchars((string) ($settings['hero_text'] ?? ''), ENT_QUOTES, 'UTF-8'),
    '{{hero_cta_label}}' => htmlspecialchars((string) ($settings['hero_cta_label'] ?? 'Comprar ahora'), ENT_QUOTES, 'UTF-8'),
    '{{hero_cta_link}}' => htmlspecialchars(trim((string) ($settings['hero_cta_link'] ?? '')) !== '' ? (string) $settings['hero_cta_link'] : '#sb-destacados', ENT_QUOTES, 'UTF-8'),
    '{{store_url}}' => htmlspecialchars($storeUrl, ENT_QUOTES, 'UTF-8'),
];

if ($html === '') {
    $template = store_builder_default_template();
    $html = strtr((string) ($template['html'] ?? ''), $templateValues);
    $css = trim((string) ($template['css'] ?? ''));
} else {
    $html = strtr($html, $templateValues);
}

$renderProductCard = static function (array $product) use ($storeUrl): string {
    $name = htmlspecialchars((string) ($product['name'] ?? ''), ENT_QUOTES, 'UTF-8');
    $slug = htmlspecialchars((string) ($product['slug'] ?? ''), ENT_QUOTES, 'UTF-8');
    $sku = htmlspecialchars((string) ($product['sku'] ?? ''), ENT_QUOTES, 'UTF-8');
    $desc = htmlspecialchars((string) ($product['short_description'] ?? ''), ENT_QUOTES, 'UTF-8');
    $img = trim((string) ($product['image_url'] ?? '')) !== '' ? (string) $product['image_url'] : store_builder_public_svg((string) ($product['sku'] ?? 'Producto'));
    $img = htmlspecialchars($img, ENT_QUOTES, 'UTF-8');
    $detailUrl = htmlspecialchars(app_public_url('tienda', ['product' => (string) ($product['slug'] ?? '')]), ENT_QUOTES, 'UTF-8');
    $price = number_format((float) ($product['price'] ?? 0), 2, ',', '.');

    return '<article class="sbp-card" data-sb-product-id="' . (int) ($product['id'] ?? 0) . '">'
        . '<a class="sbp-image-link" href="' . $detailUrl . '"><img class="sbp-image" src="' . $img . '" alt="' . $name . '" /></a>'
        . '<div class="sbp-body">'
        . '<p class="sbp-sku">' . $sku . '</p>'
        . '<h3 class="sbp-name"><a href="' . $detailUrl . '">' . $name . '</a></h3>'
        . '<p class="sbp-desc">' . $desc . '</p>'
        . '<div class="sbp-row"><strong class="sbp-price">' . $price . ' €</strong>'
        . '<div style="display:flex;gap:8px"><a href="' . $detailUrl . '" class="sbp-btn sbp-btn-outline">Ficha</a>'
        . '<button type="button" class="sbp-btn" data-sb-buy="' . (int) ($product['id'] ?? 0) . '">Comprar</button></div></div>'
        . '</div></article>';
};

$renderCategoryCard = static function (array $category): string {
    $name = htmlspecialchars((string) ($category['name'] ?? ''), ENT_QUOTES, 'UTF-8');
    $slug = htmlspecialchars((string) ($category['slug'] ?? ''), ENT_QUOTES, 'UTF-8');
    $desc = htmlspecialchars((string) ($category['description'] ?? ''), ENT_QUOTES, 'UTF-8');
    $img = trim((string) ($category['image_url'] ?? '')) !== '' ? (string) $category['image_url'] : store_builder_public_svg((string) ($category['name'] ?? 'Categoría'));
    $img = htmlspecialchars($img, ENT_QUOTES, 'UTF-8');
    $href = htmlspecialchars(app_public_url('tienda', ['cat' => (string) ($category['slug'] ?? '')]), ENT_QUOTES, 'UTF-8');
    return '<a class="sb-cat-card" href="' . $href . '">'
        . '<img class="sb-cat-card-image" src="' . $img . '" alt="' . $name . '">'
        . '<span class="sb-cat-card-body"><strong>' . $name . '</strong><small>' . $desc . '</small></span>'
        . '</a>';
};

$filterBarHtml = '';
if (!$currentProduct) {
    $searchValue = htmlspecialchars($requestedQuery, ENT_QUOTES, 'UTF-8');
    $filterBarHtml = '
        <section class="sb-store-tools">
            <div class="sb-store-tools-row">
                <div class="sb-store-search">
                    <label for="sb-store-search-input">Buscar</label>
                    <input id="sb-store-search-input" type="search" placeholder="Nombre, SKU o descripción" value="' . $searchValue . '" x-model="searchQuery" @input.debounce.200ms="handleSearchInput()">
                </div>
                <div class="sb-store-sort">
                    <label for="sb-store-sort-select">Ordenar</label>
                    <select id="sb-store-sort-select" x-model="sortMode" @change="handleSortChange()">
                        <option value="relevance">Relevancia</option>
                        <option value="price_asc">Precio ascendente</option>
                        <option value="price_desc">Precio descendente</option>
                        <option value="name_asc">Nombre A-Z</option>
                    </select>
                </div>
            </div>
            <div class="sb-store-meta">
                <strong x-text="visibleCountLabel()"></strong>
                <button type="button" class="sbp-btn-outline" x-show="hasActiveFilters()" @click="clearFilters()">Limpiar filtros</button>
            </div>
        </section>';
}

if ($productsById !== [] && trim($html) !== '' && !$currentProduct) {
    if (class_exists('DOMDocument')) {
        $appendHtmlFragment = static function (DOMDocument $dom, DOMElement $target, string $htmlChunk): void {
            $htmlChunk = trim($htmlChunk);
            while ($target->firstChild) {
                $target->removeChild($target->firstChild);
            }
            if ($htmlChunk === '') {
                return;
            }
            $frag = $dom->createDocumentFragment();
            $ok = @$frag->appendXML($htmlChunk);
            if ($ok === true) {
                $target->appendChild($frag);
                return;
            }
            $target->appendChild($dom->createTextNode(strip_tags($htmlChunk)));
        };

        $dom = new DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $loaded = $dom->loadHTML('<?xml encoding="utf-8" ?><div id="sb-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        if ($loaded) {
            $xpath = new DOMXPath($dom);
            $slotProducts = $xpath->query('//*[@data-sb-slot="home-products"]');
            if ($slotProducts !== false) {
                foreach ($slotProducts as $slot) {
                    if (!($slot instanceof DOMElement)) {
                        continue;
                    }
                    $cards = '';
                    foreach ($homeProducts as $product) {
                        $cards .= $renderProductCard($product);
                    }
                    if ($cards === '') {
                        $cards = '<p style="color:#64748b;">No hay productos activos para portada.</p>';
                    }
                    $appendHtmlFragment($dom, $slot, $cards);
                }
            }

            $slotCategories = $xpath->query('//*[@data-sb-slot="home-categories"]');
            if ($slotCategories !== false) {
                foreach ($slotCategories as $slot) {
                    if (!($slot instanceof DOMElement)) {
                        continue;
                    }
                    $cards = '';
                    foreach ($homeCategories as $category) {
                        $cards .= $renderCategoryCard($category);
                    }
                    if ($cards === '') {
                        $cards = '<p style="color:#64748b;">No hay categorías activas.</p>';
                    }
                    $appendHtmlFragment($dom, $slot, $cards);
                }
            }

            $root = $dom->getElementById('sb-root');
            if ($root instanceof DOMElement) {
                $rebuilt = '';
                foreach ($root->childNodes as $child) {
                    $rebuilt .= $dom->saveHTML($child);
                }
                $html = $rebuilt;
            }
        }
        libxml_clear_errors();
    }
}

$pageTitle = trim((string) ($settings['seo_title'] ?? 'Tienda online'));
$pageDescription = trim((string) ($settings['seo_description'] ?? 'Catálogo online publicado desde Store Builder.'));
$productDetailHtml = '';

if ($currentProduct) {
    $currentProductId = (int) ($currentProduct['id'] ?? 0);
    $relatedProducts = array_values(array_filter($activeRows, static function (array $row) use ($currentProductId): bool {
        return (int) ($row['id'] ?? 0) !== $currentProductId;
    }));
    $relatedProducts = array_slice($relatedProducts, 0, 4);
    $productImage = trim((string) ($currentProduct['image_url'] ?? '')) !== '' ? (string) $currentProduct['image_url'] : store_builder_public_svg((string) ($currentProduct['sku'] ?? 'Producto'));
    $pageTitle = trim((string) ($currentProduct['seo_title'] ?? '')) !== '' ? (string) $currentProduct['seo_title'] : (string) ($currentProduct['name'] ?? 'Producto');
    $pageDescription = trim((string) ($currentProduct['seo_description'] ?? '')) !== '' ? (string) $currentProduct['seo_description'] : (string) ($currentProduct['short_description'] ?? $pageDescription);
    $productDetailHtml = '
        <main class="sb-store sb-product-page">
            <section class="sb-product-hero">
                <a class="sb-back-link" href="' . htmlspecialchars($storeUrl, ENT_QUOTES, 'UTF-8') . '">← Volver a la tienda</a>
                <div class="sb-product-grid">
                    <div class="sb-product-media">
                        <img src="' . htmlspecialchars($productImage, ENT_QUOTES, 'UTF-8') . '" alt="' . htmlspecialchars((string) ($currentProduct['name'] ?? ''), ENT_QUOTES, 'UTF-8') . '">
                    </div>
                    <div class="sb-product-copy">
                        <p class="sb-kicker">' . htmlspecialchars((string) ($currentProduct['sku'] ?? ''), ENT_QUOTES, 'UTF-8') . '</p>
                        <h1>' . htmlspecialchars((string) ($currentProduct['name'] ?? ''), ENT_QUOTES, 'UTF-8') . '</h1>
                        <p class="sb-product-price">' . number_format((float) ($currentProduct['price'] ?? 0), 2, ',', '.') . ' €</p>
                        <p class="sb-product-desc">' . nl2br(htmlspecialchars((string) ($currentProduct['long_description'] ?: $currentProduct['short_description'] ?? ''), ENT_QUOTES, 'UTF-8')) . '</p>
                        <div class="sb-product-actions">
                            <button type="button" class="sb-btn sb-btn-primary" data-sb-buy="' . (int) ($currentProduct['id'] ?? 0) . '">Añadir al carrito</button>
                            <a href="' . htmlspecialchars($storeUrl, ENT_QUOTES, 'UTF-8') . '" class="sb-btn sb-btn-ghost">Seguir comprando</a>
                        </div>
                    </div>
                </div>
            </section>
            <section class="sb-section">
                <div class="sb-section-head"><h2>También puede interesarte</h2></div>
                <div class="sb-grid">';
    foreach ($relatedProducts as $related) {
        $productDetailHtml .= $renderProductCard($related);
    }
    $productDetailHtml .= '</div></section></main>';
}

$checkoutPageHtml = '';
if ($isCheckoutPage) {
    $checkoutPageHtml = '
        <main class="sb-checkout-page">
            <section class="sb-checkout-shell">
                <div class="sb-checkout-main">
                    <div class="sb-checkout-head">
                        <a href="' . htmlspecialchars($storeUrl, ENT_QUOTES, 'UTF-8') . '" class="sb-back-link">Volver a tienda</a>
                        <p class="sb-kicker">CHECKOUT CRM</p>
                        <h1>Compra conectada con tu portal de cliente</h1>
                        <p class="sb-checkout-intro">Accede si ya eres cliente del CRM o crea tu acceso durante la compra. El pedido quedará vinculado a tu ficha y podrás seguirlo después.</p>
                    </div>
                    <div class="sb-checkout-steps">
                        <span>1. Identidad</span>
                        <span>2. Datos de compra</span>
                        <span>3. Pago seguro</span>
                    </div>
                    <section class="sb-checkout-panel">
                        <div class="sb-checkout-panel-head">
                            <div>
                                <p class="sb-kicker">PASO 1</p>
                                <h2>Identifícate o crea tu acceso</h2>
                            </div>
                            <template x-if="portalClient">
                                <span class="sb-auth-badge">Sesión CRM activa</span>
                            </template>
                        </div>
                        <template x-if="portalClient">
                            <div class="sb-identity-live">
                                <div>
                                    <strong x-text="portalClient.name || checkout.name || \'Cliente\'"></strong>
                                    <p x-text="portalClient.email || checkout.email || \'\'"></p>
                                </div>
                                <button type="button" class="sb-btn sb-btn-ghost" @click="logoutPortalClient()">Cerrar sesión</button>
                            </div>
                        </template>
                        <template x-if="!portalClient">
                            <div class="sb-identity-switch">
                                <button type="button" class="sb-switch-btn" :class="authMode === \'login\' ? \'is-active\' : \'\'" @click="authMode = \'login\'">Ya soy cliente</button>
                                <button type="button" class="sb-switch-btn" :class="authMode === \'register\' ? \'is-active\' : \'\'" @click="authMode = \'register\'">Crear acceso con la compra</button>
                            </div>
                        </template>
                        <div class="sb-checkout-grid">
                            <article class="sb-auth-card" x-show="!portalClient && authMode === \'login\'" x-cloak>
                                <p class="sb-auth-card-kicker">Portal CRM</p>
                                <h3>Inicia sesión</h3>
                                <p>Si ya eres cliente del CRM, entra aquí para reutilizar tu acceso, tus datos y el seguimiento del pedido.</p>
                                <label class="sb-field">
                                    <span>Email</span>
                                    <input type="email" x-model="login.email" placeholder="tu@email.com">
                                </label>
                                <label class="sb-field">
                                    <span>Contraseña</span>
                                    <input type="password" x-model="login.password" placeholder="Tu contraseña">
                                </label>
                                <div class="sb-inline-actions">
                                    <button type="button" class="sb-btn sb-btn-primary" :disabled="authLoading" @click="submitPortalLogin()">
                                        <span x-text="authLoading ? \'Accediendo...\' : \'Entrar y continuar\'"></span>
                                    </button>
                                    <a class="sb-text-link" href="' . htmlspecialchars(app_path('forgot_password.php?type=client'), ENT_QUOTES, 'UTF-8') . '">He olvidado mi contraseña</a>
                                </div>
                            </article>
                            <article class="sb-auth-card" x-show="portalClient || authMode === \'register\'" x-cloak>
                                <p class="sb-auth-card-kicker">Alta rápida</p>
                                <h3 x-text="portalClient ? \'Revisa tu identidad\' : \'Crea tu acceso durante la compra\'"></h3>
                                <p x-text="portalClient ? \'Puedes ajustar los datos comerciales antes de enviar el pedido.\' : \'Cuando confirmes el pago, tu ficha quedará creada o enlazada en el CRM y recibirás acceso al portal cliente.\'"></p>
                                <div class="sb-form-grid">
                                    <label class="sb-field sb-field-span">
                                        <span>Nombre completo</span>
                                        <input type="text" x-model="checkout.name" placeholder="Nombre y apellidos">
                                    </label>
                                    <label class="sb-field sb-field-span">
                                        <span>Email de acceso</span>
                                        <input type="email" x-model="checkout.email" @blur="checkCustomerEmail()" placeholder="tu@email.com">
                                    </label>
                                    <label class="sb-field">
                                        <span>Teléfono</span>
                                        <input type="text" x-model="checkout.phone" placeholder="Opcional">
                                    </label>
                                    <label class="sb-field">
                                        <span>NIF / CIF</span>
                                        <input type="text" x-model="checkout.nif" placeholder="Opcional">
                                    </label>
                                </div>
                                <label class="sb-field">
                                    <span>Notas del pedido</span>
                                    <textarea x-model="checkout.notes" rows="4" placeholder="Indicaciones de entrega, facturación o contexto comercial."></textarea>
                                </label>
                            </article>
                        </div>
                        <div class="sb-inline-feedback" x-show="identityHint" x-cloak>
                            <p x-text="identityHint"></p>
                        </div>
                        <div class="sb-inline-feedback sb-inline-feedback-error" x-show="checkoutError" x-cloak>
                            <p x-text="checkoutError"></p>
                        </div>
                    </section>
                    <section class="sb-checkout-panel">
                        <div class="sb-checkout-panel-head">
                            <div>
                                <p class="sb-kicker">PASO 2</p>
                                <h2>Entrega y facturación</h2>
                            </div>
                        </div>
                        <div class="sb-address-shell">
                            <article class="sb-address-card">
                                <div class="sb-checkout-copy">
                                    <h3>Dirección de envío</h3>
                                    <p>Estos datos se guardan como snapshot del pedido y se usan para calcular métodos de envío.</p>
                                </div>
                                <div class="sb-form-grid">
                                    <label class="sb-field sb-field-span">
                                        <span>Destinatario</span>
                                        <input type="text" x-model="shipping.full_name" placeholder="Nombre de recepción">
                                    </label>
                                    <label class="sb-field sb-field-span">
                                        <span>Dirección</span>
                                        <input type="text" x-model="shipping.line1" placeholder="Calle, número, escalera...">
                                    </label>
                                    <label class="sb-field sb-field-span">
                                        <span>Dirección adicional</span>
                                        <input type="text" x-model="shipping.line2" placeholder="Piso, puerta, referencias">
                                    </label>
                                    <label class="sb-field">
                                        <span>Código postal</span>
                                        <input type="text" x-model="shipping.zip_code" placeholder="41001">
                                    </label>
                                    <label class="sb-field">
                                        <span>Ciudad</span>
                                        <input type="text" x-model="shipping.city" placeholder="Sevilla">
                                    </label>
                                    <label class="sb-field">
                                        <span>Provincia</span>
                                        <input type="text" x-model="shipping.province" placeholder="Sevilla">
                                    </label>
                                    <label class="sb-field">
                                        <span>País</span>
                                        <input type="text" x-model="shipping.country" placeholder="España">
                                    </label>
                                </div>
                            </article>
                            <article class="sb-address-card">
                                <div class="sb-checkout-copy">
                                    <h3>Dirección de facturación</h3>
                                    <p>Si usas una distinta, la guardamos junto al pedido para facturación y soporte interno.</p>
                                </div>
                                <label class="sb-toggle-card">
                                    <input type="checkbox" x-model="billingSameAsShipping" class="h-4 w-4">
                                    <div>
                                        <strong>Usar la misma dirección</strong>
                                        <p>Recomendado para el MVP si no necesitas facturación separada.</p>
                                    </div>
                                </label>
                                <div class="sb-form-grid" x-show="!billingSameAsShipping" x-cloak>
                                    <label class="sb-field sb-field-span">
                                        <span>Nombre fiscal</span>
                                        <input type="text" x-model="billing.full_name" placeholder="Nombre o razón social">
                                    </label>
                                    <label class="sb-field sb-field-span">
                                        <span>Dirección</span>
                                        <input type="text" x-model="billing.line1" placeholder="Dirección fiscal">
                                    </label>
                                    <label class="sb-field sb-field-span">
                                        <span>Dirección adicional</span>
                                        <input type="text" x-model="billing.line2" placeholder="Piso, oficina, referencia">
                                    </label>
                                    <label class="sb-field">
                                        <span>Código postal</span>
                                        <input type="text" x-model="billing.zip_code" placeholder="41001">
                                    </label>
                                    <label class="sb-field">
                                        <span>Ciudad</span>
                                        <input type="text" x-model="billing.city" placeholder="Sevilla">
                                    </label>
                                    <label class="sb-field">
                                        <span>Provincia</span>
                                        <input type="text" x-model="billing.province" placeholder="Sevilla">
                                    </label>
                                    <label class="sb-field">
                                        <span>País</span>
                                        <input type="text" x-model="billing.country" placeholder="España">
                                    </label>
                                </div>
                            </article>
                        </div>
                    </section>
                    <section class="sb-checkout-panel">
                        <div class="sb-checkout-panel-head">
                            <div>
                                <p class="sb-kicker">PASO 3</p>
                                <h2>Validación y pago</h2>
                            </div>
                        </div>
                        <div class="sb-checkout-confirm">
                            <article>
                                <h3>Método de entrega</h3>
                                <div class="sb-shipping-methods">
                                    <template x-if="!availableShippingMethods.length">
                                        <div class="sb-inline-feedback sb-inline-feedback-error">
                                            <p>No hay métodos de envío disponibles con la dirección actual.</p>
                                        </div>
                                    </template>
                                    <template x-for="method in availableShippingMethods" :key="method.code">
                                        <label class="sb-shipping-option" :class="shippingMethodCode === method.code ? \'is-active\' : \'\'">
                                            <input type="radio" name="shipping_method_code" :value="method.code" x-model="shippingMethodCode">
                                            <div>
                                                <strong x-text="method.label"></strong>
                                                <p x-text="method.amount_cents > 0 ? (\'+\' + formatCents(method.amount_cents) + \' €\') : \'Sin coste adicional\'"></p>
                                            </div>
                                        </label>
                                    </template>
                                </div>
                            </article>
                            <article>
                                <h3>Qué ocurre al confirmar</h3>
                                <ul>
                                    <li>El pedido comercial se registra dentro del módulo.</li>
                                    <li>El comprador queda enlazado a `clients` y a su portal.</li>
                                    <li>El cobro se delega al motor central ya configurado en el CRM.</li>
                                </ul>
                                <p x-show="portalClient">Ya estás autenticado como cliente del CRM. El pedido se asociará a esa sesión.</p>
                                <p x-show="!portalClient">Si este email ya existe como cliente del CRM, te conviene iniciar sesión. Si no existe, lo crearemos o lo enlazaremos al confirmar la compra.</p>
                            </article>
                        </div>
                    </section>
                </div>
                <aside class="sb-checkout-sidebar">
                    <section class="sb-summary-card">
                        <div class="sb-summary-head">
                            <p class="sb-kicker">TU PEDIDO</p>
                            <h2>Resumen de compra</h2>
                        </div>
                        <div class="sb-summary-lines">
                            <template x-if="!cart.length">
                                <div class="sb-summary-empty">
                                    <p>Tu carrito está vacío. Vuelve a la tienda para añadir productos antes de continuar.</p>
                                    <a class="sb-btn sb-btn-ghost" href="' . htmlspecialchars($storeUrl, ENT_QUOTES, 'UTF-8') . '">Volver al catálogo</a>
                                </div>
                            </template>
                            <template x-for="line in cart" :key="line.id">
                                <article class="sb-summary-line">
                                    <div>
                                        <strong x-text="line.name"></strong>
                                        <p x-text="\'Cantidad: \' + line.qty"></p>
                                    </div>
                                    <span x-text="formatPrice(line.price * line.qty) + \' €\'"></span>
                                </article>
                            </template>
                        </div>
                        <div class="sb-summary-total">
                            <span>Subtotal</span>
                            <strong x-text="formatPrice(cartTotal) + \' €\'"></strong>
                        </div>
                        <div class="sb-summary-line sb-summary-line-muted">
                            <div>
                                <strong>Envío</strong>
                                <p x-text="selectedShippingMethod ? selectedShippingMethod.label : \'Pendiente de dirección\'"></p>
                            </div>
                            <span x-text="selectedShippingMethod ? (selectedShippingMethod.amount_cents > 0 ? formatCents(selectedShippingMethod.amount_cents) + \' €\' : \'Gratis\') : \'--\'"></span>
                        </div>
                        <div class="sb-summary-total">
                            <span>Total</span>
                            <strong x-text="formatPrice(checkoutGrandTotal) + \' €\'"></strong>
                        </div>
                        <div class="sb-summary-actions">
                            <button type="button" class="sb-btn sb-btn-primary sb-btn-block" :disabled="processingCheckout || !cart.length" @click="submitCheckoutPage()">
                                <span x-text="processingCheckout ? \'Conectando pago...\' : \'Ir al pago seguro\'"></span>
                            </button>
                            <button type="button" class="sb-btn sb-btn-ghost sb-btn-block" @click="openCart()">Revisar carrito</button>
                        </div>
                        <p class="sb-summary-foot">El checkout usará el proveedor de pagos activo en el core del CRM.</p>
                    </section>
                </aside>
            </section>
        </main>';
}

$initialState = [
    'paymentState' => $paymentState,
    'paymentOrderId' => $paymentOrderId,
    'storeOrderCode' => $storeOrderCode,
    'checkoutPage' => $isCheckoutPage,
    'checkoutUrl' => $checkoutUrl,
    'portalClient' => $portalIdentity,
];
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8'); ?></title>
    <meta name="description" content="<?php echo htmlspecialchars($pageDescription, ENT_QUOTES, 'UTF-8'); ?>">
    <style>
        <?php echo $css; ?>
        [x-cloak]{display:none!important}
        body{margin:0;font-family:'Inter',system-ui,-apple-system,sans-serif;background:#f8fafc;color:#0f172a}
        .sb-cat-card{display:flex;flex-direction:column;gap:10px;text-decoration:none;color:#0f172a;border:1px solid #e2e8f0;border-radius:24px;overflow:hidden;background:#ffffff;min-height:100%;transition:all 0.3s;box-shadow: 0 4px 20px rgba(0,0,0,0.02);}
        .sb-cat-card:hover{transform:translateY(-4px);border-color:#cbd5e1;box-shadow:0 12px 30px rgba(0,0,0,0.06);}
        .sb-cat-card-image{width:100%;aspect-ratio:4/3;object-fit:cover;background:#f1f5f9}
        .sb-cat-card-body{display:grid;gap:6px;padding:20px}
        .sb-cat-card-body strong{font-size:18px;font-weight:600;}
        .sb-cat-card-body small{font-size:14px;line-height:1.6;color:#64748b}
        .sbp-image-link,.sbp-name a{text-decoration:none;color:inherit}
        .sb-store-tools{max-width:1400px;margin:24px auto 0;padding:0 24px}
        .sb-store-tools-row{display:grid;grid-template-columns:minmax(0,1fr) 220px;gap:16px;align-items:end;background:#ffffff;padding:20px;border-radius:24px;border:1px solid #e2e8f0;box-shadow:0 10px 30px rgba(0,0,0,0.02);}
        .sb-store-search,.sb-store-sort{display:grid;gap:8px}
        .sb-store-search label,.sb-store-sort label{font-size:12px;font-weight:700;color:#64748b;letter-spacing:.04em;text-transform:uppercase}
        .sb-store-search input,.sb-store-sort select{height:46px;border:1px solid #cbd5e1;border-radius:14px;padding:0 16px;background:#f8fafc;color:#0f172a;outline:none;transition:all 0.2s;font-family:inherit;}
        .sb-store-search input:focus,.sb-store-sort select:focus{border-color:#0f172a;background:#ffffff;}
        .sb-store-meta{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-top:16px;color:#64748b;font-size:14px;padding:0 10px;}
        .sb-floating-cart{position:fixed;right:24px;bottom:24px;z-index:60;height:52px;border:none;border-radius:999px;background:#0f172a;color:#ffffff;padding:0 24px;font-weight:700;box-shadow:0 8px 30px rgba(15,23,42,.25);cursor:pointer;transition:all 0.2s;}
        .sb-floating-cart:hover{transform:translateY(-2px);background:#1e293b;box-shadow:0 12px 40px rgba(15,23,42,.35);}
        .sb-drawer-backdrop{position:fixed;inset:0;background:rgba(15,23,42,.3);backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);z-index:70}
        .sb-drawer{position:fixed;top:0;right:0;height:100dvh;width:min(440px,96vw);background:#ffffff;z-index:80;box-shadow:-10px 0 50px rgba(0,0,0,.15);display:flex;flex-direction:column;border-left:1px solid #e2e8f0;}
        .sb-drawer-head{padding:24px;border-bottom:1px solid #f1f5f9;display:flex;justify-content:space-between;align-items:center;font-size:20px;font-weight:700;}
        .sb-drawer-body{padding:24px;overflow:auto;flex:1;display:grid;gap:16px;align-content:start;}
        .sb-line{display:flex;justify-content:space-between;gap:10px;font-size:15px;align-items:center;color:#0f172a;}
        .sb-close{height:36px;padding:0 14px;border:1px solid #e2e8f0;background:#f8fafc;color:#475569;border-radius:10px;cursor:pointer;transition:all 0.2s;font-weight:600;}
        .sb-close:hover{background:#f1f5f9;color:#0f172a;}
        .sb-modal{position:fixed;inset:0;background:rgba(15,23,42,.4);backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px);z-index:90;display:flex;align-items:center;justify-content:center;padding:16px}
        .sb-modal-card{width:min(900px,96vw);max-height:92dvh;overflow:auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:32px;display:grid;grid-template-columns:1.2fr 0.8fr;gap:40px;padding:40px;box-shadow:0 30px 60px rgba(0,0,0,0.15);}
        .sb-modal-card img{width:100%;border-radius:24px;aspect-ratio:4/3;object-fit:cover;background:#f1f5f9;box-shadow:0 10px 30px rgba(0,0,0,0.05);}
        .sb-checkout{padding:24px;border-top:1px solid #f1f5f9;background:#f8fafc;display:grid;gap:16px}
        .sb-checkout input{height:48px;border:1px solid #cbd5e1;border-radius:14px;padding:0 16px;background:#ffffff;color:#0f172a;outline:none;}
        .sb-checkout input:focus{border-color:#0f172a;}
        .sb-checkout-page{max-width:1400px;margin:0 auto;padding:24px 24px 72px}
        .sb-checkout-shell{display:grid;grid-template-columns:minmax(0,1.12fr) minmax(360px,.88fr);gap:24px;align-items:start}
        .sb-checkout-main{display:grid;gap:18px}
        .sb-checkout-head{display:grid;gap:10px}
        .sb-checkout-head h1{margin:0;font-size:48px;line-height:1.02;font-weight:800;letter-spacing:-0.04em}
        .sb-checkout-intro{margin:0;max-width:760px;color:#475569;font-size:16px;line-height:1.7}
        .sb-checkout-steps{display:flex;flex-wrap:wrap;gap:10px}
        .sb-checkout-steps span{display:inline-flex;align-items:center;height:34px;padding:0 14px;border-radius:999px;background:#e2e8f0;color:#334155;font-size:12px;font-weight:700;letter-spacing:.08em;text-transform:uppercase}
        .sb-checkout-panel{background:#fff;border:1px solid #e2e8f0;border-radius:24px;padding:24px;display:grid;gap:18px;box-shadow:0 10px 28px rgba(15,23,42,.05)}
        .sb-checkout-panel-head{display:flex;justify-content:space-between;gap:16px;align-items:flex-start}
        .sb-checkout-panel-head h2{margin:6px 0 0;font-size:28px;line-height:1.05}
        .sb-auth-badge{display:inline-flex;align-items:center;height:34px;padding:0 14px;border-radius:999px;background:#dcfce7;color:#166534;font-size:12px;font-weight:700}
        .sb-identity-switch{display:flex;gap:10px;flex-wrap:wrap}
        .sb-switch-btn{height:44px;padding:0 18px;border-radius:999px;border:1px solid #cbd5e1;background:#fff;color:#334155;font-weight:700;cursor:pointer}
        .sb-switch-btn.is-active{background:#0f172a;border-color:#0f172a;color:#fff}
        .sb-checkout-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
        .sb-auth-card{border:1px solid #e2e8f0;border-radius:20px;background:#f8fafc;padding:20px;display:grid;gap:14px}
        .sb-auth-card-kicker{margin:0;font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:#64748b;font-weight:700}
        .sb-auth-card h3{margin:0;font-size:22px}
        .sb-auth-card p{margin:0;color:#475569;line-height:1.6}
        .sb-checkout-copy{display:grid;gap:6px}
        .sb-checkout-copy h3{margin:0;font-size:22px}
        .sb-checkout-copy p{margin:0;color:#475569;line-height:1.6}
        .sb-address-shell{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
        .sb-address-card{border:1px solid #e2e8f0;border-radius:20px;background:#f8fafc;padding:20px;display:grid;gap:16px}
        .sb-form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
        .sb-field{display:grid;gap:8px}
        .sb-field span{font-size:12px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#475569}
        .sb-field input,.sb-field textarea{width:100%;border:1px solid #cbd5e1;border-radius:14px;padding:0 14px;background:#fff;color:#0f172a;outline:none;font-family:inherit}
        .sb-field input{height:48px}
        .sb-field textarea{padding-top:12px;padding-bottom:12px;resize:vertical;min-height:120px}
        .sb-field input:focus,.sb-field textarea:focus{border-color:#0f172a}
        .sb-field-span{grid-column:1/-1}
        .sb-toggle-card{display:flex;align-items:flex-start;gap:12px;padding:16px;border:1px solid #e2e8f0;border-radius:18px;background:#fff}
        .sb-toggle-card strong{display:block;font-size:14px}
        .sb-toggle-card p{margin:4px 0 0;color:#475569;font-size:13px;line-height:1.5}
        .sb-inline-actions{display:flex;flex-wrap:wrap;gap:12px;align-items:center}
        .sb-text-link{text-decoration:none;color:#0f172a;font-weight:700}
        .sb-inline-feedback{border:1px solid #bfdbfe;background:#eff6ff;color:#1d4ed8;border-radius:18px;padding:14px 16px}
        .sb-inline-feedback p{margin:0;line-height:1.6}
        .sb-inline-feedback-error{border-color:#fecaca;background:#fef2f2;color:#b91c1c}
        .sb-identity-live{display:flex;justify-content:space-between;align-items:center;gap:16px;padding:18px;border:1px solid #bbf7d0;background:#f0fdf4;border-radius:20px}
        .sb-identity-live strong{display:block;font-size:18px}
        .sb-identity-live p{margin:4px 0 0;color:#166534}
        .sb-shipping-methods{display:grid;gap:12px}
        .sb-shipping-option{display:flex;gap:12px;align-items:flex-start;padding:16px;border:1px solid #cbd5e1;border-radius:18px;background:#fff;cursor:pointer;transition:all .2s}
        .sb-shipping-option.is-active{border-color:#0f172a;background:#f8fafc}
        .sb-shipping-option strong{display:block}
        .sb-shipping-option p{margin:4px 0 0;color:#475569;font-size:14px}
        .sb-checkout-confirm{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
        .sb-checkout-confirm article{border:1px solid #e2e8f0;border-radius:18px;padding:18px;background:#f8fafc}
        .sb-checkout-confirm h3{margin:0 0 10px;font-size:18px}
        .sb-checkout-confirm p,.sb-checkout-confirm li{color:#475569;line-height:1.6}
        .sb-checkout-confirm ul{margin:0;padding-left:18px;display:grid;gap:8px}
        .sb-checkout-sidebar{position:sticky;top:24px}
        .sb-summary-card{background:linear-gradient(180deg,#0f172a 0%,#111827 100%);color:#f8fafc;border-radius:28px;padding:24px;display:grid;gap:18px;box-shadow:0 14px 34px rgba(15,23,42,.22)}
        .sb-summary-head h2{margin:6px 0 0;font-size:28px;line-height:1.05}
        .sb-summary-lines{display:grid;gap:12px}
        .sb-summary-line{display:flex;justify-content:space-between;gap:12px;padding:14px 0;border-bottom:1px solid rgba(148,163,184,.22)}
        .sb-summary-line strong{display:block}
        .sb-summary-line p{margin:6px 0 0;color:#cbd5e1;font-size:14px}
        .sb-summary-line span{font-weight:700}
        .sb-summary-line-muted{padding-top:0}
        .sb-summary-total{display:flex;justify-content:space-between;gap:12px;align-items:center;padding-top:4px;font-size:18px}
        .sb-summary-total strong{font-size:28px}
        .sb-summary-actions{display:grid;gap:10px}
        .sb-btn-block{width:100%}
        .sb-summary-foot{margin:0;color:#cbd5e1;font-size:14px;line-height:1.6}
        .sb-summary-empty{display:grid;gap:12px;padding:14px 0}
        .sb-summary-empty p{margin:0;color:#cbd5e1;line-height:1.6}
        .sbp-btn-outline{display:inline-flex;align-items:center;justify-content:center;height:40px;padding:0 16px;border-radius:12px;background:#f8fafc;color:#334155;border:1px solid #e2e8f0;text-decoration:none;transition:all 0.2s;cursor:pointer;font-weight:600;}
        .sbp-btn-outline:hover{background:#f1f5f9;color:#0f172a;border-color:#cbd5e1;}
        .sb-product-page{max-width:1400px;margin:0 auto;padding:24px 24px 80px}
        .sb-product-hero{display:grid;gap:32px}
        .sb-back-link{display:inline-flex;width:max-content;text-decoration:none;color:#64748b;font-size:15px;font-weight:600;transition:color 0.2s;}
        .sb-back-link:hover{color:#0f172a;}
        .sb-product-grid{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(0,0.8fr);gap:48px;align-items:start;background:#ffffff;border:1px solid #e2e8f0;border-radius:40px;padding:48px;box-shadow:0 10px 40px rgba(0,0,0,0.02);}
        .sb-product-media img{width:100%;border-radius:24px;aspect-ratio:4/3;object-fit:cover;box-shadow:0 20px 40px rgba(0,0,0,0.08);}
        .sb-product-copy{display:grid;gap:20px}
        .sb-product-copy h1{margin:0;font-size:52px;line-height:1.05;font-weight:800;color:#0f172a;}
        .sb-product-price{margin:0;font-size:40px;font-weight:800;color:#0f172a;}
        .sb-product-desc{margin:0;color:#475569;line-height:1.7;font-size:18px;}
        .sb-product-actions{display:flex;gap:16px;flex-wrap:wrap;margin-top:12px;}
        .sb-btn{display:inline-flex;align-items:center;justify-content:center;height:52px;padding:0 28px;border-radius:16px;font-size:16px;font-weight:600;text-decoration:none;transition:all 0.2s;cursor:pointer;border:none;}
        .sb-btn-primary{background:#0f172a;color:#ffffff;box-shadow:0 4px 20px rgba(15,23,42,.15);}
        .sb-btn-primary:hover{background:#1e293b;transform:translateY(-2px);box-shadow:0 8px 24px rgba(15,23,42,.25);}
        .sb-btn-ghost{background:#ffffff;color:#334155;border:1px solid #e2e8f0;}
        .sb-btn-ghost:hover{background:#f8fafc;border-color:#cbd5e1;}
        @media (max-width:1100px){.sb-checkout-shell{grid-template-columns:1fr}.sb-checkout-sidebar{position:static}}
        @media (max-width:860px){.sb-modal-card,.sb-product-grid,.sb-store-tools-row,.sb-checkout-grid,.sb-form-grid,.sb-checkout-confirm,.sb-address-shell{grid-template-columns:1fr}.sb-product-copy h1,.sb-checkout-head h1{font-size:32px}.sb-product-grid{padding:24px;border-radius:32px;gap:32px;}.sb-modal-card{padding:24px;gap:24px;border-radius:24px;}.sb-checkout-page{padding:20px 16px 48px}.sb-checkout-panel,.sb-summary-card{padding:18px}}
    </style>
    <script defer src="<?php echo s(app_path('assets/vendor/alpine/alpine.min.js?v=1')); ?>"></script>
</head>
<body x-data="storeFront()" x-init="init()">
    <div x-show="paymentState" x-cloak style="position:sticky;top:0;z-index:95;padding:14px 24px;backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);"
         :style="paymentState==='success' ? 'background:rgba(220,252,231,0.85);color:#166534;border-bottom:1px solid rgba(74,222,128,0.3)' : 'background:rgba(254,243,199,0.85);color:#92400e;border-bottom:1px solid rgba(252,211,77,0.3)'">
      <div style="max-width:1400px;margin:0 auto;display:flex;justify-content:space-between;gap:10px;align-items:center">
        <strong x-text="paymentState==='success' ? 'Pago confirmado' : 'Pago cancelado'" style="font-size:16px;"></strong>
        <div style="display:flex;gap:10px;align-items:center">
          <span x-show="paymentOrderId" x-text="'Cobro #' + paymentOrderId" style="opacity:0.8;"></span>
          <span x-show="storeOrderCode" x-text="'Pedido ' + storeOrderCode" style="opacity:0.8;"></span>
          <button class="sb-close" style="background:rgba(255,255,255,0.5);border:1px solid rgba(0,0,0,0.1);color:inherit;" @click="dismissPaymentBanner()">Cerrar</button>
        </div>
      </div>
    </div>

    <?php if ($isCheckoutPage): ?>
        <?php echo $checkoutPageHtml; ?>
    <?php elseif ($currentProduct): ?>
        <?php echo $productDetailHtml; ?>
    <?php else: ?>
        <?php echo $filterBarHtml; ?>
        <div id="sb-store-root"><?php echo $html; ?></div>
    <?php endif; ?>

    <section x-show="paymentState==='success'" x-cloak style="max-width:1400px;margin:24px auto 0;padding:0 24px">
      <article style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:24px;padding:32px;box-shadow:0 4px 20px rgba(0,0,0,0.02);">
        <p class="sb-kicker" style="color:#16a34a;margin-bottom:8px;font-size:12px;font-weight:700;letter-spacing:0.1em;">PEDIDO CONFIRMADO</p>
        <h2 style="margin:0 0 12px;font-size:32px;color:#166534">Gracias por tu compra</h2>
        <p style="margin:0;color:#475569;font-size:16px;">Hemos recibido tu pedido correctamente. El CRM seguirá su trazabilidad desde el cobro core.</p>
        <p style="margin:12px 0 0;color:#475569;font-size:16px;">Tu compra queda asociada a tu ficha de cliente en el CRM y podrás seguirla con el mismo acceso del portal de cliente.</p>
        <div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:24px">
          <span style="display:inline-flex;height:48px;align-items:center;padding:0 20px;border-radius:14px;background:#dcfce7;color:#166534;border:1px solid #86efac;font-weight:600;" x-show="storeOrderCode" x-text="'Pedido ' + storeOrderCode"></span>
          <a class="sb-btn sb-btn-ghost" href="<?php echo s(app_public_url('tienda/pedidos')); ?>" style="background:#ffffff;border:1px solid #cbd5e1;color:#334155;">Ver mis pedidos</a>
          <button class="sb-btn sb-btn-primary" style="background:#16a34a;color:#ffffff;box-shadow:none;" @click="dismissPaymentBanner()">Seguir comprando</button>
        </div>
      </article>
    </section>

    <section x-show="paymentState==='cancel'" x-cloak style="max-width:1400px;margin:24px auto 0;padding:0 24px">
      <article style="background:#fffbeb;border:1px solid #fde68a;border-radius:24px;padding:32px;box-shadow:0 4px 20px rgba(0,0,0,0.02);">
        <p class="sb-kicker" style="color:#d97706;margin-bottom:8px;font-size:12px;font-weight:700;letter-spacing:0.1em;">PAGO CANCELADO</p>
        <h2 style="margin:0 0 12px;font-size:32px;color:#92400e">Tu pedido quedó pendiente</h2>
        <p style="margin:0;color:#475569;font-size:16px;">No se realizó ningún cargo. Puedes revisar tu carrito y volver a intentarlo.</p>
        <div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:24px">
          <button class="sb-btn sb-btn-ghost" style="background:#ffffff;border:1px solid #cbd5e1;color:#334155;" @click="openCart()">Reabrir carrito</button>
          <button class="sb-btn sb-btn-primary" style="background:#d97706;color:#ffffff;box-shadow:none;" @click="dismissPaymentBanner()">Volver a tienda</button>
        </div>
      </article>
    </section>

    <button class="sb-floating-cart" x-show="!checkoutPage" x-cloak @click="openCart()">Carrito (<span x-text="cartCount"></span>)</button>

    <template x-if="productModal">
      <div class="sb-modal" x-cloak @click.self="productModal=null">
        <article class="sb-modal-card">
          <img :src="productModal.image" :alt="productModal.name">
          <div>
            <p class="sb-kicker" x-text="productModal.sku"></p>
            <h3 style="margin:0 0 8px;font-size:30px" x-text="productModal.name"></h3>
            <p style="color:#475569;line-height:1.7" x-text="productModal.long_desc || productModal.desc"></p>
            <p style="font-size:24px;font-weight:700" x-text="formatPrice(productModal.price) + ' €'"></p>
            <div style="display:flex;gap:10px;margin-top:10px;flex-wrap:wrap">
              <button class="sb-btn sb-btn-primary" @click="addToCart(productModal.id)">Añadir</button>
              <a class="sb-btn sb-btn-ghost" :href="productHref(productModal.slug)">Abrir ficha</a>
              <button class="sb-btn sb-btn-ghost" @click="productModal=null">Cerrar</button>
            </div>
          </div>
        </article>
      </div>
    </template>

    <div x-show="cartOpen" x-cloak>
      <div class="sb-drawer-backdrop" @click="cartOpen=false"></div>
      <aside class="sb-drawer">
        <header class="sb-drawer-head">
          <strong>Carrito</strong>
          <button class="sb-close" @click="cartOpen=false">Cerrar</button>
        </header>
        <section class="sb-drawer-body">
          <template x-if="!cart.length">
            <p style="color:#64748b">Tu carrito está vacío.</p>
          </template>
          <template x-for="line in cart" :key="line.id">
            <article style="border:1px solid #e2e8f0;border-radius:10px;padding:10px;display:grid;gap:8px">
              <div class="sb-line"><strong x-text="line.name"></strong><span x-text="formatPrice(line.price) + ' €'"></span></div>
              <div class="sb-line"><span style="color:#64748b">Cant.</span>
                <div style="display:flex;gap:6px">
                  <button class="sb-close" @click="decQty(line.id)">-</button>
                  <span x-text="line.qty" style="min-width:24px;text-align:center;line-height:34px"></span>
                  <button class="sb-close" @click="incQty(line.id)">+</button>
                </div>
              </div>
            </article>
          </template>
        </section>
        <footer class="sb-checkout">
          <div class="sb-line"><strong>Total</strong><strong x-text="formatPrice(cartTotal) + ' €'"></strong></div>
          <p style="margin:0;color:#64748b;font-size:14px;line-height:1.6">Lleva este carrito al checkout completo para iniciar sesión, crear acceso al portal y pagar con el motor central del CRM.</p>
          <button class="sb-btn sb-btn-primary" :disabled="!cart.length" @click="goToCheckout()">Ir al checkout</button>
        </footer>
      </aside>
    </div>

    <script>
      function storeFront(){
        return {
          storeUrl: <?php echo json_encode($storeUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
          checkoutUrl: <?php echo json_encode($checkoutUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
          checkoutPage: <?php echo json_encode($initialState['checkoutPage'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?> || false,
          products: <?php echo json_encode($frontendProducts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
          categories: <?php echo json_encode($frontendCategories, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
          activeCategory: <?php echo json_encode($activeCategorySlug, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?> || '',
          searchQuery: <?php echo json_encode($requestedQuery, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?> || '',
          sortMode: <?php echo json_encode($requestedSort, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?> || 'relevance',
          portalClient: <?php echo json_encode($initialState['portalClient'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?> || null,
          shippingSettings: <?php echo json_encode([
            'enabled' => (int) ($settings['shipping_enabled'] ?? 1),
            'flat_rate_cents' => (int) ($settings['shipping_flat_rate_cents'] ?? 495),
            'free_over_cents' => (int) ($settings['shipping_free_over_cents'] ?? 10000),
            'pickup_enabled' => (int) ($settings['shipping_pickup_enabled'] ?? 1),
            'pickup_label' => (string) ($settings['shipping_pickup_label'] ?? 'Recogida en tienda'),
            'allowed_countries' => array_values((array) ($settings['shipping_allowed_countries'] ?? ['España'])),
          ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
          cart: [],
          cartOpen: false,
          productModal: null,
          checkout: { name:'', email:'', phone:'', nif:'', notes:'' },
          shipping: { full_name:'', line1:'', line2:'', zip_code:'', city:'', province:'', country:'España' },
          billing: { full_name:'', line1:'', line2:'', zip_code:'', city:'', province:'', country:'España' },
          billingSameAsShipping: true,
          shippingMethodCode: '',
          login: { email:'', password:'' },
          authMode: <?php echo $portalIdentity ? "'portal'" : "'login'"; ?>,
          authLoading: false,
          identityHint: '',
          checkoutError: '',
          processingCheckout: false,
          paymentState: <?php echo json_encode($initialState['paymentState'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?> || '',
          paymentOrderId: <?php echo json_encode($initialState['paymentOrderId'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?> || '',
          storeOrderCode: <?php echo json_encode($initialState['storeOrderCode'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?> || '',
          init(){
            this.bindStaticActions();
            this.restoreCart();
            if (this.portalClient) {
              this.applyPortalIdentity(this.portalClient);
            }
            this.ensureShippingMethodSelected();
            if (this.paymentState === 'success') {
              this.clearCart();
              this.cartOpen = false;
            }
            if (!this.checkoutPage) {
              this.applyFilters();
            }
            window.addEventListener('popstate', () => {
              const url = new URL(window.location.href);
              this.activeCategory = url.searchParams.get('cat') || '';
              this.searchQuery = url.searchParams.get('q') || '';
              this.sortMode = url.searchParams.get('sort') || 'relevance';
              this.checkoutPage = url.searchParams.get('checkout') === '1';
              if (!this.checkoutPage) {
                this.applyFilters();
              }
            });
          },
          bindStaticActions(){
            document.body.addEventListener('click', (ev) => {
              const cat = ev.target.closest('.sb-cat');
              if (cat && cat.getAttribute('href')) {
                ev.preventDefault();
                const href = cat.getAttribute('href');
                const url = new URL(href, window.location.origin);
                this.activeCategory = url.searchParams.get('cat') || '';
                url.searchParams.set('sort', this.sortMode || 'relevance');
                if (this.searchQuery.trim()) url.searchParams.set('q', this.searchQuery.trim());
                history.pushState({}, '', url.pathname + url.search);
                this.applyFilters();
                return;
              }
              const btnView = ev.target.closest('[data-sb-view]');
              if (btnView) { ev.preventDefault(); this.openProduct(Number(btnView.getAttribute('data-sb-view') || 0)); return; }
              const btnBuy = ev.target.closest('[data-sb-buy]');
              if (btnBuy) { ev.preventDefault(); this.addToCart(Number(btnBuy.getAttribute('data-sb-buy') || 0)); return; }
            });
          },
          syncFilterUrl(){
            const url = new URL(window.location.href);
            if (this.activeCategory) url.searchParams.set('cat', this.activeCategory); else url.searchParams.delete('cat');
            if (this.searchQuery.trim()) url.searchParams.set('q', this.searchQuery.trim()); else url.searchParams.delete('q');
            if (this.sortMode && this.sortMode !== 'relevance') url.searchParams.set('sort', this.sortMode); else url.searchParams.delete('sort');
            url.searchParams.delete('product');
            history.replaceState({}, '', url.pathname + (url.search ? url.search : ''));
          },
          hasActiveFilters(){
            return !!(this.activeCategory || this.searchQuery.trim() || (this.sortMode && this.sortMode !== 'relevance'));
          },
          visibleCountLabel(){
            const total = this.products.length;
            const visible = this.products.filter((p)=>this.matchesProduct(p)).length;
            return `${visible} de ${total} productos`;
          },
          matchesProduct(p){
            if (!p) return false;
            const active = this.activeCategory;
            const query = this.searchQuery.trim().toLowerCase();
            const categoryOk = !active || (Array.isArray(p.categories) && p.categories.includes(active));
            if (!categoryOk) return false;
            if (!query) return true;
            const haystack = [
              p.name || '',
              p.sku || '',
              p.desc || '',
              p.long_desc || '',
              Array.isArray(p.categories) ? p.categories.join(' ') : ''
            ].join(' ').toLowerCase();
            return haystack.includes(query);
          },
          sortProducts(list){
            const copy = Array.isArray(list) ? [...list] : [];
            if (this.sortMode === 'price_asc') return copy.sort((a,b)=>Number(a.price||0)-Number(b.price||0));
            if (this.sortMode === 'price_desc') return copy.sort((a,b)=>Number(b.price||0)-Number(a.price||0));
            if (this.sortMode === 'name_asc') return copy.sort((a,b)=>String(a.name||'').localeCompare(String(b.name||''), 'es'));
            return copy;
          },
          applyFilters(){
            const orderedIds = this.sortProducts(this.products.filter((p)=>this.matchesProduct(p))).map((p)=>Number(p.id));
            const cards = Array.from(document.querySelectorAll('[data-sb-product-id]'));
            cards.forEach((card) => {
              const id = Number(card.getAttribute('data-sb-product-id') || 0);
              card.style.display = orderedIds.includes(id) ? '' : 'none';
            });
            const containers = Array.from(document.querySelectorAll('[data-sb-slot="home-products"], .sb-grid'));
            containers.forEach((container) => {
              const ownCards = Array.from(container.querySelectorAll('[data-sb-product-id]'));
              if (!ownCards.length) return;
              const byId = new Map(ownCards.map((card)=>[Number(card.getAttribute('data-sb-product-id') || 0), card]));
              orderedIds.forEach((id) => {
                const card = byId.get(id);
                if (card) container.appendChild(card);
              });
            });
            this.syncFilterUrl();
          },
          handleSearchInput(){
            this.applyFilters();
          },
          handleSortChange(){
            this.applyFilters();
          },
          clearFilters(){
            this.activeCategory = '';
            this.searchQuery = '';
            this.sortMode = 'relevance';
            this.applyFilters();
          },
          openProduct(id){
            const p = this.products.find((x)=>Number(x.id)===Number(id));
            if (!p) return;
            this.productModal = p;
          },
          productHref(slug){
            const url = new URL(this.storeUrl, window.location.origin);
            url.searchParams.set('product', slug || '');
            return url.pathname + url.search;
          },
          addToCart(id){
            const p = this.products.find((x)=>Number(x.id)===Number(id));
            if (!p) return;
            const line = this.cart.find((x)=>Number(x.id)===Number(id));
            if (line) line.qty += 1;
            else this.cart.push({ id:p.id, name:p.name, price:Number(p.price||0), qty:1 });
            this.cartOpen = true;
            this.productModal = null;
            this.persistCart();
          },
          incQty(id){ const l=this.cart.find((x)=>Number(x.id)===Number(id)); if(l) l.qty+=1; this.persistCart(); },
          decQty(id){ const l=this.cart.find((x)=>Number(x.id)===Number(id)); if(!l) return; l.qty-=1; if(l.qty<=0) this.cart=this.cart.filter((x)=>Number(x.id)!==Number(id)); this.persistCart(); },
          openCart(){ this.cartOpen=true; },
          goToCheckout(){
            if (!this.cart.length) return alert('Tu carrito está vacío.');
            window.location.href = this.checkoutUrl;
          },
          formatPrice(v){ return Number(v||0).toFixed(2).replace('.',','); },
          formatCents(v){ return this.formatPrice(Number(v || 0) / 100); },
          get cartCount(){ return this.cart.reduce((a,b)=>a+Number(b.qty||0),0); },
          get cartTotal(){ return this.cart.reduce((a,b)=>a+(Number(b.price||0)*Number(b.qty||0)),0); },
          get availableShippingMethods(){
            const methods = [];
            const allowed = Array.isArray(this.shippingSettings.allowed_countries)
              ? this.shippingSettings.allowed_countries.map((value) => String(value || '').trim().toLowerCase()).filter(Boolean)
              : ['españa'];
            const shippingCountry = String(this.shipping.country || 'España').trim().toLowerCase();
            if (Number(this.shippingSettings.enabled || 0) === 1 && allowed.includes(shippingCountry)) {
              let amountCents = Math.max(0, Number(this.shippingSettings.flat_rate_cents || 0));
              const freeOver = Math.max(0, Number(this.shippingSettings.free_over_cents || 0));
              if (freeOver > 0 && Math.round(this.cartTotal * 100) >= freeOver) {
                amountCents = 0;
              }
              methods.push({
                code: 'standard',
                label: amountCents > 0 ? 'Envío estándar' : 'Envío estándar gratuito',
                amount_cents: amountCents
              });
            }
            if (Number(this.shippingSettings.pickup_enabled || 0) === 1) {
              methods.push({
                code: 'pickup',
                label: String(this.shippingSettings.pickup_label || 'Recogida en tienda'),
                amount_cents: 0
              });
            }
            return methods;
          },
          get selectedShippingMethod(){
            return this.availableShippingMethods.find((method) => method.code === this.shippingMethodCode) || null;
          },
          get checkoutGrandTotal(){
            return this.cartTotal + ((this.selectedShippingMethod ? Number(this.selectedShippingMethod.amount_cents || 0) : 0) / 100);
          },
          ensureShippingMethodSelected(){
            if (this.availableShippingMethods.some((method) => method.code === this.shippingMethodCode)) {
              return;
            }
            this.shippingMethodCode = this.availableShippingMethods[0] ? this.availableShippingMethods[0].code : '';
          },
          persistCart(){
            try{ localStorage.setItem('sb_store_cart_v1', JSON.stringify(this.cart)); }catch(_e){}
            this.ensureShippingMethodSelected();
          },
          restoreCart(){
            try{
              const raw = localStorage.getItem('sb_store_cart_v1');
              const arr = JSON.parse(raw || '[]');
              if (Array.isArray(arr)) {
                this.cart = arr
                  .filter((x)=>x && Number(x.id)>0 && Number(x.qty)>0)
                  .map((x)=>({
                    id:Number(x.id),
                    name:String(x.name||''),
                    price:Number(x.price||0),
                    qty:Number(x.qty||1)
                  }));
              }
            } catch(_e){}
          },
          clearCart(){
            this.cart = [];
            this.persistCart();
          },
          dismissPaymentBanner(){
            this.paymentState = '';
            const url = new URL(window.location.href);
            url.searchParams.delete('payment');
            url.searchParams.delete('order_id');
            url.searchParams.delete('store_order_id');
            history.replaceState({}, '', url.pathname + (url.search ? url.search : ''));
          },
          applyPortalIdentity(client){
            if (!client) return;
            this.portalClient = client;
            this.checkout.name = String(client.name || this.checkout.name || '');
            this.checkout.email = String(client.email || this.checkout.email || '');
            this.checkout.phone = String(client.phone || this.checkout.phone || '');
            this.shipping.full_name = String(client.name || this.shipping.full_name || '');
            this.billing.full_name = String(client.name || this.billing.full_name || '');
            this.login.email = String(client.email || '');
            this.identityHint = 'Sesión del portal activa. Este pedido se asociará a tu ficha de cliente.';
            this.authMode = 'portal';
            this.checkoutError = '';
          },
          async submitPortalLogin(){
            if (this.authLoading) return;
            if (!this.login.email.trim() || !this.login.password.trim()) {
              this.checkoutError = 'Introduce tu email y contraseña del portal.';
              return;
            }
            this.authLoading = true;
            this.checkoutError = '';
            try{
              const rsp = await fetch(window.location.pathname + window.location.search, {
                method:'POST',
                headers:{ 'Content-Type':'application/json' },
                body: JSON.stringify({
                  intent:'portal_login',
                  email:this.login.email.trim(),
                  password:this.login.password
                })
              });
              const data = await rsp.json().catch(()=>({ ok:false, error:'Respuesta inválida' }));
              if (!rsp.ok || !data.ok) throw new Error(data.error || 'No se pudo iniciar sesión');
              this.applyPortalIdentity(data.client || null);
              this.login.password = '';
            } catch(e){
              this.checkoutError = (e && e.message) ? e.message : 'No se pudo iniciar sesión';
            } finally {
              this.authLoading = false;
            }
          },
          async logoutPortalClient(){
            try{
              await fetch(window.location.pathname + window.location.search, {
                method:'POST',
                headers:{ 'Content-Type':'application/json' },
                body: JSON.stringify({ intent:'portal_logout' })
              });
            } catch(_e){}
            this.portalClient = null;
            this.authMode = 'login';
            this.identityHint = '';
          },
          async checkCustomerEmail(){
            const email = this.checkout.email.trim();
            if (!email || this.portalClient) return;
            try{
              const rsp = await fetch(window.location.pathname + window.location.search, {
                method:'POST',
                headers:{ 'Content-Type':'application/json' },
                body: JSON.stringify({ intent:'customer_status', email })
              });
              const data = await rsp.json().catch(()=>({ ok:false }));
              if (!rsp.ok || !data.ok) return;
              if (data.exists && data.portal_ready) {
                this.identityHint = 'Este correo ya existe en el CRM como cliente. Inicia sesión para reutilizar tu acceso y tus datos.';
              } else if (data.exists && data.client_type === 'empresa') {
                this.identityHint = 'Este correo ya está asociado a una empresa del CRM. Usa otro email o revisa la ficha existente.';
              } else if (data.exists) {
                this.identityHint = 'Ya existe un registro CRM con este correo. Puedes continuar y lo enlazaremos al pedido.';
              } else {
                this.identityHint = 'Crearemos tu acceso al portal durante la compra.';
              }
            } catch(_e){}
          },
          async submitCheckoutPage(){
            if (this.processingCheckout) return;
            if (!this.cart.length) return alert('El carrito está vacío.');
            if (!this.checkout.name.trim() || !this.checkout.email.trim()) {
              this.checkoutError = 'Completa nombre y email antes de continuar.';
              return;
            }
            if (!this.shipping.line1.trim() || !this.shipping.zip_code.trim() || !this.shipping.city.trim() || !this.shipping.province.trim() || !this.shipping.country.trim()) {
              this.checkoutError = 'Completa la dirección de envío antes de continuar.';
              return;
            }
            this.ensureShippingMethodSelected();
            if (!this.shippingMethodCode) {
              this.checkoutError = 'No hay un método de envío disponible para la dirección actual.';
              return;
            }
            this.processingCheckout = true;
            this.checkoutError = '';
            try{
              const checkoutUrl = new URL(window.location.href);
              const rsp = await fetch(checkoutUrl.pathname + checkoutUrl.search, {
                method:'POST',
                headers:{ 'Content-Type':'application/json' },
                body: JSON.stringify({
                  intent:'checkout',
                  customer_name:this.checkout.name.trim(),
                  customer_email:this.checkout.email.trim(),
                  customer_phone:this.checkout.phone.trim(),
                  customer_nif:this.checkout.nif.trim(),
                  customer_notes:this.checkout.notes.trim(),
                  shipping_method_code:this.shippingMethodCode,
                  shipping_address:{
                    full_name:(this.shipping.full_name || this.checkout.name).trim(),
                    line1:this.shipping.line1.trim(),
                    line2:this.shipping.line2.trim(),
                    zip_code:this.shipping.zip_code.trim(),
                    city:this.shipping.city.trim(),
                    province:this.shipping.province.trim(),
                    country:this.shipping.country.trim()
                  },
                  billing_same_as_shipping:this.billingSameAsShipping,
                  billing_address:this.billingSameAsShipping ? null : {
                    full_name:(this.billing.full_name || this.checkout.name).trim(),
                    line1:this.billing.line1.trim(),
                    line2:this.billing.line2.trim(),
                    zip_code:this.billing.zip_code.trim(),
                    city:this.billing.city.trim(),
                    province:this.billing.province.trim(),
                    country:this.billing.country.trim()
                  },
                  cart:this.cart.map((x)=>({ id:x.id, qty:x.qty }))
                })
              });
              const data = await rsp.json().catch(()=>({ ok:false, error:'Respuesta inválida' }));
              if (!rsp.ok || !data.ok) throw new Error(data.error || 'No se pudo iniciar checkout');
              if (!data.checkout_url) throw new Error('Checkout no disponible');
              window.location.href = data.checkout_url;
            } catch(e){
              this.checkoutError = (e && e.message) ? e.message : 'No se pudo iniciar checkout';
            } finally {
              this.processingCheckout = false;
            }
          }
        }
      }
    </script>
</body>
</html>
