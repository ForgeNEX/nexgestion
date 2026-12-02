<?php
/**
 * Reformas: cierre de la orden. resultado = realizado (reparada) | cancelada.
 * Realizada exige conformidad (nombre del cliente) y firma: dibujada (campo `firma`,
 * dataURL PNG/JPEG → tec_guardar_dataurl) o un adjunto «Parte firmado» ya subido.
 * Recalcula totales. Las notas se añaden a las observaciones.
 */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_reformas.gestionar'], ['POST']);
if (!$g['ok']) { return $g; }
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_reformas.php';

$ordenId = (int) ($_POST['orden_id'] ?? 0);
$o = tec_ref_orden($pdo, $ordenId);
if (!$o) { return ['ok' => false, 'error' => 'Orden de reformas no encontrada.']; }
if ((string) $o['estado'] === 'certificada') { return ['ok' => false, 'error' => 'La orden ya está certificada.']; }
$resultado = (string) ($_POST['resultado'] ?? '');
if (!in_array($resultado, ['realizado', 'cancelada'], true)) { return ['ok' => false, 'error' => 'Selecciona el resultado del cierre.']; }
$nombre = trim(mb_substr((string) ($_POST['conforme_nombre'] ?? ''), 0, 160));
$dni = strtoupper(trim(mb_substr((string) ($_POST['conforme_dni'] ?? ''), 0, 20)));
$firma = trim((string) ($_POST['firma'] ?? ''));
$notas = trim(mb_substr((string) ($_POST['notas'] ?? ''), 0, 1000));
$fecha = tec_date((string) ($_POST['fecha'] ?? '')) ?: tec_today();
$hora = tec_time((string) ($_POST['hora'] ?? '')) ?: substr(tec_now(), 11, 5);

$firmaRuta = null;
if ($resultado === 'realizado') {
    if ($nombre === '') { return ['ok' => false, 'error' => 'Indica el nombre de la persona que da la conformidad.']; }
    $parte = $pdo->prepare("SELECT COUNT(*) FROM tec_orden_adjuntos WHERE orden_id = :o AND tipo IN ('parte', 'firma')");
    $parte->execute([':o' => $ordenId]);
    $tieneParte = (int) $parte->fetchColumn() > 0 || !empty($o['firma_path']);
    if ($firma === '' && !$tieneParte) { return ['ok' => false, 'error' => 'Falta la firma del cliente: dibújala o sube el parte firmado.']; }
}
if ($firma !== '') {
    try {
        $s = tec_guardar_dataurl($firma, 'reformas');
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Firma: ' . $e->getMessage()];
    }
    $firmaRuta = $s['ruta'];
    $pdo->prepare('INSERT INTO tec_orden_adjuntos (orden_id, tipo, ruta, nombre, mime, created_by, created_at) VALUES (:o, :t, :r, :n, :m, :by, :c)')
        ->execute([':o' => $ordenId, ':t' => 'firma', ':r' => $s['ruta'], ':n' => 'Firma ' . ($nombre ?: 'cliente') . '.' . ($s['mime'] === 'image/png' ? 'png' : 'jpg'), ':m' => $s['mime'], ':by' => tec_user_id() ?: null, ':c' => tec_now()]);
}

$sets = ['estado = :e', 'cerrada_at = :ca', 'updated_at = :u'];
$p = [':e' => $resultado, ':ca' => "$fecha $hora:00", ':u' => tec_now(), ':id' => $ordenId];
if ($nombre !== '') { $sets[] = 'conforme_nombre = :cn'; $p[':cn'] = $nombre; }
if ($dni !== '') { $sets[] = 'conforme_dni = :cd'; $p[':cd'] = $dni; }
if ($firmaRuta !== null) { $sets[] = 'firma_path = :fp'; $p[':fp'] = $firmaRuta; }
if ($notas !== '') { $sets[] = 'observaciones = :ob'; $p[':ob'] = trim((string) $o['observaciones'] . "\n[" . tec_fecha_humana(tec_now()) . '] Cierre: ' . $notas); }
$pdo->prepare('UPDATE tec_ordenes SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($p);
tec_orden_recalcular($pdo, $ordenId);
tec_log($pdo, 'orden', $ordenId, 'ref_cierre', $resultado . ($nombre !== '' ? ' · conforme ' . $nombre : ''), (int) $o['tecnico_id'] ?: null);

$v = $pdo->prepare('SELECT COUNT(*) FROM tec_orden_visitas WHERE orden_id = :o');
$v->execute([':o' => $ordenId]);
$msg = $resultado === 'realizado' ? 'Orden cerrada como realizada. Queda pendiente de certificar.' : 'Orden cancelada.';
if ((int) $v->fetchColumn() === 0) { $msg .= ' Aviso: no tiene visitas registradas.'; }
return ['ok' => true, 'message' => $msg];
