<?php
declare(strict_types=1);

namespace App\Api\Resources;

use App\Api\Auth;
use App\Api\Response;
use App\Extracciones\ExtractionService;
use PDO;
use RuntimeException;
use Throwable;

final class ExtractionsResource
{
    public function __construct(private PDO $pdo, private array $apiKey) {}

    public function index(): never
    {
        Auth::requireScope($this->apiKey, 'extractions:read');
        try {
            Response::ok($this->service()->list($_GET), 'Extracciones cargadas');
        } catch (Throwable) {
            Response::error('No se pudieron cargar las extracciones.', 500, [], 'extractions_internal_error');
        }
    }

    public function show(int $id): never
    {
        Auth::requireScope($this->apiKey, 'extractions:read');
        $record = $this->service()->detail($id);
        if ($record === null) { Response::notFound('Extracción'); }
        Response::ok($record, 'Detalle de extracción');
    }

    public function update(int $id): never
    {
        Auth::requireScope($this->apiKey, 'extractions:write');
        try { Response::ok($this->service()->update($id, $this->jsonBody(), $this->actorReference()), 'Extracción actualizada'); }
        catch (RuntimeException $e) { Response::validation($e->getMessage()); }
    }

    public function registerContactAttempt(int $id): never
    {
        Auth::requireScope($this->apiKey, 'extractions:write');
        try { Response::ok($this->service()->registerContactAttempt($id, $this->jsonBody(), $this->actorReference()), 'Contacto registrado'); }
        catch (RuntimeException $e) { Response::validation($e->getMessage()); }
    }

    private function service(): ExtractionService { return new ExtractionService($this->pdo); }
    private function actorReference(): string { return (string) ($this->apiKey['key_prefix'] ?? $this->apiKey['name'] ?? 'api-key'); }
    private function jsonBody(): array { $raw = file_get_contents('php://input'); $body = is_string($raw) ? json_decode($raw, true) : null; return is_array($body) ? $body : []; }
}
