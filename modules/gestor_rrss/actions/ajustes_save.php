<?php
// action ajustes_save — preferencias generales del módulo.
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_ajustes', 'permission' => 'rrss_ajustes.gestionar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once dirname(__DIR__) . '/includes/helpers.php';

$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Sin conexión de base de datos.']; }

try {
    gr_setting_set($pdo, 'aprobacion_obligatoria', !empty($_POST['aprobacion_obligatoria']) ? '1' : '0');

    $idioma = (string) ($_POST['idioma_defecto'] ?? 'es');
    if (!in_array($idioma, ['es', 'en', 'pt', 'fr', 'ca'], true)) { $idioma = 'es'; }
    gr_setting_set($pdo, 'idioma_defecto', $idioma);

    $frec = (string) ($_POST['radar_frecuencia_defecto'] ?? 'semanal');
    if (!in_array($frec, ['diaria', 'semanal', 'manual'], true)) { $frec = 'semanal'; }
    gr_setting_set($pdo, 'radar_frecuencia_defecto', $frec);

    $hora = (string) ($_POST['hora_publicacion_defecto'] ?? '10:00');
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hora)) { $hora = '10:00'; }
    gr_setting_set($pdo, 'hora_publicacion_defecto', $hora);

    $token = trim((string) ($_POST['status_token'] ?? ''));
    gr_setting_set($pdo, 'status_token', $token !== '' ? $token : null);

    return ['ok' => true, 'message' => 'Preferencias guardadas.'];
} catch (Throwable $e) {
    error_log('[gestor_rrss ajustes_save] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudieron guardar las preferencias.'];
}
