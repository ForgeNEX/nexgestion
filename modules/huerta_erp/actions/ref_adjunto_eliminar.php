<?php
/** Reformas: elimina un adjunto (registro y fichero). */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_reformas.gestionar'], ['POST']);
if (!$g['ok']) { return $g; }
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_reformas.php';

$id = (int) ($_POST['id'] ?? 0);
$st = $pdo->prepare('SELECT a.*, o.estado, o.firma_path FROM tec_orden_adjuntos a JOIN tec_ordenes o ON o.id = a.orden_id WHERE a.id = :id AND o.linea = :lin');
$st->execute([':id' => $id, ':lin' => 'reformas']);
$a = $st->fetch(PDO::FETCH_ASSOC);
if (!$a) { return ['ok' => false, 'error' => 'El adjunto no existe.']; }
if ((string) $a['estado'] === 'certificada') { return ['ok' => false, 'error' => 'La orden ya está certificada; su documentación no se puede borrar.']; }
$pdo->prepare('DELETE FROM tec_orden_adjuntos WHERE id = :id')->execute([':id' => $id]);
if ((string) $a['firma_path'] === (string) $a['ruta']) {
    $pdo->prepare('UPDATE tec_ordenes SET firma_path = NULL WHERE id = :id')->execute([':id' => (int) $a['orden_id']]);
}
$ruta = tec_ruta_subida('reformas', (string) $a['ruta']);
if ($ruta !== null) { @unlink($ruta); }
tec_log($pdo, 'orden', (int) $a['orden_id'], 'ref_adjunto_eliminar', (string) $a['nombre']);
return ['ok' => true, 'message' => 'Adjunto eliminado.'];
