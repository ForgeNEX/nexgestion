<?php
require_once __DIR__ . '/_guard.php';
$guard = taller_reparaciones_action_bootstrap(__FILE__, ['tr_recepcion.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/_notify.php';
require_once __DIR__ . '/../../../helpers.php';
require_once __DIR__ . '/../lib/settings.php';
require_once __DIR__ . '/../lib/vehicle_components.php';

tr_workshop_ensure_operational_schema($pdo);

$clientId = (int) ($_POST['client_id'] ?? 0);
$vehicleId = (int) ($_POST['vehicle_id'] ?? 0);
$plate = strtoupper(trim((string) ($_POST['plate'] ?? '')));
$vin = strtoupper(trim((string) ($_POST['vin'] ?? '')));
$brand = trim((string) ($_POST['brand'] ?? ''));
$model = trim((string) ($_POST['model'] ?? ''));
$modelYear = (int) ($_POST['model_year'] ?? 0);
$color = tr_vehicle_normalize_color((string) ($_POST['color'] ?? ''));
$mileage = (int) ($_POST['mileage'] ?? 0);
$reason = trim((string) ($_POST['breakdown_reason'] ?? ''));
$notes = trim((string) ($_POST['general_notes'] ?? ''));
$securityLastname = trim((string) ($_POST['security_lastname'] ?? ''));
$orderType = strtolower(trim((string) ($_POST['order_type'] ?? 'reparacion')));
$allowedOrderTypes = array_keys(tr_order_type_options());
if (!in_array($orderType, $allowedOrderTypes, true)) {
    $orderType = 'reparacion';
}
$priority = strtolower(trim((string) ($_POST['priority'] ?? 'media')));
if (!array_key_exists($priority, tr_priority_options())) {
    $priority = 'media';
}
$assignedUserId = (int) ($_POST['assigned_user_id'] ?? 0);
$promisedDeliveryRaw = trim((string) ($_POST['promised_delivery_at'] ?? ''));
$promisedDeliveryAt = $promisedDeliveryRaw !== '' ? str_replace('T', ' ', $promisedDeliveryRaw) . (strlen($promisedDeliveryRaw) === 16 ? ':00' : '') : null;
$intakeFuelLevel = strtolower(trim((string) ($_POST['intake_fuel_level'] ?? '')));
$allowedFuelLevels = array_keys(tr_fuel_level_options());
if ($intakeFuelLevel !== '' && !in_array($intakeFuelLevel, $allowedFuelLevels, true)) {
    $intakeFuelLevel = '';
}
$intakeKeyCount = max(0, (int) ($_POST['intake_key_count'] ?? 0));
$intakeWarningLights = trim((string) ($_POST['intake_warning_lights'] ?? ''));
$intakeVisibleDamage = trim((string) ($_POST['intake_visible_damage'] ?? ''));
$intakeAccessories = trim((string) ($_POST['intake_accessories'] ?? ''));
$intakeSignatureData = trim((string) ($_POST['intake_signature_data'] ?? ''));
$intakeChecklistRaw = $_POST['intake_checklist'] ?? [];
$checklistOptions = tr_intake_checklist_options();
$intakeChecklist = [];
if (is_array($intakeChecklistRaw)) {
    foreach ($checklistOptions as $checkKey => $checkLabel) {
        $intakeChecklist[$checkKey] = isset($intakeChecklistRaw[$checkKey]) && (string) $intakeChecklistRaw[$checkKey] === '1';
    }
}
$intakeChecklistJson = !empty($intakeChecklist) ? json_encode($intakeChecklist, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
$intakeSignatureStored = (strpos($intakeSignatureData, 'data:image/png;base64,') === 0 && strlen($intakeSignatureData) > 64) ? $intakeSignatureData : null;
$currentUserId = isset($current_user_id) ? (int) $current_user_id : null;

if ($clientId <= 0 || $securityLastname === '' || $reason === '') {
    return ['ok' => false, 'error' => 'Cliente, apellido de verificación y motivo de avería son obligatorios.'];
}

try {
    $isSqlite = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'sqlite';
    $pdo->exec($isSqlite
        ? 'CREATE TABLE IF NOT EXISTS mod_tr_work_order_media (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            work_order_id INTEGER NOT NULL,
            media_id INTEGER NOT NULL,
            uploaded_by_user_id INTEGER NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (work_order_id, media_id),
            FOREIGN KEY (work_order_id) REFERENCES mod_tr_work_orders(id) ON DELETE CASCADE
        )'
        : 'CREATE TABLE IF NOT EXISTS mod_tr_work_order_media (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            work_order_id INT UNSIGNED NOT NULL,
            media_id INT UNSIGNED NOT NULL,
            uploaded_by_user_id INT UNSIGNED NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_mod_tr_order_media (work_order_id, media_id),
            KEY idx_mod_tr_order_media_order (work_order_id),
            KEY idx_mod_tr_order_media_media (media_id),
            CONSTRAINT fk_mod_tr_order_media_order FOREIGN KEY (work_order_id) REFERENCES mod_tr_work_orders(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

    $clientStmt = $pdo->prepare('SELECT id FROM clients WHERE id = ? LIMIT 1');
    $clientStmt->execute([$clientId]);
    if (!$clientStmt->fetchColumn()) {
        return ['ok' => false, 'error' => 'El cliente seleccionado no existe.'];
    }

    if ($vehicleId <= 0) {
        if ($plate === '') {
            return ['ok' => false, 'error' => 'La matrícula es obligatoria al crear un vehículo.'];
        }
        $vehicleByPlate = $pdo->prepare('SELECT id, client_id FROM mod_tr_vehicles WHERE plate = ? LIMIT 1');
        $vehicleByPlate->execute([$plate]);
        $existing = $vehicleByPlate->fetch(PDO::FETCH_ASSOC);
        if ($existing) {
            $vehicleId = (int) ($existing['id'] ?? 0);
            if ((int) ($existing['client_id'] ?? 0) !== $clientId) {
                return ['ok' => false, 'error' => 'La matrícula ya existe y pertenece a otro cliente.'];
            }
        } else {
            $insVehicle = $pdo->prepare('INSERT INTO mod_tr_vehicles (client_id, plate, vin, brand, model, model_year, color, mileage) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $insVehicle->execute([
                $clientId,
                $plate,
                $vin !== '' ? $vin : null,
                $brand !== '' ? $brand : null,
                $model !== '' ? $model : null,
                $modelYear > 0 ? $modelYear : null,
                $color !== '' ? $color : null,
                $mileage > 0 ? $mileage : null,
            ]);
            $vehicleId = (int) $pdo->lastInsertId();
        }
    }

    $checkVehicle = $pdo->prepare('SELECT id, client_id FROM mod_tr_vehicles WHERE id = ? LIMIT 1');
    $checkVehicle->execute([$vehicleId]);
    $vehicleRow = $checkVehicle->fetch(PDO::FETCH_ASSOC);
    if (!$vehicleRow || (int) ($vehicleRow['client_id'] ?? 0) !== $clientId) {
        return ['ok' => false, 'error' => 'El vehículo debe pertenecer al cliente seleccionado.'];
    }

    $updateVehicleColor = $pdo->prepare('UPDATE mod_tr_vehicles SET color = ? WHERE id = ? AND client_id = ?');
    $updateVehicleColor->execute([$color, $vehicleId, $clientId]);

    if ($assignedUserId > 0) {
        $userCheck = $pdo->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
        $userCheck->execute([$assignedUserId]);
        if (!$userCheck->fetchColumn()) {
            return ['ok' => false, 'error' => 'El responsable técnico seleccionado no existe.'];
        }
    }

    $publicCode = 'TRK' . strtoupper(bin2hex(random_bytes(4)));
    $insOrder = $pdo->prepare('INSERT INTO mod_tr_work_orders (
        client_id, vehicle_id, public_code, security_lastname, status, order_type, priority,
        breakdown_reason, general_notes, assigned_user_id, promised_delivery_at,
        intake_fuel_level, intake_key_count, intake_warning_lights, intake_visible_damage,
        intake_accessories, intake_checklist_json, intake_signature_data, created_by_user_id
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $insOrder->execute([
        $clientId,
        $vehicleId,
        $publicCode,
        mb_strtolower($securityLastname, 'UTF-8'),
        'recibido',
        $orderType,
        $priority,
        $reason,
        $notes !== '' ? $notes : null,
        $assignedUserId > 0 ? $assignedUserId : null,
        $promisedDeliveryAt,
        $intakeFuelLevel !== '' ? $intakeFuelLevel : null,
        $intakeKeyCount > 0 ? $intakeKeyCount : null,
        $intakeWarningLights !== '' ? $intakeWarningLights : null,
        $intakeVisibleDamage !== '' ? $intakeVisibleDamage : null,
        $intakeAccessories !== '' ? $intakeAccessories : null,
        $intakeChecklistJson,
        $intakeSignatureStored,
        $currentUserId,
    ]);
    $orderId = (int) $pdo->lastInsertId();

    $insEvent = $pdo->prepare("INSERT INTO mod_tr_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'status', 'Vehículo recibido en taller', ?, 1, ?)");
    $insEvent->execute([$orderId, $reason, $currentUserId]);

    if ($assignedUserId > 0 || $promisedDeliveryAt !== null || $priority !== 'media') {
        $planningSummary = ['Prioridad: ' . tr_priority_label($priority)];
        if ($assignedUserId > 0) {
            $planningSummary[] = 'Responsable asignado';
        }
        if ($promisedDeliveryAt !== null) {
            $planningSummary[] = 'Entrega prevista: ' . $promisedDeliveryAt;
        }
        $eventPlanning = $pdo->prepare("INSERT INTO mod_tr_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'planning', 'Planificación inicial', ?, 0, ?)");
        $eventPlanning->execute([$orderId, implode(' · ', $planningSummary), $currentUserId]);
    }

    $uploadedMediaCount = 0;
    if ($currentUserId > 0 && isset($_FILES['intake_media'])) {
        $files = $_FILES['intake_media'];
        $names = $files['name'] ?? [];
        if (is_array($names)) {
            $fileCount = count($names);
            for ($i = 0; $i < $fileCount; $i++) {
                $tmpName = (string) ($files['tmp_name'][$i] ?? '');
                $origName = (string) ($files['name'][$i] ?? '');
                $errorCode = (int) ($files['error'][$i] ?? UPLOAD_ERR_NO_FILE);
                $size = (int) ($files['size'][$i] ?? 0);
                if ($origName === '' || $errorCode === UPLOAD_ERR_NO_FILE || $tmpName === '') {
                    continue;
                }
                $upload = app_media()->upload([
                    'tmp_name' => $tmpName,
                    'name' => $origName,
                    'error' => $errorCode,
                    'size' => $size,
                ], [
                    'uploaded_by' => $currentUserId,
                    'entity_type' => 'tr_work_order',
                    'entity_id' => $orderId,
                    'access_scope' => 'entity',
                    'max_size' => 12 * 1024 * 1024,
                ]);
                if (!empty($upload['ok']) && !empty($upload['media']['id'])) {
                    $mediaId = (int) ($upload['media']['id'] ?? 0);
                    if ($mediaId > 0) {
                        try {
                            $linkStmt = $pdo->prepare('INSERT INTO mod_tr_work_order_media (work_order_id, media_id, uploaded_by_user_id) VALUES (?, ?, ?)');
                            $linkStmt->execute([$orderId, $mediaId, $currentUserId]);
                        } catch (Throwable $e) {
                        }
                        $uploadedMediaCount++;
                    }
                }
            }
        }
    }

    $msg = 'Orden creada. Código seguimiento: ' . $publicCode;
    if ($uploadedMediaCount > 0) {
        $msg .= ' · Archivos de recepción: ' . $uploadedMediaCount . '.';
    } else {
        $msg .= ' · Ya puedes subir documentos desde Medios en la orden.';
    }
    tr_notify_for_order($pdo, $orderId, 'order_created');
    return ['ok' => true, 'message' => $msg];
} catch (Throwable $e) {
    error_log('save_order taller_reparaciones: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la orden de taller.'];
}
