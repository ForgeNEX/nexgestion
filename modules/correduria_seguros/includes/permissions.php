<?php
/**
 * CORREDURÍA · Roles y permisos.
 * En producción el core resuelve permisos por grupo (`vista.permiso`); en el
 * preview simulamos la matriz global del CRM con un rol por sesión:
 *   admin  → todo
 *   agente → solo su cartera (los list-builders añaden agent_id = cs_agent_id())
 *   lectura→ ver y exportar, sin escribir
 * El rol se puede cambiar desde Ajustes (útil para probar la matriz).
 */

function cs_role(): string {
    $r = $_SESSION['cs_role'] ?? 'admin';
    return in_array($r, ['admin', 'agente', 'lectura'], true) ? $r : 'admin';
}

/** Agente vinculado a la sesión cuando el rol es "agente" (demo: primer agente). */
function cs_agent_id(): int {
    return (int)($_SESSION['cs_agent_id'] ?? 1);
}

/**
 * Permisos efectivos por rol. $perm usa los sufijos del manifest:
 * ver · crear · editar · eliminar · exportar · bulk · duplicar · gestionar ·
 * configurar · subir · anular · importar
 */
function cs_can(string $perm): bool {
    return match (cs_role()) {
        'admin'   => true,
        'agente'  => !in_array($perm, ['configurar', 'importar'], true),
        'lectura' => in_array($perm, ['ver', 'exportar'], true),
        default   => false,
    };
}

function cs_require(string $perm): void {
    if (!cs_can($perm)) {
        http_response_code(403);
        echo '<div class="p-4 text-red-600 text-sm">No tienes permiso para esta acción (' . s($perm) . ').</div>';
        exit;
    }
}

/** Cláusula de ámbito por rol para list-builders: '' o ' AND x.agent_id = N'. */
function cs_scope_sql(string $alias = ''): string {
    if (cs_role() !== 'agente') return '';
    $col = ($alias !== '' ? $alias . '.' : '') . 'agent_id';
    return ' AND ' . $col . ' = ' . cs_agent_id();
}
