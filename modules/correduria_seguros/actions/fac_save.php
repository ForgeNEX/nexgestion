<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_factura_form.crear', 'correduria_factura_form.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * FACTURACIÓN · crear/editar factura (patrón cli_save).
 * POST id=0|N + invoice_type, client_id, policy_id (opcional), concept,
 * subtotal (es-ES), tax_rate (0/4/10/21), issue_date, due_date,
 * payment_method, notes.
 * Éxito HTMX → HX-Redirect a la ficha (+saved=1). Éxito fetch → {ok,id}.
 * Error → {ok:false,errors,old} y factura_form repinta inline.
 * Al crear: número FAC-YYYY-NNNN automático (cs_number) y estado pendiente.
 * No se editan facturas pagadas, anuladas ni fraccionadas (los plazos mandan).
 */
require_once __DIR__ . '/../includes/helpers.php';

$id = (int)($_POST['id'] ?? 0);
cs_require($id > 0 ? 'editar' : 'crear');

$in = fn(string $k) => trim((string)($_POST[$k] ?? ''));
$errors = [];

$before = null;
if ($id > 0) {
    $before = cs_fetch('cs_facturas', $id);
    if (!$before) return ['ok' => false, 'msg' => 'Factura no encontrada.', 'type' => 'error'];
    if (in_array($before['status'], ['pagada', 'anulada'], true)) {
        return ['ok' => false, 'msg' => 'Las facturas ' . ($before['status'] === 'pagada' ? 'pagadas' : 'anuladas') . ' no se pueden editar.', 'type' => 'error'];
    }
    if ($before['status'] === 'fraccionada') {
        return ['ok' => false, 'msg' => 'No se puede editar una factura fraccionada: cobra o anula sus plazos.', 'type' => 'error'];
    }
}

$type = $in('invoice_type');
if (!isset(cs_invoice_types()[$type])) $type = 'recibo_prima';

$clientId = (int)($_POST['client_id'] ?? 0);
$client = $clientId > 0 ? cs_fetch('cs_clients', $clientId, true) : null;
if (!$client) $errors['client_id'] = 'Selecciona el cliente de la factura.';

$policyId = (int)($_POST['policy_id'] ?? 0);
$policy = null;
if ($policyId > 0) {
    $policy = cs_fetch('cs_polizas', $policyId, true);
    if (!$policy) $errors['policy_id'] = 'La póliza seleccionada no existe.';
    elseif ($client && (int)$policy['client_id'] !== $clientId) $errors['policy_id'] = 'La póliza no pertenece a ese cliente.';
}

$concept = $in('concept');
if ($concept === '') $errors['concept'] = 'El concepto es obligatorio.';

$subtotal = cs_dec($_POST['subtotal'] ?? '');
if ($in('subtotal') === '') $errors['subtotal'] = 'Indica la base imponible.';
elseif ($subtotal === null || $subtotal <= 0) $errors['subtotal'] = 'La base debe ser un importe mayor que 0.';

$taxRate = $in('tax_rate');
if (!in_array($taxRate, ['0', '4', '10', '21'], true)) $taxRate = '0';
$taxRate = (float)$taxRate;

$issue = $in('issue_date') ?: date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $issue) || !strtotime($issue)) $errors['issue_date'] = 'Fecha de emisión no válida.';
$due = $in('due_date');
if ($due === '') $errors['due_date'] = 'Indica la fecha de vencimiento.';
elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) || !strtotime($due)) $errors['due_date'] = 'Fecha de vencimiento no válida.';
elseif (empty($errors['issue_date']) && $due < $issue) $errors['due_date'] = 'El vencimiento no puede ser anterior a la emisión.';

$method = $in('payment_method');
if ($method !== '' && !isset(cs_payment_methods()[$method])) $method = '';

if ($errors) {
    return ['ok' => false, 'errors' => $errors, 'old' => $_POST,
            'msg' => 'Revisa los campos marcados: hay ' . count($errors) . ' error(es).', 'type' => 'error'];
}

$taxAmount = round($subtotal * $taxRate / 100, 2);
$total     = round($subtotal + $taxAmount, 2);

$data = [
    'invoice_type' => $type,
    'client_id' => $clientId, 'client_name_cache' => null,
    'policy_id' => $policyId ?: null, 'policy_number_cache' => null,
    'agent_id' => $policy ? ($policy['agent_id'] ?: null) : ($client['agent_id'] ?? null),
    'issue_date' => $issue, 'due_date' => $due,
    'concept' => $concept,
    'subtotal' => $subtotal, 'tax_rate' => $taxRate, 'tax_amount' => $taxAmount, 'total' => $total,
    'payment_method' => $method ?: null,
    'notes' => $in('notes') ?: null,
];
cs_refresh_caches($data);

$auditFields = array_fill_keys(array_keys($data), true);

if ($id > 0) {
    // Si estaba vencida y el nuevo vencimiento es futuro, vuelve a pendiente
    if ($before['status'] === 'vencida' && $due >= date('Y-m-d')) $data['status'] = 'pendiente';
    $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($data)));
    $pdo->prepare("UPDATE cs_facturas SET {$set}, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([...array_values($data), $id]);
    cs_audit_diff('facturacion', $id, $before, $data, $auditFields + ['status' => true]);
    $newId = $id;
    $msg = 'Factura ' . $before['invoice_number'] . ' actualizada correctamente.';
} else {
    $data = ['invoice_number' => cs_number('FAC', 'cs_facturas', 'invoice_number'), 'status' => 'pendiente'] + $data;
    $cols = implode(', ', array_keys($data));
    $ph   = implode(', ', array_fill(0, count($data), '?'));
    $pdo->prepare("INSERT INTO cs_facturas ({$cols}) VALUES ({$ph})")->execute(array_values($data));
    $newId = (int)$pdo->lastInsertId();
    cs_audit('facturacion', $newId, 'crear', null, null, $data['invoice_number'] . ' · ' . cs_money($total));
    cs_notify(1, 'factura', 'Nueva factura ' . $data['invoice_number'],
        ($data['client_name_cache'] ?? '') . ' · ' . cs_money($total),
        'router.php?view=correduria_factura_detalle&id=' . $newId);
    $msg = 'Factura ' . $data['invoice_number'] . ' creada correctamente.';
}

if (!empty($_SERVER['HTTP_HX_REQUEST'])) {
    header('HX-Redirect: router.php?view=correduria_factura_detalle&id=' . $newId . '&saved=1');
    return; // body vacío: HTMX navega a la ficha
}
return ['ok' => true, 'id' => $newId, 'msg' => $msg];
