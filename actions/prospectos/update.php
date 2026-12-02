<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/prospectos/update.php - Actualizar prospecto

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../src/Audit/entity_snapshots.php';
require_once __DIR__ . '/../../src/Notifications/core_activity_notifications.php';
require_once __DIR__ . '/../../src/CustomFields/CustomFieldService.php';
require_once __DIR__ . '/../../src/CRM/IdentityProfile.php';
require_once __DIR__ . '/../../src/CRM/CommercialIdentityService.php';

use App\CustomFields\CustomFieldService;
use App\CRM\IdentityProfile;

$id = (int) ($_POST['id'] ?? 0);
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

if ($id <= 0 || $name === '') {
    return ['ok' => false, 'error' => 'Datos incompletos para actualizar el prospecto.'];
}

if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    return ['ok' => false, 'error' => 'El correo electrónico no es válido.'];
}

$allowed_status = ['nuevo', 'contactado', 'calificado', 'descartado'];
if (!in_array($status, $allowed_status, true)) {
    $status = 'nuevo';
}

try {
    entity_snapshots_ensure_table($pdo);
    $currentStmt = $pdo->prepare('SELECT * FROM prospects WHERE id = :id LIMIT 1');
    $currentStmt->execute([':id' => $id]);
    $current = $currentStmt->fetch(PDO::FETCH_ASSOC);
    if (!$current) {
        return ['ok' => false, 'error' => 'El prospecto no existe.'];
    }

    $isConverted = !empty($current['converted_client_id']) || (($current['status'] ?? '') === 'convertido');
    if ($isConverted) {
        return ['ok' => false, 'error' => 'Este prospecto ya está convertido. Edita el cliente resultante.'];
    }

    if ($dni !== '') {
        $check_dni = $pdo->prepare('SELECT COUNT(*) FROM prospects WHERE dni = ? AND id != ?');
        $check_dni->execute([$dni, $id]);
        if ((int) $check_dni->fetchColumn() > 0) {
            return ['ok' => false, 'error' => 'El DNI/NIE ya está en uso por otro prospecto.'];
        }
    }

    if ($email !== '') {
        $check_email = $pdo->prepare('SELECT COUNT(*) FROM prospects WHERE email = ? AND id != ?');
        $check_email->execute([$email, $id]);
        if ((int) $check_email->fetchColumn() > 0) {
            return ['ok' => false, 'error' => 'El correo ya está en uso por otro prospecto.'];
        }
    }

    $labelsBeforeStmt = $pdo->prepare('SELECT label_id FROM prospect_label_assignments WHERE prospect_id = :id ORDER BY label_id ASC');
    $labelsBeforeStmt->execute([':id' => $id]);
    $labels_before = array_map(static fn ($r): int => (int) ($r['label_id'] ?? 0), $labelsBeforeStmt->fetchAll(PDO::FETCH_ASSOC));
    $clientLinksBeforeStmt = $pdo->prepare('SELECT client_id FROM prospect_company_client_links WHERE company_prospect_id = :id ORDER BY client_id ASC');
    $clientLinksBeforeStmt->execute([':id' => $id]);
    $client_links_before = array_map(static fn ($r): int => (int) ($r['client_id'] ?? 0), $clientLinksBeforeStmt->fetchAll(PDO::FETCH_ASSOC));
    $prospectLinksBeforeStmt = $pdo->prepare('SELECT related_prospect_id FROM prospect_company_prospect_links WHERE company_prospect_id = :id ORDER BY related_prospect_id ASC');
    $prospectLinksBeforeStmt->execute([':id' => $id]);
    $prospect_links_before = array_map(static fn ($r): int => (int) ($r['related_prospect_id'] ?? 0), $prospectLinksBeforeStmt->fetchAll(PDO::FETCH_ASSOC));

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("UPDATE prospects
        SET name = :name,
            first_name = :first_name,
            last_name1 = :last_name1,
            last_name2 = :last_name2,
            prospect_type = :prospect_type,
            dni = :dni,
            document_type = :document_type,
            nationality = :nationality,
            iban = :iban,
            email = :email,
            phone = :phone,
            address = :address,
            zip_code = :zip_code,
            city = :city,
            province = :province,
            source = :source,
            status = :status,
            notes = :notes
        WHERE id = :id");
    $stmt->execute([
        ':id' => $id,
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
    ]);

    $customFieldPayload = $_POST['custom_fields'] ?? [];
    if (!is_array($customFieldPayload)) {
        $customFieldPayload = [];
    }
    $customFieldResult = CustomFieldService::saveEntityValues($pdo, 'prospect', $id, $customFieldPayload);
    if (!($customFieldResult['ok'] ?? false)) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => (string) ($customFieldResult['error'] ?? 'No se pudieron guardar los campos personalizados del prospecto.')];
    }

    $pdo->prepare('DELETE FROM prospect_label_assignments WHERE prospect_id = :prospect_id')->execute([':prospect_id' => $id]);
    $pdo->prepare('DELETE FROM prospect_company_client_links WHERE company_prospect_id = :company_prospect_id')->execute([':company_prospect_id' => $id]);
    $pdo->prepare('DELETE FROM prospect_company_prospect_links WHERE company_prospect_id = :company_prospect_id')->execute([':company_prospect_id' => $id]);

    $cleanLabelIds = array_values(array_filter(array_unique(array_map('intval', $label_ids)), static fn (int $v): bool => $v > 0));
    $cleanClientIds = array_values(array_filter(array_unique(array_map('intval', $related_client_ids)), static fn (int $v): bool => $v > 0));
    $cleanProspectIds = array_values(array_filter(array_unique(array_map('intval', $related_prospect_ids)), static fn (int $v): bool => $v > 0));

    if (!empty($cleanLabelIds)) {
        $insertLabel = $pdo->prepare('INSERT INTO prospect_label_assignments (prospect_id, label_id) VALUES (:prospect_id, :label_id)');
        foreach ($cleanLabelIds as $labelId) {
            $insertLabel->execute([':prospect_id' => $id, ':label_id' => $labelId]);
        }
    }

    if ($prospect_type === 'empresa') {
        if (!empty($cleanClientIds)) {
            $placeholders = implode(',', array_fill(0, count($cleanClientIds), '?'));
            $checkClients = $pdo->prepare("SELECT id FROM clients WHERE id IN ($placeholders) AND lifecycle_stage = 'cliente' AND client_type IN ('persona', 'autonomo')");
            $checkClients->execute($cleanClientIds);
            $validClientIds = array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $checkClients->fetchAll(PDO::FETCH_ASSOC));
            if (count($validClientIds) !== count($cleanClientIds)) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'Hay representantes inválidos.'];
            }
            $insertClientLink = $pdo->prepare('INSERT INTO prospect_company_client_links (company_prospect_id, client_id) VALUES (:company_prospect_id, :client_id)');
            foreach ($validClientIds as $clientId) {
                $insertClientLink->execute([':company_prospect_id' => $id, ':client_id' => $clientId]);
            }
        }

        if (!empty($cleanProspectIds)) {
            $cleanProspectIds = array_values(array_filter($cleanProspectIds, static fn (int $prospectId): bool => $prospectId !== $id));
            if (!empty($cleanProspectIds)) {
                $placeholders = implode(',', array_fill(0, count($cleanProspectIds), '?'));
                $checkProspects = $pdo->prepare("SELECT id FROM prospects WHERE id IN ($placeholders)");
                $checkProspects->execute($cleanProspectIds);
                $validProspectIds = array_values(array_filter(array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $checkProspects->fetchAll(PDO::FETCH_ASSOC)), static fn (int $v): bool => $v > 0));
                if (count($validProspectIds) !== count($cleanProspectIds)) {
                    $pdo->rollBack();
                    return ['ok' => false, 'error' => 'Hay leads asignados inválidos.'];
                }
                $insertProspectLink = $pdo->prepare('INSERT INTO prospect_company_prospect_links (company_prospect_id, related_prospect_id) VALUES (:company_prospect_id, :related_prospect_id)');
                foreach ($validProspectIds as $relatedProspectId) {
                    $insertProspectLink->execute([':company_prospect_id' => $id, ':related_prospect_id' => $relatedProspectId]);
                }
            }
        }
    }

    $afterStmt = $pdo->prepare('SELECT * FROM prospects WHERE id = :id LIMIT 1');
    $afterStmt->execute([':id' => $id]);
    $prospect_after = $afterStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $labelsAfterStmt = $pdo->prepare('SELECT label_id FROM prospect_label_assignments WHERE prospect_id = :id ORDER BY label_id ASC');
    $labelsAfterStmt->execute([':id' => $id]);
    $labels_after = array_map(static fn ($r): int => (int) ($r['label_id'] ?? 0), $labelsAfterStmt->fetchAll(PDO::FETCH_ASSOC));
    $clientLinksAfterStmt = $pdo->prepare('SELECT client_id FROM prospect_company_client_links WHERE company_prospect_id = :id ORDER BY client_id ASC');
    $clientLinksAfterStmt->execute([':id' => $id]);
    $client_links_after = array_map(static fn ($r): int => (int) ($r['client_id'] ?? 0), $clientLinksAfterStmt->fetchAll(PDO::FETCH_ASSOC));
    $prospectLinksAfterStmt = $pdo->prepare('SELECT related_prospect_id FROM prospect_company_prospect_links WHERE company_prospect_id = :id ORDER BY related_prospect_id ASC');
    $prospectLinksAfterStmt->execute([':id' => $id]);
    $prospect_links_after = array_map(static fn ($r): int => (int) ($r['related_prospect_id'] ?? 0), $prospectLinksAfterStmt->fetchAll(PDO::FETCH_ASSOC));

    if (array_key_exists('avatar_style', $_POST) || isset($_FILES['avatar_file'])) {
        $avatarResult = \App\CRM\CommercialIdentityService::update($pdo, 'prospect', $id, isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0), $_POST, isset($_FILES['avatar_file']) && is_array($_FILES['avatar_file']) ? $_FILES['avatar_file'] : null);
        if (!($avatarResult['ok'] ?? false)) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => (string) ($avatarResult['error'] ?? 'No se pudo guardar la foto del prospecto.')];
        }
    }
    $pdo->commit();

    entity_snapshots_save(
        $pdo,
        'prospect',
        $id,
        'before_update',
        [
            'row' => $current,
            'label_ids' => $labels_before,
            'related_client_ids' => $client_links_before,
            'related_prospect_ids' => $prospect_links_before,
        ],
        entity_snapshots_diff_assoc(
            [
                'row' => $current,
                'label_ids' => $labels_before,
                'related_client_ids' => $client_links_before,
                'related_prospect_ids' => $prospect_links_before,
            ],
            [
                'row' => $prospect_after,
                'label_ids' => $labels_after,
                'related_client_ids' => $client_links_after,
                'related_prospect_ids' => $prospect_links_after,
            ]
        )
    );

    $actorUserId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);
    $actorName = trim((string) ($current_user['name'] ?? $_SESSION['user_name'] ?? 'Equipo'));
    if ($actorName === '') {
        $actorName = 'Equipo';
    }
    $targets = core_notif_admin_user_ids($pdo);
    $linkedClientId = 0;
    try {
        $stmtLinked = $pdo->prepare('SELECT client_id FROM prospects WHERE id = :id LIMIT 1');
        $stmtLinked->execute([':id' => $id]);
        $linkedClientId = (int) ($stmtLinked->fetchColumn() ?: 0);
    } catch (Throwable $e) {
        $linkedClientId = 0;
    }
    if ($linkedClientId > 0) {
        foreach (core_notif_client_staff_user_ids($pdo, $linkedClientId) as $uid) {
            $targets[] = (int) $uid;
        }
    }
    core_notif_push_users(
        $pdo,
        $targets,
        'Prospecto actualizado',
        $actorName . ' actualizó "' . mb_substr($name, 0, 100, 'UTF-8') . '"',
        'router.php?view=prospectos&modo=detalle&id=' . $id,
        'prospect:update',
        $actorUserId,
        [['entity_type' => 'prospect', 'entity_id' => $id]],
        'in_app'
    );
    return ['ok' => true, 'error' => null];
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Error al actualizar prospecto: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar el prospecto.'];
}
