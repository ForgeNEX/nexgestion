<?php
/** Ajustes técnicos · regenerar token del webhook o del cron. */
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_ajustes.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_ajustes.php';

return tec_aj_try(static function () use ($pdo): array {
    $clave = (string) ($_POST['clave'] ?? '');
    if (!in_array($clave, ['webhook_token', 'cron_token'], true)) {
        return ['ok' => false, 'error' => 'Token no válido.'];
    }
    tec_ajuste_set($pdo, $clave, bin2hex(random_bytes(20)));
    tec_log($pdo, 'ajustes', null, 'token_regenerar', $clave);
    return ['ok' => true, 'message' => 'Token regenerado. Actualiza la URL en la operadora o en el cron del servidor.'];
});
