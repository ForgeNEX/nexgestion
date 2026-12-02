<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_informes.exportar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * INFORMES · programa el envío recurrente de un informe (simulado en preview).
 * Guarda la programación en cs_settings (report_schedules, JSON) y notifica.
 * Devuelve array flash → el router lo emite como JSON (llamado por fetch).
 */
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/mod_informes.php';

cs_require('exportar');

$reports = cs_reports();
$rep     = (string)($_POST['rep'] ?? '');
if (!isset($reports[$rep])) return ['ok' => false, 'msg' => 'Informe no válido.', 'type' => 'error'];

$freqMap = ['semanal' => 'Semanal', 'mensual' => 'Mensual', 'trimestral' => 'Trimestral'];
$frequency = (string)($_POST['frequency'] ?? 'mensual');
if (!isset($freqMap[$frequency])) $frequency = 'mensual';
$format = in_array(($_POST['format'] ?? 'pdf'), ['csv', 'xls', 'pdf'], true) ? $_POST['format'] : 'pdf';
$recipients = trim((string)($_POST['recipients'] ?? ''));
$periodo = (string)($_POST['periodo'] ?? 'year');

$schedules = json_decode((string)cs_setting_get('report_schedules', '[]'), true) ?: [];
$schedules[] = [
    'id'         => count($schedules) + 1,
    'rep'        => $rep,
    'title'      => $reports[$rep]['title'],
    'periodo'    => $periodo,
    'frequency'  => $frequency,
    'format'     => $format,
    'recipients' => $recipients,
    'created_at' => date('Y-m-d H:i:s'),
    'created_by' => (int)($_SESSION['user_id'] ?? 1),
];
cs_setting_set('report_schedules', json_encode($schedules, JSON_UNESCAPED_UNICODE), 'informes', 'Informes programados', 'json');

cs_notify(1, 'informe', 'Informe programado',
    'Se enviará el informe «' . $reports[$rep]['title'] . '» con frecuencia ' . $freqMap[$frequency] . '.',
    cs_url('informes', ['rep' => $rep]));

return ['ok' => true, 'msg' => 'Informe «' . $reports[$rep]['title'] . '» programado (' . $freqMap[$frequency] . ', ' . strtoupper($format) . ').'];
