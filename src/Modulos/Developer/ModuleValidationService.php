<?php
declare(strict_types=1);

namespace App\Modulos\Developer;

use RuntimeException;

/** Runs the canonical manifest validator against an isolated copy of one tenant module. */
final class ModuleValidationService
{
    private const MAX_OUTPUT_BYTES = 65536;
    private const TIMEOUT_SECONDS = 20;
    private const MAX_SEMANTIC_ISSUES = 100;

    public function __construct(private ModuleWorkspaceGuard $guard, private string $validatorPath)
    {
    }

    /**
     * @return array{
     *     valid:bool,
     *     diagnostics:array<int,string>,
     *     issues:array<int,array{code:string,severity:string,message:string,path:?string,line:?int,rule:string,expected:string,resource:?string}>,
     *     checks:array<string,array{valid:bool,status:string,diagnostics:array<int,string>,issues:array<int,array{code:string,severity:string,message:string,path:?string,line:?int,rule:string,expected:string,resource:?string}>}>
     * }
     */
    public function validate(string $slug): array
    {
        $source = $this->guard->modulePath($slug);
        if (!is_dir($source) || is_link($source)) {
            throw new RuntimeException('El módulo no existe o no es un directorio seguro.');
        }
        if (!is_file($this->validatorPath)) {
            throw new RuntimeException('El validador canónico de módulos no está disponible.');
        }
        $installDiagnostics = $this->installScriptDiagnostics($source);
        if ($installDiagnostics !== []) {
            $checks = [
                'install_scripts' => $this->check(false, $installDiagnostics),
                'php_syntax' => $this->notRunCheck(),
                'static_contract' => $this->notRunCheck(),
                'semantic_contract' => $this->notRunCheck(),
            ];
            return [
                'valid' => false,
                'diagnostics' => $installDiagnostics,
                'issues' => [],
                'checks' => $checks,
                // El analisis semantico NO ha corrido: sus niveles quedan
                // `not_run`, nunca `passed`. Un modulo cuyo script de
                // instalacion falta no ha demostrado nada mas.
                'levels' => $this->levels([], $checks, false),
            ];
        }

        $workspace = $this->temporaryWorkspace();
        try {
            $normalizedSlug = strtolower(trim($slug));
            $moduleWorkspace = $workspace . DIRECTORY_SEPARATOR . $normalizedSlug;
            $this->copyModule($source, $moduleWorkspace);
            $uiBaseline = $this->writeIsolatedUiBaseline($workspace, $normalizedSlug);
            [$status, $output] = $this->runValidator($workspace, $uiBaseline);
            $phpDiagnostics = $this->lintPhpFiles($moduleWorkspace, $workspace, $source);
            $staticDiagnostics = $this->sanitizeDiagnostics($output, $workspace, $source);
            $semanticIssues = $this->semanticIssues($moduleWorkspace, $normalizedSlug);
            $semanticDiagnostics = array_values(array_unique(array_map(
                static fn(array $issue): string => $issue['message'],
                $semanticIssues
            )));
            $semanticErrors = array_filter(
                $semanticIssues,
                static fn(array $issue): bool => $issue['severity'] === 'error'
            );
            $checks = [
                'install_scripts' => $this->check(true),
                'php_syntax' => $this->check($phpDiagnostics === [], $phpDiagnostics),
                'static_contract' => $this->check($status === 0, $staticDiagnostics),
                'semantic_contract' => $this->check($semanticErrors === [], $semanticDiagnostics, $semanticIssues),
            ];
            return [
                'valid' => $status === 0 && $phpDiagnostics === [] && $semanticErrors === [],
                'diagnostics' => array_values(array_unique(array_merge($staticDiagnostics, $phpDiagnostics, $semanticDiagnostics))),
                'issues' => $semanticIssues,
                'checks' => $checks,
                'levels' => $this->levels($semanticIssues, $checks, true),
            ];
        } finally {
            $this->removeDirectory($workspace);
        }
    }

    /** @return array<int,string> */
    private function installScriptDiagnostics(string $source): array
    {
        $manifest = json_decode((string) file_get_contents($source . DIRECTORY_SEPARATOR . 'manifest.json'), true);
        if (!is_array($manifest)) {
            return [];
        }
        $sourceRealPath = realpath($source);
        if ($sourceRealPath === false) {
            return ['No se pudo resolver el módulo para comprobar sus scripts de instalación.'];
        }

        $diagnostics = [];
        foreach (['install_sql_mysql', 'install_sql_sqlite'] as $field) {
            $relativePath = trim((string) ($manifest[$field] ?? ''));
            if ($relativePath === '') {
                $diagnostics[] = "manifest.json debe declarar {$field} para que el módulo se pueda instalar.";
                continue;
            }
            $scriptPath = realpath($sourceRealPath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));
            $insideModule = is_string($scriptPath)
                && str_starts_with($scriptPath, rtrim($sourceRealPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR);
            if (!$insideModule || !is_file($scriptPath) || filesize($scriptPath) === 0) {
                $diagnostics[] = "El script {$field} declarado en manifest.json no existe, sale del módulo o está vacío.";
            }
        }
        return $diagnostics;
    }

