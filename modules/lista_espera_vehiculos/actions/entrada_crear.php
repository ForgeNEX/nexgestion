<?php
/**
 * Alta de una entrada en la lista de espera. Forma canónica: guard → validación
 * compartida → escritura preparada → return {ok,message}/{ok:false,error}.
 */

require_once __DIR__ . '/_guard.php';
$guard = lev_action_bootstrap(['lev_lista.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib.php';

$entrada = lev_validar_entrada($_POST);
if (!$entrada['ok']) {
    return ['ok' => false, 'error' => $entrada['error']];
}
$d = $entrada['data'];
$d['created_by_user_id'] = (int) ($GLOBALS['current_user_id'] ?? 0) ?: null;

try {
    $columnas = array_keys($d);
    $marcadores = array_map(static fn (string $c): string => ':' . $c, $columnas);
    $sql = 'INSERT INTO lev_entradas (' . implode(', ', $columnas) . ') VALUES (' . implode(', ', $marcadores) . ')';
    $sentencia = $pdo->prepare($sql);
    foreach ($d as $clave => $valor) {
        $sentencia->bindValue(':' . $clave, $valor);
    }
    $sentencia->execute();
} catch (Throwable $e) {
    error_log('[lista_espera_vehiculos] entrada_crear: ' . $e->getMessage());

    return ['ok' => false, 'error' => 'No se pudo crear la entrada en la lista de espera.'];
}

return ['ok' => true, 'message' => 'Entrada añadida a la lista de espera.'];
