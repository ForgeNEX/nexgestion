<?php
require_once __DIR__ . '/_guard.php';
$guard = Colaboradores_action_bootstrap(__FILE__, ['col_section_settings.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$groupId = isset($current_group_id) ? (int)$current_group_id : (int)($_SESSION['group_id'] ?? 0);
$isAdmin = isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')
    ? $gestor_modulos->tienePermiso('colaboradores', 'col_section_settings.gestionar', $groupId)
    : false;
if (!$isAdmin) return ['ok' => false, 'error' => 'Acceso denegado.'];

$seccion = trim($_POST['seccion'] ?? '');

// Build allowed sections dynamically (system + custom)
$allowedSections = ['perfil', 'empresa', 'rol', 'contratos', 'evaluacion', 'facturacion', 'dashboard', 'clientes'];
try {
    $st = $pdo->query('SELECT slug FROM col_profile_sections');
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $slug) {
        if (!in_array($slug, $allowedSections, true)) $allowedSections[] = $slug;
    }
} catch (Throwable $e) {}

if (!in_array($seccion, $allowedSections, true)) {
    return ['ok' => false, 'error' => 'Sección no válida.'];
}

// Fields come as: visible[campo] and requerido[campo]
$visibleFields   = $_POST['visible']   ?? [];
$requeridoFields = $_POST['requerido'] ?? [];

// Use all_campos to know the complete set of fields for this section
// This handles the case when all checkboxes are unchecked (they don't appear in POST)
$allCamposFromPost = !empty($_POST['all_campos'])
    ? array_filter(array_map('trim', explode(',', $_POST['all_campos'])))
    : [];
$allCampos = !empty($allCamposFromPost)
    ? $allCamposFromPost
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
            $pdo->prepare('
                INSERT INTO col_section_settings (seccion, campo, visible, requerido)
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE visible = VALUES(visible), requerido = VALUES(requerido)
            ')->execute([$seccion, $campo, $visible, $requerido]);
        } else {
            $pdo->prepare('
                INSERT OR REPLACE INTO col_section_settings (seccion, campo, visible, requerido)
                VALUES (?, ?, ?, ?)
            ')->execute([$seccion, $campo, $visible, $requerido]);
        }
    }
    return ['ok' => true, 'message' => 'Configuración de sección guardada correctamente.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al guardar la configuración.'];
}
