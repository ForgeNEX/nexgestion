<?php
/** Alta / edición de un almacén (principal, furgoneta o otro). POST. */
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_almacen.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_almacen.php';

$in = static fn(string $k): string => trim((string) ($_POST[$k] ?? ''));
$id = (int) ($_POST['id'] ?? 0);
$previo = $id > 0 ? tec_almacen($pdo, $id) : null;
if ($id > 0 && !$previo) {
    return ['ok' => false, 'error' => 'El almacén no existe.'];
}
$nombre = mb_substr($in('nombre'), 0, 120);
if ($nombre === '') {
    return ['ok' => false, 'error' => 'El nombre es obligatorio.'];
}
$tipo = $in('tipo') ?: 'furgoneta';
if (!isset(tec_almacen_tipos()[$tipo])) {
    return ['ok' => false, 'error' => 'Tipo de almacén no válido.'];
}
$tecnico = (int) ($_POST['tecnico_id'] ?? 0) ?: null;
$vehiculo = (int) ($_POST['vehiculo_id'] ?? 0) ?: null;
$activo = isset($_POST['activo']) ? ((int) $_POST['activo'] === 1 ? 1 : 0) : (int) ($previo['activo'] ?? 1);
if ($tecnico && !tec_tecnico($pdo, $tecnico)) {
    return ['ok' => false, 'error' => 'El técnico responsable no existe.'];
}
if ($tipo === 'principal') {
    $st = $pdo->prepare("SELECT COUNT(*) FROM tec_almacenes WHERE tipo = 'principal' AND activo = 1 AND id <> :id");
    $st->execute([':id' => $id]);
    if ((int) $st->fetchColumn() > 0 && $activo === 1) {
        return ['ok' => false, 'error' => 'Ya hay un almacén principal activo: solo puede haber uno.'];
    }
}
if ($tipo === 'furgoneta' && $tecnico && $activo === 1) {
    $st = $pdo->prepare("SELECT nombre FROM tec_almacenes WHERE tipo = 'furgoneta' AND activo = 1 AND tecnico_id = :t AND id <> :id");
    $st->execute([':t' => $tecnico, ':id' => $id]);
    $otra = $st->fetchColumn();
    if ($otra) {
        return ['ok' => false, 'error' => 'Ese técnico ya tiene la furgoneta «' . $otra . '». Desactívala o cámbiale el técnico primero.'];
    }
}
if ($previo && $activo === 0 && (int) $previo['activo'] === 1) {
    $st = $pdo->prepare("SELECT COUNT(*) FROM tec_equipos WHERE almacen_id = :a1 AND estado IN ('en_almacen','en_furgoneta','averiado','transito')");
    $st->execute([':a1' => $id]);
    $st2 = $pdo->prepare('SELECT COUNT(*) FROM tec_stock WHERE almacen_id = :a2 AND cantidad > 0');
    $st2->execute([':a2' => $id]);
    if ((int) $st->fetchColumn() + (int) $st2->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'El almacén aún tiene equipos o material: devuélvelos antes de desactivarlo.'];
    }
}
$dir = mb_substr($in('direccion'), 0, 255) ?: null;
$notas = $in('notas') ?: null;
$now = tec_now();
if ($previo) {
    // Si cambia el técnico de una furgoneta, sus equipos pasan a responsabilidad del nuevo.
    $pdo->prepare('UPDATE tec_almacenes SET nombre = :n, tipo = :t, vehiculo_id = :v, tecnico_id = :tec, direccion = :d, activo = :a, notas = :no, updated_at = :u WHERE id = :id')
        ->execute([':n' => $nombre, ':t' => $tipo, ':v' => $vehiculo, ':tec' => $tecnico, ':d' => $dir, ':a' => $activo, ':no' => $notas, ':u' => $now, ':id' => $id]);
    if ($tipo === 'furgoneta' && (int) ($previo['tecnico_id'] ?? 0) !== (int) $tecnico) {
        $pdo->prepare("UPDATE tec_equipos SET tecnico_id = :t, updated_at = :u WHERE almacen_id = :a AND estado IN ('en_furgoneta','averiado')")
            ->execute([':t' => $tecnico, ':u' => $now, ':a' => $id]);
    }
    tec_log($pdo, 'almacen', $id, 'editar', $nombre);
    return ['ok' => true, 'message' => 'Almacén actualizado.', 'id' => $id];
}
$pdo->prepare('INSERT INTO tec_almacenes (nombre, tipo, vehiculo_id, tecnico_id, direccion, activo, notas, created_at, updated_at) VALUES (:n, :t, :v, :tec, :d, :a, :no, :c, :u)')
    ->execute([':n' => $nombre, ':t' => $tipo, ':v' => $vehiculo, ':tec' => $tecnico, ':d' => $dir, ':a' => $activo, ':no' => $notas, ':c' => $now, ':u' => $now]);
$nuevo = (int) $pdo->lastInsertId();
tec_log($pdo, 'almacen', $nuevo, 'crear', $nombre);
return ['ok' => true, 'message' => 'Almacén creado.', 'id' => $nuevo];
