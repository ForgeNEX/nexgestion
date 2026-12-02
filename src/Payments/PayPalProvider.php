<?php

namespace App\Payments;

class PayPalProvider implements PaymentProviderInterface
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
        return 'paypal';
    }

    public function createCheckoutSession(array $order, array $options = []): array
    {
        $clientId = trim((string) ($this->config['client_id'] ?? ''));
        $clientSecret = trim((string) ($this->config['client_secret'] ?? ''));
        $testMode = ((string) ($this->config['test_mode'] ?? '1')) === '1';
        if ($clientId === '' || $clientSecret === '') {
            return ['ok' => false, 'error' => 'PayPal no configurado (faltan credenciales).'];
        }

        $base = $testMode ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
        $accessToken = $this->fetchAccessToken($base, $clientId, $clientSecret);
        if ($accessToken === '') {
            return ['ok' => false, 'error' => 'No se pudo obtener access token PayPal.'];
        }

        $amount = (int) ($order['amount_total_cents'] ?? 0);
        if ($amount <= 0) {
            return ['ok' => false, 'error' => 'Importe inválido para PayPal.'];
        }
        $currency = strtoupper(trim((string) ($order['currency'] ?? 'EUR')));
        $value = number_format($amount / 100, 2, '.', '');

        $successUrl = trim((string) ($options['success_url'] ?? ''));
        $cancelUrl = trim((string) ($options['cancel_url'] ?? ''));
        if ($successUrl === '' || $cancelUrl === '') {
            return ['ok' => false, 'error' => 'PayPal requiere success/cancel URL.'];
        }

        $payload = [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => (string) ($order['id'] ?? ''),
                'description' => mb_substr((string) ($order['title'] ?? 'Pago CRM'), 0, 127),
                'amount' => [
                    'currency_code' => $currency,
                    'value' => $value,
                ],
            ]],
            'application_context' => [
                'return_url' => $successUrl,
                'cancel_url' => $cancelUrl,
            ],
        ];

        $response = $this->httpJson(
            $base . '/v2/checkout/orders',
            $payload,
            [
                'Authorization: Bearer ' . $accessToken,
                'Content-Type: application/json',
            ]
        );
        if (!$response['ok']) {
            return ['ok' => false, 'error' => (string) ($response['error'] ?? 'PayPal error creando orden.')];
        }

        $json = $response['json'];
        $externalRef = (string) ($json['id'] ?? '');
        $approveUrl = '';
        foreach ((array) ($json['links'] ?? []) as $link) {
            if (!is_array($link)) {
                continue;
            }
            if (strtolower((string) ($link['rel'] ?? '')) === 'approve') {
                $approveUrl = (string) ($link['href'] ?? '');
                break;
            }
        }
        if ($externalRef === '' || $approveUrl === '') {
            return ['ok' => false, 'error' => 'PayPal devolvió respuesta incompleta.'];
        }

        return [
            'ok' => true,
            'external_reference' => $externalRef,
            'checkout_url' => $approveUrl,
            'raw' => $json,
        ];
    }

    public function parseWebhookEvent(string $payloadRaw, array $headersLower = []): array
    {
        $json = json_decode($payloadRaw, true);
        if (!is_array($json)) {
            return ['ok' => false, 'error' => 'Webhook PayPal no es JSON válido.'];
        }
        $eventId = (string) ($json['id'] ?? '');
        $eventType = (string) ($json['event_type'] ?? 'paypal.unknown');
        $resource = is_array($json['resource'] ?? null) ? $json['resource'] : [];
        $externalRef = (string) ($resource['id'] ?? '');
        $statusRaw = strtolower((string) ($resource['status'] ?? ''));
        $status = 'pending';
        if (in_array($eventType, ['PAYMENT.CAPTURE.COMPLETED', 'CHECKOUT.ORDER.APPROVED'], true) || $statusRaw === 'completed') {
            $status = 'succeeded';
        } elseif (in_array($eventType, ['PAYMENT.CAPTURE.DENIED', 'CHECKOUT.ORDER.VOIDED'], true)) {
            $status = 'failed';
        }

        return [
            'ok' => true,
            'event_id' => $eventId !== '' ? $eventId : sha1($payloadRaw),
            'event_type' => $eventType,
            'status' => $status,
            'external_reference' => $externalRef,
            'external_payment_id' => $externalRef,
            'raw' => $json,
        ];
    }

    private function fetchAccessToken(string $base, string $clientId, string $clientSecret): string
    {
        $ch = curl_init($base . '/v1/oauth2/token');
        if ($ch === false) {
            return '';
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_USERPWD => $clientId . ':' . $clientSecret,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Accept-Language: en_US'],
            CURLOPT_POSTFIELDS => 'grant_type=client_credentials',
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (!is_string($raw) || $raw === '' || $code < 200 || $code >= 300) {
            return '';
        }
        $json = json_decode($raw, true);
        if (!is_array($json)) {
            return '';
        }
        return trim((string) ($json['access_token'] ?? ''));
    }

    /**
     * @param array<string,mixed> $payload
     * @param array<int,string> $headers
     * @return array{ok:bool,json:array<string,mixed>,error:string}
     */
    private function httpJson(string $url, array $payload, array $headers): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            return ['ok' => false, 'json' => [], 'error' => 'No se pudo inicializar cURL.'];
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!is_string($raw) || $raw === '') {
            return ['ok' => false, 'json' => [], 'error' => $err !== '' ? $err : 'PayPal sin respuesta.'];
        }
        $json = json_decode($raw, true);
        if (!is_array($json)) {
            return ['ok' => false, 'json' => [], 'error' => 'Respuesta PayPal no parseable.'];
        }
        if ($status < 200 || $status >= 300) {
            $msg = (string) ($json['message'] ?? ('PayPal HTTP ' . $status));
            return ['ok' => false, 'json' => $json, 'error' => $msg];
        }
        return ['ok' => true, 'json' => $json, 'error' => ''];
    }
}

