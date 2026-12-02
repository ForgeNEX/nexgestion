<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/clients/create.php - Crear cliente

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../src/Auth/client_portal_accounts.php';
require_once __DIR__ . '/../../src/Auth/password_reset.php';
require_once __DIR__ . '/../../src/CustomFields/CustomFieldService.php';
require_once __DIR__ . '/../../src/Geo/AddressAutocompleteService.php';
require_once __DIR__ . '/../../src/Notifications/core_activity_notifications.php';
require_once __DIR__ . '/../../src/CRM/IdentityProfile.php';
require_once __DIR__ . '/../../src/CRM/CommercialIdentityService.php';

use App\CustomFields\CustomFieldService;
use App\Geo\AddressAutocompleteService;
use App\CRM\IdentityProfile;

$name = trim($_POST['name'] ?? '');
$first_name = trim((string) ($_POST['first_name'] ?? ''));
$last_name1 = trim((string) ($_POST['last_name1'] ?? ''));
$last_name2 = trim((string) ($_POST['last_name2'] ?? ''));
$birth_date = trim((string) ($_POST['birth_date'] ?? ''));
$client_type_input = strtolower(trim((string) ($_POST['client_type'] ?? 'persona')));
$is_autonomo = $client_type_input === 'autonomo';
$client_type = $client_type_input === 'empresa' ? 'empresa' : 'persona';
$lifecycle_stage_input = strtolower(trim((string) ($_POST['lifecycle_stage'] ?? '')));
$dni = strtoupper(trim((string) ($_POST['dni'] ?? '')));
$document_type = IdentityProfile::normalizeDocumentType((string) ($_POST['document_type'] ?? ''));
$nationality = trim((string) ($_POST['nationality'] ?? ''));
$iban = IdentityProfile::normalizeIban((string) ($_POST['iban'] ?? ''));
$address = trim($_POST['address'] ?? '');
$zip_code = trim($_POST['zip_code'] ?? '');
$city = trim($_POST['city'] ?? '');
$province = trim($_POST['province'] ?? '');
$country = trim((string) ($_POST['country'] ?? 'España'));
$latitude_raw = trim((string) ($_POST['latitude'] ?? ''));
$longitude_raw = trim((string) ($_POST['longitude'] ?? ''));
$phone = trim($_POST['phone'] ?? '');
$email = trim($_POST['email'] ?? '');
$portal_password = trim((string) ($_POST['portal_password'] ?? ''));
$portal_skip_welcome_email = isset($_POST['portal_skip_welcome_email']) && (string) ($_POST['portal_skip_welcome_email'] ?? '') === '1';
$representative_ids = $_POST['representative_ids'] ?? [];
if (!is_array($representative_ids)) {
    $representative_ids = [$representative_ids];
}
$representative_ids = array_values(array_unique(array_filter(array_map(static function ($raw): int {
    return (int) $raw;
}, $representative_ids), static function (int $id): bool {
    return $id > 0;
})));

if ($name === '') {
    $name = trim(implode(' ', array_filter([$first_name, $last_name1, $last_name2], static fn (string $v): bool => $v !== '')));
}
if ($name === '') {
    return ['ok' => false, 'error' => 'Debes indicar al menos el nombre del cliente.'];
}
if ($birth_date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $birth_date)) {
    return ['ok' => false, 'error' => 'La fecha de nacimiento no es válida.'];
}

if ($client_type === 'empresa') {
    $first_name = '';
    $last_name1 = '';
    $last_name2 = '';
    $birth_date = '';
    $portal_password = '';
    $portal_skip_welcome_email = true;
}

if (!IdentityProfile::isAllowed($client_type, $document_type)) {
    return ['ok' => false, 'error' => 'El tipo de documento no corresponde al tipo de cliente seleccionado.'];
}
if ($client_type === 'empresa' && $document_type !== 'cif') {
    return ['ok' => false, 'error' => 'Una empresa debe identificarse con CIF.'];
}
if (IdentityProfile::requiresNationality($document_type) && $nationality === '') {
    return ['ok' => false, 'error' => 'La nacionalidad es obligatoria cuando el documento es NIE.'];
}
if (!IdentityProfile::requiresNationality($document_type)) {
    $nationality = '';
}
if (!IdentityProfile::isValidIban($iban)) {
    return ['ok' => false, 'error' => 'El IBAN no tiene un formato válido.'];
}

