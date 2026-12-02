<?php
/**
 * Copyright (c) 2026 ForgeNEX
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/helpers.php';

function system_mail_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function system_mail_logo_url(?PDO $pdo = null): string
{
    // SVG se bloquea o no se renderiza en Outlook y varios webmails.
    return app_absolute_url('assets/logo.png', $pdo);
}

/**
 * @param array<int, array{label:string,value:string}> $summaryRows
 * @param array<int, string> $badges
 * @param array<int, array{title:string,content_html:string}> $sections
 */
function system_mail_render(PDO $pdo, array $payload): string
{
    $appName = trim((string) ($payload['app_name'] ?? (defined('APP_NAME') ? APP_NAME : 'CRM')));
    $eyebrow = trim((string) ($payload['eyebrow'] ?? 'Notificación'));
    $title = trim((string) ($payload['title'] ?? $appName));
    $lead = trim((string) ($payload['lead'] ?? ''));
    $introHtml = trim((string) ($payload['intro_html'] ?? ''));
    $accent = trim((string) ($payload['accent'] ?? '#2563eb'));
    $accentSoft = trim((string) ($payload['accent_soft'] ?? '#eff6ff'));
    $ctaLabel = trim((string) ($payload['cta_label'] ?? ''));
    $ctaUrl = trim((string) ($payload['cta_url'] ?? ''));
    $secondaryCtaLabel = trim((string) ($payload['secondary_cta_label'] ?? ''));
    $secondaryCtaUrl = trim((string) ($payload['secondary_cta_url'] ?? ''));
    $footerText = trim((string) ($payload['footer_text'] ?? ''));
    $logoUrl = trim((string) ($payload['logo_url'] ?? system_mail_logo_url($pdo)));
    $summaryRows = is_array($payload['summary_rows'] ?? null) ? $payload['summary_rows'] : [];
    $badges = is_array($payload['badges'] ?? null) ? $payload['badges'] : [];
    $sections = is_array($payload['sections'] ?? null) ? $payload['sections'] : [];

    $safeTitle = system_mail_escape($title !== '' ? $title : $appName);
    $safeAppName = system_mail_escape($appName !== '' ? $appName : 'CRM');
    $safeEyebrow = system_mail_escape($eyebrow);
    $safeLead = system_mail_escape($lead);
    $safeAccent = system_mail_escape($accent);
    $safeAccentSoft = system_mail_escape($accentSoft);
    $safeLogoUrl = system_mail_escape($logoUrl);

    $summaryHtml = '';
    foreach ($summaryRows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $label = trim((string) ($row['label'] ?? ''));
        $value = trim((string) ($row['value'] ?? ''));
        if ($label === '' || $value === '') {
            continue;
        }
        $summaryHtml .= '<tr>'
            . '<td style="padding:10px 0;color:#64748b;font-weight:600;width:168px;">' . system_mail_escape($label) . '</td>'
            . '<td style="padding:10px 0;color:#0f172a;">' . system_mail_escape($value) . '</td>'
            . '</tr>';
    }

    $badgeHtml = '';
    foreach ($badges as $badge) {
        $badge = trim((string) $badge);
        if ($badge === '') {
            continue;
        }
        $badgeHtml .= '<span style="display:inline-block;margin:0 8px 8px 0;padding:8px 12px;border-radius:999px;background:#f8fafc;border:1px solid #e2e8f0;font-size:12px;line-height:1.2;color:#334155;">'
            . system_mail_escape($badge)
            . '</span>';
    }

    $sectionsHtml = '';
    foreach ($sections as $section) {
        if (!is_array($section)) {
            continue;
        }
        $sectionTitle = trim((string) ($section['title'] ?? ''));
        $sectionContentHtml = trim((string) ($section['content_html'] ?? ''));
        if ($sectionTitle === '' || $sectionContentHtml === '') {
            continue;
        }
        $sectionsHtml .= '<div style="margin-top:18px;padding:18px 20px;background:#ffffff;border:1px solid #e2e8f0;border-radius:16px;">'
            . '<div style="font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:#64748b;margin-bottom:10px;">' . system_mail_escape($sectionTitle) . '</div>'
            . '<div style="font-size:14px;line-height:1.7;color:#0f172a;">' . $sectionContentHtml . '</div>'
            . '</div>';
    }

    $ctaHtml = '';
    if ($ctaLabel !== '' && $ctaUrl !== '') {
        $ctaHtml .= '<a href="' . system_mail_escape($ctaUrl) . '" style="display:inline-block;padding:14px 22px;border-radius:12px;background:' . $safeAccent . ';color:#ffffff;text-decoration:none;font-size:14px;font-weight:700;">'
            . system_mail_escape($ctaLabel)
            . '</a>';
    }
    if ($secondaryCtaLabel !== '' && $secondaryCtaUrl !== '') {
        $ctaHtml .= '<a href="' . system_mail_escape($secondaryCtaUrl) . '" style="display:inline-block;margin-left:12px;padding:14px 22px;border-radius:12px;background:#ffffff;color:#0f172a;text-decoration:none;font-size:14px;font-weight:700;border:1px solid #cbd5e1;">'
            . system_mail_escape($secondaryCtaLabel)
            . '</a>';
    }

    return '<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>' . $safeTitle . '</title>
</head>
<body style="margin:0;padding:0;background:#f5f7fb;font-family:Arial,sans-serif;color:#0f172a;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f5f7fb;padding:24px 0;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:680px;background:#ffffff;border:1px solid #e2e8f0;border-radius:20px;overflow:hidden;">
          <tr>
            <td style="padding:0;">
              <div style="height:6px;background:' . $safeAccent . ';"></div>
            </td>
          </tr>
          <tr>
            <td style="padding:30px 34px 10px 34px;text-align:center;">
              <img src="' . $safeLogoUrl . '" alt="' . $safeAppName . '" style="display:block;max-width:180px;max-height:56px;width:auto;height:auto;margin:0 auto 18px auto;">
              <div style="display:inline-block;padding:6px 10px;border-radius:999px;background:' . $safeAccentSoft . ';color:' . $safeAccent . ';font-size:12px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;">' . $safeEyebrow . '</div>
              <h1 style="margin:16px 0 8px 0;font-size:28px;line-height:1.15;color:#0f172a;">' . $safeTitle . '</h1>'
              . ($lead !== '' ? '<p style="margin:0 auto;max-width:560px;font-size:15px;line-height:1.7;color:#475569;">' . $safeLead . '</p>' : '') . '
            </td>
          </tr>'
          . ($introHtml !== '' ? '
          <tr>
            <td style="padding:18px 34px 0 34px;">
              <div style="padding:18px 20px;background:' . $safeAccentSoft . ';border:1px solid #dbeafe;border-radius:16px;font-size:14px;line-height:1.7;color:#0f172a;">' . $introHtml . '</div>
            </td>
          </tr>' : '') . '
          ' . ($summaryHtml !== '' ? '
          <tr>
            <td style="padding:18px 34px 0 34px;">
              <div style="padding:18px 20px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:16px;">
                <table style="width:100%;border-collapse:collapse;">' . $summaryHtml . '</table>
              </div>
            </td>
          </tr>' : '') . '
          ' . ($badgeHtml !== '' ? '
          <tr>
            <td style="padding:18px 34px 0 34px;">' . $badgeHtml . '</td>
          </tr>' : '') . '
          <tr>
            <td style="padding:0 34px 0 34px;">' . $sectionsHtml . '</td>
          </tr>'
          . ($ctaHtml !== '' ? '
          <tr>
            <td style="padding:22px 34px 6px 34px;">' . $ctaHtml . '</td>
          </tr>' : '') . '
          <tr>
            <td style="padding:18px 34px 32px 34px;font-size:13px;line-height:1.7;color:#64748b;">'
              . ($footerText !== '' ? system_mail_escape($footerText) : ('Este correo ha sido enviado por ' . $safeAppName . '.')) . '
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>';
}
