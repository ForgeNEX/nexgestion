<?php

if (!($GLOBALS['pdo'] ?? null) instanceof PDO && !isset($pdo)) {
    require_once __DIR__ . '/../db.php';
}
if (!function_exists('app_path') || !function_exists('app_require_same_origin_for_public_write')) {
    require_once __DIR__ . '/../helpers.php';
}
require_once __DIR__ . '/../src/Security/CaptchaVerifier.php';
require_once __DIR__ . '/../src/Themes/ThemeResolver.php';
require_once __DIR__ . '/../src/Themes/ThemeSchema.php';
require_once __DIR__ . '/../src/Themes/ThemeValidator.php';
require_once __DIR__ . '/../src/Themes/ThemeCompiler.php';
require_once __DIR__ . '/../src/Themes/ThemeManager.php';
require_once __DIR__ . '/../src/Forms/lib.php';

use App\Security\CaptchaVerifier;
use App\Themes\ThemeManager;

formularios_ensure_schema($pdo);

if (!function_exists('formularios_public_business_data')) {
    function formularios_public_business_data(PDO $pdo): array
    {
        $keys = [
            'business_name',
            'business_email',
            'business_phone',
            'business_address',
            'business_website',
            'business_privacy_policy_url',
        ];
        $params = [];
        foreach ($keys as $index => $key) {
            $params[':k' . $index] = $key;
        }

        $data = [
            'business_name' => '',
            'business_email' => '',
            'business_phone' => '',
            'business_address' => '',
            'business_website' => '',
            'business_privacy_policy_url' => '',
        ];

        try {
            $stmt = $pdo->prepare('SELECT `key`, `value` FROM settings WHERE `key` IN (' . implode(', ', array_keys($params)) . ')');
            $stmt->execute($params);
            foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
                $key = (string) ($row['key'] ?? '');
                if ($key !== '' && array_key_exists($key, $data)) {
                    $data[$key] = trim((string) ($row['value'] ?? ''));
                }
            }
        } catch (Throwable) {
        }

        return $data;
    }
}

if (!function_exists('formularios_public_legal_notice')) {
    function formularios_public_legal_notice(array $businessData): array
    {
        $businessName = trim((string) ($businessData['business_name'] ?? ''));
        $policyUrl = '';
        foreach (['business_privacy_policy_url', 'business_website'] as $key) {
            $candidate = trim((string) ($businessData[$key] ?? ''));
            if ($candidate !== '') {
                $policyUrl = $candidate;
                break;
            }
        }

        if ($policyUrl !== '' && !preg_match('~^https?://~i', $policyUrl)) {
            $policyUrl = 'https://' . ltrim($policyUrl, '/');
        }

        return [
            'business_name' => $businessName !== '' ? $businessName : 'la empresa responsable',
            'policy_url' => $policyUrl,
            'article_label' => 'art. 6.1.a RGPD',
        ];
    }
}

if (!function_exists('formularios_public_theme_payload')) {
    function formularios_public_theme_payload(PDO $pdo): array
    {
        $slug = '';
        try {
            $stmt = $pdo->prepare('SELECT `key`, `value` FROM settings WHERE `key` IN (:k1, :k2, :k3)');
            $stmt->execute([
                ':k1' => 'public_theme_slug',
                ':k2' => 'theme_slug',
                ':k3' => 'tenant_theme_slug',
            ]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $map = [];
            foreach ($rows as $row) {
                $key = trim((string) ($row['key'] ?? ''));
                if ($key !== '') {
                    $map[$key] = trim((string) ($row['value'] ?? ''));
                }
            }
            foreach (['public_theme_slug', 'theme_slug', 'tenant_theme_slug'] as $candidateKey) {
                $candidate = trim((string) ($map[$candidateKey] ?? ''));
                if ($candidate !== '') {
                    $slug = $candidate;
                    break;
                }
            }
        } catch (Throwable) {
            $slug = '';
        }

        $manager = new ThemeManager(__DIR__ . '/../themes');
        $theme = $manager->resolveTheme($slug !== '' ? $slug : null);
        return [
            'theme' => $theme,
            'css' => $manager->compileThemeCss($theme),
            'fonts_href' => $manager->buildGoogleFontsHref($theme['tokens'] ?? []),
        ];
    }
}

if (!function_exists('formularios_public_field_dom_meta')) {
    function formularios_public_field_dom_meta(array $field): array
    {
        $type = strtolower(trim((string) ($field['type'] ?? 'text')));
        $name = trim((string) ($field['name'] ?? 'campo'));
        $label = strtolower(trim((string) ($field['label'] ?? '')));
        $id = 'fp_' . preg_replace('/[^a-z0-9\-_]+/i', '_', $name . '_' . ($field['id'] ?? 'field'));
        $autocomplete = 'off';
        $inputmode = null;

        if ($type === 'email' || str_contains($name, 'email') || str_contains($label, 'correo')) {
            $autocomplete = 'email';
            $inputmode = 'email';
        } elseif ($type === 'phone' || str_contains($name, 'telefono') || str_contains($label, 'teléfono') || str_contains($label, 'telefono')) {
            $autocomplete = 'tel';
            $inputmode = 'tel';
        } elseif ($type === 'date') {
            $autocomplete = 'bday';
        } elseif ($type === 'number') {
            $autocomplete = 'off';
            $inputmode = 'numeric';
        } elseif (str_contains($name, 'nombre') || str_contains($name, 'name') || str_contains($label, 'nombre')) {
            $autocomplete = 'name';
        } elseif (str_contains($name, 'direccion') || str_contains($label, 'dirección') || str_contains($label, 'direccion')) {
            $autocomplete = 'street-address';
        } elseif (str_contains($name, 'empresa') || str_contains($label, 'empresa')) {
            $autocomplete = 'organization';
        }

        return [
            'id' => $id,
            'autocomplete' => $autocomplete,
            'inputmode' => $inputmode,
        ];
    }
}

if (!function_exists('formularios_public_pages')) {
    function formularios_public_pages(array $schema): array
    {
        $pages = [];
        foreach ($schema as $field) {
            if (!is_array($field)) {
                continue;
            }
            $page = max(1, (int) ($field['page'] ?? 1));
            if (!isset($pages[$page])) {
                $pages[$page] = [];
            }
            $pages[$page][] = $field;
        }
        ksort($pages);
        return $pages;
    }
}

if (!function_exists('formularios_public_initial_page')) {
    function formularios_public_initial_page(array $schema, array $errors): int
    {
        if ($errors === []) {
            return 1;
        }
        foreach ($schema as $field) {
            if (!is_array($field)) {
                continue;
            }
            $name = (string) ($field['name'] ?? '');
            if ($name !== '' && array_key_exists($name, $errors)) {
                return max(1, (int) ($field['page'] ?? 1));
            }
        }
        if (array_key_exists('_captcha', $errors) || array_key_exists('_consent', $errors)) {
            $last = 1;
            foreach ($schema as $field) {
                if (is_array($field)) {
                    $last = max($last, (int) ($field['page'] ?? 1));
                }
            }
            return $last;
        }
        return 1;
    }
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($method, ['GET', 'POST'], true)) {
    http_response_code(405);
    echo 'Metodo HTTP no permitido.';
    exit;
}

$token = trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''));
$link = $token !== '' ? formularios_find_public_link($pdo, $token) : null;
if (!$link) {
    http_response_code(404);
    echo 'Enlace de formulario no encontrado.';
    exit;
}

