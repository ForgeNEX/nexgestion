<?php
declare(strict_types=1);

namespace App\Modulos\Developer;

use PDO;
use RuntimeException;

/** Preflights declarative artifacts only; it never loads or executes module PHP. */
final class ModuleInstallPreflightService
{
    public function __construct(private ModuleWorkspaceGuard $guard)
    {
    }

    /** @return array{installable:bool,checks:array<string,array{status:string,diagnostics:array<int,string>,remediation:array<int,array{code:string,action:string,path:?string}>}>} */
    public function preflight(string $slug): array
    {
        $modulePath = $this->guard->existingModulePath($slug);
        $manifest = json_decode((string) file_get_contents($modulePath . DIRECTORY_SEPARATOR . 'manifest.json'), true);
        if (!is_array($manifest)) throw new RuntimeException('manifest.json no es válido.');

        $scripts = $this->scripts($slug, $manifest);
        $sqlite = $this->sqliteCheck($scripts);
        $model = $this->modelCheck($scripts);
        $code = $this->codeCheck($modulePath, $model['models']['sqlite']);
        $plan = $this->manifestPlan($slug, $manifest, $scripts);
        unset($model['models']);
        $required = [$sqlite, $model, $code, $plan];

        return [
            'installable' => !in_array('failed', array_column($required, 'status'), true),
            'checks' => [
                'sqlite' => $sqlite,
                'mysql' => $this->notAvailable('mysql_runner_unavailable', 'No hay una instancia MySQL efímera certificada para ejecutar el preflight.', 'Ejecutar este preflight en el runner MySQL aislado cuando esté disponible.'),
                'logical_model' => $model,
                'code_contract' => $code,
                'manifest_plan' => $plan,
            ],
        ];
    }

    /** @param array<string,mixed> $manifest @return array<string,mixed> */
    private function scripts(string $slug, array $manifest): array
    {
        $scripts = [];
        foreach (['install_sql_mysql', 'install_sql_sqlite', 'uninstall_sql_mysql', 'uninstall_sql_sqlite'] as $field) {
            $path = trim((string) ($manifest[$field] ?? ''));
            if ($path === '') throw new RuntimeException("manifest.json debe declarar {$field}.");
            $content = file_get_contents($this->guard->resolveReadableFile($slug, $path));
            if (!is_string($content) || trim($content) === '') throw new RuntimeException("El script {$field} está vacío.");
            $scripts[$field] = $content;
        }
        foreach (['mysql', 'sqlite'] as $driver) $scripts['migrations_' . $driver] = $this->migrations($slug, $driver);
        return $scripts;
    }

    /** @return array<int,array{path:string,sql:string}> */
    private function migrations(string $slug, string $driver): array
    {
        $module = $this->guard->existingModulePath($slug);
        $directory = $module . DIRECTORY_SEPARATOR . 'db' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . $driver;
        if (!is_dir($directory) || is_link($directory)) return [];
        $result = [];
        foreach (scandir($directory) ?: [] as $entry) {
            if (!preg_match('/^[A-Za-z0-9_.-]+\.sql$/', $entry)) continue;
            $path = 'db/migrations/' . $driver . '/' . $entry;
            $content = file_get_contents($this->guard->resolveReadableFile($slug, $path));
            if (!is_string($content) || trim($content) === '') throw new RuntimeException("La migración {$path} está vacía.");
            $result[] = ['path' => $path, 'sql' => $content];
        }
        usort($result, static fn(array $left, array $right): int => $left['path'] <=> $right['path']);
        return $result;
    }

