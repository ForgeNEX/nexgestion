<?php
/** Elimina una credencial de portal. POST. */
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_tecnicos.credenciales'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_tecnicos.php';

$id = (int) ($_POST['id'] ?? 0);
$st = $pdo->prepare('SELECT c.*, o.nombre AS operadora FROM tec_credenciales c LEFT JOIN tec_operadoras o ON o.id = c.operadora_id WHERE c.id = :id');
$st->execute([':id' => $id]);
$c = $st->fetch(PDO::FETCH_ASSOC);
if (!$c) {
    return ['ok' => false, 'error' => 'La credencial no existe.'];
}
$pdo->prepare('DELETE FROM tec_credenciales WHERE id = :id')->execute([':id' => $id]);
tec_log($pdo, 'credencial', $id, 'eliminar', (string) $c['operadora'] . ' · usuario ' . (string) $c['usuario'], (int) $c['tecnico_id']);
return ['ok' => true, 'message' => 'Credencial de ' . $c['operadora'] . ' eliminada.'];
