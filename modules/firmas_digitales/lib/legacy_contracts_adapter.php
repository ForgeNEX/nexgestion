<?php

declare(strict_types=1);

/**
 * Adaptador de lectura para la firma gráfica histórica de `contracts`.
 *
 * Esta clase es una frontera temporal de migración. No incluye el código del
 * módulo `contracts`, no ejecuta su helper de schema y no escribe en ninguna
 * tabla. El resultado es un envelope normalizado de solo lectura.
 */
final class FirmasDigitalesLegacyContractsAdapter
{
    private const LEGACY_TABLE = 'mod_contracts';

    /**
     * @return array<string,mixed>|null
     */
    public function findByContractId(PDO $pdo, int $contractId): ?array
    {
        if ($contractId <= 0) {
            return null;
        }

        $columns = $this->tableColumns($pdo);
        if ($columns === [] || !isset($columns['id'], $columns['title'])) {
            return null;
        }

        $select = [
            'c.id',
            'c.title',
            'c.client_id',
            'cl.name AS client_name',
        ];
        foreach ($this->legacyFields() as $field) {
            $select[] = $this->columnExpression($columns, $field);
        }

        $statement = $pdo->prepare(
            'SELECT ' . implode(', ', $select)
            . ' FROM ' . self::LEGACY_TABLE . ' c'
            . ' LEFT JOIN clients cl ON cl.id = c.client_id'
            . ' WHERE c.id = :id LIMIT 1'
        );
        $statement->execute([':id' => $contractId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        return $this->normalizeRow($pdo, $row);
    }

    /**
     * @return array<int,string>
     */
    private function legacyFields(): array
    {
        return [
            'content',
            'content_json',
            'template_key',
            'type',
            'amount',
            'valid_until',
            'status',
            'signer_name',
            'signer_email',
            'signer_ip',
            'signature_data',
            'html_template',
            'signed_html_snapshot',
            'signature_token_created_at',
            'signature_token_expires_at',
            'signature_failed_attempts',
            'signature_last_attempt_at',
            'signed_at',
            'created_at',
            'updated_at',
        ];
    }

    /**
     * @return array<string,bool>
     */
    private function tableColumns(PDO $pdo): array
    {
        try {
            $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            $statement = $driver === 'sqlite'
                ? $pdo->query('PRAGMA table_info(' . self::LEGACY_TABLE . ')')
                : $pdo->query('SHOW COLUMNS FROM ' . self::LEGACY_TABLE);
            if ($statement === false) {
                return [];
            }

            $columns = [];
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $column) {
                $name = $driver === 'sqlite'
                    ? (string) ($column['name'] ?? '')
                    : (string) ($column['Field'] ?? '');
                $name = strtolower(trim($name));
                if ($name !== '') {
                    $columns[$name] = true;
                }
            }
            return $columns;
        } catch (Throwable $exception) {
            return [];
        }
    }

    /**
     * @param array<string,bool> $columns
     */
    private function columnExpression(array $columns, string $field): string
    {
        if (isset($columns[$field])) {
            return 'c.' . $field . ' AS ' . $field;
        }
        return 'NULL AS ' . $field;
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function normalizeRow(PDO $pdo, array $row): array
    {
        $contractId = (int) ($row['id'] ?? 0);
        $status = strtolower(trim((string) ($row['status'] ?? 'draft')));
        $signedAt = $this->nullableString($row['signed_at'] ?? null);
        $expiresAt = $this->nullableString($row['signature_token_expires_at'] ?? null);
        $state = $this->normalizeState($status, $expiresAt);
        $snapshot = $this->legacySnapshot($row);
        $finalMedia = $this->findLegacySignedPdf($pdo, $contractId);
        $contentHash = $this->hashLegacyContent($snapshot, $finalMedia);
        $hasGraphicSignature = trim((string) ($row['signature_data'] ?? '')) !== '';

        $signer = [
            'public_id' => 'legacy-contract-' . $contractId,
            'order' => 1,
            'role' => 'signer',
            'name' => $this->nullableString($row['signer_name'] ?? null),
            'email' => $this->nullableString($row['signer_email'] ?? null),
            'state' => $state === 'signed' ? 'signed' : ($state === 'cancelled' ? 'cancelled' : 'pending'),
            'auth_method' => 'legacy_email_link',
            'signed_at' => $signedAt,
            'rejected_at' => null,
            'rejection_reason' => null,
            'evidence' => [
                'ip' => $this->nullableString($row['signer_ip'] ?? null),
                'has_graphic_signature' => $hasGraphicSignature,
                'failed_attempts' => max(0, (int) ($row['signature_failed_attempts'] ?? 0)),
                'last_attempt_at' => $this->nullableString($row['signature_last_attempt_at'] ?? null),
            ],
        ];

        $events = $this->legacyEvents($row, $contractId);
        return [
            'contract_version' => 'crm.signatures.core/0.1',
            'legacy' => true,
            'legacy_source' => 'contracts.graphic_png',
            'public_id' => 'legacy-contract-' . $contractId,
            'source' => [
                'type' => 'contracts',
                'id' => (string) $contractId,
                'client_id' => (int) ($row['client_id'] ?? 0),
                'client_name' => $this->nullableString($row['client_name'] ?? null),
            ],
            'document' => [
                'media_id' => $finalMedia['id'],
                'name' => $finalMedia['name'] ?? ('Contrato #' . $contractId . '.html'),
                'mime_type' => $finalMedia['mime_type'] ?? 'text/html',
                'size' => $finalMedia['size'] ?? strlen($snapshot),
                'content_sha256' => $contentHash,
                'snapshot_version' => 'legacy-1',
                'snapshot_status' => $finalMedia['hash'] !== null || $snapshot !== '' ? 'partial' : 'missing',
                'hash_basis' => $finalMedia['hash'] !== null ? 'core_media.final_pdf' : 'legacy.signed_html_snapshot',
            ],
            'profile' => 'simple',
            'provider' => null,
            'state' => $state,
            'expires_at' => $expiresAt,
            'created_at' => $this->nullableString($row['created_at'] ?? null),
            'updated_at' => $this->nullableString($row['updated_at'] ?? null),
            'signed_at' => $signedAt,
            'signers' => [$signer],
            'events' => $events,
            'validation' => [
                'status' => 'indeterminate',
                'qualification' => 'simple',
                'provider_validation' => 'unknown',
                'policy_version' => 'legacy-graphic-signature-1',
                'reasons' => [
                    'legacy_graphic_signature_without_cryptographic_signature',
                    'certificate_chain_unavailable',
                    'qualified_service_unavailable',
                ],
            ],
            'metadata' => [
                'title' => (string) ($row['title'] ?? ''),
                'template_key' => $this->nullableString($row['template_key'] ?? null),
                'type' => $this->nullableString($row['type'] ?? null),
                'amount' => $row['amount'] ?? null,
                'valid_until' => $this->nullableString($row['valid_until'] ?? null),
                'has_signature_token_history' => $this->nullableString($row['signature_token_created_at'] ?? null) !== null,
            ],
        ];
    }

    private function normalizeState(string $status, ?string $expiresAt): string
    {
        if ($status === 'signed') {
            return 'signed';
        }
        if ($status === 'cancelled') {
            return 'cancelled';
        }
        if ($expiresAt !== null && strtotime($expiresAt) !== false && strtotime($expiresAt) < time()) {
            return 'expired';
        }
        if ($status === 'sent') {
            return 'pending';
        }
        if (in_array($status, ['draft', 'pending', 'viewed', 'rejected', 'expired', 'failed'], true)) {
            return $status;
        }
        return 'draft';
    }

    /**
     * @param array<string,mixed> $row
     */
    private function legacySnapshot(array $row): string
    {
        foreach (['signed_html_snapshot', 'html_template', 'content'] as $field) {
            $value = trim((string) ($row[$field] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }
        return '';
    }

    /**
     * @param array{id:?int,name:?string,mime_type:?string,size:?int,hash:?string} $media
     */
    private function hashLegacyContent(string $snapshot, array $media): ?string
    {
        if ($media['hash'] !== null) {
            return $media['hash'];
        }
        return $snapshot !== '' ? hash('sha256', $snapshot) : null;
    }

    /**
     * @return array{id:?int,name:?string,mime_type:?string,size:?int,hash:?string}
     */
    private function findLegacySignedPdf(PDO $pdo, int $contractId): array
    {
        $empty = ['id' => null, 'name' => null, 'mime_type' => null, 'size' => null, 'hash' => null];
        if ($contractId <= 0) {
            return $empty;
        }

        try {
            $statement = $pdo->prepare(
                "SELECT id, original_name, mime_type, size, path
                 FROM core_media
                 WHERE entity_type = 'contract'
                   AND entity_id = :entity_id
                   AND mime_type = 'application/pdf'
                 ORDER BY id DESC LIMIT 1"
            );
            $statement->execute([':entity_id' => $contractId]);
            $media = $statement->fetch(PDO::FETCH_ASSOC);
            if (!is_array($media)) {
                return $empty;
            }

            $hash = null;
            if (function_exists('app_media')) {
                $library = app_media();
                $resolved = $library->resolveRead((string) ($media['path'] ?? ''), 300);
                $path = (string) ($resolved['path'] ?? '');
                if (($resolved['mode'] ?? '') === 'path' && is_file($path)) {
                    $fileHash = hash_file('sha256', $path);
                    $hash = is_string($fileHash) ? $fileHash : null;
                }
            }

            return [
                'id' => (int) ($media['id'] ?? 0),
                'name' => $this->nullableString($media['original_name'] ?? null),
                'mime_type' => $this->nullableString($media['mime_type'] ?? null),
                'size' => max(0, (int) ($media['size'] ?? 0)),
                'hash' => $hash,
            ];
        } catch (Throwable $exception) {
            return $empty;
        }
    }

    /**
     * @param array<string,mixed> $row
     * @return array<int,array<string,mixed>>
     */
    private function legacyEvents(array $row, int $contractId): array
    {
        $events = [];
        $createdAt = $this->nullableString($row['created_at'] ?? null);
        if ($createdAt !== null) {
            $events[] = ['type' => 'legacy.imported', 'occurred_at' => $createdAt, 'source' => 'legacy'];
        }
        $tokenCreatedAt = $this->nullableString($row['signature_token_created_at'] ?? null);
        if ($tokenCreatedAt !== null) {
            $events[] = ['type' => 'signing.invitation_created', 'occurred_at' => $tokenCreatedAt, 'source' => 'legacy'];
        }
        $signedAt = $this->nullableString($row['signed_at'] ?? null);
        if ($signedAt !== null) {
            $events[] = ['type' => 'signature.completed', 'occurred_at' => $signedAt, 'source' => 'legacy'];
        }
        $lastAttemptAt = $this->nullableString($row['signature_last_attempt_at'] ?? null);
        if ($lastAttemptAt !== null && (int) ($row['signature_failed_attempts'] ?? 0) > 0) {
            $events[] = [
                'type' => 'signature.failed_attempt',
                'occurred_at' => $lastAttemptAt,
                'source' => 'legacy',
                'attempts' => max(0, (int) ($row['signature_failed_attempts'] ?? 0)),
            ];
        }

        foreach ($events as $index => $event) {
            $events[$index]['dedupe_key'] = hash('sha256', 'legacy:' . $contractId . ':' . $event['type'] . ':' . (string) ($event['occurred_at'] ?? ''));
        }
        return $events;
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));
        return $value === '' ? null : $value;
    }
}
