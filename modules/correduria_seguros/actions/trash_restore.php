<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_ajustes.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** AJUSTES · Papelera: restaurar (op=restore) o vaciar registro (op=purge). */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('gestionar');
$tables = [
    'cs_clients' => 'Cliente', 'cs_polizas' => 'Póliza', 'cs_cotizaciones' => 'Cotización',
    'cs_siniestros' => 'Siniestro', 'cs_prospectos' => 'Prospecto', 'cs_documents' => 'Documento',
    'cs_facturas' => 'Factura', 'cs_companies' => 'Compañía', 'cs_agents' => 'Agente',
];
$table = (string)($_POST['table'] ?? '');
$id    = (int)($_POST['id'] ?? 0);
$op    = (string)($_POST['op'] ?? 'restore');
if (!isset($tables[$table]) || $id <= 0) return ['ok' => false, 'msg' => 'Registro no válido.', 'type' => 'error'];

if ($op === 'purge') {
    $pdo->prepare("DELETE FROM {$table} WHERE id = ? AND deleted_at IS NOT NULL")->execute([$id]);
    return ['ok' => true, 'msg' => $tables[$table] . ' eliminado definitivamente.'];
}
$pdo->prepare("UPDATE {$table} SET deleted_at = NULL WHERE id = ?")->execute([$id]);
cs_audit(str_replace('cs_', '', $table), $id, 'restaurar');
return ['ok' => true, 'msg' => $tables[$table] . ' restaurado correctamente.'];
