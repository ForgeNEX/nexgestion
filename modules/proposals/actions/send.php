<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../../../config.php';
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../auth.php';
require_once __DIR__ . '/../../../helpers.php';
require_once __DIR__ . '/../../../src/Mail/smtp_mailer.php';
require_once __DIR__ . '/_guard.php';

$guard = proposals_action_bootstrap(__FILE__, ['proposals_create.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

header('Content-Type: application/json');
global $pdo;

$currentUser = auth_get_current_user($pdo);
$sentBy = $currentUser ? ($currentUser['name'] ?? 'Usuario CRM') : 'Sistema';
$viewerUserId = (int) ($currentUser['id'] ?? 0);
$groupName = strtolower(trim((string) ($currentUser['group_name'] ?? '')));
$isAdminGroup = in_array($groupName, ['administrador', 'admin', 'administrator'], true);
$projectRoot = dirname(__DIR__, 3);
$proposalMediaBase = '/uploads/media/propuestas';
$proposalTemplatesPrefix = $proposalMediaBase . '/templates/';
$proposalAttachmentsPrefix = $proposalMediaBase . '/adjuntos/';

if (!function_exists('proposal_is_relative_url')) {
    function proposal_is_relative_url(string $url): bool
    {
        $url = trim($url);
        if ($url === '') {
            return false;
        }
        if (preg_match('#^(?:[a-z][a-z0-9+\-.]*:|//|#|/)#i', $url) === 1) {
            return false;
        }
        return true;
    }
}

if (!function_exists('proposal_make_assets_absolute')) {
    function proposal_make_assets_absolute(string $html, string $baseUrl): string
    {
        $baseUrl = rtrim($baseUrl, '/');
        if ($baseUrl === '' || $html === '') {
            return $html;
        }
        return (string) preg_replace_callback(
            '/\b(src|href)\s*=\s*(["\'])([^"\']+)\2/i',
            static function (array $m) use ($baseUrl): string {
                $attr = (string) ($m[1] ?? '');
                $quote = (string) ($m[2] ?? '"');
                $value = (string) ($m[3] ?? '');
                if (!proposal_is_relative_url($value)) {
                    return $m[0];
                }
                $normalized = preg_replace('#^\./#', '', $value);
                $normalized = ltrim((string) $normalized, '/');
                return $attr . '=' . $quote . $baseUrl . '/' . $normalized . $quote;
            },
            $html
        );
    }
}

$destinatarioEmail = filter_var($_POST['destinatario_email'] ?? '', FILTER_VALIDATE_EMAIL);
$destinatarioNombre = trim($_POST['destinatario_nombre'] ?? 'Destinatario');
$asunto = trim($_POST['asunto'] ?? 'Nueva Propuesta');
$bodyContent = $_POST['custom_body'] ?? '';

if (!$destinatarioEmail) {
    echo json_encode(['status' => 'error', 'message' => 'Email inválido']);
    exit;
}

try {
    $prop_id_internal = trim($_POST['proposal_id'] ?? ('PROP-' . time()));
    
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || $_SERVER['SERVER_PORT'] == 443) ? "https://" : "http://";
    $domain = $_SERVER['HTTP_HOST'];
    $baseUrl = $protocol . $domain . rtrim(dirname(dirname(dirname(dirname($_SERVER['PHP_SELF'])))), '/');
    
    $landingLink = $baseUrl . app_public_url('propuesta', ['id' => $prop_id_internal]);
    try {
        $stmtAlias = $pdo->prepare("
            SELECT alias_path
            FROM public_route_aliases
            WHERE module_slug = 'proposals' AND endpoint_id = 'view_proposal' AND is_enabled = 1
            LIMIT 1
        ");
        $stmtAlias->execute();
        $publishedAlias = trim((string) ($stmtAlias->fetchColumn() ?: ''));
        if ($publishedAlias !== '') {
            $landingLink = $baseUrl . app_public_url($publishedAlias, ['id' => $prop_id_internal]);
        }
    } catch (Throwable $e) {
        // Fallback to default alias link if table/query is unavailable.
    }

    $footer = "<div style='margin-top:40px;text-align:center;'><a href='$landingLink' style='background:#4f46e5;color:#fff;padding:15px 30px;text-decoration:none;border-radius:6px;'>Ver Propuesta Online</a></div>";
    
    if (strpos($bodyContent, '</body>') !== false) {
        $bodyContent = str_replace('</body>', $footer . '</body>', $bodyContent);
    } else {
        $bodyContent .= $footer;
    }
    

    $templateMediaId = (int) ($_POST['template_media_id'] ?? 0);
    if ($templateMediaId > 0) {
        $templateSql = "
            SELECT id, path, uploaded_by, access_scope
            FROM core_media
            WHERE id = :id
              AND (
                path LIKE :template_prefix_abs
                OR path LIKE :template_prefix_rel
              )
              AND (
                mime_type IN ('text/html', 'text/plain')
                OR LOWER(path) LIKE '%.html'
                OR LOWER(path) LIKE '%.htm'
                OR LOWER(path) LIKE '%.txt'
              )
            LIMIT 1
        ";
        $templateStmt = $pdo->prepare($templateSql);
        $templateStmt->execute([
            ':id' => $templateMediaId,
            ':template_prefix_abs' => $proposalTemplatesPrefix . '%',
            ':template_prefix_rel' => ltrim($proposalTemplatesPrefix, '/') . '%',
        ]);
        $templateRow = $templateStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (is_array($templateRow)) {
            $allowed = $isAdminGroup
                || ((int) ($templateRow['uploaded_by'] ?? 0) === $viewerUserId)
                || (strtolower(trim((string) ($templateRow['access_scope'] ?? ''))) === 'public');
            if ($allowed) {
                $relativeTemplatePath = str_replace('\\', '/', (string) ($templateRow['path'] ?? ''));
                if ($relativeTemplatePath !== '') {
                    $templateDir = trim(str_replace('\\', '/', dirname($relativeTemplatePath)), './');
                    if ($templateDir !== '' && $templateDir !== '.') {
                        $templateAssetBaseUrl = rtrim($baseUrl, '/') . '/' . ltrim($templateDir, '/');
                        $bodyContent = proposal_make_assets_absolute((string) $bodyContent, $templateAssetBaseUrl);
                    }
                }
            }
        }
    }
    
    $attachments = [];
    if (isset($_POST['adjuntos']) && is_array($_POST['adjuntos'])) {
        foreach ($_POST['adjuntos'] as $adj) {
            $raw = trim((string) $adj);
            if ($raw === '') {
                continue;
            }

            // Nuevo flujo: adjuntos por media_id en core_media.
            if (preg_match('/^\d+$/', $raw) === 1) {
                $mediaId = (int) $raw;
                if ($mediaId > 0) {
                    $pdfSql = "
                        SELECT id, original_name, path, uploaded_by, access_scope
                        FROM core_media
                        WHERE id = :id
                          AND (
                            path LIKE :pdf_prefix_abs
                            OR path LIKE :pdf_prefix_rel
                          )
                          AND (
                            mime_type = 'application/pdf'
                            OR LOWER(path) LIKE '%.pdf'
                          )
                        LIMIT 1
                    ";
                    $pdfStmt = $pdo->prepare($pdfSql);
                    $pdfStmt->execute([
                        ':id' => $mediaId,
                        ':pdf_prefix_abs' => $proposalAttachmentsPrefix . '%',
                        ':pdf_prefix_rel' => ltrim($proposalAttachmentsPrefix, '/') . '%',
                    ]);
                    $pdfRow = $pdfStmt->fetch(PDO::FETCH_ASSOC) ?: null;
                    if (is_array($pdfRow)) {
                        $allowed = $isAdminGroup
                            || ((int) ($pdfRow['uploaded_by'] ?? 0) === $viewerUserId)
                            || (strtolower(trim((string) ($pdfRow['access_scope'] ?? ''))) === 'public');
                        if ($allowed) {
                            $relativePath = str_replace('\\', '/', (string) ($pdfRow['path'] ?? ''));
                            $absolutePath = $projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
                            if (is_file($absolutePath)) {
                                $attachments[] = [
                                    'path' => $absolutePath,
                                    'name' => trim((string) ($pdfRow['original_name'] ?? ('adjunto-' . $mediaId . '.pdf'))),
                                    'mime' => 'application/pdf',
                                ];
                                continue;
                            }
                        }
                    }
                }
            }

        }
    }

    $send = smtp_mailer_send(
        $pdo,
        $destinatarioEmail,
        $asunto,
        strip_tags((string) $bodyContent),
        (string) $bodyContent,
        $destinatarioNombre,
        ['attachments' => $attachments]
    );
    if (!($send['ok'] ?? false)) {
        echo json_encode(['status' => 'error', 'message' => 'Error enviando email: ' . (string) ($send['error'] ?? 'SMTP no disponible')]);
        exit;
    }
    
    $templateName = trim($_POST['template_name'] ?? 'Desconocida');
    $totalAmount = (float)($_POST['total_amount'] ?? 0);
    $userId = !empty($_POST['user_id']) ? (int)$_POST['user_id'] : null;
    $leadId = !empty($_POST['lead_id']) ? (int)$_POST['lead_id'] : null;
    $aiPrompt = trim($_POST['ai_prompt'] ?? '');
    
    if (!$userId && !$leadId) {
        $stmtUser = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmtUser->execute([$destinatarioEmail]);
        if ($userRow = $stmtUser->fetch(PDO::FETCH_ASSOC)) {
            $userId = $userRow['id'];
        }
    }

    $stmt = $pdo->prepare("INSERT INTO proposals (proposal_id, user_id, lead_id, client_name, client_email, subject, template_name, ai_prompt, total_amount, sent_by, content_html, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'sent')");
    $stmt->execute([$prop_id_internal, $userId, $leadId, $destinatarioNombre, $destinatarioEmail, $asunto, $templateName, $aiPrompt, $totalAmount, $sentBy, $bodyContent]);
    
    echo json_encode(['status' => 'success', 'message' => 'Propuesta enviada y registrada']);
    exit;
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => 'Error: ' . $e->getMessage()]);
    exit;
}

exit;
