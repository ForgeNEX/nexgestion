<?php
declare(strict_types=1);

namespace App\Modulos\Developer;

use LogicException;
use ReflectionClass;

/**
 * Discovers explicit, readable documentation for external module developers.
 *
 * This never exposes an arbitrary repository path: every descriptor names a
 * reviewed Markdown source and only its public text is returned through MCP.
 */
final class PublicModuleGuideCatalog
{
    public function __construct(private ?string $projectRoot = null, private ?string $guidesPath = null)
    {
    }

    /** @return array<int, array{id:string,uri:string,name:string,description:string,mimeType:string,version:string,contract_ids:array<int,string>}> */
    public function all(): array
    {
        return array_map(static fn(array $guide): array => [
            'id' => $guide['id'],
            'uri' => $guide['uri'],
            'name' => $guide['name'],
            'description' => $guide['description'],
            'mimeType' => 'text/markdown',
            'version' => $guide['version'],
            'contract_ids' => $guide['contract_ids'],
        ], $this->definitions());
    }

    /** @return array{uri:string,mimeType:string,text:string}|null */
    public function read(string $uri): ?array
    {
        foreach ($this->definitions() as $guide) {
            if ($guide['uri'] !== $uri) {
                continue;
            }
            $root = realpath($this->projectRoot ?? dirname(__DIR__, 3));
            if ($root === false) {
                return null;
            }
            $path = realpath($root . DIRECTORY_SEPARATOR . $guide['path']);
            if ($path === false || !str_starts_with($path, $root . DIRECTORY_SEPARATOR)) {
                return null;
            }
            $text = file_get_contents($path);
            if (!is_string($text)) {
                return null;
            }
            return ['uri' => $guide['uri'], 'mimeType' => 'text/markdown', 'text' => $text];
        }
        return null;
    }

    /** @return array<int, array{id:string,uri:string,name:string,description:string,path:string,version:string,contract_ids:array<int,string>,order:int}> */
    private function definitions(): array
    {
        $guidesPath = $this->guidesPath ?? __DIR__ . '/Guides';
        $realGuidesPath = realpath($guidesPath);
        if ($realGuidesPath === false || !is_dir($realGuidesPath)) {
            return [];
        }

        foreach (glob($realGuidesPath . DIRECTORY_SEPARATOR . '*.php') ?: [] as $file) {
            require_once $file;
        }

        $guides = [];
        foreach (get_declared_classes() as $className) {
            $class = new ReflectionClass($className);
            $fileName = $class->getFileName();
            if (!is_string($fileName) || dirname($fileName) !== $realGuidesPath) {
                continue;
            }
            $attributes = $class->getAttributes(McpPublicGuide::class);
            if (count($attributes) !== 1) {
                continue;
            }
            /** @var McpPublicGuide $metadata */
            $metadata = $attributes[0]->newInstance();
            if (isset($guides[$metadata->id])) {
                throw new LogicException('Identificador de guía MCP pública duplicado.');
            }
            $guides[$metadata->id] = [
                'id' => $metadata->id,
                'uri' => $metadata->resourceUri,
                'name' => $metadata->title,
                'description' => $metadata->description,
                'path' => $metadata->sourcePath,
                'version' => $metadata->version,
                'contract_ids' => $metadata->contractIds,
                'order' => $metadata->order,
            ];
        }
        uasort($guides, static fn(array $left, array $right): int => [$left['order'], $left['id']] <=> [$right['order'], $right['id']]);
        return array_values($guides);
    }
}
