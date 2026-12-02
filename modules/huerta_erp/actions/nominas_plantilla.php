<?php
/**
 * Nóminas · Plantilla XLSX para la gestoría (GET): cabeceras que reconoce nominas_importar y una fila por
 * trabajador activo con su DNI y el periodo indicado (defecto: mes anterior) lista para rellenar importes.
 */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['hue_nominas.ver', 'hue_nominas.gestionar'], ['GET']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/hue_admin.php';
require_once dirname(__DIR__) . '/includes/export.php';
if (!$pdo instanceof PDO || !hue_admin_schema_ready($pdo)) {
    return hue_admin_err('El esquema de Administración no está instalado.');
}
$per = hue_admin_periodo($_GET['periodo'] ?? '') ?? date('Y-m', strtotime(substr(tec_today(), 0, 7) . '-01 -1 month'));
$rows = [];
foreach (hue_admin_trabajadores($pdo, true) as $t) {
    $rows[] = [$t['dni'], $t['nombre'], $per, 'Mensual', '', '', '', '', '', '', '', '', '', ''];
}
if (!$rows) {
    $rows[] = ['12345678Z', 'Nombre Apellido Apellido', $per, 'Mensual', '1800,00', '115,00', '216,00', '1469,00', '576,00', '0,00', '', '0', '0,00', '0,00'];
}
hue_export_emit('xlsx', 'nominas_plantilla_' . $per, ['DNI', 'Trabajador', 'Periodo', 'Tipo', 'Bruto', 'SS trabajador', 'IRPF', 'Neto', 'SS empresa',
    'Otros costes', 'Coste empresa', 'Horas extra', 'Importe horas extra', 'Dietas'], $rows, ['title' => 'Nóminas']);
exit;
