<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_prospectos.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * PROSPECTOS · convertir en cliente (mismo patrón que cot_convert).
 * POST id. Crea cs_clients con origen «prospecto» (RGPD pendiente, agente
 * heredado; NIF queda NULL — la columna lo permite — y se completa al editar
 * la ficha), pasa el prospecto a ganado con won_client_id, audita ambos
 * registros y notifica. Idempotente: si ya está convertido devuelve el cliente
 * existente. Fetch JSON → {ok, client_id, msg} (la vista navega a la ficha).
 */
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/mod_prospectos.php';

cs_require('editar');

$id = (int)($_POST['id'] ?? 0);
$p  = cs_fetch('cs_prospectos', $id);
if (!$p) return ['ok' => false, 'msg' => 'Prospecto no encontrado.', 'type' => 'error'];

$name = cs_pro_name($p);

// Ya convertido → reutilizar la ficha existente (idempotente)
if (!empty($p['won_client_id']) && cs_fetch('cs_clients', (int)$p['won_client_id'], true)) {
    return ['ok' => true, 'client_id' => (int)$p['won_client_id'], 'id' => (int)$p['won_client_id'],
            'msg' => 'El prospecto «' . $name . '» ya estaba convertido en cliente.'];
}

// ── Alta del cliente desde los datos del prospecto ───────────────────────────
$isCompany = trim((string)$p['company_name']) !== '' && trim((string)$p['last_name']) === '';
$pdo->prepare("INSERT INTO cs_clients (client_type, first_name, last_name, company_name, email, phone_mobile, status, origin, agent_id, gdpr_consent, notes)
               VALUES (?,?,?,?,?,?, 'activo', 'prospecto', ?, 0, ?)")
    ->execute([
        $isCompany ? 'empresa' : 'particular',
        $isCompany ? null : ($p['first_name'] ?: null),
        $isCompany ? null : ($p['last_name'] ?: null),
        $isCompany ? $p['company_name'] : null,
        $p['email'] ?: null, $p['phone'] ?: null,
        $p['agent_id'] ?: null,
        'Alta automática desde el prospecto ' . $p['lead_number'] . '.'
            . ($p['insurance_type'] ? ' Interés: ' . cs_type_label($p['insurance_type']) . '.' : ''),
    ]);
$clientId = (int)$pdo->lastInsertId();
cs_audit('clientes', $clientId, 'crear', null, null, $name . ' (conversión del prospecto ' . $p['lead_number'] . ')');

// ── Prospecto → ganado ────────────────────────────────────────────────────────
$pdo->prepare("UPDATE cs_prospectos
               SET stage = 'ganado', probability = 100, stage_changed_at = CURRENT_TIMESTAMP,
                   won_client_id = ?, lost_reason = NULL, updated_at = CURRENT_TIMESTAMP
               WHERE id = ?")
    ->execute([$clientId, $id]);
if ($p['stage'] !== 'ganado') cs_audit('prospectos', $id, 'editar', 'stage', $p['stage'], 'ganado');
cs_audit('prospectos', $id, 'editar', 'won_client_id', $p['won_client_id'], (string)$clientId);

// Automatización de bienvenida (MOD-10) + aviso
cs_send_template('welcome', $clientId);
cs_notify(1, 'prospecto', 'Prospecto convertido en cliente: ' . $name,
    $p['lead_number'] . ' → ficha de cliente (RGPD pendiente de firma)',
    'router.php?view=correduria_cliente_detalle&id=' . $clientId);

return ['ok' => true, 'client_id' => $clientId, 'id' => $clientId,
        'msg' => 'Prospecto «' . $name . '» convertido en cliente. Recuerda completar NIF y consentimiento RGPD.'];
