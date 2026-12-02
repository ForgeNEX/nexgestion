<?php
require_once __DIR__ . '/_guard.php';
$guard = docuinmo_action_bootstrap(__FILE__, ['docuinmo_expediente.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}
$itemId  = di_post_int('item_id');
$mediaId = di_post_int('media_id');
if ($itemId <= 0 || $mediaId <= 0) return ['ok' => false, 'error' => 'Datos inválidos.'];

try {
    $stI = $pdo->prepare('SELECT COUNT(*) FROM mod_docuinmo_expediente_items WHERE id = ?');
    $stI->execute([$itemId]);
    if ((int)$stI->fetchColumn() === 0) return ['ok' => false, 'error' => 'Ítem no encontrado.'];

    $stM = $pdo->prepare('SELECT COUNT(*) FROM core_media WHERE id = ?');
    $stM->execute([$mediaId]);
    if ((int)$stM->fetchColumn() === 0) return ['ok' => false, 'error' => 'El documento no existe en la mediateca.'];

    // Upsert portable MySQL/SQLite (sin INSERT OR IGNORE, que es solo SQLite).
    $stChk = $pdo->prepare('SELECT COUNT(*) FROM mod_docuinmo_item_media_links WHERE expediente_item_id = ? AND media_id = ?');
    $stChk->execute([$itemId, $mediaId]);
    if ((int)$stChk->fetchColumn() === 0) {
        $pdo->prepare('INSERT INTO mod_docuinmo_item_media_links (expediente_item_id, media_id) VALUES (?, ?)')
            ->execute([$itemId, $mediaId]);
    }
    return ['ok' => true, 'message' => 'Documento vinculado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo vincular el documento.'];
}
