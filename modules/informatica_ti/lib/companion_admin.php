<?php

declare(strict_types=1);

/**
 * Genera un pairing descargable y, opcionalmente, revoca el companion activo.
 * Nunca devuelve ni persiste el token permanente del dispositivo.
 */
function it_companion_issue_pairing(PDO $pdo, int $clientId, int $assetId, ?int $createdBy, bool $rotateActive = false): array
{
    if ($clientId <= 0 || $assetId <= 0) {
        throw new InvalidArgumentException('Cliente y activo son obligatorios.');
    }

    $assetStmt = $pdo->prepare(
        'SELECT a.id, a.client_id, a.asset_name, a.status, c.name AS client_name
         FROM mod_it_assets a
         INNER JOIN clients c ON c.id = a.client_id
         WHERE a.id = :asset_id AND a.client_id = :client_id
         LIMIT 1'
    );
    $assetStmt->execute([':asset_id' => $assetId, ':client_id' => $clientId]);
    $asset = $assetStmt->fetch(PDO::FETCH_ASSOC);
    if (!is_array($asset)) {
        throw new RuntimeException('Activo no encontrado para el cliente indicado.');
    }
    if (strtolower((string) ($asset['status'] ?? '')) === 'baja') {
        throw new RuntimeException('No se puede emparejar un activo dado de baja.');
    }

    $deviceStmt = $pdo->prepare(
        'SELECT id, status FROM mod_it_companion_devices WHERE asset_id = :asset_id LIMIT 1'
    );
    $deviceStmt->execute([':asset_id' => $assetId]);
    $device = $deviceStmt->fetch(PDO::FETCH_ASSOC);
    if (is_array($device) && strtolower((string) ($device['status'] ?? '')) === 'active') {
        if (!$rotateActive) {
            throw new RuntimeException('Este activo ya tiene un companion activo. Usa rotar para sustituir su token.');
        }
    }
    if (is_array($device) && strtolower((string) ($device['status'] ?? '')) !== 'active'
        && strtolower((string) ($device['status'] ?? '')) !== 'revoked') {
        throw new RuntimeException('El estado actual del companion no permite generar pairing.');
    }

    $pairingCode = 'NXPAIR-' . strtoupper(rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '='));
    $pairingHash = hash('sha256', $pairingCode);
    $expiresAt = (new DateTimeImmutable('now'))->modify('+15 minutes');

    $pdo->beginTransaction();
    try {
        if (is_array($device) && strtolower((string) ($device['status'] ?? '')) === 'active' && $rotateActive) {
            $revoke = $pdo->prepare(
                'UPDATE mod_it_companion_devices
                 SET status = :revoked, revoked_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
                 WHERE id = :id AND status = :active'
            );
            $revoke->execute([
                ':revoked' => 'revoked',
                ':id' => (int) $device['id'],
                ':active' => 'active',
            ]);
        }

        $invalidate = $pdo->prepare(
            'DELETE FROM mod_it_companion_pairings WHERE asset_id = :asset_id AND used_at IS NULL'
        );
        $invalidate->execute([':asset_id' => $assetId]);

        $insert = $pdo->prepare(
            'INSERT INTO mod_it_companion_pairings
             (client_id, asset_id, pairing_hash, expires_at, created_by, created_at)
             VALUES (:client_id, :asset_id, :pairing_hash, :expires_at, :created_by, CURRENT_TIMESTAMP)'
        );
        $insert->execute([
            ':client_id' => $clientId,
            ':asset_id' => $assetId,
            ':pairing_hash' => $pairingHash,
            ':expires_at' => $expiresAt->format('Y-m-d H:i:s'),
            ':created_by' => $createdBy !== null && $createdBy > 0 ? $createdBy : null,
        ]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $apiUrl = app_absolute_url('api/v1/companion/modules/informatica_ti', $pdo);
    $safeAssetName = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) ($asset['asset_name'] ?? 'activo')) ?: 'activo';
    $filename = 'nexgestion-companion-' . $safeAssetName . '.ini';
    $settings = "[server]\n"
        . "# Pairing de un solo uso. Caduca: " . $expiresAt->format(DateTimeInterface::ATOM) . "\n"
        . "api_url = " . $apiUrl . "\n"
        . "pairing_code = " . $pairingCode . "\n\n"
        . "[agent]\n"
        . "report_interval = 60\n"
        . "heartbeat_interval = 30\n"
        . "inventory_interval = 3600\n"
        . "debug = false\n";

    return ['filename' => $filename, 'settings' => $settings];
}
