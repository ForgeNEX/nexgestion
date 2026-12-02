<?php
/** Ajustes técnicos · eliminar comercializadora (si no tiene órdenes; si las tiene, se desactiva). */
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
        return ['ok' => false, 'error' => 'Falta la comercializadora.'];
    }
    $n = $pdo->prepare('SELECT COUNT(*) FROM tec_ordenes WHERE comercializadora_id = :id');
    $n->execute([':id' => $id]);
    if ((int) $n->fetchColumn() > 0) {
        $pdo->prepare('UPDATE tec_comercializadoras SET activo = 0, updated_at = :u WHERE id = :id')->execute([':u' => tec_now(), ':id' => $id]);
        return ['ok' => true, 'message' => 'Tiene órdenes asociadas: se ha desactivado en lugar de borrarla.'];
    }
    $pdo->prepare('DELETE FROM tec_comercializadoras WHERE id = :id')->execute([':id' => $id]);
    return ['ok' => true, 'message' => 'Comercializadora eliminada.'];
});