if ((string) ($link['status'] ?? 'active') !== 'active') {
    http_response_code(403);
    echo 'Este enlace ya no está disponible.';
    exit;
}

$version = formularios_find_version($pdo, (int) ($link['form_version_id'] ?? 0));
$form = formularios_get_form($pdo, (int) ($link['form_id'] ?? 0));
if (!$version || !$form) {
    http_response_code(404);
    echo 'Formulario no disponible.';
    exit;
}

$schema = formularios_decode_schema((string) ($version['schema_json'] ?? '')) ?? [];
$errors = [];
$success = false;
$captchaConfig = CaptchaVerifier::resolveConfig($pdo);
$captchaEnabled = ($captchaConfig['provider'] ?? CaptchaVerifier::PROVIDER_NONE) === CaptchaVerifier::PROVIDER_TURNSTILE
    && (bool) ($captchaConfig['is_turnstile_ready'] ?? false);
$businessData = formularios_public_business_data($pdo);
$themePayload = formularios_public_theme_payload($pdo);
$publicTheme = is_array($themePayload['theme'] ?? null) ? $themePayload['theme'] : [];
$publicThemeCss = (string) ($themePayload['css'] ?? '');
$publicThemeFontsHref = (string) ($themePayload['fonts_href'] ?? app_path('assets/css/theme-fonts-local.css?v=1'));
$publicThemeSlug = (string) ($publicTheme['slug'] ?? 'default');
$publicThemeResolved = is_array($publicTheme['resolved'] ?? null) ? $publicTheme['resolved'] : [];
$publicThemeTokens = is_array($publicThemeResolved['tokens'] ?? null) ? $publicThemeResolved['tokens'] : [];
$publicThemeRecipes = is_array($publicThemeTokens['recipes'] ?? null) ? $publicThemeTokens['recipes'] : [];
$publicThemeIsNative = (string) ($publicThemeResolved['compatibility'] ?? '') === 'native';
$publicThemeRecipe = static function (string $surface, string $fallback) use ($publicThemeRecipes): string {
    return trim((string) ($publicThemeRecipes[$surface]['variant'] ?? $publicThemeRecipes[$surface] ?? $fallback));
};
$pages = formularios_public_pages($schema);
$totalPages = max(1, count($pages));
$legalNotice = formularios_public_legal_notice($businessData);

if ($method === 'POST') {
    app_require_same_origin_for_public_write('html');
    $captchaErrors = [];
    $consentErrors = [];
    if ($captchaEnabled) {
        $captchaToken = trim((string) ($_POST['cf-turnstile-response'] ?? ''));
        $captchaVerify = CaptchaVerifier::verifyTurnstile($captchaConfig, $captchaToken, CaptchaVerifier::clientIp());
        if (!($captchaVerify['ok'] ?? false)) {
            $captchaErrors['_captcha'] = (string) ($captchaVerify['error'] ?? 'Captcha inválido.');
        }
    }
    if (trim((string) ($_POST['privacy_consent'] ?? '')) !== '1') {
        $consentErrors['_consent'] = 'Debes aceptar el tratamiento de datos antes de enviar el formulario.';
    }
    [$answers, $fieldErrors] = formularios_validate_public_answers($schema, $_POST);
    $errors = array_merge($fieldErrors, $captchaErrors, $consentErrors);
    if ($errors === []) {
        formularios_store_submission($pdo, $link, $version, $schema, $answers);
        $success = true;
    }
}

