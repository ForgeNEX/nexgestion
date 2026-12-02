<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_cotizaciones.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * COTIZACIONES · convertir la opción elegida en una póliza real (MOD-03).
 * POST id, option_id [, policy_number opcional].
 *  - Si la cotización es de un prospecto sin cliente, lo da de alta como
 *    cliente (origen prospecto) y marca el prospecto como ganado.
 *  - Crea cs_polizas en estado pendiente con nº provisional PROV-COT<id>-<opt>,
 *    prima de la opción y vigencia hoy → +1 año; origin=cotizacion.
 *  - Marca la opción como seleccionada y la cotización como aceptada, calcula
 *    la comisión (hook MOD-07) y audita.
 * Fetch JSON → {ok,id,id_poliza,link,msg} (el detalle navega con j.link).
 * HTMX → HX-Redirect al detalle de la póliza.
 */
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/mod_cotizaciones.php';

cs_require('editar');
$id    = (int)($_POST['id'] ?? 0);
$optId = (int)($_POST['option_id'] ?? 0);

$quote = cs_fetch('cs_cotizaciones', $id);
if (!$quote) return ['ok' => false, 'msg' => 'Cotización no encontrada.', 'type' => 'error'];
if ($quote['status'] === 'aceptada') {
    return ['ok' => false, 'msg' => 'Esta cotización ya fue aceptada y convertida en póliza.', 'type' => 'error'];
}

$st = $pdo->prepare('SELECT * FROM cs_cotizacion_opciones WHERE id = ? AND cotizacion_id = ?');
$st->execute([$optId, $id]);
$opt = $st->fetch();
if (!$opt) return ['ok' => false, 'msg' => 'Selecciona una opción válida de esta cotización.', 'type' => 'error'];
if ((float)$opt['premium_annual'] <= 0) {
    return ['ok' => false, 'msg' => 'La opción elegida no tiene prima anual válida.', 'type' => 'error'];
}

