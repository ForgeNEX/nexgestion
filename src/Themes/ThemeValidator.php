<?php

declare(strict_types=1);

namespace App\Themes;

final class ThemeValidator
{
    private const SAFE_SCALAR = '/^[^{};<>]*(?:\{[a-zA-Z0-9_.\-]+\}[^{};<>]*)*$/';

    public function validate(array $theme): array
    {
        $errors = [];
        $warnings = [];
        $slug = strtolower(trim((string) ($theme['slug'] ?? '')));
        if ($slug === '' || preg_match('/^[a-z0-9\-]+$/', $slug) !== 1) {
            $errors[] = 'El tema debe incluir un slug válido.';
        }

        $version = (string) ($theme['schemaVersion'] ?? $theme['schema'] ?? ThemeSchema::LEGACY_VERSION);
        if (!in_array($version, [ThemeSchema::LEGACY_VERSION, ThemeSchema::VERSION, 'design-v1', 'design-v2'], true)) {
            $errors[] = 'Versión de esquema no soportada: ' . $version;
        }
        $extends = trim((string) ($theme['extends'] ?? ''));
        if ($version === ThemeSchema::VERSION && $extends !== '' && !ThemeSchema::hasPreset($extends)) {
            $errors[] = 'Preset de tema no soportado: ' . $extends;
        }

        $tokens = $theme['tokens'] ?? null;
        if (!is_array($tokens)) {
            $errors[] = 'El campo tokens debe ser un objeto.';
        } else {
            $this->validateNode($tokens, 'tokens', $errors);
        }

        if ($version !== ThemeSchema::VERSION) {
            $warnings[] = 'Tema legacy: se completará mediante el preset legacy-default.';
        }

        return ['ok' => $errors === [], 'errors' => $errors, 'warnings' => $warnings];
    }

    private function validateNode(array $node, string $path, array &$errors): void
    {
        foreach ($node as $key => $value) {
            $key = (string) $key;
            $currentPath = $path . '.' . $key;
            if (preg_match('/^[a-zA-Z0-9_\-]+$/', $key) !== 1) {
                $errors[] = 'Clave de token inválida: ' . $currentPath;
                continue;
            }
            if (is_array($value)) {
                $this->validateNode($value, $currentPath, $errors);
                continue;
            }
            if (!is_string($value) && !is_int($value) && !is_float($value) && !is_bool($value) && $value !== null) {
                $errors[] = 'Tipo de token no soportado: ' . $currentPath;
                continue;
            }
            if (is_string($value) && preg_match(self::SAFE_SCALAR, $value) !== 1) {
                $errors[] = 'Valor de token inseguro: ' . $currentPath;
                continue;
            }
            if (
                is_string($value)
                && preg_match('/(?:url\s*\(|expression\s*\(|@import|javascript\s*:|data\s*:)/i', $value) === 1
            ) {
                $errors[] = 'Valor de token inseguro: ' . $currentPath;
            }
        }
    }
}
