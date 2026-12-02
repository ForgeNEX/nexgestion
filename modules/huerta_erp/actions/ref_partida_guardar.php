<?php
/**
 * Reformas: alta/edición de una partida (mano de obra, material, desplazamiento, otro).
 * Precio del baremo (actividad de reformas) si no se indica precio; el material puede
 * venir de un artículo de tec_articulos (descripción y coste por defecto del artículo).
 * Precio y coste son UNITARIOS (en euros en el formulario); el total es × cantidad.
 */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_reformas.gestionar'], ['POST']);
if (!$g['ok']) { return $g; }
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_reformas.php';

$ordenId = (int) ($_POST['orden_id'] ?? 0);
$o = tec_ref_orden($pdo, $ordenId);
if (!$o) { return ['ok' => false, 'error' => 'Orden de reformas no encontrada.']; }
if ((string) $o['estado'] === 'certificada') { return ['ok' => false, 'error' => 'La orden ya está certificada; no se pueden modificar sus partidas.']; }

$id = (int) ($_POST['id'] ?? 0);
$tipo = (string) ($_POST['tipo'] ?? '');
if (!array_key_exists($tipo, tec_partida_tipos())) { return ['ok' => false, 'error' => 'Selecciona el tipo de partida.']; }
$actId = (int) ($_POST['actividad_id'] ?? 0);
$artId = (int) ($_POST['articulo_id'] ?? 0);
$desc = trim(mb_substr((string) ($_POST['descripcion'] ?? ''), 0, 255));
$cant = tec_num($_POST['cantidad'] ?? '1');
$precioTxt = trim((string) ($_POST['precio'] ?? ''));
$costeTxt = trim((string) ($_POST['coste'] ?? ''));
$facturable = !empty($_POST['facturable']) ? 1 : 0;
if ($cant <= 0) { return ['ok' => false, 'error' => 'La cantidad debe ser mayor que cero.']; }

$act = null;
if ($actId > 0) {
    $st = $pdo->prepare("SELECT * FROM tec_actividades WHERE id = :id AND linea = 'reformas'");
    $st->execute([':id' => $actId]);
    $act = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$act) { return ['ok' => false, 'error' => 'La actividad del baremo no existe o no es de reformas.']; }
}
$art = null;
if ($artId > 0) {
    $st = $pdo->prepare('SELECT * FROM tec_articulos WHERE id = :id');
    $st->execute([':id' => $artId]);
    $art = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$art) { return ['ok' => false, 'error' => 'El artículo no existe.']; }
}
if ($desc === '') {
    $desc = $act ? (string) $act['descripcion'] : ($art ? (string) $art['nombre'] : '');
}
if ($desc === '') { return ['ok' => false, 'error' => 'La descripción es obligatoria (o elige una actividad del baremo / un artículo).']; }
$precio = $precioTxt !== '' ? tec_cents($precioTxt) : ($act ? (int) $act['precio_cents'] : 0);
$coste = $costeTxt !== '' ? tec_cents($costeTxt) : ($art ? (int) $art['coste_cents'] : 0);
if ($costeTxt === '' && $tipo === 'mano_obra' && (int) $o['tecnico_id'] > 0) {
    $t = tec_tecnico($pdo, (int) $o['tecnico_id']);
    $coste = $t ? (int) $t['coste_hora_cents'] : 0;
}
if ($precio < 0 || $coste < 0) { return ['ok' => false, 'error' => 'Precio y coste no pueden ser negativos.']; }

$p = [':o' => $ordenId, ':t' => $tipo, ':a' => $act ? (int) $act['id'] : null, ':ar' => $art ? (int) $art['id'] : null, ':d' => $desc, ':q' => $cant, ':p' => $precio, ':c' => $coste, ':f' => $facturable];
if ($id > 0) {
    $chk = $pdo->prepare('SELECT id FROM tec_orden_partidas WHERE id = :id AND orden_id = :o');
    $chk->execute([':id' => $id, ':o' => $ordenId]);
    if (!$chk->fetchColumn()) { return ['ok' => false, 'error' => 'La partida no existe.']; }
    $pdo->prepare('UPDATE tec_orden_partidas SET orden_id = :o, tipo = :t, actividad_id = :a, articulo_id = :ar, descripcion = :d, cantidad = :q, precio_cents = :p, coste_cents = :c, facturable = :f WHERE id = :id')->execute($p + [':id' => $id]);
} else {
    $pdo->prepare('INSERT INTO tec_orden_partidas (orden_id, tipo, actividad_id, articulo_id, descripcion, cantidad, precio_cents, coste_cents, facturable, created_by, created_at) VALUES (:o, :t, :a, :ar, :d, :q, :p, :c, :f, :by, :at)')
        ->execute($p + [':by' => tec_user_id() ?: null, ':at' => tec_now()]);
    $id = (int) $pdo->lastInsertId();
}
tec_orden_recalcular($pdo, $ordenId);
tec_log($pdo, 'orden', $ordenId, 'ref_partida', $desc . ' ×' . tec_fmt_num($cant) . ' · ' . tec_money($precio));
return ['ok' => true, 'message' => 'Partida guardada.', 'id' => $id];
