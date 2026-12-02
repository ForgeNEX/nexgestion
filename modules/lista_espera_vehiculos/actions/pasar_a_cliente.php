<?php
/**
 * «Pasar a cliente»: crea el contacto en Clientes del core (tabla `clients`) con
 * los datos del posible cliente de la entrada, o lo enlaza si ya existe uno con
 * ese teléfono/email. Guarda el vínculo (`cliente_id`) en la entrada.
 *
 * Replica el patrón de `captacion_vehiculos` de forma autónoma: lee el esquema
 * REAL de `clients` y rellena nombre/apellidos/teléfono/email/NIF/dirección,
 * propiedad, estado, etapa (lifecycle_stage='cliente' para que el Taller lo vea),
 * borrado lógico y cualquier columna NOT NULL. NO modifica ningún otro módulo.
 */

require_once __DIR__ . '/_guard.php';
$guard = lev_action_bootstrap(['lev_lista.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib.php';

$id = (int) ($_POST['id'] ?? 0);
$entrada = $id > 0 ? lev_obtener_entrada($pdo, $id) : null;
if ($entrada === null) {
    return lev_action_respond(['ok' => false, 'error' => 'La entrada no existe o fue eliminada.']);
}

// Ya vinculada: no se duplica.
if ((int) ($entrada['cliente_id'] ?? 0) > 0) {
    return lev_action_respond([
        'ok' => true,
        'client_id' => (int) $entrada['cliente_id'],
        'cliente_url' => lev_cliente_url((int) $entrada['cliente_id']),
        'message' => 'Esta entrada ya estaba vinculada a un cliente del CRM.',
        'ya_existia' => true,
    ]);
}

$nombre = trim((string) ($entrada['cli_nombre'] ?? ''));
if ($nombre === '') {
    return lev_action_respond(['ok' => false, 'error' => 'Falta el nombre del posible cliente.']);
}

$schema = lev_clients_schema($pdo);
if ($schema === []) {
    return lev_action_respond(['ok' => false, 'error' => 'No se ha podido leer la tabla de Clientes del CRM (¿existe «clients»?).']);
}

$ahora = lev_now();
$uid = (int) ($GLOBALS['current_user_id'] ?? 0);
$uname = trim((string) (($GLOBALS['current_user']['name'] ?? '') ?: ''));

// ¿Ya existe un cliente con ese teléfono o email? → enlazar en vez de duplicar.
$existente = lev_cliente_existente($pdo, $schema, (string) ($entrada['cli_telefono'] ?? ''), (string) ($entrada['cli_email'] ?? ''));
if ($existente !== null) {
    $clienteId = $existente['id'];
    try {
        $pdo->prepare('UPDATE lev_entradas SET cliente_id = :cid, cliente_creado_at = :ahora, updated_at = :ahora WHERE id = :id')
            ->execute([':cid' => $clienteId, ':ahora' => $ahora, ':id' => $id]);
    } catch (Throwable $e) {
        error_log('[lista_espera_vehiculos] pasar_a_cliente(link): ' . $e->getMessage());
    }
    $nombreExistente = lev_cliente_nombre_fila($existente['fila']);

    return lev_action_respond([
        'ok' => true,
        'client_id' => $clienteId,
        'cliente_url' => lev_cliente_url($clienteId),
        'message' => 'Ya existía un cliente con ese contacto («' . ($nombreExistente !== '' ? $nombreExistente : $nombre) . '»): se ha vinculado en vez de crear uno nuevo.',
        'duplicado' => true,
    ]);
}

// Alta nueva adaptada al esquema real.
$construida = lev_clients_fila_construir($schema, [
    'nombre' => $nombre,
    'apellidos' => (string) ($entrada['cli_apellidos'] ?? ''),
    'telefono' => (string) ($entrada['cli_telefono'] ?? ''),
    'email' => (string) ($entrada['cli_email'] ?? ''),
    'nif' => (string) ($entrada['cli_nif'] ?? ''),
    'direccion' => (string) ($entrada['cli_direccion'] ?? ''),
    'notas' => 'Alta desde Lista de espera de vehículos · entrada #' . $id
        . ((string) ($entrada['veh_matricula'] ?? '') !== '' ? ' (' . (string) $entrada['veh_matricula'] . ')' : ''),
], [
    'user_id' => $uid,
    'user_name' => $uname,
    'ahora' => $ahora,
    'tipo' => 'Cliente de taller',
    'origen' => 'Lista de espera de vehículos',
]);
$datos = $construida['datos'];

$colNombre = lev_clients_col($schema, ['name', 'nombre', 'razon_social', 'full_name', 'nombre_completo', 'cliente', 'titulo']);
if ($colNombre === null || !isset($datos[$colNombre])) {
    return lev_action_respond(['ok' => false, 'error' => 'La tabla de Clientes no tiene una columna de nombre reconocible. Columnas: ' . implode(', ', array_keys($schema)) . '.']);
}

try {
    $campos = array_keys($datos);
    $sql = 'INSERT INTO clients (' . implode(', ', $campos) . ') VALUES (' . implode(', ', array_fill(0, count($campos), '?')) . ')';
    $pdo->prepare($sql)->execute(array_values($datos));
    $clienteId = (int) $pdo->lastInsertId();
} catch (Throwable $e) {
    error_log('[lista_espera_vehiculos] pasar_a_cliente(insert): ' . $e->getMessage());

    return lev_action_respond(['ok' => false, 'error' => 'La base de datos rechazó el alta del cliente: ' . $e->getMessage()]);
}
if ($clienteId <= 0) {
    return lev_action_respond(['ok' => false, 'error' => 'El cliente no se ha creado: la base de datos no devolvió un identificador.']);
}

try {
    $pdo->prepare('UPDATE lev_entradas SET cliente_id = :cid, cliente_creado_at = :ahora, updated_at = :ahora, estado = CASE WHEN estado = :nuevo THEN :contactado ELSE estado END WHERE id = :id')
        ->execute([':cid' => $clienteId, ':ahora' => $ahora, ':nuevo' => 'nuevo', ':contactado' => 'contactado', ':id' => $id]);
} catch (Throwable $e) {
    error_log('[lista_espera_vehiculos] pasar_a_cliente(vinculo): ' . $e->getMessage());
}

return lev_action_respond([
    'ok' => true,
    'client_id' => $clienteId,
    'cliente_url' => lev_cliente_url($clienteId),
    'message' => 'Cliente «' . $nombre . '» creado en el CRM y vinculado a la entrada.',
]);
