<?php
/** Ajustes técnicos · eliminar actividad del baremo (solo si no se ha usado). */
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_ajustes.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_ajustes.php';

return tec_aj_try(static function () use ($pdo): array {
    $id = (int) ($_POST['id'] ?? 0);
    if ($id <= 0) {
        return ['ok' => false, 'error' => 'Falta la actividad.'];
    }
    foreach (['tec_produccion' => 'producción', 'tec_ordenes' => 'órdenes', 'tec_orden_partidas' => 'partidas de reformas', 'tec_liquidacion_lineas' => 'liquidaciones'] as $t => $lbl) {
        $n = $pdo->prepare("SELECT COUNT(*) FROM $t WHERE actividad_id = :id");
        $n->execute([':id' => $id]);
        if ((int) $n->fetchColumn() > 0) {
            return ['ok' => false, 'error' => 'No se puede borrar: tiene ' . $lbl . ' registradas. Desactívala en su lugar.'];
        }
    }
    $pdo->prepare('DELETE FROM tec_mapeo_tipos WHERE actividad_id = :id')->execute([':id' => $id]);
    $pdo->prepare('DELETE FROM tec_actividades WHERE id = :id')->execute([':id' => $id]);
    tec_log($pdo, 'actividad', $id, 'eliminar');
    return ['ok' => true, 'message' => 'Actividad eliminada.'];
});
