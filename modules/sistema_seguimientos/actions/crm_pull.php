<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_config.gestionar'], ['GET', 'POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Pull bidireccional desde el CRM externo. Para provider='custom' hace GET al
 * endpoint configurado y aplica updates; para hubspot/pipedrive devuelve stub.
 *
 *   GET ?cron=1  → JSON
 *   POST         → flash + tab integrations
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

$provider = (string)gpc_get_setting($pdo, 'crm_export_provider', 'none');
$endpoint = (string)gpc_get_setting($pdo, 'crm_export_endpoint', '');
$token    = (string)gpc_get_setting($pdo, 'crm_export_token', '');
$cron = (string)($_GET['cron'] ?? '') === '1';

$stats = ['provider' => $provider, 'received' => 0, 'updated' => 0, 'created' => 0, 'errors' => 0, 'message' => ''];

if ($provider !== 'custom') {
    $stats['message'] = 'Pull bidireccional sólo implementado para provider=custom. Para HubSpot/Pipedrive usa el webhook inbound public/crm_inbound.php';
    if ($cron) { header('Content-Type: application/json'); echo json_encode(['ok' => true] + $stats); exit; }
    $_GET['tab'] = 'integrations';
    return ['ok' => true, 'message' => $stats['message']];
}
if (!filter_var($endpoint, FILTER_VALIDATE_URL)) {
    if ($cron) { header('Content-Type: application/json'); echo json_encode(['ok' => false, 'error' => 'endpoint inválido']); exit; }
    return ['ok' => false, 'error' => 'Endpoint custom inválido.'];
}

$ctx = stream_context_create(['http' => [
    'method' => 'GET',
    'header' => "Accept: application/json\r\n" . ($token !== '' ? "X-Api-Token: $token\r\n" : ''),
    'timeout' => 6, 'ignore_errors' => true,
]]);
$resp = @file_get_contents($endpoint, false, $ctx);
if ($resp === false) {
    if ($cron) { header('Content-Type: application/json'); echo json_encode(['ok' => false, 'error' => 'no response']); exit; }
    return ['ok' => false, 'error' => 'El endpoint no respondió.'];
}
$data = json_decode($resp, true);
$rows = is_array($data['data'] ?? null) ? $data['data'] : (is_array($data) ? $data : []);

$prefix = (string)gpc_get_setting($pdo, 'default_phone_prefix', '+34');
foreach ($rows as $row) {
    if (!is_array($row)) continue;
    $stats['received']++;
    $extId = (int)($row['external_id'] ?? $row['id'] ?? 0);
    $email = trim((string)($row['email'] ?? ''));
    $name  = trim((string)($row['name'] ?? ''));
    $phone = gpc_normalize_phone((string)($row['phone'] ?? ''), $prefix);
    $existingId = 0;
    try {
        if ($extId > 0) {
            $st = $pdo->prepare("SELECT prospect_id FROM mod_gpc_history WHERE event_type = 'crm_exported' AND meta LIKE ? ORDER BY id DESC LIMIT 1");
            $st->execute(['%"external_id":' . $extId . '%']);
            $existingId = (int)($st->fetchColumn() ?: 0);
        }
        if (!$existingId && $email !== '') {
            $st = $pdo->prepare("SELECT id FROM mod_gpc_prospects WHERE email = ? LIMIT 1");
            $st->execute([$email]);
            $existingId = (int)($st->fetchColumn() ?: 0);
        }
        if ($existingId > 0) {
            $pdo->prepare("UPDATE mod_gpc_prospects SET
                              name = COALESCE(NULLIF(?, ''), name),
                              email = COALESCE(NULLIF(?, ''), email),
                              mobile_phone = COALESCE(?, mobile_phone),
                              updated_at = CURRENT_TIMESTAMP
                           WHERE id = ?")
                ->execute([$name, $email, $phone, $existingId]);
            gpc_log_event($pdo, $existingId, 'crm_pulled', "Update vía pull desde $provider", ['external_id' => $extId]);
            $stats['updated']++;
        } else {
            $pdo->prepare("INSERT INTO mod_gpc_prospects (type, name, email, mobile_phone, section, status, source, lead_score)
                           VALUES (?,?,?,?,?,?,?,?)")
                ->execute(['COMPANY', $name ?: ($email ?: 'Contacto'), $email ?: null, $phone, 'PROSPECTS', 'NUEVO', 'crm_pull:' . $provider, 'cold']);
            $newId = (int)$pdo->lastInsertId();
            gpc_log_event($pdo, $newId, 'crm_pulled', "Creado vía pull desde $provider", ['external_id' => $extId]);
            $stats['created']++;
        }
    } catch (Throwable $e) { $stats['errors']++; }
}

if ($cron) { header('Content-Type: application/json'); echo json_encode(['ok' => true] + $stats); exit; }
$_GET['tab'] = 'integrations';
return [
    'ok' => true,
    'message' => 'Pull terminado · recibidos ' . $stats['received'] . ' · creados ' . $stats['created'] . ' · actualizados ' . $stats['updated'] . ($stats['errors'] ? ' · errores ' . $stats['errors'] : ''),
];
