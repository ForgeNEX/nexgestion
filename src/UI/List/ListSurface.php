<?php
declare(strict_types=1);

namespace App\UI\List;

use InvalidArgumentException;

/**
 * Identidad y atributos transversales de una superficie CoreList.
 * No contiene SQL, URLs ni reglas de dominio.
 */
final class ListSurface
{
    public function __construct(
        public readonly string $id,
        public readonly string $preferencesKey = '',
        public readonly string $contractVersion = 'v1'
    ) {
        if (!preg_match('/^[a-z][a-z0-9_-]*$/', $id)) {
            throw new InvalidArgumentException('El id de superficie debe ser un slug seguro.');
        }
        if (!in_array($contractVersion, ['v1', 'v2'], true)) {
            throw new InvalidArgumentException('La version de contrato CoreList no es valida.');
        }
    }

    /** @return array<string, string> */
    public function rootAttributes(): array
    {
        return [
            'data-core-list' => $this->id,
            'data-core-list-contract' => $this->contractVersion,
            'data-core-list-preferences' => $this->resolvedPreferencesKey(),
        ];
    }

    /** @return array<string, string> */
    public function toggleAttributes(string $panel): array
    {
        $this->assertPanel($panel);
        return ['data-core-list-toggle' => $panel];
    }

    /** @return array<string, string> */
    public function panelAttributes(string $panel, string $preferencesKey = ''): array
    {
        $this->assertPanel($panel);
        $attributes = ['data-core-list-panel' => $panel];
        if (trim($preferencesKey) !== '') {
            $attributes['data-core-list-panel-preferences'] = trim($preferencesKey);
        }

        return $attributes;
    }

    /** @return array<string, string> */
    public function columnToggleAttributes(string $columnId): array
    {
        if (!preg_match('/^[a-z][a-z0-9_-]*$/', $columnId)) {
            throw new InvalidArgumentException('El id de columna debe ser un slug seguro.');
        }

        return ['data-core-list-column-toggle' => $columnId];
    }

    public function resolvedPreferencesKey(): string
    {
        return $this->preferencesKey !== '' ? $this->preferencesKey : 'core-list:' . $this->id;
    }

    private function assertPanel(string $panel): void
    {
        if (!in_array($panel, ['filters', 'columns'], true)) {
            throw new InvalidArgumentException('El panel CoreList no esta soportado.');
        }
    }
}
