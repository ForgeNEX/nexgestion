<?php
/** Aplica en una sola operación las capacidades de un área para un grupo. */

if (!isset($gestor_modulos)) {
    return ['ok' => false, 'error' => 'Gestor de módulos no disponible.'];
}

$slug = strtolower(trim((string) ($_POST['slug'] ?? '')));
$groupId = (int) ($_POST['group_id'] ?? 0);
$permissions = $_POST['permission_values'] ?? [];

if (!is_array($permissions)) {
    return ['ok' => false, 'error' => 'El bloque de permisos no es válido.'];
}

return $gestor_modulos->actualizarPermisosGrupo($slug, $groupId, $permissions);
