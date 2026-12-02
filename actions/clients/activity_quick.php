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
require_once __DIR__ . '/../../src/Infrastructure/Repository/ClientRepository.php';
require_once __DIR__ . '/../../src/Application/Service/ClientViewService.php';

use App\Application\Service\ClientViewService;
use App\Infrastructure\Repository\ClientRepository;

$clientId = (int) ($_GET['client_id'] ?? 0);
if ($clientId <= 0) {
    return ['ok' => false, 'error' => 'Cliente inválido.'];
}

try {
    $repo = new ClientRepository($pdo);
    $client = $repo->findById($clientId);
    if (!is_array($client)) {
        return ['ok' => false, 'error' => 'Cliente no encontrado.'];
    }

    $notes = $repo->fetchClientNotes($clientId, 20);
    $interactions = $repo->fetchClientInteractions($clientId, 25);
    $followups = ClientViewService::buildFollowups($interactions, 8);
    $tasks = $repo->fetchRecentTasks($clientId, 8);

    return [
        'ok' => true,
        'error' => null,
        'client_name' => (string) ($client['name'] ?? ('Cliente #' . $clientId)),
        'notes' => is_array($notes) ? $notes : [],
        'interactions' => is_array($interactions) ? $interactions : [],
        'followups' => is_array($followups) ? $followups : [],
        'tasks' => is_array($tasks) ? $tasks : [],
        'client_id' => $clientId,
    ];
} catch (Throwable $e) {
    error_log('Error cargando actividad rápida de cliente: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo cargar la actividad rápida.'];
}
