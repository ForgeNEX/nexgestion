<?php
/**
 * Entrega (o edición) de herramienta/EPI a un técnico. POST.
 * articulo_id, tecnico_id, cantidad, talla, numero_serie, fecha_entrega, fecha_caducidad (si vacía se calcula
 * con caducidad_meses del artículo), notas, descontar=1 (solo en alta: descuenta del almacén principal).
 */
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
$previo = null;
if ($id > 0) {
    $st = $pdo->prepare('SELECT * FROM tec_asignaciones WHERE id = :id');
    $st->execute([':id' => $id]);
    $previo = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$previo) {
        return ['ok' => false, 'error' => 'La entrega no existe.'];
    }
}
$artId = (int) ($_POST['articulo_id'] ?? ($previo['articulo_id'] ?? 0));
$tecId = (int) ($_POST['tecnico_id'] ?? ($previo['tecnico_id'] ?? 0));
$art = tec_articulo($pdo, $artId);
if (!$art || !in_array((string) $art['categoria'], ['herramienta', 'epi'], true)) {
    return ['ok' => false, 'error' => 'Elige una herramienta o EPI del catálogo.'];
}
if (!tec_tecnico($pdo, $tecId)) {
    return ['ok' => false, 'error' => 'Elige el técnico.'];
}
$cant = tec_num($_POST['cantidad'] ?? 1);
if ($cant <= 0) {
    $cant = 1.0;
}
$raw = $in('fecha_entrega');
$entrega = tec_date($raw);
if ($raw !== '' && $entrega === '') {
    return ['ok' => false, 'error' => 'La fecha de entrega no es válida (dd/mm/aaaa).'];
}
$entrega = $entrega ?: tec_today();
$rawCad = $in('fecha_caducidad');
$cad = tec_date($rawCad);
if ($rawCad !== '' && $cad === '') {
    return ['ok' => false, 'error' => 'La fecha de caducidad no es válida (dd/mm/aaaa).'];
}
if ($cad === '' && (int) ($art['caducidad_meses'] ?? 0) > 0) {
    $cad = (new DateTimeImmutable($entrega, tec_tz()))->modify('+' . (int) $art['caducidad_meses'] . ' months')->format('Y-m-d');
}
if ($cad !== '' && $cad < $entrega) {
    return ['ok' => false, 'error' => 'La caducidad no puede ser anterior a la entrega.'];
}
$vals = [':a' => $artId, ':t' => $tecId, ':c' => $cant, ':talla' => mb_substr($in('talla'), 0, 20) ?: null,
    ':ns' => mb_strtoupper(mb_substr($in('numero_serie'), 0, 120)) ?: null, ':fe' => $entrega, ':fc' => $cad ?: null,
    ':n' => mb_substr($in('notas'), 0, 255) ?: null, ':u' => tec_now()];
try {
    if ($previo) {
        $vals[':id'] = $id;
        $pdo->prepare('UPDATE tec_asignaciones SET articulo_id = :a, tecnico_id = :t, cantidad = :c, talla = :talla, numero_serie = :ns, fecha_entrega = :fe, fecha_caducidad = :fc, notas = :n, updated_at = :u WHERE id = :id')
            ->execute($vals);
        return ['ok' => true, 'message' => 'Entrega actualizada.', 'id' => $id];
    }
    $nuevo = tec_alm_tx($pdo, static function () use ($pdo, $vals, $art, $artId, $tecId, $cant) {
        $vals[':cr'] = tec_now();
        $pdo->prepare("INSERT INTO tec_asignaciones (articulo_id, tecnico_id, cantidad, talla, numero_serie, fecha_entrega, fecha_caducidad, estado, notas, created_at, updated_at)
            VALUES (:a, :t, :c, :talla, :ns, :fe, :fc, 'entregado', :n, :cr, :u)")->execute($vals);
        $nid = (int) $pdo->lastInsertId();
        if (!empty($_POST['descontar'])) {
            tec_stock_mover($pdo, $artId, $cant, tec_almacen_principal_id($pdo), null, 'carga_furgoneta',
                ['tecnico_destino_id' => $tecId, 'notas' => 'Entrega de ' . ($art['categoria'] === 'epi' ? 'EPI' : 'herramienta') . ' #' . $nid]);
        }
        return $nid;
    });
} catch (InvalidArgumentException | RuntimeException $e) {
    return ['ok' => false, 'error' => $e->getMessage()];
}
tec_log($pdo, 'asignacion', (int) $nuevo, 'entregar', (string) $art['codigo'], $tecId);
return ['ok' => true, 'message' => 'Entrega registrada.', 'id' => $nuevo];
