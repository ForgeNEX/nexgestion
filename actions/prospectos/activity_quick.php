<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

declare(strict_types=1);

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$prospectId = (int) ($_GET['prospect_id'] ?? 0);
if ($prospectId <= 0) {
    return ['ok' => false, 'error' => 'Prospecto inválido.'];
}

try {
    $stmtProspect = $pdo->prepare("
        SELECT id, name, notes, province, city, converted_client_id
        FROM prospects
        WHERE id = :id
        LIMIT 1
    ");
    $stmtProspect->execute([':id' => $prospectId]);
    $prospect = $stmtProspect->fetch(PDO::FETCH_ASSOC);
    if (!is_array($prospect)) {
        return ['ok' => false, 'error' => 'Prospecto no encontrado.'];
    }

    // Las campañas no son un widget independiente del perfil: se consultan desde
    // Datos adicionales con el mismo criterio territorial que la ficha completa.
    $campaigns = [];
    try {
        $matchProvince = mb_strtolower(trim((string) ($prospect['province'] ?? '')), 'UTF-8');
        $matchCity = mb_strtolower(trim((string) ($prospect['city'] ?? '')), 'UTF-8');
        $convertedClientId = (int) ($prospect['converted_client_id'] ?? 0);
        if (($matchProvince === '' || $matchCity === '') && $convertedClientId > 0) {
            $locationStmt = $pdo->prepare('SELECT province, city FROM clients WHERE id = :id LIMIT 1');
            $locationStmt->execute([':id' => $convertedClientId]);
            $clientLocation = $locationStmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $matchProvince = $matchProvince !== '' ? $matchProvince : mb_strtolower(trim((string) ($clientLocation['province'] ?? '')), 'UTF-8');
            $matchCity = $matchCity !== '' ? $matchCity : mb_strtolower(trim((string) ($clientLocation['city'] ?? '')), 'UTF-8');
        }

        $campaignStmt = $pdo->query("
            SELECT id, subject, filters, status, scheduled_at, created_at
            FROM email_campaigns
            ORDER BY created_at DESC
            LIMIT 200
        ");
        foreach (($campaignStmt ? $campaignStmt->fetchAll(PDO::FETCH_ASSOC) : []) as $campaign) {
            $filters = json_decode((string) ($campaign['filters'] ?? ''), true);
            $filters = is_array($filters) ? $filters : [];
            $filterProvince = mb_strtolower(trim((string) ($filters['province'] ?? '')), 'UTF-8');
            $filterCity = mb_strtolower(trim((string) ($filters['city'] ?? '')), 'UTF-8');
            $matchesProvince = $filterProvince === '' || ($matchProvince !== '' && $matchProvince === $filterProvince);
            $matchesCity = $filterCity === '' || ($matchCity !== '' && $matchCity === $filterCity);
            if ($matchesProvince && $matchesCity) {
                $campaigns[] = $campaign;
            }
        }
        $campaigns = array_slice($campaigns, 0, 30);
    } catch (Throwable $e) {
        error_log('No se pudieron cargar campañas incluyentes del prospecto: ' . $e->getMessage());
    }

    $stmtInteractions = $pdo->prepare("
        SELECT i.id, i.interaction_type, i.outcome, i.summary, i.next_step, i.next_step_at, i.created_at,
               u.name AS user_name
        FROM crm_interactions i
        LEFT JOIN users u ON u.id = i.created_by_user_id
        WHERE i.prospect_id = :prospect_id
        ORDER BY i.id DESC
        LIMIT 25
    ");
    $stmtInteractions->execute([':prospect_id' => $prospectId]);
    $interactions = $stmtInteractions->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $followups = [];
    foreach ($interactions as $row) {
        $nextStepAt = trim((string) ($row['next_step_at'] ?? ''));
        $nextStep = trim((string) ($row['next_step'] ?? ''));
        $outcome = strtolower(trim((string) ($row['outcome'] ?? '')));
        if ($nextStepAt === '' && $nextStep === '' && $outcome !== 'pendiente') {
            continue;
        }
        $followups[] = $row;
    }
    usort($followups, static function (array $a, array $b): int {
        $aTs = strtotime((string) ($a['next_step_at'] ?? '')) ?: PHP_INT_MAX;
        $bTs = strtotime((string) ($b['next_step_at'] ?? '')) ?: PHP_INT_MAX;
        return $aTs <=> $bTs;
    });

    return [
        'ok' => true,
        'error' => null,
        'prospect_id' => $prospectId,
        'prospect_name' => (string) ($prospect['name'] ?? ('Prospecto #' . $prospectId)),
        'notes' => (string) ($prospect['notes'] ?? ''),
        'interactions' => $interactions,
        'followups' => array_slice($followups, 0, 8),
        'campaigns' => $campaigns,
        'metrics' => [
            'interactions' => count($interactions),
            'followups' => count($followups),
            'has_notes' => trim((string) ($prospect['notes'] ?? '')) !== '',
            'campaigns' => count($campaigns),
        ],
    ];
} catch (Throwable $e) {
    error_log('Error cargando actividad rápida de prospecto: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo cargar la actividad rápida del prospecto.'];
}
