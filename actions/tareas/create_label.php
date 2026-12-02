<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/tareas/create_label.php - Crear etiqueta de tarea

/** @var PDO $pdo */
use App\Application\Service\TaskService;

$name = trim((string) ($_POST['name'] ?? ''));
$color = strtoupper(trim((string) ($_POST['color'] ?? '')));
$service = new TaskService($pdo);
$result = $service->createLabel($name, $color);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo crear la etiqueta.')];
}
return ['ok' => true, 'error' => null];

