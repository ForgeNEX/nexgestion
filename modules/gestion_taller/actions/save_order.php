<?php
require_once __DIR__ . '/_guard.php';
$guard = gestion_taller_action_bootstrap(__FILE__, ['gt_recepcion.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/_notify.php';
require_once __DIR__ . '/../../../helpers.php';
require_once __DIR__ . '/../lib/settings.php';
require_once __DIR__ . '/../lib/vehicle_components.php';

gt_workshop_ensure_operational_schema($pdo);

$clientId = (int) ($_POST['client_id'] ?? 0);
$vehicleId = (int) ($_POST['vehicle_id'] ?? 0);
$plate = strtoupper(trim((string) ($_POST['plate'] ?? '')));
$vin = strtoupper(trim((string) ($_POST['vin'] ?? '')));
$brand = trim((string) ($_POST['brand'] ?? ''));
$model = trim((string) ($_POST['model'] ?? ''));
$modelYear = (int) ($_POST['model_year'] ?? 0);
$color = gt_vehicle_normalize_color((string) ($_POST['color'] ?? ''));
$mileage = (int) ($_POST['mileage'] ?? 0);
$reason = trim((string) ($_POST['breakdown_reason'] ?? ''));
$notes = trim((string) ($_POST['general_notes'] ?? ''));
$securityLastname = trim((string) ($_POST['security_lastname'] ?? ''));
$orderType = strtolower(trim((string) ($_POST['order_type'] ?? 'reparacion')));
$allowedOrderTypes = array_keys(gt_order_type_options());
if (!in_array($orderType, $allowedOrderTypes, true)) {
    $orderType = 'reparacion';
}
$priority = strtolower(trim((string) ($_POST['priority'] ?? 'media')));
if (!array_key_exists($priority, gt_priority_options())) {
    $priority = 'media';
}
$assignedUserId = (int) ($_POST['assigned_user_id'] ?? 0);
$promisedDeliveryRaw = trim((string) ($_POST['promised_delivery_at'] ?? ''));
$promisedDeliveryAt = $promisedDeliveryRaw !== '' ? str_replace('T', ' ', $promisedDeliveryRaw) . (strlen($promisedDeliveryRaw) === 16 ? ':00' : '') : null;
$intakeFuelLevel = strtolower(trim((string) ($_POST['intake_fuel_level'] ?? '')));
$allowedFuelLevels = array_keys(gt_fuel_level_options());
if ($intakeFuelLevel !== '' && !in_array($intakeFuelLevel, $allowedFuelLevels, true)) {
    $intakeFuelLevel = '';
}
$intakeKeyCount = max(0, (int) ($_POST['intake_key_count'] ?? 0));
$intakeWarningLights = trim((string) ($_POST['intake_warning_lights'] ?? ''));
$intakeVisibleDamage = trim((string) ($_POST['intake_visible_damage'] ?? ''));
$intakeAccessories = trim((string) ($_POST['intake_accessories'] ?? ''));
$intakeSignatureData = trim((string) ($_POST['intake_signature_data'] ?? ''));
// Tipo de vehículo (1.7.0): el del vehículo existente o el elegido en recepción.
require_once __DIR__ . '/../lib/tipos_taller.php';
require_once __DIR__ . '/../lib/cierre.php';
gtcie_ensure_schema($pdo);
$vehTipos = gt_tipos_vehiculo();
$vehTipo = isset($vehTipos[(string) ($_POST['vehicle_tipo'] ?? '')]) ? (string) $_POST['vehicle_tipo'] : 'turismo';
if ($vehicleId > 0) {
    try {
        $vt = $pdo->prepare('SELECT tipo FROM mod_gt_veh_ficha WHERE vehicle_id = ?');
        $vt->execute([$vehicleId]);
        $vtTipo = (string) ($vt->fetchColumn() ?: '');
        if (isset($vehTipos[$vtTipo])) {
            $vehTipo = $vtTipo;
        }
    } catch (Throwable $e) {
    }
}
$sinMatricula = !empty($_POST['sin_matricula']) || ($plate === '' && empty($vehTipos[$vehTipo]['matricula']));
$bateriaSerie = strtoupper(trim((string) ($_POST['bateria_serie'] ?? '')));
$precinto = trim((string) ($_POST['precinto'] ?? ''));
if ($precinto !== '') {
    $intakeAccessories = trim($intakeAccessories . "\nPrecinto / marca: " . mb_substr($precinto, 0, 80));
}
// Checklist de entrada de la familia del vehículo (coche, moto, bici, patinete…).
$intakeChecklistRaw = $_POST['intake_checklist'] ?? [];
$checklistOptions = gt_checklist_para($pdo, $vehTipo);
$intakeChecklist = ['_plantilla' => gt_vehicle_family($vehTipo)];
if (is_array($intakeChecklistRaw)) {
    foreach ($checklistOptions as $checkKey => $checkLabel) {
        $intakeChecklist[$checkKey] = isset($intakeChecklistRaw[$checkKey]) && (string) $intakeChecklistRaw[$checkKey] === '1';
    }
}
$intakeChecklistJson = !empty($intakeChecklist) ? json_encode($intakeChecklist, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
$intakeSignatureStored = (strpos($intakeSignatureData, 'data:image/png;base64,') === 0 && strlen($intakeSignatureData) > 64) ? $intakeSignatureData : null;
$currentUserId = isset($current_user_id) ? (int) $current_user_id : null;

// Recepción abierta desde la lista de espera (lev_id): sin cliente elegido se usa el ya
// vinculado a la entrada o, si no tiene, se da de alta al guardar con los datos de la
// persona («Cliente nuevo»), sin duplicar (DNI > teléfono > email).
$levId = (int) ($_POST['lev_id'] ?? 0);
$levEntrada = null;
$levPersona = null;
if ($levId > 0 && is_file(__DIR__ . '/../lib/lista_espera.php')) {
    try {
        require_once __DIR__ . '/../lib/lista_espera.php';
        $levEntrada = gtlev_obtener_entrada($pdo, $levId);
        if ($levEntrada !== null && in_array((string) ($levEntrada['estado'] ?? ''), ['en_taller', 'descartado'], true)) {
            $levEntrada = null; // ya tiene orden o está descartada: no se reutiliza su persona
        }
        if ($clientId <= 0 && $levEntrada !== null && (int) ($levEntrada['cliente_id'] ?? 0) > 0) {
            $levCli = $pdo->prepare('SELECT id FROM clients WHERE id = ? LIMIT 1');
            $levCli->execute([(int) $levEntrada['cliente_id']]);
            $clientId = (int) ($levCli->fetchColumn() ?: 0);
        }
        if ($clientId <= 0 && $levEntrada !== null) {
            $levPersona = $levEntrada;
            foreach (['cli_nombre', 'cli_apellidos', 'cli_telefono', 'cli_email', 'cli_nif', 'cli_direccion'] as $levCampo) {
                if (array_key_exists($levCampo, $_POST)) {
                    $levPersona[$levCampo] = mb_substr(trim((string) $_POST[$levCampo]), 0, 190);
                }
            }
            $levPersona['cliente_id'] = null;
            if (trim((string) ($levPersona['cli_nombre'] ?? '')) === '') {
                $levPersona = null;
            }
        }
    } catch (Throwable $e) {
        error_log('save_order gestion_taller lista de espera (cliente): ' . $e->getMessage());
    }
}

if (($clientId <= 0 && $levPersona === null) || $securityLastname === '' || $reason === '') {
    return ['ok' => false, 'error' => 'Cliente, apellido de verificación y motivo de avería son obligatorios.'];
}
if ($levPersona !== null && trim((string) ($levPersona['cli_email'] ?? '')) !== '' && !filter_var(trim((string) $levPersona['cli_email']), FILTER_VALIDATE_EMAIL)) {
    return ['ok' => false, 'error' => 'El email del cliente nuevo no tiene un formato válido.'];
}
// La firma del cliente recoge su conformidad con el resguardo de depósito: obligatoria, en
// pantalla o en papel («El cliente firma en papel»: se imprime el resguardo y se adjunta su foto).
$firmaPapel = !empty($_POST['firma_papel']);
if ($intakeSignatureStored === null && !$firmaPapel) {
    return ['ok' => false, 'error' => 'Falta la firma del cliente: debe firmar la conformidad de la recepción antes de registrar la orden (o marca «El cliente firma en papel»).'];
}
// Fotos del vehículo: se comprueban todas antes de crear nada (solo imágenes reales).
require_once __DIR__ . '/../lib/recepcion_fotos.php';
$recepcionFotos = gt_recepcion_fotos_validar(gt_recepcion_fotos_lista($_FILES['recepcion_fotos'] ?? null));
if (empty($recepcionFotos['ok'])) {
    return ['ok' => false, 'error' => (string) ($recepcionFotos['error'] ?? 'Revisa las fotos de la recepción.')];
}

try {
    $isSqlite = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'sqlite';
    $pdo->exec($isSqlite
        ? 'CREATE TABLE IF NOT EXISTS mod_gt_work_order_media (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            work_order_id INTEGER NOT NULL,
            media_id INTEGER NOT NULL,
            uploaded_by_user_id INTEGER NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (work_order_id, media_id),
            FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
        )'
        : 'CREATE TABLE IF NOT EXISTS mod_gt_work_order_media (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            work_order_id INT UNSIGNED NOT NULL,
            media_id INT UNSIGNED NOT NULL,
            uploaded_by_user_id INT UNSIGNED NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_mod_gt_order_media (work_order_id, media_id),
            KEY idx_mod_gt_order_media_order (work_order_id),
            KEY idx_mod_gt_order_media_media (media_id),
            CONSTRAINT fk_mod_gt_order_media_order FOREIGN KEY (work_order_id) REFERENCES mod_gt_work_orders(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

    // Todo lo que puede rechazar la recepción se comprueba ANTES de dar de alta nada.
    if ($vehicleId <= 0) {
        if ($plate === '' && !$sinMatricula) {
            return ['ok' => false, 'error' => 'La matrícula es obligatoria para un ' . mb_strtolower((string) ($vehTipos[$vehTipo]['label'] ?? 'vehículo'), 'UTF-8') . '. Si no tiene, marca «Sin matrícula».'];
        }
        if ($sinMatricula && $vin === '') {
            return ['ok' => false, 'error' => 'Sin matrícula, indica el nº de bastidor, cuadro o serie para poder identificar el vehículo.'];
        }
    }
    if ($assignedUserId > 0) {
        $userCheck = $pdo->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
        $userCheck->execute([$assignedUserId]);
        if (!$userCheck->fetchColumn()) {
            return ['ok' => false, 'error' => 'El responsable técnico seleccionado no existe.'];
        }
    }

    // Cliente de la lista de espera: se reutiliza el que ya exista o se crea (sin contraseña de portal).
    $avisosLev = [];
    $coincidencias = []; // se muestran en una ventana centrada en la recepción
    if ($clientId <= 0 && $levPersona !== null) {
        $levCliente = gtlev_asegurar_cliente($pdo, $levPersona);
        if (empty($levCliente['ok'])) {
            return ['ok' => false, 'error' => (string) ($levCliente['error'] ?? 'No se pudo dar de alta el cliente.')];
        }
        $clientId = (int) $levCliente['client_id'];
        $avisosLev[] = !empty($levCliente['existia'])
            ? (string) $levCliente['message']
            : 'Cliente «' . (string) ($levCliente['nombre'] ?? '') . '» dado de alta en el CRM.';
        if (!empty($levCliente['existia'])) {
            $coincidencias[] = 'El cliente ya estaba registrado en el CRM: «' . (string) ($levCliente['nombre'] ?? '') . '» ('
                . (['dni' => 'mismo DNI/NIF', 'telefono' => 'mismo teléfono', 'email' => 'mismo email'][(string) ($levCliente['por'] ?? '')] ?? 'mismo contacto')
                . '). Se ha usado ese cliente; no se ha creado otro.';
        }
    }

    $clientStmt = $pdo->prepare('SELECT id FROM clients WHERE id = ? LIMIT 1');
    $clientStmt->execute([$clientId]);
    if (!$clientStmt->fetchColumn()) {
        return ['ok' => false, 'error' => 'El cliente seleccionado no existe.'];
    }

    $vehicleNuevo = false;
    // Vehículo de otro cliente: solo se admite si se reutiliza por matrícula / bastidor o viene de la lista de espera.
    $vehiculoAjenoPermitido = $levId > 0;
    // Lista de espera: vehículo sin duplicar (matrícula; sin ella, bastidor) y, si es nuevo, alta con su ficha en Vehículos.
    if ($vehicleId <= 0 && $levEntrada !== null && function_exists('gtlev_asegurar_vehiculo') && gtlev_cargar_vehiculos()) {
        $levVeh = gtlev_asegurar_vehiculo($pdo, [
            'id' => $levId,
            'veh_tipo' => $vehTipo,
            'veh_matricula' => $sinMatricula ? '' : $plate,
            'veh_vin' => $vin,
            'veh_marca' => $brand,
            'veh_modelo' => $model,
            'veh_anio' => $modelYear,
            'veh_km' => 0, // la lectura de km la registra la propia orden
            'veh_color' => $color,
        ], $clientId, $currentUserId > 0 ? $currentUserId : null);
        if (!empty($levVeh['ok']) && (int) ($levVeh['vehicle_id'] ?? 0) > 0) {
            $vehicleId = (int) $levVeh['vehicle_id'];
            $vehicleNuevo = empty($levVeh['existia']);
            if ($vehicleNuevo) {
                $avisosLev[] = 'Vehículo ' . (string) ($levVeh['plate'] ?? $plate) . ' dado de alta en Vehículos.';
            }
        }
        // Si no se pudo (p. ej. sin marca ni modelo), sigue el alta estándar de la recepción.
    }
    if ($vehicleId <= 0) {
        // Sin duplicados: la misma matrícula (normalizada) o el mismo bastidor / nº de serie reutilizan el vehículo.
        $existing = false;
        $plateNorm = strtoupper((string) preg_replace('/[\s\-\.]+/', '', $plate));
        if (!$sinMatricula && $plateNorm !== '') {
            $vehicleByPlate = $pdo->prepare("SELECT id, client_id FROM mod_gt_vehicles WHERE REPLACE(REPLACE(REPLACE(UPPER(plate), ' ', ''), '-', ''), '.', '') = ? ORDER BY id ASC LIMIT 1");
            $vehicleByPlate->execute([$plateNorm]);
            $existing = $vehicleByPlate->fetch(PDO::FETCH_ASSOC);
        }
        if (!$existing && $vin !== '') {
            $vehicleByVin = $pdo->prepare('SELECT id, client_id FROM mod_gt_vehicles WHERE UPPER(vin) = ? ORDER BY id ASC LIMIT 1');
            $vehicleByVin->execute([$vin]);
            $existing = $vehicleByVin->fetch(PDO::FETCH_ASSOC);
        }
        if ($existing) {
            $vehicleId = (int) ($existing['id'] ?? 0);
            $vehiculoAjenoPermitido = true;
            $coincidencias[] = 'La matrícula / bastidor ya estaba registrado'
                . ((int) ($existing['client_id'] ?? 0) !== $clientId ? ' a nombre de otro cliente' : '')
                . ': se ha usado ese vehículo; no se ha creado otro.';
        } else {
            $insVehicle = $pdo->prepare('INSERT INTO mod_gt_vehicles (client_id, plate, vin, brand, model, model_year, color, mileage) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $insVehicle->execute([
                $clientId,
                $sinMatricula ? 'SM-TMP-' . bin2hex(random_bytes(5)) : $plate,
                $vin !== '' ? $vin : null,
                $brand !== '' ? $brand : null,
                $model !== '' ? $model : null,
                $modelYear > 0 ? $modelYear : null,
                $color !== '' ? $color : null,
                $mileage > 0 ? $mileage : null,
            ]);
            $vehicleId = (int) $pdo->lastInsertId();
            $vehicleNuevo = true;
            if ($sinMatricula) {
                $pdo->prepare('UPDATE mod_gt_vehicles SET plate = ? WHERE id = ?')->execute(['SM-' . str_pad((string) $vehicleId, 6, '0', STR_PAD_LEFT), $vehicleId]);
            }
        }
    }
    // Ficha técnica con el tipo (sección Vehículos): el plano, el checklist y el catálogo dependen de él.
    try {
        if (!function_exists('gtv_ensure_schema') && is_file(__DIR__ . '/../lib/vehiculos.php')) {
            require_once __DIR__ . '/../lib/vehiculos.php';
        }
        if (function_exists('gtv_ensure_schema')) {
            gtv_ensure_schema($pdo);
            $fichaSt = $pdo->prepare('SELECT COUNT(*) FROM mod_gt_veh_ficha WHERE vehicle_id = ?');
            $fichaSt->execute([$vehicleId]);
            if ((int) $fichaSt->fetchColumn() === 0) {
                $pdo->prepare('INSERT INTO mod_gt_veh_ficha (vehicle_id, tipo, sin_matricula, bateria_serie, created_at, updated_at, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$vehicleId, $vehTipo, $sinMatricula && $vehicleNuevo ? 1 : 0, $bateriaSerie !== '' ? $bateriaSerie : null, date('Y-m-d H:i:s'), date('Y-m-d H:i:s'), $currentUserId]);
            } elseif ($bateriaSerie !== '') {
                $pdo->prepare('UPDATE mod_gt_veh_ficha SET bateria_serie = ? WHERE vehicle_id = ?')->execute([$bateriaSerie, $vehicleId]);
            }
        }
    } catch (Throwable $e) {
        error_log('save_order ficha gestion_taller: ' . $e->getMessage());
    }

    $checkVehicle = $pdo->prepare('SELECT id, client_id FROM mod_gt_vehicles WHERE id = ? LIMIT 1');
    $checkVehicle->execute([$vehicleId]);
    $vehicleRow = $checkVehicle->fetch(PDO::FETCH_ASSOC);
    $vehiculoAjeno = $vehicleRow && (int) ($vehicleRow['client_id'] ?? 0) !== $clientId;
    if (!$vehicleRow || ($vehiculoAjeno && !$vehiculoAjenoPermitido)) {
        return ['ok' => false, 'error' => 'El vehículo debe pertenecer al cliente seleccionado.'];
    }

    $updateVehicleColor = $pdo->prepare('UPDATE mod_gt_vehicles SET color = ? WHERE id = ? AND client_id = ?');
    $updateVehicleColor->execute([$color, $vehicleId, $clientId]);

    $publicCode = 'TRK' . strtoupper(bin2hex(random_bytes(4)));
    $insOrder = $pdo->prepare('INSERT INTO mod_gt_work_orders (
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
    // Recepción abierta desde la lista de espera: la entrada pasa a «en taller».
    if ($levId > 0 && is_file(__DIR__ . '/../lib/lista_espera.php')) {
        try {
            require_once __DIR__ . '/../lib/lista_espera.php';
            if (function_exists('gtlev_vincular_orden')) {
                gtlev_vincular_orden($pdo, $levId, '', $clientId, $orderId);
                // Fotos y archivos de la lista de espera → Documentos de la orden (mismo fichero, sin copiarlo).
                if (function_exists('gtlev_listar_adjuntos')) {
                    try {
                        $levAdjDocs = $pdo->prepare('INSERT INTO mod_gt_ot_documentos (work_order_id, area, nombre, ruta, mime, tamano, user_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                        foreach (array_reverse(gtlev_listar_adjuntos($pdo, $levId)) as $levAdj) {
                            $levAdjDocs->execute([$orderId, 'general', 'Lista de espera · ' . (string) $levAdj['nombre'], (string) $levAdj['ruta'], $levAdj['mime'] ?? null, $levAdj['tamano'] ?? null, $currentUserId > 0 ? $currentUserId : null, date('Y-m-d H:i:s')]);
                        }
                    } catch (Throwable $levAdjError) {
                        error_log('save_order gestion_taller adjuntos lista de espera: ' . $levAdjError->getMessage());
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('save_order gestion_taller lista de espera: ' . $e->getMessage());
        }
    }

    $insEvent = $pdo->prepare("INSERT INTO mod_gt_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'status', 'Vehículo recibido en taller', ?, 1, ?)");
    $insEvent->execute([$orderId, $reason, $currentUserId]);

    if ($assignedUserId > 0 || $promisedDeliveryAt !== null || $priority !== 'media') {
        $planningSummary = ['Prioridad: ' . gt_priority_label($priority)];
        if ($assignedUserId > 0) {
            $planningSummary[] = 'Responsable asignado';
        }
        if ($promisedDeliveryAt !== null) {
            $planningSummary[] = 'Entrega prevista: ' . $promisedDeliveryAt;
        }
        $eventPlanning = $pdo->prepare("INSERT INTO mod_gt_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'planning', 'Planificación inicial', ?, 0, ?)");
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
                    'entity_type' => 'gt_work_order',
                    'entity_id' => $orderId,
                    'access_scope' => 'entity',
                    'max_size' => 12 * 1024 * 1024,
                ]);
                if (!empty($upload['ok']) && !empty($upload['media']['id'])) {
                    $mediaId = (int) ($upload['media']['id'] ?? 0);
                    if ($mediaId > 0) {
                        try {
                            $linkStmt = $pdo->prepare('INSERT INTO mod_gt_work_order_media (work_order_id, media_id, uploaded_by_user_id) VALUES (?, ?, ?)');
                            $linkStmt->execute([$orderId, $mediaId, $currentUserId]);
                        } catch (Throwable $e) {
                        }
                        $uploadedMediaCount++;
                    }
                }
            }
        }
    }

    // Fotos del vehículo de la recepción → documentos de la orden (como las de la app móvil).
    $fotosGuardadas = gt_recepcion_fotos_guardar($pdo, $orderId, $recepcionFotos['fotos'] ?? [], $currentUserId > 0 ? $currentUserId : null);

    $msg = 'Orden creada. Código seguimiento: ' . $publicCode;
    if ($avisosLev !== []) {
        $msg .= ' · ' . implode(' · ', $avisosLev);
    }
    if ($vehiculoAjeno) {
        $msg .= ' · El vehículo ya existía a nombre de otro cliente: se ha usado sin cambiar su propietario.';
    } elseif ((int) ($_POST['vehicle_id'] ?? 0) <= 0 && !$vehicleNuevo) {
        $msg .= ' · El vehículo ya existía: se ha usado el registrado.';
    }
    if ($fotosGuardadas['guardadas'] > 0) {
        $msg .= ' · Fotos del vehículo: ' . $fotosGuardadas['guardadas'] . '.';
    }
    if ($fotosGuardadas['error'] !== '') {
        $msg .= ' · Alguna foto no se guardó: ' . $fotosGuardadas['error'];
    }
    if ($uploadedMediaCount > 0) {
        $msg .= ' · Archivos de recepción: ' . $uploadedMediaCount . '.';
    } elseif ($fotosGuardadas['guardadas'] === 0) {
        $msg .= ' · Ya puedes subir documentos desde Medios en la orden.';
    }
    // Presupuesto previo y piezas sustituidas (RD 1457/1986): lo que el cliente firma en la recepción.
    try {
        require_once __DIR__ . '/../lib/tipos_taller.php';
        $gtPresOp = (string) ($_POST['presupuesto_opcion'] ?? 'solicita');
        $gtPresOp = isset(gt_recepcion_presupuesto_opciones()[$gtPresOp]) ? $gtPresOp : 'solicita';
        $gtPresLim = $gtPresOp === 'limite' ? max(0.0, (float) str_replace(',', '.', (string) ($_POST['presupuesto_limite'] ?? '0'))) : null;
        $gtPiezas = (string) ($_POST['piezas_sustituidas'] ?? 'entregar');
        $gtPiezas = isset(gt_recepcion_piezas_opciones()[$gtPiezas]) ? $gtPiezas : 'entregar';
        $pdo->prepare('UPDATE mod_gt_work_orders SET presupuesto_opcion = ?, presupuesto_limite = ?, piezas_sustituidas = ? WHERE id = ?')->execute([$gtPresOp, $gtPresLim, $gtPiezas, $orderId]);
        // Resguardo de depósito: tiempo previsto, autorizaciones SÍ/NO y firma (opcional) del taller.
        $gtSiNo = static fn (string $k): string => (string) ($_POST[$k] ?? 'no') === 'si' ? 'si' : 'no';
        $gtNum = static function (string $k, float $max): ?float {
            $n = str_replace(',', '.', trim((string) ($_POST[$k] ?? '')));
            return is_numeric($n) && (float) $n > 0 ? min($max, round((float) $n, 2)) : null;
        };
        $gtOcultos = $gtSiNo('ocultos_opcion');
        $gtUsadas = $gtSiNo('piezas_usadas');
        $gtFirmaTaller = trim((string) ($_POST['intake_signature_taller'] ?? ''));
        if ($gtFirmaTaller !== '' && (strlen($gtFirmaTaller) > 1500000 || !preg_match('#^data:image/png;base64,[A-Za-z0-9+/=]+$#', $gtFirmaTaller))) {
            $gtFirmaTaller = '';
        }
        $pdo->prepare('UPDATE mod_gt_work_orders SET necesita_sustitucion = ? WHERE id = ?')->execute([!empty($_POST['necesita_sustitucion']) ? 1 : 0, $orderId]);
        $pdo->prepare('UPDATE mod_gt_work_orders SET firma_papel = ? WHERE id = ?')->execute([$firmaPapel && $intakeSignatureStored === null ? 1 : 0, $orderId]);
        $pdo->prepare('UPDATE mod_gt_work_orders SET tiempo_previsto_h = ?, acepta_desmontaje = ?, ocultos_opcion = ?, ocultos_pct = ?, autoriza_conduccion = ?, piezas_usadas = ?, piezas_usadas_detalle = ?, intake_signature_taller = ? WHERE id = ?')
            ->execute([
                $gtNum('tiempo_previsto_h', 9999),
                $gtSiNo('acepta_desmontaje'),
                $gtOcultos,
                $gtOcultos === 'si' ? $gtNum('ocultos_pct', 100) : null,
                $gtSiNo('autoriza_conduccion'),
                $gtUsadas,
                $gtUsadas === 'si' && trim((string) ($_POST['piezas_usadas_detalle'] ?? '')) !== '' ? mb_substr(trim((string) $_POST['piezas_usadas_detalle']), 0, 190) : null,
                $gtFirmaTaller !== '' ? $gtFirmaTaller : null,
                $orderId,
            ]);
        if ($gtPresOp !== 'solicita' && is_file(__DIR__ . '/../lib/orden_flujo.php')) {
            require_once __DIR__ . '/../lib/orden_flujo.php';
            if (gtot_cargar($pdo, $orderId) !== null && $gtPresOp === 'renuncia') {
                // La renuncia firmada autoriza los trabajos: el flujo no espera un presupuesto.
                $pdo->prepare('UPDATE mod_gt_ot_ordenes SET preautorizado = 1, preautorizado_nota = ? WHERE work_order_id = ?')->execute(['Renuncia escrita al presupuesto previo en la recepción', $orderId]);
            }
            gtot_evento_taller($pdo, $orderId, 'estimate', $gtPresOp === 'renuncia' ? 'El cliente renuncia al presupuesto previo' : 'Reparación autorizada hasta un importe', $gtPresOp === 'limite' ? number_format((float) $gtPresLim, 2, ',', '.') . ' € (IVA incluido)' : 'Firmado en la recepción', false, $currentUserId > 0 ? $currentUserId : null);
        }
    } catch (Throwable $e) {
        error_log('save_order gestion_taller presupuesto_opcion: ' . $e->getMessage());
    }
    // Nº de orden correlativo (OT-2026-0001), si la sección de facturación existe.
    $gtfHook = __DIR__ . '/../lib/facturacion.php';
    if (is_file($gtfHook)) {
        require_once $gtfHook;
        if (function_exists('gtf_asignar_numero')) {
            $gtfNumero = gtf_asignar_numero($pdo, $orderId);
            if ($gtfNumero !== '') {
                $msg = 'Orden ' . $gtfNumero . ' creada. ' . substr($msg, strlen('Orden creada. '));
            }
        }
    }
    // Km de la entrada en el historial del vehículo (sección Vehículos, si existe).
    $gtvHook = __DIR__ . '/../lib/vehiculos.php';
    if (is_file($gtvHook)) {
        require_once $gtvHook;
        // Orden creada desde una recomendación de la ficha del vehículo.
        if ((int) ($_POST['gtv_recomendacion_id'] ?? 0) > 0 && function_exists('gtv_reco_marcar_en_orden')) {
            gtv_reco_marcar_en_orden($pdo, (int) $_POST['gtv_recomendacion_id'], $orderId, $vehicleId);
        }
        if ($mileage > 0 && function_exists('gtv_km_registrar')) {
            $gtvAviso = gtv_km_registrar($pdo, $vehicleId, $orderId, $mileage, 'recepcion', $currentUserId > 0 ? $currentUserId : null);
            if ($gtvAviso !== '') {
                $msg .= ' · ' . $gtvAviso;
            }
        }
    }
    gt_notify_for_order($pdo, $orderId, 'order_created');
    // Código de la etiqueta QR del vehículo (app móvil): listo para imprimir.
    if (is_file(__DIR__ . '/../lib/movil.php')) {
        try {
            require_once __DIR__ . '/../lib/movil.php';
            gtm_codigo_orden($pdo, $orderId);
            gtm_registrar($pdo, $orderId, $currentUserId > 0 ? $currentUserId : null, 'recepcion', 'Registró la entrada del vehículo', '', 'escritorio');
        } catch (Throwable $e) {
            error_log('save_order gestion_taller etiqueta: ' . $e->getMessage());
        }
    }
    return ['ok' => true, 'message' => $msg, 'order_id' => $orderId, 'coincidencias' => $coincidencias];
} catch (Throwable $e) {
    error_log('save_order gestion_taller: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la orden de taller.'];
}
