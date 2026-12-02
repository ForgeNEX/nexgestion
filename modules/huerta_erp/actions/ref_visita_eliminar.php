<?php
/** Reformas: elimina una visita y recalcula los totales de la orden. */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_reformas.gestionar'], ['POST']);
if (!$g['ok']) { return $g; }
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_reformas.php';

$id = (int) ($_POST['id'] ?? 0);
$st = $pdo->prepare('SELECT v.id, v.orden_id, o.estado FROM tec_orden_visitas v JOIN tec_ordenes o ON o.id = v.orden_id WHERE v.id = :id AND o.linea = :lin');
$st->execute([':id' => $id, ':lin' => 'reformas']);
$v = $st->fetch(PDO::FETCH_ASSOC);
if (!$v) { return ['ok' => false, 'error' => 'La visita no existe.']; }
if ((string) $v['estado'] === 'certificada') { return ['ok' => false, 'error' => 'La orden ya está certificada.']; }
$pdo->prepare('DELETE FROM tec_orden_visitas WHERE id = :id')->execute([':id' => $id]);
tec_orden_recalcular($pdo, (int) $v['orden_id']);
tec_log($pdo, 'orden', (int) $v['orden_id'], 'ref_visita_eliminar', 'Visita #' . $id);
return ['ok' => true, 'message' => 'Visita eliminada. Revisa las partidas de mano de obra asociadas si procede.'];
