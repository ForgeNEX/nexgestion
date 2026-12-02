<?php
/**
 * gobp_cat_import · Importación MASIVA de partidas al catálogo propio (gob_catalogo)
 * desde texto CSV (dar de alta cientos de referencias a mano es inviable).
 * Formato (documentado en la UI, cabecera opcional):
 *   codigo;descripcion;unidad;precio;categoria
 * Separador `;`, `,` o tabulador, detectado por línea (el que más aparezca; el
 * punto y coma manda si está presente, para no partir importes «24,80»).
 * Idempotente por código: si el código ya existe se ACTUALIZA la fila (precio,
 * descripción, unidad, categoría) en vez de duplicar. Unidad/categoría fuera de
 * los catálogos gobp_unidades/gob_categorias_material caen a 'ud'/'general'.
 * Devuelve reporte de creadas / actualizadas / líneas erróneas (con el nº de
 * línea de las primeras descartadas, para poder corregir el fichero).
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_catalogo.importar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$contenido = (string)($_POST['contenido'] ?? '');
// BOM UTF-8 al principio del fichero: rompería el primer código (y la detección
// de cabecera) si no se quita.
$contenido = preg_replace('/^\xEF\xBB\xBF/', '', $contenido);
if (trim($contenido) === '') return ['ok' => false, 'msg' => 'No se recibió contenido para importar.', 'type' => 'error'];

$lineas = preg_split('/\r\n|\r|\n/', $contenido);
$items  = []; // [codigo, descripcion, unidad, precio, categoria]
$errores = 0; $detalleErrores = [];

foreach ($lineas as $nl => $ln) {
    $ln = trim($ln);
    if ($ln === '') continue;
    // Separador: `;` si aparece (no parte los importes es-ES «24,80»); si no,
    // tabulador; si no, coma.
    if (strpos($ln, ';') !== false)       $campos = explode(';', $ln);
    elseif (strpos($ln, "\t") !== false)  $campos = explode("\t", $ln);
    else                                  $campos = explode(',', $ln);

    $cod  = trim($campos[0] ?? '', " \t\"'");
    $desc = trim($campos[1] ?? '', " \t\"'");
    // Saltar la cabecera típica "codigo;descripcion;…" (no cuenta como error)
    if (in_array(mb_strtolower($cod, 'UTF-8'), ['codigo', 'código'], true)) continue;

    if (count($campos) < 2 || $cod === '' || $desc === '') {
        $errores++;
        if (count($detalleErrores) < 5) $detalleErrores[] = 'línea ' . ($nl + 1);
        continue;
    }
    $ud   = trim($campos[2] ?? 'ud', " \t\"'");
    $pre  = gob_dec($campos[3] ?? '0');
    $cat  = trim($campos[4] ?? 'general', " \t\"'");
    $items[] = [$cod, $desc, $ud !== '' ? $ud : 'ud', (float)($pre ?? 0), $cat !== '' ? $cat : 'general'];
}

if (!$items) {
    return ['ok' => false, 'type' => 'error', 'creadas' => 0, 'actualizadas' => 0, 'erroneas' => $errores,
            'msg' => 'No se reconoció ninguna partida'
                     . ($errores > 0 ? ' (' . $errores . ' línea(s) descartadas: ' . implode(', ', $detalleErrores) . ')' : ' (el contenido no tiene líneas de datos, solo la cabecera)')
                     . '. Formato esperado: codigo;descripcion;unidad;precio;categoria.'];
}

$ins = 0; $upd = 0;
try {
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) $pdo->beginTransaction();
    $sel   = $pdo->prepare('SELECT id FROM gob_catalogo WHERE codigo = ? LIMIT 1');
    $updSt = $pdo->prepare("UPDATE gob_catalogo SET descripcion=?, unidad=?, precio=?, categoria=?, updated_at=" . gob_sql_now($pdo) . " WHERE id=?");
    $insSt = $pdo->prepare('INSERT INTO gob_catalogo (codigo, descripcion, unidad, precio, categoria) VALUES (?,?,?,?,?)');
    foreach ($items as [$cod, $desc, $ud, $pre, $cat]) {
        $ud = mb_strtolower($ud, 'UTF-8');
        // Etiquetas humanas frecuentes de los ficheros reales → clave del catálogo
        $ud = ['m²' => 'm2', 'm2.' => 'm2', 'm³' => 'm3', 'm3.' => 'm3', 'ml.' => 'ml',
               'm' => 'ml', 'u' => 'ud', 'uds' => 'ud', 'unidad' => 'ud', 'hora' => 'h',
               'horas' => 'h', 'kgs' => 'kg', 'p.a.' => 'pa'][$ud] ?? $ud;
        if (!isset(gobp_unidades()[$ud])) $ud = 'ud';
        if (!isset(gob_categorias_material()[$cat])) $cat = 'general';
        $sel->execute([$cod]);
        $eid = (int)$sel->fetchColumn();
        if ($eid) { $updSt->execute([$desc, $ud, $pre, $cat, $eid]); $upd++; }
        else { $insSt->execute([$cod, $desc, $ud, $pre, $cat]); $ins++; }
    }
    gob_audit('config', 'gob_catalogo', 0, 'importar', 'csv', null, $ins . ' altas / ' . $upd . ' actualizaciones / ' . $errores . ' erróneas');
    if ($ownTx) $pdo->commit();
} catch (Throwable $e) {
    if (!empty($ownTx) && $pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al importar: ' . $e->getMessage(), 'type' => 'error'];
}

$msg = 'Catálogo importado: ' . $ins . ' partidas nuevas, ' . $upd . ' actualizadas';
$msg .= $errores > 0
    ? ' y ' . $errores . ' línea(s) descartadas (' . implode(', ', $detalleErrores) . ($errores > count($detalleErrores) ? '…' : '') . ').'
    : ' y ninguna línea descartada.';
$msg .= ' El motor ya usa los nuevos precios.';

return ['ok' => true, 'creadas' => $ins, 'actualizadas' => $upd, 'erroneas' => $errores,
        'msg' => $msg, 'type' => $errores > 0 ? 'warning' : 'success'];
