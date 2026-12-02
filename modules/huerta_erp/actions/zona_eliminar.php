<?php
/** Ajustes técnicos · eliminar zona (desvincula técnicos y órdenes). */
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
        return ['ok' => false, 'error' => 'Falta la zona.'];
    }
    $pdo->beginTransaction();
    try {
        foreach (['tec_tecnicos', 'tec_ordenes', 'tec_turnos'] as $t) {
            $pdo->prepare("UPDATE $t SET zona_id = NULL WHERE zona_id = :id")->execute([':id' => $id]);
        }
        $pdo->prepare('DELETE FROM tec_zonas WHERE id = :id')->execute([':id' => $id]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return ['ok' => true, 'message' => 'Zona eliminada. Sus técnicos y órdenes quedan sin zona.'];
});
