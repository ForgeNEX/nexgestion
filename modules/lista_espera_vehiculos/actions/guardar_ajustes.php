<?php
/**
 * Guarda los ajustes del módulo. Una clave que no esté en el mapa por defecto se
 * ignora: el formulario no puede inventar ajustes.
 */

require_once __DIR__ . '/_guard.php';
$guard = lev_action_bootstrap(['lev_ajustes.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib.php';

$entrada = [
    'titulo_listado' => trim((string) ($_POST['titulo_listado'] ?? '')),
    'prioridad_por_defecto' => strtolower(trim((string) ($_POST['prioridad_por_defecto'] ?? 'neutra'))),
    'origen_por_defecto' => strtolower(trim((string) ($_POST['origen_por_defecto'] ?? 'mostrador'))),
    'plazo_dias_defecto' => (string) max(0, min(365, (int) ($_POST['plazo_dias_defecto'] ?? 7))),
];

if ($entrada['titulo_listado'] === '' || mb_strlen($entrada['titulo_listado']) > 120) {
    return ['ok' => false, 'error' => 'El título del listado es obligatorio (máx. 120 caracteres).'];
}
if (!array_key_exists($entrada['prioridad_por_defecto'], lev_prioridades())) {
    $entrada['prioridad_por_defecto'] = 'neutra';
}
if (!array_key_exists($entrada['origen_por_defecto'], lev_origenes())) {
    $entrada['origen_por_defecto'] = 'mostrador';
}

try {
    lev_guardar_ajustes($pdo, $entrada);
} catch (Throwable $e) {
    error_log('[lista_espera_vehiculos] guardar_ajustes: ' . $e->getMessage());

    return ['ok' => false, 'error' => 'No se pudieron guardar los ajustes.'];
}

return ['ok' => true, 'message' => 'Ajustes guardados.'];
