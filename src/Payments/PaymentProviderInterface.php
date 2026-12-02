<?php

namespace App\Payments;

interface PaymentProviderInterface
{
    public function getCode(): string;

    /**
     * @param array<string,mixed> $order
     * @param array<string,mixed> $options
     * @return array{ok:bool,external_reference?:string,checkout_url?:string,error?:string,raw?:array<string,mixed>}
     */
    public function createCheckoutSession(array $order, array $options = []): array;

    /**
     * @param string $payloadRaw
     * @param array<string,string> $headersLower
     * @return array{ok:bool,event_id?:string,event_type?:string,status?:string,external_reference?:string,external_payment_id?:string,error?:string,raw?:array<string,mixed>}
     */
    public function parseWebhookEvent(string $payloadRaw, array $headersLower = []): array;
}

