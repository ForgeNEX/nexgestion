<?php
/**
 * FLOTA · import_template — descarga la plantilla CSV de importación.
 * CSV con BOM UTF-8 y separador «;», cabeceras EXACTAS del contrato del wizard
 * (views/importar.php ↔ import_preview) y 2 filas de ejemplo realistas.
 * Emite su propio body y hace `return;` (no-array).
 */
require_once __DIR__ . '/_guard.php';
$guard = flota_action_bootstrap(__FILE__, ['flota_importar.ver'], ['GET', 'POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

if (!headers_sent()) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="plantilla_importacion_vehiculos.csv"');
}
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8 (Excel es-ES)
fputcsv($out, [
    'matricula', 'vin', 'marca', 'modelo', 'version', 'anio', 'km', 'combustible', 'cambio', 'color',
    'puertas', 'potencia_cv', 'precio_compra', 'precio_venta', 'estado', 'ubicacion_zona',
    'ubicacion_posicion', 'fuente', 'fecha_adquisicion', 'notas',
], ';', '"', '\\');
fputcsv($out, [
    '1234KLM', 'VF1RFB00X66123456', 'Renault', 'Clio', '1.0 TCe 90 Techno', '2021', '45000',
    'gasolina', 'manual', 'Blanco glaciar', '5', '90', '9500', '12990', 'disponible',
    'Campa norte', 'Fila 2 - Plaza 14', 'Compra a particular', '2026-05-10', 'Un solo propietario',
], ';', '"', '\\');
fputcsv($out, [
    '5678JWZ', '', 'Peugeot', '2008', '1.2 PureTech 130 Allure', '2020', '61200',
    'gasolina', 'automatico', 'Gris artense', '5', '130', '11200', '15490', 'preparacion',
    'Nave taller', 'Elevador 1', 'Vehículo a cambio', '2026-06-02', 'Pendiente de ITV',
], ';', '"', '\\');
fclose($out);
return;
