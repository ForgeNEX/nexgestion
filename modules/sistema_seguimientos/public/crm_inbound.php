<?php
/**
 * Endpoint público — webhook entrante desde CRM externos.
 * Alias canónico: crm/inbound
 *
 *   POST application/json
 *   Header X-Gpc-Inbound-Token: <token-configurado-en-settings>
 *
 *   Payload genérico aceptado:
 *     { "provider":"hubspot|pipedrive|custom",
 *       "external_id": 123,
 *       "name":..., "email":..., "phone":..., "company":..., "notes":...,
 *       "sector_slug":..., "section":... }
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/../views/_helpers.php';
require_once __DIR__ . '/../actions/_common.php';
header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405); echo json_encode(['ok' => false, 'error' => 'POST only']); exit;
}

$expected = (string)gpc_get_setting($pdo, 'crm_inbound_token', '');
$provided = (string)($_SERVER['HTTP_X_GPC_INBOUND_TOKEN'] ?? $_GET['token'] ?? '');
if ($expected === '') { http_response_code(503); echo json_encode(['ok' => false, 'error' => 'inbound token not configured']); exit; }
if (!hash_equals($expected, $provided)) { http_response_code(401); echo json_encode(['ok' => false, 'error' => 'invalid inbound token']); exit; }

$body = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($body)) { http_response_code(422); echo json_encode(['ok' => false, 'error' => 'invalid json body']); exit; }

$provider = (string)($body['provider'] ?? 'custom');
$externalId = (int)($body['external_id'] ?? 0);
$name  = trim((string)($body['name'] ?? ''));
$email = trim((string)($body['email'] ?? ''));
if ($name === '' && $email === '') { http_response_code(422); echo json_encode(['ok' => false, 'error' => 'name or email required']); exit; }

// Buscar match: por external_id en history meta, luego por email/teléfono
$existingId = 0;
try {
    if ($externalId > 0) {
        $st = $pdo->prepare("SELECT prospect_id FROM mod_gpc_history WHERE event_type = 'crm_exported' AND meta LIKE ? ORDER BY id DESC LIMIT 1");
        $st->execute(['%"external_id":' . $externalId . '%']);
        $existingId = (int)($st->fetchColumn() ?: 0);
    }
    if (!$existingId && $email !== '') {
        $st = $pdo->prepare("SELECT id FROM mod_gpc_prospects WHERE email = ? LIMIT 1");
        $st->execute([$email]);
        $existingId = (int)($st->fetchColumn() ?: 0);
    }
} catch (Throwable $e) {}

$prefix = (string)gpc_get_setting($pdo, 'default_phone_prefix', '+34');
$phone  = gpc_normalize_phone((string)($body['phone'] ?? ''), $prefix);
$company = trim((string)($body['company'] ?? ''));
$notes = trim((string)($body['notes'] ?? ''));

// Resolver sector por slug si llega
$sectorId = null;
if (!empty($body['sector_slug'])) {
    try {
        $st = $pdo->prepare("SELECT id FROM mod_gpc_sectors WHERE slug = ? AND parent_id IS NULL LIMIT 1");
        $st->execute([(string)$body['sector_slug']]);
        $sectorId = (int)($st->fetchColumn() ?: 0) ?: null;
    } catch (Throwable $e) {}
}

try {
    if ($existingId > 0) {
        $pdo->prepare("UPDATE mod_gpc_prospects SET
                          name = COALESCE(NULLIF(?, ''), name),
                          email = COALESCE(NULLIF(?, ''), email),
                          mobile_phone = COALESCE(?, mobile_phone),
                          company_name = COALESCE(NULLIF(?, ''), company_name),
                          notes = COALESCE(NULLIF(?, ''), notes),
                          sector_id = COALESCE(?, sector_id),
                          updated_at = CURRENT_TIMESTAMP
                       WHERE id = ?")
            ->execute([$name, $email, $phone, $company, $notes, $sectorId, $existingId]);
        gpc_log_event($pdo, $existingId, 'crm_inbound', "Update desde $provider", ['provider' => $provider, 'external_id' => $externalId]);
        echo json_encode(['ok' => true, 'action' => 'updated', 'id' => $existingId]); exit;
    }

    // Crear nuevo
    $pdo->prepare("INSERT INTO mod_gpc_prospects (type, name, company_name, email, mobile_phone, sector_id, section, status, source, lead_score, notes)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?)")
        ->execute(['COMPANY', $name ?: ($email ?: 'Contacto'), $company ?: null, $email ?: null, $phone, $sectorId, 'PROSPECTS', 'NUEVO', 'crm_inbound:' . $provider, 'cold', $notes ?: null]);
    $newId = (int)$pdo->lastInsertId();
    gpc_log_event($pdo, $newId, 'crm_inbound', "Creado desde $provider", ['provider' => $provider, 'external_id' => $externalId]);
    echo json_encode(['ok' => true, 'action' => 'created', 'id' => $newId]);
    exit;
} catch (Throwable $e) {
    http_response_code(500); echo json_encode(['ok' => false, 'error' => 'persist failed: ' . $e->getMessage()]); exit;
}
