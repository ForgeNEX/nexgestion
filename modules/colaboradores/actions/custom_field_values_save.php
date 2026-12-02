<?php
require_once __DIR__ . '/_guard.php';
$guard = Colaboradores_action_bootstrap(__FILE__, ['colaboradores_perfil.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$colId   = (int)($_POST['colaborador_id'] ?? 0);
$seccion = trim($_POST['seccion'] ?? '');

if ($colId <= 0) return ['ok' => false, 'error' => 'Colaborador no válido.'];

$allowedSections = ['perfil', 'empresa', 'rol', 'contratos', 'evaluacion', 'facturacion', 'dashboard', 'clientes'];
try {
    $st = $pdo->query('SELECT slug FROM col_profile_sections');
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $slug) {
        if (!in_array($slug, $allowedSections, true)) $allowedSections[] = $slug;
    }
} catch (Throwable $e) {}
if (!in_array($seccion, $allowedSections, true)) return ['ok' => false, 'error' => 'Sección no válida.'];

// Check collaborator exists
try {
    $st = $pdo->prepare('SELECT id FROM col_colaboradores WHERE id = ?');
    $st->execute([$colId]);
    if (!$st->fetchColumn()) return ['ok' => false, 'error' => 'Colaborador no encontrado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al verificar el colaborador.'];
}

// Load custom fields for this section
$fields = [];
try {
    $st = $pdo->prepare('SELECT id, campo_nombre, campo_label, campo_tipo, requerido FROM col_custom_fields WHERE seccion = ? ORDER BY orden ASC');
    $st->execute([$seccion]);
    $fields = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al cargar los campos personalizados.'];
}

if (empty($fields)) {
    return ['ok' => true, 'message' => 'No hay campos personalizados para guardar.'];
}

$driverName = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
$errors = [];

try {
    foreach ($fields as $field) {
        $fieldId  = (int)$field['id'];
        $key      = 'cfv_' . $fieldId;
        $rawValue = $_POST[$key] ?? null;

        if ($field['campo_tipo'] === 'checkbox') {
            $valor = isset($_POST[$key]) ? '1' : '0';
        } elseif ($rawValue === null || $rawValue === '') {
            if ($field['requerido']) {
                $errors[] = "El campo \"{$field['campo_label']}\" es obligatorio.";
                continue;
            }
            $valor = null;
        } else {
            $valor = is_array($rawValue) ? implode(',', $rawValue) : trim((string)$rawValue);
        }

        if ($driverName === 'mysql') {
            $pdo->prepare('
                INSERT INTO col_custom_field_values (colaborador_id, custom_field_id, valor)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE valor = VALUES(valor), updated_at = NOW()
            ')->execute([$colId, $fieldId, $valor]);
        } else {
            $pdo->prepare('
                INSERT OR REPLACE INTO col_custom_field_values (colaborador_id, custom_field_id, valor, updated_at)
                VALUES (?, ?, ?, CURRENT_TIMESTAMP)
            ')->execute([$colId, $fieldId, $valor]);
        }
    }
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al guardar los valores de los campos personalizados.'];
}

if (!empty($errors)) {
    return ['ok' => false, 'error' => 'Campos obligatorios faltantes: ' . implode(', ', $errors), 'validation_errors' => $errors];
}

return ['ok' => true, 'message' => 'Campos personalizados guardados correctamente.'];
