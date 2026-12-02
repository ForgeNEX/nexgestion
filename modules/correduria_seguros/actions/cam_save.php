<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_campana_form.crear', 'correduria_campana_form.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * CAMPAÑAS · crear/editar desde el editor de 3 bloques.
 * POST id=0|N + name/type/subject/body + segment_type + campos condicionales
 * del segmento (mismo contrato que cam_segment_count) + send_mode
 * (borrador|programar|ahora) [+ scheduled_at]. Valida nombre, asunto si email,
 * body y segmento con count>0 (patrón errors/old). Al programar (o enviar
 * ahora) genera el snapshot de cs_campaign_recipients. Éxito HTMX →
 * HX-Redirect a resultados (+saved=1) o al listado si queda en borrador.
 */
require_once __DIR__ . '/../includes/mod_campanas.php';

$id = (int)($_POST['id'] ?? 0);
cs_require($id > 0 ? 'editar' : 'crear');

$in = fn(string $k) => trim((string)($_POST[$k] ?? ''));
$errors = [];

$before = null;
if ($id > 0) {
    $before = cs_fetch('cs_campaigns', $id);
    if (!$before) return ['ok' => false, 'msg' => 'Campaña no encontrada.', 'type' => 'error'];
    if (in_array($before['status'], ['enviada', 'enviando'], true)) {
        return ['ok' => false, 'msg' => 'Una campaña ya enviada o en envío no se puede editar.', 'type' => 'error'];
    }
}

$name = $in('name');
if ($name === '') $errors['name'] = 'El nombre de la campaña es obligatorio.';

$type = $in('type');
if (!isset(cs_campaign_types()[$type])) $type = 'email';

$subject = $in('subject');
if ($type === 'email' && $subject === '') $errors['subject'] = 'El asunto es obligatorio en campañas de email.';

$body = $in('body');
if ($body === '') $errors['body'] = 'El cuerpo del mensaje es obligatorio.';

// ── Segmento (mismo contrato/parseo que cam_segment_count) ──────────────────
$segType = $in('segment_type');
if (!isset(cs_segment_types()[$segType])) $segType = 'todos';
$filters = [];
switch ($segType) {
    case 'por_tipo_poliza':
        $filters['types'] = array_values(array_intersect((array)($_POST['types'] ?? []), array_keys(cs_insurance_types())));
        break;
    case 'por_vencimiento':
        $filters['from'] = $in('from') ?: date('Y-m-d');
        $filters['to']   = $in('to')   ?: date('Y-m-d', strtotime('+60 days'));
        break;
    case 'por_compania':
        $filters['companies'] = array_values(array_filter(array_map('intval', (array)($_POST['companies'] ?? []))));
        break;
    case 'por_agente':
        $filters['agents'] = array_values(array_filter(array_map('intval', (array)($_POST['agents'] ?? []))));
        break;
    case 'por_estado_cliente':
        $filters['statuses'] = array_values(array_intersect((array)($_POST['statuses'] ?? []), array_keys(cs_client_statuses())));
        break;
    case 'manual':
        $filters['client_ids'] = array_values(array_filter(array_map('intval', (array)($_POST['client_ids'] ?? []))));
        break;
}
$recipients = cs_cam_resolve_segment($pdo, $segType, $filters, $type === 'email');
if (!$recipients) $errors['segment_type'] = 'El segmento no incluye ningún destinatario: ajusta los criterios.';

// ── Programación ─────────────────────────────────────────────────────────────
$mode = $in('send_mode');
if (!in_array($mode, ['borrador', 'programar', 'ahora'], true)) $mode = 'borrador';

$scheduledAt = null;
if ($mode === 'programar') {
    $rawSched = $in('scheduled_at'); // datetime-local: YYYY-MM-DDTHH:MM
    $ts = $rawSched !== '' ? strtotime(str_replace('T', ' ', $rawSched)) : false;
    if (!$ts) $errors['scheduled_at'] = 'Indica la fecha y hora de envío programado.';
    else $scheduledAt = date('Y-m-d H:i:s', $ts);
}

if ($errors) {
    return ['ok' => false, 'errors' => $errors, 'old' => $_POST,
            'msg' => 'Revisa los campos marcados: hay ' . count($errors) . ' error(es).', 'type' => 'error'];
}

// modo 'ahora' → se guarda programada para YA y cam_send la procesa al final
$status = $mode === 'programar' ? 'programada' : ($mode === 'ahora' ? 'programada' : 'borrador');
if ($mode === 'ahora') $scheduledAt = date('Y-m-d H:i:s');

$data = [
    'name' => $name, 'type' => $type, 'status' => $status, 'subject' => $subject ?: null,
    'body' => $body, 'segment_type' => $segType,
    'segment_filters' => $filters ? json_encode($filters, JSON_UNESCAPED_UNICODE) : null,
    'scheduled_at' => $scheduledAt, 'recipient_count' => count($recipients),
];

if ($id > 0) {
    $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($data)));
    $pdo->prepare("UPDATE cs_campaigns SET {$set}, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([...array_values($data), $id]);
    cs_audit_diff('campanas', $id, $before, $data, array_fill_keys(array_keys($data), true));
    $newId = $id;
    $msg = 'Campaña actualizada correctamente.';
} else {
    $data['created_by'] = (int)($_SESSION['user_id'] ?? 1);
    $cols = implode(', ', array_keys($data));
    $ph   = implode(', ', array_fill(0, count($data), '?'));
    $pdo->prepare("INSERT INTO cs_campaigns ({$cols}) VALUES ({$ph})")->execute(array_values($data));
    $newId = (int)$pdo->lastInsertId();
    cs_audit('campanas', $newId, 'crear', null, null, $name);
    $msg = 'Campaña creada correctamente.';
}

// Snapshot de destinatarios al programar/enviar (los borradores no lo generan)
if ($mode !== 'borrador') {
    $pdo->prepare('DELETE FROM cs_campaign_recipients WHERE campaign_id = ?')->execute([$newId]);
    $ins = $pdo->prepare("INSERT INTO cs_campaign_recipients (campaign_id, client_id, email, status) VALUES (?,?,?,'pendiente')");
    foreach ($recipients as $r) $ins->execute([$newId, $r['id'], $r['email']]);
} else {
    // al volver a borrador se descarta el snapshot pendiente (se regenerará al programar)
    $pdo->prepare("DELETE FROM cs_campaign_recipients WHERE campaign_id = ? AND status = 'pendiente'")->execute([$newId]);
}

// Envío inmediato: reutiliza cam_send.php (EXACTAMENTE la misma lógica simulada)
if ($mode === 'ahora') {
    $_POST['id'] = $newId;
    $__sendResult = include __DIR__ . '/cam_send.php';
    if (!is_array($__sendResult) || empty($__sendResult['ok'])) {
        return is_array($__sendResult) ? $__sendResult
            : ['ok' => false, 'msg' => 'La campaña se guardó pero el envío falló.', 'type' => 'error'];
    }
    $msg = $__sendResult['msg'];
}

if (!empty($_SERVER['HTTP_HX_REQUEST'])) {
    header('HX-Redirect: ' . ($mode === 'borrador'
        ? 'router.php?view=correduria_campanas&saved=1'
        : 'router.php?view=correduria_campana_detalle&id=' . $newId . '&saved=1'));
    return; // body vacío: HTMX navega
}
return ['ok' => true, 'id' => $newId, 'msg' => $msg];
