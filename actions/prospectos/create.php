<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/prospectos/create.php - Crear prospecto

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../src/Notifications/core_activity_notifications.php';
require_once __DIR__ . '/../../src/CustomFields/CustomFieldService.php';
require_once __DIR__ . '/../../src/CRM/IdentityProfile.php';
require_once __DIR__ . '/../../src/CRM/CommercialIdentity.php';
require_once __DIR__ . '/../../src/CRM/CommercialIdentityService.php';

use App\CustomFields\CustomFieldService;
use App\CRM\IdentityProfile;
use App\CRM\CommercialIdentity;

$name = trim($_POST['name'] ?? '');
$first_name = trim((string) ($_POST['first_name'] ?? ''));
$last_name1 = trim((string) ($_POST['last_name1'] ?? ''));
$last_name2 = trim((string) ($_POST['last_name2'] ?? ''));
$dni = strtoupper(trim($_POST['dni'] ?? ''));
$document_type = IdentityProfile::normalizeDocumentType((string) ($_POST['document_type'] ?? ''));
$nationality = trim((string) ($_POST['nationality'] ?? ''));
$iban = IdentityProfile::normalizeIban((string) ($_POST['iban'] ?? ''));
$email = strtolower(trim($_POST['email'] ?? ''));
$phone = trim($_POST['phone'] ?? '');
$address = trim($_POST['address'] ?? '');
$zip_code = trim($_POST['zip_code'] ?? '');
$city = trim($_POST['city'] ?? '');
$province = trim($_POST['province'] ?? '');
$source = trim($_POST['source'] ?? '');
$status = strtolower(trim((string) ($_POST['status'] ?? 'nuevo')));
$prospect_type_input = strtolower(trim((string) ($_POST['prospect_type'] ?? 'persona')));
$is_autonomo = $prospect_type_input === 'autonomo';
$prospect_type = $prospect_type_input === 'empresa' ? 'empresa' : ($is_autonomo ? 'autonomo' : 'persona');
$notes = trim($_POST['notes'] ?? '');
$avatarStyle = CommercialIdentity::normalizeStyle((string) ($_POST['avatar_style'] ?? ''));
$label_ids = isset($_POST['label_ids']) && is_array($_POST['label_ids']) ? $_POST['label_ids'] : [];
$related_client_ids = isset($_POST['related_client_ids']) && is_array($_POST['related_client_ids']) ? $_POST['related_client_ids'] : [];
$related_prospect_ids = isset($_POST['related_prospect_ids']) && is_array($_POST['related_prospect_ids']) ? $_POST['related_prospect_ids'] : [];

if ($prospect_type === 'empresa') {
    $first_name = '';
    $last_name1 = '';
    $last_name2 = '';
} else {
    $name = trim(implode(' ', array_filter([$first_name, $last_name1, $last_name2], static fn (string $value): bool => $value !== '')));
}

if (!IdentityProfile::isAllowed($prospect_type, $document_type)) {
    return ['ok' => false, 'error' => 'El tipo de documento no corresponde al tipo de prospecto seleccionado.'];
}
if ($prospect_type === 'empresa' && $document_type !== 'cif') {
    return ['ok' => false, 'error' => 'Una empresa debe identificarse con CIF.'];
}
if ($document_type !== 'nie') {
    $nationality = '';
}
if (!IdentityProfile::isValidIban($iban)) {
    return ['ok' => false, 'error' => 'El IBAN no tiene un formato válido.'];
}

if ($name === '') {
    return ['ok' => false, 'error' => 'El nombre del prospecto es obligatorio.'];
}

if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    return ['ok' => false, 'error' => 'El correo electrónico no es válido.'];
}

$allowed_status = ['nuevo', 'contactado', 'calificado', 'descartado'];
if (!in_array($status, $allowed_status, true)) {
    $status = 'nuevo';
}