if ($client_type !== 'empresa' && $email === '') {
    return ['ok' => false, 'error' => 'El correo electrónico es obligatorio para crear el acceso al portal.'];
}
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    return ['ok' => false, 'error' => 'El email no es válido.'];
}
if ($country === '') {
    $country = 'España';
}
if ($client_type !== 'empresa' && $portal_password === '') {
    return ['ok' => false, 'error' => 'Debes definir una contraseña para el acceso al portal.'];
}
if ($portal_password !== '' && mb_strlen($portal_password) < 8) {
    return ['ok' => false, 'error' => 'La contraseña del portal debe tener al menos 8 caracteres.'];
}
$latitude = null;
$longitude = null;
if ($latitude_raw !== '') {
    if (!is_numeric($latitude_raw)) {
        return ['ok' => false, 'error' => 'La latitud no es válida.'];
    }
    $latitude = (float) $latitude_raw;
    if ($latitude < -90 || $latitude > 90) {
        return ['ok' => false, 'error' => 'La latitud debe estar entre -90 y 90.'];
    }
}
if ($longitude_raw !== '') {
    if (!is_numeric($longitude_raw)) {
        return ['ok' => false, 'error' => 'La longitud no es válida.'];
    }
    $longitude = (float) $longitude_raw;
    if ($longitude < -180 || $longitude > 180) {
        return ['ok' => false, 'error' => 'La longitud debe estar entre -180 y 180.'];
    }
}
if (($latitude === null || $longitude === null) && ($address !== '' || $city !== '' || $province !== '')) {
    try {
        $geoService = new AddressAutocompleteService();
        $geoQuery = trim(implode(', ', array_filter(
            [$address, $zip_code, $city, $province, $country],
            static fn ($value): bool => trim((string) $value) !== ''
        )));
        if ($geoQuery !== '') {
            $geoHits = $geoService->search($geoQuery, 1, 'es', 0.75);
            if (isset($geoHits[0]) && is_array($geoHits[0])) {
                $geoLat = $geoHits[0]['lat'] ?? null;
                $geoLon = $geoHits[0]['lon'] ?? null;
                if (is_numeric((string) $geoLat) && is_numeric((string) $geoLon)) {
                    $latitude ??= (float) $geoLat;
                    $longitude ??= (float) $geoLon;
                }
            }
        }
    } catch (Throwable $e) {
    }
}

if ($lifecycle_stage_input !== '' && $lifecycle_stage_input !== 'cliente') {
    return ['ok' => false, 'error' => 'La ruta de clientes solo permite alta en etapa cliente.'];
}

