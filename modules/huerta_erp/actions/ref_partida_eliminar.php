<?php
/** Reformas: elimina una partida y recalcula los totales de la orden. */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_reformas.gestionar'], ['POST']);
if (!$g['ok']) { return $g; }
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_reformas.php';

$id = (int) ($_POST['id'] ?? 0);
$st = $pdo->prepare('SELECT p.id, p.orden_id, p.descripcion, o.estado FROM tec_orden_partidas p JOIN tec_ordenes o ON o.id = p.orden_id WHERE p.id = :id AND o.linea = :lin');
$st->execute([':id' => $id, ':lin' => 'reformas']);
$pa = $st->fetch(PDO::FETCH_ASSOC);
if (!$pa) { return ['ok' => false, 'error' => 'La partida no existe.']; }
if ((string) $pa['estado'] === 'certificada') { return ['ok' => false, 'error' => 'La orden ya está certificada.']; }
$pdo->prepare('DELETE FROM tec_orden_partidas WHERE id = :id')->execute([':id' => $id]);
tec_orden_recalcular($pdo, (int) $pa['orden_id']);
tec_log($pdo, 'orden', (int) $pa['orden_id'], 'ref_partida_eliminar', (string) $pa['descripcion']);
return ['ok' => true, 'message' => 'Partida eliminada.'];
