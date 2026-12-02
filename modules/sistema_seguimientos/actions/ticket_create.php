<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';

$prospectId = (int)gpc_post('prospect_id', 0);
$title      = trim((string)gpc_post('title', ''));
if ($prospectId <= 0 || $title === '') return ['ok' => false, 'error' => 'Faltan datos.'];
$body     = trim((string)gpc_post('body', '')) ?: null;
$priority = (string)gpc_post('priority', 'normal');
if (!in_array($priority, ['low','normal','high'], true)) $priority = 'normal';
$userId = (int)($_SESSION['user_id'] ?? 0) ?: null;

try {
    $pdo->prepare("INSERT INTO mod_gpc_ticket_links (prospect_id, title, body, priority, created_by)
                   VALUES (?,?,?,?,?)")
        ->execute([$prospectId, $title, $body, $priority, $userId]);
    $localId = (int)$pdo->lastInsertId();

    // Integración best-effort con un módulo Tickets externo del CRM.
    // Si existe un setting con endpoint, hacemos POST JSON y guardamos external_id.
    $external = trim((string)gpc_get_setting($pdo, 'tickets_external_endpoint', ''));
    if ($external !== '' && filter_var($external, FILTER_VALIDATE_URL)) {
        $payload = json_encode([
            'title'    => $title, 'body' => $body, 'priority' => $priority,
            'prospect_id' => $prospectId, 'source' => 'gestion_prospectos_clientes',
        ], JSON_UNESCAPED_UNICODE);
        $ctx = stream_context_create(['http' => [
            'method' => 'POST', 'header' => "Content-Type: application/json\r\n",
            'content' => $payload, 'timeout' => 4, 'ignore_errors' => true,
        ]]);
        $resp = @file_get_contents($external, false, $ctx);
        if ($resp) {
            $d = json_decode($resp, true);
            $extId = (int)($d['id'] ?? $d['ticket_id'] ?? 0);
            if ($extId > 0) {
                $pdo->prepare("UPDATE mod_gpc_ticket_links SET external_id = ? WHERE id = ?")
                    ->execute([$extId, $localId]);
            }
        }
    }

    gpc_log_event($pdo, $prospectId, 'ticket_created', "Ticket creado: $title", [
        'ticket_id' => $localId, 'priority' => $priority,
    ]);
    return ['ok' => true, 'message' => 'Ticket vinculado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo crear: ' . $e->getMessage()];
}
