<?php
declare(strict_types=1);

use App\Modulos\GestorModulos;

if (!function_exists('crm_guard_direct_action_request')) {
    function crm_guard_direct_action_request(PDO $pdo, string $rootPath): void
    {
        if (PHP_SAPI === 'cli') {
            return;
        }

        $script = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
        $actionsRoot = realpath($rootPath . '/actions');
        if ($script === false || $actionsRoot === false || !str_starts_with($script, $actionsRoot . DIRECTORY_SEPARATOR)) {
            return;
        }

        $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($script, strlen($actionsRoot) + 1));
        $publicEndpoints = [
            'booking/public_book.php',
            'booking/public_get_slots.php',
            'channels/inbound.php',
            'errors/report.php',
        ];
        if (in_array($relative, $publicEndpoints, true)) {
            return;
        }

        require_once $rootPath . '/auth.php';
        require_once $rootPath . '/src/Modulos/GestorModulos.php';
        // The session endpoint deliberately owns its complete method/auth/CSRF
        // contract so it can return its authoritative session payload.
        $sessionEndpointOwnsAuth = $relative === 'security/session.php';
        if (!$sessionEndpointOwnsAuth) {
            $user = auth_get_current_user($pdo);
            $groupId = isset($user['group_id']) ? (int) $user['group_id'] : null;
            if (!$user || (int) ($user['id'] ?? 0) <= 0) {
                crm_direct_action_gate_error(401, 'Sesión requerida.');
            }
        }

        // Las preferencias propias no conceden acceso a datos de terceros.
        $sessionOnly = [
            'notifications/count.php',
            'notifications/mark_read.php',
            'notifications/mark_all_read.php',
            'notifications/push_public_key.php',
            'notifications/push_subscribe.php',
            'notifications/push_test.php',
            'usuarios/save_setting.php',
            'perfil/twofa.php',
            'perfil/update.php',
            // El endpoint de seguridad solo expone estado de la sesión y su
            // handler valida método, contenido y CSRF antes de un keepalive.
            'security/session.php',
        ];
        if (in_array($relative, $sessionOnly, true)) {
            return;
        }

        $permissions = [
            'clients/activity_quick.php' => [['crm_core', 'clientes.ver']],
            'prospectos/activity_quick.php' => [['crm_core', 'prospectos.ver']],
            'prospectos/update.php' => [['crm_core', 'prospectos.editar']],
            'tareas/create.php' => [['crm_core', 'tareas.crear']],
            'tareas/toggle_status.php' => [['crm_core', 'tareas.editar']],
            'tareas/update_due_date.php' => [['crm_core', 'tareas.editar']],
            'tareas/entity_lookup.php' => [['crm_core', 'tareas.ver']],
            'tareas/subtasks.php' => [['crm_core', 'tareas.ver']],
            'tareas/thread_messages.php' => [['crm_core', 'tareas.ver']],
            'tickets/unread_count.php' => [['crm_core', 'tickets.ver']],
            'notas/thread_messages.php' => [['crm_core', 'notas.ver']],
            'knowledge/download_attachment.php' => [['crm_core', 'knowledge.ver']],
            'media/download.php' => [['crm_core', 'media.ver']],
            'media/resolve_from_path.php' => [['crm_core', 'media.ver']],
            'media/elfinder_connector.php' => [['crm_core', 'media.ver']],
            'configuracion/export_auditoria.php' => [['crm_core', 'configuracion_auditoria.exportar']],
            'configuracion/auditoria_observatorio.php' => [['crm_core', 'configuracion_auditoria.ver']],
            'configuracion/save_general.php' => [['crm_core', 'configuracion_general.gestionar']],
            'configuracion/save_portal_clientes.php' => [['crm_core', 'configuracion_portal_clientes.ver']],
            'configuracion_campos/save.php' => [['crm_core', 'configuracion_campos.gestionar']],
            'configuracion_seguridad/close_session.php' => [['crm_core', 'configuracion_seguridad.ver']],
            'configuracion_seguridad/first_setup_wizard.php' => [['crm_core', 'configuracion_seguridad.ver']],
            'configuracion_seguridad/run_migrations.php' => [['crm_core', 'configuracion_seguridad.ver']],
            'mail/download_attachment.php' => [['crm_core', 'configuracion_general.ver']],
            'mail/sync_now_action.php' => [['crm_core', 'configuracion_general.ver']],
            'usuarios/profile.php' => [
                ['crm_core', 'configuracion_usuarios.ver'],
                ['crm_core', 'usuarios.ver'],
            ],
        ];

        if (!isset($permissions[$relative])) {
            crm_direct_action_gate_error(403, 'Esta acción debe ejecutarse mediante el router autorizado.');
        }

        $manager = new GestorModulos($pdo, $rootPath);
        foreach ($permissions[$relative] as [$module, $permission]) {
            if ($manager->tienePermiso($module, $permission, $groupId)) {
                return;
            }
        }

        crm_direct_action_gate_error(403, 'Permiso insuficiente.');
    }
}

if (!function_exists('crm_direct_action_gate_error')) {
    function crm_direct_action_gate_error(int $status, string $message): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
