<?php
/**
 * gobp_banco_import · Importa partidas al banco de precios (gob_precios) desde texto.
 * Formatos aceptados (documentados en la UI):
 *   · CSV  → codigo;descripcion;unidad;precio     (una partida por línea)
 *   · BC3  → registros FIEBDC del tipo  ~C|CODIGO|UD|DESCRIPCION|PRECIO|
 *            (solo se leen las líneas ~C|; el resto se ignora)
 * Es idempotente por (codigo, fuente): reimportar actualiza en vez de duplicar.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_banco_precios.importar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$formato   = (string)($_POST['formato'] ?? 'csv');
$fuente    = (string)($_POST['fuente'] ?? 'bc3'); if (!isset(gobp_fuentes_banco()[$fuente])) $fuente = 'bc3';
$contenido = (string)($_POST['contenido'] ?? '');
if (trim($contenido) === '') return ['ok' => false, 'msg' => 'No se recibió contenido para importar.', 'type' => 'error'];

$lineas = preg_split('/\r\n|\r|\n/', $contenido);
$items  = []; // [codigo, descripcion, unidad, precio]

foreach ($lineas as $ln) {
    $ln = trim($ln);
    if ($ln === '') continue;

    if ($formato === 'bc3') {
        // ~C|CODIGO|UNIDAD|DESCRIPCION|PRECIO|...
        if (strpos($ln, '~C') !== 0) continue;
        $campos = explode('|', $ln);
        $cod  = trim($campos[1] ?? '');
        $ud   = trim($campos[2] ?? 'ud');
        $desc = trim($campos[3] ?? '');
        $pre  = gob_dec($campos[4] ?? '0');
        if ($cod === '' && $desc === '') continue;
        $items[] = [$cod ?: 'BC3-' . (count($items) + 1), $desc ?: $cod, $ud ?: 'ud', (float)($pre ?? 0)];
    } else {
        // CSV: codigo;descripcion;unidad;precio  (admite coma como respaldo)
        $campos = strpos($ln, ';') !== false ? explode(';', $ln) : explode(',', $ln);
        if (count($campos) < 2) continue;
        $cod  = trim($campos[0] ?? '');
        $desc = trim($campos[1] ?? '');
        $ud   = trim($campos[2] ?? 'ud');
        $pre  = gob_dec($campos[3] ?? '0');
        // Saltar cabecera típica
        if (in_array(strtolower(strtr($cod, ['Ó' => 'ó'])), ['codigo', 'código'], true)) continue;
        if ($cod === '' && $desc === '') continue;
        $items[] = [$cod ?: 'CSV-' . (count($items) + 1), $desc ?: $cod, $ud ?: 'ud', (float)($pre ?? 0)];
    }
}

if (!$items) return ['ok' => false, 'msg' => 'No se reconoció ninguna partida con el formato indicado.', 'type' => 'error'];

$ins = 0; $upd = 0;
try {
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) $pdo->beginTransaction();
    $sel = $pdo->prepare('SELECT id, precio_base FROM gob_precios WHERE codigo=? AND fuente=? LIMIT 1');
    $updSt = $pdo->prepare("UPDATE gob_precios SET descripcion=?, unidad=?, precio_base=?, updated_at=" . gob_sql_now($pdo) . " WHERE id=?");
    $insSt = $pdo->prepare('INSERT INTO gob_precios (codigo, descripcion, unidad, precio_base, fuente) VALUES (?,?,?,?,?)');
    foreach ($items as [$cod, $desc, $ud, $pre]) {
        if (!isset(gobp_unidades()[$ud])) $ud = 'ud';
        $sel->execute([$cod, $fuente]);
        $existente = $sel->fetch(PDO::FETCH_ASSOC);
        if ($existente) {
            $eid = (int)$existente['id'];
            $updSt->execute([$desc, $ud, $pre, $eid]);
            gobp_historico_registrar($pdo, $eid, (float)$existente['precio_base'], (float)$pre, 'import');
            $upd++;
        } else {
            $insSt->execute([$cod, $desc, $ud, $pre, $fuente]);
            $ins++;
        }
    }
    gob_audit('presupuestos', 'gob_precios', 0, 'importar', $fuente, null, $ins . ' altas / ' . $upd . ' actualizaciones');
    if ($ownTx) $pdo->commit();
} catch (Throwable $e) {
    if (!empty($ownTx) && $pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al importar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Importación completada: ' . $ins . ' nuevas y ' . $upd . ' actualizadas (' . gobp_fuentes_banco()[$fuente]['label'] . ').', 'type' => 'success'];
