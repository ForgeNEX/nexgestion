<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/contracts/actions/save.php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/contracts_utils.php';
require_once __DIR__ . '/_guard.php';

$guard = contracts_action_bootstrap(__FILE__, ['contracts_panel.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}


$id = (int) ($_POST['id'] ?? 0);
$clientId = (int) ($_POST['client_id'] ?? 0);
$title = trim((string) ($_POST['title'] ?? ''));
$content = trim((string) ($_POST['content'] ?? ''));
$contentJson = trim((string) ($_POST['content_json'] ?? ''));
$htmlTemplate = trim((string) ($_POST['html_template'] ?? ''));
$templateKey = strtolower(trim((string) ($_POST['template_key'] ?? 'marco_colaboracion_v1')));
if ($templateKey === '') $templateKey = 'marco_colaboracion_v1';
$type = in_array($_POST['type'] ?? '', ['one_time', 'recurring']) ? $_POST['type'] : 'one_time';
$status = in_array($_POST['status'] ?? '', ['draft', 'sent', 'signed', 'cancelled']) ? $_POST['status'] : 'draft';
$amount = (float) ($_POST['amount'] ?? 0.00);
$validUntilRaw = trim((string) ($_POST['valid_until'] ?? ''));
$validUntil = null;
if ($validUntilRaw !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $validUntilRaw) === 1) {
    $validUntil = $validUntilRaw;
}

if ($clientId <= 0 || $title === '') {
    return ['ok' => false, 'error' => 'Cliente y título son obligatorios.'];
}

try {
    contracts_ensure_schema($pdo);

    // Archivos del contrato: ahora se gestionan desde Medios (elFinder) por entidad `contract`.
    $attachmentPath = null;

    // 2. Guardar en Base de Datos
    if ($id > 0) {
        // Mantener compatibilidad con registros antiguos que usaban attachment_path.
        $stmtOld = $pdo->prepare('SELECT attachment_path FROM mod_contracts WHERE id = ?');
        $stmtOld->execute([$id]);
        $attachmentPath = $stmtOld->fetchColumn();

        // Si el usuario vació el editor de texto y no hay archivo, guardar NULL en content
        if ($content === '' && !$attachmentPath) $content = null;

        $update = $pdo->prepare("
            UPDATE mod_contracts 
            SET client_id = ?, title = ?, content = ?, content_json = ?, template_key = ?, html_template = ?, attachment_path = ?, type = ?, amount = ?, valid_until = ?, status = ?
            WHERE id = ?
        ");
        $update->execute([$clientId, $title, $content, $contentJson !== '' ? $contentJson : null, $templateKey, $htmlTemplate !== '' ? $htmlTemplate : null, $attachmentPath, $type, $amount, $validUntil, $status, $id]);

    } else {
        if ($content === '' && !$attachmentPath) $content = null;

        $insert = $pdo->prepare("
            INSERT INTO mod_contracts (client_id, title, content, content_json, template_key, html_template, attachment_path, type, amount, valid_until, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insert->execute([$clientId, $title, $content, $contentJson !== '' ? $contentJson : null, $templateKey, $htmlTemplate !== '' ? $htmlTemplate : null, $attachmentPath, $type, $amount, $validUntil, $status]);
    }

    return ['ok' => true];

} catch (Throwable $e) {
    error_log('Error save contract: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error en la base de datos al guardar.'];
}
