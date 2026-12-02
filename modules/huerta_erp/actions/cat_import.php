<?php
/**
 * cat_import · Importa partidas al catálogo propio (hue_catalogo) desde texto CSV.
 * Formato (documentado en la UI, cabecera opcional):
 *   codigo;descripcion;unidad;precio;categoria
 * Idempotente por código: si el código ya existe se ACTUALIZA la fila (precio,
 * descripción, unidad, categoría) en vez de duplicar. Unidad/categoría fuera de
 * los catálogos hue_unidades/hue_categorias_material caen a 'ud'/'general'.
 */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_catalogo.importar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$contenido = (string)($_POST['contenido'] ?? '');
if (trim($contenido) === '') return ['ok' => false, 'msg' => 'No se recibió contenido para importar.', 'type' => 'error'];

$lineas = preg_split('/\r\n|\r|\n/', $contenido);
$items  = []; // [codigo, descripcion, unidad, precio, categoria]
$ignoradas = 0; // líneas no reconocidas: se informan al final en vez de callarlas

foreach ($lineas as $ln) {
    $ln = trim($ln);
    if ($ln === '') continue;
    // CSV: codigo;descripcion;unidad;precio;categoria (admite coma como respaldo)
    $campos = strpos($ln, ';') !== false ? explode(';', $ln) : explode(',', $ln);
    if (count($campos) < 2) { $ignoradas++; continue; }
    $cod  = trim($campos[0] ?? '');
    $desc = trim($campos[1] ?? '');
    $ud   = trim($campos[2] ?? 'ud');
    $pre  = hue_dec($campos[3] ?? '0');
    $cat  = trim($campos[4] ?? 'general');
    // Saltar la cabecera típica "codigo;descripcion;…"
    if (in_array(strtolower(strtr($cod, ['Ó' => 'ó'])), ['codigo', 'código'], true)) continue;
    if ($cod === '' || $desc === '') { $ignoradas++; continue; }
    $items[] = [$cod, $desc, $ud !== '' ? $ud : 'ud', (float)($pre ?? 0), $cat !== '' ? $cat : 'general'];
}

if (!$items) return ['ok' => false, 'msg' => 'No se reconoció ninguna partida. Formato esperado: codigo;descripcion;unidad;precio;categoria.', 'type' => 'error'];

$ins = 0; $upd = 0;
try {
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) $pdo->beginTransaction();
    $sel   = $pdo->prepare('SELECT id FROM hue_catalogo WHERE codigo = ? LIMIT 1');
    $updSt = $pdo->prepare("UPDATE hue_catalogo SET descripcion=?, unidad=?, precio=?, categoria=?, updated_at=" . hue_sql_now($pdo) . " WHERE id=?");
    $insSt = $pdo->prepare('INSERT INTO hue_catalogo (codigo, descripcion, unidad, precio, categoria) VALUES (?,?,?,?,?)');
    foreach ($items as [$cod, $desc, $ud, $pre, $cat]) {
        if (!isset(hue_unidades()[$ud])) $ud = 'ud';
        if (!isset(hue_categorias_material()[$cat])) $cat = 'general';
        $sel->execute([$cod]);
        $eid = (int)$sel->fetchColumn();
        if ($eid) { $updSt->execute([$desc, $ud, $pre, $cat, $eid]); $upd++; }
        else { $insSt->execute([$cod, $desc, $ud, $pre, $cat]); $ins++; }
    }
    hue_audit('config', 'hue_catalogo', 0, 'importar', 'csv', null, $ins . ' altas / ' . $upd . ' actualizaciones');
    if ($ownTx) $pdo->commit();
} catch (Throwable $e) {
    if (!empty($ownTx) && $pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al importar: ' . $e->getMessage(), 'type' => 'error'];
}

$aviso = $ignoradas > 0 ? ' ' . $ignoradas . ' línea(s) no se reconocieron y se han ignorado.' : '';
return ['ok' => true, 'msg' => 'Catálogo importado: ' . $ins . ' partidas nuevas y ' . $upd . ' actualizadas.' . $aviso . ' El motor ya usa los nuevos precios.', 'type' => 'success'];
