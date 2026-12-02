<?php

declare(strict_types=1);

namespace App\Api\Resources;

use App\Api\RequestContext;
use App\Api\Response;
use App\Modulos\GestorModulos;
use PDO;
use Throwable;

require_once __DIR__ . '/../../src/Modulos/GestorModulos.php';

final class CompanionModulesResource
{
    private GestorModulos $modules;

    public function __construct(private PDO $pdo)
    {
        $this->modules = new GestorModulos($pdo, dirname(__DIR__, 2));
    }

    public function operation(string $slug, string $operation): never
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $resolved = $this->modules->resolverOperacionCompanion($slug, $operation, $method);
        if (!is_array($resolved)) {
            Response::notFound('Operación de companion no disponible');
        }

        $adapter = (string) ($resolved['adapter_path'] ?? '');
        if ($adapter === '' || !is_file($adapter)) {
            Response::error('Adapter de companion no encontrado', 500);
        }

        $rawBody = RequestContext::rawBody();
        $body = $rawBody === '' ? [] : json_decode($rawBody, true);
        if (!is_array($body)) {
            Response::error('JSON inválido', 400);
        }

        try {
            $handler = require $adapter;
            if (!is_callable($handler)) {
                Response::error('El adapter de companion no es invocable', 500);
            }
            $result = $handler($this->pdo, [
                'module' => $resolved['module'],
                'operation' => $operation,
                'method' => $method,
                'payload' => $body,
                'raw_body' => $rawBody,
            ]);
            if (!is_array($result)) {
                Response::error('Respuesta inválida del adapter de companion', 500);
            }
            if (isset($result['_error'])) {
                Response::error((string) $result['_error'], (int) ($result['_status'] ?? 400));
            }
            Response::ok($result);
        } catch (Throwable $e) {
            error_log('[companion] ' . $e->getMessage());
            Response::error('Error procesando la operación de companion', 500);
        }
    }
}
