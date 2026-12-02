<?php
declare(strict_types=1);

namespace App\UI\List;

use InvalidArgumentException;

/** Declaración de búsqueda de una superficie CoreList. */
final class ListSearch
{
    /** @param list<string> $fields */
    private function __construct(
        public readonly bool $enabled,
        public readonly string $strategy,
        public readonly string $parameter,
        public readonly string $placeholder,
        public readonly array $fields,
        public readonly int $debounceMs,
        public readonly string $disabledReason = ''
    ) {
        if (!$enabled) {
            if (trim($disabledReason) === '') {
                throw new InvalidArgumentException('Una búsqueda deshabilitada requiere una justificación.');
            }
            return;
        }

        if (!in_array($strategy, ['server', 'client'], true)) {
            throw new InvalidArgumentException('La estrategia de búsqueda CoreList no es válida.');
        }
        self::assertParameter($parameter);
        if (trim($placeholder) === '' || $fields === []) {
            throw new InvalidArgumentException('La búsqueda requiere placeholder y campos declarados.');
        }
        foreach ($fields as $field) {
            if (!is_string($field) || !preg_match('/^[a-z][a-z0-9_.-]*$/', $field)) {
                throw new InvalidArgumentException('Los campos de búsqueda deben usar identificadores seguros.');
            }
        }
        if ($debounceMs < 150 || $debounceMs > 2000) {
            throw new InvalidArgumentException('El debounce de búsqueda debe estar entre 150 y 2000 ms.');
        }
    }

    /** @param list<string> $fields */
    public static function server(string $parameter, string $placeholder, array $fields, int $debounceMs = 400): self
    {
        return new self(true, 'server', $parameter, $placeholder, array_values($fields), $debounceMs);
    }

    /** @param list<string> $fields */
    public static function client(string $parameter, string $placeholder, array $fields, int $debounceMs = 250): self
    {
        return new self(true, 'client', $parameter, $placeholder, array_values($fields), $debounceMs);
    }

    public static function disabled(string $reason): self
    {
        return new self(false, 'disabled', '', '', [], 0, trim($reason));
    }

    private static function assertParameter(string $parameter): void
    {
        if (!preg_match('/^[a-z][a-z0-9_]*$/', $parameter)) {
            throw new InvalidArgumentException('El parámetro de búsqueda no es válido.');
        }
    }
}
