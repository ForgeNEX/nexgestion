<?php
/**
 * NEX Obras · gob_mercado_precios · Captura (descarga) la página de un
 * resultado y guarda su TEXTO real en gob_mp_resultados.texto_extraido.
 *
 * Este texto es la única materia prima de la extracción posterior: sin él, no
 * hay precio que valga. Con op=todos captura los resultados pendientes del
 * estudio de uno en uno (sin paralelismo: es un servidor compartido).
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_mercado_precios_action_bootstrap(__FILE__, ['gobm_estudio_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$op = (string)($_POST['op'] ?? '');

/** Descarga un resultado y actualiza su fila. Devuelve [ok, msg]. */
$capturar = static function (array $r) use ($pdo): array {
    $http = gobm_http_get((string)$r['url']);
    $id   = (int)$r['id'];

    if (!$http['ok']) {
        try {
            $pdo->prepare('UPDATE gob_mp_resultados SET estado = ?, http_code = ?, msg = ?,
                           capturado_at = ' . gob_sql_now($pdo) . ' WHERE id = ?')
                ->execute(['error', (int)$http['code'], mb_substr((string)($http['error'] ?? 'Error de descarga'), 0, 250), $id]);
        } catch (Throwable $e) {}
        return [false, (string)($http['error'] ?? 'No se pudo descargar.')];
    }

    $texto = gobm_html_to_text($http['body']);
    if (mb_strlen($texto) < 200) {
        try {
            $pdo->prepare('UPDATE gob_mp_resultados SET estado = ?, http_code = ?, texto_extraido = ?, texto_len = ?,
                           msg = ?, capturado_at = ' . gob_sql_now($pdo) . ' WHERE id = ?')
                ->execute(['error', (int)$http['code'], $texto, mb_strlen($texto),
                           'La página apenas trae texto legible (puede cargar su contenido por JavaScript).', $id]);
        } catch (Throwable $e) {}
        return [false, 'La página apenas trae texto legible.'];
    }

    try {
        $pdo->prepare('UPDATE gob_mp_resultados SET estado = ?, http_code = ?, texto_extraido = ?, texto_len = ?,
                       msg = NULL, capturado_at = ' . gob_sql_now($pdo) . ' WHERE id = ?')
            ->execute(['capturado', (int)$http['code'], $texto, mb_strlen($texto), $id]);
    } catch (Throwable $e) {
        return [false, 'No se pudo guardar el texto: ' . $e->getMessage()];
    }
    return [true, mb_strlen($texto) . ' caracteres capturados.'];
};

// ── Captura masiva de los pendientes del estudio ────────────────────────────
if ($op === 'todos') {
    $estudioId = (int)($_POST['estudio_id'] ?? 0);
    if ($estudioId <= 0) return ['ok' => false, 'msg' => 'Falta el estudio.', 'type' => 'error'];

    $max = max(1, min(10, (int)($_POST['max'] ?? 6)));
    $st = $pdo->prepare("SELECT * FROM gob_mp_resultados WHERE estudio_id = ? AND estado = 'nuevo' ORDER BY posicion ASC");
    $st->execute([$estudioId]);
    $pendientes = array_slice($st->fetchAll(PDO::FETCH_ASSOC), 0, $max);

    if (!$pendientes) {
        return ['ok' => true, 'msg' => 'No queda ningún resultado sin capturar en este estudio.', 'type' => 'success'];
    }

    $ok = 0; $ko = 0;
    foreach ($pendientes as $r) {
        [$res] = $capturar($r);
        $res ? $ok++ : $ko++;
    }
    gob_audit('mercado_precios', 'gob_mp_estudios', $estudioId, 'capturar', 'resultados', null, $ok . ' ok / ' . $ko . ' fallidos');

    $msg = $ok . ' ' . ($ok === 1 ? 'página capturada' : 'páginas capturadas');
    if ($ko > 0) $msg .= ' · ' . $ko . ' no se pudieron descargar (marcadas en rojo)';
    return ['ok' => $ok > 0, 'type' => $ok > 0 ? 'success' : 'warning', 'msg' => $msg . '.'];
}

// ── Captura de un resultado suelto ──────────────────────────────────────────
$id = (int)($_POST['id'] ?? 0);
$r  = $id > 0 ? gob_fetch('gob_mp_resultados', $id) : null;
if (!$r) return ['ok' => false, 'msg' => 'Ese resultado ya no existe.', 'type' => 'error'];

[$ok, $msg] = $capturar($r);
gob_audit('mercado_precios', 'gob_mp_resultados', $id, 'capturar', 'url', null, (string)$r['url']);

return $ok
    ? ['ok' => true, 'type' => 'success', 'msg' => 'Página capturada de ' . $r['dominio'] . ': ' . $msg . ' Ya puedes extraer sus precios.']
    : ['ok' => false, 'type' => 'error', 'msg' => 'No se pudo capturar ' . $r['dominio'] . ': ' . $msg];
