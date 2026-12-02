<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · captacion_estado — cambia el estado de una captación.
 *
 * La usa el arrastre de tarjetas del kanban (cvPost desde views/panel.php) y el
 * selector rápido de la ficha. Valida la propiedad del registro (bloqueo de
 * captación), que la clave de estado exista en cv_opciones('estado') y las
 * reglas de cierre: `rechazada` exige motivo, `comprada` no exige nada pero deja
 * constancia expresa en la auditoría.
 *
 * Devuelve, además del resultado, el chip HTML del nuevo estado y el recuento
 * por columna, para que el kanban se actualice sin recargar la página.
 * POST: id, estado, [motivo_rechazo]
 */

require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_panel.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';
require_once __DIR__ . '/../includes/ui.php';

$pdo = $GLOBALS['pdo'];

if (!function_exists('cv_estado_counts')) {
    /**
     * Recuento y suma de precio pedido por estado sobre las captaciones vivas
     * (sin borrar y sin archivar). Es el total GLOBAL: el panel, que puede tener
     * filtros activos, ajusta sus cabeceras con el delta local de la tarjeta
     * movida y usa estas cifras solo como referencia.
     */
    function cv_estado_counts(PDO $pdo): array {
        $out = [];
        try {
            $st = $pdo->query('SELECT estado AS e, COUNT(*) AS n, COALESCE(SUM(precio_pedido),0) AS imp
                                 FROM cv_captaciones
                                WHERE deleted_at IS NULL AND archivado_en IS NULL
                                GROUP BY estado');
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $out[(string)$r['e']] = [
                    'n'           => (int)$r['n'],
                    'importe'     => cv_money((float)$r['imp']),
                    'importe_num' => (float)$r['imp'],
                ];
            }
        } catch (Throwable $e) {}
        return $out;
    }
}

$id    = (int)($_POST['id'] ?? 0);
$nuevo = trim((string)($_POST['estado'] ?? ''));

$c = cv_captacion($id);
if (!$c) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La captación no existe o se ha eliminado.']);
}
if (!cv_puede_editar($c)) {
    $quien = (string)($c['comercial_nombre'] ?: 'otro comercial');
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'No puedes cambiar el estado: la lleva ' . $quien . ' desde ' . cv_date_es($c['asignado_en'] ?: $c['created_at']) . '.']);
}

$estados = cv_opciones('estado', true);
if ($nuevo === '' || !isset($estados[$nuevo])) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Ese estado no existe en la configuración del módulo.']);
}
if ($nuevo === 'archivada') {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Para archivar una captación usa el botón Archivar: hace falta indicar el motivo.']);
}
if ($nuevo === 'liberada') {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Para liberar una captación usa el botón Liberar (solo administrador).']);
}
if (!empty($c['archivado_en'])) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Esta captación está en el archivo. Reactívala antes de cambiarle el estado.']);
}

$anterior = (string)($c['estado'] ?? '');
$motivo   = trim((string)($_POST['motivo_rechazo'] ?? ''));

// Reglas de cierre
if ($nuevo === 'rechazada') {
    $motivos = cv_opciones('motivo_rechazo', true);
    if ($motivo === '' || !isset($motivos[$motivo])) {
        return cv_action_respond(['ok' => false, 'type' => 'error',
            'msg' => 'Para cerrar la captación como rechazada tienes que indicar el motivo del rechazo.',
            'necesita' => 'motivo_rechazo']);
    }
}

// Cerrar como comprada exige el precio final acordado. Sin él quedaban
// captaciones cerradas sin importe que no sumaban ni en el Ranking ni en el
// Panel, falseando el total comprado. Se puede mandar en la misma petición
// (`precio_final`) para no obligar a ir al bloque de Valoración.
if ($nuevo === 'comprada') {
    $precioPost = array_key_exists('precio_final', $_POST) ? cv_dec($_POST['precio_final']) : null;
    $precioAct  = ($c['precio_final'] === null || $c['precio_final'] === '') ? null : (float)$c['precio_final'];
    $precio     = $precioPost !== null ? $precioPost : $precioAct;
    if ($precio === null || $precio <= 0) {
        return cv_action_respond(['ok' => false, 'type' => 'error',
            'msg' => 'Para cerrar la captación como comprada tienes que indicar el precio final acordado.',
            'necesita' => 'precio_final']);
    }
    if ($precioPost !== null && $precioPost > 0 && $precioPost !== $precioAct) {
        $pdo->prepare('UPDATE cv_captaciones SET precio_final = ? WHERE id = ?')->execute([$precioPost, $id]);
        cv_audit($id, 'campo', 'Precio final acordado', $precioAct === null ? null : cv_money($precioAct), cv_money($precioPost));
    }
}

if ($nuevo === $anterior) {
    return cv_action_respond(['ok' => true, 'type' => 'success', 'msg' => 'La captación ya estaba en ese estado.',
        'estado' => $nuevo, 'chip' => cv_opt_badge('estado', $nuevo), 'counts' => cv_estado_counts($pdo)]);
}

// Núcleo (UPDATE + auditoría + «Cierre de compra» + cv_touch) centralizado en
// cv_estado_cambiar() (dominio.php) para que todo cambio de estado — venga de
// esta acción, del importador o de los seguimientos — quede registrado igual.
// Nota: si en la misma petición se actualizó precio_final (bloque de arriba),
// $c sigue siendo la fila leída al principio; solo se usa para estado anterior
// y etiqueta de auditoría, que no cambian con ese UPDATE.
$res = cv_estado_cambiar($id, $nuevo, $nuevo === 'rechazada' ? $motivo : null, ['captacion' => $c]);
if (empty($res['ok'])) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => (string)($res['msg'] ?? 'No se pudo guardar el cambio de estado.')]);
}

return cv_action_respond([
    'ok'     => true,
    'type'   => 'success',
    'msg'    => 'Estado actualizado a «' . cv_opt_label('estado', $nuevo) . '».',
    'id'     => $id,
    'estado' => $nuevo,
    'chip'   => cv_opt_badge('estado', $nuevo),
    'counts' => cv_estado_counts($pdo),
]);
