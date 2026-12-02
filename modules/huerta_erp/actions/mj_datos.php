<?php
/** Mi jornada · datos para refrescar la app sin recargar (JSON). */
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_mi_jornada.ver'], ['GET']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_mi_jornada.php';

return tec_mj_try(static function () use ($pdo): array {
    $tec = tec_mj_tecnico($pdo);
    return tec_mj_datos($pdo, $tec);
});
