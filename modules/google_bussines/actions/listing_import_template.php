<?php
/**
 * GOOGLE BUSINESS · Acción listing_import_template — descarga la plantilla CSV
 * del wizard de importación de fichas. CSV con BOM UTF-8, separador «;»,
 * cabeceras EXACTAS del contrato (listing_import_preview) y 2 filas de ejemplo.
 * Emite su propio body y hace `return;` (no-array).
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_listings.ver'], ['GET']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

if (!headers_sent()) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="plantilla_importacion_fichas_google.csv"');
}
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8 (Excel es-ES)
fputcsv($out, [
    'cuenta', 'cliente', 'nombre', 'direccion', 'telefono', 'categoria', 'web',
    'descripcion', 'zona_servicio', 'verificado', 'estado',
], ';', '"', '\\');
fputcsv($out, [
    'Agencia Inteligencia Sevilla', 'Cafetería El Alba', 'Cafetería El Alba',
    'Calle Sierpes 42, 41004 Sevilla', '954 111 222', 'Cafetería', 'https://cafeteriaelalba.es',
    'Cafetería de especialidad en el centro de Sevilla con repostería artesanal y desayunos hasta las 13h.',
    'Sevilla centro', 'si', 'activa',
], ';', '"', '\\');
fputcsv($out, [
    'Agencia Inteligencia Sevilla', '', 'Clínica Dental Sonrisalud',
    'Avda. de la Constitución 8, 41001 Sevilla', '+34 955 333 444', 'Clínica dental', '',
    '', 'Sevilla y Aljarafe', 'no', 'pendiente',
], ';', '"', '\\');
fclose($out);
return;
