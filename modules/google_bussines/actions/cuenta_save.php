<?php
/**
 * GOOGLE BUSINESS · cuenta_save — crea o actualiza una conexión (gb_cuentas).
 * Wizard de 2 pasos de la vista gb_cuentas (modal, envía por gbPost):
 *   - oauth / agencia: nombre + email Google (+ cliente, grupo ubicaciones,
 *     notas). El botón «Autorizar con Google» envía autorizar=1 y SIMULA el
 *     OAuth: estado 'conectada' y token_expira a +60 días (sin APIs reales en
 *     preview; punto de enchufe para el flujo OAuth de producción).
 *   - manual: solo nombre/cliente/notas → estado 'manual' (los cambios de sus
 *     fichas generarán tareas pendientes de aplicar en Google).
 * Errores de validación → {ok:false, errors:{campo:msg}} para pintado inline.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_cuentas.crear', 'gb_cuentas.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

$id        = (int)($_POST['id'] ?? 0);
$nombre    = trim((string)($_POST['nombre'] ?? ''));
$metodo    = trim((string)($_POST['metodo'] ?? 'manual'));
$email     = trim((string)($_POST['google_email'] ?? ''));
$clienteId = (int)($_POST['cliente_id'] ?? 0) ?: null;
$grupo     = trim((string)($_POST['grupo_ubicaciones'] ?? ''));
$notas     = trim((string)($_POST['notas'] ?? ''));
$autorizar = !empty($_POST['autorizar']);
$now       = date('Y-m-d H:i:s');

// ── Validación ───────────────────────────────────────────────────────────────
$errors = [];
if (!isset(gb_metodos_conexion()[$metodo])) {
    $errors['metodo'] = 'Método de conexión no válido.';
}
if ($nombre === '') {
    $errors['nombre'] = 'El nombre de la conexión es obligatorio.';
} elseif (mb_strlen($nombre) > 120) {
    $errors['nombre'] = 'Nombre demasiado largo (máx. 120 caracteres).';
}
if (in_array($metodo, ['oauth', 'agencia'], true)) {
    if ($email === '') {
        $errors['google_email'] = 'Indica la cuenta de Google a vincular.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['google_email'] = 'El email de Google no parece válido.';
    }
}
if ($clienteId !== null) {
    $cli = gb_fetch('clients', $clienteId);
    if (!$cli) $errors['cliente_id'] = 'El cliente seleccionado no existe.';
}
if ($errors) {
    return gb_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Revisa los campos marcados del formulario.', 'errors' => $errors, 'old' => $_POST]);
}

$esConectable = in_array($metodo, ['oauth', 'agencia'], true);
$tokenExpira  = $esConectable && $autorizar ? date('Y-m-d H:i:s', strtotime('+60 days')) : null;

// ── Actualizar ───────────────────────────────────────────────────────────────
if ($id > 0) {
    $cuenta = gb_cuenta($id);
    if (!$cuenta) {
        return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La conexión no existe o fue eliminada.']);
    }
    // El método NO se cambia al editar (las fichas dependen de él); solo datos.
    $sets   = 'nombre = ?, google_email = ?, cliente_id = ?, grupo_ubicaciones = ?, notas = ?, updated_at = ?';
    $params = [$nombre, $email !== '' ? $email : null, $clienteId, $grupo !== '' ? $grupo : null, $notas !== '' ? $notas : null, $now];
    $msg    = 'Conexión «' . $nombre . '» actualizada.';
    if ($cuenta['metodo'] !== 'manual' && $autorizar) {
        // Re-autorización desde el editor: renueva el token simulado.
        $sets .= ', estado = ?, token_expira = ?';
        array_push($params, 'conectada', $tokenExpira ?? date('Y-m-d H:i:s', strtotime('+60 days')));
        $pdo->prepare('INSERT INTO gb_sync_log (cuenta_id, fecha, tipo, resultado, detalle) VALUES (?,?,?,?,?)')
            ->execute([$id, $now, 'reconnect', 'ok', 'Re-autorización OAuth simulada al editar la conexión.']);
        $msg = 'Conexión «' . $nombre . '» actualizada y re-autorizada (token renovado 60 días).';
    }
    $params[] = $id;
    $pdo->prepare("UPDATE gb_cuentas SET $sets WHERE id = ?")->execute($params);
    return gb_action_respond(['ok' => true, 'id' => $id, 'msg' => $msg]);
}

// ── Crear ────────────────────────────────────────────────────────────────────
if ($esConectable) {
    // Autorización simulada: conectada con token a 60 días; si (raro) llega sin
    // autorizar, queda 'expirada' para forzar el paso de reconexión.
    $estado = $autorizar ? 'conectada' : 'expirada';
} else {
    $estado = 'manual';
}

$st = $pdo->prepare('INSERT INTO gb_cuentas (nombre, metodo, google_email, cliente_id, grupo_ubicaciones, estado, token_expira, ultimo_sync, notas, created_at, updated_at)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?)');
$st->execute([
    $nombre, $metodo,
    $email !== '' ? $email : null,
    $clienteId,
    $grupo !== '' ? $grupo : null,
    $estado, $tokenExpira,
    $esConectable && $autorizar ? $now : null,
    $notas !== '' ? $notas : null,
    $now, $now,
]);
$nuevoId = (int)$pdo->lastInsertId();

if ($esConectable && $autorizar) {
    $pdo->prepare('INSERT INTO gb_sync_log (cuenta_id, fecha, tipo, resultado, detalle) VALUES (?,?,?,?,?)')
        ->execute([$nuevoId, $now, 'reconnect', 'ok',
                   'Autorización OAuth simulada (' . (gb_metodos_conexion()[$metodo]['label'] ?? $metodo) . ') — token válido 60 días.']);
    $msg = 'Conexión «' . $nombre . '» autorizada y conectada. Token válido hasta ' . gb_date_es($tokenExpira) . '.';
} else {
    $msg = 'Conexión manual «' . $nombre . '» creada. Los cambios de sus fichas se añadirán a Tareas pendientes.';
}

return gb_action_respond(['ok' => true, 'id' => $nuevoId, 'msg' => $msg]);