$initialPage = formularios_public_initial_page($schema, $errors);
?>
<!DOCTYPE html>
<html lang="es" data-ds-v2="<?php echo $publicThemeIsNative ? '1' : '0'; ?>" data-ds-theme="<?php echo s($publicThemeSlug); ?>" data-ds-card="<?php echo s($publicThemeRecipe('card', 'outlined')); ?>" data-ds-form="<?php echo s($publicThemeRecipe('form', 'sectioned')); ?>" data-ds-overlay="<?php echo s($publicThemeRecipe('overlay', 'standard')); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars((string) ($form['name'] ?? 'Formulario')); ?></title>
    <link rel="stylesheet" href="<?php echo s($publicThemeFontsHref); ?>">
    <link rel="stylesheet" href="<?php echo app_asset_url('assets/css/compiled.css'); ?>">
    <link rel="stylesheet" href="<?php echo app_asset_url('assets/css/theme-runtime-v2.css'); ?>">
    <style>
        <?php echo $publicThemeCss; ?>

        :root {
            --fp-ink: var(--ds-semantic-content-primary, #0f172a);
            --fp-muted: var(--ds-semantic-content-secondary, #475569);
            --fp-line: color-mix(in srgb, var(--ds-semantic-border-default, #cbd5e1) 35%, transparent);
            --fp-soft: var(--ds-semantic-surface-canvas, #f8fafc);
            --fp-card: var(--ds-semantic-surface-card, #ffffff);
            --fp-accent: var(--ds-semantic-action-primary, #0f766e);
            --fp-accent-strong: var(--ds-semantic-action-focus, var(--ds-semantic-action-primary, #0f766e));
            --fp-accent-soft: color-mix(in srgb, var(--ds-semantic-action-primary, #0f766e) 14%, transparent);
            --fp-success: var(--ds-semantic-status-success, #067647);
            --fp-success-soft: color-mix(in srgb, var(--ds-semantic-status-success, #067647) 14%, white);
            --fp-danger: var(--ds-semantic-status-danger, #b42318);
            --fp-danger-soft: color-mix(in srgb, var(--ds-semantic-status-danger, #b42318) 14%, white);
            --fp-radius-lg: var(--ds-component-card-radius, 1.75rem);
            --fp-radius-md: var(--ds-primitive-rounded-md, 1rem);
            --fp-radius-sm: var(--ds-primitive-rounded-sm, .75rem);
            --fp-shadow: var(--ds-primitive-shadow-md, 0 20px 55px rgba(15, 23, 42, 0.08));
            --fp-font-body: var(--ds-primitive-typography-body-fontfamily, system-ui, sans-serif);
            --fp-font-display: var(--ds-primitive-typography-display-fontfamily, system-ui, sans-serif);
            --fp-font-label: var(--ds-primitive-typography-label-fontfamily, monospace);
        }

        html, body {
            min-height: 100%;
            overflow-x: hidden;
            overflow-y: auto;
        }

        body {
            color: var(--fp-ink);
            font-family: var(--fp-font-body), system-ui, sans-serif;
        }

        .fp-shell {
            position: relative;
            overflow-x: hidden;
            overflow-y: visible;
        }

        .fp-shell::before {
            content: "";
            position: fixed;
            inset: 0;
            background:
                radial-gradient(circle at top center, color-mix(in srgb, var(--fp-accent) 15%, transparent), transparent 32%),
                radial-gradient(circle at bottom left, color-mix(in srgb, var(--fp-ink) 8%, transparent), transparent 28%),
                linear-gradient(180deg, color-mix(in srgb, var(--fp-soft) 92%, white) 0%, color-mix(in srgb, var(--fp-soft) 84%, var(--fp-accent-soft)) 100%);
            pointer-events: none;
            z-index: 0;
        }

        .fp-wrap {
            position: relative;
            z-index: 1;
        }

        .fp-brand {
            position: relative;
            overflow: hidden;
            border: 1px solid var(--fp-line);
            background:
                linear-gradient(145deg, color-mix(in srgb, var(--fp-card) 96%, white), color-mix(in srgb, var(--fp-card) 88%, transparent)),
                linear-gradient(90deg, color-mix(in srgb, var(--fp-accent) 7%, transparent), color-mix(in srgb, var(--fp-ink) 2%, transparent));
            box-shadow: var(--fp-shadow);
        }

        .fp-brand::after {
            content: "";
            position: absolute;
            inset: auto -10% -42% auto;
            width: 16rem;
            height: 16rem;
            border-radius: 9999px;
            background: radial-gradient(circle, color-mix(in srgb, var(--fp-accent) 14%, transparent), transparent 68%);
            pointer-events: none;
        }

        .fp-kicker {
            letter-spacing: 0.24em;
            font-family: var(--fp-font-label), monospace;
        }

        .fp-business-name {
            line-height: 0.95;
            text-wrap: balance;
            font-family: var(--fp-font-display), system-ui, sans-serif;
        }

        .fp-meta-pill {
            border: 1px solid var(--fp-line);
            background: color-mix(in srgb, var(--fp-card) 78%, transparent);
            backdrop-filter: blur(8px);
            max-width: 100%;
            overflow-wrap: anywhere;
        }

        .fp-card {
            border: 1px solid var(--fp-line);
            box-shadow: var(--fp-shadow);
            background: color-mix(in srgb, var(--fp-card) 96%, white);
        }

        .fp-form {
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }

        .fp-field {
            display: flex;
            flex-direction: column;
            gap: .5rem;
            min-width: 0;
        }

        .fp-label {
            display: block;
            color: var(--fp-ink);
            font-weight: 700;
            font-size: .95rem;
        }

        .fp-label-required {
            color: var(--fp-danger);
        }

        .fp-input,
        .fp-textarea,
        .fp-select {
            width: 100%;
            min-width: 0;
            border: 1px solid var(--fp-line);
            border-radius: 1rem;
            background: color-mix(in srgb, var(--fp-soft) 54%, white);
            color: var(--fp-ink);
            padding: .95rem 1rem;
            font-size: .95rem;
            line-height: 1.45;
            outline: none;
            transition: border-color .18s ease, box-shadow .18s ease, background-color .18s ease;
        }

        .fp-input:focus,
        .fp-textarea:focus,
        .fp-select:focus {
            border-color: var(--fp-accent-strong);
            box-shadow: 0 0 0 4px color-mix(in srgb, var(--fp-accent) 16%, transparent);
            background: color-mix(in srgb, var(--fp-card) 92%, white);
        }

        .fp-input.is-error,
        .fp-textarea.is-error,
        .fp-select.is-error {
            border-color: color-mix(in srgb, var(--fp-danger) 65%, white);
            box-shadow: 0 0 0 4px color-mix(in srgb, var(--fp-danger) 10%, transparent);
        }

        .fp-inline-options {
            display: grid;
            grid-template-columns: 1fr;
            gap: .75rem;
        }

        .fp-inline-options.is-error .fp-option {
            border-color: color-mix(in srgb, var(--fp-danger) 65%, white);
            box-shadow: 0 0 0 4px color-mix(in srgb, var(--fp-danger) 8%, transparent);
        }

        .fp-option {
            display: flex;
            align-items: flex-start;
            gap: .75rem;
            border: 1px solid var(--fp-line);
            border-radius: 1rem;
            background: color-mix(in srgb, var(--fp-card) 94%, white);
            padding: .9rem 1rem;
            color: var(--fp-ink);
            font-size: .95rem;
            line-height: 1.4;
            overflow-wrap: anywhere;
        }

        .fp-option input {
            margin-top: .15rem;
            accent-color: var(--fp-accent);
            flex: 0 0 auto;
        }

        .fp-info {
            border: 1px solid color-mix(in srgb, var(--fp-accent) 22%, white);
            background: color-mix(in srgb, var(--fp-accent) 10%, white);
            color: color-mix(in srgb, var(--fp-accent) 72%, var(--fp-ink));
        }

        .fp-divider-title {
            color: var(--fp-ink);
            font-family: var(--fp-font-display), system-ui, sans-serif;
        }

        .fp-help {
            color: var(--fp-muted);
            font-size: .76rem;
            line-height: 1.45;
        }

        .fp-error {
            color: var(--fp-danger);
            font-size: .76rem;
            font-weight: 700;
            line-height: 1.45;
        }

        .fp-submit {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: .6rem;
            width: 100%;
            border: 1px solid color-mix(in srgb, var(--fp-accent) 72%, black);
            border-radius: 1rem;
            background: linear-gradient(135deg, color-mix(in srgb, var(--fp-accent) 88%, black), var(--fp-accent));
            color: var(--ds-semantic-content-inverse, #fff);
            padding: 1rem 1.2rem;
            font-family: var(--fp-font-display), system-ui, sans-serif;
            font-size: .95rem;
            font-weight: 700;
            letter-spacing: .01em;
            transition: transform .18s ease, box-shadow .18s ease, filter .18s ease;
            box-shadow: 0 16px 35px color-mix(in srgb, var(--fp-accent) 22%, transparent);
        }

        .fp-submit:hover {
            filter: brightness(1.03);
            transform: translateY(-1px);
        }

        .fp-submit:active {
            transform: translateY(0);
        }

        .fp-success-card {
            border: 1px solid color-mix(in srgb, var(--fp-success) 26%, white);
            background: var(--fp-success-soft);
        }

        .fp-stepper {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(96px, 1fr));
            gap: .75rem;
        }

        .fp-step {
            border: 1px solid var(--fp-line);
            border-radius: 1rem;
            background: color-mix(in srgb, var(--fp-card) 92%, white);
            padding: .85rem .9rem;
            text-align: left;
        }

        .fp-step.is-active {
            border-color: color-mix(in srgb, var(--fp-accent) 50%, white);
            background: color-mix(in srgb, var(--fp-accent) 10%, white);
            box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--fp-accent) 12%, transparent);
        }

        .fp-step-index {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 1.75rem;
            height: 1.75rem;
            border-radius: 9999px;
            background: color-mix(in srgb, var(--fp-accent) 12%, white);
            color: var(--fp-accent);
            font-family: var(--fp-font-label), monospace;
            font-size: .72rem;
            font-weight: 700;
        }

        .fp-step-title {
            color: var(--fp-ink);
            font-size: .82rem;
            font-weight: 700;
            margin-top: .55rem;
        }

        .fp-step-copy {
            color: var(--fp-muted);
            font-size: .72rem;
            margin-top: .2rem;
        }

        .fp-page {
            display: none;
            gap: 1.5rem;
        }

        .fp-page.is-active {
            display: flex;
            flex-direction: column;
        }

        .fp-page-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            border: 1px solid var(--fp-line);
            border-radius: 1rem;
            background: color-mix(in srgb, var(--fp-soft) 52%, white);
            padding: 1rem 1rem;
        }

        .fp-page-title {
            color: var(--fp-ink);
            font-family: var(--fp-font-display), system-ui, sans-serif;
            font-size: 1.1rem;
            font-weight: 700;
        }

        .fp-page-copy {
            color: var(--fp-muted);
            font-size: .82rem;
            margin-top: .2rem;
        }

        .fp-page-counter {
            color: var(--fp-accent);
            font-family: var(--fp-font-label), monospace;
            font-size: .72rem;
            font-weight: 700;
            letter-spacing: .08em;
            text-transform: uppercase;
        }

        .fp-actions {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: .75rem;
            flex-wrap: wrap;
        }

        .fp-button-secondary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: .55rem;
            min-width: 8rem;
            border: 1px solid var(--fp-line);
            border-radius: 1rem;
            background: color-mix(in srgb, var(--fp-card) 92%, white);
            color: var(--fp-ink);
            padding: .95rem 1.15rem;
            font-size: .92rem;
            font-weight: 700;
        }

        .fp-actions-spacer {
            flex: 1 1 auto;
        }

        .fp-turnstile {
            overflow-x: auto;
        }

        .fp-legal-box {
            border: 1px solid color-mix(in srgb, var(--fp-accent) 18%, white);
            border-radius: 1.25rem;
            background: color-mix(in srgb, var(--fp-soft) 70%, white);
            padding: 1rem 1rem 1.1rem;
        }

        .fp-consent-option {
            align-items: flex-start;
            gap: .85rem;
            border-radius: 1rem;
            border: 1px solid var(--fp-line);
            background: color-mix(in srgb, var(--fp-card) 94%, white);
            padding: 1rem;
        }

        .fp-consent-option input {
            margin-top: .18rem;
            flex: 0 0 auto;
            accent-color: var(--fp-accent);
        }

        .fp-consent-option.is-error {
            border-color: color-mix(in srgb, var(--fp-danger) 65%, white);
            box-shadow: 0 0 0 4px color-mix(in srgb, var(--fp-danger) 10%, transparent);
        }

        .fp-legal-link {
            color: var(--fp-accent-strong);
            font-weight: 700;
            text-decoration: underline;
            text-decoration-thickness: 1.5px;
            text-underline-offset: 3px;
        }

        .fp-card-header {
            background: linear-gradient(180deg, color-mix(in srgb, var(--fp-card) 94%, white), color-mix(in srgb, var(--fp-card) 100%, transparent));
        }

        @media (min-width: 640px) {
            .fp-inline-options {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 767px) {
            .fp-wrap {
                max-width: 100%;
            }

            .fp-brand,
            .fp-card {
                border-radius: 1.5rem;
            }

            .fp-business-name {
                font-size: clamp(2.1rem, 11vw, 3.5rem);
            }

            .fp-card-header,
            .fp-form-wrap,
            .fp-success-wrap {
                padding-left: 1.25rem !important;
                padding-right: 1.25rem !important;
            }

            .fp-card-header {
                padding-top: 1.5rem !important;
                padding-bottom: 1.5rem !important;
            }

            .fp-form-wrap,
            .fp-success-wrap {
                padding-top: 1.5rem !important;
                padding-bottom: 1.5rem !important;
            }

            .fp-meta-pill {
                width: 100%;
                justify-content: center;
                border-radius: 1rem;
            }

            .fp-page-head,
            .fp-actions {
                flex-direction: column;
                align-items: stretch;
            }

            .fp-button-secondary,
            .fp-submit {
                width: 100%;
            }
        }
    </style>
</head>
<body data-ds-component="public-form" class="fp-shell min-h-screen py-6 md:py-12 px-3 md:px-4" data-public-theme="<?php echo s($publicThemeSlug); ?>">
    <div class="fp-wrap max-w-4xl mx-auto">
        <div class="fp-brand rounded-[2rem] p-6 md:p-8 mb-8">
            <div class="flex flex-col items-center text-center">
                <div class="inline-flex items-center justify-center rounded-full border border-[var(--fp-line)] bg-white/90 px-5 py-4 shadow-sm">
                    <img src="<?php echo s(app_path('assets/logo.svg')); ?>" alt="Logo CRM" class="h-14 md:h-16 w-auto">
                </div>
                <p class="fp-kicker mt-5 text-[10px] md:text-xs font-bold uppercase text-[var(--fp-muted)]">Datos del negocio</p>
                <?php if (($businessData['business_name'] ?? '') !== ''): ?>
                    <h1 class="fp-business-name mt-3 text-4xl md:text-6xl font-black tracking-tight text-[var(--fp-ink)]"><?php echo s($businessData['business_name']); ?></h1>
                <?php endif; ?>
                <div class="mt-5 flex flex-wrap items-center justify-center gap-3">
                    <?php if (($businessData['business_address'] ?? '') !== ''): ?>
                        <span class="fp-meta-pill inline-flex rounded-full px-4 py-2 text-sm md:text-base font-bold text-[var(--fp-ink)]"><?php echo s($businessData['business_address']); ?></span>
                    <?php endif; ?>
                    <?php if (($businessData['business_email'] ?? '') !== ''): ?>
                        <span class="fp-meta-pill inline-flex rounded-full px-4 py-2 text-sm md:text-base font-bold text-[var(--fp-ink)]"><?php echo s($businessData['business_email']); ?></span>
                    <?php endif; ?>
                    <?php if (($businessData['business_phone'] ?? '') !== ''): ?>
                        <span class="fp-meta-pill inline-flex rounded-full px-4 py-2 text-sm md:text-base font-bold text-[var(--fp-ink)]"><?php echo s($businessData['business_phone']); ?></span>
                    <?php endif; ?>
                </div>
                <div class="mt-6 max-w-2xl">
                    <p class="text-sm md:text-base text-[var(--fp-muted)]">Completa el formulario y tu envío quedará registrado directamente en el CRM del negocio.</p>
                    <p class="text-sm md:text-base text-[var(--fp-muted)] mt-3">Los datos facilitados serán gestionados por <strong><?php echo s((string) ($legalNotice['business_name'] ?? 'la empresa responsable')); ?></strong> como responsable del tratamiento, no por NexGestion ni por ForgeNEX.</p>
                </div>
            </div>
        </div>

        <div class="fp-card rounded-[2rem] bg-white overflow-hidden">
            <div class="fp-card-header px-8 py-8 border-b border-[var(--fp-line)]">
                <p class="label-mono text-[10px] text-[var(--fp-muted)] uppercase">Formulario público</p>
                <h1 class="text-3xl font-bold text-[var(--fp-ink)] mt-2"><?php echo htmlspecialchars((string) ($form['name'] ?? 'Formulario')); ?></h1>
                <?php if ((string) ($form['description'] ?? '') !== ''): ?>
                    <p class="text-sm text-[var(--fp-muted)] mt-3"><?php echo nl2br(htmlspecialchars((string) $form['description'])); ?></p>
                <?php endif; ?>
            </div>

            <?php if ($success): ?>
                <div class="fp-success-wrap px-8 py-12">
                    <div class="fp-success-card rounded-2xl px-6 py-8 text-center">
                        <h2 class="text-2xl font-bold text-[var(--fp-success)]">Formulario enviado</h2>
                        <p class="text-sm text-[var(--fp-success)] mt-3">Hemos recibido tu respuesta correctamente. Gracias.</p>
                    </div>
                </div>
            <?php else: ?>
                <form method="POST" class="fp-form fp-form-wrap px-8 py-8" autocomplete="on" data-form-wizard="1" data-initial-page="<?php echo (int) $initialPage; ?>" novalidate>
                    <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>" autocomplete="off">
                    <?php if ($totalPages > 1): ?>
                        <div class="fp-stepper" aria-label="Pasos del formulario">
                            <?php foreach (array_values($pages) as $pageIndex => $pageFields): ?>
                                <div class="fp-step<?php echo ($pageIndex + 1) === $initialPage ? ' is-active' : ''; ?>" data-step-indicator="<?php echo $pageIndex + 1; ?>">
                                    <span class="fp-step-index"><?php echo $pageIndex + 1; ?></span>
                                    <p class="fp-step-title">Paso <?php echo $pageIndex + 1; ?></p>
                                    <p class="fp-step-copy"><?php echo count(array_filter($pageFields, static fn(array $field): bool => formularios_is_question_field((string) ($field['type'] ?? 'text')))); ?> preguntas</p>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php foreach ($pages as $pageNumber => $pageFields): ?>
                        <section class="fp-page<?php echo $pageNumber === $initialPage ? ' is-active' : ''; ?>" data-form-page="<?php echo (int) $pageNumber; ?>">
                            <?php if ($totalPages > 1): ?>
                                <div class="fp-page-head">
                                    <div>
                                        <p class="fp-page-title">Paso <?php echo (int) $pageNumber; ?></p>
                                        <p class="fp-page-copy">Completa este bloque antes de pasar al siguiente.</p>
                                    </div>
                                    <span class="fp-page-counter"><?php echo (int) $pageNumber; ?> / <?php echo (int) $totalPages; ?></span>
                                </div>
                            <?php endif; ?>

                            <?php foreach ($pageFields as $field): ?>
                                <?php
                                $type = (string) ($field['type'] ?? 'text');
                                $name = (string) ($field['name'] ?? '');
                                if ($type === 'info') {
                                    echo '<div class="fp-info rounded-2xl px-5 py-4 text-sm">' . nl2br(htmlspecialchars((string) ($field['content'] ?? ''))) . '</div>';
                                    continue;
                                }
                                if ($type === 'divider') {
                                    echo '<div class="pt-2"><p class="fp-divider-title text-lg font-semibold mb-2">' . htmlspecialchars((string) ($field['label'] ?? 'Sección')) . '</p><div class="h-px bg-[var(--fp-line)]"></div></div>';
                                    continue;
                                }
                                $value = $_POST[$name] ?? '';
                                $error = $errors[$name] ?? '';
                                $domMeta = formularios_public_field_dom_meta($field);
                                $fieldId = (string) ($domMeta['id'] ?? ('fp_' . $name));
                                $autocomplete = (string) ($domMeta['autocomplete'] ?? 'off');
                                $inputmode = $domMeta['inputmode'] ?? null;
                                ?>
                                <div class="fp-field" data-field-name="<?php echo htmlspecialchars($name); ?>">
                                    <label class="fp-label" for="<?php echo htmlspecialchars($fieldId); ?>">
                                        <?php echo htmlspecialchars((string) ($field['label'] ?? 'Campo')); ?>
                                        <?php if (!empty($field['required'])): ?><span class="fp-label-required">*</span><?php endif; ?>
                                    </label>
                                    <?php if ($type === 'textarea'): ?>
                                        <textarea id="<?php echo htmlspecialchars($fieldId); ?>" name="<?php echo htmlspecialchars($name); ?>" rows="4" autocomplete="<?php echo htmlspecialchars($autocomplete); ?>"<?php echo !empty($field['required']) ? ' required' : ''; ?> class="fp-textarea<?php echo $error !== '' ? ' is-error' : ''; ?>" placeholder="<?php echo htmlspecialchars((string) ($field['placeholder'] ?? '')); ?>"><?php echo htmlspecialchars((string) $value); ?></textarea>
                                    <?php elseif ($type === 'select'): ?>
                                        <select id="<?php echo htmlspecialchars($fieldId); ?>" name="<?php echo htmlspecialchars($name); ?>" autocomplete="<?php echo htmlspecialchars($autocomplete); ?>"<?php echo !empty($field['required']) ? ' required' : ''; ?> class="fp-select<?php echo $error !== '' ? ' is-error' : ''; ?>">
                                            <option value=""><?php echo htmlspecialchars((string) (($field['placeholder'] ?? '') !== '' ? $field['placeholder'] : 'Selecciona una opción')); ?></option>
                                            <?php foreach (($field['options'] ?? []) as $option): ?>
                                                <option value="<?php echo htmlspecialchars((string) $option); ?>" <?php echo (string) $value === (string) $option ? 'selected' : ''; ?>><?php echo htmlspecialchars((string) $option); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php elseif ($type === 'radio' || $type === 'checkbox'): ?>
                                        <div class="fp-inline-options" data-choice-group="1" data-choice-type="<?php echo htmlspecialchars($type); ?>" data-choice-required="<?php echo !empty($field['required']) ? '1' : '0'; ?>" data-choice-name="<?php echo htmlspecialchars($name); ?>">
                                            <?php foreach (($field['options'] ?? []) as $optionIndex => $option): ?>
                                                <?php $optionId = $fieldId . '_' . $optionIndex; ?>
                                                <label class="fp-option" for="<?php echo htmlspecialchars($optionId); ?>">
                                                    <input id="<?php echo htmlspecialchars($optionId); ?>" type="<?php echo $type; ?>" name="<?php echo htmlspecialchars($name . ($type === 'checkbox' ? '[]' : '')); ?>" value="<?php echo htmlspecialchars((string) $option); ?>" autocomplete="off" <?php echo ($type === 'checkbox' && is_array($value) && in_array((string) $option, $value, true)) || ($type === 'radio' && (string) $value === (string) $option) ? 'checked' : ''; ?>>
                                                    <span><?php echo htmlspecialchars((string) $option); ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else: ?>
                                        <input id="<?php echo htmlspecialchars($fieldId); ?>" type="<?php echo htmlspecialchars($type === 'phone' ? 'text' : $type); ?>" name="<?php echo htmlspecialchars($name); ?>" value="<?php echo htmlspecialchars(is_array($value) ? '' : (string) $value); ?>" placeholder="<?php echo htmlspecialchars((string) ($field['placeholder'] ?? '')); ?>" autocomplete="<?php echo htmlspecialchars($autocomplete); ?>"<?php echo !empty($field['required']) ? ' required' : ''; ?><?php echo is_string($inputmode) && $inputmode !== '' ? ' inputmode="' . htmlspecialchars($inputmode) . '"' : ''; ?> class="fp-input<?php echo $error !== '' ? ' is-error' : ''; ?>">
                                    <?php endif; ?>
                                    <?php if ((string) ($field['help_text'] ?? '') !== ''): ?>
                                        <p class="fp-help"><?php echo htmlspecialchars((string) $field['help_text']); ?></p>
                                    <?php endif; ?>
                                    <?php if ($error !== ''): ?>
                                        <p class="fp-error"><?php echo htmlspecialchars($error); ?></p>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>

                            <?php if ($captchaEnabled && $pageNumber === $totalPages): ?>
                                <div class="fp-field">
                                    <div class="fp-turnstile">
                                        <?php echo CaptchaVerifier::renderWidget($captchaConfig); ?>
                                    </div>
                                    <?php if (($errors['_captcha'] ?? '') !== ''): ?>
                                        <p class="fp-error"><?php echo htmlspecialchars((string) $errors['_captcha']); ?></p>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <?php if ($pageNumber === $totalPages): ?>
                                <div class="fp-field">
                                    <div class="fp-legal-box">
                                        <p class="text-sm font-semibold text-[var(--fp-ink)]">Protección de datos</p>
                                        <p class="fp-help mt-2">El envío de este formulario requiere tu consentimiento expreso para que <strong><?php echo s((string) ($legalNotice['business_name'] ?? 'la empresa responsable')); ?></strong> trate los datos aportados y los almacene en su CRM. NexGestion y ForgeNEX no actúan como responsables de estos datos.</p>
                                        <label class="fp-option fp-consent-option mt-4<?php echo ($errors['_consent'] ?? '') !== '' ? ' is-error' : ''; ?>" for="fp_privacy_consent">
                                            <input id="fp_privacy_consent" type="checkbox" name="privacy_consent" value="1" required <?php echo (string) ($_POST['privacy_consent'] ?? '') === '1' ? 'checked' : ''; ?>>
                                            <span>
                                                Acepto que mis datos sean tratados según <strong><?php echo s((string) ($legalNotice['article_label'] ?? 'art. 6.1.a RGPD')); ?></strong>
                                                <?php if ((string) ($legalNotice['policy_url'] ?? '') !== ''): ?>
                                                    y la
                                                    <a class="fp-legal-link" href="<?php echo s((string) $legalNotice['policy_url']); ?>" target="_blank" rel="noopener noreferrer">política de privacidad y almacenamiento de datos</a>
                                                <?php else: ?>
                                                    y la política de privacidad de la empresa responsable
                                                <?php endif; ?>.
                                            </span>
                                        </label>
                                        <?php if (($errors['_consent'] ?? '') !== ''): ?>
                                            <p class="fp-error mt-3"><?php echo htmlspecialchars((string) $errors['_consent']); ?></p>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </section>
                    <?php endforeach; ?>

                    <div class="fp-actions pt-2">
                        <?php if ($totalPages > 1): ?>
                            <button type="button" class="fp-button-secondary" data-wizard-back disabled>Atrás</button>
                            <span class="fp-actions-spacer"></span>
                            <button type="button" class="fp-button-secondary" data-wizard-next>Siguiente</button>
                        <?php endif; ?>
                        <button type="submit" class="fp-submit<?php echo $totalPages > 1 && $initialPage !== $totalPages ? ' hidden' : ''; ?>" data-wizard-submit style="color: var(--ds-semantic-content-inverse, #fff);">
                            Enviar formulario
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
    <script>
        (function () {
            const form = document.querySelector('[data-form-wizard="1"]');
            if (!form) {
                return;
            }

            const pages = Array.from(form.querySelectorAll('[data-form-page]'));
            if (!pages.length) {
                return;
            }

            const stepIndicators = Array.from(form.querySelectorAll('[data-step-indicator]'));
            const backButton = form.querySelector('[data-wizard-back]');
            const nextButton = form.querySelector('[data-wizard-next]');
            const submitButton = form.querySelector('[data-wizard-submit]');
            const card = document.querySelector('.fp-card');
            let currentPage = Math.min(
                pages.length,
                Math.max(1, Number(form.dataset.initialPage || 1))
            );

            function clearClientError(scope) {
                scope.querySelectorAll('[data-client-error="1"]').forEach(function (node) {
                    node.remove();
                });
            }

            function addClientError(container, message) {
                clearClientError(container);
                const error = document.createElement('p');
                error.className = 'fp-error';
                error.dataset.clientError = '1';
                error.textContent = message;
                container.appendChild(error);
            }

            function resetPageErrors(page) {
                page.querySelectorAll('.is-error').forEach(function (node) {
                    node.classList.remove('is-error');
                });
                clearClientError(page);
            }

            function validateChoiceGroups(page) {
                const groups = Array.from(page.querySelectorAll('[data-choice-group="1"]'));
                for (const group of groups) {
                    if ((group.dataset.choiceRequired || '0') !== '1') {
                        continue;
                    }

                    const inputs = Array.from(group.querySelectorAll('input'));
                    const checked = inputs.some(function (input) {
                        return input.checked;
                    });

                    if (!checked) {
                        group.classList.add('is-error');
                        addClientError(group.parentElement || group, 'Selecciona al menos una opción para continuar.');
                        if (inputs[0]) {
                            inputs[0].focus();
                        }
                        return false;
                    }

                    group.classList.remove('is-error');
                    clearClientError(group.parentElement || group);
                }

                return true;
            }

            function validatePage(pageNumber) {
                const page = pages[pageNumber - 1];
                if (!page) {
                    return true;
                }

                resetPageErrors(page);

                const fields = Array.from(page.querySelectorAll('input[required], select[required], textarea[required]'));
                for (const field of fields) {
                    if (field.disabled || field.closest('[data-choice-group="1"]')) {
                        continue;
                    }
                    if (!field.checkValidity()) {
                        field.classList.add('is-error');
                        field.reportValidity();
                        field.focus();
                        return false;
                    }
                    field.classList.remove('is-error');
                }

                return validateChoiceGroups(page);
            }

            function syncActions() {
                if (backButton) {
                    backButton.disabled = currentPage <= 1;
                }

                if (nextButton) {
                    const isLast = currentPage >= pages.length;
                    nextButton.classList.toggle('hidden', isLast);
                    nextButton.disabled = isLast;
                }

                if (submitButton) {
                    const isLast = currentPage >= pages.length;
                    submitButton.classList.toggle('hidden', !isLast);
                    submitButton.disabled = !isLast;
                }
            }

            function syncIndicators() {
                stepIndicators.forEach(function (indicator) {
                    const page = Number(indicator.dataset.stepIndicator || 0);
                    indicator.classList.toggle('is-active', page === currentPage);
                });
            }

            function showPage(pageNumber, shouldScroll) {
                currentPage = Math.min(pages.length, Math.max(1, pageNumber));
                pages.forEach(function (page, index) {
                    const isActive = index === currentPage - 1;
                    page.classList.toggle('is-active', isActive);
                    page.setAttribute('aria-hidden', isActive ? 'false' : 'true');
                });
                syncIndicators();
                syncActions();

                if (shouldScroll !== false && card) {
                    card.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            }

            if (backButton) {
                backButton.addEventListener('click', function () {
                    showPage(currentPage - 1, true);
                });
            }

            if (nextButton) {
                nextButton.addEventListener('click', function () {
                    if (!validatePage(currentPage)) {
                        return;
                    }
                    showPage(currentPage + 1, true);
                });
            }

            form.addEventListener('submit', function (event) {
                if (!validatePage(currentPage)) {
                    event.preventDefault();
                    return;
                }
                if (currentPage < pages.length) {
                    event.preventDefault();
                    showPage(currentPage + 1, true);
                }
            });

            form.addEventListener('input', function (event) {
                const target = event.target;
                if (!(target instanceof HTMLElement)) {
                    return;
                }
                if (target.classList.contains('is-error')) {
                    target.classList.remove('is-error');
                }
                const field = target.closest('.fp-field');
                if (field) {
                    clearClientError(field);
                }
            });

            form.addEventListener('change', function (event) {
                const target = event.target;
                if (!(target instanceof HTMLElement)) {
                    return;
                }
                const group = target.closest('[data-choice-group="1"]');
                if (group) {
                    group.classList.remove('is-error');
                    clearClientError(group.parentElement || group);
                }
            });

            showPage(currentPage, false);
        })();
    </script>
</body>
</html>
