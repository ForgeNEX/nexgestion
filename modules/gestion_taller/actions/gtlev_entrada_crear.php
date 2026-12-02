<?php
/**
 * Alta de una entrada en la lista de espera. Forma canónica: guard → validación
 * compartida → escritura preparada → return {ok,message}/{ok:false,error}.
 */

require_once __DIR__ . '/_guard_lista_espera.php';
$guard = gtlev_action_bootstrap(['gtlev_lista.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib/lista_espera.php';
gtlev_ensure_schema($pdo); // columnas nuevas (p. ej. necesita_sustitucion) antes de escribir

$entrada = gtlev_validar_entrada($_POST);
if (!$entrada['ok']) {
    return ['ok' => false, 'error' => $entrada['error']];
}
$d = $entrada['data'];
if (in_array($d['estado'], ['en_recepcion', 'en_taller'], true)) {
    $d['estado'] = 'nuevo'; // esos estados los pone el flujo, no el alta
}
$d['created_by_user_id'] = (int) ($GLOBALS['current_user_id'] ?? 0) ?: null;

try {
    $columnas = array_keys($d);
    $marcadores = array_map(static fn (string $c): string => ':' . $c, $columnas);
    $sql = 'INSERT INTO gtlev_entradas (' . implode(', ', $columnas) . ') VALUES (' . implode(', ', $marcadores) . ')';
    $sentencia = $pdo->prepare($sql);
    foreach ($d as $clave => $valor) {
        $sentencia->bindValue(':' . $clave, $valor);
    }
    $sentencia->execute();
} catch (Throwable $e) {
    error_log('[gestion_taller] entrada_crear: ' . $e->getMessage());

    return ['ok' => false, 'error' => 'No se pudo crear la entrada en la lista de espera.'];
}

return ['ok' => true, 'message' => 'Entrada añadida a la lista de espera.'];
