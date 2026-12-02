<?php
require_once __DIR__ . '/_guard.php';
$guard = erp_logistica_catalogo_action_bootstrap(__FILE__, ['erp_log_cat_tipos.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';

erp_catalog_ensure_schema($pdo);

$name = trim((string) ($_POST['name'] ?? ''));
if ($name === '') {
    return ['ok' => false, 'error' => 'El nombre del tipo es obligatorio.'];
}

try {
    erp_catalog_insert_term($pdo, 'erp_product_types', $name);
    return ['ok' => true, 'message' => 'Tipo creado correctamente.'];
} catch (Throwable $e) {
    error_log('ERP catalog save_type: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e->getMessage() !== '' ? $e->getMessage() : 'No se pudo guardar el tipo.'];
}
