<?php
require_once __DIR__ . '/_guard.php';
$guard = gestdoc_action_bootstrap(__FILE__, ['gestdoc_expediente.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}

$id = gd_post_int('id');
if ($id <= 0) return ['ok' => false, 'error' => 'Expediente inválido.'];

$stCheck = $pdo->prepare('SELECT id FROM mod_gestdoc_expedientes WHERE id = ?');
$stCheck->execute([$id]);
if (!$stCheck->fetchColumn()) return ['ok' => false, 'error' => 'Expediente no encontrado.'];

// Whitelist of editable columns + their cast type
$columns = [
    'asunto_ubicacion'  => 'str_null',
    'asunto_localidad'  => 'str_null',
    'asunto_ref'        => 'str_null',
    'asunto_valor'      => 'float_null',
    'commission_percent'=> 'float_null',
    'commission_fixed'  => 'float_null',
    'commission_invoiced'=> 'bool',
    'commission_paid'   => 'bool',
    'anticipo_amount'    => 'float_null',
    'anticipo_deadline'  => 'date_null',
    'formalizacion_responsable' => 'str_null',
    'formalizacion_lugar'       => 'str_null',
    'formalizacion_fecha'       => 'date_null',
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
    // formulario parcial (p.ej. «Datos del asunto») no resetea los booleanos
    // de otros bloques (facturado/cobrado…).
    if (!array_key_exists($col, $_POST)) continue;
    $val = match ($cast) {
        'str_null'   => (($v = gd_post_str($col)) === '' ? null : $v),
        'int_null'   => gd_post_nullable_int($col),
        'float_null' => gd_post_nullable_float($col),
        'date_null'  => gd_post_nullable_date($col),
        'bool'       => gd_post_bool($col),
        default      => null,
    };
    $set[]    = "$col = ?";
    $params[] = $val;
}
if (!$set) return ['ok' => true, 'message' => 'Sin cambios.'];

$params[] = $id;
$pdo->prepare('UPDATE mod_gestdoc_expedientes SET ' . implode(', ', $set) . ", updated_at = CURRENT_TIMESTAMP WHERE id = ?")
    ->execute($params);

return ['ok' => true, 'message' => 'Expediente actualizado.'];
