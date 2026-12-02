<?php

declare(strict_types=1);

final class FirmasDigitalesSignatureService
{
    private const CONTRACT_VERSION = 'crm.signatures.core/0.1';
    private const MAX_SIGNERS = 20;

    public function __construct(
        private readonly PDO $pdo,
        private readonly string $projectRoot,
        private readonly FirmasDigitalesSimulatedProvider $provider = new FirmasDigitalesSimulatedProvider(),
    ) {
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function createEnvelope(array $input, string $idempotencyKey, ?int $actorUserId = null): array
    {
        $idempotencyKey = $this->requiredString($idempotencyKey, 'Idempotency-Key');
        $requestHash = $this->hashJson($input);
        $existing = $this->findIdempotent('create_envelope', $idempotencyKey, $requestHash);
        if ($existing !== null) {
            return $existing;
        }

        $sourceType = $this->validatedIdentifier((string) ($input['source_type'] ?? ''), 'source_type', 80);
        $sourceId = $this->requiredString((string) ($input['source_id'] ?? ''), 'source_id');
        $profile = strtolower(trim((string) ($input['profile'] ?? 'simple')));
        if (!in_array($profile, ['simple', 'advanced', 'qualified'], true)) {
            throw new InvalidArgumentException('Perfil de firma no soportado.');
        }
        if ($profile !== 'simple') {
            throw new InvalidArgumentException('El proveedor simulado solo admite el perfil simple.');
        }

        $snapshot = $this->resolveMediaSnapshot($input);
        $signers = $this->normalizeSigners($input['signers'] ?? []);
        $expiresAt = $this->normalizeDate($input['expires_at'] ?? null);
        $locale = $this->nullableString($input['locale'] ?? null);
        $authPolicy = $this->jsonObject($input['authentication_policy'] ?? []);
        $metadata = $this->jsonObject($input['metadata'] ?? []);
        $publicId = $this->uuid();

        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                'INSERT INTO mod_signatures_envelopes (
                    public_id, source_type, source_id, document_media_id,
                    document_name, mime_type, document_size, content_sha256,
                    snapshot_version, profile, provider_key, state,
                    authentication_policy_json, locale, metadata_json, expires_at,
                    created_by_user_id
                ) VALUES (
                    :public_id, :source_type, :source_id, :document_media_id,
                    :document_name, :mime_type, :document_size, :content_sha256,
                    :snapshot_version, :profile, :provider_key, :state,
                    :authentication_policy_json, :locale, :metadata_json, :expires_at,
                    :created_by_user_id
                )'
            );
            $statement->execute([
                ':public_id' => $publicId,
                ':source_type' => $sourceType,
                ':source_id' => $sourceId,
                ':document_media_id' => $snapshot['media_id'],
                ':document_name' => $snapshot['name'],
                ':mime_type' => $snapshot['mime_type'],
                ':document_size' => $snapshot['size'],
                ':content_sha256' => $snapshot['sha256'],
                ':snapshot_version' => '1',
                ':profile' => $profile,
                ':provider_key' => FirmasDigitalesSimulatedProvider::KEY,
                ':state' => 'draft',
                ':authentication_policy_json' => $authPolicy,
                ':locale' => $locale,
                ':metadata_json' => $metadata,
                ':expires_at' => $expiresAt,
                ':created_by_user_id' => $actorUserId !== null && $actorUserId > 0 ? $actorUserId : null,
            ]);
            $envelopeId = (int) $this->pdo->lastInsertId();

