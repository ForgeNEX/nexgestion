<?php
/** Ajustes técnicos · eliminar mapeo de tipo. */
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
        return ['ok' => false, 'error' => 'Falta el mapeo.'];
    }
    $pdo->prepare('DELETE FROM tec_mapeo_tipos WHERE id = :id')->execute([':id' => $id]);
    return ['ok' => true, 'message' => 'Mapeo eliminado.'];
});
