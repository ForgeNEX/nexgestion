<?php
require_once __DIR__ . '/_guard.php';
$guard = docuinmo_action_bootstrap(__FILE__, ['docuinmo_ajustes.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
require_once __DIR__ . '/../views/_helpers.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}

$opType  = strtoupper(di_post_str('operacion_tipo'));
$visible = !empty($_POST['visible']) ? 1 : 0;

if (!di_allowed_operacion($opType)) {
    return ['ok' => false, 'error' => 'Tipo de operación no válido.'];
}

try {
    $current = di_get_visible_operation_types($pdo);
    if ($visible) {
        if (!in_array($opType, $current, true)) $current[] = $opType;
    } else {
        $current = array_values(array_diff($current, [$opType]));
        // Garantía: siempre al menos una operación visible para que el módulo siga funcionando.
        if (!$current) {
            return ['ok' => false, 'error' => 'Tiene que quedar al menos un tipo de operación visible.'];
        }
    }
    di_set_setting($pdo, 'operation_types_visible', json_encode($current, JSON_UNESCAPED_UNICODE));
    return ['ok' => true, 'message' => $visible ? '«' . $opType . '» activada.' : '«' . $opType . '» ocultada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo guardar la visibilidad.'];
}
