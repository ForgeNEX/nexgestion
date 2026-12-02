<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = email_studio_action_bootstrap(__FILE__, ['email_studio_templates.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
if (!headers_sent()) { header('Content-Type: application/json; charset=utf-8'); }

$id     = (int)($_POST['id'] ?? 0);
$userId = (int)($_SESSION['user_id'] ?? 0);

if ($id <= 0) { return ['ok' => false, 'error' => 'ID inválido.']; }

try {
    $stmt = $pdo->prepare('SELECT * FROM es_templates WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $tpl = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$tpl) { return ['ok' => false, 'error' => 'Plantilla no encontrada.']; }

    $ins = $pdo->prepare('INSERT INTO es_templates
        (name, category, creation_mode, brand_name, subject_line, html_content, colors_json, created_by_user_id, created_at, updated_at)
        VALUES (:name, :cat, :mode, :brand, :subj, :html, :colors, :uid, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
    $ins->execute([
        ':name'   => 'Copia de ' . $tpl['name'],
        ':cat'    => $tpl['category'],
        ':mode'   => $tpl['creation_mode'],
        ':brand'  => $tpl['brand_name'],
        ':subj'   => $tpl['subject_line'],
        ':html'   => $tpl['html_content'],
        ':colors' => $tpl['colors_json'],
        ':uid'    => $userId ?: null,
    ]);
    return ['ok' => true, 'id' => (int)$pdo->lastInsertId()];
} catch (Throwable $e) {
    error_log('email_studio duplicate_template error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo duplicar la plantilla.'];
}
