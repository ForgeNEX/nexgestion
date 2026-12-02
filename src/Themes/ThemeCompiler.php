<?php

declare(strict_types=1);

namespace App\Themes;

final class ThemeCompiler
{
    public function compileVariables(array $resolvedTokens, string $prefix = 'ds'): array
    {
        $variables = [];
        $this->flatten($resolvedTokens, [$prefix], $variables);
        ksort($variables);
        return $variables;
    }

    public function compileCss(array $resolvedTokens, string $selector = ':root'): string
    {
        if (preg_match('/^(?::root|\\[data-theme="[a-z0-9\\-]+"\\])$/', $selector) !== 1) {
            $selector = ':root';
        }
        $lines = [$selector . ' {'];
        foreach ($this->compileVariables($resolvedTokens) as $name => $value) {
            $lines[] = '  ' . $name . ': ' . $this->scalar($value) . ';';
        }
        $lines[] = '}';
        return implode(PHP_EOL, $lines) . PHP_EOL;
    }

    private function flatten(array $node, array $path, array &$variables): void
    {
        foreach ($node as $key => $value) {
            $key = strtolower(preg_replace('/[^a-zA-Z0-9\-]+/', '-', str_replace('_', '-', (string) $key)) ?? '');
            $currentPath = [...$path, trim($key, '-')];
            if (is_array($value)) {
                $this->flatten($value, $currentPath, $variables);
                continue;
            }
            if (is_scalar($value)) {
                $variables['--' . implode('-', array_filter($currentPath))] = $value;
            }
        }
    }

    private function scalar($value): string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        return trim((string) $value);
    }
}
