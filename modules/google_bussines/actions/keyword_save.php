<?php
/**
 * GOOGLE BUSINESS · keyword_save — alta/edición de una keyword SEO de la ficha
 * (Sección 7). Alta inline desde gb_seo. UNIQUE (listing_id, keyword): el
 * duplicado devuelve error inline en el campo keyword. Origen 'manual'.
 * Si el alta trae posición inicial, se graba también la medición de hoy en
 * gb_rankings (DELETE+INSERT portable, sin funciones de fecha SQL).
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_seo.crear', 'gb_seo.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

$id        = (int)($_POST['id'] ?? 0);
$listingId = (int)($_POST['listing_id'] ?? 0);
$keyword   = preg_replace('/\s+/', ' ', trim((string)($_POST['keyword'] ?? '')));
$volumenIn = trim((string)($_POST['volumen'] ?? ''));
$volumen   = $volumenIn === '' ? null : max(0, (int)$volumenIn);
$tendencia = (string)($_POST['tendencia'] ?? 'estable');
if (!isset(gb_tendencias()[$tendencia])) $tendencia = 'estable';
$difIn      = trim((string)($_POST['dificultad'] ?? ''));
$dificultad = $difIn === '' ? null : max(0, min(100, (int)$difIn));
$posIn      = trim((string)($_POST['posicion'] ?? ''));
$posicion   = $posIn === '' ? null : max(1, min(99, (int)$posIn));
$viral      = !empty($_POST['viral']) ? 1 : 0;
$esGap      = !empty($_POST['es_gap']) ? 1 : 0;
$estacional = !empty($_POST['estacional']) ? 1 : 0;

$errors = [];
$listing = $listingId ? gb_listing($listingId) : null;
if (!$listing) $errors['listing_id'] = 'La ficha indicada no existe.';
if ($keyword === '') {
    $errors['keyword'] = 'Escribe la keyword a vigilar.';
} elseif (mb_strlen($keyword) > 120) {
    $errors['keyword'] = 'Keyword demasiado larga (máx. 120 caracteres).';
}
$actual = null;
if ($id > 0) {
    $actual = gb_fetch('gb_keywords', $id);
    if (!$actual || (int)$actual['listing_id'] !== $listingId) {
        $errors['keyword'] = 'La keyword que intentas editar ya no existe.';
    }
}
// Duplicado por UNIQUE (listing_id, keyword) — comprobación case-insensitive.
if (!isset($errors['keyword']) && $listing) {
    $st = $pdo->prepare('SELECT id FROM gb_keywords WHERE listing_id = ? AND LOWER(keyword) = LOWER(?) AND id <> ?');
    $st->execute([$listingId, $keyword, $id]);
    if ($st->fetchColumn()) {
        $errors['keyword'] = 'Esa keyword ya está vigilada en esta ficha.';
    }
}
if ($errors) {
    return gb_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Revisa los campos marcados del formulario.', 'errors' => $errors, 'old' => $_POST]);
}

$ahora = date('Y-m-d H:i:s');
$hoy   = date('Y-m-d');

if ($actual) {
    // Edición: si cambia la posición a mano, la actual pasa a anterior.
    $posAnt = $actual['posicion_anterior'] !== null ? (int)$actual['posicion_anterior'] : null;
    if ($posicion !== null && (string)$posicion !== (string)$actual['posicion']) {
        $posAnt = $actual['posicion'] !== null ? (int)$actual['posicion'] : null;
    }
    if ($posicion === null && $actual['posicion'] !== null) $posicion = (int)$actual['posicion'];
    $pdo->prepare('UPDATE gb_keywords SET keyword = ?, volumen = ?, tendencia = ?, dificultad = ?,
                          viral = ?, es_gap = ?, estacional = ?, posicion = ?, posicion_anterior = ?, updated_at = ?
                    WHERE id = ?')
        ->execute([$keyword, $volumen, $tendencia, $dificultad, $viral, $esGap, $estacional,
                   $posicion, $posAnt, $ahora, $id]);
    if ((string)$actual['keyword'] !== $keyword) {
        gb_historial_log($listingId, 'sistema', 'Keyword SEO', $actual['keyword'], $keyword);
    } else {
        gb_historial_log($listingId, 'sistema', 'Keyword SEO actualizada', null, $keyword);
    }
    $msg = 'Keyword «' . $keyword . '» actualizada.';
} else {
    $pdo->prepare('INSERT INTO gb_keywords
            (listing_id, keyword, volumen, tendencia, dificultad, viral, es_gap, estacional,
             posicion, posicion_anterior, origen, activo, created_at, updated_at)
            VALUES (?,?,?,?,?,?,?,?,?,NULL,\'manual\',1,?,?)')
        ->execute([$listingId, $keyword, $volumen, $tendencia, $dificultad, $viral, $esGap, $estacional,
                   $posicion, $ahora, $ahora]);
    $id = (int)$pdo->lastInsertId();
    // Primera medición de hoy si el alta trae posición (DELETE+INSERT portable).
    if ($posicion !== null) {
        $pdo->prepare('DELETE FROM gb_rankings WHERE keyword_id = ? AND fecha = ?')->execute([$id, $hoy]);
        $pdo->prepare('INSERT INTO gb_rankings (keyword_id, fecha, posicion) VALUES (?,?,?)')
            ->execute([$id, $hoy, $posicion]);
    }
    gb_historial_log($listingId, 'sistema', 'Keyword SEO añadida', null, $keyword);
    $msg = 'Keyword «' . $keyword . '» añadida a la vigilancia SEO.';
}

return gb_action_respond(['ok' => true, 'id' => $id, 'msg' => $msg]);
