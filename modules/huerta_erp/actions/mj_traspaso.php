<?php
/** Mi jornada · pasar equipos/material a un compañero. */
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
    $equipos = $_POST['equipos'] ?? [];
    $equipos = is_array($equipos) ? $equipos : explode(',', (string) $equipos);
    $fung = [];
    foreach ((array) ($_POST['fungible'] ?? []) as $art => $cant) {
        $fung[(int) $art] = (string) $cant;
    }
    $dest = (int) ($_POST['destino_id'] ?? 0);
    $n = tec_mj_traspaso_crear($pdo, $tec, $dest, $equipos, $fung, trim((string) ($_POST['notas'] ?? '')));
    $d = tec_tecnico($pdo, $dest);
    $acepta = tec_ajuste($pdo, 'traspaso_requiere_aceptacion', '1') === '1';
    if (!function_exists('tec_traspaso_crear') && $d && (int) ($d['user_id'] ?? 0) > 0 && function_exists('core_notify')) {
        try {
            core_notify((int) $d['user_id'], tec_tecnico_nombre($tec) . ' te quiere pasar ' . $n . ' línea(s) de material.', 'info', 'router.php?view=tec_mi_jornada', ['module' => 'huerta_erp', 'tipo' => 'traspaso']);
        } catch (Throwable $e) {
        }
    }
    tec_log($pdo, 'traspaso', null, 'app_crear', $n . ' líneas → técnico ' . $dest, (int) $tec['id']);
    return ['ok' => true, 'message' => $acepta ? 'Enviado. ' . tec_tecnico_nombre($d ?: []) . ' tiene que aceptarlo en su app.' : 'Material pasado a ' . tec_tecnico_nombre($d ?: []) . '.'];
});
