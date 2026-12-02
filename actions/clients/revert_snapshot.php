<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../src/Audit/entity_snapshots.php';

$snapshotId = (int) ($_POST['snapshot_id'] ?? 0);
$clientId = (int) ($_POST['client_id'] ?? 0);
if ($snapshotId <= 0 || $clientId <= 0) {
    return ['ok' => false, 'error' => 'Snapshot inválido.'];
}

try {
    entity_snapshots_ensure_table($pdo);
    $stmt = $pdo->prepare('SELECT payload_json FROM core_entity_snapshots WHERE id = :id AND entity_type = :entity_type AND entity_id = :entity_id LIMIT 1');
    $stmt->execute([':id' => $snapshotId, ':entity_type' => 'client', ':entity_id' => $clientId]);
    $payload = json_decode((string) ($stmt->fetchColumn() ?: ''), true);
    if (!is_array($payload) || !is_array($payload['row'] ?? null)) {
        return ['ok' => false, 'error' => 'Snapshot no encontrado.'];
    }
    $row = $payload['row'];
    $repIds = isset($payload['representative_ids']) && is_array($payload['representative_ids']) ? array_values(array_filter(array_map('intval', $payload['representative_ids']), static fn (int $v): bool => $v > 0)) : [];

    $pdo->beginTransaction();
    $upd = $pdo->prepare("
        UPDATE clients SET
            name = :name, client_type = :client_type, lifecycle_stage = :lifecycle_stage, dni = :dni,
            address = :address, zip_code = :zip_code, city = :city, province = :province,
            phone = :phone, email = :email
        WHERE id = :id
    ");
    $upd->execute([
        ':id' => $clientId,
        ':name' => (string) ($row['name'] ?? ''),
        ':client_type' => (string) ($row['client_type'] ?? 'persona'),
        ':lifecycle_stage' => (string) ($row['lifecycle_stage'] ?? 'cliente'),
        ':dni' => ($row['dni'] ?? null) !== '' ? ($row['dni'] ?? null) : null,
        ':address' => ($row['address'] ?? null) !== '' ? ($row['address'] ?? null) : null,
        ':zip_code' => ($row['zip_code'] ?? null) !== '' ? ($row['zip_code'] ?? null) : null,
        ':city' => ($row['city'] ?? null) !== '' ? ($row['city'] ?? null) : null,
        ':province' => ($row['province'] ?? null) !== '' ? ($row['province'] ?? null) : null,
        ':phone' => ($row['phone'] ?? null) !== '' ? ($row['phone'] ?? null) : null,
        ':email' => ($row['email'] ?? null) !== '' ? ($row['email'] ?? null) : null,
    ]);
    $pdo->prepare('DELETE FROM client_representatives WHERE company_client_id = :id')->execute([':id' => $clientId]);
    if (($row['client_type'] ?? 'persona') === 'empresa' && !empty($repIds)) {
        $ins = $pdo->prepare('INSERT INTO client_representatives (company_client_id, representative_client_id) VALUES (:company_client_id, :representative_client_id)');
        foreach ($repIds as $repId) {
            $ins->execute([':company_client_id' => $clientId, ':representative_client_id' => $repId]);
        }
    }
    $pdo->commit();
    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'error' => 'No se pudo revertir snapshot.'];
}

