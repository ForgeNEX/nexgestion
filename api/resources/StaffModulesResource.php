<?php
/**
 * Descubrimiento y ejecución controlada de contratos móviles de módulos.
 */

namespace App\Api\Resources;

use App\Api\Response;
use App\Api\StaffSession;
use App\Modulos\GestorModulos;
use PDO;

require_once __DIR__ . '/../../src/Modulos/GestorModulos.php';

final class StaffModulesResource
{
    private GestorModulos $modules;

    public function __construct(
        private PDO $pdo,
        private array $apiKey
    ) {
        $this->modules = new GestorModulos($pdo, dirname(__DIR__, 2));
    }

    public function index(): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $items = $this->modules->obtenerModulosStaffMobile((int) ($session['group_id'] ?? 0));
        Response::json(['ok' => true, 'items' => $items, 'count' => count($items)]);
    }

    public function operation(string $slug, string $operation): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $resolved = $this->modules->resolverOperacionStaffMobile(
            $slug,
            $operation,
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            (int) ($session['group_id'] ?? 0)
        );
        if (!is_array($resolved)) {
            Response::forbidden('Módulo, operación o permiso no disponible para la app móvil.');
        }

        $adapter = require (string) $resolved['adapter_path'];
        if (!is_callable($adapter)) {
            error_log('Adaptador staff_mobile inválido para módulo ' . (string) $resolved['slug']);
            Response::error('El módulo móvil no está disponible.', 503);
        }

        try {
            $result = $adapter([
                'pdo' => $this->pdo,
                'session' => $session,
                'operation' => (string) $resolved['operation'],
                'screen_type' => (string) ($resolved['screen_type'] ?? ''),
                'capabilities' => is_array($resolved['capabilities'] ?? null) ? $resolved['capabilities'] : [],
                'payload' => $this->jsonBody(),
            ]);
        } catch (\Throwable $exception) {
            error_log('Error en adaptador staff_mobile ' . (string) $resolved['slug'] . ': ' . $exception->getMessage());
            Response::error('No se pudo completar la operación del módulo.', 500);
        }

        if (!is_array($result)) {
            Response::error('El módulo devolvió una respuesta no válida.', 500);
        }
        if (isset($result['_error'])) {
            $status = (int) ($result['_status'] ?? 400);
            Response::error((string) $result['_error'], max(400, min(599, $status)));
        }
        Response::ok($result);
    }

    /** @return array<string, mixed> */
    private function jsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            Response::validation('JSON inválido.');
        }
        return $decoded;
    }
}
