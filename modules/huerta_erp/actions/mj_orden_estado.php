<?php
/** Mi jornada · estado de una orden propia (en curso / realizada / ausente). */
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
    $estado = (string) ($_POST['estado'] ?? '');
    if (!in_array($estado, ['en_curso', 'realizado', 'ausente'], true)) {
        return ['ok' => false, 'error' => 'Estado no válido.'];
    }
    $cst = $pdo->prepare('SELECT conector FROM tec_operadoras WHERE id = :id');
    $cst->execute([':id' => (int) $o['operadora_id']]);
    if (tec_mj_orden_por_api($o, (string) $cst->fetchColumn())) {
        return ['ok' => false, 'error' => 'El estado de esta orden lo actualiza la operadora automáticamente.'];
    }
    if (in_array((string) $o['estado'], ['certificada', 'cancelada'], true)) {
        return ['ok' => false, 'error' => 'Esta orden ya está cerrada por la oficina.'];
    }
    $datos = ['operadora_id' => (int) $o['operadora_id'], 'codigo_externo' => (string) $o['codigo_externo'], 'estado' => $estado];
    if ($estado === 'en_curso' && (string) $o['linea'] === 'reformas' && empty($o['contactado_at'])) {
        $pdo->prepare('UPDATE tec_ordenes SET contactado_at = :c WHERE id = :id')->execute([':c' => tec_now(), ':id' => (int) $o['id']]);
    }
    if ($estado === 'en_curso') {
        $datos['cerrada_at'] = null;
    }
    tec_orden_upsert($pdo, $datos, 'app');
    tec_log($pdo, 'orden', (int) $o['id'], 'app_estado', $estado, (int) $tec['id']);
    $lbl = tec_estados_orden()[$estado]['label'];
    return ['ok' => true, 'message' => $o['codigo_externo'] . ': ' . $lbl . '.'];
});
