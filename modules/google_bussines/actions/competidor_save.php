<?php
/**
 * GOOGLE BUSINESS · competidor_save — alta/edición manual de un competidor
 * local vigilado desde gb_seo (los detectados por el radar llevan
 * detectado_auto=1 y los crea la ola del radar). Keywords del competidor como
 * texto separado por comas → JSON array en BD.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_seo.crear', 'gb_seo.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

$id        = (int)($_POST['id'] ?? 0);
$listingId = (int)($_POST['listing_id'] ?? 0);
$nombre    = preg_replace('/\s+/', ' ', trim((string)($_POST['nombre'] ?? '')));
$categoria = trim((string)($_POST['categoria_principal'] ?? ''));
$rating    = gb_dec($_POST['rating'] ?? '');
$numRevIn  = trim((string)($_POST['num_reviews'] ?? ''));
$numRev    = $numRevIn === '' ? null : max(0, (int)$numRevIn);
$postsIn   = trim((string)($_POST['posts_mes'] ?? ''));
$postsMes  = $postsIn === '' ? null : max(0, (int)$postsIn);
$complIn   = trim((string)($_POST['completitud'] ?? ''));
$compl     = $complIn === '' ? null : max(0, min(100, (int)$complIn));
$distancia = gb_dec($_POST['distancia_km'] ?? '');
$kwsRaw    = (string)($_POST['keywords'] ?? '');
$kws       = array_values(array_filter(array_map(
    fn($x) => preg_replace('/\s+/', ' ', trim($x)),
    explode(',', $kwsRaw)
), fn($x) => $x !== ''));

$errors = [];
$listing = $listingId ? gb_listing($listingId) : null;
if (!$listing) $errors['listing_id'] = 'La ficha indicada no existe.';
if ($nombre === '') {
    $errors['nombre'] = 'El nombre del competidor es obligatorio.';
} elseif (mb_strlen($nombre) > 150) {
    $errors['nombre'] = 'Nombre demasiado largo (máx. 150 caracteres).';
}
if ($rating !== null && ($rating < 0 || $rating > 5)) {
    $errors['rating'] = 'El rating debe estar entre 0 y 5.';
}
if ($distancia !== null && $distancia < 0) {
    $errors['distancia_km'] = 'La distancia no puede ser negativa.';
}
$actual = null;
if ($id > 0) {
    $actual = gb_fetch('gb_competidores', $id);
    if (!$actual || (int)$actual['listing_id'] !== $listingId) {
        $errors['nombre'] = 'El competidor que intentas editar ya no existe.';
    }
}
if ($errors) {
    return gb_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Revisa los campos marcados del formulario.', 'errors' => $errors, 'old' => $_POST]);
}

$ahora   = date('Y-m-d H:i:s');
$kwsJson = json_encode($kws, JSON_UNESCAPED_UNICODE);

if ($actual) {
    $pdo->prepare('UPDATE gb_competidores SET nombre = ?, categoria_principal = ?, rating = ?, num_reviews = ?,
                          posts_mes = ?, completitud = ?, distancia_km = ?, keywords = ?, updated_at = ?
                    WHERE id = ?')
        ->execute([$nombre, $categoria !== '' ? $categoria : null, $rating, $numRev,
                   $postsMes, $compl, $distancia, $kwsJson, $ahora, $id]);
    gb_historial_log($listingId, 'sistema', 'Competidor actualizado', (string)$actual['nombre'], $nombre);
    $msg = 'Competidor «' . $nombre . '» actualizado.';
} else {
    $pdo->prepare('INSERT INTO gb_competidores
            (listing_id, nombre, categoria_principal, rating, num_reviews, posts_mes, completitud,
             distancia_km, keywords, atributos, detectado_auto, activo, created_at, updated_at)
            VALUES (?,?,?,?,?,?,?,?,?,?,0,1,?,?)')
        ->execute([$listingId, $nombre, $categoria !== '' ? $categoria : null, $rating, $numRev,
                   $postsMes, $compl, $distancia, $kwsJson, json_encode([]), $ahora, $ahora]);
    $id = (int)$pdo->lastInsertId();
    gb_historial_log($listingId, 'sistema', 'Competidor añadido al radar', null, $nombre);
    $msg = 'Competidor «' . $nombre . '» añadido a la vigilancia.';
}

return gb_action_respond(['ok' => true, 'id' => $id, 'msg' => $msg]);
