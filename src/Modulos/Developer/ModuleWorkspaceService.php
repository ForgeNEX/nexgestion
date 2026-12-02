<?php
declare(strict_types=1);

namespace App\Modulos\Developer;

use PDO;
use RuntimeException;

/** Tenant-local filesystem operations used by MCP, with no caller supplied base path. */
final class ModuleWorkspaceService
{
    private const MAX_FILE_BYTES = 524288;
    private const MAX_LISTED_FILES = 1024;

    public function __construct(
        private ModuleWorkspaceGuard $guard,
        private string $templatePath,
        private ?string $coreModulesPath = null
    )
    {
    }

    /** @return array{slug:string,files:array<int,string>} */
    public function scaffold(string $slug, string $name, ?array $moduleSpec = null): array
    {
        $normalizedSpec = $moduleSpec === null
            ? null
            : (new ModuleSpecNormalizer())->normalize($moduleSpec, $slug);
        $target = $this->guard->modulePath($slug);
        $coreCandidate = $this->coreModulesPath === null ? null : rtrim($this->coreModulesPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . strtolower(trim($slug));
        if (is_string($coreCandidate) && is_dir($coreCandidate)) {
            throw new RuntimeException('El slug pertenece a un módulo incluido en el core y no puede sustituirse.');
        }
        if (file_exists($target)) {
            throw new RuntimeException('Ya existe un módulo con ese slug en el tenant.');
        }
        if (!is_dir($this->templatePath) || is_link($this->templatePath)) {
            throw new RuntimeException('La plantilla canónica de módulos no está disponible.');
        }
        if (!mkdir($target, 0775, true)) {
            throw new RuntimeException('No se pudo crear el workspace del módulo.');
        }
        try {
            $normalizedSlug = strtolower(trim($slug));
            $files = $this->copyTemplate($target, $normalizedSlug, trim($name));
            if ($normalizedSpec !== null) {
                $generatedFiles = (new ModuleSpecWorkspaceGenerator())->generate($normalizedSlug, trim($name), $normalizedSpec);
                foreach ($generatedFiles as $relativePath => $content) {
                    $destination = $target . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
                    if (file_put_contents($destination, $content, LOCK_EX) === false) {
                        throw new RuntimeException('No se pudo escribir el árbol generado desde module_spec.');
                    }
                }
                $legacyPaths = ['actions/create_servicio.php', 'actions/update_servicio.php', 'actions/save_ajustes.php', 'views/servicios.php', 'views/ajustes.php', $this->applyModuleIdentity('tools/plantilla_render_test.php', $normalizedSlug)];
                if (($normalizedSpec['profile'] ?? '') === 'entity_profile_extension') {
                    // Un módulo de ficha no se navega desde el menú: su panel
                    // sustituye al acceso de sidebar del scaffold.
                    $legacyPaths[] = 'mounts/sidebar_link.php';
                }
                foreach ($legacyPaths as $legacyPath) {
                    $legacyFile = $target . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $legacyPath);
                    if (is_file($legacyFile) && !unlink($legacyFile)) {
                        throw new RuntimeException('No se pudo retirar una pieza heredada del scaffold generado.');
                    }
                    $files = array_values(array_filter($files, static fn(string $file): bool => $file !== $legacyPath));
                }
                $files = array_values(array_unique(array_merge($files, array_keys($generatedFiles))));
                sort($files, SORT_STRING);
            }
            return ['slug' => strtolower(trim($slug)), 'files' => $files];
        } catch (\Throwable $exception) {
            $this->removeDirectory($target);
            throw $exception;
        }
    }

    /** @return array{path:string,sha256:string,bytes:int} */
    public function write(string $slug, string $path, string $content, ?string $expectedSha256 = null): array
    {
        if (strlen($content) > self::MAX_FILE_BYTES) {
            throw new RuntimeException('El contenido supera el límite de archivo permitido.');
        }
        $target = $this->guard->resolveWritableFile($slug, $path);
        if ($expectedSha256 !== null && is_file($target)) {
            $actual = hash_file('sha256', $target);
            if (!is_string($actual) || !hash_equals(strtolower($expectedSha256), $actual)) {
                throw new RuntimeException('La revisión del archivo cambió; vuelve a leer el estado antes de sobrescribir.');
            }
        }
        $temporary = tempnam(dirname($target), '.mcp-write-');
        if ($temporary === false || file_put_contents($temporary, $content, LOCK_EX) === false || !rename($temporary, $target)) {
            if (is_string($temporary) && is_file($temporary)) {
                @unlink($temporary);
            }
            throw new RuntimeException('No se pudo guardar el archivo del módulo.');
        }
        return ['path' => str_replace('\\', '/', $path), 'sha256' => hash('sha256', $content), 'bytes' => strlen($content)];
    }

