<?php
declare(strict_types=1);

namespace App\UI\List;

use Closure;
use InvalidArgumentException;

final class ListAction
{
    private readonly Closure $visibleWhen;
    private readonly Closure $attributes;
    private readonly Closure $fields;

    /** @param callable(array<string, mixed>): bool|null $visibleWhen */
    /** @param callable(array<string, mixed>): array<string, scalar>|null $attributes */
    /** @param callable(array<string, mixed>): array<string, scalar>|null $fields */
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        ?callable $visibleWhen = null,
        ?callable $attributes = null,
        public readonly string $variant = 'secondary',
        public readonly ?string $icon = null,
        public readonly string $mode = 'action',
        ?callable $fields = null
    ) {
        if (!preg_match('/^[a-z][a-z0-9_-]*$/', $id)) {
            throw new InvalidArgumentException('El id de accion debe ser un slug seguro.');
        }
        if (trim($label) === '') {
            throw new InvalidArgumentException('La etiqueta de accion es obligatoria.');
        }
        if (!in_array($variant, ['primary', 'secondary', 'danger'], true)) {
            throw new InvalidArgumentException('La variante de accion no es valida.');
        }
        if ($icon !== null && !preg_match('/^[a-z][a-z0-9-]*$/', $icon)) {
            throw new InvalidArgumentException('El icono de accion no es valido.');
        }
        if (!in_array($mode, ['action', 'post'], true)) {
            throw new InvalidArgumentException('El modo de accion no es valido.');
        }

        $this->visibleWhen = Closure::fromCallable($visibleWhen ?? static fn(array $row): bool => true);
        $this->attributes = Closure::fromCallable($attributes ?? static fn(array $row): array => []);
        $this->fields = Closure::fromCallable($fields ?? static fn(array $row): array => []);
    }

    /**
     * Declara una mutación POST con fallback HTML y atributos HTMX que el
     * dominio ya autorizó. CoreList solo compone formulario, campos y botón.
     *
     * @param callable(array<string, mixed>): array<string, scalar> $formAttributes
     * @param callable(array<string, mixed>): array<string, scalar> $fields
     * @param callable(array<string, mixed>): bool|null $visibleWhen
     */
    public static function post(
        string $id,
        string $label,
        callable $formAttributes,
        callable $fields,
        ?callable $visibleWhen = null,
        string $variant = 'secondary',
        ?string $icon = null
    ): self {
        return new self($id, $label, $visibleWhen, $formAttributes, $variant, $icon, 'post', $fields);
    }

    /** @param array<string, mixed> $row */
    public function isVisible(array $row): bool
    {
        return (bool) ($this->visibleWhen)($row);
    }

    /** @param array<string, mixed> $row @return array<string, scalar> */
    public function resolveAttributes(array $row): array
    {
        $attributes = ($this->attributes)($row);
        if (!is_array($attributes)) {
            throw new InvalidArgumentException('Los atributos de accion deben devolverse como array.');
        }

        return $attributes;
    }

    public function isPost(): bool
    {
        return $this->mode === 'post';
    }

    /** @param array<string, mixed> $row @return array<string, scalar> */
    public function resolveFields(array $row): array
    {
        $fields = ($this->fields)($row);
        if (!is_array($fields)) {
            throw new InvalidArgumentException('Los campos de accion deben devolverse como array.');
        }
        foreach ($fields as $name => $value) {
            if (!is_string($name) || preg_match('/^[a-zA-Z][a-zA-Z0-9_\\-]*(?:\\[\\])?$/', $name) !== 1 || !is_scalar($value)) {
                throw new InvalidArgumentException('Los campos de accion deben tener nombres y valores escalares seguros.');
            }
        }

        return $fields;
    }
}
