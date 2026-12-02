<?php
/** Mi jornada · aceptar o rechazar un traspaso recibido. */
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
    $ids = $_POST['ids'] ?? ($_POST['id'] ?? []);
    $ids = array_values(array_filter(array_map('intval', is_array($ids) ? $ids : explode(',', (string) $ids))));
    $resp = (string) ($_POST['respuesta'] ?? '');
    if ($ids === [] || !in_array($resp, ['aceptar', 'rechazar'], true)) {
        return ['ok' => false, 'error' => 'Elige el traspaso y si lo aceptas o lo rechazas.'];
    }
    foreach ($ids as $id) {
        tec_mj_traspaso_responder($pdo, $tec, $id, $resp === 'aceptar');
    }
    tec_log($pdo, 'traspaso', $ids[0], 'app_' . $resp, implode(',', $ids), (int) $tec['id']);
    return ['ok' => true, 'message' => $resp === 'aceptar' ? 'Material recibido: ya está en tu furgoneta.' : 'Traspaso rechazado: vuelve a tu compañero.'];
});
