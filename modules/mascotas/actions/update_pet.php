<?php
require_once __DIR__ . '/_guard.php';
$guard = mascotas_action_bootstrap(__FILE__, ['clientes_peludos_expediente.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
header('Content-Type: application/json; charset=utf-8');
ob_start();
$petId = (int) ($_POST['pet_id'] ?? 0);
$clientId = (int) ($_POST['client_id'] ?? 0);
$petName = trim((string) ($_POST['pet_name'] ?? ''));
$breed = trim((string) ($_POST['breed'] ?? ''));
$ageYears = (int) ($_POST['age_years'] ?? 0);
$status = strtolower(trim((string) ($_POST['status'] ?? 'activo')));
$coatType = trim((string) ($_POST['coat_type'] ?? ''));
$temperamentTag = trim((string) ($_POST['temperament_tag'] ?? ''));
$lastService = trim((string) ($_POST['last_service'] ?? ''));
$medicalAlert = trim((string) ($_POST['medical_alert'] ?? ''));
$medicalSeverity = strtolower(trim((string) ($_POST['medical_severity'] ?? '')));

if (!in_array($medicalSeverity, ['alta', 'media', 'baja'], true)) {
    $medicalSeverity = '';
}

if ($medicalSeverity !== '') {
    $detail = $medicalAlert !== '' ? $medicalAlert : 'Severidad de alerta';
    $medicalAlert = '[' . $medicalSeverity . '] ' . $detail;
} else {
    $medicalAlert = null; // Ensure it's null if no severity is selected
}

if ($petId <= 0 || $petName === '') {
    $result = ['ok' => false, 'error' => 'ID de animal y nombre son obligatorios.'];
    ob_end_clean(); echo json_encode($result, JSON_UNESCAPED_UNICODE); exit;
}
if ($clientId <= 0) {
    $result = ['ok' => false, 'error' => 'Debes seleccionar un cliente del CRM.'];
    ob_end_clean(); echo json_encode($result, JSON_UNESCAPED_UNICODE); exit;
}
if (!in_array($status, ['activo', 'inactivo', 'en_tratamiento'], true)) {
    $validCustom = false;
    try {
        $csStmt = $pdo->query("SELECT name FROM mod_clientes_peludos_states");
        if ($csStmt) {
            foreach ($csStmt->fetchAll(PDO::FETCH_COLUMN) as $_csName) {
                if (strtolower(str_replace(' ', '_', (string) $_csName)) === $status) {
                    $validCustom = true;
                    break;
                }
            }
        }
    } catch (Throwable $_e) {}
    if (!$validCustom) {
        $status = 'activo';
    }
}
if ($ageYears < 0) {
    $ageYears = 0;
}

try {
    $cStmt = $pdo->prepare('SELECT name, phone, address FROM clients WHERE id = :id LIMIT 1');
    $cStmt->execute([':id' => $clientId]);
    $coreClient = $cStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$coreClient) {
        $result = ['ok' => false, 'error' => 'El cliente seleccionado no existe en el CRM.'];
        ob_end_clean(); echo json_encode($result, JSON_UNESCAPED_UNICODE); exit;
    }

    $stmt = $pdo->prepare("UPDATE mod_clientes_peludos_pets SET
        client_id = :client_id,
        pet_name = :pet_name,
        breed = :breed,
        age_years = :age_years,
        owner_name = :owner_name,
        owner_phone = :owner_phone,
        owner_address = :owner_address,
        status = :status,
        coat_type = :coat_type,
        temperament_tag = :temperament_tag,
        last_service = :last_service,
        medical_alert = :medical_alert,
        updated_at = CURRENT_TIMESTAMP
        WHERE id = :id");
    $stmt->execute([
        ':id' => $petId,
        ':client_id' => $clientId,
        ':pet_name' => mb_substr($petName, 0, 120),
        ':breed' => $breed !== '' ? mb_substr($breed, 0, 120) : null,
        ':age_years' => $ageYears,
        ':owner_name' => mb_substr(trim((string) ($coreClient['name'] ?? '')), 0, 160),
        ':owner_phone' => ($coreClient['phone'] ?? null) !== null ? mb_substr(trim((string) $coreClient['phone']), 0, 40) : null,
        ':owner_address' => ($coreClient['address'] ?? null) !== null ? mb_substr(trim((string) $coreClient['address']), 0, 255) : null,
        ':status' => $status,
        ':coat_type' => $coatType !== '' ? mb_substr($coatType, 0, 80) : null,
        ':temperament_tag' => $temperamentTag !== '' ? mb_substr($temperamentTag, 0, 80) : null,
        ':last_service' => $lastService !== '' ? mb_substr($lastService, 0, 160) : null,
        ':medical_alert' => $medicalAlert,
    ]);

    $result = ['ok' => true, 'message' => 'Ficha actualizada correctamente.', 'redirect' => 'router.php?view=clientes_peludos_expediente&id=' . $petId];
    ob_end_clean(); echo json_encode($result, JSON_UNESCAPED_UNICODE); exit;
} catch (Throwable $e) {
    error_log('clientes_peludos update_pet error: ' . $e->getMessage());
    $result = ['ok' => false, 'error' => 'No se pudo actualizar la ficha: ' . $e->getMessage()];
    ob_end_clean(); echo json_encode($result, JSON_UNESCAPED_UNICODE); exit;
}