// ── Cliente: usar el de la cotización o dar de alta el prospecto ─────────────
$clientId = (int)$quote['client_id'];
$prospect = $quote['prospect_id'] ? cs_fetch('cs_prospectos', (int)$quote['prospect_id'], true) : null;
$clientCreated = false;
if ($clientId <= 0) {
    if (!$prospect) return ['ok' => false, 'msg' => 'La cotización no tiene cliente ni prospecto vinculado.', 'type' => 'error'];
    if (!empty($prospect['won_client_id']) && cs_fetch('cs_clients', (int)$prospect['won_client_id'], true)) {
        $clientId = (int)$prospect['won_client_id'];
    } else {
        $isCompany = trim((string)$prospect['company_name']) !== '' && trim((string)$prospect['last_name']) === '';
        $pdo->prepare("INSERT INTO cs_clients (client_type, first_name, last_name, company_name, email, phone_mobile, status, origin, agent_id, notes)
                       VALUES (?,?,?,?,?,?, 'activo', 'prospecto', ?, ?)")
            ->execute([$isCompany ? 'empresa' : 'particular',
                       $isCompany ? null : ($prospect['first_name'] ?: null),
                       $isCompany ? null : ($prospect['last_name'] ?: null),
                       $isCompany ? $prospect['company_name'] : null,
                       $prospect['email'] ?: null, $prospect['phone'] ?: null,
                       $quote['agent_id'] ?: $prospect['agent_id'],
                       'Alta automática desde la cotización ' . $quote['quote_number'] . ' (' . $prospect['lead_number'] . ').']);
        $clientId = (int)$pdo->lastInsertId();
        $clientCreated = true;
        cs_audit('clientes', $clientId, 'crear', null, null, cs_cot_target_name($quote) . ' (conversión de prospecto)');
    }
}
$client = cs_fetch('cs_clients', $clientId, true);

// ── Crear la póliza ──────────────────────────────────────────────────────────
$policyNumber = trim((string)($_POST['policy_number'] ?? ''));
if ($policyNumber === '') $policyNumber = 'PROV-COT' . $id . '-' . $optId;
$agent = $quote['agent_id'] ? cs_fetch('cs_agents', (int)$quote['agent_id'], true) : null;
$start = date('Y-m-d');
$end   = date('Y-m-d', strtotime('+1 year'));

$pdo->prepare("INSERT INTO cs_polizas (policy_number, insurance_type, insurance_ramo, company_id, company_name_cache, client_id, client_name_cache, agent_id, agent_name_cache, start_date, end_date, premium_annual, premium_amount, payment_frequency, status, coverages, insured_capital, deductible, insured_object, notes, source_quote_id, source_prospect_id, commission_rate, origin, created_by)
               VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?, 'anual', 'pendiente', ?,?,?,?,?,?,?,?, 'cotizacion', ?)")
    ->execute([$policyNumber, $quote['insurance_type'], $opt['product_name'] ?: null,
               $opt['company_id'], $opt['company_name_cache'],
               $clientId, cs_client_name($client),
               $quote['agent_id'] ?: null, $agent ? cs_agent_name($agent) : null,
               $start, $end,
               (float)$opt['premium_annual'], (float)$opt['premium_annual'],
               $opt['coverages'], $quote['insured_capital'], $opt['deductible'],
               $quote['insured_object'] ?: null,
               'Emitida desde la cotización ' . $quote['quote_number'] . ' (opción ' . $opt['company_name_cache'] . ').',
               $id, $quote['prospect_id'] ?: null,
               $opt['commission_rate'] ?? null,
               (int)($_SESSION['user_id'] ?? 1)]);
$polId = (int)$pdo->lastInsertId();
cs_audit('polizas', $polId, 'crear', null, null, $policyNumber . ' (conversión de ' . $quote['quote_number'] . ')');

// ── Actualizar cotización, opción ganadora y prospecto ───────────────────────
$pdo->prepare('UPDATE cs_cotizacion_opciones SET is_selected = CASE WHEN id = ? THEN 1 ELSE 0 END WHERE cotizacion_id = ?')
    ->execute([$optId, $id]);
$pdo->prepare("UPDATE cs_cotizaciones SET status = 'aceptada', client_id = ?, client_name_cache = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
    ->execute([$clientId, cs_client_name($client), $id]);
cs_audit('cotizaciones', $id, 'editar', 'status', $quote['status'], 'aceptada');

if ($prospect && $prospect['stage'] !== 'ganado') {
    $pdo->prepare("UPDATE cs_prospectos SET stage = 'ganado', probability = 100, stage_changed_at = CURRENT_TIMESTAMP, won_client_id = ?, won_policy_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([$clientId, $polId, (int)$prospect['id']]);
    cs_audit('prospectos', (int)$prospect['id'], 'editar', 'stage', $prospect['stage'], 'ganado');
} elseif ($prospect && empty($prospect['won_policy_id'])) {
    $pdo->prepare('UPDATE cs_prospectos SET won_client_id = COALESCE(won_client_id, ?), won_policy_id = ? WHERE id = ?')
        ->execute([$clientId, $polId, (int)$prospect['id']]);
}

// Hook MOD-07: comisión del periodo actual
cs_commission_calculate($polId);

cs_notify(1, 'poliza', 'Cotización ' . $quote['quote_number'] . ' convertida en póliza',
    $policyNumber . ' · ' . $opt['company_name_cache'] . ' · ' . cs_money($opt['premium_annual']) . '/año',
    'router.php?view=correduria_poliza_detalle&id=' . $polId);

$link = 'router.php?view=correduria_poliza_detalle&id=' . $polId;
$msg  = 'Póliza ' . $policyNumber . ' creada desde la opción de ' . $opt['company_name_cache']
      . ($clientCreated ? ' (prospecto dado de alta como cliente).' : '.');

if (!empty($_SERVER['HTTP_HX_REQUEST'])) {
    header('HX-Redirect: ' . $link . '&saved=1');
    return; // body vacío: HTMX navega al detalle de la póliza
}
return ['ok' => true, 'id' => $polId, 'id_poliza' => $polId, 'link' => $link, 'msg' => $msg];
