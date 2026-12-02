<?php

namespace App\Payments;

use App\Payments\Redsys\RedsysPayload;
use App\Payments\Redsys\RedsysResponse;
use App\Payments\Redsys\RedsysSignature;

class RedsysProvider implements PaymentProviderInterface
{
    /** @var array<string,mixed> */
    private array $config;

    /**
     * @param array<string,mixed> $config
     */
    public function __construct(array $config)
    {
        $this->config = $config;
    }

    public function getCode(): string
    {
        return 'redsys';
    }

    public function createCheckoutSession(array $order, array $options = []): array
    {
        $merchantCode = trim((string) ($this->config['merchant_code'] ?? ''));
        $terminal = trim((string) ($this->config['terminal'] ?? '1'));
        $currencyNum = trim((string) ($this->config['currency_num'] ?? '978'));
        $secret = trim((string) ($this->config['secret_key'] ?? ''));
        $testMode = ((string) ($this->config['test_mode'] ?? '1')) === '1';
        $merchantName = trim((string) ($this->config['merchant_name'] ?? 'CRM'));

        if ($merchantCode === '' || $secret === '') {
            return ['ok' => false, 'error' => 'Redsys no configurado (faltan credenciales).'];
        }

        $amount = (int) ($order['amount_total_cents'] ?? 0);
        $orderId = (int) ($order['id'] ?? 0);
        if ($amount <= 0 || $orderId <= 0) {
            return ['ok' => false, 'error' => 'Orden inválida para Redsys.'];
        }

        $successUrl = trim((string) ($options['success_url'] ?? ''));
        $cancelUrl = trim((string) ($options['cancel_url'] ?? ''));
        $notifyUrl = trim((string) ($options['notify_url'] ?? ''));
        if ($successUrl === '' || $cancelUrl === '' || $notifyUrl === '') {
            return ['ok' => false, 'error' => 'Redsys requiere success/cancel/notify URL.'];
        }

        $paymentMethod = $this->normalizePaymentMethod((string) ($options['payment_method'] ?? ($order['payment_method'] ?? 'card')));
        $attemptSequence = max(1, (int) ($options['attempt_sequence'] ?? 1));
        $merchantOrder = $this->buildMerchantOrder($orderId, $attemptSequence);
        $payMethods = $paymentMethod === 'bizum' ? 'z' : 'T';

        $params = [
            'DS_MERCHANT_AMOUNT' => (string) $amount,
            'DS_MERCHANT_ORDER' => $merchantOrder,
            'DS_MERCHANT_MERCHANTCODE' => $merchantCode,
            'DS_MERCHANT_CURRENCY' => $currencyNum,
            'DS_MERCHANT_TRANSACTIONTYPE' => '0',
            'DS_MERCHANT_TERMINAL' => $terminal,
            'DS_MERCHANT_MERCHANTURL' => $notifyUrl,
            'DS_MERCHANT_URLOK' => $successUrl,
            'DS_MERCHANT_URLKO' => $cancelUrl,
            'DS_MERCHANT_PRODUCTDESCRIPTION' => mb_substr((string) ($order['title'] ?? 'Pago'), 0, 125),
            'DS_MERCHANT_TITULAR' => mb_substr((string) ($order['customer_name'] ?? ''), 0, 60),
            'DS_MERCHANT_MERCHANTNAME' => mb_substr($merchantName !== '' ? $merchantName : 'CRM', 0, 25),
            'DS_MERCHANT_PAYMETHODS' => $payMethods,
            'DS_MERCHANT_MERCHANTDATA' => (string) $orderId,
        ];

        $merchantParams = RedsysPayload::encodeMerchantParameters($params);
        if ($merchantParams === '') {
            return ['ok' => false, 'error' => 'No se pudieron generar parámetros Redsys.'];
        }

        $signature = RedsysSignature::buildRequestSignature($secret, $merchantOrder, $merchantParams);
        if ($signature === '') {
            return ['ok' => false, 'error' => 'No se pudo firmar la operación Redsys.'];
        }

        $gatewayBase = $testMode ? 'https://sis-t.redsys.es:25443/sis/realizarPago' : 'https://sis.redsys.es/sis/realizarPago';

        return [
            'ok' => true,
            'external_reference' => $merchantOrder,
            'checkout_url' => '',
            'provider_operation_type' => 'redirect',
            'provider_method' => $paymentMethod,
            'external_terminal' => $terminal,
            'raw' => [
                'gateway' => $gatewayBase,
                'merchant_order' => $merchantOrder,
                'signature_version' => 'HMAC_SHA256_V1',
                'merchant_parameters' => $merchantParams,
                'signature' => $signature,
                'payment_method' => $paymentMethod,
                'paymethods_code' => $payMethods,
            ],
        ];
    }

    public function parseWebhookEvent(string $payloadRaw, array $headersLower = []): array
    {
        $secret = trim((string) ($this->config['secret_key'] ?? ''));
        if ($secret === '') {
            return ['ok' => false, 'error' => 'Redsys secret_key no configurada.'];
        }

        $payload = [];
        parse_str($payloadRaw, $payload);
        if (!is_array($payload) || $payload === []) {
            $decodedJson = json_decode($payloadRaw, true);
            if (is_array($decodedJson)) {
                $payload = $decodedJson;
            }
        }

        $merchantParamsRaw = (string) ($payload['Ds_MerchantParameters'] ?? $payload['ds_merchantparameters'] ?? '');
        $signature = (string) ($payload['Ds_Signature'] ?? $payload['ds_signature'] ?? '');
        if ($merchantParamsRaw === '' || $signature === '') {
            return ['ok' => false, 'error' => 'Webhook Redsys sin parámetros de firma.'];
        }

        $merchantParams = RedsysPayload::sanitizeMerchantParameters($merchantParamsRaw);
        $params = RedsysPayload::decodeMerchantParameters($merchantParams);
        if ($params === []) {
            return ['ok' => false, 'error' => 'MerchantParameters Redsys no parseable.'];
        }

        $merchantOrder = RedsysResponse::merchantOrder($params);
        if ($merchantOrder === '') {
            return ['ok' => false, 'error' => 'Redsys sin Ds_Order.'];
        }

        $expected = RedsysSignature::buildNotificationSignature($secret, $merchantOrder, $merchantParams);
        if (!RedsysSignature::signaturesMatch($expected, $signature)) {
            return ['ok' => false, 'error' => 'Firma Redsys inválida.'];
        }

        $responseCode = RedsysResponse::responseCode($params);
        $status = RedsysResponse::paymentStatus($params);
        if ($status === 'refunded') {
            $status = 'pending';
        }

        return [
            'ok' => true,
            'event_id' => sha1('redsys:' . $merchantOrder . ':' . $responseCode . ':' . $merchantParams),
            'event_type' => 'redsys.notification',
            'status' => $status,
            'external_reference' => $merchantOrder,
            'external_payment_id' => RedsysResponse::authorisationCode($params) !== '' ? RedsysResponse::authorisationCode($params) : $merchantOrder,
            'external_status_code' => (string) $responseCode,
            'external_auth_code' => RedsysResponse::authorisationCode($params),
            'external_terminal' => RedsysResponse::terminal($params),
            'raw' => $params,
        ];
    }

    private function normalizePaymentMethod(string $paymentMethod): string
    {
        $method = strtolower(trim($paymentMethod));
        return $method === 'bizum' ? 'bizum' : 'card';
    }

    private function buildMerchantOrder(int $orderId, int $attemptSequence): string
    {
        return sprintf('%010d%02d', $orderId % 10000000000, $attemptSequence % 100);
    }
}
