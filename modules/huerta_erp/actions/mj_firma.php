<?php
/** Mi jornada · firma de conformidad del cliente (canvas). */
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
    $o = tec_mj_orden_propia($pdo, (int) $tec['id'], (int) ($_POST['orden_id'] ?? 0));
    $nombre = trim((string) ($_POST['conforme_nombre'] ?? ''));
    if ($nombre === '') {
        return ['ok' => false, 'error' => 'Escribe el nombre de quien firma.'];
    }
    $firma = (string) ($_POST['firma'] ?? '');
    if ($firma === '') {
        return ['ok' => false, 'error' => 'Falta la firma del cliente.'];
    }
    $bin = preg_match('#^data:image/(png|jpeg);base64,([A-Za-z0-9+/=]+)$#', $firma, $m) ? base64_decode($m[2], true) : false;
    if ($bin === false || strlen($bin) < 60 || !function_exists('getimagesizefromstring') || @getimagesizefromstring($bin) === false) {
        return ['ok' => false, 'error' => 'La firma no se ha podido leer. Pide al cliente que firme otra vez.'];
    }
    $f = tec_guardar_dataurl($firma, 'reformas');
    $pdo->prepare('INSERT INTO tec_orden_adjuntos (orden_id, tipo, ruta, nombre, mime, created_by, created_at) VALUES (:o, :t, :r, :n, :m, :by, :c)')
        ->execute([':o' => (int) $o['id'], ':t' => 'firma', ':r' => $f['ruta'], ':n' => $f['nombre'], ':m' => $f['mime'], ':by' => tec_user_id() ?: null, ':c' => tec_now()]);
    $pdo->prepare('UPDATE tec_ordenes SET conforme_nombre = :n, conforme_dni = :d, firma_path = :p, updated_at = :u WHERE id = :id')
        ->execute([':n' => mb_substr($nombre, 0, 160), ':d' => mb_substr(mb_strtoupper(trim((string) ($_POST['conforme_dni'] ?? ''))), 0, 20) ?: null, ':p' => $f['ruta'], ':u' => tec_now(), ':id' => (int) $o['id']]);
    tec_log($pdo, 'orden', (int) $o['id'], 'app_firma', $nombre, (int) $tec['id']);
    return ['ok' => true, 'message' => 'Firma de ' . $nombre . ' guardada.'];
});
