<?php
declare(strict_types=1);

use App\Modulos\GestorModulos;

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../src/Modulos/GestorModulos.php';

if (!function_exists('core_action_require_permission')) {
    /** @param list<string> $methods */
    function core_action_require_permission(PDO $pdo, string $permission, array $methods = ['POST']): void
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (!in_array($method, $methods, true)) {
            http_response_code(405);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Método no permitido.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        $user = auth_get_current_user($pdo);
        $groupId = isset($user['group_id']) ? (int) $user['group_id'] : null;
        if (!$user || (int) ($user['id'] ?? 0) <= 0) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Sesión requerida.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        [$module, $permissionKey] = array_pad(explode('.', $permission, 2), 2, '');
        $manager = new GestorModulos($pdo, dirname(__DIR__));
        if ($module === '' || $permissionKey === '' || !$manager->tienePermiso($module, $permission, $groupId)) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Permiso insuficiente.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
    }
}
