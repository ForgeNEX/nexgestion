<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_renovaciones.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * RENOVACIONES · cambio genérico de estado de una gestión viva
 * (pendiente ↔ contactado ↔ en_negociacion) + prima nueva ofertada opcional
 * (campo new_premium, formato es-ES vía cs_dec; vacío = retirar la oferta).
 * Renovar o cerrar sin renovar tienen acción propia (ren_renew / ren_cancel).
 * POST id [+ status] [+ new_premium]. Flash-array.
 */
require_once __DIR__ . '/../includes/mod_renovaciones.php';

cs_require('gestionar');
$id  = (int)($_POST['id'] ?? 0);
$ren = cs_fetch('cs_renovaciones', $id);
if (!$ren) return ['ok' => false, 'msg' => 'Gestión de renovación no encontrada.', 'type' => 'error'];
if (!in_array($ren['status'], cs_ren_alive_states(), true)) {
    $label = cs_renewal_statuses()[$ren['status']]['label'] ?? $ren['status'];
    return ['ok' => false, 'msg' => 'La gestión ya está cerrada («' . $label . '»): no se puede cambiar el estado.', 'type' => 'error'];
}

$status = (string)($_POST['status'] ?? $ren['status']);
if (!in_array($status, cs_ren_alive_states(), true)) {
    return ['ok' => false, 'msg' => 'Estado no válido. Usa «Renovar» o «Cerrar sin renovar» para terminar la gestión.', 'type' => 'error'];
}

$after = [];
if ($status !== $ren['status']) $after['status'] = $status;

if (array_key_exists('new_premium', $_POST)) {
    $raw = trim((string)$_POST['new_premium']);
    if ($raw === '') {
        if ($ren['new_premium'] !== null) $after['new_premium'] = null; // retirar la oferta
    } else {
        $np = cs_dec($raw);
        if ($np === null || $np < 0) {
            return ['ok' => false, 'msg' => 'La prima nueva no es válida (usa formato 425,50).', 'type' => 'error'];
        }
        if ($ren['new_premium'] === null || (float)$ren['new_premium'] !== $np) $after['new_premium'] = $np;
    }
}

if (!$after) return ['ok' => true, 'id' => $id, 'msg' => 'Sin cambios en la gestión de ' . $ren['policy_number_cache'] . '.'];

$set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($after)));
$pdo->prepare("UPDATE cs_renovaciones SET {$set}, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
    ->execute([...array_values($after), $id]);
cs_audit_diff('renovaciones', $id, $ren, $after, array_fill_keys(array_keys($after), true));

$bits = [];
if (isset($after['status'])) $bits[] = 'estado → «' . cs_renewal_statuses()[$status]['label'] . '»';
if (array_key_exists('new_premium', $after)) {
    $bits[] = $after['new_premium'] === null ? 'oferta de prima retirada' : 'prima nueva ' . cs_money($after['new_premium']);
}
return ['ok' => true, 'id' => $id, 'msg' => 'Gestión ' . $ren['policy_number_cache'] . ': ' . implode(' · ', $bits) . '.'];
