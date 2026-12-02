<?php
// action wh_test — envía un evento de prueba al webhook y registra la entrega.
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

    $marca = gr_active_brand($pdo);
    $body = gr_json_enc([
        'evento' => 'test.ping',
        'marca_id' => $wh['marca_id'] !== null ? (int) $wh['marca_id'] : ($marca ? (int) $marca['id'] : null),
        'detalle' => 'Evento de prueba enviado desde NEXGESTION',
        'payload' => ['prueba' => true, 'fecha' => date('c')],
    ]);
    [$status, $ok] = gr_webhook_deliver((string) $wh['url'], $body, (string) ($wh['secreto'] ?? ''));

    $pdo->prepare('INSERT INTO gr_webhook_log (webhook_id, evento, payload_json, http_status, intentos, ok)
                   VALUES (?, ?, ?, ?, 1, ?)')
        ->execute([$id, 'test.ping', $body, $status, $ok ? 1 : 0]);
    $pdo->prepare('UPDATE gr_webhooks SET last_status = ?, last_fired_at = CURRENT_TIMESTAMP WHERE id = ?')
        ->execute([$status, $id]);

    return ['ok' => true, 'http_status' => $status, 'entregado' => $ok,
            'message' => $ok
                ? 'Evento de prueba entregado correctamente (HTTP ' . $status . ').'
                : 'No se pudo entregar el evento (HTTP ' . ($status ?: 'sin respuesta') . '). Revisa la URL del destino.'];
} catch (Throwable $e) {
    error_log('[gestor_rrss wh_test] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo enviar el evento de prueba.'];
}
