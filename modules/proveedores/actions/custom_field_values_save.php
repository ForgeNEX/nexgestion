<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_perfil.editar'], ['POST']);
if (!$guard['ok']) return $guard;

$entidadId = (int)($_POST['entidad_id'] ?? $_POST['proveedor_id'] ?? 0);
$entidad   = trim($_POST['entidad'] ?? 'proveedor');
if ($entidadId <= 0) return ['ok' => false, 'error' => 'ID no válido.'];

try {
    $st = $pdo->prepare('SELECT * FROM prov_custom_fields WHERE entidad = ? AND visible = 1 ORDER BY orden ASC');
    $st->execute([$entidad]);
    $campos = $st->fetchAll(PDO::FETCH_ASSOC);

    // Si el formulario declara qué campos envía (cf_submitted[]), solo se guardan esos.
    // Evita que un form parcial (p.ej. la pestaña de un solo campo del perfil) borre los valores del resto.
    $submittedIds = array_map('intval', (array)($_POST['cf_submitted'] ?? []));

    $errors = [];
    $ups = $pdo->prepare('INSERT INTO prov_custom_field_values (field_id, entidad_id, valor) VALUES (?,?,?) ON DUPLICATE KEY UPDATE valor=VALUES(valor)');
    foreach ($campos as $cf) {
        if (!empty($submittedIds) && !in_array((int)$cf['id'], $submittedIds, true)) continue;
        $key   = 'cfv_' . $cf['id'];
        $valor = trim($_POST[$key] ?? '');
        if ($cf['tipo'] === 'checkbox') $valor = isset($_POST[$key]) ? '1' : '0';
        if ((int)$cf['obligatorio'] && $valor === '') {
            $errors[] = $cf['label'] . ' es obligatorio.';
            continue;
        }
        $ups->execute([(int)$cf['id'], $entidadId, $valor]);
    }
    if (!empty($errors)) return ['ok' => false, 'error' => implode(' ', $errors)];
    return ['ok' => true, 'message' => 'Campos personalizados guardados.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al guardar los valores.'];
}