            $signerStatement = $this->pdo->prepare(
                'INSERT INTO mod_signatures_signers (
                    envelope_id, public_id, signer_order, role, name, email, phone,
                    client_ref, prospect_ref, staff_user_id, auth_method,
                    auth_policy_json, state
                ) VALUES (
                    :envelope_id, :public_id, :signer_order, :role, :name, :email, :phone,
                    :client_ref, :prospect_ref, :staff_user_id, :auth_method,
                    :auth_policy_json, :state
                )'
            );
            foreach ($signers as $signer) {
                $signerStatement->execute([
                    ':envelope_id' => $envelopeId,
                    ':public_id' => $this->uuid(),
                    ':signer_order' => $signer['order'],
                    ':role' => $signer['role'],
                    ':name' => $signer['name'],
                    ':email' => $signer['email'],
                    ':phone' => $signer['phone'],
                    ':client_ref' => $signer['client_ref'],
                    ':prospect_ref' => $signer['prospect_ref'],
                    ':staff_user_id' => $signer['staff_user_id'],
                    ':auth_method' => $signer['auth_method'],
                    ':auth_policy_json' => $this->jsonEncode($signer['auth_policy']),
                    ':state' => 'pending',
                ]);
            }

            $this->appendEvent($envelopeId, null, 'envelope.created', 'local', $actorUserId, [
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'content_sha256' => $snapshot['sha256'],
            ]);
            $response = $this->getStatus($envelopeId);
            if ($response === null) {
                throw new RuntimeException('No se pudo leer el envelope recién creado.');
            }
            $this->storeIdempotent('create_envelope', $idempotencyKey, $requestHash, $envelopeId, $response);
            $this->pdo->commit();
            return $response;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * @return array<string,mixed>
     */
    public function startSigning(int $envelopeId, string $idempotencyKey, ?int $actorUserId = null): array
    {
        $idempotencyKey = $this->requiredString($idempotencyKey, 'Idempotency-Key');
        $requestHash = $this->hashJson(['envelope_id' => $envelopeId]);
        $existing = $this->findIdempotent('start_signing', $idempotencyKey, $requestHash);
        if ($existing !== null) {
            return $existing;
        }

        $envelope = $this->loadEnvelope($envelopeId);
        $state = (string) ($envelope['state'] ?? '');
        if ($state === 'pending') {
            return $this->statusResponse($envelopeId);
        }
        if ($state !== 'draft') {
            throw new InvalidArgumentException('El envelope no está en estado draft.');
        }

        $providerResult = $this->provider->start($envelope, $idempotencyKey);
        $this->pdo->beginTransaction();
        try {
            $update = $this->pdo->prepare(
                'UPDATE mod_signatures_envelopes
                 SET provider_key = :provider_key,
                     provider_operation_id = :provider_operation_id,
                     state = :state
                 WHERE id = :id AND state = \'draft\''
            );
            $update->execute([
                ':provider_key' => $providerResult['provider_key'],
                ':provider_operation_id' => $providerResult['operation_id'],
                ':state' => 'pending',
                ':id' => $envelopeId,
            ]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('El envelope cambió de estado durante el inicio.');
            }

            $transaction = $this->pdo->prepare(
                'INSERT INTO mod_signatures_provider_transactions (
                    envelope_id, provider_key, operation, idempotency_key_hash,
                    remote_id, request_hash, response_metadata_json, state
                ) VALUES (:envelope_id, :provider_key, :operation, :idempotency_key_hash,
                    :remote_id, :request_hash, :response_metadata_json, :state)'
            );
            $transaction->execute([
                ':envelope_id' => $envelopeId,
                ':provider_key' => $providerResult['provider_key'],
                ':operation' => 'start',
                ':idempotency_key_hash' => hash('sha256', $idempotencyKey),
                ':remote_id' => $providerResult['operation_id'],
                ':request_hash' => $requestHash,
                ':response_metadata_json' => $this->jsonEncode(['simulation_only' => true]),
                ':state' => 'pending',
            ]);
            $this->appendEvent($envelopeId, null, 'signing.started', 'provider', $actorUserId, [
                'provider_key' => $providerResult['provider_key'],
                'provider_operation_id' => $providerResult['operation_id'],
                'simulation_only' => true,
            ]);
            $response = $this->statusResponse($envelopeId);
            $response['provider'] = $providerResult;
            $this->storeIdempotent('start_signing', $idempotencyKey, $requestHash, $envelopeId, $response);
            $this->pdo->commit();
            return $response;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * @return array<string,mixed>|null
     */
    public function getStatus(int $envelopeId): ?array
    {
        if ($envelopeId <= 0) {
            return null;
        }
        $statement = $this->pdo->prepare(
            'SELECT id, public_id, source_type, source_id, document_media_id,
                    document_name, mime_type, document_size, content_sha256,
                    snapshot_version, profile, provider_key, provider_operation_id,
                    state, locale, expires_at, created_at, updated_at, signed_at,
                    cancelled_at, retention_until, legal_hold
             FROM mod_signatures_envelopes WHERE id = :id LIMIT 1'
        );
        $statement->execute([':id' => $envelopeId]);
        $envelope = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($envelope)) {
            return null;
        }

        $signers = $this->pdo->prepare(
            'SELECT public_id, signer_order, role, name, email, phone, client_ref,
                    prospect_ref, staff_user_id, auth_method, state, provider_signer_id,
                    first_viewed_at, consent_at, signed_at, rejected_at, rejection_reason
             FROM mod_signatures_signers WHERE envelope_id = :envelope_id
             ORDER BY signer_order ASC, id ASC'
        );
        $signers->execute([':envelope_id' => $envelopeId]);
        $signerRows = $signers->fetchAll(PDO::FETCH_ASSOC);

        return [
            'contract_version' => self::CONTRACT_VERSION,
            'envelope' => [
                'id' => (int) $envelope['id'],
                'public_id' => (string) $envelope['public_id'],
                'source_type' => (string) $envelope['source_type'],
                'source_id' => (string) $envelope['source_id'],
                'state' => (string) $envelope['state'],
                'profile' => (string) $envelope['profile'],
                'provider_key' => $this->nullableString($envelope['provider_key'] ?? null),
                'provider_operation_id' => $this->nullableString($envelope['provider_operation_id'] ?? null),
                'document' => [
                    'media_id' => (int) ($envelope['document_media_id'] ?? 0),
                    'name' => (string) $envelope['document_name'],
                    'mime_type' => (string) $envelope['mime_type'],
                    'size' => (int) $envelope['document_size'],
                    'content_sha256' => (string) $envelope['content_sha256'],
                    'snapshot_version' => (string) $envelope['snapshot_version'],
                ],
                'expires_at' => $this->nullableString($envelope['expires_at'] ?? null),
                'created_at' => $this->nullableString($envelope['created_at'] ?? null),
                'updated_at' => $this->nullableString($envelope['updated_at'] ?? null),
                'signed_at' => $this->nullableString($envelope['signed_at'] ?? null),
                'cancelled_at' => $this->nullableString($envelope['cancelled_at'] ?? null),
                'retention_until' => $this->nullableString($envelope['retention_until'] ?? null),
                'legal_hold' => (int) $envelope['legal_hold'] === 1,
            ],
            'signers' => array_map(fn (array $row): array => [
                'public_id' => (string) $row['public_id'],
                'order' => (int) $row['signer_order'],
                'role' => $this->nullableString($row['role'] ?? null),
                'name' => (string) $row['name'],
                'email' => $this->nullableString($row['email'] ?? null),
                'phone' => $this->nullableString($row['phone'] ?? null),
                'client_ref' => $this->nullableString($row['client_ref'] ?? null),
                'prospect_ref' => $this->nullableString($row['prospect_ref'] ?? null),
                'staff_user_id' => $row['staff_user_id'] !== null ? (int) $row['staff_user_id'] : null,
                'auth_method' => $this->nullableString($row['auth_method'] ?? null),
                'state' => (string) $row['state'],
                'provider_signer_id' => $this->nullableString($row['provider_signer_id'] ?? null),
                'first_viewed_at' => $this->nullableString($row['first_viewed_at'] ?? null),
                'consent_at' => $this->nullableString($row['consent_at'] ?? null),
                'signed_at' => $this->nullableString($row['signed_at'] ?? null),
                'rejected_at' => $this->nullableString($row['rejected_at'] ?? null),
                'rejection_reason' => $this->nullableString($row['rejection_reason'] ?? null),
            ], is_array($signerRows) ? $signerRows : []),
        ];
    }

    /**
     * Simula el callback de finalización del proveedor sin abrir una superficie pública.
     * Solo lo usarán pruebas y el futuro adaptador de sandbox.
     *
     * @return array<string,mixed>
     */
    public function simulateProviderCompletion(int $envelopeId, ?int $actorUserId = null): array
    {
        $envelope = $this->loadEnvelope($envelopeId);
        if ((string) ($envelope['state'] ?? '') !== 'pending') {
            throw new InvalidArgumentException('Solo se puede completar un envelope pending.');
        }
        $event = $this->provider->completedEvent();
        $this->pdo->beginTransaction();
        try {
            $update = $this->pdo->prepare(
                'UPDATE mod_signatures_envelopes
                 SET state = :state, signed_at = CURRENT_TIMESTAMP
                 WHERE id = :id AND state = \'pending\''
            );
            $update->execute([':state' => $event['state'], ':id' => $envelopeId]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('El envelope cambió antes de completarse.');
            }
            $signerUpdate = $this->pdo->prepare(
                'UPDATE mod_signatures_signers
                 SET state = \'signed\', consent_at = CURRENT_TIMESTAMP, signed_at = CURRENT_TIMESTAMP
                 WHERE envelope_id = :envelope_id AND state NOT IN (\'rejected\', \'cancelled\')'
            );
            $signerUpdate->execute([':envelope_id' => $envelopeId]);
            $this->appendEvent($envelopeId, null, $event['event_type'], 'provider', $actorUserId, [
                'provider_key' => FirmasDigitalesSimulatedProvider::KEY,
                'simulation_only' => true,
            ]);
            $response = $this->statusResponse($envelopeId);
            $this->pdo->commit();
            return $response;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * @return array<string,mixed>
     */
    public function validateSignature(int $envelopeId, string $policyVersion = 'simulated-1'): array
    {
        $envelope = $this->loadEnvelope($envelopeId);
        if (!in_array((string) ($envelope['state'] ?? ''), ['signed', 'valid', 'invalid', 'indeterminate'], true)) {
            throw new InvalidArgumentException('Solo se puede validar un envelope firmado.');
        }
        $storedHash = (string) ($envelope['document']['content_sha256'] ?? '');
        $current = $this->resolveMediaSnapshot([
            'document_media_id' => (int) ($envelope['document']['media_id'] ?? 0),
        ]);
        $mediaReadable = $current['sha256'] !== null;
        $hashMatches = $mediaReadable && hash_equals($storedHash, (string) $current['sha256']);
        $status = !$mediaReadable ? 'indeterminate' : ($hashMatches ? 'indeterminate' : 'invalid');
        $reasons = $status === 'invalid'
            ? ['document_snapshot_hash_mismatch']
            : ['simulated_provider_has_no_cryptographic_signature', 'certificate_chain_unavailable'];

        $checks = [
            ['name' => 'document_media_present', 'status' => $mediaReadable ? 'passed' : 'indeterminate'],
            ['name' => 'document_hash_matches_snapshot', 'status' => !$mediaReadable ? 'indeterminate' : ($hashMatches ? 'passed' : 'failed')],
            ['name' => 'cryptographic_signature', 'status' => 'not_performed'],
            ['name' => 'certificate_chain', 'status' => 'not_performed'],
        ];
        $statement = $this->pdo->prepare(
            'INSERT INTO mod_signatures_validations (
                envelope_id, status, qualification, provider_validation, policy_version,
                technical_checks_json, reasons_json, validator_key
            ) VALUES (:envelope_id, :status, :qualification, :provider_validation,
                :policy_version, :technical_checks_json, :reasons_json, :validator_key)'
        );
        $statement->execute([
            ':envelope_id' => $envelopeId,
            ':status' => $status,
            ':qualification' => 'simple',
            ':provider_validation' => 'local',
            ':policy_version' => $this->requiredString($policyVersion, 'policy_version'),
            ':technical_checks_json' => $this->jsonEncode($checks),
            ':reasons_json' => $this->jsonEncode($reasons),
            ':validator_key' => FirmasDigitalesSimulatedProvider::KEY,
        ]);
        $validationId = (int) $this->pdo->lastInsertId();

        $newState = $status === 'invalid' ? 'invalid' : 'indeterminate';
        $update = $this->pdo->prepare('UPDATE mod_signatures_envelopes SET state = :state WHERE id = :id');
        $update->execute([':state' => $newState, ':id' => $envelopeId]);
        return [
            'id' => $validationId,
            'envelope_id' => $envelopeId,
            'status' => $status,
            'qualification' => 'simple',
            'provider_validation' => 'local',
            'policy_version' => $policyVersion,
            'technical_checks' => $checks,
            'reasons' => $reasons,
            'validated_at' => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function getEvidencePackage(int $envelopeId, ?int $actorUserId = null): array
    {
        $envelope = $this->loadEnvelope($envelopeId);
        if (!in_array((string) ($envelope['state'] ?? ''), ['signed', 'valid', 'invalid', 'indeterminate'], true)) {
            throw new InvalidArgumentException('Solo se pueden generar evidencias de una operación completada.');
        }
        $existing = $this->pdo->prepare(
            'SELECT id, package_media_id, manifest_json, package_sha256, created_at
             FROM mod_signatures_evidence_packages
             WHERE envelope_id = :envelope_id AND package_version = :package_version LIMIT 1'
        );
        $existing->execute([':envelope_id' => $envelopeId, ':package_version' => '1']);
        $existingRow = $existing->fetch(PDO::FETCH_ASSOC);
        if (is_array($existingRow)) {
            return $this->evidenceResponse($existingRow, $envelopeId);
        }

        $validation = $this->latestValidation($envelopeId);
        $events = $this->events($envelopeId);
        $manifest = [
            'contract_version' => self::CONTRACT_VERSION,
            'simulation_only' => true,
            'envelope' => $this->statusResponse($envelopeId),
            'validation' => $validation,
            'events' => $events,
            'evidence_policy' => [
                'no_private_keys' => true,
                'no_reusable_tokens' => true,
                'legacy_or_simulated_signature_not_qualified' => true,
            ],
        ];
        $manifestJson = $this->jsonEncode($manifest);
        $packageHash = hash('sha256', $manifestJson);
        $packageMediaId = $this->createEvidenceMedia($envelope, $manifestJson, $actorUserId);

        $statement = $this->pdo->prepare(
            'INSERT INTO mod_signatures_evidence_packages (
                envelope_id, package_version, original_media_id, final_media_id,
                validation_id, package_media_id, manifest_json, package_sha256,
                created_by_user_id
            ) VALUES (:envelope_id, :package_version, :original_media_id, :final_media_id,
                :validation_id, :package_media_id, :manifest_json, :package_sha256,
                :created_by_user_id)'
        );
        $statement->execute([
            ':envelope_id' => $envelopeId,
            ':package_version' => '1',
            ':original_media_id' => (int) ($envelope['document']['media_id'] ?? 0) ?: null,
            ':final_media_id' => (int) ($envelope['document']['media_id'] ?? 0) ?: null,
            ':validation_id' => $validation !== null ? (int) ($validation['id'] ?? 0) : null,
            ':package_media_id' => $packageMediaId,
            ':manifest_json' => $manifestJson,
            ':package_sha256' => $packageHash,
            ':created_by_user_id' => $actorUserId !== null && $actorUserId > 0 ? $actorUserId : null,
        ]);
        return [
            'id' => (int) $this->pdo->lastInsertId(),
            'envelope_id' => $envelopeId,
            'package_version' => '1',
            'package_media_id' => $packageMediaId,
            'package_sha256' => $packageHash,
            'manifest' => $manifest,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function cancelEnvelope(int $envelopeId, string $reason, ?int $actorUserId = null): array
    {
        $reason = $this->requiredString($reason, 'reason');
        $envelope = $this->loadEnvelope($envelopeId);
        if (!in_array((string) ($envelope['state'] ?? ''), ['draft', 'pending', 'viewed', 'partially_signed'], true)) {
            throw new InvalidArgumentException('El envelope no puede cancelarse en su estado actual.');
        }
        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                'UPDATE mod_signatures_envelopes
                 SET state = \'cancelled\', cancelled_at = CURRENT_TIMESTAMP
                 WHERE id = :id'
            );
            $statement->execute([':id' => $envelopeId]);
            $signerUpdate = $this->pdo->prepare(
                'UPDATE mod_signatures_signers
                 SET state = \'cancelled\'
                 WHERE envelope_id = :envelope_id AND state NOT IN (\'signed\', \'rejected\', \'cancelled\')'
            );
            $signerUpdate->execute([':envelope_id' => $envelopeId]);
            $this->appendEvent($envelopeId, null, 'envelope.cancelled', 'local', $actorUserId, [
                'reason' => mb_substr($reason, 0, 500, 'UTF-8'),
            ]);
            $response = $this->statusResponse($envelopeId);
            $this->pdo->commit();
            return $response;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * @return array<string,mixed>
     */
    private function loadEnvelope(int $envelopeId): array
    {
        $status = $this->getStatus($envelopeId);
        if ($status === null) {
            throw new InvalidArgumentException('Envelope no encontrado.');
        }
        return $status['envelope'];
    }

    /** @return array<string,mixed> */
    private function statusResponse(int $envelopeId): array
    {
        $status = $this->getStatus($envelopeId);
        if ($status === null) {
            throw new RuntimeException('Envelope no encontrado.');
        }
        return $status;
    }

    /**
     * @param array<string,mixed> $input
     * @return array{media_id:int,name:string,mime_type:string,size:int,sha256:string}
     */
    private function resolveMediaSnapshot(array $input): array
    {
        $mediaId = (int) ($input['document_media_id'] ?? 0);
        if ($mediaId <= 0) {
            throw new InvalidArgumentException('La primera implementación exige document_media_id.');
        }
        $statement = $this->pdo->prepare(
            'SELECT id, original_name, mime_type, size, path
             FROM core_media WHERE id = :id LIMIT 1'
        );
        $statement->execute([':id' => $mediaId]);
        $media = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($media)) {
            throw new InvalidArgumentException('Documento de Medios no encontrado.');
        }
        $mime = strtolower(trim((string) ($media['mime_type'] ?? '')));
        if ($mime !== 'application/pdf') {
            throw new InvalidArgumentException('La primera implementación solo admite PDF.');
        }
        $hash = $this->mediaHash((string) ($media['path'] ?? ''));
        if ($hash === null) {
            throw new RuntimeException('No se pudo calcular el hash del snapshot PDF.');
        }
        return [
            'media_id' => $mediaId,
            'name' => mb_substr((string) ($media['original_name'] ?? ('document-' . $mediaId . '.pdf')), 0, 255, 'UTF-8'),
            'mime_type' => $mime,
            'size' => max(0, (int) ($media['size'] ?? 0)),
            'sha256' => $hash,
        ];
    }

    private function mediaHash(string $relativePath): ?string
    {
        if (!function_exists('app_media')) {
            return null;
        }
        $library = app_media();
        $resolved = $library->resolveRead($relativePath, 300);
        $path = (string) ($resolved['path'] ?? '');
        if (($resolved['mode'] ?? '') !== 'path' || !is_file($path)) {
            return null;
        }
        $hash = hash_file('sha256', $path);
        return is_string($hash) ? $hash : null;
    }

    /**
     * @param mixed $raw
     * @return array<int,array<string,mixed>>
     */
    private function normalizeSigners(mixed $raw): array
    {
        if (!is_array($raw) || $raw === [] || count($raw) > self::MAX_SIGNERS) {
            throw new InvalidArgumentException('Debe existir entre 1 y 20 firmantes.');
        }
        $result = [];
        foreach (array_values($raw) as $index => $value) {
            if (!is_array($value)) {
                throw new InvalidArgumentException('Cada firmante debe ser un objeto.');
            }
            $name = $this->requiredString((string) ($value['name'] ?? ''), 'signer.name');
            $email = $this->nullableString($value['email'] ?? null);
            if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                throw new InvalidArgumentException('Email de firmante inválido.');
            }
            $result[] = [
                'order' => max(1, (int) ($value['order'] ?? ($index + 1))),
                'role' => $this->nullableString($value['role'] ?? null),
                'name' => mb_substr($name, 0, 255, 'UTF-8'),
                'email' => $email !== null ? mb_substr($email, 0, 190, 'UTF-8') : null,
                'phone' => $this->nullableString($value['phone'] ?? null),
                'client_ref' => $this->nullableString($value['client_ref'] ?? null),
                'prospect_ref' => $this->nullableString($value['prospect_ref'] ?? null),
                'staff_user_id' => (int) ($value['staff_user_id'] ?? 0) > 0 ? (int) $value['staff_user_id'] : null,
                'auth_method' => $this->nullableString($value['auth_method'] ?? 'email_link'),
                'auth_policy' => is_array($value['auth_policy'] ?? null) ? $value['auth_policy'] : [],
            ];
        }
        return $result;
    }

    private function normalizeDate(mixed $value): ?string
    {
        $value = $this->nullableString($value);
        if ($value === null) {
            return null;
        }
        $timestamp = strtotime($value);
        if ($timestamp === false) {
            throw new InvalidArgumentException('expires_at no es una fecha válida.');
        }
        return date('Y-m-d H:i:s', $timestamp);
    }

    private function validatedIdentifier(string $value, string $field, int $maxLength): string
    {
        $value = trim($value);
        if ($value === '' || strlen($value) > $maxLength || preg_match('/^[a-z0-9_.-]+$/i', $value) !== 1) {
            throw new InvalidArgumentException($field . ' no es válido.');
        }
        return $value;
    }

    private function requiredString(string $value, string $field): string
    {
        $value = trim($value);
        if ($value === '') {
            throw new InvalidArgumentException($field . ' es obligatorio.');
        }
        return $value;
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));
        return $value === '' ? null : $value;
    }

    /** @param mixed $value */
    private function jsonObject(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_array($value)) {
            throw new InvalidArgumentException('La configuración debe ser un objeto JSON.');
        }
        return $this->jsonEncode($value);
    }

    /** @param mixed $value */
    private function jsonEncode(mixed $value): string
    {
        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        return is_string($encoded) ? $encoded : '{}';
    }

    /** @param array<string,mixed> $value */
    private function hashJson(array $value): string
    {
        return hash('sha256', $this->jsonEncode($value));
    }

    private function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    /** @return array<string,mixed>|null */
    private function findIdempotent(string $operation, string $key, string $requestHash): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT request_hash, response_json FROM mod_signatures_idempotency
             WHERE operation = :operation AND idempotency_key_hash = :key_hash LIMIT 1'
        );
        $statement->execute([
            ':operation' => $operation,
            ':key_hash' => hash('sha256', $key),
        ]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }
        if ((string) ($row['request_hash'] ?? '') !== $requestHash) {
            throw new RuntimeException('La clave de idempotencia se reutilizó con otra petición.');
        }
        $response = json_decode((string) ($row['response_json'] ?? ''), true);
        return is_array($response) ? $response : null;
    }

    /** @param array<string,mixed> $response */
    private function storeIdempotent(string $operation, string $key, string $requestHash, int $envelopeId, array $response): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO mod_signatures_idempotency
                (operation, idempotency_key_hash, request_hash, envelope_id, response_json)
             VALUES (:operation, :key_hash, :request_hash, :envelope_id, :response_json)'
        );
        $statement->execute([
            ':operation' => $operation,
            ':key_hash' => hash('sha256', $key),
            ':request_hash' => $requestHash,
            ':envelope_id' => $envelopeId,
            ':response_json' => $this->jsonEncode($response),
        ]);
    }

    /** @param array<string,mixed> $metadata */
    private function appendEvent(int $envelopeId, ?int $signerId, string $eventType, string $source, ?int $actorUserId, array $metadata): void
    {
        $previous = $this->pdo->prepare(
            'SELECT event_hash FROM mod_signatures_events
             WHERE envelope_id = :envelope_id ORDER BY id DESC LIMIT 1'
        );
        $previous->execute([':envelope_id' => $envelopeId]);
        $previousHash = $this->nullableString($previous->fetchColumn());
        $payload = $this->jsonEncode($metadata);
        $eventHash = hash('sha256', ($previousHash ?? '') . '|' . $eventType . '|' . $payload . '|' . microtime(true));
        $dedupeKey = hash('sha256', 'local|' . $envelopeId . '|' . $eventType . '|' . $eventHash);
        $statement = $this->pdo->prepare(
            'INSERT INTO mod_signatures_events (
                envelope_id, signer_id, event_type, event_source, dedupe_key,
                previous_event_hash, event_hash, payload_json, actor_type, actor_user_id,
                occurred_at
            ) VALUES (:envelope_id, :signer_id, :event_type, :event_source, :dedupe_key,
                :previous_event_hash, :event_hash, :payload_json, :actor_type, :actor_user_id,
                CURRENT_TIMESTAMP)'
        );
        $statement->execute([
            ':envelope_id' => $envelopeId,
            ':signer_id' => $signerId,
            ':event_type' => $eventType,
            ':event_source' => $source,
            ':dedupe_key' => $dedupeKey,
            ':previous_event_hash' => $previousHash,
            ':event_hash' => $eventHash,
            ':payload_json' => $payload,
            ':actor_type' => $source === 'provider' ? 'provider' : 'staff',
            ':actor_user_id' => $actorUserId,
        ]);
    }

    /** @return array<int,array<string,mixed>> */
    private function events(int $envelopeId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT event_type, event_source, dedupe_key, previous_event_hash,
                    event_hash, payload_json, actor_type, actor_user_id, occurred_at, received_at
             FROM mod_signatures_events WHERE envelope_id = :envelope_id ORDER BY id ASC'
        );
        $statement->execute([':envelope_id' => $envelopeId]);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        return array_map(function (array $row): array {
            $payload = json_decode((string) ($row['payload_json'] ?? ''), true);
            return [
                'event_type' => (string) $row['event_type'],
                'event_source' => (string) $row['event_source'],
                'dedupe_key' => (string) $row['dedupe_key'],
                'previous_event_hash' => $this->nullableString($row['previous_event_hash'] ?? null),
                'event_hash' => (string) $row['event_hash'],
                'metadata' => is_array($payload) ? $payload : [],
                'actor_type' => $this->nullableString($row['actor_type'] ?? null),
                'actor_user_id' => $row['actor_user_id'] !== null ? (int) $row['actor_user_id'] : null,
                'occurred_at' => $this->nullableString($row['occurred_at'] ?? null),
                'received_at' => $this->nullableString($row['received_at'] ?? null),
            ];
        }, is_array($rows) ? $rows : []);
    }

    /** @return array<string,mixed>|null */
    private function latestValidation(int $envelopeId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, status, qualification, provider_validation, policy_version,
                    technical_checks_json, reasons_json, validated_at
             FROM mod_signatures_validations WHERE envelope_id = :envelope_id
             ORDER BY id DESC LIMIT 1'
        );
        $statement->execute([':envelope_id' => $envelopeId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }
        return [
            'id' => (int) $row['id'],
            'status' => (string) $row['status'],
            'qualification' => (string) $row['qualification'],
            'provider_validation' => (string) $row['provider_validation'],
            'policy_version' => (string) $row['policy_version'],
            'technical_checks' => $this->decodeArray($row['technical_checks_json'] ?? null),
            'reasons' => $this->decodeArray($row['reasons_json'] ?? null),
            'validated_at' => $this->nullableString($row['validated_at'] ?? null),
        ];
    }

    private function createEvidenceMedia(array $envelope, string $manifestJson, ?int $actorUserId): ?int
    {
        if (!class_exists('ZipArchive') || !function_exists('app_media')) {
            return null;
        }
        $temporary = tempnam(sys_get_temp_dir(), 'sig_evidence_');
        if (!is_string($temporary) || $temporary === '') {
            return null;
        }
        @unlink($temporary);
        $directory = $temporary . '_dir';
        if (!mkdir($directory, 0700, true)) {
            return null;
        }
        $zipPath = $directory . '/evidence.zip';
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @rmdir($directory);
            return null;
        }
        $zip->addFromString('manifest.json', $manifestJson);
        $zip->close();

        $library = app_media();
        $uploadedBy = $actorUserId !== null && $actorUserId > 0 ? $actorUserId : 0;
        if ($uploadedBy <= 0) {
            @unlink($zipPath);
            @rmdir($directory);
            return null;
        }
        $result = $library->upload([
            'tmp_name' => $zipPath,
            'name' => 'firma_evidencias_' . (string) ($envelope['public_id'] ?? 'envelope') . '.zip',
            'error' => UPLOAD_ERR_OK,
            'size' => filesize($zipPath) ?: 0,
        ], [
            'uploaded_by' => $uploadedBy,
            'entity_type' => 'signature_envelope',
            'entity_id' => (int) ($envelope['id'] ?? 0),
            'access_scope' => 'owner_admin',
            'allow_local_tmp' => true,
            'max_size' => 15 * 1024 * 1024,
        ]);
        @unlink($zipPath);
        @rmdir($directory);
        $mediaId = (int) (($result['media']['id'] ?? 0));
        return ($result['ok'] ?? false) && $mediaId > 0 ? $mediaId : null;
    }

    /** @param array<string,mixed> $row */
    private function evidenceResponse(array $row, int $envelopeId): array
    {
        $manifest = json_decode((string) ($row['manifest_json'] ?? ''), true);
        return [
            'id' => (int) ($row['id'] ?? 0),
            'envelope_id' => $envelopeId,
            'package_version' => '1',
            'package_media_id' => $row['package_media_id'] !== null ? (int) $row['package_media_id'] : null,
            'package_sha256' => (string) ($row['package_sha256'] ?? ''),
            'manifest' => is_array($manifest) ? $manifest : [],
            'created_at' => $this->nullableString($row['created_at'] ?? null),
        ];
    }

    /** @return array<int,mixed> */
    private function decodeArray(mixed $value): array
    {
        $decoded = json_decode((string) ($value ?? ''), true);
        return is_array($decoded) ? $decoded : [];
    }
}
