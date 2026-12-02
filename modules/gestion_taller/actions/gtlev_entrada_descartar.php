<?php
/**
 * Descarta una entrada de la lista de espera con su motivo (queda en las notas con
 * fecha y usuario). La entrada no se borra: sigue en el listado filtrando «Descartado».
 */

require_once __DIR__ . '/_guard_lista_espera.php';
$guard = gtlev_action_bootstrap(['gtlev_lista.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib/lista_espera.php';

$id = (int) ($_POST['id'] ?? 0);
$entrada = $id > 0 ? gtlev_obtener_entrada($pdo, $id) : null;
if ($entrada === null) {
    return gtlev_action_respond(['ok' => false, 'error' => 'La entrada no existe o fue eliminada.']);
}
$motivo = trim((string) ($_POST['motivo'] ?? ''));
if ($motivo === '') {
    return gtlev_action_respond(['ok' => false, 'error' => 'Indica el motivo del descarte.']);
}
$ahora = gtlev_now();
$nota = '[' . date('d/m/Y H:i') . '] Descartada: ' . mb_substr($motivo, 0, 500);
try {
    $pdo->prepare('UPDATE gtlev_entradas SET estado = :estado, notas = :notas, updated_at = :ahora WHERE id = :id')
        ->execute([':estado' => 'descartado', ':notas' => trim(((string) ($entrada['notas'] ?? '')) . "\n" . $nota), ':ahora' => $ahora, ':id' => $id]);
} catch (Throwable $e) {
    error_log('[gestion_taller] entrada_descartar: ' . $e->getMessage());
    return gtlev_action_respond(['ok' => false, 'error' => 'No se pudo descartar la entrada.']);
}
return gtlev_action_respond(['ok' => true, 'message' => 'Entrada descartada: ' . $motivo]);
