<?php
/** Ajustes técnicos · alta/edición de actividad del baremo. */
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
    $codigo = mb_strtoupper(trim((string) ($_POST['codigo'] ?? '')));
    $desc = trim((string) ($_POST['descripcion'] ?? ''));
    if ($codigo === '' || $desc === '') {
        return ['ok' => false, 'error' => 'Código y descripción son obligatorios.'];
    }
    $linea = in_array((string) ($_POST['linea'] ?? ''), ['fibra', 'reformas'], true) ? (string) $_POST['linea'] : 'fibra';
    $op = (int) ($_POST['operadora_id'] ?? 0) ?: null;
    $dup = $pdo->prepare('SELECT id FROM tec_actividades WHERE codigo = :c AND id <> :id AND ((operadora_id IS NULL AND :op1 IS NULL) OR operadora_id = :op2)');
    $dup->execute([':c' => $codigo, ':id' => $id, ':op1' => $op, ':op2' => $op]);
    if ($dup->fetchColumn()) {
        return ['ok' => false, 'error' => 'Ya existe el código ' . $codigo . ' en el baremo.'];
    }
    $d = ['operadora_id' => $op, 'linea' => $linea, 'codigo' => mb_substr($codigo, 0, 40), 'descripcion' => mb_substr($desc, 0, 255),
        'grupo' => mb_substr(preg_replace('/[^a-z0-9_]/', '', mb_strtolower((string) ($_POST['grupo'] ?? 'otros'))) ?: 'otros', 0, 40),
        'columna_hoja' => mb_substr(mb_strtoupper(trim((string) ($_POST['columna_hoja'] ?? ''))), 0, 40),
        'puntos' => round(tec_num($_POST['puntos'] ?? '0'), 3), 'precio_cents' => tec_cents($_POST['precio'] ?? ''),
        'precio_festivo_cents' => tec_cents($_POST['precio_festivo'] ?? ''), 'pago_tecnico_cents' => tec_cents($_POST['pago_tecnico'] ?? ''),
        'unidad' => mb_substr(trim((string) ($_POST['unidad'] ?? 'ud')), 0, 20) ?: 'ud', 'activo' => !empty($_POST['activo']) ? 1 : 0,
        'orden' => (int) ($_POST['orden'] ?? 0), 'updated_at' => tec_now()];
    if ($d['puntos'] < 0 || $d['precio_cents'] < 0 || $d['precio_festivo_cents'] < 0 || $d['pago_tecnico_cents'] < 0) {
        return ['ok' => false, 'error' => 'Puntos e importes no pueden ser negativos.'];
    }
    $id = tec_aj_guardar_fila($pdo, 'tec_actividades', $d, $id);
    tec_log($pdo, 'actividad', $id, 'guardar', $codigo);
    return ['ok' => true, 'message' => 'Actividad ' . $codigo . ' guardada. Los cambios de precio valen para la producción nueva.', 'id' => $id];
});
