<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$templateId = (int) ($_POST['template_id'] ?? 0);
$name = trim((string) ($_POST['template_name'] ?? ''));
$subject = trim((string) ($_POST['subject'] ?? ''));
$content = trim((string) ($_POST['content'] ?? ''));
$kind = strtolower(trim((string) ($_POST['template_kind'] ?? 'html')));
if (!in_array($kind, ['html', 'text'], true)) {
    $kind = 'html';
}

if ($name === '') {
    return ['ok' => false, 'error' => 'El nombre de la plantilla es obligatorio.'];
}
if ($subject === '') {
    return ['ok' => false, 'error' => 'El asunto es obligatorio para guardar plantilla.'];
}
if ($content === '') {
    return ['ok' => false, 'error' => 'El contenido es obligatorio para guardar plantilla.'];
}

try {
    if ($templateId > 0) {
        $stmt = $pdo->prepare("
            UPDATE email_campaign_templates
            SET name = :name,
                kind = :kind,
                subject = :subject,
                content = :content,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ");
        $stmt->execute([
            ':id' => $templateId,
            ':name' => $name,
            ':kind' => $kind,
            ':subject' => $subject,
            ':content' => $content,
        ]);
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO email_campaign_templates (name, kind, subject, content, created_at, updated_at)
            VALUES (:name, :kind, :subject, :content, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ");
        $stmt->execute([
            ':name' => $name,
            ':kind' => $kind,
            ':subject' => $subject,
            ':content' => $content,
        ]);
        $templateId = (int) $pdo->lastInsertId();
    }

    return [
        'ok' => true,
        'error' => null,
        'result_type' => 'template_saved',
        'template_id' => $templateId,
    ];
} catch (Throwable $e) {
    error_log('Error al guardar plantilla de campaña: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la plantilla.'];
}

