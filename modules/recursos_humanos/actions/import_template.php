<?php
/**
 * RRHH · Plantilla CSV de importación de empleados: BOM UTF-8, separador ';',
 * cabeceras del contrato de importación y una fila de ejemplo.
 */
require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

$g = rrhh_action_bootstrap(__FILE__, ['rrhh_empleados.crear'], ['GET']);
if (!$g['ok']) return $g;

while (ob_get_level() > 0) { @ob_end_clean(); }
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="plantilla_empleados.csv"');
echo "\xEF\xBB\xBF"; // BOM para Excel

$out = fopen('php://output', 'w');
fputcsv($out, ['nombre', 'dni', 'email', 'telefono', 'fecha_nacimiento', 'direccion', 'departamento', 'puesto',
    'dni_responsable', 'tipo_contrato', 'fecha_alta', 'fecha_fin_contrato', 'fecha_fin_prueba', 'salario_base',
    'estado', 'dias_vacaciones_anuales', 'etiquetas'], ';');
fputcsv($out, ['María López García', '12345678Z', 'maria.lopez@empresa.es', '600123456', '1990-05-14',
    'C/ Mayor 1, Sevilla', 'Comercial', 'Técnica de ventas', '87654321X', 'indefinido', '2024-09-01', '', '2024-12-01',
    '24500.00', 'activo', '23', 'remoto,media jornada'], ';');
fclose($out);
exit;
