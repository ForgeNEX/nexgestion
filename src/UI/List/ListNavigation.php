<?php
declare(strict_types=1);

namespace App\UI\List;

use InvalidArgumentException;

/** Frontera de navegación HTMX de una superficie CoreList. */
final class ListNavigation
{
    public function __construct(
        public readonly string $endpoint,
        public readonly string $pushUrl,
        public readonly string $target = '#main-content',
        public readonly string $swap = 'innerHTML'
    ) {
        if (trim($endpoint) === '' || trim($pushUrl) === '' || str_contains($endpoint, "\n") || str_contains($pushUrl, "\n")) {
            throw new InvalidArgumentException('CoreList requiere endpoint y URL canónica válidos.');
        }
        if (!preg_match('/^#[A-Za-z][A-Za-z0-9_-]*$/', $target)) {
            throw new InvalidArgumentException('El target HTMX debe ser un selector de id seguro.');
        }
        if (!in_array($swap, ['innerHTML', 'outerHTML'], true)) {
            throw new InvalidArgumentException('La estrategia de swap CoreList no está soportada.');
        }
    }
}
