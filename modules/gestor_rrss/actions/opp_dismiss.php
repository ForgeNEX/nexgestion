<?php
// action opp_dismiss — descarta una oportunidad del radar.
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_radar', 'permission' => 'rrss_radar.editar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once dirname(__DIR__) . '/includes/helpers.php';

$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Sin conexión de base de datos.']; }

try {
    $marca = gr_active_brand($pdo);
    if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }
    $id = (int) ($_POST['id'] ?? 0);
    if ($id <= 0) { return ['ok' => false, 'error' => 'Oportunidad no indicada.']; }

    $st = $pdo->prepare('SELECT * FROM gr_oportunidades WHERE id = ?');
    $st->execute([$id]);
    $opp = $st->fetch(PDO::FETCH_ASSOC);
    if (!$opp) { return ['ok' => false, 'error' => 'La oportunidad no existe.']; }
    if ((int) $opp['marca_id'] !== (int) $marca['id']) {
        return ['ok' => false, 'error' => 'Esa oportunidad pertenece a otra marca.'];
    }
    if ($opp['estado'] !== 'nueva') {
        return ['ok' => false, 'error' => 'Esta oportunidad ya fue gestionada.'];
    }

    $pdo->prepare("UPDATE gr_oportunidades SET estado = 'descartada' WHERE id = ?")->execute([$id]);
    return ['ok' => true, 'message' => 'Oportunidad descartada.'];
} catch (Throwable $e) {
    error_log('[gestor_rrss opp_dismiss] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo descartar la oportunidad.'];
}
