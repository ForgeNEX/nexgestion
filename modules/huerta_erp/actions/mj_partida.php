<?php
/** Mi jornada · material/partida usada en una orden de reformas. */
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
    if ((string) $o['linea'] !== 'reformas') {
        return ['ok' => false, 'error' => 'Los materiales se apuntan en órdenes de reformas.'];
    }
    $tipo = (string) ($_POST['tipo'] ?? 'material');
    if (!array_key_exists($tipo, tec_partida_tipos())) {
        $tipo = 'material';
    }
    $cant = tec_num($_POST['cantidad'] ?? '1');
    if ($cant <= 0 || $cant > 100000) {
        return ['ok' => false, 'error' => 'Cantidad no válida.'];
    }
    $desc = trim((string) ($_POST['descripcion'] ?? ''));
    $art = (int) ($_POST['articulo_id'] ?? 0);
    $coste = 0;
    $alm = null;
    if ($art > 0) {
        $alm = tec_mj_almacen_id($pdo, $tec);
        $st = $pdo->prepare('SELECT a.nombre, a.coste_cents, a.serializado, s.cantidad FROM tec_articulos a LEFT JOIN tec_stock s ON s.articulo_id = a.id AND s.almacen_id = :al WHERE a.id = :a');
        $st->execute([':al' => (int) $alm, ':a' => $art]);
        $a = $st->fetch(PDO::FETCH_ASSOC);
        if (!$a || (int) $a['serializado'] === 1 || $alm === null || $a['cantidad'] === null) {
            return ['ok' => false, 'error' => 'Ese material no está en tu furgoneta.'];
        }
        if ((float) $a['cantidad'] + 1e-9 < $cant) {
            return ['ok' => false, 'error' => 'Solo te quedan ' . tec_fmt_num((float) $a['cantidad']) . ' de ' . $a['nombre'] . '.'];
        }
        $desc = $desc !== '' ? $desc : (string) $a['nombre'];
        $coste = (int) $a['coste_cents'];
    }
    if ($desc === '') {
        return ['ok' => false, 'error' => 'Describe el material o trabajo.'];
    }
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO tec_orden_partidas (orden_id, tipo, actividad_id, articulo_id, descripcion, cantidad, precio_cents, coste_cents, facturable, created_by, created_at)
            VALUES (:o, :t, NULL, :a, :d, :c, 0, :co, 1, :by, :cr)')
            ->execute([':o' => (int) $o['id'], ':t' => $tipo, ':a' => $art > 0 ? $art : null, ':d' => mb_substr($desc, 0, 255), ':c' => $cant, ':co' => $coste, ':by' => tec_user_id() ?: null, ':cr' => tec_now()]);
        if ($art > 0 && $alm && function_exists('tec_stock_consumir')) {
            tec_stock_consumir($pdo, (int) $tec['id'], $art, $cant, (int) $o['id'], (string) $o['codigo_externo']);
        } elseif ($art > 0 && $alm) {
            tec_mj_stock_sumar($pdo, $alm, $art, -$cant);
            tec_mj_movimiento($pdo, 'consumo', $art, null, $alm, null, (int) $tec['id'], $o, (string) $o['codigo_externo'], 'Consumo en orden desde la app', $cant);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    tec_orden_recalcular($pdo, (int) $o['id']);
    tec_log($pdo, 'orden', (int) $o['id'], 'app_partida', $desc, (int) $tec['id']);
    return ['ok' => true, 'message' => 'Apuntado: ' . tec_fmt_num($cant) . ' × ' . $desc . '. La oficina pone el precio.'];
});
