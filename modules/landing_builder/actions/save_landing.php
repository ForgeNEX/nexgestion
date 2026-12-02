<?php
require_once __DIR__ . '/_guard.php';
$guard = landing_builder_action_bootstrap(__FILE__, ['landing_builder_panel.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/template_store.php';

$id = (int) ($_POST['id'] ?? 0);
$name = trim((string) ($_POST['name'] ?? ''));
$slug = strtolower(trim((string) ($_POST['slug'] ?? '')));
$projectRoot = dirname(__DIR__, 3);
landing_builder_ensure_templates_seeded($projectRoot);
$templates = landing_builder_list_templates($projectRoot);
$templateKey = landing_builder_normalize_template_key((string) ($_POST['template_key'] ?? 'template_clean_01.html'), $templates);
$statusInput = strtolower(trim((string) ($_POST['status'] ?? 'draft')));
$status = $statusInput === 'published' ? 'published' : 'draft';
$logoUrl = trim((string) ($_POST['logo_url'] ?? ''));
$heroTitle = trim((string) ($_POST['hero_title'] ?? ''));
$heroSubtitle = trim((string) ($_POST['hero_subtitle'] ?? ''));
$heroImageUrl = trim((string) ($_POST['hero_image_url'] ?? ''));
$ctaButtonText = trim((string) ($_POST['cta_button_text'] ?? 'Quiero información'));
$ctaSuccessMessage = trim((string) ($_POST['cta_success_message'] ?? 'Gracias, te contactaremos pronto.'));
$footerText = trim((string) ($_POST['footer_text'] ?? ''));
$blocksJson = trim((string) ($_POST['blocks_json'] ?? '[]'));
$currentUserId = (int) ($_SESSION['user_id'] ?? 0);

if ($name === '' || $heroTitle === '') {
    return ['ok' => false, 'error' => 'Nombre y hero title son obligatorios.'];
}
if ($templateKey === '') {
    return ['ok' => false, 'error' => 'No hay plantillas disponibles en Medios/landings/templates.'];
}

if (!preg_match('/^[a-z0-9\-]{3,120}$/', $slug)) {
    return ['ok' => false, 'error' => 'Slug inválido. Usa minúsculas, números y guiones.'];
}

if ($blocksJson !== '') {
    $decoded = json_decode($blocksJson, true);
    if ($decoded === null && strtolower($blocksJson) !== 'null') {
        return ['ok' => false, 'error' => 'Bloques JSON inválido.'];
    }
}

try {
    if ($id > 0) {
        $check = $pdo->prepare('SELECT id FROM mod_landing_builder_pages WHERE id = ? LIMIT 1');
        $check->execute([$id]);
        if (!$check->fetchColumn()) {
            return ['ok' => false, 'error' => 'Landing no encontrada.'];
        }

        $dup = $pdo->prepare('SELECT id FROM mod_landing_builder_pages WHERE slug = ? AND id <> ? LIMIT 1');
        $dup->execute([$slug, $id]);
        if ($dup->fetchColumn()) {
            return ['ok' => false, 'error' => 'Ya existe otra landing con ese slug.'];
        }

        $stmt = $pdo->prepare('UPDATE mod_landing_builder_pages SET name=:name, slug=:slug, template_key=:template_key, status=:status, logo_url=:logo_url, hero_title=:hero_title, hero_subtitle=:hero_subtitle, hero_image_url=:hero_image_url, cta_button_text=:cta_button_text, cta_success_message=:cta_success_message, footer_text=:footer_text, blocks_json=:blocks_json, updated_by_user_id=:updated_by_user_id WHERE id=:id');
        $stmt->execute([
            ':name' => $name,
            ':slug' => $slug,
            ':template_key' => $templateKey,
            ':status' => $status,
            ':logo_url' => $logoUrl !== '' ? $logoUrl : null,
            ':hero_title' => $heroTitle,
            ':hero_subtitle' => $heroSubtitle !== '' ? $heroSubtitle : null,
            ':hero_image_url' => $heroImageUrl !== '' ? $heroImageUrl : null,
            ':cta_button_text' => $ctaButtonText !== '' ? $ctaButtonText : 'Quiero información',
            ':cta_success_message' => $ctaSuccessMessage !== '' ? $ctaSuccessMessage : 'Gracias, te contactaremos pronto.',
            ':footer_text' => $footerText !== '' ? $footerText : null,
            ':blocks_json' => $blocksJson !== '' ? $blocksJson : '[]',
            ':updated_by_user_id' => $currentUserId > 0 ? $currentUserId : null,
            ':id' => $id,
        ]);

        return ['ok' => true, 'message' => 'Landing actualizada correctamente.'];
    }

    $dup = $pdo->prepare('SELECT id FROM mod_landing_builder_pages WHERE slug = ? LIMIT 1');
    $dup->execute([$slug]);
    if ($dup->fetchColumn()) {
        return ['ok' => false, 'error' => 'Ya existe una landing con ese slug.'];
    }

    $stmt = $pdo->prepare('INSERT INTO mod_landing_builder_pages (name, slug, template_key, status, logo_url, hero_title, hero_subtitle, hero_image_url, cta_button_text, cta_success_message, footer_text, blocks_json, created_by_user_id, updated_by_user_id) VALUES (:name, :slug, :template_key, :status, :logo_url, :hero_title, :hero_subtitle, :hero_image_url, :cta_button_text, :cta_success_message, :footer_text, :blocks_json, :created_by_user_id, :updated_by_user_id)');
    $stmt->execute([
        ':name' => $name,
        ':slug' => $slug,
        ':template_key' => $templateKey,
        ':status' => $status,
        ':logo_url' => $logoUrl !== '' ? $logoUrl : null,
        ':hero_title' => $heroTitle,
        ':hero_subtitle' => $heroSubtitle !== '' ? $heroSubtitle : null,
        ':hero_image_url' => $heroImageUrl !== '' ? $heroImageUrl : null,
        ':cta_button_text' => $ctaButtonText !== '' ? $ctaButtonText : 'Quiero información',
        ':cta_success_message' => $ctaSuccessMessage !== '' ? $ctaSuccessMessage : 'Gracias, te contactaremos pronto.',
        ':footer_text' => $footerText !== '' ? $footerText : null,
        ':blocks_json' => $blocksJson !== '' ? $blocksJson : '[]',
        ':created_by_user_id' => $currentUserId > 0 ? $currentUserId : null,
        ':updated_by_user_id' => $currentUserId > 0 ? $currentUserId : null,
    ]);

    return ['ok' => true, 'message' => 'Landing creada correctamente.'];
} catch (Throwable $e) {
    error_log('landing_builder save_landing: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la landing.'];
}
