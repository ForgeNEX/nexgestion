<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/mensajes/save_campaign.php - Guardar campaña email

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/_dispatch_utils.php';

$subject = trim((string) ($_POST['subject'] ?? ''));
$content = trim((string) ($_POST['content'] ?? ''));
$filterProvince = trim((string) ($_POST['filter_province'] ?? ''));
$filterCity = trim((string) ($_POST['filter_city'] ?? ''));
$templateKey = strtolower(trim((string) ($_POST['template_key'] ?? 'standard')));
$templateId = (int) ($_POST['template_id'] ?? 0);
$deliveryProvider = strtolower(trim((string) ($_POST['delivery_provider'] ?? 'default')));
$tags = $_POST['tags'] ?? [];
$dripRate = (int) ($_POST['drip_rate'] ?? 5);
$scheduledRaw = trim((string) ($_POST['scheduled_at'] ?? ''));
$dispatchNow = (int) ($_POST['dispatch_now'] ?? 0) === 1;

if ($subject === '') {
    return ['ok' => false, 'error' => 'El asunto es obligatorio.'];
}
if ($content === '') {
    return ['ok' => false, 'error' => 'El contenido de la campaña es obligatorio.'];
}

if ($dripRate < 1) {
    $dripRate = 1;
} elseif ($dripRate > 60) {
    $dripRate = 60;
}
if (!in_array($templateKey, ['standard', 'offer', 'newsletter'], true)) {
    $templateKey = 'standard';
}
if ($templateId < 0) {
    $templateId = 0;
}
if (!in_array($deliveryProvider, ['default', 'brevo'], true)) {
    $deliveryProvider = 'default';
}

$normalizedTags = [];
if (is_array($tags)) {
    foreach ($tags as $tag) {
        $tagValue = strtolower(trim((string) $tag));
        if ($tagValue === '') {
            continue;
        }
        $normalizedTags[$tagValue] = $tagValue;
    }
}
$normalizedTags = array_values($normalizedTags);

$scheduledAt = null;
if ($scheduledRaw !== '') {
    $dt = DateTime::createFromFormat('Y-m-d\TH:i', $scheduledRaw);
    if (!$dt instanceof DateTime) {
        $ts = strtotime($scheduledRaw);
        if ($ts !== false) {
            $dt = new DateTime('@' . $ts);
            $dt->setTimezone(new DateTimeZone(date_default_timezone_get()));
        }
    }
    if ($dt instanceof DateTime) {
        $scheduledAt = $dt->format('Y-m-d H:i:s');
    }
}

$filters = [
    'province' => $filterProvince,
    'city' => $filterCity,
    'tags' => $normalizedTags,
    'template' => $templateKey,
    'delivery_provider' => $deliveryProvider,
];

if ($dispatchNow) {
    $scheduledAt = null;
}

