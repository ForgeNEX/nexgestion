<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · import_template — plantilla CSV de importación.
 *
 * CSV con BOM UTF-8 y separador «;». Dos formatos (`?formato=`):
 *  - `scrapper` (POR DEFECTO): las 20 cabeceras EXACTAS del robot de portales
 *    (Portal … Numero). Es la plantilla que se ofrece en la vista: lo que sale
 *    del scrapper se importa sin tocar nada y aterriza en la bandeja
 *    «Scrapeados» para repartirlo entre los comerciales.
 *  - `completa`: los NOMBRES VISIBLES de los campos exportables del motor de
 *    campos (cv_campos_exportables), de modo que sigue a la configuración del
 *    módulo: si el administrador renombra, oculta o añade un campo, la
 *    plantilla cambia con él. Se excluyen los tipos que no caben en una celda
 *    (imagen, archivo, galería, calculado) y el comercial captador.
 *
 * Emite su propio body y hace `return;` (no-array), según BUILD_SPEC §1.2.
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_importar.ver'], ['GET', 'POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/campos.php';

/** Campos que forman las columnas de la plantilla (clave => definición). */
if (!function_exists('cv_import_campos')) {
    function cv_import_campos(): array {
        $out = [];
        foreach (cv_campos_exportables() as $clave => $campo) {
            if (in_array((string)$campo['tipo'], ['imagen', 'archivo', 'galeria', 'calculado'], true)) continue;
            if ($clave === 'comercial_id') continue;   // lo sella import_commit
            $out[(string)$clave] = $campo;
        }
        return $out;
    }
}

/** Valor de ejemplo para una columna, coherente con su tipo y con su clave. */
if (!function_exists('cv_import_ejemplo')) {
    function cv_import_ejemplo(string $clave, array $campo): string {
        $ejemplos = [
            'anuncio_url'       => 'https://www.wallapop.com/item/seat-leon-2019-123456',
            'fecha_deteccion'   => cv_date_es(cv_today()),
            'precio_anunciado'  => '12.500,00',
            'provincia'         => 'Sevilla',
            'poblacion'         => 'Dos Hermanas',
            'direccion'         => 'Calle Real 15',
            'codigo_postal'     => '41700',
            'ubicacion_url'     => 'https://maps.google.com/?q=37.283,-5.922',
            'distancia_km'      => '18,5',
            'acceso_notas'      => 'Garaje comunitario, avisar al llegar',
            'prop_nombre'       => 'María López Ruiz',
            'prop_tel1'         => '600 123 456',
            'prop_tel2'         => '954 001 002',
            'prop_email'        => 'maria.lopez@correo.com',
            'prop_nif'          => '28123456X',
            'prop_direccion_fiscal' => 'Calle Real 15, Dos Hermanas',
            'horario_contacto'  => 'De 17:00 a 20:00',
            'matricula'         => '1234 KLM',
            'vin'               => 'VSSZZZ5FZKR123456',
            'marca'             => 'Seat',
            'modelo'            => 'León',
            'version'           => '1.5 TSI 150 FR',
            'anio'              => '2019',
            'fecha_matriculacion' => '15/03/2019',
            'km'                => '78500',
            'potencia_cv'       => '150',
            'cilindrada'        => '1498',
            'puertas'           => '5',
            'color'             => 'Gris magnético',
            'itv_caducidad'     => '30/09/2026',
            'cargas_importe'    => '3.200,00',
            'cargas_entidad'    => 'Financiera del Automóvil',
            'num_propietarios'  => '1',
            'siniestros_desc'   => 'Golpe leve en aleta trasera derecha',
            'extras'            => 'Navegador; Cámara trasera; Llantas 18"',
            'danos_desc'        => 'Rozadura en paragolpes delantero',
            'correa_km'         => '60000',
            'testigos_desc'     => 'Testigo de presión de neumáticos',
            'averias'           => 'Ninguna conocida',
            'obs_mecanicas'     => 'Mantenimiento al día en servicio oficial',
            'precio_pedido'     => '12.500,00',
            'valoracion_interna'=> '10.800,00',
            'precio_mercado'    => '13.400,00',
            'coste_reacond'     => '650,00',
            'precio_venta_estimado' => '14.200,00',
            'precio_final'      => '11.000,00',
            'dias_comprometidos'=> '60',
            'compromiso_inicio' => cv_date_es(cv_today()),
            'compromiso_fin'    => '',
            'importe_garantizado' => '10.500,00',
            'terminos'          => 'Compra garantizada si no se vende en 60 días',
            'proxima_accion'    => 'Llamar para concertar la tasación',
            'proxima_accion_fecha' => cv_date_es(cv_today()),
            'notas_internas'    => 'Propietario con prisa por vender',
            // v1.5.0 · columnas del scrapper (el CSV del scrapper también se acepta tal cual)
            'anuncio_portal_id' => '123456789',
            'anuncio_titulo'    => 'Seat León 1.5 TSI FR 150cv',
            'anuncio_publicado_en' => cv_date_es(cv_today()),
            'scrap_extraido_en' => cv_date_es(cv_today()),
            'anuncio_precio_anterior' => '13.200,00',
            'anuncio_num_fotos' => '12',
            'anuncio_descripcion' => 'Coche en muy buen estado, siempre en garaje',
            'anuncio_sospechoso' => 'No',
            'anuncio_sospecha_motivo' => '',
            'prop_whatsapp'     => 'Sí',
            'prop_observaciones'=> 'Prefiere WhatsApp por las mañanas',
            'oferta_importe'    => '10.900,00',
            'comision_importe'  => '400,00',
        ];
        if (isset($ejemplos[$clave])) return $ejemplos[$clave];

        switch ((string)$campo['tipo']) {
            case 'select':
                $lista = (string)($campo['lista'] ?? '');
                if ($lista === '') return '';
                $def = cv_opt_defecto($lista);
                return $def !== null ? cv_opt_label($lista, $def, '') : '';
            case 'multiselect':
                return '';
            case 'si_no':
                return 'No';
            case 'fecha':
                return cv_date_es(cv_today());
            case 'fechahora':
                return cv_now('d/m/Y H:i');
            case 'numero':
                return '0';
            case 'decimal':
            case 'moneda':
            case 'porcentaje':
                return '0,00';
            case 'relacion':
                return '';                              // id numérico del registro relacionado
        }
        return '';
    }
}

