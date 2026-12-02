<?php
/**
 * NEX Obras · gob_mercado_precios · Importa precios pegados o subidos en CSV.
 *
 * Formato (una partida por línea, separador ; o tabulador):
 *   concepto;unidad;precio_medio[;precio_min;precio_max;municipio;fuente]
 * También acepta un único precio en la 3ª columna con formato español (12,40).
 * La primera línea se ignora si parece cabecera.
 *
 * Es la vía para volcar una tarifa de proveedor o una descarga estructurada sin
 * pasar por internet. Todo lo importado queda con metodo='import'.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_mercado_precios_action_bootstrap(__FILE__, ['gobm_precios.crear'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$texto = (string)($_POST['datos'] ?? '');

// Fichero subido (tiene prioridad sobre el textarea).
if (!empty($_FILES['fichero']['tmp_name']) && is_uploaded_file($_FILES['fichero']['tmp_name'])) {
    if ((int)($_FILES['fichero']['size'] ?? 0) > 5 * 1024 * 1024) {
        return ['ok' => false, 'msg' => 'El fichero supera los 5 MB.', 'type' => 'error'];
    }
    $bytes = (string)file_get_contents($_FILES['fichero']['tmp_name']);
    if (!preg_match('//u', $bytes)) {                       // no es UTF-8 válido
        $bytes = (string)@iconv('ISO-8859-1', 'UTF-8//TRANSLIT', $bytes);
    }
    $texto = $bytes;
}

$texto = trim($texto);
if ($texto === '') {
    return ['ok' => false, 'msg' => 'Pega los datos o sube un CSV para importar.', 'type' => 'error'];
}

$muniDef  = trim((string)($_POST['municipio'] ?? ''));
$provDef  = trim((string)($_POST['provincia'] ?? ''));
$fuenteDef = trim((string)($_POST['fuente_nombre'] ?? 'Importación manual'));
$fiabDef  = (string)($_POST['fiabilidad'] ?? 'media');
if (!isset(gobm_fiabilidades()[$fiabDef])) $fiabDef = 'media';

$lineas = preg_split('/\r\n|\r|\n/', $texto);
$n = 0; $saltadas = 0; $primera = true;

foreach ($lineas as $linea) {
    $linea = trim($linea);
    if ($linea === '') continue;

    $cols = array_map('trim', preg_split('/[;\t]|(?<=\S),(?=\s*\S)/', $linea));
    if (count($cols) < 2) { $saltadas++; continue; }

    // Cabecera: primera línea sin ningún número reconocible en la 3ª columna.
    if ($primera) {
        $primera = false;
        $test = gobm_parse_money_es((string)($cols[2] ?? $cols[1] ?? ''));
        if ($test === null) { continue; }
    }

    $concepto = (string)$cols[0];
    if ($concepto === '') { $saltadas++; continue; }

    $unidad = mb_strtolower((string)($cols[1] ?? 'ud'));
    $unidad = ['m²' => 'm2', 'm³' => 'm3', 'u' => 'ud', 'uds' => 'ud'][$unidad] ?? $unidad;
    if (!isset(gobm_unidades()[$unidad])) $unidad = 'ud';

    $med = gobm_parse_money_es((string)($cols[2] ?? ''));
    if ($med === null || $med <= 0) { $saltadas++; continue; }

    $min = isset($cols[3]) ? gobm_parse_money_es((string)$cols[3]) : null;
    $max = isset($cols[4]) ? gobm_parse_money_es((string)$cols[4]) : null;
    if ($min === null || $min <= 0) $min = $med;
    if ($max === null || $max <= 0) $max = $med;
    if ($min > $max) [$min, $max] = [$max, $min];

    $muni   = trim((string)($cols[5] ?? '')) !== '' ? (string)$cols[5] : $muniDef;
    $fuente = trim((string)($cols[6] ?? '')) !== '' ? (string)$cols[6] : $fuenteDef;

    $nuevo = gobm_precio_insert($pdo, [
        'estudio_id'     => (int)($_POST['estudio_id'] ?? 0),
        'concepto'       => $concepto,
        'descripcion'    => '',
        'unidad'         => $unidad,
        'precio_min'     => $min, 'precio_medio' => $med, 'precio_max' => $max,
        'municipio'      => $muni, 'provincia' => $provDef,
        'fecha_vigencia' => date('Y-m-d'),
        'fuente_nombre'  => $fuente,
        'fiabilidad'     => $fiabDef,
        'metodo'         => 'import',
        'notas'          => 'Importado el ' . date('d/m/Y') . '.',
    ]);
    $nuevo > 0 ? $n++ : $saltadas++;
}

if ($n === 0) {
    return ['ok' => false, 'type' => 'error',
            'msg' => 'No se importó ninguna línea. Formato esperado: concepto;unidad;precio (por ejemplo «Excavación en tierras;m3;8,50»).'];
}

gob_audit('mercado_precios', 'gob_mp_precios', 0, 'importar', 'lineas', null, $n . ' importadas / ' . $saltadas . ' saltadas');
gobm_estudio_recalc($pdo, (int)($_POST['estudio_id'] ?? 0));

$msg = $n . ' ' . ($n === 1 ? 'precio importado' : 'precios importados') . '.';
if ($saltadas > 0) $msg .= ' ' . $saltadas . ' ' . ($saltadas === 1 ? 'línea saltada' : 'líneas saltadas') . ' por no tener un importe reconocible.';
return ['ok' => true, 'type' => 'success', 'msg' => $msg];
