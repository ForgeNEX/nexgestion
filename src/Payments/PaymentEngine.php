<?php

namespace App\Payments;

use PDO;
use Throwable;

class PaymentEngine
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * @return array<string,mixed>
     */
    public function getConfig(): array
    {
        try {
            $stmt = $this->pdo->prepare("SELECT `value` FROM settings WHERE `key` = :key LIMIT 1");
            $stmt->execute([':key' => 'payments_config_v1']);
            $raw = $stmt->fetchColumn();
            if (is_string($raw) && trim($raw) !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    return $this->normalizeAndDecryptConfig($decoded);
                }
            }
        } catch (Throwable $e) {
        }
        return $this->defaultConfig();
    }

    /**
     * @return array<string,mixed>
     */
    private function defaultConfig(): array
    {
        return [
            'enabled' => false,
            'default_provider' => 'stripe',
            'providers' => [
                'stripe' => [
                    'enabled' => false,
                    'publishable_key' => '',
                    'secret_key' => '',
                    'webhook_secret' => '',
                ],
                'redsys' => [
                    'enabled' => false,
                    'test_mode' => '1',
                    'merchant_code' => '',
                    'terminal' => '1',
                    'currency_num' => '978',
                    'secret_key' => '',
                    'merchant_name' => '',
                    'allow_card' => '1',
                    'allow_bizum' => '0',
                    'default_method' => 'card',
                ],
                'paypal' => [
                    'enabled' => false,
                    'test_mode' => '1',
                    'client_id' => '',
                    'client_secret' => '',
                    'webhook_id' => '',
                ],
            ],
        ];
    }

    /**
     * @param array<string,mixed> $config
     */
    public function saveConfig(array $config): bool
    {
        $config = $this->normalizeAndEncryptConfig($config);
        $json = json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return false;
        }
        try {
            if ((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                $stmt = $this->pdo->prepare("INSERT INTO settings (`key`,`value`) VALUES (:key,:value) ON CONFLICT(`key`) DO UPDATE SET `value`=excluded.`value`");
            } else {
                $stmt = $this->pdo->prepare("INSERT INTO settings (`key`,`value`) VALUES (:key,:value) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)");
            }
            return $stmt->execute([':key' => 'payments_config_v1', ':value' => $json]);
        } catch (Throwable $e) {
            return false;
        }
    }

    public function isEnabled(): bool
    {
        $cfg = $this->getConfig();
        return ((bool) ($cfg['enabled'] ?? false)) === true;
    }

    public function getDefaultProviderCode(): string
    {
        $cfg = $this->getConfig();
        $code = strtolower(trim((string) ($cfg['default_provider'] ?? 'stripe')));
        return $code !== '' ? $code : 'stripe';
    }

    public function getProviderRegistry(): PaymentProviderRegistry
    {
        $cfg = $this->getConfig();
        $registry = new PaymentProviderRegistry();

        $stripeConfig = is_array($cfg['providers']['stripe'] ?? null) ? $cfg['providers']['stripe'] : [];
        $registry->register(new StripeProvider($stripeConfig));
        $redsysConfig = is_array($cfg['providers']['redsys'] ?? null) ? $cfg['providers']['redsys'] : [];
        $registry->register(new RedsysProvider($redsysConfig));
        $paypalConfig = is_array($cfg['providers']['paypal'] ?? null) ? $cfg['providers']['paypal'] : [];
        $registry->register(new PayPalProvider($paypalConfig));

        return $registry;
    }

    /**
     * @param array<string,mixed> $payload
     * @return array{ok:bool,order_id?:int,error?:string}
     */
    public function createOrder(array $payload, ?int $createdByUserId = null): array
    {
        $sourceModule = trim((string) ($payload['source_module'] ?? 'crm_core'));
        $sourceRef = trim((string) ($payload['source_ref'] ?? ''));
        $title = trim((string) ($payload['title'] ?? 'Cobro'));
        $currency = strtoupper(trim((string) ($payload['currency'] ?? 'EUR')));
        $amount = (int) ($payload['amount_total_cents'] ?? 0);
        $provider = strtolower(trim((string) ($payload['provider_code'] ?? $this->getDefaultProviderCode())));
        $paymentMethod = $this->normalizePaymentMethod($provider, (string) ($payload['payment_method'] ?? ''));
        $email = trim((string) ($payload['customer_email'] ?? ''));
        $name = trim((string) ($payload['customer_name'] ?? ''));
        $returnUrlOk = trim((string) ($payload['return_url_ok'] ?? ''));
        $returnUrlKo = trim((string) ($payload['return_url_ko'] ?? ''));
        $metadata = is_array($payload['metadata'] ?? null) ? $payload['metadata'] : [];

        if ($sourceRef === '' || $amount <= 0 || $title === '') {
            return ['ok' => false, 'error' => 'Datos incompletos para crear orden de pago.'];
        }

        $metadataJson = json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($metadataJson === false) {
            $metadataJson = '{}';
        }

        try {
            $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'sqlite') {
                $stmt = $this->pdo->prepare("
                    INSERT INTO payment_orders (
                        source_module, source_ref, title, currency, amount_total_cents, status, provider_code, payment_method, customer_email, customer_name, return_url_ok, return_url_ko, metadata_json, created_by_user_id
                    ) VALUES (
                        :source_module, :source_ref, :title, :currency, :amount_total_cents, 'pending', :provider_code, :payment_method, :customer_email, :customer_name, :return_url_ok, :return_url_ko, :metadata_json, :created_by_user_id
                    )
                    ON CONFLICT(source_module, source_ref) DO UPDATE SET
                        title = excluded.title,
                        currency = excluded.currency,
                        amount_total_cents = excluded.amount_total_cents,
                        provider_code = excluded.provider_code,
                        payment_method = excluded.payment_method,
                        customer_email = excluded.customer_email,
                        customer_name = excluded.customer_name,
                        return_url_ok = excluded.return_url_ok,
                        return_url_ko = excluded.return_url_ko,
                        metadata_json = excluded.metadata_json,
                        updated_at = CURRENT_TIMESTAMP
                ");
            } else {
                $stmt = $this->pdo->prepare("
                    INSERT INTO payment_orders (
                        source_module, source_ref, title, currency, amount_total_cents, status, provider_code, payment_method, customer_email, customer_name, return_url_ok, return_url_ko, metadata_json, created_by_user_id
                    ) VALUES (
                        :source_module, :source_ref, :title, :currency, :amount_total_cents, 'pending', :provider_code, :payment_method, :customer_email, :customer_name, :return_url_ok, :return_url_ko, :metadata_json, :created_by_user_id
                    )
                    ON DUPLICATE KEY UPDATE
                        title = VALUES(title),
                        currency = VALUES(currency),
                        amount_total_cents = VALUES(amount_total_cents),
                        provider_code = VALUES(provider_code),
                        payment_method = VALUES(payment_method),
                        customer_email = VALUES(customer_email),
                        customer_name = VALUES(customer_name),
                        return_url_ok = VALUES(return_url_ok),
                        return_url_ko = VALUES(return_url_ko),
                        metadata_json = VALUES(metadata_json),
                        updated_at = CURRENT_TIMESTAMP
                ");
            }
            $stmt->execute([
                ':source_module' => $sourceModule,
                ':source_ref' => $sourceRef,
                ':title' => $title,
                ':currency' => $currency,
                ':amount_total_cents' => $amount,
                ':provider_code' => $provider,
                ':payment_method' => $paymentMethod !== '' ? $paymentMethod : null,
                ':customer_email' => $email !== '' ? $email : null,
                ':customer_name' => $name !== '' ? $name : null,
                ':return_url_ok' => $returnUrlOk !== '' ? $returnUrlOk : null,
                ':return_url_ko' => $returnUrlKo !== '' ? $returnUrlKo : null,
                ':metadata_json' => $metadataJson,
                ':created_by_user_id' => $createdByUserId,
            ]);

            $id = (int) $this->pdo->lastInsertId();
            if ($id <= 0) {
                $lookup = $this->pdo->prepare("SELECT id FROM payment_orders WHERE source_module = :m AND source_ref = :r LIMIT 1");
                $lookup->execute([':m' => $sourceModule, ':r' => $sourceRef]);
                $id = (int) ($lookup->fetchColumn() ?: 0);
            }
            if ($id <= 0) {
                return ['ok' => false, 'error' => 'No se pudo crear la orden de pago.'];
            }
            return ['ok' => true, 'order_id' => $id];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => 'No se pudo crear la orden de pago.'];
        }
    }

    /**
     * @return array{ok:bool,checkout_url?:string,error?:string}
     */
    public function createCheckoutForOrder(int $orderId, array $options = []): array
    {
        if ($orderId <= 0) {
            return ['ok' => false, 'error' => 'Orden inválida.'];
        }
        if (!$this->isEnabled()) {
            return ['ok' => false, 'error' => 'El motor de pagos está desactivado.'];
        }
        $stmt = $this->pdo->prepare("SELECT * FROM payment_orders WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $orderId]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            return ['ok' => false, 'error' => 'Orden no encontrada.'];
        }

        $providerCode = strtolower(trim((string) ($order['provider_code'] ?? $this->getDefaultProviderCode())));
        $paymentMethod = $this->normalizePaymentMethod(
            $providerCode,
            (string) ($options['payment_method'] ?? ($order['payment_method'] ?? ''))
        );
        $cfg = $this->getConfig();
        $providerCfg = is_array($cfg['providers'][$providerCode] ?? null) ? $cfg['providers'][$providerCode] : [];
        if (!((bool) ($providerCfg['enabled'] ?? false))) {
            return ['ok' => false, 'error' => 'El proveedor de pago está desactivado.'];
        }
        $provider = $this->getProviderRegistry()->get($providerCode);
        if (!$provider) {
            return ['ok' => false, 'error' => 'Proveedor de pago no disponible.'];
        }

        $baseUrl = $this->buildBaseUrl();
        if (!isset($options['success_url']) || trim((string) $options['success_url']) === '') {
            $options['success_url'] = trim((string) ($order['return_url_ok'] ?? '')) !== ''
                ? (string) $order['return_url_ok']
                : $baseUrl . '/admin.php?view=dashboard&payment=success&order_id=' . $orderId;
        }
        if (!isset($options['cancel_url']) || trim((string) $options['cancel_url']) === '') {
            $options['cancel_url'] = trim((string) ($order['return_url_ko'] ?? '')) !== ''
                ? (string) $order['return_url_ko']
                : $baseUrl . '/admin.php?view=dashboard&payment=cancel&order_id=' . $orderId;
        }
        if (!isset($options['notify_url']) || trim((string) $options['notify_url']) === '') {
            $options['notify_url'] = $baseUrl . '/payments_webhook.php?provider=' . rawurlencode($providerCode);
        }
        $options['payment_method'] = $paymentMethod;

        if ($paymentMethod !== trim((string) ($order['payment_method'] ?? ''))) {
            $updateMethod = $this->pdo->prepare("UPDATE payment_orders SET payment_method = :payment_method, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
            $updateMethod->execute([
                ':payment_method' => $paymentMethod !== '' ? $paymentMethod : null,
                ':id' => $orderId,
            ]);
            $order['payment_method'] = $paymentMethod;
        }

        $idempotencyKey = sha1($providerCode . ':' . $orderId . ':' . microtime(true));
        $attemptSequence = $this->nextAttemptSequence($orderId);
        $options['attempt_sequence'] = $attemptSequence;
        $create = $provider->createCheckoutSession($order, $options);
        if (!$create['ok']) {
        $this->insertAttempt($orderId, $providerCode, 'failed', '', '', $idempotencyKey, (string) ($create['error'] ?? ''), [
                'provider_operation_type' => (string) ($create['provider_operation_type'] ?? 'checkout'),
                'provider_method' => $paymentMethod,
            ]);
            return ['ok' => false, 'error' => (string) ($create['error'] ?? 'No se pudo generar checkout.')];
        }

        $externalRef = (string) ($create['external_reference'] ?? '');
        $checkoutUrl = (string) ($create['checkout_url'] ?? '');
        $attemptId = $this->insertAttempt(
            $orderId,
            $providerCode,
            'pending',
            $externalRef,
            $checkoutUrl,
            $idempotencyKey,
            '',
            [
                'provider_operation_type' => (string) ($create['provider_operation_type'] ?? 'checkout'),
                'provider_method' => (string) ($create['provider_method'] ?? $paymentMethod),
                'external_status_code' => (string) ($create['external_status_code'] ?? ''),
                'external_auth_code' => (string) ($create['external_auth_code'] ?? ''),
                'external_terminal' => (string) ($create['external_terminal'] ?? ''),
            ],
            is_array($create['raw'] ?? null) ? $create['raw'] : []
        );

        if ($providerCode === 'redsys' && $attemptId > 0) {
            $checkoutUrl = $baseUrl . '/payments_checkout.php?attempt_id=' . $attemptId . '&token=' . rawurlencode($idempotencyKey);
            $updateAttemptCheckout = $this->pdo->prepare("UPDATE payment_attempts SET external_checkout_url = :external_checkout_url, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
            $updateAttemptCheckout->execute([
                ':external_checkout_url' => $checkoutUrl,
                ':id' => $attemptId,
            ]);
        }

        return ['ok' => true, 'checkout_url' => $checkoutUrl];
    }

    /**
     * @param array<string,string> $headersLower
     * @return array{ok:bool,error?:string}
     */
    public function handleWebhook(string $providerCode, string $payloadRaw, array $headersLower = []): array
    {
        $provider = $this->getProviderRegistry()->get($providerCode);
        if (!$provider) {
            return ['ok' => false, 'error' => 'Proveedor de webhook no soportado.'];
        }
        $parsed = $provider->parseWebhookEvent($payloadRaw, $headersLower);
        if (!$parsed['ok']) {
            return ['ok' => false, 'error' => (string) ($parsed['error'] ?? 'Webhook inválido.')];
        }

        $eventId = (string) ($parsed['event_id'] ?? '');
        $eventType = (string) ($parsed['event_type'] ?? 'unknown');
        $externalRef = (string) ($parsed['external_reference'] ?? '');
        $status = strtolower((string) ($parsed['status'] ?? 'pending'));
        $externalPaymentId = (string) ($parsed['external_payment_id'] ?? '');
        $raw = is_array($parsed['raw'] ?? null) ? $parsed['raw'] : [];

        try {
            $insertEvent = $this->pdo->prepare("
                INSERT INTO payment_webhook_events (provider_code, external_event_id, event_type, payload_json, processed_ok, processed_at)
                VALUES (:provider_code, :external_event_id, :event_type, :payload_json, 1, CURRENT_TIMESTAMP)
            ");
            $insertEvent->execute([
                ':provider_code' => $providerCode,
                ':external_event_id' => $eventId !== '' ? $eventId : sha1($providerCode . ':' . $payloadRaw),
                ':event_type' => $eventType,
                ':payload_json' => json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
        } catch (Throwable $e) {
            // evento duplicado o error: continuar de forma idempotente
        }

        if ($externalRef === '') {
            return ['ok' => true];
        }

        $attemptStmt = $this->pdo->prepare("SELECT * FROM payment_attempts WHERE provider_code = :provider_code AND external_reference = :external_reference ORDER BY id DESC LIMIT 1");
        $attemptStmt->execute([
            ':provider_code' => $providerCode,
            ':external_reference' => $externalRef,
        ]);
        $attempt = $attemptStmt->fetch(PDO::FETCH_ASSOC);
        if (!$attempt) {
            return ['ok' => true];
        }

        $attemptId = (int) ($attempt['id'] ?? 0);
        $orderId = (int) ($attempt['order_id'] ?? 0);
        if ($attemptId <= 0 || $orderId <= 0) {
            return ['ok' => true];
        }

        $attemptStatus = $status === 'succeeded' ? 'succeeded' : ($status === 'failed' ? 'failed' : 'pending');
        $orderRow = $this->pdo->prepare("SELECT * FROM payment_orders WHERE id = :id LIMIT 1");
        $orderRow->execute([':id' => $orderId]);
        $order = $orderRow->fetch(PDO::FETCH_ASSOC) ?: [];
        $validationError = $this->validateWebhookAgainstOrder($providerCode, $order, $parsed);
        if ($validationError !== '') {
            $attemptStatus = 'failed';
            $status = 'failed';
            $raw['_crm_validation_error'] = $validationError;
        }

        $upAttempt = $this->pdo->prepare("
            UPDATE payment_attempts
            SET status = :status,
                external_status_code = :external_status_code,
                external_auth_code = :external_auth_code,
                external_terminal = :external_terminal,
                raw_response_json = :raw,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ");
        $upAttempt->execute([
            ':status' => $attemptStatus,
            ':external_status_code' => (string) ($parsed['external_status_code'] ?? ''),
            ':external_auth_code' => (string) ($parsed['external_auth_code'] ?? ''),
            ':external_terminal' => (string) ($parsed['external_terminal'] ?? ''),
            ':raw' => json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':id' => $attemptId,
        ]);

        $orderStatus = $status === 'succeeded' ? 'paid' : ($status === 'failed' ? 'failed' : 'pending');
        $upOrder = $this->pdo->prepare("UPDATE payment_orders SET status = :status, paid_at = CASE WHEN :status_paid = 1 THEN CURRENT_TIMESTAMP ELSE paid_at END, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
        $upOrder->execute([
            ':status' => $orderStatus,
            ':status_paid' => $orderStatus === 'paid' ? 1 : 0,
            ':id' => $orderId,
        ]);

        if ($orderStatus === 'paid' && $externalPaymentId !== '') {
            try {
                $tx = $this->pdo->prepare("
                    INSERT INTO payment_transactions (order_id, attempt_id, provider_code, provider_method, external_payment_id, amount_cents, currency, status, raw_payload_json)
                    VALUES (:order_id, :attempt_id, :provider_code, :provider_method, :external_payment_id, :amount_cents, :currency, 'succeeded', :raw_payload_json)
                ");
                $tx->execute([
                    ':order_id' => $orderId,
                    ':attempt_id' => $attemptId,
                    ':provider_code' => $providerCode,
                    ':provider_method' => trim((string) ($order['payment_method'] ?? '')) !== '' ? (string) $order['payment_method'] : null,
                    ':external_payment_id' => $externalPaymentId,
                    ':amount_cents' => (int) ($order['amount_total_cents'] ?? 0),
                    ':currency' => (string) ($order['currency'] ?? 'EUR'),
                    ':raw_payload_json' => json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]);
            } catch (Throwable $e) {
            }
        }

        return $validationError === '' ? ['ok' => true] : ['ok' => false, 'error' => $validationError];
    }

    /**
     * @param array<string,mixed> $raw
     */
    private function insertAttempt(
        int $orderId,
        string $providerCode,
        string $status,
        string $externalRef,
        string $checkoutUrl,
        string $idempotencyKey,
        string $errorMessage = '',
        array $meta = [],
        array $raw = []
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO payment_attempts (
                order_id, provider_code, provider_operation_type, status, external_reference, external_status_code, external_auth_code, external_terminal,
                external_checkout_url, idempotency_key, error_message, raw_response_json
            )
            VALUES (
                :order_id, :provider_code, :provider_operation_type, :status, :external_reference, :external_status_code, :external_auth_code, :external_terminal,
                :external_checkout_url, :idempotency_key, :error_message, :raw_response_json
            )
        ");
        $stmt->execute([
            ':order_id' => $orderId,
            ':provider_code' => $providerCode,
            ':provider_operation_type' => trim((string) ($meta['provider_operation_type'] ?? '')) !== '' ? (string) $meta['provider_operation_type'] : null,
            ':status' => $status,
            ':external_reference' => $externalRef !== '' ? $externalRef : null,
            ':external_status_code' => trim((string) ($meta['external_status_code'] ?? '')) !== '' ? (string) $meta['external_status_code'] : null,
            ':external_auth_code' => trim((string) ($meta['external_auth_code'] ?? '')) !== '' ? (string) $meta['external_auth_code'] : null,
            ':external_terminal' => trim((string) ($meta['external_terminal'] ?? '')) !== '' ? (string) $meta['external_terminal'] : null,
            ':external_checkout_url' => $checkoutUrl !== '' ? $checkoutUrl : null,
            ':idempotency_key' => $idempotencyKey,
            ':error_message' => $errorMessage !== '' ? $errorMessage : null,
            ':raw_response_json' => !empty($raw) ? json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    private function nextAttemptSequence(int $orderId): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(1) FROM payment_attempts WHERE order_id = :order_id");
        $stmt->execute([':order_id' => $orderId]);
        return max(1, ((int) ($stmt->fetchColumn() ?: 0)) + 1);
    }

    /**
     * @param array<string,mixed> $order
     * @param array<string,mixed> $parsed
     */
    private function validateWebhookAgainstOrder(string $providerCode, array $order, array $parsed): string
    {
        if ($providerCode !== 'redsys' || $order === []) {
            return '';
        }

        $raw = is_array($parsed['raw'] ?? null) ? $parsed['raw'] : [];
        $receivedAmount = trim((string) ($raw['Ds_Amount'] ?? $raw['DS_AMOUNT'] ?? ''));
        if ($receivedAmount !== '' && (int) $receivedAmount !== (int) ($order['amount_total_cents'] ?? 0)) {
            return 'Redsys devolvió un importe distinto al de la orden.';
        }

        $receivedCurrency = trim((string) ($raw['Ds_Currency'] ?? $raw['DS_CURRENCY'] ?? ''));
        $expectedCurrency = $this->currencyAlphaToNumeric((string) ($order['currency'] ?? 'EUR'));
        if ($receivedCurrency !== '' && $expectedCurrency !== '' && $receivedCurrency !== $expectedCurrency) {
            return 'Redsys devolvió una moneda distinta a la de la orden.';
        }

        $config = $this->getConfig();
        $expectedTerminal = trim((string) ($config['providers']['redsys']['terminal'] ?? ''));
        $receivedTerminal = trim((string) ($parsed['external_terminal'] ?? ''));
        if ($expectedTerminal !== '' && $receivedTerminal !== '' && $expectedTerminal !== $receivedTerminal) {
            return 'Redsys devolvió un terminal distinto al configurado.';
        }

        return '';
    }

    private function currencyAlphaToNumeric(string $currency): string
    {
        $map = [
            'EUR' => '978',
            'USD' => '840',
            'GBP' => '826',
            'BRL' => '986',
        ];
        $code = strtoupper(trim($currency));
        return $map[$code] ?? '';
    }

    private function normalizePaymentMethod(string $providerCode, string $paymentMethod): string
    {
        $method = strtolower(trim($paymentMethod));
        if ($providerCode === 'redsys') {
            $config = $this->getConfig();
            $providerCfg = is_array($config['providers']['redsys'] ?? null) ? $config['providers']['redsys'] : [];
            $allowCard = ((string) ($providerCfg['allow_card'] ?? '1')) === '1';
            $allowBizum = ((string) ($providerCfg['allow_bizum'] ?? '0')) === '1';
            $defaultMethod = strtolower(trim((string) ($providerCfg['default_method'] ?? 'card')));
            if (!in_array($defaultMethod, ['card', 'bizum'], true)) {
                $defaultMethod = 'card';
            }
            if ($defaultMethod === 'bizum' && !$allowBizum) {
                $defaultMethod = $allowCard ? 'card' : 'bizum';
            }
            if ($defaultMethod === 'card' && !$allowCard) {
                $defaultMethod = $allowBizum ? 'bizum' : 'card';
            }
            if ($method === 'bizum' && $allowBizum) {
                return 'bizum';
            }
            if ($method === 'card' && $allowCard) {
                return 'card';
            }
            return $defaultMethod;
        }
        return $method;
    }

    private function buildBaseUrl(): string
    {
        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
        $https = (isset($_SERVER['HTTPS']) && (string) $_SERVER['HTTPS'] !== 'off');
        $scheme = $https ? 'https' : 'http';
        $basePath = function_exists('app_base_path') ? (string) app_base_path() : '';
        $basePath = rtrim($basePath, '/');
        return $scheme . '://' . $host . $basePath;
    }

    /**
     * @param array<string,mixed> $config
     * @return array<string,mixed>
     */
    private function normalizeAndDecryptConfig(array $config): array
    {
        $base = $this->defaultConfig();
        $base['enabled'] = ((bool) ($config['enabled'] ?? false)) === true;

        $defaultProvider = strtolower(trim((string) ($config['default_provider'] ?? 'stripe')));
        if (!in_array($defaultProvider, ['stripe', 'redsys', 'paypal'], true)) {
            $defaultProvider = 'stripe';
        }
        $base['default_provider'] = $defaultProvider;

        $providers = is_array($config['providers'] ?? null) ? $config['providers'] : [];
        foreach (['stripe', 'redsys', 'paypal'] as $provider) {
            $src = is_array($providers[$provider] ?? null) ? $providers[$provider] : [];
            $dst = is_array($base['providers'][$provider] ?? null) ? $base['providers'][$provider] : [];
            foreach ($dst as $k => $v) {
                $dst[$k] = array_key_exists($k, $src) ? (string) $src[$k] : (string) $v;
            }
            $dst['enabled'] = ((string) ($src['enabled'] ?? ($dst['enabled'] ?? '0'))) === '1' || ((bool) ($src['enabled'] ?? false)) === true;
            $base['providers'][$provider] = $dst;
        }

        $base['providers']['stripe']['secret_key'] = app_secret_decrypt_string((string) ($base['providers']['stripe']['secret_key'] ?? ''));
        $base['providers']['stripe']['webhook_secret'] = app_secret_decrypt_string((string) ($base['providers']['stripe']['webhook_secret'] ?? ''));
        $base['providers']['redsys']['secret_key'] = app_secret_decrypt_string((string) ($base['providers']['redsys']['secret_key'] ?? ''));
        $base['providers']['paypal']['client_secret'] = app_secret_decrypt_string((string) ($base['providers']['paypal']['client_secret'] ?? ''));

        $allowCard = ((string) ($base['providers']['redsys']['allow_card'] ?? '1')) === '1';
        $allowBizum = ((string) ($base['providers']['redsys']['allow_bizum'] ?? '0')) === '1';
        if (!$allowCard && !$allowBizum) {
            $allowCard = true;
        }
        $defaultMethod = strtolower(trim((string) ($base['providers']['redsys']['default_method'] ?? 'card')));
        if (!in_array($defaultMethod, ['card', 'bizum'], true)) {
            $defaultMethod = 'card';
        }
        if ($defaultMethod === 'bizum' && !$allowBizum) {
            $defaultMethod = $allowCard ? 'card' : 'bizum';
        }
        if ($defaultMethod === 'card' && !$allowCard) {
            $defaultMethod = $allowBizum ? 'bizum' : 'card';
        }
        $base['providers']['redsys']['allow_card'] = $allowCard ? '1' : '0';
        $base['providers']['redsys']['allow_bizum'] = $allowBizum ? '1' : '0';
        $base['providers']['redsys']['default_method'] = $defaultMethod;

        return $base;
    }

    /**
     * @param array<string,mixed> $config
     * @return array<string,mixed>
     */
    private function normalizeAndEncryptConfig(array $config): array
    {
        $normalized = $this->normalizeAndDecryptConfig($config);
        $normalized['providers']['stripe']['secret_key'] = app_secret_encrypt_string((string) ($normalized['providers']['stripe']['secret_key'] ?? ''));
        $normalized['providers']['stripe']['webhook_secret'] = app_secret_encrypt_string((string) ($normalized['providers']['stripe']['webhook_secret'] ?? ''));
        $normalized['providers']['redsys']['secret_key'] = app_secret_encrypt_string((string) ($normalized['providers']['redsys']['secret_key'] ?? ''));
        $normalized['providers']['paypal']['client_secret'] = app_secret_encrypt_string((string) ($normalized['providers']['paypal']['client_secret'] ?? ''));
        return $normalized;
    }
}
