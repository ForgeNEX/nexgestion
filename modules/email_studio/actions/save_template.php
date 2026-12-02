<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = email_studio_action_bootstrap(__FILE__, ['email_studio_panel.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
if (!headers_sent()) { header('Content-Type: application/json; charset=utf-8'); }

$name        = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 190);
$category    = trim((string)($_POST['category'] ?? 'otro'));
$html        = trim((string)($_POST['html_content'] ?? ''));
$brandName   = mb_substr(trim((string)($_POST['brand_name'] ?? '')), 0, 190);
$subjectLine = mb_substr(trim((string)($_POST['subject_line'] ?? '')), 0, 190);
$mode        = trim((string)($_POST['creation_mode'] ?? 'brand'));
$colorsJson  = trim((string)($_POST['colors_json'] ?? ''));
$userId      = (int)($_SESSION['user_id'] ?? 0);

$validCategories = ['newsletter', 'promocion', 'bienvenida', 'evento', 'otro'];
$validModes      = ['brand', 'url', 'image'];

if ($name === '') { return ['ok' => false, 'error' => 'El nombre es obligatorio.']; }
if ($html === '') { return ['ok' => false, 'error' => 'No hay contenido HTML.']; }
if (!in_array($category, $validCategories)) $category = 'otro';
if (!in_array($mode, $validModes)) $mode = 'brand';

try {
    $stmt = $pdo->prepare('INSERT INTO es_templates
        (name, category, creation_mode, brand_name, subject_line, html_content, colors_json, created_by_user_id, created_at, updated_at)
        VALUES (:name, :cat, :mode, :brand, :subj, :html, :colors, :uid, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
    $stmt->execute([
        ':name'   => $name,
        ':cat'    => $category,
        ':mode'   => $mode,
        ':brand'  => $brandName ?: null,
        ':subj'   => $subjectLine ?: null,
        ':html'   => $html,
        ':colors' => $colorsJson ?: null,
        ':uid'    => $userId ?: null,
    ]);
    return ['ok' => true, 'id' => (int)$pdo->lastInsertId()];
} catch (Throwable $e) {
    error_log('email_studio save_template error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la plantilla.'];
}
