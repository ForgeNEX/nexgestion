<?php
declare(strict_types=1);

namespace App\Api\Resources;

use App\Api\PortalSession;
use App\Api\Response;
use App\Modulos\GestorModulos;
use PDO;

require_once __DIR__ . '/../../src/Modulos/GestorModulos.php';

final class PortalModulesResource
{
    private GestorModulos $modules;

    public function __construct(private PDO $pdo)
    {
        $this->modules = new GestorModulos($pdo, dirname(__DIR__, 2));
    }

    public function operation(string $slug, string $operation): never
    {
        $session = PortalSession::requireClient();
        $resolved = $this->modules->resolverOperacionPortalMobile(
            $slug,
            $operation,
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
        );
        if (!is_array($resolved)) Response::notFound('Operación de portal no disponible');
        $handler = require (string) $resolved['adapter_path'];
        if (!is_callable($handler)) Response::error('El módulo de portal no está disponible.', 503);
        try {
            $result = $handler([
                'pdo' => $this->pdo,
                'session' => $session,
                'operation' => $resolved['operation'],
            ]);
        } catch (\Throwable $exception) {
            error_log('Error en portal_mobile ' . (string) $resolved['slug'] . ': ' . $exception->getMessage());
            Response::error('No se pudo completar la operación del módulo.', 500);
        }
        if (!is_array($result)) Response::error('El módulo devolvió una respuesta no válida.', 500);
        if (isset($result['_error'])) Response::error((string) $result['_error'], (int) ($result['_status'] ?? 400));
        Response::ok($result);
    }
}
