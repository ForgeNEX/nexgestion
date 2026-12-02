<?php
/**
 * NEX Obras · gob_mercado_precios · Lanza la BÚSQUEDA WEB de un estudio.
 *
 * Crea el estudio si viene sin id (alta + búsqueda en un solo paso desde la
 * vista principal) y guarda los resultados reales en gob_mp_resultados. Los
 * resultados ya conocidos (misma URL en el mismo estudio) no se duplican: así
 * se puede repetir la búsqueda semanas después y quedarse solo con lo nuevo.
 *
 * HONESTO: si el servidor no puede salir a internet o el buscador no responde,
 * devuelve el motivo y NO inventa resultados.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_mercado_precios_action_bootstrap(__FILE__, ['gobm_mercado.buscar', 'gobm_estudio_detalle.buscar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id       = (int)($_POST['id'] ?? 0);
$concepto = trim((string)($_POST['concepto'] ?? ''));
$unidad   = (string)($_POST['unidad'] ?? 'm2');
$muni     = trim((string)($_POST['municipio'] ?? ''));
$prov     = trim((string)($_POST['provincia'] ?? ''));
$tipoObra = (string)($_POST['tipo_obra'] ?? 'reforma_integral');
$consulta = trim((string)($_POST['consulta'] ?? ''));

$estudio = $id > 0 ? gob_fetch('gob_mp_estudios', $id) : null;
if ($id > 0 && !$estudio) {
    return ['ok' => false, 'msg' => 'Ese estudio ya no existe.', 'type' => 'error'];
}

// Al relanzar desde el detalle, los campos vienen del estudio guardado.
if ($estudio) {
    if ($concepto === '') $concepto = (string)$estudio['concepto'];
    if ($muni === '')     $muni     = (string)($estudio['municipio'] ?? '');
    if ($prov === '')     $prov     = (string)($estudio['provincia'] ?? '');
    if (!isset(gobm_unidades()[$unidad])) $unidad = (string)$estudio['unidad'];
    if ($consulta === '') $consulta = (string)$estudio['consulta'];
}

if ($concepto === '') {
    return ['ok' => false, 'msg' => 'Escribe qué concepto quieres buscar (por ejemplo «movimiento de tierras»).', 'type' => 'error'];
}
if (!isset(gobm_unidades()[$unidad])) $unidad = 'm2';
if (!isset(gob_tipos_obra()[$tipoObra])) $tipoObra = 'reforma_integral';

$campos = ['concepto' => $concepto, 'unidad' => $unidad, 'municipio' => $muni, 'provincia' => $prov];
if ($consulta === '') $consulta = gobm_query_build($campos);

// ── Alta del estudio si aún no existe ───────────────────────────────────────
if (!$estudio) {
    $titulo = $concepto . ($muni !== '' ? ' · ' . $muni : ($prov !== '' ? ' · ' . $prov : ''));
    try {
        $st = $pdo->prepare('INSERT INTO gob_mp_estudios
            (titulo, concepto, unidad, municipio, provincia, tipo_obra, consulta, proveedor, estado, created_by, created_at, updated_at)
            VALUES (?,?,?,?,?,?,?,?,?,?,' . gob_sql_now($pdo) . ',' . gob_sql_now($pdo) . ')');
        $st->execute([
            mb_substr($titulo, 0, 190), $concepto, $unidad,
            $muni !== '' ? $muni : null, $prov !== '' ? $prov : null,
            $tipoObra, mb_substr($consulta, 0, 250), gobm_ajustes()['proveedor'], 'buscando',
            gob_current_user_id(),
        ]);
        $id = (int)$pdo->lastInsertId();
        $estudio = gob_fetch('gob_mp_estudios', $id);
        gob_audit('mercado_precios', 'gob_mp_estudios', $id, 'crear', 'concepto', null, $concepto);
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'No se pudo crear el estudio: ' . $e->getMessage(), 'type' => 'error'];
    }
}

// ── Búsqueda real ───────────────────────────────────────────────────────────
$res = gobm_search_web($consulta);

if (!$res['ok']) {
    try {
        $pdo->prepare('UPDATE gob_mp_estudios SET consulta = ?, estado = ?, buscado_at = ' . gob_sql_now($pdo) . ',
                       updated_at = ' . gob_sql_now($pdo) . ' WHERE id = ?')
            ->execute([mb_substr($consulta, 0, 250), 'borrador', $id]);
    } catch (Throwable $e) {}
    return ['ok' => false, 'type' => 'error',
            'msg' => $res['error'] . ' El estudio «' . $estudio['titulo'] . '» se ha guardado igualmente: puedes reintentar la búsqueda o añadir precios a mano.',
            'estudio_id' => $id];
}

$nuevos = 0; $repetidos = 0;
try {
    $yaSt = $pdo->prepare('SELECT COUNT(*) FROM gob_mp_resultados WHERE estudio_id = ? AND url = ?');
    $ins  = $pdo->prepare('INSERT INTO gob_mp_resultados
        (estudio_id, posicion, titulo, url, dominio, snippet, estado, created_at)
        VALUES (?,?,?,?,?,?,?,' . gob_sql_now($pdo) . ')');

    foreach ($res['results'] as $i => $r) {
        $url = (string)$r['url'];
        $yaSt->execute([$id, $url]);
        if ((int)$yaSt->fetchColumn() > 0) { $repetidos++; continue; }

        $dom = gobm_dominio($url);
        gobm_fuente_autoregistrar($pdo, $dom);
        $ins->execute([$id, $i + 1, mb_substr((string)$r['titulo'], 0, 250), $url, $dom,
                       (string)($r['snippet'] ?? ''), 'nuevo']);
        $nuevos++;
    }

    $pdo->prepare('UPDATE gob_mp_estudios SET consulta = ?, proveedor = ?, estado = ?,
                   buscado_at = ' . gob_sql_now($pdo) . ', updated_at = ' . gob_sql_now($pdo) . ' WHERE id = ?')
        ->execute([mb_substr($consulta, 0, 250), (string)$res['proveedor'], 'revision', $id]);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'La búsqueda funcionó pero no se pudieron guardar los resultados: ' . $e->getMessage(), 'type' => 'error'];
}

gobm_estudio_recalc($pdo, $id);
gob_audit('mercado_precios', 'gob_mp_estudios', $id, 'buscar', 'consulta', null, $consulta . ' → ' . $nuevos . ' nuevos');

$msg = $nuevos . ' ' . ($nuevos === 1 ? 'resultado nuevo' : 'resultados nuevos');
if ($repetidos > 0) $msg .= ' (' . $repetidos . ' ya estaban)';
$msg .= '. Abre el estudio para capturar las páginas y extraer los precios.';

return ['ok' => true, 'type' => 'success', 'msg' => $msg, 'estudio_id' => $id,
        'nuevos' => $nuevos, 'repetidos' => $repetidos];
