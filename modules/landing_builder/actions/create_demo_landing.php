<?php
require_once __DIR__ . '/_guard.php';
$guard = landing_builder_action_bootstrap(__FILE__, ['landing_builder_panel.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/template_store.php';

$slugBase = 'demo-landing';
$slug = $slugBase;
$i = 1;
while (true) {
    $check = $pdo->prepare('SELECT id FROM mod_landing_builder_pages WHERE slug = ? LIMIT 1');
    $check->execute([$slug]);
    if (!$check->fetchColumn()) {
        break;
    }
    $i++;
    $slug = $slugBase . '-' . $i;
}

$currentUserId = (int) ($_SESSION['user_id'] ?? 0);
$projectRoot = dirname(__DIR__, 3);
landing_builder_ensure_templates_seeded($projectRoot);
$templates = landing_builder_list_templates($projectRoot);
$templateKey = landing_builder_normalize_template_key('template_clean_01.html', $templates);
if ($templateKey === '') {
    return ['ok' => false, 'error' => 'No hay plantillas base en Medios/landings/templates.'];
}

try {
    $stmt = $pdo->prepare('
        INSERT INTO mod_landing_builder_pages (
            name, slug, template_key, status, logo_url, hero_title, hero_subtitle, hero_image_url,
            cta_button_text, cta_success_message, footer_text, blocks_json, created_by_user_id, updated_by_user_id
        ) VALUES (
            :name, :slug, :template_key, :status, :logo_url, :hero_title, :hero_subtitle, :hero_image_url,
            :cta_button_text, :cta_success_message, :footer_text, :blocks_json, :created_by_user_id, :updated_by_user_id
        )
    ');
    $stmt->execute([
        ':name' => 'Demo Captación',
        ':slug' => $slug,
        ':template_key' => $templateKey,
        ':status' => 'published',
        ':logo_url' => 'https://dummyimage.com/320x90/0f172a/ffffff&text=TU+LOGO',
        ':hero_title' => 'Convertimos tus visitas en oportunidades reales',
        ':hero_subtitle' => "Activa una landing en minutos y recibe solicitudes directas en tu CRM.\nSin dependencias externas y con trazabilidad por campaña.",
        ':hero_image_url' => 'https://images.unsplash.com/photo-1557804506-669a67965ba0?q=80&w=1600&auto=format&fit=crop',
        ':cta_button_text' => 'Quiero una demo',
        ':cta_success_message' => 'Gracias. Hemos recibido tu solicitud y te contactaremos hoy.',
        ':footer_text' => 'Demo Landing Builder · NEXGestión',
        ':blocks_json' => '[]',
        ':created_by_user_id' => $currentUserId > 0 ? $currentUserId : null,
        ':updated_by_user_id' => $currentUserId > 0 ? $currentUserId : null,
    ]);

    return ['ok' => true, 'message' => 'Landing demo creada y publicada: ' . $slug];
} catch (Throwable $e) {
    error_log('landing_builder create_demo_landing: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear la landing demo.'];
}
