<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../src/Audit/entity_snapshots.php';

$snapshotId = (int) ($_POST['snapshot_id'] ?? 0);
$prospectId = (int) ($_POST['prospect_id'] ?? 0);
if ($snapshotId <= 0 || $prospectId <= 0) {
    return ['ok' => false, 'error' => 'Snapshot inválido.'];
}

try {
    entity_snapshots_ensure_table($pdo);
    $stmt = $pdo->prepare('SELECT payload_json FROM core_entity_snapshots WHERE id = :id AND entity_type = :entity_type AND entity_id = :entity_id LIMIT 1');
    $stmt->execute([':id' => $snapshotId, ':entity_type' => 'prospect', ':entity_id' => $prospectId]);
    $payload = json_decode((string) ($stmt->fetchColumn() ?: ''), true);
    if (!is_array($payload) || !is_array($payload['row'] ?? null)) {
        return ['ok' => false, 'error' => 'Snapshot no encontrado.'];
    }
    $row = $payload['row'];
    $labelIds = isset($payload['label_ids']) && is_array($payload['label_ids']) ? array_values(array_filter(array_map('intval', $payload['label_ids']), static fn (int $v): bool => $v > 0)) : [];
    $clientIds = isset($payload['related_client_ids']) && is_array($payload['related_client_ids']) ? array_values(array_filter(array_map('intval', $payload['related_client_ids']), static fn (int $v): bool => $v > 0)) : [];
    $prospectIds = isset($payload['related_prospect_ids']) && is_array($payload['related_prospect_ids']) ? array_values(array_filter(array_map('intval', $payload['related_prospect_ids']), static fn (int $v): bool => $v > 0 && $v !== $prospectId)) : [];

    $pdo->beginTransaction();
    $upd = $pdo->prepare("
        UPDATE prospects SET
            name = :name, first_name = :first_name, last_name1 = :last_name1, last_name2 = :last_name2, prospect_type = :prospect_type, dni = :dni, email = :email, phone = :phone,
            address = :address, zip_code = :zip_code, city = :city, province = :province,
            source = :source, status = :status, notes = :notes
        WHERE id = :id
    ");
    $upd->execute([
        ':id' => $prospectId,
        ':name' => (string) ($row['name'] ?? ''),
        ':first_name' => ($row['first_name'] ?? null) !== '' ? ($row['first_name'] ?? null) : null,
        ':last_name1' => ($row['last_name1'] ?? null) !== '' ? ($row['last_name1'] ?? null) : null,
        ':last_name2' => ($row['last_name2'] ?? null) !== '' ? ($row['last_name2'] ?? null) : null,
        ':prospect_type' => (string) ($row['prospect_type'] ?? 'persona'),
        ':dni' => ($row['dni'] ?? null) !== '' ? ($row['dni'] ?? null) : null,
        ':email' => ($row['email'] ?? null) !== '' ? ($row['email'] ?? null) : null,
        ':phone' => ($row['phone'] ?? null) !== '' ? ($row['phone'] ?? null) : null,
        ':address' => ($row['address'] ?? null) !== '' ? ($row['address'] ?? null) : null,
        ':zip_code' => ($row['zip_code'] ?? null) !== '' ? ($row['zip_code'] ?? null) : null,
        ':city' => ($row['city'] ?? null) !== '' ? ($row['city'] ?? null) : null,
        ':province' => ($row['province'] ?? null) !== '' ? ($row['province'] ?? null) : null,
        ':source' => ($row['source'] ?? null) !== '' ? ($row['source'] ?? null) : null,
        ':status' => (string) ($row['status'] ?? 'nuevo'),
        ':notes' => ($row['notes'] ?? null) !== '' ? ($row['notes'] ?? null) : null,
    ]);

    $pdo->prepare('DELETE FROM prospect_label_assignments WHERE prospect_id = :id')->execute([':id' => $prospectId]);
    $pdo->prepare('DELETE FROM prospect_company_client_links WHERE company_prospect_id = :id')->execute([':id' => $prospectId]);
    $pdo->prepare('DELETE FROM prospect_company_prospect_links WHERE company_prospect_id = :id')->execute([':id' => $prospectId]);
    if (!empty($labelIds)) {
        $insL = $pdo->prepare('INSERT INTO prospect_label_assignments (prospect_id, label_id) VALUES (:prospect_id, :label_id)');
        foreach ($labelIds as $labelId) $insL->execute([':prospect_id' => $prospectId, ':label_id' => $labelId]);
    }
    if (!empty($clientIds)) {
        $insC = $pdo->prepare('INSERT INTO prospect_company_client_links (company_prospect_id, client_id) VALUES (:company_prospect_id, :client_id)');
        foreach ($clientIds as $clientId) $insC->execute([':company_prospect_id' => $prospectId, ':client_id' => $clientId]);
    }
    if (!empty($prospectIds)) {
        $insP = $pdo->prepare('INSERT INTO prospect_company_prospect_links (company_prospect_id, related_prospect_id) VALUES (:company_prospect_id, :related_prospect_id)');
        foreach ($prospectIds as $relatedId) $insP->execute([':company_prospect_id' => $prospectId, ':related_prospect_id' => $relatedId]);
    }
    $pdo->commit();
    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'error' => 'No se pudo revertir snapshot.'];
}