try {
    $pdo->beginTransaction();

    if ($dni !== '') {
        $check_dni = $pdo->prepare("SELECT COUNT(*) FROM clients WHERE dni = ?");
        $check_dni->execute([$dni]);
        if ((int) $check_dni->fetchColumn() > 0) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Ya existe un cliente con ese NIF.'];
        }
    }

    if ($email !== '') {
        $check_email = $pdo->prepare("SELECT COUNT(*) FROM clients WHERE email = ?");
        $check_email->execute([$email]);
        if ((int) $check_email->fetchColumn() > 0) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Ya existe un cliente con ese email.'];
        }
    }

    if ($client_type === 'empresa' && count($representative_ids) === 0) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => 'Una empresa debe tener al menos un representante.'];
    }

    $stmt = $pdo->prepare("
        INSERT INTO clients (name, first_name, last_name1, last_name2, birth_date, client_type, lifecycle_stage, dni, document_type, nationality, iban, address, zip_code, city, province, country, latitude, longitude, phone, email)
        VALUES (:name, :first_name, :last_name1, :last_name2, :birth_date, :client_type, :lifecycle_stage, :dni, :document_type, :nationality, :iban, :address, :zip_code, :city, :province, :country, :latitude, :longitude, :phone, :email)
    ");
    $stmt->execute([
        ':name' => $name,
        ':first_name' => $first_name !== '' ? $first_name : null,
        ':last_name1' => $last_name1 !== '' ? $last_name1 : null,
        ':last_name2' => $last_name2 !== '' ? $last_name2 : null,
        ':birth_date' => $birth_date !== '' ? $birth_date : null,
        ':client_type' => $client_type,
        ':lifecycle_stage' => 'cliente',
        ':dni' => $dni !== '' ? $dni : null,
        ':document_type' => $document_type !== '' ? $document_type : null,
        ':nationality' => $nationality !== '' ? $nationality : null,
        ':iban' => $iban !== '' ? $iban : null,
        ':address' => $address !== '' ? $address : null,
        ':zip_code' => $zip_code !== '' ? $zip_code : null,
        ':city' => $city !== '' ? $city : null,
        ':province' => $province !== '' ? $province : null,
        ':country' => $country,
        ':latitude' => $latitude,
        ':longitude' => $longitude,
        ':phone' => $phone !== '' ? $phone : null,
        ':email' => $email !== '' ? $email : null,
    ]);

    $new_client_id = (int) $pdo->lastInsertId();

    $customFieldPayload = $_POST['custom_fields'] ?? [];
    if (!is_array($customFieldPayload)) {
        $customFieldPayload = [];
    }
    $customFieldResult = CustomFieldService::saveEntityValues($pdo, 'client', $new_client_id, $customFieldPayload);
    if (!($customFieldResult['ok'] ?? false)) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => (string) ($customFieldResult['error'] ?? 'No se pudieron guardar los campos personalizados del cliente.')];
    }

    if ($client_type === 'empresa') {
        $rep_placeholders = implode(',', array_fill(0, count($representative_ids), '?'));
        $rep_check_stmt = $pdo->prepare("
            SELECT id
            FROM clients
            WHERE id IN ($rep_placeholders)
              AND client_type = 'persona'
        ");
        $rep_check_stmt->execute($representative_ids);
        $valid_rep_ids = array_map(static function ($row): int {
            return (int) ($row['id'] ?? 0);
        }, $rep_check_stmt->fetchAll(PDO::FETCH_ASSOC));

        if (count($valid_rep_ids) !== count($representative_ids)) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Todos los representantes deben ser clientes persona válidos.'];
        }

        $rep_insert_stmt = $pdo->prepare("
            INSERT INTO client_representatives (company_client_id, representative_client_id)
            VALUES (:company_client_id, :representative_client_id)
        ");
        foreach ($valid_rep_ids as $rep_id) {
            $rep_insert_stmt->execute([
                ':company_client_id' => $new_client_id,
                ':representative_client_id' => $rep_id,
            ]);
        }
    }

    if ($is_autonomo) {
        $findTag = $pdo->prepare("SELECT id FROM client_tags WHERE LOWER(name) IN ('autónomo','autonomo') LIMIT 1");
        $findTag->execute();
        $autonomoTagId = (int) ($findTag->fetchColumn() ?: 0);
        if ($autonomoTagId <= 0) {
            $createTag = $pdo->prepare("INSERT INTO client_tags (name, color) VALUES (:name, :color)");
            $createTag->execute([':name' => 'Autónomo', ':color' => '#0EA5A4']);
            $autonomoTagId = (int) $pdo->lastInsertId();
        }
        if ($autonomoTagId > 0) {
            $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $assign = $pdo->prepare("INSERT INTO client_tag_assignments (client_id, tag_id) VALUES (:client_id, :tag_id) ON CONFLICT(client_id, tag_id) DO NOTHING");
            } else {
                $assign = $pdo->prepare("INSERT INTO client_tag_assignments (client_id, tag_id) VALUES (:client_id, :tag_id) ON DUPLICATE KEY UPDATE tag_id = VALUES(tag_id)");
            }
            $assign->execute([':client_id' => $new_client_id, ':tag_id' => $autonomoTagId]);
        }
    }

    $portal_warning = '';
    try {
        client_portal_sync_accounts_from_clients($pdo, $new_client_id);

        if ($portal_password !== '') {
            $portal_password_result = client_portal_set_manual_password($pdo, $new_client_id, $portal_password);
            if (!($portal_password_result['ok'] ?? false)) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => (string) ($portal_password_result['error'] ?? 'No se pudo guardar la contraseña de portal.')];
            }
            $portal_sync_warning = trim((string) ($portal_password_result['warning'] ?? ''));
            if ($portal_sync_warning !== '') {
                $portal_warning = trim($portal_warning . ' ' . $portal_sync_warning);
            }
        }
    } catch (Throwable $e) {
        $portal_warning = 'No se pudo preparar la cuenta de portal para este cliente.';
    }

    if (array_key_exists('avatar_style', $_POST) || isset($_FILES['avatar_file'])) {
        $avatarResult = \App\CRM\CommercialIdentityService::update($pdo, 'client', $new_client_id, isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0), $_POST, isset($_FILES['avatar_file']) && is_array($_FILES['avatar_file']) ? $_FILES['avatar_file'] : null);
        if (!($avatarResult['ok'] ?? false)) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => (string) ($avatarResult['error'] ?? 'No se pudo guardar la foto del cliente.')];
        }
    }
    $pdo->commit();

    $hookClientStmt = $pdo->prepare("SELECT * FROM clients WHERE id = :id LIMIT 1");
    $hookClientStmt->execute([':id' => $new_client_id]);
    $hookClientData = $hookClientStmt->fetch(PDO::FETCH_ASSOC) ?: ['id' => $new_client_id, 'name' => $name];
    $representativeCount = 0;
    if ($client_type === 'empresa') {
        $representativeCountStmt = $pdo->prepare('SELECT COUNT(*) FROM client_representatives WHERE company_client_id = :client_id');
        $representativeCountStmt->execute([':client_id' => $new_client_id]);
        $representativeCount = (int) $representativeCountStmt->fetchColumn();
    }
    $hookClientData['representative_count'] = $representativeCount;

    if (isset($gestor_modulos) && method_exists($gestor_modulos, 'do_hook')) {
        $gestor_modulos->do_hook('after_client_create', $hookClientData);
    }

    $portal_send_welcome_email = $client_type !== 'empresa' && !$portal_skip_welcome_email;
    if ($portal_send_welcome_email && $portal_warning === '') {
        $portal_email_result = password_reset_request($pdo, 'client', $email, true);
        if (!($portal_email_result['ok'] ?? false)) {
            $portal_warning = trim($portal_warning . ' Cliente creado, pero no se pudo enviar el email de bienvenida: ' . (string) ($portal_email_result['error'] ?? 'Error SMTP'));
        }
    } elseif ($portal_send_welcome_email) {
        $portal_warning .= ' El email de bienvenida no se envió.';
    }

    $actorUserId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);
    $actorName = trim((string) ($current_user['name'] ?? $_SESSION['user_name'] ?? 'Equipo'));
    if ($actorName === '') {
        $actorName = 'Equipo';
    }
    core_notif_push_users(
        $pdo,
        core_notif_admin_user_ids($pdo),
        'Nuevo cliente',
        $actorName . ' creó "' . mb_substr((string) ($hookClientData['name'] ?? $name), 0, 100, 'UTF-8') . '"',
        'router.php?view=clientes&modo=detalle&id=' . $new_client_id,
        'client:create',
        $actorUserId,
        [['entity_type' => 'client', 'entity_id' => $new_client_id]],
        'in_app'
    );

    return [
        'ok' => true,
        'error' => null,
        'message' => $portal_warning,
        'client_id' => $new_client_id,
        'client_name' => $hookClientData['name'] ?? $name,
        'client_email' => $hookClientData['email'] ?? $email,
        'client_type' => $client_type,
    ];
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Error al crear cliente: " . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear el cliente.'];
}
