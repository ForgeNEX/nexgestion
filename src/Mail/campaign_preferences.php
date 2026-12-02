<?php
/**
 * Centro de preferencias de campañas y helpers de cumplimiento.
 */

require_once __DIR__ . '/campaign_suppression.php';
require_once __DIR__ . '/campaign_mailer.php';

function campaign_preferences_base_url(PDO $pdo): ?string
{
    $env = trim((string) app_env('CRM_PUBLIC_BASE_URL', ''));
    if ($env !== '') {
        if (filter_var($env, FILTER_VALIDATE_URL)) {
            return rtrim($env, '/');
        }
    }

    try {
        $stmt = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = 'crm_public_base_url' LIMIT 1");
        $stmt->execute();
        $setting = trim((string) ($stmt->fetchColumn() ?: ''));
        if ($setting !== '') {
            if (!str_starts_with(strtolower($setting), 'http://') && !str_starts_with(strtolower($setting), 'https://')) {
                $setting = 'https://' . $setting;
            }
            if (filter_var($setting, FILTER_VALIDATE_URL)) {
                return rtrim($setting, '/');
            }
        }
    } catch (Throwable $e) {
    }

    try {
        $stmt = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = 'business_website' LIMIT 1");
        $stmt->execute();
        $website = trim((string) ($stmt->fetchColumn() ?: ''));
        if ($website !== '') {
            if (!str_starts_with(strtolower($website), 'http://') && !str_starts_with(strtolower($website), 'https://')) {
                $website = 'https://' . $website;
            }
            if (filter_var($website, FILTER_VALIDATE_URL)) {
                return rtrim($website, '/');
            }
        }
    } catch (Throwable $e) {
    }

    $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if ($host === '') {
        return null;
    }
    $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
    $scheme = ($https !== '' && $https !== 'off' && $https !== '0') ? 'https' : 'http';
    return $scheme . '://' . $host . rtrim(app_base_path(), '/');
}

function campaign_preferences_ensure_secret(PDO $pdo): string
{
    static $cache = null;
    if (is_string($cache) && $cache !== '') {
        return $cache;
    }

    $envSecret = trim((string) app_env('CAMPAIGN_PREFERENCES_SECRET', ''));
    if ($envSecret !== '') {
        $cache = $envSecret;
        return $cache;
    }

    try {
        $stmt = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = :key LIMIT 1");
        $stmt->execute([':key' => 'campaign_preferences_secret']);
        $secret = trim((string) ($stmt->fetchColumn() ?: ''));
        if ($secret === '') {
            $secret = bin2hex(random_bytes(24));
            campaign_mailer_settings_upsert($pdo, 'campaign_preferences_secret', $secret);
        }
        $cache = $secret;
        return $cache;
    } catch (Throwable $e) {
        $cache = '';
        return '';
    }
}

function campaign_preferences_build_token(PDO $pdo, string $email): string
{
    $email = campaign_suppression_normalize_email($email);
    $secret = campaign_preferences_ensure_secret($pdo);
    if ($email === '' || $secret === '') {
        return '';
    }
    return hash_hmac('sha256', $email, $secret);
}

function campaign_preferences_token_is_valid(PDO $pdo, string $email, string $token): bool
{
    $expected = campaign_preferences_build_token($pdo, $email);
    $token = strtolower(trim($token));
    return $expected !== '' && $token !== '' && hash_equals($expected, $token);
}

function campaign_preferences_url(PDO $pdo, string $email, string $mode = 'manage'): ?string
{
    $email = campaign_suppression_normalize_email($email);
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return null;
    }
    $base = campaign_preferences_base_url($pdo);
    $token = campaign_preferences_build_token($pdo, $email);
    if ($base === null || $token === '') {
        return null;
    }
    $query = http_build_query([
        'email' => $email,
        'token' => $token,
        'mode' => $mode,
    ]);
    return $base . '/communication_preferences.php?' . $query;
}

function campaign_preferences_unsubscribe_url(PDO $pdo, string $email): ?string
{
    return campaign_preferences_url($pdo, $email, 'unsubscribe');
}

function campaign_preferences_append_footer(string $htmlBody, string $textBody, string $preferencesUrl, string $unsubscribeUrl): array
{
    $htmlBody = trim($htmlBody);
    $textBody = trim($textBody);
    $preferencesHref = htmlspecialchars($preferencesUrl, ENT_QUOTES, 'UTF-8');
    $unsubscribeHref = htmlspecialchars($unsubscribeUrl, ENT_QUOTES, 'UTF-8');

    $htmlFooter = '<hr style="margin:32px 0;border:none;border-top:1px solid #e5e7eb;">'
        . '<p style="font-size:12px;line-height:1.6;color:#6b7280;">'
        . 'Gestiona tus preferencias de comunicación: '
        . '<a href="' . $preferencesHref . '" style="color:#2563eb;">centro de preferencias</a>. '
        . 'Si no deseas recibir más campañas, puedes '
        . '<a href="' . $unsubscribeHref . '" style="color:#dc2626;">darte de baja aquí</a>.'
        . '</p>';

    $textFooter = "\n\n--\nGestiona tus preferencias: " . $preferencesUrl
        . "\nBaja de campañas: " . $unsubscribeUrl;

    return [
        'html' => $htmlBody . $htmlFooter,
        'text' => $textBody . $textFooter,
    ];
}

function campaign_preferences_apply_unsubscribe(PDO $pdo, string $email, string $source = 'preference_center', string $note = ''): array
{
    $email = campaign_suppression_normalize_email($email);
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Email inválido.'];
    }

    campaign_suppression_upsert($pdo, $email, [
        'reason_key' => 'unsubscribed',
        'source_provider' => 'crm',
        'source_event' => $source,
        'notes' => $note !== '' ? $note : 'Baja registrada desde centro de preferencias.',
    ]);
    campaign_suppression_set_client_consent($pdo, $email, 'denied', $source);

    return [
        'ok' => true,
        'message' => 'Has quedado dado de baja de las campañas.',
        'snapshot' => campaign_suppression_get_preference_snapshot($pdo, $email),
    ];
}

function campaign_preferences_apply_grant(PDO $pdo, string $email, string $source = 'preference_center', string $note = ''): array
{
    $email = campaign_suppression_normalize_email($email);
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Email inválido.'];
    }

    campaign_suppression_release($pdo, $email, [
        'reason_key' => 'reactivated',
        'source_provider' => 'crm',
        'source_event' => $source,
        'notes' => $note !== '' ? $note : 'Reactivación explícita desde centro de preferencias.',
    ]);
    campaign_suppression_set_client_consent($pdo, $email, 'granted', $source);

    return [
        'ok' => true,
        'message' => 'Tus campañas han sido reactivadas.',
        'snapshot' => campaign_suppression_get_preference_snapshot($pdo, $email),
    ];
}
