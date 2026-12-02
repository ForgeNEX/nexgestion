<?php
require_once __DIR__ . '/_guard.php';
$guard = mascotas_action_bootstrap(__FILE__, ['clientes_peludos_panel.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
header('Content-Type: application/json; charset=utf-8');
ob_start();

$result = ['ok' => false, 'error' => null, 'message' => null];

try {
    /** @var PDO $pdo */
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
        $severityTextMap = [
            'alta' => 'Severidad Alta (Rojo)',
            'media' => 'Severidad Media (Naranja)',
            'baja' => 'Severidad Baja (Amarillo)',
        ];
        $detail = $medicalAlert !== '' ? $medicalAlert : ($severityTextMap[$medicalSeverity] ?? 'Severidad de alerta');
        $medicalAlert = '[' . $medicalSeverity . '] ' . $detail;
    }

    if ($petName === '') {
        throw new Exception('Nombre del animal es obligatorio.');
    }
    if ($clientId <= 0) {
        throw new Exception('Debes seleccionar un cliente del CRM.');
    }

    $cStmt = $pdo->prepare('SELECT name, phone, address FROM clients WHERE id = :id LIMIT 1');
    $cStmt->execute([':id' => $clientId]);
    $coreClient = $cStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$coreClient) {
        throw new Exception('El cliente seleccionado no existe en el CRM.');
    }
    // Allow standard slugs and custom states from mod_clientes_peludos_states
    $allowedStatuses = ['activo', 'inactivo', 'en_tratamiento'];
    if (!in_array($status, $allowedStatuses, true)) {
        // Check if it matches a custom state slug
        $validCustom = false;
        try {
            $csStmt = $pdo->query("SELECT name FROM mod_clientes_peludos_states");
            if ($csStmt) {
                foreach ($csStmt->fetchAll(PDO::FETCH_COLUMN) as $_csName) {
                    if (strtolower(str_replace(' ', '_', $_csName)) === $status) {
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

    $stmt = $pdo->prepare("INSERT INTO mod_clientes_peludos_pets
        (client_id, pet_name, breed, age_years, owner_name, owner_phone, owner_address, status, coat_type, temperament_tag, last_service, medical_alert, created_at, updated_at)
        VALUES
        (:client_id, :pet_name, :breed, :age_years, :owner_name, :owner_phone, :owner_address, :status, :coat_type, :temperament_tag, :last_service, :medical_alert, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");

    $bindData = [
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
        ':medical_alert' => $medicalAlert !== '' ? $medicalAlert : null,
    ];

    $executeResult = $stmt->execute($bindData);

    if (!$executeResult) {
        $errorInfo = $stmt->errorInfo();
        throw new Exception('INSERT failed: [' . $errorInfo[0] . '] ' . $errorInfo[2]);
    }

    $insertedId = (int) $pdo->lastInsertId();

    if ($insertedId <= 0) {
        error_log('clientes_peludos create_pet WARNING: lastInsertId returned ' . $insertedId . ', rows affected: ' . $stmt->rowCount());
        throw new Exception('Insert no devolvió ID válido. Verifica que la tabla mod_clientes_peludos_pets existe.');
    }

    error_log('clientes_peludos create_pet success: ID=' . $insertedId . ', petName=' . $petName . ', clientId=' . $clientId);

    $result['ok'] = true;
    $result['message'] = 'Cliente peludo registrado correctamente. (ID: ' . $insertedId . ')';

} catch (PDOException $e) {
    error_log('clientes_peludos create_pet database error: ' . $e->getMessage());
    $result['error'] = 'Error al guardar en la base de datos.';
} catch (Throwable $e) {
    error_log('clientes_peludos create_pet error: ' . $e->getMessage());
    $result['error'] = $e->getMessage();
}

ob_end_clean();
echo json_encode($result, JSON_UNESCAPED_UNICODE);
exit;
