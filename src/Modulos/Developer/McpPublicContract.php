<?php
declare(strict_types=1);

namespace App\Modulos\Developer;

/**
 * Marks a deliberately public contract for the tenant module-development MCP.
 *
 * Only classes carrying this attribute are discoverable. This is intentionally
 * opt-in: reflecting every core class would disclose implementation details.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class McpPublicContract
{
    /**
     * @param array<string, mixed> $definition
     */
    public function __construct(
        public string $id,
        public string $title,
        public string $category,
        public string $description,
        public string $resourceUri,
        public array $definition = [],
        public string $version = '1'
    ) {
    }
}
