<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_cotizaciones.eliminar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** COTIZACIONES · borrado suave (restaurable desde Ajustes → Papelera). */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('eliminar');
$id = (int)($_POST['id'] ?? 0);
$quote = cs_fetch('cs_cotizaciones', $id);
if (!$quote) return ['ok' => false, 'msg' => 'Cotización no encontrada.', 'type' => 'error'];

$pdo->prepare("UPDATE cs_cotizaciones SET deleted_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$id]);
cs_audit('cotizaciones', $id, 'eliminar', null, $quote['quote_number'], null);

return ['ok' => true, 'msg' => 'Cotización «' . $quote['quote_number'] . '» eliminada. Puedes restaurarla desde la papelera.'];
