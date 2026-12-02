<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/_note_utils.php';

$name = notas_categoria_normalizada($_POST['name'] ?? '');
$color = notas_color_normalizado($_POST['color'] ?? '#F59E0B');

if ($name === '') {
    return ['ok' => false, 'error' => 'El nombre de la categoría es obligatorio.'];
}
if (notas_categoria_es_color($name)) {
    return ['ok' => false, 'error' => 'La categoría debe tener nombre, no solo un color.'];
}

try {
    notas_upsert_categoria($pdo, $name, $color, 0, 1);
    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    error_log('Error creando categoría de nota: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear la categoría.'];
}
