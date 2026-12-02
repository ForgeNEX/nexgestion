<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = email_studio_action_bootstrap(__FILE__, ['email_studio_panel.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
if (!headers_sent()) { header('Content-Type: application/json; charset=utf-8'); }

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) { return ['ok' => false, 'error' => 'ID inválido.']; }

try {
    $stmt = $pdo->prepare('SELECT id, name, category, creation_mode, brand_name, subject_line, html_content, colors_json, created_at FROM es_templates WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $tpl = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$tpl) { return ['ok' => false, 'error' => 'Plantilla no encontrada.']; }

    $tpl['colors'] = json_decode($tpl['colors_json'] ?? '[]', true) ?: [];
    return ['ok' => true, 'template' => $tpl];
} catch (Throwable $e) {
    error_log('email_studio get_template error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error interno.'];
}
