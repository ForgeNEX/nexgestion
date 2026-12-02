<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_cotizaciones.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * COTIZACIONES · duplicar cabecera + opciones como borrador con número nuevo.
 * POST id. Devuelve {ok,id,msg}: el JS navega al detalle de la copia.
 */
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/mod_cotizaciones.php';

cs_require('crear');
$id = (int)($_POST['id'] ?? 0);
$quote = cs_fetch('cs_cotizaciones', $id);
if (!$quote) return ['ok' => false, 'msg' => 'Cotización no encontrada.', 'type' => 'error'];

$num = cs_number('COT', 'cs_cotizaciones', 'quote_number');
$validUntil = ($quote['valid_until'] && $quote['valid_until'] > date('Y-m-d'))
    ? $quote['valid_until']
    : date('Y-m-d', strtotime('+30 days'));

$pdo->prepare("INSERT INTO cs_cotizaciones (quote_number, client_id, client_name_cache, agent_id, prospect_id, renewal_policy_id, insurance_type, risk_description, insured_object, insured_capital, status, valid_until, sent_at, notes)
               VALUES (?,?,?,?,?,?,?,?,?,?, 'borrador', ?, NULL, ?)")
    ->execute([$num, $quote['client_id'], $quote['client_name_cache'], $quote['agent_id'],
               $quote['prospect_id'], $quote['renewal_policy_id'], $quote['insurance_type'],
               $quote['risk_description'], $quote['insured_object'], $quote['insured_capital'],
               $validUntil, $quote['notes']]);
$newId = (int)$pdo->lastInsertId();

$stO = $pdo->prepare('INSERT INTO cs_cotizacion_opciones (cotizacion_id, company_id, company_name_cache, product_name, premium_annual, premium_monthly, coverages, exclusions, deductible, is_recommended, is_selected, notes, sort_order)
                      VALUES (?,?,?,?,?,?,?,?,?,?,0,?,?)');
foreach (cs_cot_options($pdo, $id) as $o) {
    $stO->execute([$newId, $o['company_id'], $o['company_name_cache'], $o['product_name'],
                   $o['premium_annual'], $o['premium_monthly'], $o['coverages'], $o['exclusions'],
                   $o['deductible'], (int)$o['is_recommended'], $o['notes'], (int)$o['sort_order']]);
}

cs_audit('cotizaciones', $newId, 'crear', null, null, $num . ' (duplicado de ' . $quote['quote_number'] . ')');

return ['ok' => true, 'id' => $newId,
        'msg' => 'Cotización duplicada como ' . $num . ' (borrador).'];
