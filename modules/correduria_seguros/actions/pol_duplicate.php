<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_polizas.duplicar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * PÓLIZAS · duplicar como borrador.
 * POST id. Copia todos los datos con número nuevo (sufijo -COPIA[n]) y fechas
 * desplazadas +1 año; estado borrador y origen manual, sin vínculos de origen.
 * Devuelve {ok,id,msg}: el JS abre el formulario de la copia para editarla.
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('duplicar');
$id = (int)($_POST['id'] ?? 0);
$p = cs_fetch('cs_polizas', $id);
if (!$p) return ['ok' => false, 'msg' => 'Póliza no encontrada.', 'type' => 'error'];

// Número nuevo único entre las no borradas
$base = (string)$p['policy_number'];
$num  = $base . '-COPIA';
$i    = 2;
$stU  = $pdo->prepare('SELECT id FROM cs_polizas WHERE policy_number = ? AND deleted_at IS NULL');
$stU->execute([$num]);
while ($stU->fetchColumn()) {
    $num = $base . '-COPIA' . $i++;
    $stU->execute([$num]);
}

$plusYear = fn(?string $d) => ($d && strtotime($d)) ? date('Y-m-d', strtotime($d . ' +1 year')) : null;

$pdo->prepare("INSERT INTO cs_polizas (policy_number, insurance_type, insurance_ramo, company_id, company_name_cache,
                client_id, client_name_cache, agent_id, agent_name_cache, start_date, end_date, premium_annual,
                premium_amount, payment_frequency, payment_method, status, coverages, insured_capital, deductible,
                beneficiary, insured_object, notes, renewal_alert_days, commission_rate, origin, created_by)
               VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, 'borrador', ?,?,?,?,?,?,?,?, 'manual', ?)")
    ->execute([$num, $p['insurance_type'], $p['insurance_ramo'], $p['company_id'], $p['company_name_cache'],
               $p['client_id'], $p['client_name_cache'], $p['agent_id'], $p['agent_name_cache'],
               $plusYear($p['start_date']), $plusYear($p['end_date']),
               $p['premium_annual'], $p['premium_amount'], $p['payment_frequency'], $p['payment_method'],
               $p['coverages'], $p['insured_capital'], $p['deductible'], $p['beneficiary'], $p['insured_object'],
               $p['notes'], (int)$p['renewal_alert_days'], $p['commission_rate'],
               (int)($_SESSION['user_id'] ?? 1)]);
$newId = (int)$pdo->lastInsertId();
cs_audit('polizas', $newId, 'crear', null, null, $num . ' (duplicado de ' . $base . ')');

return ['ok' => true, 'id' => $newId,
        'msg' => 'Póliza duplicada como ' . $num . ' (borrador, vigencia +1 año).'];
