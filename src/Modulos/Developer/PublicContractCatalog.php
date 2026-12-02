<?php
declare(strict_types=1);

namespace App\Modulos\Developer;

use LogicException;
use ReflectionClass;

/**
 * Discovers the small, explicit set of contracts that external module agents
 * may consume. It never traverses the general core namespace.
 */
final class PublicContractCatalog
{
    public function __construct(private ?string $contractsPath = null)
    {
    }

    /** @return array<int, array<string, mixed>> */
    public function all(): array
    {
        require_once __DIR__ . '/PublicModuleExtensionCatalog.php';
        $contractsPath = $this->contractsPath ?? __DIR__ . '/Contracts';
        $realContractsPath = realpath($contractsPath);
        if ($realContractsPath === false || !is_dir($realContractsPath)) {
            return [];
        }

        foreach (glob($realContractsPath . DIRECTORY_SEPARATOR . '*.php') ?: [] as $file) {
            require_once $file;
        }

        $contracts = [];
        foreach (get_declared_classes() as $className) {
            $class = new ReflectionClass($className);
            $fileName = $class->getFileName();
            if (!is_string($fileName) || dirname($fileName) !== $realContractsPath) {
                continue;
            }
            $attributes = $class->getAttributes(McpPublicContract::class);
            if (count($attributes) !== 1) {
                continue;
            }
            /** @var McpPublicContract $metadata */
            $metadata = $attributes[0]->newInstance();
            if (isset($contracts[$metadata->id])) {
                throw new LogicException('Identificador de contrato MCP público duplicado.');
            }
            $definition = $metadata->definition;
            if ($class->hasMethod('mcpDefinition')) {
                $definitionMethod = $class->getMethod('mcpDefinition');
                if (!$definitionMethod->isPublic() || !$definitionMethod->isStatic() || $definitionMethod->getNumberOfRequiredParameters() !== 0) {
                    throw new LogicException('El proveedor de definición MCP pública debe ser público, estático y sin parámetros obligatorios.');
                }
                $definition = $definitionMethod->invoke(null);
                if (!is_array($definition)) {
                    throw new LogicException('El proveedor de definición MCP pública debe devolver un array.');
                }
            }
            $contracts[$metadata->id] = [
                'id' => $metadata->id,
                'title' => $metadata->title,
                'category' => $metadata->category,
                'description' => $metadata->description,
                'version' => $metadata->version,
                'resource_uri' => $metadata->resourceUri,
                'definition' => $definition,
            ];
        }

        ksort($contracts, SORT_STRING);
        return array_values($contracts);
    }

    /** @return array<string, mixed>|null */
    public function find(string $id): ?array
    {
        foreach ($this->all() as $contract) {
            if (($contract['id'] ?? null) === $id) {
                return $contract;
            }
        }
        return null;
    }
}
