<?php
/** Ajustes técnicos · mapeo texto de tipo de la operadora → actividad. */
declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_ajustes.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_ajustes.php';

return tec_aj_try(static function () use ($pdo): array {
    $texto = trim((string) ($_POST['texto_origen'] ?? ''));
    $act = (int) ($_POST['actividad_id'] ?? 0);
    $op = (int) ($_POST['operadora_id'] ?? 0) ?: null;
    if ($texto === '' || $act <= 0) {
        return ['ok' => false, 'error' => 'Escribe el texto de la operadora y elige la actividad.'];
    }
    $a = $pdo->prepare('SELECT id FROM tec_actividades WHERE id = :id');
    $a->execute([':id' => $act]);
    if (!$a->fetchColumn()) {
        return ['ok' => false, 'error' => 'La actividad no existe.'];
    }
    $id = (int) ($_POST['id'] ?? 0);
    $dup = $pdo->prepare('SELECT id FROM tec_mapeo_tipos WHERE LOWER(texto_origen) = :t AND id <> :id AND ((operadora_id IS NULL AND :op1 IS NULL) OR operadora_id = :op2)');
    $dup->execute([':t' => mb_strtolower($texto), ':id' => $id, ':op1' => $op, ':op2' => $op]);
    $existe = (int) $dup->fetchColumn();
    if ($existe > 0) {
        $id = $existe;
    }
    $d = ['operadora_id' => $op, 'texto_origen' => mb_substr($texto, 0, 160), 'actividad_id' => $act];
    $id = tec_aj_guardar_fila($pdo, 'tec_mapeo_tipos', $d, $id);
    return ['ok' => true, 'message' => '«' . $texto . '» ya se reconoce automáticamente.', 'id' => $id];
});