try {
    $audienceEstimate = count(mensajes_build_recipients($pdo, $filters));

    $uploadBaseDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'email_campaigns';
    if (!is_dir($uploadBaseDir) && !mkdir($uploadBaseDir, 0775, true) && !is_dir($uploadBaseDir)) {
        return ['ok' => false, 'error' => 'No se pudo preparar la carpeta de adjuntos.'];
    }

    $allowedExt = [
        'pdf' => true,
        'png' => true,
        'jpg' => true,
        'jpeg' => true,
        'gif' => true,
        'webp' => true,
        'txt' => true,
        'csv' => true,
        'zip' => true,
        'doc' => true,
        'docx' => true,
        'xls' => true,
        'xlsx' => true,
    ];
    $attachments = [];
    if (isset($_FILES['attachments']) && is_array($_FILES['attachments']['name'] ?? null)) {
        $names = $_FILES['attachments']['name'];
        $tmpNames = $_FILES['attachments']['tmp_name'] ?? [];
        $errors = $_FILES['attachments']['error'] ?? [];
        $sizes = $_FILES['attachments']['size'] ?? [];
        $totalFiles = count($names);
        if ($totalFiles > 5) {
            return ['ok' => false, 'error' => 'Solo se permiten hasta 5 adjuntos por campaña.'];
        }

        $yearMonthDir = date('Y') . DIRECTORY_SEPARATOR . date('m');
        $targetDir = $uploadBaseDir . DIRECTORY_SEPARATOR . $yearMonthDir;
        if (!is_dir($targetDir) && !mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
            return ['ok' => false, 'error' => 'No se pudo crear el directorio de adjuntos.'];
        }

        for ($i = 0; $i < $totalFiles; $i++) {
            $originalName = trim((string) ($names[$i] ?? ''));
            if ($originalName === '') {
                continue;
            }
            $fileError = (int) ($errors[$i] ?? UPLOAD_ERR_NO_FILE);
            if ($fileError === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($fileError !== UPLOAD_ERR_OK) {
                return ['ok' => false, 'error' => 'Uno de los adjuntos no se pudo subir correctamente.'];
            }

            $tmpFile = (string) ($tmpNames[$i] ?? '');
            $fileSize = (int) ($sizes[$i] ?? 0);
            if ($tmpFile === '' || !is_uploaded_file($tmpFile)) {
                return ['ok' => false, 'error' => 'Adjunto inválido detectado.'];
            }
            if ($fileSize <= 0 || $fileSize > (10 * 1024 * 1024)) {
                return ['ok' => false, 'error' => 'Cada adjunto debe pesar entre 1 byte y 10 MB.'];
            }

            $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            if (!isset($allowedExt[$ext])) {
                return ['ok' => false, 'error' => 'Tipo de archivo no permitido en adjuntos.'];
            }

            $safeBase = preg_replace('/[^A-Za-z0-9._-]+/', '_', pathinfo($originalName, PATHINFO_FILENAME));
            $safeBase = trim((string) $safeBase, '._-');
            if ($safeBase === '') {
                $safeBase = 'file';
            }
            $storedName = $safeBase . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $absoluteTarget = $targetDir . DIRECTORY_SEPARATOR . $storedName;
            $relativePath = 'uploads/email_campaigns/' . str_replace(DIRECTORY_SEPARATOR, '/', $yearMonthDir) . '/' . $storedName;

            if (!move_uploaded_file($tmpFile, $absoluteTarget)) {
                return ['ok' => false, 'error' => 'No se pudo guardar un adjunto en disco.'];
            }

            $attachments[] = [
                'name' => $originalName,
                'path' => $relativePath,
                'size' => $fileSize,
                'ext' => $ext,
            ];
        }
    }

    $status = $scheduledAt !== null ? 'scheduled' : 'draft';
    $payloadFilters = json_encode($filters, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $payloadAttachments = json_encode($attachments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($payloadFilters) || $payloadFilters === '') {
        $payloadFilters = '{}';
    }
    if (!is_string($payloadAttachments) || $payloadAttachments === '') {
        $payloadAttachments = '[]';
    }

    try {
        $stmt = $pdo->prepare('
            INSERT INTO email_campaigns (
                subject, content, filters, attachments, status, drip_rate, scheduled_at,
                template_id, template_snapshot_subject, template_snapshot_content, delivery_provider
            )
            VALUES (
                :subject, :content, :filters, :attachments, :status, :drip_rate, :scheduled_at,
                :template_id, :template_snapshot_subject, :template_snapshot_content, :delivery_provider
            )
        ');
        $stmt->execute([
            ':subject' => $subject,
            ':content' => $content,
            ':filters' => $payloadFilters,
            ':attachments' => $payloadAttachments,
            ':status' => $status,
            ':drip_rate' => $dripRate,
            ':scheduled_at' => $scheduledAt,
            ':template_id' => $templateId > 0 ? $templateId : null,
            ':template_snapshot_subject' => $subject,
            ':template_snapshot_content' => $content,
            ':delivery_provider' => $deliveryProvider,
        ]);
    } catch (PDOException $e) {
        $stmt = $pdo->prepare('
            INSERT INTO email_campaigns (subject, content, filters, attachments, status, drip_rate, scheduled_at)
            VALUES (:subject, :content, :filters, :attachments, :status, :drip_rate, :scheduled_at)
        ');
        $stmt->execute([
            ':subject' => $subject,
            ':content' => $content,
            ':filters' => $payloadFilters,
            ':attachments' => $payloadAttachments,
            ':status' => $status,
            ':drip_rate' => $dripRate,
            ':scheduled_at' => $scheduledAt,
        ]);
    }

    $campaignId = (int) $pdo->lastInsertId();
    $resultType = 'campaign_saved';
    if ($dispatchNow) {
        $dispatchResult = mensajes_dispatch_campaign($pdo, $campaignId);
        if (!$dispatchResult['ok']) {
            return [
                'ok' => false,
                'error' => $dispatchResult['error'] ?? 'No se pudo despachar la campaña.',
                'campaign_id' => $campaignId,
            ];
        }
        $status = (string) ($dispatchResult['status'] ?? 'processing');
        $audienceEstimate = (int) ($dispatchResult['queued_recipients'] ?? $audienceEstimate);
        $resultType = 'campaign_dispatched';
    }

    return [
        'ok' => true,
        'error' => null,
        'result_type' => $resultType,
        'campaign_id' => $campaignId,
        'audience_estimate' => $audienceEstimate,
        'status' => $status,
        'attachments_count' => count($attachments),
    ];
} catch (PDOException $e) {
    error_log('Error al guardar campaña email: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la campaña email.'];
} catch (Throwable $e) {
    error_log('Error al guardar campaña email (runtime): ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la campaña email.'];
}
