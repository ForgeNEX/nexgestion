<?php
/**
 * whatsapp · contacto_link — vincula un contacto de WhatsApp con el CRM.
 *
 * Entrada: contacto_id + UNA de estas opciones:
 *   - cliente_id=N            → vincula con un cliente existente (clients)
 *   - prospecto_id=N          → vincula con un prospecto existente (prospects)
 *   - desvincular=1           → quita cualquier vínculo
 *   - crear=cliente|prospecto → crea la ficha en el CRM prerrellenada (nombre, telefono)
 *                               y vincula. Solo se insertan las columnas que existan
 *                               realmente en la tabla (PRAGMA table_info / SHOW COLUMNS).
 * El vínculo es exclusivo: un contacto apunta a un cliente O a un prospecto.
 */
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

$boot = wa_action_bootstrap(['wa_contactos.editar', 'wa_contactos.gestionar'], ['POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

if (!function_exists('wa_table_columns')) {
    /** @return array<int,string> nombres de columnas de la tabla (vacío si no existe). */
    function wa_table_columns(PDO $pdo, string $table): array {
        if (!preg_match('/^[a-z0-9_]+$/i', $table)) return [];
        $cols = [];
        try {
            $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                foreach ($pdo->query('PRAGMA table_info(' . $table . ')')->fetchAll(PDO::FETCH_ASSOC) as $r) { $cols[] = (string) $r['name']; }
            } else {
                foreach ($pdo->query('SHOW COLUMNS FROM `' . $table . '`')->fetchAll(PDO::FETCH_ASSOC) as $r) { $cols[] = (string) ($r['Field'] ?? ''); }
            }
        } catch (Throwable $e) { return []; }
        return array_values(array_filter($cols));
    }
}

$contactoId = (int) ($_POST['contacto_id'] ?? 0);
if ($contactoId <= 0) { return ['ok' => false, 'error' => 'Contacto no válido.']; }

$agent = wa_current_agent($pdo, wa_current_user_id());
if ($agent['rol'] === 'lectura') { return ['ok' => false, 'error' => 'Tu rol en WhatsApp es de solo lectura.']; }

$stmt = $pdo->prepare('SELECT id, telefono, nombre, nombre_perfil_wa FROM wa_contactos WHERE id = ?');
$stmt->execute([$contactoId]);
$contacto = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$contacto) { return ['ok' => false, 'error' => 'El contacto no existe.']; }

$clienteId = (int) ($_POST['cliente_id'] ?? 0);
$prospectoId = (int) ($_POST['prospecto_id'] ?? 0);
$desvincular = !empty($_POST['desvincular']);
$crear = strtolower(trim((string) ($_POST['crear'] ?? '')));

$upd = $pdo->prepare('UPDATE wa_contactos SET cliente_id = ?, prospecto_id = ? WHERE id = ?');

// 1) Desvincular
if ($desvincular) {
    $upd->execute([null, null, $contactoId]);
    return ['ok' => true, 'contacto_id' => $contactoId, 'mensaje' => 'Contacto desvinculado del CRM.'];
}

// 2) Vincular con cliente existente
if ($clienteId > 0) {
    $nombreCli = null;
    try {
        $s = $pdo->prepare('SELECT name FROM clients WHERE id = ?');
        $s->execute([$clienteId]);
        $nombreCli = $s->fetchColumn();
        if ($nombreCli === false) { return ['ok' => false, 'error' => 'El cliente indicado no existe.']; }
    } catch (Throwable $e) { /* clients no consultable en este entorno: se guarda sin validar */ }
    $upd->execute([$clienteId, null, $contactoId]);
    return ['ok' => true, 'contacto_id' => $contactoId, 'cliente_id' => $clienteId,
        'mensaje' => 'Contacto vinculado al cliente' . ($nombreCli ? ' "' . $nombreCli . '"' : '') . '.'];
}

// 3) Vincular con prospecto existente
if ($prospectoId > 0) {
    $nombrePro = null;
    try {
        $s = $pdo->prepare('SELECT name FROM prospects WHERE id = ?');
        $s->execute([$prospectoId]);
        $nombrePro = $s->fetchColumn();
        if ($nombrePro === false) { return ['ok' => false, 'error' => 'El prospecto indicado no existe.']; }
    } catch (Throwable $e) { /* prospects puede no existir: se guarda sin validar */ }
    $upd->execute([null, $prospectoId, $contactoId]);
    return ['ok' => true, 'contacto_id' => $contactoId, 'prospecto_id' => $prospectoId,
        'mensaje' => 'Contacto vinculado al prospecto' . ($nombrePro ? ' "' . $nombrePro . '"' : '') . '.'];
}

// 4) Crear ficha en el CRM y vincular
if ($crear === 'cliente' || $crear === 'prospecto') {
    $nombre = trim((string) ($_POST['nombre'] ?? ''));
    if ($nombre === '') { $nombre = (string) ($contacto['nombre'] ?: $contacto['nombre_perfil_wa'] ?: wa_format_phone((string) $contacto['telefono'])); }
    $email = trim((string) ($_POST['email'] ?? ''));
    $telefono = (string) $contacto['telefono'];
    $tabla = $crear === 'cliente' ? 'clients' : 'prospects';
    $cols = wa_table_columns($pdo, $tabla);
    if ($cols === [] || !in_array('name', $cols, true)) {
        return ['ok' => false, 'error' => 'La tabla "' . $tabla . '" del CRM no está disponible en este entorno; no se puede crear la ficha.'];
    }
    $deseadas = $crear === 'cliente'
        ? ['name' => $nombre, 'phone' => $telefono, 'email' => $email !== '' ? $email : null]
        : ['name' => $nombre, 'prospect_type' => 'persona', 'email' => $email !== '' ? $email : null, 'phone' => $telefono, 'source' => 'whatsapp', 'status' => 'nuevo'];
    $insCols = []; $insVals = [];
    foreach ($deseadas as $col => $val) {
        if (in_array($col, $cols, true)) { $insCols[] = $col; $insVals[] = $val; }
    }
    if (in_array('created_at', $cols, true)) { $insCols[] = 'created_at'; $insVals[] = date('Y-m-d H:i:s'); }
    try {
        $sql = 'INSERT INTO ' . $tabla . ' (' . implode(', ', $insCols) . ') VALUES (' . implode(', ', array_fill(0, count($insCols), '?')) . ')';
        $pdo->prepare($sql)->execute($insVals);
        $nuevoId = (int) $pdo->lastInsertId();
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'No se pudo crear la ficha en el CRM: ' . $e->getMessage()];
    }
    if ($nuevoId <= 0) { return ['ok' => false, 'error' => 'El CRM no devolvió el id de la ficha creada.']; }
    if ($crear === 'cliente') { $upd->execute([$nuevoId, null, $contactoId]); }
    else { $upd->execute([null, $nuevoId, $contactoId]); }
    // Si el contacto no tenía nombre, aprovechamos el que se usó para la ficha.
    if (empty($contacto['nombre'])) {
        $pdo->prepare('UPDATE wa_contactos SET nombre = ? WHERE id = ?')->execute([$nombre, $contactoId]);
    }
    return ['ok' => true, 'contacto_id' => $contactoId, ($crear === 'cliente' ? 'cliente_id' : 'prospecto_id') => $nuevoId,
        'mensaje' => ($crear === 'cliente' ? 'Cliente' : 'Prospecto') . ' "' . $nombre . '" creado y vinculado.'];
}

return ['ok' => false, 'error' => 'Indica qué vincular: cliente_id, prospecto_id, desvincular=1 o crear=cliente|prospecto.'];
