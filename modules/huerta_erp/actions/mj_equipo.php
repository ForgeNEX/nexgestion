<?php
/** Mi jornada · equipo instalado en una orden, retirado de cliente o averiado. */
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_mi_jornada.ver'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_mi_jornada.php';

return tec_mj_try(static function () use ($pdo): array {
    $tec = tec_mj_tecnico($pdo);
    $op = (string) ($_POST['op'] ?? '');
    if (!in_array($op, ['instalar', 'averiado', 'retirar'], true)) {
        return ['ok' => false, 'error' => 'Operación no válida.'];
    }
    $msg = tec_mj_equipo($pdo, $tec, $op, (int) ($_POST['equipo_id'] ?? 0), (string) ($_POST['numero_serie'] ?? ''), $_POST);
    tec_log($pdo, 'equipo', (int) ($_POST['equipo_id'] ?? 0) ?: null, 'app_' . $op, (string) ($_POST['numero_serie'] ?? ''), (int) $tec['id']);
    return ['ok' => true, 'message' => $msg];
});
