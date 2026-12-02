<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.importar'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Descarga de la plantilla CSV de importación con las columnas esperadas.
 */
require_once __DIR__ . '/_common.php';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="plantilla-prospectos.csv"');

$cols = [
    'tipo',          // COMPANY | PERSON | FREELANCER
    'nombre',
    'empresa',
    'movil',
    'fijo',
    'email',
    'direccion',
    'provincia',
    'sitio_web',
    'sector_sugerido',
    'etiquetas',     // separadas por |
    'notas',
    'mensaje',       // mensaje predeterminado para WhatsApp/email; admite {name},{company},{sector},{agent}
];
$ejemplos = [
    ['COMPANY','Restaurante Tío Pepe','Tío Pepe SL','600111222','911002233','reservas@tiopepe.com','Calle Mayor 10, Sevilla','Sevilla','https://tiopepe.com','Hostelería > Restaurantes','Caliente|Referido','Mesa amplia, eventos','Hola {name}, soy {agent}. Vimos vuestro local y nos encantaría proponeros una colaboración. ¿Cuándo os va bien una llamada breve?'],
    ['PERSON','Marta Jiménez','','610333444','','marta@example.com','','Granada','','Servicios > Consultoría','Recontactar Q4','Pendiente envío propuesta','Hola Marta, retomamos lo del trimestre pasado. ¿Te paso la propuesta actualizada?'],
    ['FREELANCER','Carlos Vega','Carlos Vega Coach','622555666','','carlos@vegacoach.es','','Málaga','https://vegacoach.es','Servicios > Marketing y publicidad','','Quiere demo el próximo viernes','Hola Carlos, confirmamos demo el viernes a las 11:00. ¿Te encaja?'],
];
$out = fopen('php://output', 'w');
fputcsv($out, $cols, ',', '"', '\\');
foreach ($ejemplos as $r) fputcsv($out, $r, ',', '"', '\\');
fclose($out);
exit;
