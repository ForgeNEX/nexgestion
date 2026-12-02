<?php
require_once __DIR__ . '/_guard.php';
$guard = erp_logistica_catalogo_action_bootstrap(__FILE__, ['erp_log_cat_atributos.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';

erp_catalog_ensure_schema($pdo);

$name = trim((string) ($_POST['name'] ?? ''));
$inputType = trim((string) ($_POST['input_type'] ?? 'text'));
$scope = trim((string) ($_POST['scope'] ?? 'product'));

if ($name === '') {
    return ['ok' => false, 'error' => 'El nombre del atributo es obligatorio.'];
}

try {
    erp_catalog_insert_attribute($pdo, $name, $inputType, $scope);
    return ['ok' => true, 'message' => 'Atributo creado correctamente.'];
} catch (Throwable $e) {
    error_log('ERP catalog save_attribute: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e->getMessage() ?: 'No se pudo crear el atributo.'];
}
