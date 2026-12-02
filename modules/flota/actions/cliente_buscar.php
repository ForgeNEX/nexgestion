<?php
/**
 * FLOTA · Acción cliente_buscar — autocompletar de clientes del core para el
 * panel de operación de la ficha de vehículo. GET q (mínimo 2 caracteres) →
 * LIKE sobre las columnas presentes de clients (name/email/phone/nif: el
 * esquema del core puede variar, se detectan primero), máximo 10 resultados
 * ordenados por nombre. Respuesta: {ok:true, clientes:[{id,name,email?,phone?}]}.
 */
require_once __DIR__ . '/_guard.php';
$guard = flota_action_bootstrap(__FILE__, ['flota_vehiculo.ver'], ['GET']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

$q = trim((string)($_GET['q'] ?? ''));
if (function_exists('mb_strlen') ? mb_strlen($q) < 2 : strlen($q) < 2) {
    return fl_action_respond(['ok' => true, 'clientes' => []]);
}

// ── Columnas realmente presentes en clients (el esquema del core varía) ─────
$columnas = [];
try {
    if (fl_is_mysql($pdo)) {
        foreach ($pdo->query('SHOW COLUMNS FROM clients')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $c) {
            $columnas[] = strtolower((string)$c['Field']);
        }
    } else {
        foreach ($pdo->query('PRAGMA table_info(clients)')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $c) {
            $columnas[] = strtolower((string)$c['name']);
        }
    }
} catch (Throwable $e) { /* seguir con el fallback */ }
if (!$columnas) {
    try {
        $st = $pdo->query('SELECT * FROM clients LIMIT 1');
        $fila = $st->fetch(PDO::FETCH_ASSOC);
        if ($fila) $columnas = array_map('strtolower', array_keys($fila));
    } catch (Throwable $e) { /* tabla no disponible */ }
}
if (!$columnas) $columnas = ['id', 'name'];

$buscables    = array_values(array_intersect(['name', 'email', 'phone', 'nif'], $columnas));
if (!$buscables) $buscables = ['name'];
$seleccionadas = array_values(array_intersect(['id', 'name', 'email', 'phone'], $columnas));
if (!in_array('id', $seleccionadas, true))   array_unshift($seleccionadas, 'id');
if (!in_array('name', $seleccionadas, true)) $seleccionadas[] = 'name';

$clientes = [];
try {
    $where  = implode(' OR ', array_map(fn($c) => "$c LIKE ?", $buscables));
    $st = $pdo->prepare('SELECT ' . implode(', ', $seleccionadas) . " FROM clients WHERE $where ORDER BY name LIMIT 10");
    $st->execute(array_fill(0, count($buscables), '%' . $q . '%'));
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $fila) {
        $c = ['id' => (int)$fila['id'], 'name' => (string)($fila['name'] ?? ('Cliente #' . $fila['id']))];
        if (isset($fila['email']) && $fila['email'] !== null && $fila['email'] !== '') $c['email'] = (string)$fila['email'];
        if (isset($fila['phone']) && $fila['phone'] !== null && $fila['phone'] !== '') $c['phone'] = (string)$fila['phone'];
        $clientes[] = $c;
    }
} catch (Throwable $e) {
    error_log('[flota cliente_buscar] ' . $e->getMessage());
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No se pudo buscar en la tabla de clientes.', 'clientes' => []]);
}

return fl_action_respond(['ok' => true, 'clientes' => $clientes]);