    /** @param array<string,mixed> $scripts @return array{status:string,diagnostics:array<int,string>,remediation:array<int,array{code:string,action:string,path:?string}>} */
    private function sqliteCheck(array $scripts): array
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) return $this->notAvailable('sqlite_driver_unavailable', 'PDO SQLite no está disponible.', 'Habilitar pdo_sqlite en el runner de desarrollo.');
        try {
            $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $this->execute($pdo, (string) $scripts['install_sql_sqlite']);
            foreach ($scripts['migrations_sqlite'] as $migration) $this->execute($pdo, $migration['sql']);
            $expectedSchema = $this->schemaForDriver($scripts, 'sqlite');
            $expected = array_keys($expectedSchema);
            $actual = $this->sqliteSchema($pdo, $expected);
            $missing = array_values(array_diff($expected, array_keys($actual)));
            if ($missing !== []) return $this->failed('sqlite_tables_missing', 'SQLite no creó las tablas propias: ' . implode(', ', $missing) . '.', 'Corregir install_sql_sqlite para crear todas las tablas declaradas.', 'db/install.sqlite.sql');
            foreach ($actual as $table => $definition) {
                if ($definition['columns'] === []) return $this->failed('sqlite_columns_missing', "SQLite creó {$table} sin columnas inspeccionables.", 'Declarar columnas explícitas en el instalador SQLite.', 'db/install.sqlite.sql');
                if ($definition['columns'] !== $expectedSchema[$table]['columns']) return $this->failed('sqlite_columns_mismatch', "SQLite no creó las columnas esperadas de {$table}.", 'Alinear el instalador SQLite con su modelo lógico.', 'db/install.sqlite.sql');
                if ($definition['indexes'] !== $expectedSchema[$table]['indexes']) return $this->failed('sqlite_indexes_mismatch', "SQLite no creó los índices esperados de {$table}.", 'Declarar los índices propios en install_sql_sqlite.', 'db/install.sqlite.sql');
            }
            $this->execute($pdo, (string) $scripts['uninstall_sql_sqlite']);
            $left = array_keys($this->sqliteSchema($pdo, $expected));
            if ($left !== []) return $this->failed('sqlite_uninstall_incomplete', 'El uninstall SQLite deja tablas propias: ' . implode(', ', $left) . '.', 'Eliminar cada tabla propia en uninstall_sql_sqlite.', 'db/uninstall.sqlite.sql');
            return $this->passed();
        } catch (\Throwable $exception) {
            return $this->failed('sqlite_execution_failed', $this->safeMessage($exception), 'Corregir el SQL SQLite y volver a ejecutar el preflight.', 'db/install.sqlite.sql');
        }
    }

    /** @param array<string,mixed> $scripts @return array{status:string,diagnostics:array<int,string>,remediation:array<int,array{code:string,action:string,path:?string}>,models:array<string,array<string,array{columns:array<int,string>,indexes:array<int,string>}>>} */
    private function modelCheck(array $scripts): array
    {
        $mysql = $this->schemaForDriver($scripts, 'mysql');
        $sqlite = $this->schemaForDriver($scripts, 'sqlite');
        $diagnostics = [];
        if ($mysql === []) $diagnostics[] = 'El instalador MySQL no declara ninguna tabla propia.';
        if ($sqlite === []) $diagnostics[] = 'El instalador SQLite no declara ninguna tabla propia.';
        foreach (array_unique(array_merge(array_keys($mysql), array_keys($sqlite))) as $table) {
            if (!isset($mysql[$table]) || !isset($sqlite[$table])) { $diagnostics[] = "La tabla {$table} no existe en ambos instaladores."; continue; }
            if ($mysql[$table]['columns'] !== $sqlite[$table]['columns']) $diagnostics[] = "La tabla {$table} no declara las mismas columnas en MySQL y SQLite.";
            if ($mysql[$table]['indexes'] !== $sqlite[$table]['indexes']) $diagnostics[] = "La tabla {$table} no declara los mismos índices lógicos en MySQL y SQLite.";
        }
        $check = $diagnostics === [] ? $this->passed() : $this->failed('driver_model_mismatch', implode(' ', $diagnostics), 'Alinear tablas, columnas e índices propios entre ambos instaladores.', 'db/install.mysql.sql');
        $check['models'] = ['mysql' => $mysql, 'sqlite' => $sqlite];
        return $check;
    }

    /** @param array<string,array{columns:array<int,string>,indexes:array<int,string>}> $schema @return array{status:string,diagnostics:array<int,string>,remediation:array<int,array{code:string,action:string,path:?string}>} */
    private function codeCheck(string $modulePath, array $schema): array
    {
        $diagnostics = [];
        foreach ($this->phpSources($modulePath) as $path => $source) foreach ($this->sqlReferences($source) as $reference) {
            if (!isset($schema[$reference['table']])) { $diagnostics[] = "{$path} referencia la tabla {$reference['table']}, ausente del instalador SQLite."; continue; }
            foreach ($reference['columns'] as $column) if (!in_array($column, $schema[$reference['table']]['columns'], true)) $diagnostics[] = "{$path} declara consumir {$reference['table']}.{$column}, columna ausente del instalador SQLite.";
        }
        return $diagnostics === [] ? $this->passed() : $this->failed('code_schema_mismatch', implode(' ', array_values(array_unique($diagnostics))), 'Declarar las tablas y columnas consumidas por el código en ambos instaladores.', null);
    }

    /** @param array<string,mixed> $manifest @param array<string,mixed> $scripts @return array{status:string,diagnostics:array<int,string>,remediation:array<int,array{code:string,action:string,path:?string}>} */
    private function manifestPlan(string $slug, array $manifest, array $scripts): array
    {
        $diagnostics = [];
        foreach (['depends_on', 'conflicts_with', 'suggests', 'provides', 'consumes'] as $field) if (isset($manifest[$field]) && !is_array($manifest[$field])) $diagnostics[] = "manifest.json.{$field} debe ser una lista.";
        foreach (['depends_on', 'conflicts_with'] as $field) foreach ((array) ($manifest[$field] ?? []) as $dependency) if (!is_string($dependency) || preg_match('/^[a-z][a-z0-9_]*$/', $dependency) !== 1 || strtolower($dependency) === strtolower($slug)) $diagnostics[] = "manifest.json.{$field} contiene un slug inválido o autorreferente.";
        foreach ((array) ($manifest['views'] ?? []) as $view) foreach ((array) (is_array($view) ? ($view['permissions'] ?? []) : []) as $permission) if (!is_string($permission) || preg_match('/^[a-z][a-z0-9_]*$/', $permission) !== 1) $diagnostics[] = 'Una vista declara un permiso inválido.';
        foreach (['actions', 'mounts'] as $field) foreach ((array) ($manifest[$field] ?? []) as $entry) if (!is_array($entry) || preg_match('/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/', (string) ($entry['permission'] ?? '')) !== 1) $diagnostics[] = "Una entrada de {$field} declara un permission inválido.";
        foreach (['mysql', 'sqlite'] as $driver) foreach ($scripts['migrations_' . $driver] as $migration) if (trim($migration['sql']) === '') $diagnostics[] = "Existe una migración {$driver} vacía.";
        return $diagnostics === [] ? $this->passed() : $this->failed('manifest_plan_invalid', implode(' ', array_values(array_unique($diagnostics))), 'Corregir permisos, dependencias, conflictos o migraciones declarados en manifest.json.', 'manifest.json');
    }

    /** @return array<string,array{columns:array<int,string>,indexes:array<int,string>}> */
    private function schemaFromSql(string $sql): array
    {
        $models = [];
        if (preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?[`"\\[]?([a-z][a-z0-9_]*)[`"\\]]?\s*\((.*?)\)\s*(?:ENGINE|;)/is', $sql, $matches, PREG_SET_ORDER) === 0) return $models;
        foreach ($matches as $match) {
            $columns = []; $indexes = []; $table = strtolower($match[1]);
            foreach (preg_split('/,(?![^()]*\))/', $match[2]) ?: [] as $line) {
                $line = trim($line); if ($line === '') continue;
                if (preg_match('/^(?:PRIMARY\s+KEY|UNIQUE(?:\s+(?:KEY|INDEX))?|KEY|INDEX)\s*(?:[`"\\[]?[a-z0-9_]+[`"\\]]?)?\s*\(([^)]+)\)/i', $line, $index) === 1) { $indexes[] = strtolower(preg_replace('/[`"\\[\]\s]/', '', $index[1]) ?? ''); continue; }
                if (preg_match('/^[`"\\[]?([a-z][a-z0-9_]*)[`"\\]]?\s+/i', $line, $column) === 1) {
                    $columns[] = strtolower($column[1]);
                    if (preg_match('/\bPRIMARY\s+KEY\b/i', $line) === 1) $indexes[] = strtolower($column[1]);
                }
            }
            if (preg_match_all('/CREATE\s+(?:UNIQUE\s+)?INDEX\s+(?:IF\s+NOT\s+EXISTS\s+)?[`"\\[]?[a-z0-9_]+[`"\\]]?\s+ON\s+[`"\\[]?' . preg_quote($table, '/') . '[`"\\]]?\s*\(([^)]+)\)/i', $sql, $indexesMatch) > 0) foreach ($indexesMatch[1] as $indexColumns) $indexes[] = strtolower(preg_replace('/[`"\\[\]\s]/', '', $indexColumns) ?? '');
            sort($columns, SORT_STRING); sort($indexes, SORT_STRING);
            $models[$table] = ['columns' => array_values(array_unique($columns)), 'indexes' => array_values(array_unique($indexes))];
        }
        ksort($models, SORT_STRING); return $models;
    }

    /** @param array<string,mixed> $scripts @return array<string,array{columns:array<int,string>,indexes:array<int,string>}> */
    private function schemaForDriver(array $scripts, string $driver): array
    {
        $model = $this->schemaFromSql((string) $scripts['install_sql_' . $driver]);
        foreach ($scripts['migrations_' . $driver] as $migration) {
            foreach ($this->schemaFromSql($migration['sql']) as $table => $definition) {
                if (!isset($model[$table])) { $model[$table] = $definition; continue; }
                $model[$table]['columns'] = array_values(array_unique(array_merge($model[$table]['columns'], $definition['columns'])));
                $model[$table]['indexes'] = array_values(array_unique(array_merge($model[$table]['indexes'], $definition['indexes'])));
                sort($model[$table]['columns'], SORT_STRING); sort($model[$table]['indexes'], SORT_STRING);
            }
        }
        ksort($model, SORT_STRING);
        return $model;
    }

    /** @param array<int,string> $tables @return array<string,array{columns:array<int,string>,indexes:array<int,string>}> */
    private function sqliteSchema(PDO $pdo, array $tables): array
    {
        $result = [];
        foreach ($tables as $table) {
            $quoted = '"' . str_replace('"', '""', $table) . '"';
            $columns = $pdo->query("PRAGMA table_info({$quoted})")->fetchAll(PDO::FETCH_ASSOC);
            if ($columns === []) continue;
            $indexes = [];
            $primary = [];
            foreach ($columns as $column) if ((int) ($column['pk'] ?? 0) > 0) $primary[(int) $column['pk']] = strtolower((string) $column['name']);
            if ($primary !== []) { ksort($primary, SORT_NUMERIC); $indexes[] = implode(',', $primary); }
            foreach ($pdo->query("PRAGMA index_list({$quoted})")->fetchAll(PDO::FETCH_ASSOC) as $index) {
                $name = (string) ($index['name'] ?? ''); if ($name === '') continue;
                $fields = $pdo->query('PRAGMA index_info("' . str_replace('"', '""', $name) . '")')->fetchAll(PDO::FETCH_ASSOC);
                $indexes[] = strtolower(implode(',', array_column($fields, 'name')));
            }
            sort($indexes, SORT_STRING);
            $columnNames = array_values(array_map(static fn(array $column): string => strtolower((string) $column['name']), $columns));
            sort($columnNames, SORT_STRING);
            $result[$table] = ['columns' => array_values(array_unique($columnNames)), 'indexes' => array_values(array_unique($indexes))];
        }
        return $result;
    }

    /** @return array<string,string> */
    private function phpSources(string $modulePath): array
    {
        $sources = []; $base = strlen(rtrim($modulePath, DIRECTORY_SEPARATOR)) + 1;
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($modulePath, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $item) {
            if (!$item instanceof \SplFileInfo || !$item->isFile() || $item->isLink() || strtolower($item->getExtension()) !== 'php') continue;
            $content = file_get_contents($item->getPathname());
            if (is_string($content)) $sources[str_replace(DIRECTORY_SEPARATOR, '/', substr($item->getPathname(), $base))] = $content;
        }
        return $sources;
    }

    /** @return array<int,array{table:string,columns:array<int,string>}> */
    private function sqlReferences(string $source): array
    {
        $references = [];
        foreach (token_get_all($source) as $token) {
            if (!is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) continue;
            $sql = substr($token[1], 1, -1);
            if (preg_match_all('/\b(?:FROM|JOIN|INTO|DELETE\s+FROM)\s+[`"\\[]?([a-z][a-z0-9_]*)/i', $sql, $tables) === 0
                && preg_match_all('/(?:^|\n)\s*UPDATE\s+[`"\\[]?([a-z][a-z0-9_]*)/i', $sql, $tables) === 0) continue;
            $columns = [];
            if (preg_match_all('/\bINSERT\s+INTO\s+[`"\\[]?[a-z][a-z0-9_]*[`"\\]]?\s*\(([^)]+)\)/i', $sql, $found) > 0) foreach ($found[1] as $raw) foreach (preg_split('/,/', $raw) ?: [] as $column) if (preg_match('/^[`"\\[]?([a-z][a-z0-9_]*)/', trim($column), $name) === 1) $columns[] = strtolower($name[1]);
            if (preg_match_all('/\bSET\s+([a-z][a-z0-9_]*)\s*=/i', $sql, $found) > 0) foreach ($found[1] as $column) $columns[] = strtolower($column);
            foreach ($tables[1] as $table) {
                $table = strtolower($table);
                $referencedColumns = $columns;
                if (preg_match_all('/\bSELECT\s+(.+?)\s+FROM\s+[`"\\[]?' . preg_quote($table, '/') . '[`"\\]]?/is', $sql, $selects) > 0) {
                    foreach ($selects[1] as $select) {
                        foreach (preg_split('/,/', $select) ?: [] as $column) {
                            $column = trim($column);
                            if (preg_match('/^(?:[a-z][a-z0-9_]*\.)?[`"\\[]?([a-z][a-z0-9_]*)/i', $column, $name) === 1 && $name[1] !== '*') $referencedColumns[] = strtolower($name[1]);
                        }
                    }
                }
                $references[] = ['table' => $table, 'columns' => array_values(array_unique($referencedColumns))];
            }
        }
        return $references;
    }

    private function execute(PDO $pdo, string $sql): void { foreach ($this->statements($sql) as $statement) $pdo->exec($statement); }
    /** @return array<int,string> */
    private function statements(string $sql): array
    {
        $clean = [];
        foreach (preg_split('/\R/u', $sql) ?: [] as $line) { $trimmed = ltrim($line); if ($trimmed === '' || str_starts_with($trimmed, '--') || str_starts_with($trimmed, '#') || preg_match('/^\/\*!/u', $trimmed) === 1) continue; $clean[] = $line; }
        return array_values(array_filter(array_map('trim', explode(';', implode("\n", $clean))), static fn(string $statement): bool => $statement !== ''));
    }

    /** @return array{status:string,diagnostics:array<int,string>,remediation:array<int,array{code:string,action:string,path:?string}>} */
    private function passed(): array { return ['status' => 'passed', 'diagnostics' => [], 'remediation' => []]; }
    /** @return array{status:string,diagnostics:array<int,string>,remediation:array<int,array{code:string,action:string,path:?string}>} */
    private function notAvailable(string $code, string $diagnostic, string $action): array { return ['status' => 'not_available', 'diagnostics' => [$diagnostic], 'remediation' => [['code' => $code, 'action' => $action, 'path' => null]]]; }
    /** @return array{status:string,diagnostics:array<int,string>,remediation:array<int,array{code:string,action:string,path:?string}>} */
    private function failed(string $code, string $diagnostic, string $action, ?string $path): array { return ['status' => 'failed', 'diagnostics' => [$diagnostic], 'remediation' => [['code' => $code, 'action' => $action, 'path' => $path]]]; }
    private function safeMessage(\Throwable $exception): string { return mb_substr(trim($exception->getMessage()), 0, 1000, 'UTF-8'); }
}
