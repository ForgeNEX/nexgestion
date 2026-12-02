<?php
/** Mi jornada · borrar una línea propia de hoy aún pendiente. */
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
    $id = (int) ($_POST['id'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM tec_produccion WHERE id = :id');
    $st->execute([':id' => $id]);
    $p = $st->fetch(PDO::FETCH_ASSOC);
    if (!$p || (int) $p['tecnico_id'] !== (int) $tec['id']) {
        return ['ok' => false, 'error' => 'Ese registro no es tuyo.'];
    }
    if ((string) $p['origen'] !== 'app' || (string) $p['estado'] !== 'pendiente' || (string) $p['fecha'] !== tec_today()) {
        return ['ok' => false, 'error' => 'Solo puedes borrar lo que registraste hoy y aún está pendiente de validar.'];
    }
    $pdo->prepare('DELETE FROM tec_produccion WHERE id = :id')->execute([':id' => $id]);
    tec_log($pdo, 'produccion', $id, 'app_borrar', (string) $p['codigo_orden'], (int) $tec['id']);
    $datos = tec_mj_datos($pdo, $tec);
    $datos['message'] = 'Registro borrado.';
    return $datos;
});
