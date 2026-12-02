<?php
/**
 * «Convertir a cliente»: vincula la entrada con un cliente del CRM (tabla `clients`).
 * Disponible en cualquier momento; NO envía la entrada a taller ni la saca de la
 * lista (conserva su estado y su vehículo). Sin contraseña de portal. Después, la
 * ficha ofrece «Ver cliente en el CRM» y la Recepción lo preselecciona.
 *
 * Sin duplicados: si la entrada ya estaba vinculada, o existe un cliente (no
 * borrado) con el mismo DNI/NIF, teléfono o email —en ese orden—, se usa ese
 * cliente y se avisa «Ya existía: se usa el cliente X». Si no, se crea leyendo el
 * esquema REAL de `clients` (lib: `gtlev_asegurar_cliente`). NO modifica otros módulos.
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

$r = gtlev_asegurar_cliente($pdo, $entrada);
if (empty($r['ok'])) {
    return gtlev_action_respond(['ok' => false, 'error' => (string) ($r['error'] ?? 'No se pudo convertir a cliente.')]);
}

return gtlev_action_respond([
    'ok' => true,
    'client_id' => (int) $r['client_id'],
    'message' => (string) $r['message'],
    'ya_existia' => !empty($r['existia']),
    'duplicado' => in_array((string) ($r['por'] ?? ''), ['dni', 'telefono', 'email'], true),
]);