try {
    if ($dni !== '') {
        $check_dni = $pdo->prepare('SELECT COUNT(*) FROM prospects WHERE dni = ?');
        $check_dni->execute([$dni]);
        if ((int) $check_dni->fetchColumn() > 0) {
            return ['ok' => false, 'error' => 'Ya existe un prospecto con ese DNI/NIE.'];
        }
    }

    if ($email !== '') {
        $check_email = $pdo->prepare('SELECT COUNT(*) FROM prospects WHERE email = ?');
        $check_email->execute([$email]);
        if ((int) $check_email->fetchColumn() > 0) {
            return ['ok' => false, 'error' => 'Ya existe un prospecto con ese correo.'];
        }
    }

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        INSERT INTO prospects (name, first_name, last_name1, last_name2, prospect_type, dni, document_type, nationality, iban, email, phone, address, zip_code, city, province, source, status, notes, avatar_style, avatar_seed)
        VALUES (:name, :first_name, :last_name1, :last_name2, :prospect_type, :dni, :document_type, :nationality, :iban, :email, :phone, :address, :zip_code, :city, :province, :source, :status, :notes, :avatar_style, :avatar_seed)
    ");
    $stmt->execute([
        ':name' => $name,
        ':first_name' => $first_name !== '' ? $first_name : null,
        ':last_name1' => $last_name1 !== '' ? $last_name1 : null,
        ':last_name2' => $last_name2 !== '' ? $last_name2 : null,
        ':prospect_type' => $prospect_type,
        ':dni' => $dni !== '' ? $dni : null,
        ':document_type' => $document_type !== '' ? $document_type : null,
        ':nationality' => $nationality !== '' ? $nationality : null,
        ':iban' => $iban !== '' ? $iban : null,
        ':email' => $email !== '' ? $email : null,
        ':phone' => $phone !== '' ? $phone : null,
        ':address' => $address !== '' ? $address : null,
        ':zip_code' => $zip_code !== '' ? $zip_code : null,
        ':city' => $city !== '' ? $city : null,
        ':province' => $province !== '' ? $province : null,
        ':source' => $source !== '' ? $source : null,
        ':status' => $status,
        ':notes' => $notes !== '' ? $notes : null,
        ':avatar_style' => $avatarStyle,
        ':avatar_seed' => null,
    ]);

    $prospectId = (int) $pdo->lastInsertId();
    $pdo->prepare('UPDATE prospects SET avatar_seed = :seed WHERE id = :id')->execute([
        ':id' => $prospectId,
        ':seed' => CommercialIdentity::seedFor('prospect', $prospectId, $name),
    ]);
    $customFieldPayload = $_POST['custom_fields'] ?? [];
    if (!is_array($customFieldPayload)) {
        $customFieldPayload = [];
    }
    $customFieldResult = CustomFieldService::saveEntityValues($pdo, 'prospect', $prospectId, $customFieldPayload);
    if (!($customFieldResult['ok'] ?? false)) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => (string) ($customFieldResult['error'] ?? 'No se pudieron guardar los campos personalizados del prospecto.')];
    }
    $cleanLabelIds = array_values(array_unique(array_map('intval', $label_ids)));
    $cleanLabelIds = array_filter($cleanLabelIds, static fn (int $v) => $v > 0);
    $cleanClientIds = array_values(array_unique(array_filter(array_map('intval', $related_client_ids), static fn (int $v): bool => $v > 0)));
    $cleanProspectIds = array_values(array_unique(array_filter(array_map('intval', $related_prospect_ids), static fn (int $v): bool => $v > 0)));

    if (!empty($cleanLabelIds)) {
        $insertLabel = $pdo->prepare('INSERT INTO prospect_label_assignments (prospect_id, label_id) VALUES (:prospect_id, :label_id)');
        foreach ($cleanLabelIds as $labelId) {
            $insertLabel->execute([
                ':prospect_id' => $prospectId,
                ':label_id' => $labelId,
            ]);
        }
    }

    if ($prospect_type === 'empresa') {
        if (!empty($cleanClientIds)) {
            $placeholders = implode(',', array_fill(0, count($cleanClientIds), '?'));
            $checkClients = $pdo->prepare("
                SELECT id
                FROM clients
                WHERE id IN ($placeholders)
                  AND lifecycle_stage = 'cliente'
                  AND client_type IN ('persona', 'autonomo')
            ");
            $checkClients->execute($cleanClientIds);
            $validClientIds = array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $checkClients->fetchAll(PDO::FETCH_ASSOC));
            if (count($validClientIds) !== count($cleanClientIds)) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'Hay clientes asignados inválidos.'];
            }
            $insertClientLink = $pdo->prepare("
                INSERT INTO prospect_company_client_links (company_prospect_id, client_id)
                VALUES (:company_prospect_id, :client_id)
            ");
            foreach ($validClientIds as $clientId) {
                $insertClientLink->execute([
                    ':company_prospect_id' => $prospectId,
                    ':client_id' => $clientId,
                ]);
            }
        }

        if (!empty($cleanProspectIds)) {
            $placeholders = implode(',', array_fill(0, count($cleanProspectIds), '?'));
            $checkProspects = $pdo->prepare("
                SELECT id
                FROM prospects
                WHERE id IN ($placeholders)
            ");
            $checkProspects->execute($cleanProspectIds);
            $validProspectIds = array_values(array_filter(array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $checkProspects->fetchAll(PDO::FETCH_ASSOC)), static fn (int $v): bool => $v > 0));
            if (count($validProspectIds) !== count($cleanProspectIds)) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'Hay leads asignados inválidos.'];
            }
            $insertProspectLink = $pdo->prepare("
                INSERT INTO prospect_company_prospect_links (company_prospect_id, related_prospect_id)
                VALUES (:company_prospect_id, :related_prospect_id)
            ");
            foreach ($validProspectIds as $relatedProspectId) {
                if ($relatedProspectId === $prospectId) {
                    continue;
                }
                $insertProspectLink->execute([
                    ':company_prospect_id' => $prospectId,
                    ':related_prospect_id' => $relatedProspectId,
                ]);
            }
        }
    }

    if (isset($_FILES['avatar_file']) && is_array($_FILES['avatar_file'])) {
        $avatarResult = \App\CRM\CommercialIdentityService::update($pdo, 'prospect', $prospectId, isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0), array_merge($_POST, ['avatar_action' => 'photo']), $_FILES['avatar_file']);
        if (!($avatarResult['ok'] ?? false)) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => (string) ($avatarResult['error'] ?? 'No se pudo guardar la foto del prospecto.')];
        }
    }
    $pdo->commit();
    if (function_exists('app_cache')) {
        try { app_cache()->delete('dashboard:stats:v6'); } catch (Throwable $e) {}
    }
    $actorUserId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);
    $actorName = trim((string) ($current_user['name'] ?? $_SESSION['user_name'] ?? 'Equipo'));
    if ($actorName === '') {
        $actorName = 'Equipo';
    }
    $targets = core_notif_admin_user_ids($pdo);
    core_notif_push_users(
        $pdo,
        $targets,
        'Nuevo prospecto',
        $actorName . ' creó "' . mb_substr($name, 0, 100, 'UTF-8') . '"',
        'router.php?view=prospectos&modo=detalle&id=' . $prospectId,
        'prospect:create',
        $actorUserId,
        [['entity_type' => 'prospect', 'entity_id' => $prospectId]],
        'in_app'
    );
    return ['ok' => true, 'error' => null];
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Error al crear prospecto: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear el prospecto.'];
}