    private function temporaryWorkspace(): string
    {
        $temporary = tempnam(sys_get_temp_dir(), 'nex-mcp-validate-');
        if ($temporary === false || !@unlink($temporary) || !mkdir($temporary, 0700)) {
            throw new RuntimeException('No se pudo preparar el workspace temporal de validación.');
        }
        return $temporary;
    }

    private function copyModule(string $source, string $target): void
    {
        if (!mkdir($target, 0700, true) && !is_dir($target)) {
            throw new RuntimeException('No se pudo aislar el módulo para validarlo.');
        }
        $rootLength = strlen(rtrim($source, DIRECTORY_SEPARATOR)) + 1;
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $item) {
            if (!$item instanceof \SplFileInfo || $item->isLink()) {
                throw new RuntimeException('El módulo contiene un enlace simbólico o una entrada no permitida.');
            }
            $destination = $target . DIRECTORY_SEPARATOR . substr($item->getPathname(), $rootLength);
            if ($item->isDir()) {
                if (!mkdir($destination, 0700, true) && !is_dir($destination)) {
                    throw new RuntimeException('No se pudo aislar el árbol del módulo.');
                }
                continue;
            }
            if (!is_dir(dirname($destination)) && !mkdir(dirname($destination), 0700, true) && !is_dir(dirname($destination))) {
                throw new RuntimeException('No se pudo aislar el árbol del módulo.');
            }
            if (!copy($item->getPathname(), $destination)) {
                throw new RuntimeException('No se pudo copiar un archivo del módulo para validarlo.');
            }
        }
    }

    /** @return array{0:int,1:string} */
    private function runValidator(string $workspace, ?string $uiBaselinePath): array
    {
        $command = [$this->phpCliBinary(), $this->validatorPath, $workspace];
        if ($uiBaselinePath !== null) {
            $command[] = $uiBaselinePath;
        }
        return $this->runCommand($command, 'No se pudo iniciar el validador canónico de módulos.');
    }

    /** @param array<int,string> $command @return array{0:int,1:string} */
    private function runCommand(array $command, string $startError): array
    {
        $process = proc_open(
            $command,
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            null,
            ['bypass_shell' => true]
        );
        if (!is_resource($process)) {
            throw new RuntimeException($startError);
        }

        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $output = '';
        $deadline = microtime(true) + self::TIMEOUT_SECONDS;
        $timedOut = false;
        while (true) {
            $read = [$pipes[1], $pipes[2]];
            $write = null;
            $except = null;
            @stream_select($read, $write, $except, 0, 200000);
            foreach ($read as $stream) {
                $chunk = stream_get_contents($stream);
                if (is_string($chunk) && strlen($output) < self::MAX_OUTPUT_BYTES) {
                    $output .= substr($chunk, 0, self::MAX_OUTPUT_BYTES - strlen($output));
                }
            }
            $status = proc_get_status($process);
            if (!($status['running'] ?? false)) {
                break;
            }
            if (microtime(true) >= $deadline) {
                $timedOut = true;
                proc_terminate($process);
                break;
            }
        }
        foreach ([1, 2] as $index) {
            $chunk = stream_get_contents($pipes[$index]);
            if (is_string($chunk) && strlen($output) < self::MAX_OUTPUT_BYTES) {
                $output .= substr($chunk, 0, self::MAX_OUTPUT_BYTES - strlen($output));
            }
            fclose($pipes[$index]);
        }
        $exitCode = proc_close($process);
        if ($timedOut) {
            return [1, $output . "\nEl validador excedió el tiempo máximo."];
        }
        return [$exitCode === 0 ? 0 : 1, $output];
    }

    /** @return array<int,string> */
    private function lintPhpFiles(string $moduleWorkspace, string $workspace, string $source): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($moduleWorkspace, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $item) {
            if ($item instanceof \SplFileInfo && $item->isFile() && !$item->isLink() && strtolower($item->getExtension()) === 'php') {
                $files[] = $item->getPathname();
            }
        }
        sort($files, SORT_STRING);
        $diagnostics = [];
        foreach ($files as $file) {
            [$status, $output] = $this->runCommand([$this->phpCliBinary(), '-l', $file], 'No se pudo iniciar PHP CLI para comprobar sintaxis.');
            if ($status !== 0) {
                $diagnostics = array_merge($diagnostics, $this->sanitizeDiagnostics($output, $workspace, $source));
            }
        }
        return array_values(array_unique($diagnostics));
    }

    /**
     * @param array<int,string> $diagnostics
     * @param array<int,array{code:string,severity:string,message:string,path:?string,line:?int,rule:string,expected:string,resource:?string}> $issues
     * @return array{valid:bool,status:string,diagnostics:array<int,string>,issues:array<int,array{code:string,severity:string,message:string,path:?string,line:?int,rule:string,expected:string,resource:?string}>}
     */
    private function check(bool $valid, array $diagnostics = [], array $issues = []): array
    {
        return ['valid' => $valid, 'status' => $valid ? 'passed' : 'failed', 'diagnostics' => $diagnostics, 'issues' => $issues];
    }

    /** @return array{valid:bool,status:string,diagnostics:array<int,string>,issues:array<int,array{code:string,severity:string,message:string,path:?string,line:?int,rule:string,expected:string,resource:?string}>} */
    private function notRunCheck(): array
    {
        return ['valid' => false, 'status' => 'not_run', 'diagnostics' => [], 'issues' => []];
    }

    /**
     * Performs source-only checks that relate files declared by one module.
     *
     * The method intentionally does not include any module PHP. A developer
     * token may write this workspace before an administrator installs it, so a
     * semantic check must never become a pre-install code-execution channel.
     * @return array<int,array{code:string,severity:string,message:string,path:?string,line:?int,rule:string,expected:string,resource:?string}>
     */
    private function semanticIssues(string $modulePath, string $slug): array
    {
        $manifest = json_decode((string) file_get_contents($modulePath . DIRECTORY_SEPARATOR . 'manifest.json'), true);
        if (!is_array($manifest)) {
            return [];
        }

        $files = $this->modulePhpFiles($modulePath);
        $issues = [];
        $declaredTablesByDriver = $this->declaredTablesByDriver($modulePath, $manifest);
        $extensionPoints = $this->extensionPointsByKind();

        foreach ($manifest['views'] ?? [] as $view) {
            if (!is_array($view)) {
                continue;
            }
            $viewFile = trim((string) ($view['file'] ?? ''));
            $path = 'views/' . $viewFile;
            $source = $files[$path] ?? null;
            if ($viewFile === '' || !is_string($source)) {
                continue;
            }

            foreach ($this->listFilterIds($source) as $filterId) {
                if ($this->hasEmptyCoreListControls($source) || !$this->hasFilterControl($source, $filterId)) {
                    $issues[] = $this->issue(
                        'module.ui.core_list_filter_controls',
                        'error',
                        "La vista declara el filtro CoreList '{$filterId}' pero no entrega su control interno.",
                        $path,
                        $this->lineOf($source, 'new ListFilter'),
                        'CoreList v2 exige controles de dominio para cada ListFilter declarado.',
                        'Cada ListFilter declarado tiene su control con el mismo name dentro de $coreListFilterControlsHtml.',
                        "Asignar a \$coreListFilterControlsHtml un control sin <form> con name=\"{$filterId}\".",
                        'crm://developer/contracts/module.ui'
                    );
                }
            }

            foreach ($this->moduleActionIdsUsedByView($source) as $actionId) {
                if (!$this->manifestDeclaresActionForView($manifest, $actionId, (string) ($view['id'] ?? ''))) {
                    $issues[] = $this->issue(
                        'module.runtime.undeclared_action',
                        'error',
                        "La vista enlaza la acción '{$actionId}', que no está declarada para esta vista en manifest.json.",
                        $path,
                        $this->lineOf($source, 'action=' . $actionId),
                        'Las acciones staff sólo se resuelven desde manifest.json.',
                        'Toda action enlazada por una vista esta declarada en manifest.json para esa misma vista.',
                        'Declarar la acción con el mismo id, view, permiso, método y archivo, o retirar el enlace.',
                        'crm://developer/contracts/module.manifest'
                    );
                }
            }
        }

        foreach ($manifest['actions'] ?? [] as $action) {
            if (!is_array($action)) {
                continue;
            }
            $actionFile = trim((string) ($action['file'] ?? ''));
            $path = 'actions/' . $actionFile;
            $source = $files[$path] ?? null;
            if ($actionFile === '' || !is_string($source)) {
                continue;
            }
            if (preg_match('/(?:require|require_once)\s*\(?\s*__DIR__\s*\.\s*["\']\/_guard\.php["\']/', $source) === 1 && !$this->callsActionBootstrap($source)) {
                $issues[] = $this->issue(
                    'module.actions.guard_not_called',
                    'error',
                    'La action incluye actions/_guard.php pero no ejecuta su bootstrap.',
                    $path,
                    $this->lineOf($source, '_guard.php'),
                    'Toda action staff debe ejecutar el guard local antes de validar o mutar.',
                    'El archivo de la action invoca su guard local antes de leer la peticion.',
                    'Llamar a <prefijo>_action_bootstrap([...], [\'POST\']) y devolver su resultado si falla.',
                    'crm://developer/contracts/module.data'
                );
            }
            $bootstrap = $this->literalActionBootstrap($source);
            if ($bootstrap !== null) {
                $declaredPermission = strtolower(trim((string) ($action['permission'] ?? '')));
                $declaredMethods = $this->normalizedMethods($action['methods'] ?? []);
                if ($bootstrap['permissions'] !== [] && !in_array($declaredPermission, $bootstrap['permissions'], true)) {
                    $issues[] = $this->issue(
                        'module.actions.guard_permission_mismatch',
                        'error',
                        'El guard de la action no recibe el permiso declarado en manifest.json.',
                        $path,
                        $this->lineOf($source, '_action_bootstrap'),
                        'El guard local debe comprobar el mismo permiso que el dispatcher declara para la action.',
                        'El permiso que comprueba el guard coincide con actions[].permission del manifiesto.',
                        "Pasar '{$declaredPermission}' al guard o alinear action.permission con el permiso real.",
                        'crm://developer/contracts/module.data'
                    );
                }
                if ($bootstrap['methods'] !== [] && $declaredMethods !== [] && $bootstrap['methods'] !== $declaredMethods) {
                    $issues[] = $this->issue(
                        'module.actions.guard_methods_mismatch',
                        'error',
                        'El guard de la action permite métodos distintos de los declarados en manifest.json.',
                        $path,
                        $this->lineOf($source, '_action_bootstrap'),
                        'El router y el guard deben proteger exactamente el mismo conjunto de métodos HTTP.',
                        'El conjunto de metodos del guard coincide con actions[].methods del manifiesto.',
                        'Alinear el segundo array de <prefijo>_action_bootstrap con actions[].methods.',
                        'crm://developer/contracts/module.data'
                    );
                }
            }
            if ($this->hasRawActionOutput($source)) {
                $issues[] = $this->issue(
                    'module.actions.raw_output',
                    'error',
                    'La action escribe salida cruda; el router no podrá volver a renderizar la vista.',
                    $path,
                    $this->lineOf($source, 'echo') ?? $this->lineOf($source, 'print'),
                    'Las actions staff devuelven un array {ok,message}|{ok:false,error}.',
                    'El archivo de la action no escribe salida: solo devuelve su array de contrato.',
                    'Retirar echo/print y devolver el contrato de acción.',
                    'crm://developer/contracts/module.data'
                );
            }
            if (!str_contains($source, 'return')) {
                $issues[] = $this->issue(
                    'module.actions.return_missing',
                    'error',
                    'La action no contiene ningún return del contrato de respuesta.',
                    $path,
                    1,
                    'El dispatcher espera un array de resultado para volver a incluir la vista.',
                    'Todas las ramas del archivo de la action terminan devolviendo el array de contrato.',
                    'Devolver {ok:true,message} o {ok:false,error} en todas las ramas.',
                    'crm://developer/contracts/module.data'
                );
            }
        }

        foreach ($manifest['hooks'] ?? [] as $hook) {
            if (!is_array($hook)) {
                continue;
            }
            $anchor = strtolower(trim((string) ($hook['anchor'] ?? '')));
            if ($anchor !== '' && !isset($extensionPoints['hooks'][$anchor])) {
                $issues[] = $this->issue(
                    'module.hooks.unknown_anchor',
                    'error',
                    "El hook declara el anchor no publicado '{$anchor}'.",
                    'manifest.json',
                    null,
                    'Los hooks externos sólo pueden usar anchors del contrato module.hooks.',
                    'Cada anchor declarado existe en el catalogo publico de extensiones.',
                    'Elegir un anchor publicado o retirar el hook.',
                    'crm://developer/contracts/module.hooks'
                );
            }
        }

        foreach ($manifest['mounts'] ?? [] as $mount) {
            if (!is_array($mount)) {
                continue;
            }
            $mountPoint = strtolower(trim((string) ($mount['point'] ?? '')));
            $mountFile = trim((string) ($mount['file'] ?? ''));
            $path = 'mounts/' . $mountFile;
            $source = $files[$path] ?? null;
            if ($mountPoint !== '' && !isset($extensionPoints['mounts'][$mountPoint])) {
                $issues[] = $this->issue(
                    'module.mounts.unknown_point',
                    'error',
                    "El mount declara el point no publicado '{$mountPoint}'.",
                    'manifest.json',
                    null,
                    'Los mounts externos sólo pueden usar points del contrato module.hooks.',
                    'Cada point declarado existe en el catalogo publico de extensiones.',
                    'Elegir un point publicado o retirar el mount.',
                    'crm://developer/contracts/module.hooks'
                );
            }
            if ($mountFile === '' || !is_string($source)) {
                continue;
            }
            $allowedContext = $extensionPoints['mounts'][$mountPoint] ?? [];
            foreach ($this->mountContextVariables($source) as $variable) {
                if (!in_array($variable, $allowedContext, true)) {
                    $issues[] = $this->issue(
                        'module.mounts.context_not_available',
                        'error',
                        "{$path} usa $" . $variable . ", que no forma parte del contexto de '{$mountPoint}'.",
                        $path,
                        $this->lineOf($source, '$' . $variable),
                        'Un mount sólo consume las variables de contexto publicadas para su point.',
                        'Las variables de contexto que usa el mount son las que entrega su point.',
                        'Usar una variable publicada para el point o mover el mount al point que la entrega.',
                        'crm://developer/contracts/module.hooks'
                    );
                }
            }
            if ($mountPoint !== 'sidebar.main') {
                continue;
            }
            foreach ($this->viewIdsUsedBySource($source) as $viewId) {
                if (!$this->manifestDeclaresView($manifest, $viewId)) {
                    $issues[] = $this->issue(
                        'module.mounts.unknown_view',
                        'error',
                        "El mount sidebar.main enlaza la vista '{$viewId}', que no está declarada en manifest.json.",
                        $path,
                        $this->lineOf($source, 'view=' . $viewId),
                        'Un mount sólo puede navegar a una vista propia declarada.',
                        'La vista destino del mount esta declarada en el manifiesto del modulo.',
                        'Declarar la vista destino o corregir href y hx-get.',
                        'crm://developer/contracts/module.manifest'
                    );
                }
            }
        }

        foreach ($files as $path => $source) {
            if (preg_match('/https?:\/\//i', $source) === 1) {
                $issues[] = $this->issue(
                    'module.assets.external_url',
                    'error',
                    'El módulo referencia una URL HTTP externa; los assets deben usar el catálogo y loaders públicos.',
                    $path,
                    $this->lineOf($source, 'http'),
                    'Un módulo no introduce CDN, vendor remoto ni dependencia de red propia.',
                    'Ningun archivo del modulo apunta a una URL externa.',
                    'Usar sólo un asset availability=public mediante su integration publicada.',
                    'crm://developer/contracts/module.assets'
                );
            }
            foreach ($this->assetLoaderKeys($source) as $loaderKey) {
                if (!isset($extensionPoints['asset_loaders'][$loaderKey])) {
                    $issues[] = $this->issue(
                        'module.assets.unknown_loader',
                        'error',
                        "{$path} solicita el asset loader no publicado '{$loaderKey}'.",
                        $path,
                        $this->lineOf($source, "CRMAssetLoader.load('{$loaderKey}')") ?? $this->lineOf($source, 'CRMAssetLoader.load("' . $loaderKey . '")'),
                        'Los assets diferibles se solicitan sólo por loader_key de module.assets.',
                        'Cada loader solicitado a CRMAssetLoader es publico en module.assets.',
                        'Usar un loader_key availability=public o el wrapper indicado por module.assets.',
                        'crm://developer/contracts/module.assets'
                    );
                }
            }
            foreach ($this->sqlTablesUsedBySource($source) as $table) {
                $missingDrivers = [];
                foreach (['mysql', 'sqlite'] as $driver) {
                    if (!isset($declaredTablesByDriver[$driver][$table])) {
                        $missingDrivers[] = $driver;
                    }
                }
                if ($missingDrivers === []) {
                    continue;
                }
                $testSource = str_starts_with($path, 'tools/');
                $absentEverywhere = count($missingDrivers) === 2;
                $issues[] = $this->issue(
                    $absentEverywhere
                        ? ($testSource ? 'module.tests.table_not_declared' : 'module.data.table_not_declared')
                        : 'module.sql.table_missing_for_driver',
                    'error',
                    $absentEverywhere
                        ? "{$path} referencia la tabla '{$table}', que no aparece en los scripts SQL del módulo."
                        : "{$path} referencia la tabla '{$table}', ausente para: " . implode(', ', $missingDrivers) . '.',
                    $path,
                    $this->lineOf($source, $table),
                    'Las pruebas y tablas propias del módulo deben coincidir con sus scripts por driver.',
                    'Cada tabla consultada existe en los instaladores MySQL y SQLite del modulo.',
                    'Crear la tabla en ambos instaladores o adaptar el archivo a una capacidad pública declarada.',
                    'crm://developer/contracts/module.data'
                );
            }
        }

        foreach ($this->placeholderSymbolIssues($modulePath, $slug) as $issue) {
            $issues[] = $issue;
        }

        return array_slice($issues, 0, self::MAX_SEMANTIC_ISSUES);
    }

    /** @return array<string,string> */
    private function modulePhpFiles(string $modulePath): array
    {
        $files = [];
        $rootLength = strlen(rtrim($modulePath, DIRECTORY_SEPARATOR)) + 1;
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($modulePath, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $item) {
            if (!$item instanceof \SplFileInfo || !$item->isFile() || $item->isLink() || strtolower($item->getExtension()) !== 'php') {
                continue;
            }
            $content = file_get_contents($item->getPathname());
            if (!is_string($content)) {
                continue;
            }
            $path = str_replace(DIRECTORY_SEPARATOR, '/', substr($item->getPathname(), $rootLength));
            $files[$path] = $content;
        }
        ksort($files, SORT_STRING);
        return $files;
    }

    /** @param array<string,mixed> $manifest @return array<string,array<string,true>> */
    private function declaredTablesByDriver(string $modulePath, array $manifest): array
    {
        $tablesByDriver = ['mysql' => [], 'sqlite' => []];
        foreach (['mysql' => 'install_sql_mysql', 'sqlite' => 'install_sql_sqlite'] as $driver => $manifestKey) {
            $path = $this->moduleFile($modulePath, (string) ($manifest[$manifestKey] ?? ''));
            $content = $path === null ? false : file_get_contents($path);
            if (!is_string($content)) {
                continue;
            }
            if (preg_match_all('/\bCREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?[`"\[]?([a-z][a-z0-9_]*)/i', $content, $matches) > 0) {
                foreach ($matches[1] as $table) {
                    $tablesByDriver[$driver][strtolower($table)] = true;
                }
            }
        }
        return $tablesByDriver;
    }

    /** @return array<int,string> */
    private function listFilterIds(string $source): array
    {
        if (preg_match_all('/new\s+ListFilter\s*\(\s*["\']([a-z][a-z0-9_]*)["\']/i', $source, $matches) === 0) {
            return [];
        }
        return array_values(array_unique(array_map('strtolower', $matches[1])));
    }

    private function hasEmptyCoreListControls(string $source): bool
    {
        return preg_match('/\$coreListFilterControlsHtml\s*=\s*["\']\s*["\']\s*;/', $source) === 1;
    }

    private function hasFilterControl(string $source, string $filterId): bool
    {
        return preg_match('/<(?:input|select|textarea)\b[^>]*\bname\s*=\s*["\']' . preg_quote($filterId, '/') . '["\']/i', $source) === 1;
    }

    /** @return array<int,string> */
    private function moduleActionIdsUsedByView(string $source): array
    {
        if (preg_match_all('/[?&]action=([a-z][a-z0-9_]*)/i', $source, $matches) === 0) {
            return [];
        }
        return array_values(array_unique(array_map('strtolower', $matches[1])));
    }

    private function manifestDeclaresActionForView(array $manifest, string $actionId, string $viewId): bool
    {
        foreach ($manifest['actions'] ?? [] as $action) {
            if (!is_array($action)) {
                continue;
            }
            if (strtolower(trim((string) ($action['id'] ?? ''))) === $actionId
                && strtolower(trim((string) ($action['view'] ?? ''))) === strtolower(trim($viewId))) {
                return true;
            }
        }
        return false;
    }

    private function callsActionBootstrap(string $source): bool
    {
        return preg_match('/\b[a-z][a-z0-9_]*_action_bootstrap\s*\(/i', $source) === 1;
    }

    /** @return array<int,string> */
    private function mountContextVariables(string $source): array
    {
        if (preg_match_all('/\$(module_mount_[a-z0-9_]+)/i', $source, $matches) === 0) {
            return [];
        }
        return array_values(array_unique(array_map('strtolower', $matches[1])));
    }

    /** @return array<int,string> */
    private function assetLoaderKeys(string $source): array
    {
        if (preg_match_all('/CRMAssetLoader\s*\.\s*load\s*\(\s*["\']([a-zA-Z0-9_-]+)["\']/', $source, $matches) === 0) {
            return [];
        }
        return array_values(array_unique($matches[1]));
    }

    /** @return array<string,array<string,array<int,string>|true>> */
    private function extensionPointsByKind(): array
    {
        $points = ['mounts' => [], 'hooks' => [], 'asset_loaders' => []];
        foreach (PublicModuleExtensionCatalog::extensionPoints() as $kind => $entries) {
            foreach ($entries as $entry) {
                $id = strtolower(trim((string) ($entry['id'] ?? '')));
                if ($id !== '' && isset($points[$kind])) {
                    $points[$kind][$id] = array_values(array_map('strtolower', (array) ($entry['context_variables'] ?? [])));
                }
            }
        }
        foreach (PublicModuleExtensionCatalog::assets() as $asset) {
            if (($asset['availability'] ?? '') !== 'public' || ($asset['integration'] ?? '') !== 'asset_loader') {
                continue;
            }
            $loaderKey = trim((string) ($asset['loader_key'] ?? ''));
            if ($loaderKey !== '') {
                $points['asset_loaders'][$loaderKey] = true;
            }
        }
        return $points;
    }

    /** @return array{permissions:array<int,string>,methods:array<int,string>}|null */
    private function literalActionBootstrap(string $source): ?array
    {
        if (preg_match('/\b[a-z][a-z0-9_]*_action_bootstrap\s*\(\s*\[([^\]]*)\]\s*,\s*\[([^\]]*)\]/is', $source, $matches) !== 1) {
            return null;
        }
        return [
            'permissions' => $this->quotedList($matches[1]),
            'methods' => $this->normalizedMethods($this->quotedList($matches[2])),
        ];
    }

    /** @return array<int,string> */
    private function quotedList(string $source): array
    {
        if (preg_match_all('/["\']([^"\']+)["\']/', $source, $matches) === 0) {
            return [];
        }
        return array_values(array_unique(array_map(static fn(string $value): string => strtolower(trim($value)), $matches[1])));
    }

    /** @return array<int,string> */
    private function normalizedMethods(mixed $methods): array
    {
        if (!is_array($methods)) {
            return [];
        }
        $normalized = array_values(array_unique(array_filter(array_map(
            static fn(mixed $method): string => strtoupper(trim((string) $method)),
            $methods
        ), static fn(string $method): bool => $method !== '')));
        sort($normalized, SORT_STRING);
        return $normalized;
    }

    /** @return array<int,array{code:string,severity:string,message:string,path:?string,line:?int,rule:string,expected:string,resource:?string}> */
    private function placeholderSymbolIssues(string $modulePath, string $slug): array
    {
        if ($slug === '_plantilla') {
            return [];
        }
        $issues = [];
        $rootLength = strlen(rtrim($modulePath, DIRECTORY_SEPARATOR)) + 1;
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($modulePath, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $item) {
            if (!$item instanceof \SplFileInfo || !$item->isFile() || $item->isLink() || !in_array(strtolower($item->getExtension()), ['php', 'sql'], true)) {
                continue;
            }
            $source = file_get_contents($item->getPathname());
            if (!is_string($source) || preg_match('/\bplt_[a-z0-9_]+\b/i', $source, $match) !== 1) {
                continue;
            }
            $path = str_replace(DIRECTORY_SEPARATOR, '/', substr($item->getPathname(), $rootLength));
            $symbol = strtolower($match[0]);
            $issues[] = $this->issue(
                'module.template.unadapted_symbol',
                'warning',
                "{$path} todavía usa el símbolo de plantilla '{$symbol}'.",
                $path,
                $this->lineOf($source, $match[0]),
                'Los símbolos de la plantilla deben adoptar un prefijo propio antes de distribuir el módulo.',
                'Ningun archivo conserva simbolos plt_* de la plantilla.',
                "Usar un prefijo derivado de '{$slug}' de forma coherente en PHP, SQL, tests y manifest.",
                'crm://developer/contracts/module.workflow'
            );
        }
        return $issues;
    }

    private function moduleFile(string $modulePath, string $relativePath): ?string
    {
        $relativePath = str_replace('\\', '/', trim($relativePath));
        if ($relativePath === '' || str_contains($relativePath, '..') || str_starts_with($relativePath, '/')) {
            return null;
        }
        $candidate = realpath($modulePath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));
        $root = realpath($modulePath);
        if ($candidate === false || $root === false || !str_starts_with($candidate, rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
            return null;
        }
        return $candidate;
    }

    /** @return array<int,string> */
    private function viewIdsUsedBySource(string $source): array
    {
        if (preg_match_all('/[?&]view=([a-z][a-z0-9_]*)/i', $source, $matches) === 0) {
            return [];
        }
        return array_values(array_unique(array_map('strtolower', $matches[1])));
    }

    private function manifestDeclaresView(array $manifest, string $viewId): bool
    {
        foreach ($manifest['views'] ?? [] as $view) {
            if (is_array($view) && strtolower(trim((string) ($view['id'] ?? ''))) === $viewId) {
                return true;
            }
        }
        return false;
    }

    /** @return array<int,string> */
    private function sqlTablesUsedBySource(string $source): array
    {
        $tables = [];
        foreach ($this->stringLiterals($source) as $literal) {
            foreach ([
                '/\b(?:FROM|JOIN|INTO|DELETE\s+FROM)\s+[`"\[]?([a-z][a-z0-9_]*)/i',
                '/^\s*UPDATE\s+[`"\[]?([a-z][a-z0-9_]*)/i',
            ] as $pattern) {
                if (preg_match_all($pattern, $literal, $matches) === 0) {
                    continue;
                }
                foreach ($matches[1] as $table) {
                    $tables[strtolower($table)] = true;
                }
            }
        }
        return array_keys($tables);
    }

    private function hasRawActionOutput(string $source): bool
    {
        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_ECHO, T_PRINT], true)) {
                return true;
            }
        }
        return false;
    }

    /** @return array<int,string> */
    private function stringLiterals(string $source): array
    {
        $literals = [];
        foreach (token_get_all($source) as $token) {
            if (!is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
                continue;
            }
            $value = $token[1];
            $literals[] = substr($value, 1, -1);
        }
        return $literals;
    }

    private function lineOf(string $source, string $needle): ?int
    {
        $position = strpos($source, $needle);
        return $position === false ? null : substr_count(substr($source, 0, $position), "\n") + 1;
    }

    /** @return array{code:string,severity:string,message:string,path:?string,line:?int,rule:string,expected:string,resource:?string} */
    /**
     * LOS NIVELES DE VALIDACION, en el orden en que un agente los recorre.
     *
     * Son los que enumera el hito MCPADAPT-040. Publicarlos completos -y no
     * solo los que hoy tienen regla- es parte del contrato: un agente tiene
     * que poder distinguir «este nivel paso» de «este nivel no se ha mirado
     * todavia», que es justo lo que el estado `not_run` dice. Un nivel sin
     * regla NUNCA se anuncia como `passed`.
     */
    public const LEVELS = [
        'filesystem',
        'manifest',
        'php',
        'symbols',
        'sql',
        'data',
        'permissions',
        'actions',
        'ui',
        'extensions',
        'assets',
        'tests',
        'package',
    ];

    /**
     * NIVEL DE CADA CODIGO. Se mapea por CODIGO y no por el prefijo del
     * codigo: `module.actions.guard_permission_mismatch` lo emite el analisis
     * de actions, pero lo que esta mal es el PERMISO, y un agente que arregla
     * permisos tiene que encontrarlo en su nivel. Un codigo sin nivel es un
     * error de programacion y `issue()` lo dice en el acto, para que anadir
     * una regla nueva obligue a decidir a que nivel pertenece.
     */
    private const CODE_LEVELS = [
        'module.actions.guard_methods_mismatch' => 'actions',
        'module.actions.guard_not_called' => 'actions',
        'module.actions.guard_permission_mismatch' => 'permissions',
        'module.actions.raw_output' => 'actions',
        'module.actions.return_missing' => 'actions',
        'module.assets.external_url' => 'assets',
        'module.assets.unknown_loader' => 'assets',
        'module.data.table_not_declared' => 'data',
        'module.hooks.unknown_anchor' => 'extensions',
        'module.mounts.context_not_available' => 'extensions',
        'module.mounts.unknown_point' => 'extensions',
        'module.mounts.unknown_view' => 'extensions',
        'module.runtime.undeclared_action' => 'manifest',
        'module.sql.table_missing_for_driver' => 'sql',
        'module.template.unadapted_symbol' => 'symbols',
        'module.tests.table_not_declared' => 'tests',
        'module.ui.core_list_filter_controls' => 'ui',
    ];

    /**
     * QUE COMPRUEBA CADA NIVEL ADEMAS DE SUS ISSUES. Los checks gruesos que ya
     * existian siguen mandando donde son el unico juez: la sintaxis PHP la
     * decide `php_syntax`, y el manifiesto lo deciden el validador canonico y
     * los scripts de instalacion declarados.
     */
    private const LEVEL_CHECKS = [
        'manifest' => ['install_scripts', 'static_contract'],
        'php' => ['php_syntax'],
    ];

    /**
     * NIVELES QUE EL ANALISIS SEMANTICO RECORRE ENTERO. Si ninguno de sus
     * codigos aparece, el nivel esta `passed`. El resto -los que no tienen ni
     * regla ni check- quedan `not_run`, que es la verdad: `filesystem` lo
     * cubre `ModuleWorkspaceGuard` al escribir, no este validador, y
     * `package` lo cubre la atestacion del ZIP, que es otra tool.
     */
    private const SEMANTIC_LEVELS = ['symbols', 'sql', 'data', 'permissions', 'actions', 'ui', 'extensions', 'assets', 'tests'];

    /**
     * El desglose por nivel del resultado.
     *
     * @param array<int,array<string,mixed>> $issues
     * @param array<string,array<string,mixed>> $checks
     * @return array<string,array<string,mixed>>
     */
    private function levels(array $issues, array $checks, bool $semanticRan): array
    {
        $levels = [];
        foreach (self::LEVELS as $level) {
            $propios = array_values(array_filter(
                $issues,
                static fn(array $issue): bool => ($issue['level'] ?? null) === $level
            ));
            $checkNames = self::LEVEL_CHECKS[$level] ?? [];
            $estados = [];
            foreach ($checkNames as $checkName) {
                $estados[] = (string) ($checks[$checkName]['status'] ?? 'not_run');
            }

            $tieneError = array_filter($propios, static fn(array $issue): bool => ($issue['severity'] ?? null) === 'error') !== [];
            $mirado = ($semanticRan && in_array($level, self::SEMANTIC_LEVELS, true))
                || ($estados !== [] && !in_array('not_run', $estados, true));

            if ($tieneError || in_array('failed', $estados, true)) {
                $status = 'failed';
            } elseif ($mirado) {
                $status = 'passed';
            } else {
                $status = 'not_run';
            }

            $levels[$level] = [
                'status' => $status,
                'checks' => $checkNames,
                'issues' => $propios,
            ];
        }
        return $levels;
    }

    private function issue(string $code, string $severity, string $message, ?string $path, ?int $line, string $rule, string $expected, string $fix, ?string $resource): array
    {
        $level = self::CODE_LEVELS[$code] ?? null;
        if ($level === null) {
            throw new RuntimeException("El código de validación {$code} no declara nivel en CODE_LEVELS.");
        }
        return compact('code', 'level', 'severity', 'message', 'path', 'line', 'rule', 'expected', 'fix', 'resource');
    }

    private function writeIsolatedUiBaseline(string $workspace, string $slug): string
    {
        $path = $workspace . DIRECTORY_SEPARATOR . '.module-ui-baseline.json';
        $baseline = ['modulos' => [$slug => ['total' => 0, 'roto' => 0, 'ficheros' => 0, 'tipos' => []]]];
        if (file_put_contents($path, json_encode($baseline, JSON_THROW_ON_ERROR)) === false) {
            throw new RuntimeException('No se pudo preparar la baseline aislada de UI.');
        }
        return $path;
    }

    private function phpCliBinary(): string
    {
        $candidates = PHP_SAPI === 'cli'
            ? [PHP_BINARY, '/usr/local/bin/php', '/usr/bin/php']
            : ['/usr/local/bin/php', '/usr/bin/php'];
        foreach (array_unique($candidates) as $candidate) {
            if (is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }
        throw new RuntimeException('El binario PHP CLI no está disponible en este tenant.');
    }

    /** @return array<int,string> */
    private function sanitizeDiagnostics(string $output, string $workspace, string $source): array
    {
        $diagnostics = [];
        foreach (preg_split('/\R/', $output) ?: [] as $line) {
            $line = trim(str_replace([$workspace, $source], ['module', 'module'], $line));
            $line = (string) preg_replace('#(?<![A-Za-z0-9_])(?:[A-Za-z]:)?/[^\s:]+#', '<ruta>', $line);
            if ($line !== '' && !in_array($line, $diagnostics, true)) {
                $diagnostics[] = mb_substr($line, 0, 500, 'UTF-8');
            }
            if (count($diagnostics) >= 50) {
                break;
            }
        }
        return $diagnostics;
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
