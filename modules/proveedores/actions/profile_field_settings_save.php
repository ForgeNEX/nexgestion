<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_ajustes.gestionar', 'prov_section_settings.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;

$seccion = trim($_POST['seccion'] ?? '');

$allowedSections = ['datos', 'contactos', 'productos', 'pedidos', 'documentos', 'evaluacion'];
try {
    $st = $pdo->query('SELECT slug FROM prov_profile_sections');
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $slug) {
        if (!in_array($slug, $allowedSections, true)) $allowedSections[] = $slug;
    }
} catch (Throwable $e) {}

if (!in_array($seccion, $allowedSections, true)) {
    return ['ok' => false, 'error' => 'Sección no válida.'];
}

$visibleFields   = $_POST['visible']   ?? [];
$requeridoFields = $_POST['requerido'] ?? [];

$allCampos = !empty($_POST['all_campos'])
    ? array_filter(array_map('trim', explode(',', $_POST['all_campos'])))
    : array_unique(array_merge(array_keys($visibleFields), array_keys($requeridoFields)));

if (empty($allCampos)) {
    return ['ok' => false, 'error' => 'No se recibieron campos para guardar.'];
}

try {
    $driverName = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    foreach ($allCampos as $campo) {
        $campo = preg_replace('/[^a-z0-9_]/', '', $campo);
        if ($campo === '') continue;
        $visible   = isset($visibleFields[$campo])   ? 1 : 0;
        $requerido = isset($requeridoFields[$campo]) ? 1 : 0;

        if ($driverName === 'mysql') {
            $pdo->prepare('INSERT INTO prov_section_settings (seccion, campo, visible, requerido) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE visible=VALUES(visible), requerido=VALUES(requerido)')
                ->execute([$seccion, $campo, $visible, $requerido]);
        } else {
            $pdo->prepare('INSERT OR REPLACE INTO prov_section_settings (seccion, campo, visible, requerido) VALUES (?,?,?,?)')
                ->execute([$seccion, $campo, $visible, $requerido]);
        }
    }
    return ['ok' => true, 'message' => 'Configuración de sección guardada correctamente.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al guardar la configuración.'];
}
