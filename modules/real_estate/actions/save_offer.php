<?php
/** Registra una oferta vinculada al inmueble y, si está disponible, crea su propuesta comercial en el core. */

declare(strict_types=1);

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/_guard.php';

$guard = real_estate_action_bootstrap(__FILE__, ['re_form.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

re_ensure_schema($pdo);
$propertyId = (int) ($_POST['property_id'] ?? 0);
$offerId = (int) ($_POST['offer_id'] ?? 0);
$clientId = (int) ($_POST['client_id'] ?? 0);
$prospectId = (int) ($_POST['prospect_id'] ?? 0);
$status = trim((string) ($_POST['status'] ?? 'draft'));
$offeredPrice = (float) re_normalize_nullable_number($_POST['offered_price'] ?? '', false);
$depositAmount = re_normalize_nullable_number($_POST['deposit_amount'] ?? '', false);
$counterOfferPrice = re_normalize_nullable_number($_POST['counter_offer_price'] ?? '', false);
$validUntil = re_normalize_date((string) ($_POST['valid_until'] ?? ''));
$financingStatus = trim((string) ($_POST['financing_status'] ?? ''));
$conditions = trim((string) ($_POST['conditions'] ?? ''));
$userId = isset($current_user_id) ? (int) $current_user_id : 0;

if (!re_property_exists($pdo, $propertyId)) {
    return ['ok' => false, 'error' => 'El inmueble seleccionado no existe.'];
}
if ($clientId <= 0 && $prospectId <= 0) {
    return ['ok' => false, 'error' => 'La oferta debe vincularse a un cliente o prospecto.'];
}
if ($clientId > 0 && $prospectId > 0) {
    return ['ok' => false, 'error' => 'Selecciona un solo destinatario para la oferta.'];
}
if ($offeredPrice <= 0) {
    return ['ok' => false, 'error' => 'El importe de la oferta debe ser mayor que cero.'];
}
if (!isset(re_get_offer_status_options()[$status])) {
    $status = 'draft';
}
if (!isset(re_get_financing_status_options()[$financingStatus])) {
    $financingStatus = '';
}

try {
    $entityTable = $clientId > 0 ? 'clients' : 'prospects';
    $entityId = $clientId > 0 ? $clientId : $prospectId;
    $entityStmt = $pdo->prepare('SELECT id, name, email FROM ' . $entityTable . ' WHERE id = :id LIMIT 1');
    $entityStmt->execute([':id' => $entityId]);
    $entity = $entityStmt->fetch(PDO::FETCH_ASSOC);
    if (!$entity) {
        return ['ok' => false, 'error' => 'El cliente o prospecto seleccionado no existe.'];
    }
    $propertyStmt = $pdo->prepare('SELECT id, title, ref_code, transaction_type, price FROM mod_re_properties WHERE id = :id LIMIT 1');
    $propertyStmt->execute([':id' => $propertyId]);
    $property = $propertyStmt->fetch(PDO::FETCH_ASSOC) ?: [];

    if ($offerId > 0) {
        $stmt = $pdo->prepare('UPDATE mod_re_property_offers SET client_id = :client_id, prospect_id = :prospect_id, status = :status, offered_price = :offered_price, deposit_amount = :deposit_amount, counter_offer_price = :counter_offer_price, valid_until = :valid_until, financing_status = :financing_status, conditions = :conditions, updated_at = CURRENT_TIMESTAMP WHERE id = :id AND property_id = :property_id');
        $stmt->execute([
            ':client_id' => $clientId > 0 ? $clientId : null,
            ':prospect_id' => $prospectId > 0 ? $prospectId : null,
            ':status' => $status,
            ':offered_price' => $offeredPrice,
            ':deposit_amount' => $depositAmount,
            ':counter_offer_price' => $counterOfferPrice,
            ':valid_until' => $validUntil,
            ':financing_status' => $financingStatus !== '' ? $financingStatus : null,
            ':conditions' => $conditions !== '' ? $conditions : null,
            ':id' => $offerId,
            ':property_id' => $propertyId,
        ]);
    } else {
        $stmt = $pdo->prepare('INSERT INTO mod_re_property_offers (property_id, client_id, prospect_id, status, offered_price, deposit_amount, counter_offer_price, valid_until, financing_status, conditions, submitted_at, created_by_user_id) VALUES (:property_id, :client_id, :prospect_id, :status, :offered_price, :deposit_amount, :counter_offer_price, :valid_until, :financing_status, :conditions, :submitted_at, :created_by_user_id)');
        $stmt->execute([
            ':property_id' => $propertyId,
            ':client_id' => $clientId > 0 ? $clientId : null,
            ':prospect_id' => $prospectId > 0 ? $prospectId : null,
            ':status' => $status,
            ':offered_price' => $offeredPrice,
            ':deposit_amount' => $depositAmount,
            ':counter_offer_price' => $counterOfferPrice,
            ':valid_until' => $validUntil,
            ':financing_status' => $financingStatus !== '' ? $financingStatus : null,
            ':conditions' => $conditions !== '' ? $conditions : null,
            ':submitted_at' => in_array($status, ['submitted', 'countered'], true) ? date('Y-m-d H:i:s') : null,
            ':created_by_user_id' => $userId > 0 ? $userId : null,
        ]);
        $offerId = (int) $pdo->lastInsertId();
        $reference = 'OF-' . date('Y') . '-' . str_pad((string) $offerId, 5, '0', STR_PAD_LEFT);
        $pdo->prepare('UPDATE mod_re_property_offers SET offer_reference = :reference WHERE id = :id')->execute([':reference' => $reference, ':id' => $offerId]);

        if (re_table_exists($pdo, 'core_proposals') && re_table_exists($pdo, 'core_proposal_items') && re_has_column($pdo, 'core_proposals', 'footer_terms')) {
            try {
                require_once __DIR__ . '/../../../src/Application/Service/CommercialDocumentService.php';
                $documentService = new \App\Application\Service\CommercialDocumentService($pdo);
                $documentResult = $documentService->create('proposal', [
                    'title' => 'Oferta ' . $reference . ' · ' . (string) ($property['title'] ?? 'Inmueble'),
                    'description' => 'Oferta vinculada al inmueble ' . (string) ($property['ref_code'] ?? '') . '. ' . $conditions,
                    'footer_terms' => $validUntil ? 'Oferta válida hasta ' . $validUntil . '.' : null,
                    'status' => $status === 'submitted' ? 'sent' : 'draft',
                    'currency' => 'EUR',
                    'client_id' => $clientId,
                    'prospect_id' => $prospectId,
                    'valid_until' => $validUntil,
                    'items' => [[
                        'concept' => 'Oferta por inmueble ' . (string) ($property['ref_code'] ?: ($property['title'] ?? 'Inmueble')),
                        'qty' => 1,
                        'unit_price' => $offeredPrice,
                        'tax_percent' => 0,
                    ]],
                ], $userId);
                if (($documentResult['ok'] ?? false) && (int) ($documentResult['data']['id'] ?? 0) > 0) {
                    $pdo->prepare('UPDATE mod_re_property_offers SET core_proposal_id = :proposal_id WHERE id = :id')->execute([':proposal_id' => (int) $documentResult['data']['id'], ':id' => $offerId]);
                }
            } catch (Throwable $e) {
                error_log('real_estate core offer proposal fallback: ' . $e->getMessage());
            }
        }
    }

    re_record_activity($pdo, $propertyId, 'offer_created', 'Oferta inmobiliaria registrada', number_format($offeredPrice, 2, ',', '.') . ' EUR · ' . (string) ($entity['name'] ?? 'Destinatario'), ['offer_id' => $offerId, 'status' => $status, 'offered_price' => $offeredPrice], $userId);
    $_GET['id'] = $propertyId;
    return ['ok' => true, 'id' => $propertyId, 'offer_id' => $offerId, 'message' => 'Oferta guardada correctamente.'];
} catch (Throwable $e) {
    error_log('Error saving real_estate offer: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la oferta.'];
}
