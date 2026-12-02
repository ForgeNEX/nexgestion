<?php
/** Ajustes técnicos · alta/edición de operadora y su conector. */
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_ajustes.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_ajustes.php';

return tec_aj_try(static function () use ($pdo): array {
    $id = (int) ($_POST['id'] ?? 0);
    $d = tec_aj_operadora_desde_post($pdo, $_POST, $id);
    $d['updated_at'] = tec_now();
    $dup = $pdo->prepare('SELECT id FROM tec_operadoras WHERE codigo = :c AND id <> :id');
    $dup->execute([':c' => $d['codigo'], ':id' => $id]);
    if ($dup->fetchColumn()) {
        return ['ok' => false, 'error' => 'Ya existe otra operadora con el código ' . $d['codigo'] . '.'];
    }
    $id = tec_aj_guardar_fila($pdo, 'tec_operadoras', $d, $id);
    tec_log($pdo, 'operadora', $id, 'guardar', $d['codigo']);
    return ['ok' => true, 'message' => 'Operadora ' . $d['nombre'] . ' guardada.', 'id' => $id];
});
