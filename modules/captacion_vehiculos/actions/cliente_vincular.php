<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · cliente_vincular.
 *
 * Vincula el propietario de una captación con un contacto YA existente en
 * Clientes (BUILD_SPEC §3.5): guarda `cliente_id` en la captación, marca
 * actividad (cv_touch) y audita. Con `cliente_id = 0` deshace el vínculo.
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_ficha.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? ($_POST['captacion_id'] ?? 0));
$c  = $id ? cv_captacion($id) : null;
if (!$c) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La captación no existe o fue eliminada.']);
}
if (!cv_puede_editar($c)) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Esta captación la lleva ' . (string)($c['comercial_nombre'] ?: 'otro comercial')
               . ': solicita el traspaso para poder modificarla.']);
}

$clienteId = (int)($_POST['cliente_id'] ?? 0);
$anterior  = (int)($c['cliente_id'] ?? 0);

// Desvincular
if ($clienteId <= 0) {
    $pdo->prepare('UPDATE cv_captaciones SET cliente_id = NULL, updated_at = ?, updated_by = ? WHERE id = ?')
        ->execute([cv_now(), cv_current_user_name(), $id]);
    cv_audit($id, 'campo', 'Cliente del CRM', $anterior > 0 ? cv_client_name($anterior) : null, null,
             'Vínculo con Clientes deshecho.');
    cv_touch($id);
    return cv_action_respond(['ok' => true, 'msg' => 'Vínculo con Clientes deshecho.']);
}

$cliente = cv_fetch('clients', $clienteId);
if (!$cliente) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El contacto de Clientes no existe.']);
}
// Mismo criterio que cliente_convertir: el esquema de `clients` cambia entre
// instalaciones del core, así que el borrado lógico se comprueba sobre las
// columnas que la tabla tenga de verdad (si no, se vincularía un contacto que
// en Clientes ya no se ve).
$borrado = false;
foreach (cv_clients_schema() as $col => $meta) {
    if (in_array($col, ['deleted_at', 'fecha_baja', 'baja_en', 'archived_at', 'archivado_en'], true)) {
        if (!empty($cliente[$col])) { $borrado = true; break; }
    }
    if (in_array($col, ['is_deleted', 'deleted', 'borrado', 'eliminado', 'archivado', 'is_archived', 'baja'], true)) {
        if ((int)($cliente[$col] ?? 0) === 1) { $borrado = true; break; }
    }
}
if ($borrado) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Ese contacto está dado de baja en Clientes: recupéralo allí o crea uno nuevo desde la captación.']);
}
if ($anterior === $clienteId) {
    // Se devuelven igualmente los datos: quien pulsa «Vincular» otra vez suele
    // querer precisamente traerse lo que hay en la ficha del cliente.
    return cv_action_respond([
        'ok'             => true,
        'msg'            => 'La captación ya estaba vinculada a ese contacto.',
        'cliente_id'     => $clienteId,
        'cliente_url'    => cv_cliente_url($clienteId),
        'cliente_nombre' => cv_client_name($clienteId),
        'cliente'        => $cliente,
        'datos'          => cv_client_datos_captacion($cliente),
    ]);
}

$pdo->prepare('UPDATE cv_captaciones SET cliente_id = ?, updated_at = ?, updated_by = ? WHERE id = ?')
    ->execute([$clienteId, cv_now(), cv_current_user_name(), $id]);

$nombre = cv_client_name($clienteId);
cv_audit($id, 'campo', 'Cliente del CRM',
         $anterior > 0 ? cv_client_name($anterior) : null, $nombre,
         'Propietario vinculado con la ficha de Clientes.');
cv_touch($id);

return cv_action_respond([
    'ok'             => true,
    'msg'            => 'Propietario vinculado con el contacto «' . $nombre . '» de Clientes.',
    'cliente_id'     => $clienteId,
    'cliente_url'    => cv_cliente_url($clienteId),
    'cliente_nombre' => $nombre,
    'cliente'        => $cliente,
    // Datos del propietario según Clientes (mismas claves que los campos de la
    // captación): el formulario los usa para rellenar el bloque Propietario.
    'datos'          => cv_client_datos_captacion($cliente),
]);
