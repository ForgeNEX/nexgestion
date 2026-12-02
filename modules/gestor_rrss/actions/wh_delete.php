<?php
// action wh_delete — elimina un webhook y su registro de entregas.
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_automatizacion', 'permission' => 'rrss_automatizacion.gestionar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once dirname(__DIR__) . '/includes/helpers.php';

$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Sin conexión de base de datos.']; }

try {
    $id = (int) ($_POST['id'] ?? 0);
    if ($id <= 0) { return ['ok' => false, 'error' => 'Webhook no indicado.']; }

    $st = $pdo->prepare('SELECT * FROM gr_webhooks WHERE id = ?');
    $st->execute([$id]);
    $wh = $st->fetch(PDO::FETCH_ASSOC);
    if (!$wh) { return ['ok' => false, 'error' => 'El webhook no existe.']; }
    if ($wh['marca_id'] !== null && !gr_brand_allowed($pdo, (int) $wh['marca_id'])) {
        return ['ok' => false, 'error' => 'Ese webhook pertenece a otra marca.'];
    }

    $pdo->prepare('DELETE FROM gr_webhook_log WHERE webhook_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM gr_webhooks WHERE id = ?')->execute([$id]);

    return ['ok' => true, 'message' => 'Webhook «' . $wh['nombre'] . '» eliminado.'];
} catch (Throwable $e) {
    error_log('[gestor_rrss wh_delete] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar el webhook.'];
}
