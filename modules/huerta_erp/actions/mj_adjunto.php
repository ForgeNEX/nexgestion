<?php
/** Mi jornada · foto de la cámara a una orden propia. */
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
    if (empty($_FILES['foto']) || !is_array($_FILES['foto'])) {
        return ['ok' => false, 'error' => 'Haz o elige una foto.'];
    }
    $tipo = (string) ($_POST['tipo'] ?? 'foto_despues');
    if (!array_key_exists($tipo, tec_adjunto_tipos()) || $tipo === 'firma') {
        $tipo = 'otro';
    }
    $f = tec_guardar_subida($_FILES['foto'], 'reformas', ['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif', 'application/pdf'], 15728640);
    $pdo->prepare('INSERT INTO tec_orden_adjuntos (orden_id, tipo, ruta, nombre, mime, created_by, created_at) VALUES (:o, :t, :r, :n, :m, :by, :c)')
        ->execute([':o' => (int) $o['id'], ':t' => $tipo, ':r' => $f['ruta'], ':n' => $f['nombre'], ':m' => $f['mime'], ':by' => tec_user_id() ?: null, ':c' => tec_now()]);
    tec_log($pdo, 'orden', (int) $o['id'], 'app_adjunto', $tipo, (int) $tec['id']);
    return ['ok' => true, 'message' => 'Foto guardada en ' . $o['codigo_externo'] . '.'];
});
