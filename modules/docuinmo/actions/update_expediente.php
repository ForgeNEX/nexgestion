<?php
require_once __DIR__ . '/_guard.php';
$guard = docuinmo_action_bootstrap(__FILE__, ['docuinmo_expediente.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}

$id = di_post_int('id');
if ($id <= 0) return ['ok' => false, 'error' => 'Expediente inválido.'];

$stCheck = $pdo->prepare('SELECT id FROM mod_docuinmo_expedientes WHERE id = ?');
$stCheck->execute([$id]);
if (!$stCheck->fetchColumn()) return ['ok' => false, 'error' => 'Expediente no encontrado.'];

// Whitelist of editable columns + their cast type
$columns = [
    'property_address'  => 'str_null',
    'property_city'     => 'str_null',
    'property_ref'      => 'str_null',
    'property_catastral'=> 'str_null',
    'property_price'    => 'float_null',
    'property_m2'       => 'float_null',
    'property_rooms'    => 'int_null',
    'property_baths'    => 'int_null',
    'property_year'     => 'int_null',
    'property_orientation' => 'str_null',
    'property_status'   => 'str_null',
    'property_parking'  => 'bool',
    'property_storage'  => 'bool',
    'commission_percent'=> 'float_null',
    'commission_fixed'  => 'float_null',
    'commission_invoiced'=> 'bool',
    'commission_paid'   => 'bool',
    'mortgage_status'   => 'str_null',
    'mortgage_entity'   => 'str_null',
    'arras_amount'      => 'float_null',
    'arras_deadline'    => 'date_null',
    'notary_name'       => 'str_null',
    'notary_address'    => 'str_null',
    'notary_date'       => 'date_null',
    'valuation_estimated' => 'float_null',
    'valuation_notes'   => 'str_null',
    'exclusivity_start' => 'date_null',
    'exclusivity_end'   => 'date_null',
    'exclusivity_months'=> 'int_null',
    'notas'             => 'str_null',
    'responsable_comercial_user_id' => 'int_null',
    'responsable_firmas_user_id'    => 'int_null',
    'responsable_marketing_user_id' => 'int_null',
];

$set    = [];
$params = [];
foreach ($columns as $col => $cast) {
    // Solo se actualizan los campos que el formulario envía. Para checkboxes,
    // las vistas incluyen un <input type="hidden" name="X" value="0"> antes del
    // checkbox: así el campo llega siempre que el formulario lo contiene y un
    // formulario parcial (p.ej. «Datos del inmueble») no resetea los booleanos
    // de otros bloques (facturado/cobrado…).
    if (!array_key_exists($col, $_POST)) continue;
    $val = match ($cast) {
        'str_null'   => (($v = di_post_str($col)) === '' ? null : $v),
        'int_null'   => di_post_nullable_int($col),
        'float_null' => di_post_nullable_float($col),
        'date_null'  => di_post_nullable_date($col),
        'bool'       => di_post_bool($col),
        default      => null,
    };
    $set[]    = "$col = ?";
    $params[] = $val;
}
if (!$set) return ['ok' => true, 'message' => 'Sin cambios.'];

$params[] = $id;
$pdo->prepare('UPDATE mod_docuinmo_expedientes SET ' . implode(', ', $set) . ", updated_at = CURRENT_TIMESTAMP WHERE id = ?")
    ->execute($params);

return ['ok' => true, 'message' => 'Expediente actualizado.'];