// ── Plantilla del scrapper (formato por defecto) ────────────────────────────
// Cabeceras EXACTAS del robot de portales: quien pegue aquí lo que saca el
// scrapper importa sin tocar nada. Las filas entran en la bandeja «Scrapeados»
// (sin comercial) para que se repartan desde allí. `Precio Formato` y
// `Ratio €/Km` viajan por fidelidad con el fichero del robot: el importador las
// ignora sin avisar (cv_scrap_* en import_preview).
if (!function_exists('cv_import_plantilla_scrapper')) {
    function cv_import_plantilla_scrapper(): array {
        return [
            ['Portal',          'milanuncios'],
            ['ID Anuncio',      '590130935'],
            ['Título',          'MERCEDES-BENZ Clase E'],
            ['Enlace',          'https://www.milanuncios.com/mercedes-benz-de-segunda-mano/mercedes-benz-clase-e-590130935.htm'],
            ['Marca',           'Mercedes-Benz'],
            ['Modelo',          'Clase E'],
            ['Año',             '2021'],
            ['Kilómetros',      '125.000'],
            ['Combustible',     'Diésel'],
            ['Cambio',          'Automático'],
            ['Potencia (CV)',   '194'],
            ['Precio (€)',      '35.000'],
            ['Precio Formato',  '35.000 €'],
            ['Precio Anterior', '36.500'],
            ['Ratio €/Km',      '0,28'],
            ['Ciudad',          'Madrid'],
            ['Provincia',       'Madrid'],
            ['Tipo Vendedor',   'particular'],
            ['Nombre Vendedor', 'Adrián'],
            ['Numero',          '682 78 27 63'],
        ];
    }
}

$formato = strtolower(trim((string)($_GET['formato'] ?? $_POST['formato'] ?? 'scrapper')));

if ($formato === 'completa') {
    // Plantilla completa del módulo: sigue al motor de campos (si el admin
    // renombra, oculta o añade un campo, la plantilla cambia con él).
    $campos    = cv_import_campos();
    $cabeceras = [];
    $ejemplo   = [];
    foreach ($campos as $clave => $campo) {
        $cabeceras[] = (string)$campo['etiqueta'];
        $ejemplo[]   = cv_import_ejemplo((string)$clave, $campo);
    }
    $fichero = 'plantilla_importacion_captaciones.csv';
} else {
    $cabeceras = array_column(cv_import_plantilla_scrapper(), 0);
    $ejemplo   = array_column(cv_import_plantilla_scrapper(), 1);
    $fichero   = 'plantilla_scrapeados.csv';
}

if (!headers_sent()) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fichero . '"');
}
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");                            // BOM UTF-8 (Excel es-ES)
fputcsv($out, $cabeceras, ';');
fputcsv($out, $ejemplo, ';');
fclose($out);
return;
