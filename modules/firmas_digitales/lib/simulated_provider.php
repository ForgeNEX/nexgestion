<?php

declare(strict_types=1);

final class FirmasDigitalesSimulatedProvider
{
    public const KEY = 'simulated';

    /**
     * @param array<string,mixed> $envelope
     * @return array{provider_key:string,operation_id:string,state:string,signing_url:?string,simulation_only:bool}
     */
    public function start(array $envelope, string $idempotencyKey): array
    {
        $publicId = trim((string) ($envelope['public_id'] ?? ''));
        if ($publicId === '' || trim($idempotencyKey) === '') {
            throw new InvalidArgumentException('Envelope o idempotencia inválidos para proveedor simulado.');
        }

        $operationId = 'sim_' . substr(hash('sha256', $publicId . ':' . $idempotencyKey), 0, 32);
        return [
            'provider_key' => self::KEY,
            'operation_id' => $operationId,
            'state' => 'pending',
            'signing_url' => null,
            'simulation_only' => true,
        ];
    }

    /**
     * @return array{event_type:string,state:string,simulation_only:bool}
     */
    public function completedEvent(): array
    {
        return [
            'event_type' => 'signature.completed',
            'state' => 'signed',
            'simulation_only' => true,
        ];
    }
}
