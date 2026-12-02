<?php
// action radar_config_save — frecuencia, zona y palabras clave del radar (por marca).
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_radar', 'permission' => 'rrss_radar.gestionar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once dirname(__DIR__) . '/includes/helpers.php';

$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Sin conexión de base de datos.']; }

try {
    $marca = gr_active_brand($pdo);
    if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }
    $mid = (int) $marca['id'];

    $frec = (string) ($_POST['frecuencia'] ?? 'semanal');
    if (!in_array($frec, ['diaria', 'semanal', 'manual'], true)) { $frec = 'semanal'; }
    $zona = trim((string) ($_POST['zona'] ?? ''));

    $kws = gr_json_dec((string) ($_POST['keywords'] ?? '[]'));
    $kws = array_values(array_unique(array_filter(array_map(
        static fn($k) => trim((string) $k), $kws), static fn($k) => $k !== '')));
    if (count($kws) > 30) { $kws = array_slice($kws, 0, 30); }

    gr_setting_set($pdo, 'radar_frecuencia_' . $mid, $frec);
    gr_setting_set($pdo, 'radar_zona_' . $mid, $zona);
    gr_setting_set($pdo, 'radar_keywords_' . $mid, gr_json_enc($kws));

    return ['ok' => true, 'message' => 'Configuración del radar guardada (' . count($kws) . ' palabras clave).'];
} catch (Throwable $e) {
    error_log('[gestor_rrss radar_config_save] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la configuración.'];
}
