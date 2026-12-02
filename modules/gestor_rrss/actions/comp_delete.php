<?php
// action comp_delete — elimina un competidor de la marca activa y su histórico.
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_radar', 'permission' => 'rrss_radar.gestionar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once dirname(__DIR__) . '/includes/helpers.php';

$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Sin conexión de base de datos.']; }

try {
    $marca = gr_active_brand($pdo);
    if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }
    $id = (int) ($_POST['id'] ?? 0);
    if ($id <= 0) { return ['ok' => false, 'error' => 'Competidor no indicado.']; }

    $st = $pdo->prepare('SELECT * FROM gr_competidores WHERE id = ?');
    $st->execute([$id]);
    $comp = $st->fetch(PDO::FETCH_ASSOC);
    if (!$comp) { return ['ok' => false, 'error' => 'El competidor no existe.']; }
    if ((int) $comp['marca_id'] !== (int) $marca['id']) {
        return ['ok' => false, 'error' => 'Ese competidor pertenece a otra marca.'];
    }

    $pdo->prepare('DELETE FROM gr_comp_snapshots WHERE competidor_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM gr_competidores WHERE id = ?')->execute([$id]);

    return ['ok' => true, 'message' => 'Competidor «' . $comp['nombre'] . '» eliminado.'];
} catch (Throwable $e) {
    error_log('[gestor_rrss comp_delete] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar el competidor.'];
}
