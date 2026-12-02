<?php
// gestor_rrss/actions/inbox_sync.php — Sincroniza la bandeja de la marca
// activa via SocialAPI.AI (simulada y determinista en preview; idempotente
// por día gracias a los api_id estables de gr_api_sync_inbox).

require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_inbox', 'permission' => 'rrss_inbox.editar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/socialapi.php';

$pdo = ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : ($pdo ?? null);
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

try {
    $marca = gr_active_brand($pdo);
    if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }

    $n = gr_api_sync_inbox($pdo, (int) $marca['id']);

    return ['ok' => true, 'nuevas' => $n,
            'message' => $n > 0
                ? $n . ' interacci' . ($n === 1 ? 'ón nueva' : 'ones nuevas') . ' en la bandeja.'
                : 'Bandeja al día: 0 interacciones nuevas.'];
} catch (Throwable $e) {
    error_log('[gestor_rrss inbox_sync] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo sincronizar la bandeja: ' . $e->getMessage()];
}
