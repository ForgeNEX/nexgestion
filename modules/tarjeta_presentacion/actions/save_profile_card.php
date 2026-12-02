<?php
require_once __DIR__ . '/_guard.php';
$guard = tarjeta_presentacion_action_bootstrap(__FILE__, ['tarjeta_presentacion_profile.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';

$userId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
if ($userId <= 0) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Sesion invalida.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$displayName = trim((string) ($_POST['display_name'] ?? ''));
if ($displayName === '') {
    $displayName = trim((string) ($_SESSION['user_name'] ?? ''));
}
if ($displayName === '') {
    $displayName = 'Mi tarjeta';
}

$slugInput = trim((string) ($_POST['slug'] ?? ''));
$slug = tp_slugify($slugInput !== '' ? $slugInput : $displayName . '-' . $userId);
$headline = trim((string) ($_POST['headline'] ?? ''));
$bio = trim((string) ($_POST['bio'] ?? ''));
$companyName = trim((string) ($_POST['company_name'] ?? ''));
$contactPhone = trim((string) ($_POST['contact_phone'] ?? ''));
$contactWhatsapp = trim((string) ($_POST['contact_whatsapp'] ?? ''));
$contactEmail = trim((string) ($_POST['contact_email'] ?? ''));
$bookingUrl = trim((string) ($_POST['booking_url'] ?? ''));
$websiteUrl = trim((string) ($_POST['website_url'] ?? ''));
$linkedinUrl = trim((string) ($_POST['linkedin_url'] ?? ''));
$instagramUrl = trim((string) ($_POST['instagram_url'] ?? ''));
$theme = strtolower(trim((string) ($_POST['theme'] ?? 'ocean')));
$allowedThemes = ['ocean', 'forest', 'sunset', 'night'];
if (!in_array($theme, $allowedThemes, true)) {
    $theme = 'ocean';
}
$isPublic = ((int) ($_POST['is_public'] ?? 1)) === 1 ? 1 : 0;

$customLinks = [];
$titles = $_POST['custom_link_title'] ?? [];
$urls = $_POST['custom_link_url'] ?? [];
if (is_array($titles) && is_array($urls)) {
    $n = min(count($titles), count($urls), 8);
    for ($i = 0; $i < $n; $i++) {
        $t = trim((string) ($titles[$i] ?? ''));
        $u = trim((string) ($urls[$i] ?? ''));
        if ($t === '' || $u === '') {
            continue;
        }
        $customLinks[] = ['title' => $t, 'url' => $u];
    }
}
$customLinksJson = json_encode($customLinks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

$avatarPath = tp_upload_image($_FILES['avatar_file'] ?? [], 'avatar_' . $userId);
$bannerPath = tp_upload_image($_FILES['banner_file'] ?? [], 'banner_' . $userId);

try {
    try {
        $ensureAlias = $pdo->prepare("
            INSERT INTO public_route_aliases (
                module_slug, endpoint_id, title, target_file, methods, alias_path, is_enabled, is_iframe_enabled, iframe_height, created_at, updated_at
            )
            SELECT
                'tarjeta_presentacion', 'public_card', 'Tarjeta publica', 'public/card.php', 'GET', 'tarjeta', 1, 1, 920, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
            WHERE NOT EXISTS (
                SELECT 1 FROM public_route_aliases
                WHERE module_slug = 'tarjeta_presentacion' AND endpoint_id = 'public_card'
            )
              AND NOT EXISTS (
                SELECT 1 FROM public_route_aliases
                WHERE alias_path = 'tarjeta'
            )
        ");
        $ensureAlias->execute();
    } catch (Throwable $e) {
    }

    $existingStmt = $pdo->prepare("SELECT id, avatar_path, banner_path FROM mod_tarjeta_presentacion_cards WHERE user_id = ? LIMIT 1");
    $existingStmt->execute([$userId]);
    $existing = $existingStmt->fetch(PDO::FETCH_ASSOC) ?: null;

    if (!$avatarPath && $existing) {
        $avatarPath = (string) ($existing['avatar_path'] ?? '');
    }
    if (!$bannerPath && $existing) {
        $bannerPath = (string) ($existing['banner_path'] ?? '');
    }

    if ($existing) {
        $stmt = $pdo->prepare("
            UPDATE mod_tarjeta_presentacion_cards
            SET slug = :slug,
                display_name = :display_name,
                headline = :headline,
                bio = :bio,
                company_name = :company_name,
                contact_phone = :contact_phone,
                contact_whatsapp = :contact_whatsapp,
                contact_email = :contact_email,
                booking_url = :booking_url,
                website_url = :website_url,
                linkedin_url = :linkedin_url,
                instagram_url = :instagram_url,
                custom_links_json = :custom_links_json,
                avatar_path = :avatar_path,
                banner_path = :banner_path,
                theme = :theme,
                is_public = :is_public,
                updated_at = CURRENT_TIMESTAMP
            WHERE user_id = :user_id
        ");
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO mod_tarjeta_presentacion_cards (
                user_id, slug, display_name, headline, bio, company_name,
                contact_phone, contact_whatsapp, contact_email, booking_url, website_url,
                linkedin_url, instagram_url, custom_links_json, avatar_path, banner_path, theme, is_public
            ) VALUES (
                :user_id, :slug, :display_name, :headline, :bio, :company_name,
                :contact_phone, :contact_whatsapp, :contact_email, :booking_url, :website_url,
                :linkedin_url, :instagram_url, :custom_links_json, :avatar_path, :banner_path, :theme, :is_public
            )
        ");
    }

    $stmt->execute([
        ':user_id' => $userId,
        ':slug' => $slug,
        ':display_name' => $displayName,
        ':headline' => $headline !== '' ? $headline : null,
        ':bio' => $bio !== '' ? $bio : null,
        ':company_name' => $companyName !== '' ? $companyName : null,
        ':contact_phone' => $contactPhone !== '' ? $contactPhone : null,
        ':contact_whatsapp' => $contactWhatsapp !== '' ? $contactWhatsapp : null,
        ':contact_email' => $contactEmail !== '' ? $contactEmail : null,
        ':booking_url' => $bookingUrl !== '' ? $bookingUrl : null,
        ':website_url' => $websiteUrl !== '' ? $websiteUrl : null,
        ':linkedin_url' => $linkedinUrl !== '' ? $linkedinUrl : null,
        ':instagram_url' => $instagramUrl !== '' ? $instagramUrl : null,
        ':custom_links_json' => $customLinksJson,
        ':avatar_path' => $avatarPath !== '' ? $avatarPath : null,
        ':banner_path' => $bannerPath !== '' ? $bannerPath : null,
        ':theme' => $theme,
        ':is_public' => $isPublic,
    ]);

    $publicUrl = tp_resolve_public_card_url($pdo, $slug);
    $qrUrl = tp_qr_url($publicUrl);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(
        ['ok' => true, 'error' => null, 'public_url' => $publicUrl, 'qr_url' => $qrUrl, 'slug' => $slug],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
} catch (Throwable $e) {
    $msg = strtolower((string) $e->getMessage());
    $friendly = str_contains($msg, 'uq_mod_tp_slug') || str_contains($msg, 'unique')
        ? 'El slug ya existe. Cambia el alias publico.'
        : 'No se pudo guardar la tarjeta.';
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => $friendly], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
