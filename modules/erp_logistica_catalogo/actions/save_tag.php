<?php
require_once __DIR__ . '/_guard.php';
$guard = erp_logistica_catalogo_action_bootstrap(__FILE__, ['erp_log_cat_etiquetas.gestionar'], ['POST']);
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

if ($name === '') {
    return ['ok' => false, 'error' => 'El nombre de la etiqueta es obligatorio.'];
}

try {
    erp_catalog_insert_term($pdo, 'erp_product_tags', $name);
    return ['ok' => true, 'message' => 'Etiqueta creada correctamente.'];
} catch (Throwable $e) {
    error_log('ERP catalog save_tag: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e->getMessage() ?: 'No se pudo crear la etiqueta.'];
}
