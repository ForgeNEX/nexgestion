<?php
/**
 * GOOGLE BUSINESS · post_multi — aplica una publicación a varias fichas.
 * Clona el post original en las fichas marcadas (listings[]) con un
 * grupo_uuid común (uniqid) que también se asigna al original:
 *  - estado del clon = estado del original (publicado → fecha_publicado ahora;
 *    programado → misma fecha_programada; borrador → borrador).
 *  - Regla dura 11: clones publicados/programados en fichas de cuenta manual
 *    generan gb_tarea con el contenido a copiar en Google.
 *  - Historial tipo 'post' y refresco de completitud por ficha clonada.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_posts.crear'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];
$now = date('Y-m-d H:i:s');

$id   = (int)($_POST['id'] ?? 0);
$post = $id ? gb_fetch('gb_posts', $id) : null;
if (!$post) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La publicación original no existe.']);
}
$idsRaw = $_POST['listings'] ?? [];
if (!is_array($idsRaw)) $idsRaw = [$idsRaw];
$fichas  = gb_listings_activos();
$destino = [];
foreach ($idsRaw as $lid) {
    $lid = (int)$lid;
    if ($lid > 0 && $lid !== (int)$post['listing_id'] && isset($fichas[$lid])) $destino[$lid] = $fichas[$lid];
}
if (!$destino) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Marca al menos otra ficha a la que aplicar la publicación.']);
}

// Lote común: se conserva el existente si el post ya pertenecía a uno.
$grupo = trim((string)($post['grupo_uuid'] ?? '')) ?: uniqid('gbm_', true);
$pdo->prepare('UPDATE gb_posts SET grupo_uuid = ?, updated_at = ? WHERE id = ?')
    ->execute([$grupo, $now, $id]);

$estado    = (string)$post['estado'];
$fPub      = $estado === 'publicado' ? $now : null;
$fProg     = $estado === 'programado' ? $post['fecha_programada'] : null;
$ins = $pdo->prepare('INSERT INTO gb_posts (listing_id, tipo, titulo, texto, imagen_path, boton, boton_url,
                          fecha_inicio, fecha_fin, fecha_programada, fecha_publicado, estado, origen_ia,
                          grupo_uuid, created_at, updated_at)
                      VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');

$clonados = 0; $tareas = 0;
foreach ($destino as $lid => $ficha) {
    $ins->execute([$lid, $post['tipo'], $post['titulo'], $post['texto'], $post['imagen_path'],
                   $post['boton'], $post['boton_url'], $post['fecha_inicio'], $post['fecha_fin'],
                   $fProg, $fPub, $estado === 'error' ? 'borrador' : $estado,
                   (int)$post['origen_ia'], $grupo, $now, $now]);
    $clonados++;
    gb_historial_log($lid, 'post', 'Publicación en lote', null,
        '«' . (string)$post['titulo'] . '» clonada desde «' . ($fichas[(int)$post['listing_id']]['nombre'] ?? ('ficha #' . $post['listing_id'])) . '» (lote ' . $grupo . ')');
    if (in_array($estado, ['publicado', 'programado'], true) && gb_listing_es_manual($lid)) {
        $boton = (string)$post['boton'];
        gb_tarea_crear($lid,
            ($estado === 'publicado' ? 'Publicar' : 'Programar publicación') . ' en Google: «' . (string)$post['titulo'] . '»',
            "Tipo: " . (gb_tipos_post()[$post['tipo']]['label'] ?? $post['tipo'])
            . ($fProg ? "\nPublicar el: " . gb_datetime_es($fProg) : '')
            . "\nTexto:\n" . (string)$post['texto']
            . ($boton !== '' && $boton !== 'ninguno'
                ? "\nBotón: " . (gb_botones_post()[$boton]['label'] ?? $boton) . ' → ' . (string)$post['boton_url']
                : ''),
            'cambio');
        $tareas++;
    }
    gb_completitud_refresh($lid);
}

$msg = 'Publicación «' . $post['titulo'] . '» aplicada a ' . $clonados . ' ficha' . ($clonados === 1 ? '' : 's') . ' más (mismo lote)'
     . ($tareas ? '; ' . $tareas . ' tarea' . ($tareas === 1 ? '' : 's') . ' añadida' . ($tareas === 1 ? '' : 's') . ' para las cuentas manuales' : '') . '.';

return gb_action_respond(['ok' => true, 'grupo_uuid' => $grupo, 'clonados' => $clonados, 'msg' => $msg]);
