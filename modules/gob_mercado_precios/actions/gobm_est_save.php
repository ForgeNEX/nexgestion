<?php
/**
 * NEX Obras · gob_mercado_precios · Alta/edición de un estudio de precios
 * (sin lanzar la búsqueda: eso es gobm_buscar).
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_mercado_precios_action_bootstrap(__FILE__, ['gobm_mercado.editar', 'gobm_estudio_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id       = (int)($_POST['id'] ?? 0);
$concepto = trim((string)($_POST['concepto'] ?? ''));
$titulo   = trim((string)($_POST['titulo'] ?? ''));
$unidad   = (string)($_POST['unidad'] ?? 'm2');
$muni     = trim((string)($_POST['municipio'] ?? ''));
$prov     = trim((string)($_POST['provincia'] ?? ''));
$tipoObra = (string)($_POST['tipo_obra'] ?? 'reforma_integral');
$consulta = trim((string)($_POST['consulta'] ?? ''));
$notas    = trim((string)($_POST['notas'] ?? ''));

if ($concepto === '') {
    return ['ok' => false, 'msg' => 'El concepto es obligatorio (por ejemplo «movimiento de tierras»).', 'type' => 'error'];
}
if (!isset(gobm_unidades()[$unidad]))    $unidad   = 'm2';
if (!isset(gob_tipos_obra()[$tipoObra])) $tipoObra = 'reforma_integral';
if ($titulo === '') $titulo = $concepto . ($muni !== '' ? ' · ' . $muni : '');
if ($consulta === '') {
    $consulta = gobm_query_build(['concepto' => $concepto, 'unidad' => $unidad, 'municipio' => $muni, 'provincia' => $prov]);
}

try {
    if ($id > 0) {
        $ant = gob_fetch('gob_mp_estudios', $id);
        if (!$ant) return ['ok' => false, 'msg' => 'Ese estudio ya no existe.', 'type' => 'error'];

        $pdo->prepare('UPDATE gob_mp_estudios SET titulo = ?, concepto = ?, unidad = ?, municipio = ?, provincia = ?,
                       tipo_obra = ?, consulta = ?, notas = ?, updated_at = ' . gob_sql_now($pdo) . ' WHERE id = ?')
            ->execute([mb_substr($titulo, 0, 190), $concepto, $unidad,
                       $muni !== '' ? $muni : null, $prov !== '' ? $prov : null,
                       $tipoObra, mb_substr($consulta, 0, 250), $notas, $id]);
        gob_audit('mercado_precios', 'gob_mp_estudios', $id, 'editar', 'concepto', $ant['concepto'], $concepto);
        return ['ok' => true, 'type' => 'success', 'msg' => 'Estudio «' . $titulo . '» actualizado.', 'estudio_id' => $id];
    }

    $pdo->prepare('INSERT INTO gob_mp_estudios
        (titulo, concepto, unidad, municipio, provincia, tipo_obra, consulta, proveedor, estado, notas, created_by, created_at, updated_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,' . gob_sql_now($pdo) . ',' . gob_sql_now($pdo) . ')')
        ->execute([mb_substr($titulo, 0, 190), $concepto, $unidad,
                   $muni !== '' ? $muni : null, $prov !== '' ? $prov : null,
                   $tipoObra, mb_substr($consulta, 0, 250), gobm_ajustes()['proveedor'], 'borrador', $notas,
                   gob_current_user_id()]);
    $id = (int)$pdo->lastInsertId();
    gob_audit('mercado_precios', 'gob_mp_estudios', $id, 'crear', 'concepto', null, $concepto);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'No se pudo guardar el estudio: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'type' => 'success', 'estudio_id' => $id,
        'msg' => 'Estudio «' . $titulo . '» creado. Pulsa «Buscar en internet» para traer resultados.'];
