<?php
declare(strict_types=1);

namespace App\Modulos\Developer;

use Throwable;

/** Bounded, module-scoped diagnostics; never exposes the server error log through MCP. */
final class ModuleRuntimeDiagnostics
{
    private const MAX_ENTRIES = 200;

    public static function record(string $slug, string $kind, string $path, Throwable $error): void
    {
        $slug = strtolower(trim($slug));
        if (preg_match('/^[a-z0-9_]+$/', $slug) !== 1) return;
        $directory = defined('LOG_PATH') ? (string) LOG_PATH : sys_get_temp_dir();
        if (!is_dir($directory) && !@mkdir($directory, 0770, true)) return;
        $file = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'module_runtime_diagnostics.jsonl';
        $entry = ['slug' => $slug, 'kind' => in_array($kind, ['view', 'action', 'mount', 'hook'], true) ? $kind : 'runtime', 'path' => self::relative($path), 'line' => (string) max(0, $error->getLine()), 'request_id' => (string) ($_SERVER['CRM_REQUEST_ID'] ?? ''), 'timestamp' => gmdate('c'), 'class' => self::className($error), 'message' => self::message($error)];
        $lines = is_file($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
        $lines = is_array($lines) ? array_slice($lines, -self::MAX_ENTRIES + 1) : [];
        $lines[] = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        @file_put_contents($file, implode("\n", $lines) . "\n", LOCK_EX);
    }

    /** @return array<int,array<string,string>> */
    public static function read(string $slug, int $limit = 50): array
    {
        $file = rtrim((defined('LOG_PATH') ? (string) LOG_PATH : sys_get_temp_dir()), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'module_runtime_diagnostics.jsonl';
        if (!is_file($file)) return [];
        $result = [];
        foreach (array_reverse(file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) as $line) {
            $entry = json_decode($line, true);
            if (!is_array($entry) || ($entry['slug'] ?? '') !== strtolower(trim($slug))) continue;
            $result[] = array_intersect_key($entry, array_flip(['kind', 'path', 'line', 'request_id', 'timestamp', 'class', 'message']));
            if (count($result) >= max(1, min($limit, 50))) break;
        }
        return $result;
    }

    private static function relative(string $path): string { return basename(str_replace('\\', '/', $path)); }
    private static function className(Throwable $error): string { return preg_replace('/[^A-Za-z0-9_\\\\]/', '', get_class($error)) ?: 'RuntimeException'; }
    private static function message(Throwable $error): string { return mb_substr(preg_replace('/(?:\/[^\s:]+)+|[A-Za-z_][A-Za-z0-9_]*(?:PASS|TOKEN|SECRET)\s*=\s*[^\s]+/i', '[redacted]', $error->getMessage()) ?? 'Error de módulo.', 0, 500, 'UTF-8'); }
}
