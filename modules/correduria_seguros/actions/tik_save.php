<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_tickets.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * TICKETS · alta de ticket (modal del listado o fetch).
 * POST client_id + title (+description, category, priority, origin, agent_id,
 * policy_id, siniestro_id opcionales). Numeración TKT-YYYY-NNNN vía cs_number.
 * Éxito → {ok:true,id} (el JS navega al detalle); con HTMX → HX-Redirect.
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('crear');
$in = fn(string $k) => trim((string)($_POST[$k] ?? ''));
$errors = [];

$clientId = (int)($_POST['client_id'] ?? 0);
$cli = $clientId > 0 ? cs_fetch('cs_clients', $clientId) : null;
if (!$cli) $errors['client_id'] = 'Selecciona el cliente del ticket.';

$title = $in('title');
if ($title === '') $errors['title'] = 'El asunto es obligatorio.';

$category = $in('category');
if (!isset(cs_ticket_categories()[$category])) $category = 'consulta_poliza';
$priority = $in('priority');
if (!isset(cs_priorities()[$priority])) $priority = 'media';
$origin = $in('origin');
if (!isset(cs_ticket_origins()[$origin])) $origin = 'agente';

$agentId = (int)($_POST['agent_id'] ?? 0);
if ($agentId > 0 && !cs_fetch('cs_agents', $agentId, true)) $errors['agent_id'] = 'Agente no válido.';

$policyId = (int)($_POST['policy_id'] ?? 0);
if ($policyId > 0) {
    $pol = cs_fetch('cs_polizas', $policyId);
    if (!$pol) $errors['policy_id'] = 'Póliza no encontrada.';
    elseif ($cli && (int)$pol['client_id'] !== $clientId) $errors['policy_id'] = 'La póliza pertenece a otro cliente.';
}
$siniestroId = (int)($_POST['siniestro_id'] ?? 0);
if ($siniestroId > 0) {
    $sx = cs_fetch('cs_siniestros', $siniestroId);
    if (!$sx) $errors['siniestro_id'] = 'Siniestro no encontrado.';
    elseif ($cli && (int)$sx['client_id'] !== $clientId) $errors['siniestro_id'] = 'El siniestro pertenece a otro cliente.';
}

if ($errors) {
    return ['ok' => false, 'errors' => $errors, 'old' => $_POST,
            'msg' => reset($errors), 'type' => 'error'];
}

$number = cs_number('TKT', 'cs_tickets', 'ticket_number');
$now    = date('Y-m-d H:i:s');
$pdo->prepare("INSERT INTO cs_tickets (ticket_number, title, category, priority, status, client_id, client_name_cache,
                    policy_id, siniestro_id, agent_id, origin, description, opened_at)
               VALUES (?,?,?,?,'abierto',?,?,?,?,?,?,?,?)")
    ->execute([$number, $title, $category, $priority, $clientId, cs_client_name($cli),
               $policyId > 0 ? $policyId : null, $siniestroId > 0 ? $siniestroId : null,
               $agentId > 0 ? $agentId : null, $origin, $in('description') ?: null, $now]);
$newId = (int)$pdo->lastInsertId();

cs_audit('tickets', $newId, 'crear', null, null, $number . ' · ' . $title);
cs_notify(1, 'ticket', 'Nuevo ticket ' . $number,
    cs_client_name($cli) . ' · ' . $title . ' (' . (cs_priorities()[$priority]['label'] ?? $priority) . ')',
    'router.php?view=correduria_ticket_detalle&id=' . $newId);

if (!empty($_SERVER['HTTP_HX_REQUEST'])) {
    header('HX-Redirect: router.php?view=correduria_ticket_detalle&id=' . $newId . '&saved=1');
    return; // body vacío: HTMX navega al detalle
}
return ['ok' => true, 'id' => $newId, 'number' => $number, 'msg' => 'Ticket ' . $number . ' creado.'];
