<?php
/**
 * NEX Obras · gob_mercado_precios · Extrae precios estructurados del texto YA
 * capturado de una página y los guarda en gob_mp_precios.
 *
 * Dos motores, en este orden:
 *   1. IA (metodo='ia')          — estructura el texto real descargado. La IA
 *      tiene PROHIBIDO aportar precios de su conocimiento (ver lib.php).
 *   2. Heurístico (metodo='heuristico') — patrones «importe €/unidad» del texto.
 *      Es el fallback cuando no hay IA disponible, o si se pide expresamente.
 *
 * En ningún caso se inventa una cifra: si el texto no trae precios, se marca el
 * resultado como 'sin_precios' y se dice.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_mercado_precios_action_bootstrap(__FILE__, ['gobm_estudio_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id     = (int)($_POST['id'] ?? 0);
$motor  = (string)($_POST['motor'] ?? 'auto');       // auto|ia|heuristico
$r      = $id > 0 ? gob_fetch('gob_mp_resultados', $id) : null;
if (!$r) return ['ok' => false, 'msg' => 'Ese resultado ya no existe.', 'type' => 'error'];

$texto = (string)($r['texto_extraido'] ?? '');
if (trim($texto) === '') {
    return ['ok' => false, 'type' => 'warning',
            'msg' => 'Primero hay que capturar la página (botón «Capturar»): sin su texto no hay nada de donde extraer.'];
}

$estudio = gob_fetch('gob_mp_estudios', (int)$r['estudio_id']);
$ctx = [
    'concepto'  => (string)($estudio['concepto'] ?? ''),
    'municipio' => (string)($estudio['municipio'] ?? ''),
    'url'       => (string)$r['url'],
];

// ── Elección de motor ───────────────────────────────────────────────────────
$usarIa = ($motor === 'ia') || ($motor === 'auto' && (int)gobm_ajustes()['usar_ia'] === 1 && gobm_ai_available());
$ext = $usarIa ? gobm_extract_prices_ai($texto, $ctx) : gobm_extract_prices_heur($texto, $ctx);

// Si la IA falla, se intenta el heurístico antes de rendirse (y se avisa).
$degradado = false;
if (!$ext['ok'] && $usarIa && $motor !== 'ia') {
    $motivoIa = (string)($ext['error'] ?? '');
    $ext = gobm_extract_prices_heur($texto, $ctx);
    $degradado = $ext['ok'];
    $ext['error'] = $ext['error'] ?? $motivoIa;
}

if (!$ext['ok']) {
    try {
        $pdo->prepare('UPDATE gob_mp_resultados SET msg = ? WHERE id = ?')
            ->execute([mb_substr((string)($ext['error'] ?? 'No se pudo extraer'), 0, 250), $id]);
    } catch (Throwable $e) {}
    return ['ok' => false, 'type' => 'error', 'msg' => (string)$ext['error']];
}

$precios = (array)$ext['precios'];
if (!$precios) {
    try {
        $pdo->prepare('UPDATE gob_mp_resultados SET estado = ?, n_precios = 0, msg = ? WHERE id = ?')
            ->execute(['sin_precios', mb_substr((string)($ext['aviso'] ?? 'Sin precios en el texto.'), 0, 250), $id]);
    } catch (Throwable $e) {}
    return ['ok' => true, 'type' => 'warning',
            'msg' => (string)($ext['aviso'] ?? 'Esa página no contiene precios reconocibles.') . ' No se ha inventado ninguno.'];
}

// ── Guardado ────────────────────────────────────────────────────────────────
$dom   = (string)$r['dominio'];
$fiab  = gobm_fiabilidad_dominio($pdo, $dom);
$nombre = gobm_nombre_fuente($pdo, $dom);
$hoy   = date('Y-m-d');
$n = 0;

foreach ($precios as $p) {
    // La fiabilidad la marca el dominio, PERO un importe cazado por patrón no
    // hereda esa confianza: la cifra es real, a qué partida corresponde no está
    // garantizado. Se etiqueta bajo y se revisa.
    $fiabP = ((string)($p['metodo'] ?? '') === 'heuristico') ? 'baja' : $fiab;

    $nuevo = gobm_precio_insert($pdo, $p + [
        'estudio_id'     => (int)$r['estudio_id'],
        'resultado_id'   => $id,
        'municipio'      => (string)($estudio['municipio'] ?? ''),
        'provincia'      => (string)($estudio['provincia'] ?? ''),
        'tipo_obra'      => (string)($estudio['tipo_obra'] ?? 'reforma_integral'),
        'fecha_vigencia' => $hoy,
        'fuente_nombre'  => $nombre,
        'fuente_url'     => (string)$r['url'],
        'fiabilidad'     => $fiabP,
        'notas'          => (string)($p['nota'] ?? ''),
        'verificado'     => 0,
    ]);
    if ($nuevo > 0) $n++;
}

try {
    $pdo->prepare('UPDATE gob_mp_resultados SET estado = ?, n_precios = n_precios + ?, msg = NULL WHERE id = ?')
        ->execute(['extraido', $n, $id]);
} catch (Throwable $e) {}

gobm_estudio_recalc($pdo, (int)$r['estudio_id']);
gob_audit('mercado_precios', 'gob_mp_resultados', $id, 'extraer', 'precios', null, $n . ' precios de ' . $dom);

$metodoLabel = gobm_metodos()[$precios[0]['metodo'] ?? 'manual']['label'] ?? '';
$msg = $n . ' ' . ($n === 1 ? 'precio extraído' : 'precios extraídos') . ' de ' . $dom . ' (' . $metodoLabel . ').';
if ($degradado) {
    $msg .= ' La IA no estaba disponible, así que se usó la extracción automática: revísalos antes de promocionarlos.';
}
$msg .= ' Quedan SIN verificar hasta que los revises.';

return ['ok' => true, 'type' => $degradado ? 'warning' : 'success', 'msg' => $msg, 'n' => $n];