    /**
     * Applies a bounded set of file changes as one staged workspace revision.
     *
     * @param array<int,array<string,mixed>> $changes
     * @return array{slug:string,dry_run:bool,changed:bool,operations:array<int,array<string,mixed>>,files:array<int,array{path:string,sha256:string,bytes:int}>}
     */
    public function applyChanges(string $slug, array $changes, bool $dryRun): array
    {
        if ($changes === [] || count($changes) > 64) {
            throw new RuntimeException('El lote debe contener entre una y 64 operaciones.');
        }
        $lock = fopen($this->guard->workspaceRoot() . DIRECTORY_SEPARATOR . '.mcp-workspace.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new RuntimeException('No se pudo bloquear el workspace de módulos.');
        }
        try {
            $modulePath = $this->guard->existingModulePath($slug);
            $state = [];
            $operations = [];
            foreach ($changes as $change) {
                if (!is_array($change)) {
                    throw new RuntimeException('Cada operación del lote debe ser un objeto.');
                }
                $operations[] = $this->planChange($slug, $change, $state);
            }
            $changed = in_array('applied', array_column($operations, 'status'), true);
            if (!$dryRun && $changed) {
                $this->publishState($modulePath, $state);
            }
            return [
                'slug' => strtolower(trim($slug)),
                'dry_run' => $dryRun,
                'changed' => !$dryRun && $changed,
                'operations' => $operations,
                'files' => $this->files($slug, $modulePath),
            ];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @return array{slug:string,deleted:bool} */
    public function deleteDraft(PDO $pdo, string $slug): array
    {
        $lock = fopen($this->guard->workspaceRoot() . DIRECTORY_SEPARATOR . '.mcp-workspace.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) throw new RuntimeException('No se pudo bloquear el workspace de módulos.');
        try {
            $modulePath = $this->guard->existingModulePath($slug);
            $coreCandidate = $this->coreModulesPath === null ? null : rtrim($this->coreModulesPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . strtolower(trim($slug));
            if (is_string($coreCandidate) && is_dir($coreCandidate)) throw new RuntimeException('Un módulo incluido en el core no puede borrarse desde MCP.');
            try {
                $statement = $pdo->prepare('SELECT installed, is_core FROM modules WHERE slug = :slug LIMIT 1');
                $statement->execute([':slug' => strtolower(trim($slug))]);
                $state = $statement->fetch(PDO::FETCH_ASSOC);
            } catch (\Throwable) {
                throw new RuntimeException('No se pudo comprobar el estado de instalación del módulo.');
            }
            if (is_array($state) && (!empty($state['installed']) || !empty($state['is_core']))) throw new RuntimeException('Sólo se pueden borrar borradores que no estén instalados.');
            $trash = $this->guard->workspaceRoot() . DIRECTORY_SEPARATOR . '.mcp-draft-delete-' . bin2hex(random_bytes(12));
            if (!rename($modulePath, $trash)) throw new RuntimeException('No se pudo preparar el borrado del borrador.');
            try {
                $this->removeDirectory($trash);
            } catch (\Throwable $exception) {
                if (is_dir($trash) && !is_dir($modulePath)) rename($trash, $modulePath);
                throw $exception;
            }
            return ['slug' => strtolower(trim($slug)), 'deleted' => true];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @return array<int, string> */
    public function list(): array
    {
        return $this->guard->moduleSlugs();
    }

    /** @param array<string,string|null> $state @param array<string,mixed> $change @return array<string,mixed> */
    private function planChange(string $slug, array $change, array &$state): array
    {
        $operation = strtolower(trim((string) ($change['op'] ?? '')));
        if (!in_array($operation, ['create', 'update', 'delete', 'move'], true)) {
            throw new RuntimeException('Operación de lote no permitida.');
        }
        $allowedKeys = match ($operation) {
            'create' => ['op', 'path', 'content'],
            'update' => ['op', 'path', 'content', 'expected_sha256'],
            'delete' => ['op', 'path', 'expected_sha256'],
            'move' => ['op', 'from', 'path', 'expected_sha256'],
        };
        if (array_diff(array_keys($change), $allowedKeys) !== [] || array_diff($allowedKeys, array_keys($change)) !== []) {
            throw new RuntimeException('La operación del lote no coincide con el schema público.');
        }
        $path = $this->guard->normalizeRelativePath((string) ($change['path'] ?? ''));
        $current = $this->stateFile($slug, $path, $state);
        $expected = $change['expected_sha256'] ?? null;
        if ($operation === 'create') {
            $content = $this->batchContent($change);
            if ($current !== null) {
                if (hash_equals(hash('sha256', $content), hash('sha256', $current))) {
                    return ['op' => $operation, 'path' => $path, 'status' => 'already_applied', 'sha256' => hash('sha256', $content)];
                }
                throw new RuntimeException('La ruta a crear ya existe con contenido diferente.');
            }
            $state[$path] = $content;
            return ['op' => $operation, 'path' => $path, 'status' => 'applied', 'sha256' => hash('sha256', $content)];
        }
        if (!is_string($expected) || preg_match('/^[a-f0-9]{64}$/', $expected) !== 1) {
            throw new RuntimeException('Las operaciones update, delete y move requieren expected_sha256 válido.');
        }
        $expected = strtolower($expected);
        if ($operation === 'update') {
            $content = $this->batchContent($change);
            if ($current === null) {
                throw new RuntimeException('El archivo a actualizar no existe.');
            }
            if (!hash_equals($expected, hash('sha256', $current))) {
                if (hash_equals(hash('sha256', $content), hash('sha256', $current))) {
                    return ['op' => $operation, 'path' => $path, 'status' => 'already_applied', 'sha256' => hash('sha256', $content)];
                }
                throw new RuntimeException('La revisión del archivo cambió; vuelve a leer el estado antes de aplicar el lote.');
            }
            $state[$path] = $content;
            return ['op' => $operation, 'path' => $path, 'status' => 'applied', 'sha256' => hash('sha256', $content)];
        }
        if ($operation === 'delete') {
            if ($current === null) {
                return ['op' => $operation, 'path' => $path, 'status' => 'already_applied'];
            }
            if (!hash_equals($expected, hash('sha256', $current))) {
                throw new RuntimeException('La revisión del archivo cambió; no se puede borrar.');
            }
            $state[$path] = null;
            return ['op' => $operation, 'path' => $path, 'status' => 'applied'];
        }
        $from = $this->guard->normalizeRelativePath((string) ($change['from'] ?? ''));
        if ($from === $path) {
            throw new RuntimeException('Un movimiento debe tener origen y destino distintos.');
        }
        $source = $this->stateFile($slug, $from, $state);
        if ($source === null) {
            if ($current !== null && hash_equals($expected, hash('sha256', $current))) {
                return ['op' => $operation, 'from' => $from, 'path' => $path, 'status' => 'already_applied', 'sha256' => $expected];
            }
            throw new RuntimeException('El archivo a mover no existe o el destino no coincide con su revisión.');
        }
        if (!hash_equals($expected, hash('sha256', $source))) {
            throw new RuntimeException('La revisión del archivo a mover cambió.');
        }
        if ($current !== null) {
            throw new RuntimeException('El destino del movimiento ya existe.');
        }
        $state[$from] = null;
        $state[$path] = $source;
        return ['op' => $operation, 'from' => $from, 'path' => $path, 'status' => 'applied', 'sha256' => $expected];
    }

    /** @param array<string,mixed> $change */
    private function batchContent(array $change): string
    {
        if (!is_string($change['content'] ?? null) || strlen($change['content']) > self::MAX_FILE_BYTES) {
            throw new RuntimeException('El contenido de la operación no es válido o supera el límite permitido.');
        }
        return $change['content'];
    }

    /** @param array<string,string|null> $state */
    private function stateFile(string $slug, string $path, array &$state): ?string
    {
        if (array_key_exists($path, $state)) {
            return $state[$path];
        }
        try {
            $content = file_get_contents($this->guard->resolveReadableFile($slug, $path));
        } catch (RuntimeException) {
            $content = null;
        }
        if ($content !== null && !is_string($content)) {
            throw new RuntimeException('No se pudo leer el archivo del lote.');
        }
        $state[$path] = $content;
        return $content;
    }

    /** @param array<string,string|null> $state */
    private function publishState(string $modulePath, array $state): void
    {
        $root = $this->guard->workspaceRoot();
        $token = bin2hex(random_bytes(12));
        $stage = $root . DIRECTORY_SEPARATOR . '.mcp-stage-' . $token;
        $backup = $root . DIRECTORY_SEPARATOR . '.mcp-backup-' . $token;
        try {
            $this->copyDirectory($modulePath, $stage);
            foreach ($state as $path => $content) {
                $target = $stage . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
                if ($content === null) {
                    if (is_file($target) && !unlink($target)) throw new RuntimeException('No se pudo preparar el borrado del lote.');
                    continue;
                }
                if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0775, true) && !is_dir(dirname($target))) throw new RuntimeException('No se pudo preparar el directorio del lote.');
                if (file_put_contents($target, $content, LOCK_EX) === false) throw new RuntimeException('No se pudo preparar el archivo del lote.');
            }
            if (!rename($modulePath, $backup)) throw new RuntimeException('No se pudo preparar la publicación atómica del módulo.');
            if (!rename($stage, $modulePath)) {
                rename($backup, $modulePath);
                throw new RuntimeException('No se pudo publicar el lote; el workspace fue restaurado.');
            }
            $this->removeDirectory($backup);
        } catch (\Throwable $exception) {
            if (is_dir($stage)) $this->removeDirectory($stage);
            if (is_dir($backup) && !is_dir($modulePath)) rename($backup, $modulePath);
            throw $exception;
        }
    }

    private function copyDirectory(string $source, string $destination): void
    {
        if (!mkdir($destination, 0775, true) && !is_dir($destination)) throw new RuntimeException('No se pudo preparar el staging del módulo.');
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $item) {
            if (!$item instanceof \SplFileInfo || $item->isLink()) throw new RuntimeException('El módulo contiene una entrada no permitida.');
            $relative = substr($item->getPathname(), strlen(rtrim($source, DIRECTORY_SEPARATOR)) + 1);
            $target = $destination . DIRECTORY_SEPARATOR . $relative;
            if ($item->isDir()) {
                if (!mkdir($target, 0775, true) && !is_dir($target)) throw new RuntimeException('No se pudo preparar el staging del módulo.');
            } elseif (!copy($item->getPathname(), $target)) {
                throw new RuntimeException('No se pudo copiar el módulo a staging.');
            }
        }
    }

    /** @return array{slug:string,files:array<int,array{path:string,sha256:string,bytes:int}>,manifest:array<string,mixed>|null} */
    public function describe(string $slug): array
    {
        $modulePath = $this->guard->existingModulePath($slug);
        $manifestPath = $this->guard->resolveReadableFile($slug, 'manifest.json');
        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        return [
            'slug' => strtolower(trim($slug)),
            'files' => $this->files($slug, $modulePath),
            'manifest' => is_array($manifest) ? $manifest : null,
        ];
    }

    /** @return array{path:string,sha256:string,bytes:int,content:string} */
    public function read(string $slug, string $path): array
    {
        $target = $this->guard->resolveReadableFile($slug, $path);
        $bytes = filesize($target);
        if (!is_int($bytes) || $bytes > self::MAX_FILE_BYTES) {
            throw new RuntimeException('El archivo supera el límite de lectura permitido.');
        }
        $content = file_get_contents($target);
        if (!is_string($content)) {
            throw new RuntimeException('No se pudo leer el archivo del módulo.');
        }
        return ['path' => str_replace('\\', '/', $path), 'sha256' => hash('sha256', $content), 'bytes' => strlen($content), 'content' => $content];
    }

    /** @return array<int,array{path:string,sha256:string,bytes:int}> */
    private function files(string $slug, string $modulePath): array
    {
        $files = [];
        $rootLength = strlen(rtrim($modulePath, DIRECTORY_SEPARATOR)) + 1;
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($modulePath, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $item) {
            if (!$item instanceof \SplFileInfo || $item->isLink()) {
                throw new RuntimeException('El módulo contiene una entrada no permitida.');
            }
            if (!$item->isFile()) {
                continue;
            }
            $path = str_replace(DIRECTORY_SEPARATOR, '/', substr($item->getPathname(), $rootLength));
            try {
                $target = $this->guard->resolveReadableFile($slug, $path);
            } catch (RuntimeException) {
                continue;
            }
            $bytes = filesize($target);
            if (!is_int($bytes)) {
                throw new RuntimeException('No se pudo inspeccionar un archivo del módulo.');
            }
            $hash = hash_file('sha256', $target);
            if (!is_string($hash)) {
                throw new RuntimeException('No se pudo calcular el hash de un archivo del módulo.');
            }
            $files[] = ['path' => $path, 'sha256' => $hash, 'bytes' => $bytes];
            if (count($files) > self::MAX_LISTED_FILES) {
                throw new RuntimeException('El módulo supera el límite de archivos inspeccionables.');
            }
        }
        usort($files, static fn(array $left, array $right): int => $left['path'] <=> $right['path']);
        return $files;
    }

    /** @return array<int,string> */
    /** Sustituye la identidad de la plantilla en una ruta relativa del scaffold. */
    private function applyModuleIdentity(string $relativePath, string $slug): string
    {
        return str_replace(['_plantilla', 'plantilla_', 'plt_'], [$slug, $slug . '_', $slug . '_'], $relativePath);
    }

    private function copyTemplate(string $target, string $slug, string $name): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->templatePath, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $item) {
            if (!$item instanceof \SplFileInfo || $item->isLink()) {
                throw new RuntimeException('La plantilla contiene una entrada no permitida.');
            }
            $relative = substr($item->getPathname(), strlen(rtrim($this->templatePath, DIRECTORY_SEPARATOR)) + 1);
            /*
             * LA IDENTIDAD TAMBIEN ESTA EN EL NOMBRE DEL ARCHIVO. La copia
             * sustituia `plantilla_` y `plt_` DENTRO del contenido, pero
             * `tools/plantilla_contract_test.php` llegaba al tenant con el
             * nombre del ejemplo origen. El propio archivo copiado decia
             * entonces «Ejecutar: php modules/<slug>/tools/<slug>_contract_test.php»,
             * una ruta que no existia: el agente que la seguia no encontraba
             * nada. Se aplica la MISMA sustitucion al nombre.
             */
            $relative = $this->applyModuleIdentity($relative, $slug);
            $destination = $target . DIRECTORY_SEPARATOR . $relative;
            if ($item->isDir()) {
                if (!mkdir($destination, 0775, true) && !is_dir($destination)) {
                    throw new RuntimeException('No se pudo crear el árbol de la plantilla.');
                }
                continue;
            }
            $content = file_get_contents($item->getPathname());
            if (!is_string($content)) {
                throw new RuntimeException('No se pudo leer la plantilla canónica.');
            }
            $content = str_replace(
                ['_plantilla', 'Plantilla de modulo', 'Plantilla de módulo', 'plantilla_', 'plt_'],
                [$slug, $name, $name, $slug . '_', $slug . '_'],
                $content
            );
            if (!is_dir(dirname($destination)) && !mkdir(dirname($destination), 0775, true) && !is_dir(dirname($destination))) {
                throw new RuntimeException('No se pudo crear el árbol de la plantilla.');
            }
            if (file_put_contents($destination, $content, LOCK_EX) === false) {
                throw new RuntimeException('No se pudo copiar un archivo de la plantilla.');
            }
            $files[] = str_replace(DIRECTORY_SEPARATOR, '/', $relative);
        }
        sort($files, SORT_STRING);
        return $files;
    }

    private function removeDirectory(string $path): void
    {
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $candidate = $path . DIRECTORY_SEPARATOR . $entry;
            is_dir($candidate) && !is_link($candidate) ? $this->removeDirectory($candidate) : @unlink($candidate);
        }
        @rmdir($path);
    }
}
