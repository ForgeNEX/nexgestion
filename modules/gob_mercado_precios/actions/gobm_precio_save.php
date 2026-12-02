<?php
/**
 * NEX Obras · gob_mercado_precios · Alta/edición manual de un precio de mercado.
 *
 * Es la vía honesta cuando no hay internet, la IA no está o el operador quiere
 * teclear lo que ha visto en una tarifa. Un precio editado a mano pasa a
 * metodo='manual' y se puede marcar como verificado.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_mercado_precios_action_bootstrap(__FILE__, ['gobm_precios.editar', 'gobm_estudio_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id        = (int)($_POST['id'] ?? 0);
$concepto  = trim((string)($_POST['concepto'] ?? ''));
$unidad    = (string)($_POST['unidad'] ?? 'ud');
$min       = gob_dec($_POST['precio_min'] ?? null);
$med       = gob_dec($_POST['precio_medio'] ?? null);
$max       = gob_dec($_POST['precio_max'] ?? null);
$fiab      = (string)($_POST['fiabilidad'] ?? 'media');
$muni      = trim((string)($_POST['municipio'] ?? ''));
$prov      = trim((string)($_POST['provincia'] ?? ''));
$tipoObra  = (string)($_POST['tipo_obra'] ?? 'reforma_integral');
$fecha     = gob_parse_date_flex((string)($_POST['fecha_vigencia'] ?? ''));
$fuenteNom = trim((string)($_POST['fuente_nombre'] ?? ''));
$fuenteUrl = trim((string)($_POST['fuente_url'] ?? ''));
$notas     = trim((string)($_POST['notas'] ?? ''));
$desc      = trim((string)($_POST['descripcion'] ?? ''));
$iva       = !empty($_POST['incluye_iva']) ? 1 : 0;
$mo        = !empty($_POST['incluye_mo']) ? 1 : 0;
$verif     = !empty($_POST['verificado']) ? 1 : 0;

if ($concepto === '') {
    return ['ok' => false, 'msg' => 'El concepto es obligatorio.', 'type' => 'error'];
}
if (!isset(gobm_unidades()[$unidad]))     $unidad   = 'ud';
if (!isset(gobm_fiabilidades()[$fiab]))   $fiab     = 'media';
if (!isset(gob_tipos_obra()[$tipoObra]))  $tipoObra = 'reforma_integral';

// El precio medio manda; min/max se completan solos si vienen vacíos.
if ($med === null || $med <= 0) {
    if ($min !== null && $max !== null && $min > 0 && $max > 0) {
        $med = round(($min + $max) / 2, 2);
    } else {
        return ['ok' => false, 'msg' => 'Indica al menos el precio medio (o una horquilla mín/máx).', 'type' => 'error'];
    }
}
if ($min === null || $min <= 0) $min = $med;
if ($max === null || $max <= 0) $max = $med;
if ($min > $max) [$min, $max] = [$max, $min];

if ($fuenteUrl !== '' && !preg_match('#^https?://#i', $fuenteUrl)) {
    return ['ok' => false, 'msg' => 'La URL de la fuente debe empezar por http:// o https://', 'type' => 'error'];
}
if ($fuenteNom === '' && $fuenteUrl !== '') $fuenteNom = gobm_dominio($fuenteUrl);

try {
    if ($id > 0) {
        $ant = gob_fetch('gob_mp_precios', $id);
        if (!$ant) return ['ok' => false, 'msg' => 'Ese precio ya no existe.', 'type' => 'error'];

        // Editar a mano un precio automático lo convierte en manual: deja de
        // ser "lo que dijo la IA" para ser "lo que afirma esta empresa".
        $metodo = in_array((string)$ant['metodo'], ['ia', 'heuristico'], true) ? 'manual' : (string)$ant['metodo'];

        $pdo->prepare('UPDATE gob_mp_precios SET concepto = ?, descripcion = ?, unidad = ?, precio_min = ?,
                       precio_medio = ?, precio_max = ?, incluye_iva = ?, incluye_mo = ?, municipio = ?, provincia = ?,
                       tipo_obra = ?, fecha_vigencia = ?, fuente_nombre = ?, fuente_url = ?, fiabilidad = ?,
                       metodo = ?, verificado = ?, notas = ?, updated_at = ' . gob_sql_now($pdo) . ' WHERE id = ?')
            ->execute([mb_substr($concepto, 0, 190), $desc, $unidad, $min, $med, $max, $iva, $mo,
                       $muni !== '' ? $muni : null, $prov !== '' ? $prov : null, $tipoObra, $fecha,
                       mb_substr($fuenteNom, 0, 190), $fuenteUrl !== '' ? $fuenteUrl : null,
                       $fiab, $metodo, $verif, $notas, $id]);
        gob_audit('mercado_precios', 'gob_mp_precios', $id, 'editar', 'precio_medio', $ant['precio_medio'], $med);
        gobm_estudio_recalc($pdo, (int)($ant['estudio_id'] ?? 0));

        $aviso = ((int)$ant['banco_id'] > 0)
            ? ' Ojo: este precio ya estaba en el Banco de precios; vuelve a promocionarlo para actualizarlo allí.'
            : '';
        return ['ok' => true, 'type' => 'success', 'msg' => 'Precio «' . $concepto . '» actualizado.' . $aviso];
    }

    $nuevo = gobm_precio_insert($pdo, [
        'estudio_id' => (int)($_POST['estudio_id'] ?? 0),
        'concepto' => $concepto, 'descripcion' => $desc, 'unidad' => $unidad,
        'precio_min' => $min, 'precio_medio' => $med, 'precio_max' => $max,
        'incluye_iva' => $iva, 'incluye_mo' => $mo,
        'municipio' => $muni, 'provincia' => $prov, 'tipo_obra' => $tipoObra,
        'fecha_vigencia' => $fecha ?: date('Y-m-d'),
        'fuente_nombre' => $fuenteNom, 'fuente_url' => $fuenteUrl,
        'fiabilidad' => $fiab, 'metodo' => 'manual', 'verificado' => $verif, 'notas' => $notas,
    ]);
    if ($nuevo <= 0) return ['ok' => false, 'msg' => 'No se pudo guardar el precio.', 'type' => 'error'];

    gob_audit('mercado_precios', 'gob_mp_precios', $nuevo, 'crear', 'concepto', null, $concepto);
    gobm_estudio_recalc($pdo, (int)($_POST['estudio_id'] ?? 0));
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'No se pudo guardar el precio: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'type' => 'success',
        'msg' => 'Precio «' . $concepto . '» guardado a ' . gob_money($med) . '/' . gobm_unidad_label($unidad) . '.'];
