<?php
declare(strict_types=1);

namespace App\Modulos\Developer;

/**
 * Declares a reviewed Markdown resource that is safe for external module
 * developers. The source path remains private implementation metadata.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class McpPublicGuide
{
    /**
     * @param array<int, string> $contractIds
     */
    public function __construct(
        public string $id,
        public string $title,
        public string $description,
        public string $resourceUri,
        public string $sourcePath,
        public array $contractIds = [],
        public string $version = '1',
        public int $order = 0
    ) {
    }
}
