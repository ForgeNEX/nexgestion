<?php
/** Aplica o previsualiza una plantilla de permisos para varios grupos. */

if (!isset($gestor_modulos)) {
    return ['ok' => false, 'error' => 'Gestor de módulos no disponible.'];
}

$groupIds = $_POST['group_ids'] ?? [];
if (!is_array($groupIds)) {
    $groupIds = [$groupIds];
}
$template = strtolower(trim((string) ($_POST['permission_template'] ?? '')));
$sourceGroupId = (int) ($_POST['source_group_id'] ?? 0);
$mode = strtolower(trim((string) ($_POST['bulk_mode'] ?? 'preview')));

$result = $mode === 'apply'
    ? $gestor_modulos->aplicarPlantillaPermisosMasivos($groupIds, $template, $sourceGroupId > 0 ? $sourceGroupId : null)
    : $gestor_modulos->previsualizarPlantillaPermisosMasivos($groupIds, $template, $sourceGroupId > 0 ? $sourceGroupId : null);

if (!empty($result['ok']) && $mode === 'apply' && isset($pdo, $current_user)) {
    audit_log_staff_action($pdo, (int) ($current_user['id'] ?? 0), isset($current_group_id) ? (int) $current_group_id : null, 'configuracion_seguridad', 'apply_permission_template', [
        'group_ids' => array_values(array_map('intval', $groupIds)),
        'template' => $template,
        'source_group_id' => $sourceGroupId,
        'changes' => $result['changes'] ?? [],
    ]);
}

return $result;
