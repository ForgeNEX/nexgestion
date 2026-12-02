<?php
/** Cambia el estado comercial de una oferta inmobiliaria. */

declare(strict_types=1);

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/_guard.php';

$guard = real_estate_action_bootstrap(__FILE__, ['re_form.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

re_ensure_schema($pdo);
$offerId = (int) ($_POST['offer_id'] ?? 0);
$propertyId = (int) ($_POST['property_id'] ?? 0);
$status = trim((string) ($_POST['status'] ?? 'draft'));
if ($offerId <= 0 || !isset(re_get_offer_status_options()[$status])) {
    return ['ok' => false, 'error' => 'Oferta o estado no válidos.'];
}

try {
    $find = $pdo->prepare('SELECT property_id, core_proposal_id FROM mod_re_property_offers WHERE id = :id LIMIT 1');
    $find->execute([':id' => $offerId]);
    $offer = $find->fetch(PDO::FETCH_ASSOC);
    if (!$offer) {
        return ['ok' => false, 'error' => 'La oferta no existe.'];
    }
    $propertyId = (int) ($offer['property_id'] ?? $propertyId);
    $stmt = $pdo->prepare('UPDATE mod_re_property_offers SET status = :status, responded_at = CASE WHEN :responded_status IN (\'accepted\', \'rejected\', \'countered\') THEN CURRENT_TIMESTAMP ELSE responded_at END, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
    $stmt->execute([':status' => $status, ':responded_status' => $status, ':id' => $offerId]);
    $coreProposalId = (int) ($offer['core_proposal_id'] ?? 0);
    if ($coreProposalId > 0 && re_table_exists($pdo, 'core_proposals')) {
        try {
            require_once __DIR__ . '/../../../src/Application/Service/CommercialDocumentService.php';
            $documentService = new \App\Application\Service\CommercialDocumentService($pdo);
            $coreStatus = match ($status) {
                'submitted' => 'sent',
                'accepted' => 'accepted',
                'rejected' => 'rejected',
                'withdrawn', 'expired' => 'cancelled',
                default => 'draft',
            };
            $documentService->update('proposal', $coreProposalId, ['status' => $coreStatus], isset($current_user_id) ? (int) $current_user_id : 0);
        } catch (Throwable $e) {
            error_log('real_estate core offer status sync: ' . $e->getMessage());
        }
    }
    re_record_activity($pdo, $propertyId, 'offer_status_changed', 'Estado de oferta actualizado', re_get_offer_status_options()[$status] ?? $status, ['offer_id' => $offerId, 'status' => $status], isset($current_user_id) ? (int) $current_user_id : 0);
    $_GET['id'] = $propertyId;
    return ['ok' => true, 'id' => $propertyId, 'message' => 'Estado de la oferta actualizado.'];
} catch (Throwable $e) {
    error_log('Error updating real_estate offer status: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar la oferta.'];
}
