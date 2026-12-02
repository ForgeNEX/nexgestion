<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = email_studio_action_bootstrap(__FILE__, ['email_studio_panel.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
if (!headers_sent()) { header('Content-Type: application/json; charset=utf-8'); }

$id          = (int)($_POST['id'] ?? 0);
$html        = trim((string)($_POST['html_content'] ?? ''));
$name        = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 190);
$category    = trim((string)($_POST['category'] ?? ''));
$brandName   = mb_substr(trim((string)($_POST['brand_name'] ?? '')), 0, 190);
$subjectLine = mb_substr(trim((string)($_POST['subject_line'] ?? '')), 0, 190);
$colorsJson  = trim((string)($_POST['colors_json'] ?? ''));

$validCategories = ['newsletter', 'promocion', 'bienvenida', 'evento', 'otro'];

if ($id <= 0 || $html === '') { return ['ok' => false, 'error' => 'Datos inválidos.']; }

try {
    // UPDATE parcial: solo se tocan los campos que llegaron en la petición, para
    // no pisar name/category con vacío si el frontend algún día llama a esta
    // acción sin ese formulario (p. ej. autosave solo del HTML del editor).
    $sets   = ['html_content = :html', 'updated_at = CURRENT_TIMESTAMP'];
    $params = [':html' => $html, ':id' => $id];

    if ($name !== '') { $sets[] = 'name = :name'; $params[':name'] = $name; }
    if (in_array($category, $validCategories, true)) { $sets[] = 'category = :cat'; $params[':cat'] = $category; }
    if ($brandName !== '') { $sets[] = 'brand_name = :brand'; $params[':brand'] = $brandName; }
    if ($subjectLine !== '') { $sets[] = 'subject_line = :subj'; $params[':subj'] = $subjectLine; }
    if ($colorsJson !== '') { $sets[] = 'colors_json = :colors'; $params[':colors'] = $colorsJson; }

    $stmt = $pdo->prepare('UPDATE es_templates SET ' . implode(', ', $sets) . ' WHERE id = :id');
    $stmt->execute($params);
    return ['ok' => true];
} catch (Throwable $e) {
    error_log('email_studio update_template error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar la plantilla.'];
}
