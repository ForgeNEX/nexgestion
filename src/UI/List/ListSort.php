<?php
declare(strict_types=1);

namespace App\UI\List;

use InvalidArgumentException;

/** Whitelist de orden de una superficie CoreList. */
final class ListSort
{
    /** @var array<string, string> */
    public readonly array $options;
    public readonly bool $enabled;

    /** @param array<string, string> $options */
    public function __construct(
        array $options,
        public readonly string $default,
        public readonly string $parameter = 'sort',
        public readonly string $disabledReason = ''
    ) {
        $this->options = $options;
        $this->enabled = $options !== [];

        if (!$this->enabled) {
            if (trim($disabledReason) === '') {
                throw new InvalidArgumentException('Un orden deshabilitado requiere una justificación.');
            }
            return;
        }

        if (!preg_match('/^[a-z][a-z0-9_]*$/', $parameter)) {
            throw new InvalidArgumentException('El parámetro de orden no es válido.');
        }
        foreach ($options as $value => $label) {
            if (!preg_match('/^[a-z][a-z0-9_-]*$/', (string) $value) || trim((string) $label) === '') {
                throw new InvalidArgumentException('Las opciones de orden deben tener valor seguro y etiqueta.');
            }
        }
        if (!array_key_exists($default, $options)) {
            throw new InvalidArgumentException('El orden predeterminado debe pertenecer a la whitelist.');
        }
    }

    public static function disabled(string $reason): self
    {
        return new self([], '', 'sort', trim($reason));
    }

    public function accepts(string $value): bool
    {
        return $this->enabled ? array_key_exists($value, $this->options) : $value === '';
    }
}
