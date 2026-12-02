<?php
declare(strict_types=1);

namespace App\Modulos\Developer;

use App\Modulos\GestorModulos;
use RuntimeException;

/** Resolves only tenant-owned module paths; client supplied paths never reach the filesystem raw. */
final class ModuleWorkspaceGuard
{
    /** @var string[] */
    private const ROOT_FILES = ['manifest.json', 'README.md', 'CHANGELOG.md', 'BITACORA.md', 'lib.php'];
    /** @var string[] */
    private const DIRECTORIES = ['actions', 'assets', 'db', 'hooks', 'lib', 'mounts', 'public', 'tools', 'views'];
    /** @var string[] */
    private const EXTENSIONS = ['css', 'js', 'json', 'md', 'php', 'sql', 'svg', 'txt'];

    public function __construct(private string $customRoot)
    {
        $this->customRoot = rtrim($customRoot, DIRECTORY_SEPARATOR);
        if ($this->customRoot === '' || !is_dir($this->customRoot) || is_link($this->customRoot)) {
            throw new RuntimeException('El workspace de módulos custom no está disponible.');
        }
        $real = realpath($this->customRoot);
        if ($real === false) {
            throw new RuntimeException('No se pudo resolver el workspace de módulos custom.');
        }
        $this->customRoot = $real;
    }

    public static function configuredRoot(string $rootPath, string $configuredPath): ?string
    {
        $configuredPath = trim($configuredPath);
        if ($configuredPath === '') {
            return null;
        }
        $normalized = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $configuredPath);
        if (!preg_match('/^(?:[A-Za-z]:)?[\\\\\/]/', $normalized)) {
            $normalized = rtrim($rootPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . ltrim($normalized, DIRECTORY_SEPARATOR);
        }
        return rtrim($normalized, DIRECTORY_SEPARATOR);
    }

    public function modulePath(string $slug): string
    {
        $slug = strtolower(trim($slug));
        if (preg_match(GestorModulos::PATRON_IDENTIFICADOR, $slug) !== 1) {
            throw new RuntimeException('Slug de módulo inválido.');
        }
        return $this->customRoot . DIRECTORY_SEPARATOR . $slug;
    }

    /** Internal workspace root for services that stage only tenant-local module changes. */
    public function workspaceRoot(): string
    {
        return $this->customRoot;
    }

    /** @return string Canonical relative path after the same allowlist used for reads and writes. */
    public function normalizeRelativePath(string $relativePath): string
    {
        return implode('/', $this->allowedPathParts($relativePath));
    }

    /** @return array<int, string> */
    public function moduleSlugs(): array
    {
        $slugs = [];
        foreach (scandir($this->customRoot) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $candidate = $this->customRoot . DIRECTORY_SEPARATOR . $entry;
            if (is_link($candidate) || !is_dir($candidate) || preg_match(GestorModulos::PATRON_IDENTIFICADOR, $entry) !== 1) {
                continue;
            }
            $slugs[] = strtolower($entry);
        }
        sort($slugs, SORT_STRING);
        return $slugs;
    }

    public function existingModulePath(string $slug): string
    {
        $modulePath = $this->modulePath($slug);
        if (!is_dir($modulePath) || is_link($modulePath)) {
            throw new RuntimeException('El módulo no existe o no es un directorio seguro.');
        }
        $realPath = realpath($modulePath);
        if ($realPath === false || !str_starts_with($realPath . DIRECTORY_SEPARATOR, $this->customRoot . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('La ruta resuelta sale del workspace de módulos.');
        }
        return $realPath;
    }

    public function resolveReadableFile(string $slug, string $relativePath): string
    {
        $parts = $this->allowedPathParts($relativePath);
        $modulePath = $this->existingModulePath($slug);
        $target = $modulePath . DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, $parts);
        if (is_link($target) || !is_file($target)) {
            throw new RuntimeException('El archivo del módulo no existe o no es seguro.');
        }
        $realTarget = realpath($target);
        if ($realTarget === false || !str_starts_with($realTarget, $modulePath . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('La ruta resuelta sale del módulo.');
        }
        return $realTarget;
    }

    public function resolveWritableFile(string $slug, string $relativePath): string
    {
        $relativePath = $this->normalizeRelativePath($relativePath);
        $parts = explode('/', $relativePath);
        $modulePath = $this->modulePath($slug);
        $target = $modulePath . DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, $parts);
        $this->assertSafeParent($modulePath, dirname($target));
        if (is_link($target)) {
            throw new RuntimeException('No se puede escribir mediante un enlace simbólico.');
        }
        return $target;
    }

    /** @return array<int, string> */
    private function allowedPathParts(string $relativePath): array
    {
        $relativePath = str_replace('\\', '/', trim($relativePath));
        if ($relativePath === '' || str_contains($relativePath, "\0") || str_starts_with($relativePath, '/') || str_contains($relativePath, '//')) {
            throw new RuntimeException('Ruta de archivo inválida.');
        }
        $parts = explode('/', $relativePath);
        foreach ($parts as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                throw new RuntimeException('La ruta no puede salir del módulo.');
            }
        }
        if (count($parts) === 1) {
            if (!in_array($parts[0], self::ROOT_FILES, true)) {
                throw new RuntimeException('Archivo raíz no permitido.');
            }
        } else {
            if (!in_array($parts[0], self::DIRECTORIES, true)) {
                throw new RuntimeException('Directorio de módulo no permitido.');
            }
            $extension = strtolower(pathinfo((string) end($parts), PATHINFO_EXTENSION));
            if (!in_array($extension, self::EXTENSIONS, true)) {
                throw new RuntimeException('Extensión de archivo no permitida.');
            }
        }

        return $parts;
    }

    private function assertSafeParent(string $modulePath, string $parent): void
    {
        if (!is_dir($modulePath) || is_link($modulePath)) {
            throw new RuntimeException('El módulo no existe o no es un directorio seguro.');
        }
        $relativeParent = substr($parent, strlen($modulePath));
        $current = $modulePath;
        foreach (array_filter(explode(DIRECTORY_SEPARATOR, $relativeParent)) as $part) {
            $current .= DIRECTORY_SEPARATOR . $part;
            if (file_exists($current)) {
                if (!is_dir($current) || is_link($current)) {
                    throw new RuntimeException('La ruta del módulo contiene un enlace o archivo no permitido.');
                }
                continue;
            }
            if (!mkdir($current, 0775) && !is_dir($current)) {
                throw new RuntimeException('No se pudo preparar el directorio del módulo.');
            }
        }
        $realParent = realpath($parent);
        if ($realParent === false || !str_starts_with($realParent . DIRECTORY_SEPARATOR, $modulePath . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('La ruta resuelta sale del módulo.');
        }
    }
}
