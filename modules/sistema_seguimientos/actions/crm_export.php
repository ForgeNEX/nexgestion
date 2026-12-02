<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.exportar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$id = (int)gpc_post('prospect_id', 0);
if ($id <= 0) return ['ok' => false, 'error' => 'ID requerido.'];
$result = gpc_crm_export($pdo, $id);
if ($result['ok']) {
    return ['ok' => true, 'message' => 'Exportado a ' . $result['provider'] . ($result['external_id'] ? ' · ID externo #' . $result['external_id'] : '') . ' (' . $result['status'] . ').'];
}
return ['ok' => false, 'error' => 'No se pudo exportar a ' . $result['provider'] . ': ' . ($result['error'] ?? $result['status'])];
