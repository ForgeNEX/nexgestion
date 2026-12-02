<?php
// gestor_rrss/actions/marca_delete.php — Elimina la marca y TODO su rastro
// (cuentas, posts, destinos, interacciones, radar, métricas, reglas, invitaciones…).
// Aislamiento total: nada de la marca sobrevive. Si era la activa → vista agencia.

require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_marca_form', 'permission' => 'rrss_marca_form.eliminar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }
require_once __DIR__ . '/../includes/helpers.php';

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

try {
    $id = (int) ($_POST['id'] ?? 0);
    if ($id <= 0) {
        return ['ok' => false, 'error' => 'Marca no indicada.'];
    }
    if (!gr_brand_allowed($pdo, $id)) {
        return ['ok' => false, 'error' => 'No tienes acceso a esa marca.'];
    }
    $st = $pdo->prepare('SELECT nombre FROM gr_marcas WHERE id = ?');
    $st->execute([$id]);
    $nombre = (string) $st->fetchColumn();
    if ($nombre === '') {
        return ['ok' => false, 'error' => 'La marca no existe.'];
    }

    $pdo->beginTransaction();

    // Cuentas → métricas por cuenta
    $st = $pdo->prepare('SELECT id FROM gr_cuentas WHERE marca_id = ?');
    $st->execute([$id]);
    $cuentaIds = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    if ($cuentaIds) {
        $in = implode(',', $cuentaIds);
        $pdo->exec("DELETE FROM gr_metricas WHERE cuenta_id IN ($in)");
    }
    $pdo->prepare('DELETE FROM gr_cuentas WHERE marca_id = ?')->execute([$id]);

    // Posts → destinos
    $st = $pdo->prepare('SELECT id FROM gr_posts WHERE marca_id = ?');
    $st->execute([$id]);
    $postIds = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    if ($postIds) {
        $in = implode(',', $postIds);
        $pdo->exec("DELETE FROM gr_post_destinos WHERE post_id IN ($in)");
    }
    $pdo->prepare('DELETE FROM gr_posts WHERE marca_id = ?')->execute([$id]);

    // Competidores → snapshots
    $st = $pdo->prepare('SELECT id FROM gr_competidores WHERE marca_id = ?');
    $st->execute([$id]);
    $compIds = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    if ($compIds) {
        $in = implode(',', $compIds);
        $pdo->exec("DELETE FROM gr_comp_snapshots WHERE competidor_id IN ($in)");
    }
    $pdo->prepare('DELETE FROM gr_competidores WHERE marca_id = ?')->execute([$id]);

    // Webhooks de la marca → log
    $st = $pdo->prepare('SELECT id FROM gr_webhooks WHERE marca_id = ?');
    $st->execute([$id]);
    $whIds = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    if ($whIds) {
        $in = implode(',', $whIds);
        $pdo->exec("DELETE FROM gr_webhook_log WHERE webhook_id IN ($in)");
    }
    $pdo->prepare('DELETE FROM gr_webhooks WHERE marca_id = ?')->execute([$id]);

    // Resto de entidades de la marca
    foreach (['gr_interacciones', 'gr_tendencias', 'gr_oportunidades', 'gr_reglas',
              'gr_invitaciones', 'gr_asignaciones', 'gr_eventos'] as $tabla) {
        $pdo->prepare("DELETE FROM $tabla WHERE marca_id = ?")->execute([$id]);
    }

    $pdo->prepare('DELETE FROM gr_marcas WHERE id = ?')->execute([$id]);
    $pdo->commit();

    // Si era la marca activa del usuario → vista agencia
    if (gr_active_brand_id($pdo) === $id) {
        gr_set_active_brand($pdo, 0);
    }

    return ['ok' => true, 'message' => 'Marca «' . $nombre . '» eliminada con todos sus datos.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    error_log('[gestor_rrss marca_delete] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la marca.'];
}
