<?php
/** Mi jornada · posición GPS periódica mientras la app está abierta. */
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
    $lat = (float) str_replace(',', '.', (string) ($_POST['lat'] ?? ''));
    $lng = (float) str_replace(',', '.', (string) ($_POST['lng'] ?? ''));
    if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 || ($lat == 0.0 && $lng == 0.0)) {
        return ['ok' => false, 'error' => 'Posición no válida.'];
    }
    $prec = isset($_POST['precision']) && $_POST['precision'] !== '' ? max(0, min(100000, (int) round((float) $_POST['precision']))) : null;
    // Anti-ráfaga: como mucho una posición de la app por minuto y técnico.
    $st = $pdo->prepare("SELECT MAX(ts) FROM tec_posiciones WHERE tecnico_id = :t AND fuente = 'app'");
    $st->execute([':t' => (int) $tec['id']]);
    $ult = (string) $st->fetchColumn();
    if ($ult !== '' && strtotime(tec_now()) - strtotime($ult) < 55) {
        return ['ok' => true, 'message' => 'Posición reciente ya registrada.', 'omitida' => true];
    }
    tec_posicion_registrar($pdo, (int) $tec['id'], $lat, $lng, $prec, 'app');
    return ['ok' => true, 'message' => 'Posición enviada.', 'ts' => substr(tec_now(), 11, 5)];
});
