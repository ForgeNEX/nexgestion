<?php
/**
 * NEX Obras · gob_mercado_precios · Alta/edición de una fuente (dominio) y su
 * fiabilidad. La fiabilidad se aplica a los precios que se extraigan DESPUÉS;
 * los ya guardados conservan la que tenían (se reetiquetan en masa desde la
 * lista de precios si hace falta).
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_mercado_precios_action_bootstrap(__FILE__, ['gobm_fuentes.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id      = (int)($_POST['id'] ?? 0);
$dominio = trim(mb_strtolower((string)($_POST['dominio'] ?? '')));
$nombre  = trim((string)($_POST['nombre'] ?? ''));
$tipo    = (string)($_POST['tipo'] ?? 'web');
$fiab    = (string)($_POST['fiabilidad'] ?? 'media');
$activo  = !empty($_POST['activo']) ? 1 : 0;
$notas   = trim((string)($_POST['notas'] ?? ''));

// Acepta que peguen una URL entera y se queda con el dominio.
if ($dominio !== '' && preg_match('#^https?://#i', $dominio)) $dominio = gobm_dominio($dominio);
$dominio = preg_replace('/^www\./', '', $dominio);
$dominio = trim($dominio, "/ \t\n\r");

if ($dominio === '' || strpos($dominio, '.') === false) {
    return ['ok' => false, 'msg' => 'Escribe un dominio válido (por ejemplo «preoc.es»).', 'type' => 'error'];
}
if (!isset(gobm_tipos_fuente()[$tipo]))   $tipo = 'web';
if (!isset(gobm_fiabilidades()[$fiab]))   $fiab = 'media';
if ($nombre === '') $nombre = $dominio;

try {
    if ($id > 0) {
        $ant = gob_fetch('gob_mp_fuentes', $id);
        if (!$ant) return ['ok' => false, 'msg' => 'Esa fuente ya no existe.', 'type' => 'error'];

        $dup = $pdo->prepare('SELECT id FROM gob_mp_fuentes WHERE dominio = ? AND id <> ? LIMIT 1');
        $dup->execute([$dominio, $id]);
        if ($dup->fetchColumn()) {
            return ['ok' => false, 'msg' => 'Ya existe otra fuente con el dominio ' . $dominio . '.', 'type' => 'error'];
        }

        $pdo->prepare('UPDATE gob_mp_fuentes SET dominio = ?, nombre = ?, tipo = ?, fiabilidad = ?, activo = ?, notas = ? WHERE id = ?')
            ->execute([$dominio, mb_substr($nombre, 0, 190), $tipo, $fiab, $activo, $notas, $id]);
        gob_audit('mercado_precios', 'gob_mp_fuentes', $id, 'editar', 'fiabilidad', $ant['fiabilidad'], $fiab);
        return ['ok' => true, 'type' => 'success', 'msg' => 'Fuente ' . $dominio . ' actualizada (fiabilidad ' . gobm_fiabilidades()[$fiab]['label'] . ').'];
    }

    $dup = $pdo->prepare('SELECT id FROM gob_mp_fuentes WHERE dominio = ? LIMIT 1');
    $dup->execute([$dominio]);
    if ($dup->fetchColumn()) {
        return ['ok' => false, 'msg' => 'Ese dominio ya está en la lista de fuentes.', 'type' => 'error'];
    }

    $pdo->prepare('INSERT INTO gob_mp_fuentes (dominio, nombre, tipo, fiabilidad, activo, notas, created_at)
                   VALUES (?,?,?,?,?,?,' . gob_sql_now($pdo) . ')')
        ->execute([$dominio, mb_substr($nombre, 0, 190), $tipo, $fiab, $activo, $notas]);
    gob_audit('mercado_precios', 'gob_mp_fuentes', (int)$pdo->lastInsertId(), 'crear', 'dominio', null, $dominio);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'No se pudo guardar la fuente: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'type' => 'success', 'msg' => 'Fuente ' . $dominio . ' añadida con fiabilidad ' . gobm_fiabilidades()[$fiab]['label'] . '.'];
