<?php

namespace App\Payments;

class StripeProvider implements PaymentProviderInterface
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
        return 'stripe';
    }

    public function createCheckoutSession(array $order, array $options = []): array
    {
        $secretKey = trim((string) ($this->config['secret_key'] ?? ''));
        if ($secretKey === '') {
            return ['ok' => false, 'error' => 'Stripe no configurado (secret key vacía).'];
        }

        $successUrl = (string) ($options['success_url'] ?? '');
        $cancelUrl = (string) ($options['cancel_url'] ?? '');
        if ($successUrl === '' || $cancelUrl === '') {
            return ['ok' => false, 'error' => 'Faltan URLs de éxito/cancelación.'];
        }

        $amount = (int) ($order['amount_total_cents'] ?? 0);
        $currency = strtolower((string) ($order['currency'] ?? 'eur'));
        $title = trim((string) ($order['title'] ?? 'Pago'));

        if ($amount <= 0) {
            return ['ok' => false, 'error' => 'Importe inválido para checkout.'];
        }

        $payload = [
            'mode' => 'payment',
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'client_reference_id' => (string) ($order['id'] ?? ''),
            'line_items' => [[
                'price_data' => [
                    'currency' => $currency,
                    'product_data' => ['name' => $title],
                    'unit_amount' => $amount,
                ],
                'quantity' => 1,
            ]],
            'metadata' => [
                'crm_order_id' => (string) ($order['id'] ?? ''),
                'source_module' => (string) ($order['source_module'] ?? ''),
                'source_ref' => (string) ($order['source_ref'] ?? ''),
            ],
        ];

        $customerEmail = trim((string) ($order['customer_email'] ?? ''));
        if ($customerEmail !== '') {
            $payload['customer_email'] = $customerEmail;
        }

        $response = $this->httpRequest(
            'https://api.stripe.com/v1/checkout/sessions',
            $payload,
            [
                'Authorization: Bearer ' . $secretKey,
                'Content-Type: application/x-www-form-urlencoded',
            ]
        );

        if (!$response['ok']) {
            return ['ok' => false, 'error' => (string) ($response['error'] ?? 'Stripe request failed.')];
        }

        $json = $response['json'];
        $externalRef = (string) ($json['id'] ?? '');
        $checkoutUrl = (string) ($json['url'] ?? '');
        if ($externalRef === '' || $checkoutUrl === '') {
            return ['ok' => false, 'error' => 'Stripe devolvió respuesta incompleta.'];
        }

        return [
            'ok' => true,
            'external_reference' => $externalRef,
            'checkout_url' => $checkoutUrl,
            'raw' => $json,
        ];
    }

    public function parseWebhookEvent(string $payloadRaw, array $headersLower = []): array
    {
        $secret = trim((string) ($this->config['webhook_secret'] ?? ''));
        $signature = (string) ($headersLower['stripe-signature'] ?? '');
        if ($secret === '' || $signature === '') {
            return ['ok' => false, 'error' => 'Webhook Stripe sin firma/secret.'];
        }
        if (!$this->verifyStripeSignature($payloadRaw, $signature, $secret)) {
            return ['ok' => false, 'error' => 'Firma de webhook Stripe inválida.'];
        }

        $decoded = json_decode($payloadRaw, true);
        if (!is_array($decoded)) {
            return ['ok' => false, 'error' => 'Webhook Stripe no es JSON válido.'];
        }

        $eventId = (string) ($decoded['id'] ?? '');
        $eventType = (string) ($decoded['type'] ?? '');
        $object = is_array($decoded['data']['object'] ?? null) ? $decoded['data']['object'] : [];
        $externalReference = (string) ($object['id'] ?? '');
        $paymentStatus = strtolower((string) ($object['payment_status'] ?? ''));
        $externalPaymentId = (string) ($object['payment_intent'] ?? '');

        $status = 'pending';
        if ($eventType === 'checkout.session.completed' && in_array($paymentStatus, ['paid', 'no_payment_required'], true)) {
            $status = 'succeeded';
        } elseif (in_array($eventType, ['checkout.session.expired', 'payment_intent.payment_failed'], true)) {
            $status = 'failed';
        }

        return [
            'ok' => true,
            'event_id' => $eventId !== '' ? $eventId : sha1($payloadRaw),
            'event_type' => $eventType !== '' ? $eventType : 'stripe.unknown',
            'status' => $status,
            'external_reference' => $externalReference,
            'external_payment_id' => $externalPaymentId,
            'raw' => $decoded,
        ];
    }

    private function verifyStripeSignature(string $payload, string $signatureHeader, string $secret): bool
    {
        $parts = [];
        foreach (explode(',', $signatureHeader) as $chunk) {
            $tuple = explode('=', trim($chunk), 2);
            if (count($tuple) === 2) {
                $parts[$tuple[0]][] = $tuple[1];
            }
        }
        $timestamp = (string) ($parts['t'][0] ?? '');
        $signatures = $parts['v1'] ?? [];
        if ($timestamp === '' || empty($signatures)) {
            return false;
        }
        $signedPayload = $timestamp . '.' . $payload;
        $computed = hash_hmac('sha256', $signedPayload, $secret);
        foreach ($signatures as $sig) {
            if (hash_equals($computed, (string) $sig)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<string,mixed> $payload
     * @param array<int,string> $headers
     * @return array{ok:bool,json:array<string,mixed>,error:string}
     */
    private function httpRequest(string $url, array $payload, array $headers): array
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
            CURLOPT_POSTFIELDS => http_build_query($payload),
        ]);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!is_string($raw) || $raw === '') {
            return ['ok' => false, 'json' => [], 'error' => $err !== '' ? $err : 'Stripe sin respuesta.'];
        }

        $json = json_decode($raw, true);
        if (!is_array($json)) {
            return ['ok' => false, 'json' => [], 'error' => 'Respuesta Stripe no parseable.'];
        }
        if ($status < 200 || $status >= 300) {
            $msg = (string) ($json['error']['message'] ?? ('Stripe HTTP ' . $status));
            return ['ok' => false, 'json' => $json, 'error' => $msg];
        }

        return ['ok' => true, 'json' => $json, 'error' => ''];
    }
}

