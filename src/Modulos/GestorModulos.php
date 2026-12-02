<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */


namespace App\Modulos;

use App\CustomFields\CustomFieldService;
use App\Modulos\Developer\ModulePackageSignatureService;
use App\Modulos\Developer\ModuleRuntimeDiagnostics;
use PDO;

class GestorModulos
{
    /**
     * Criterio canonico de identificador de manifiesto (slug, id de vista, id
     * de accion, id de montaje, token de permiso).
     *
     * Es el mismo valor que aplican `router.php` y `admin.php` al parametro
     * `view` y el que lee `scripts/validate_module_manifests.php`. El filtro
     * sobre `view` existe para impedir Directory Traversal: ni `.`, ni `/`, ni
     * la barra invertida, ni el byte nulo caben aqui. Los digitos no participan
     * en ninguna secuencia de traversal, y la ruta del fichero nunca se
     * concatena a partir del parametro: sale de `obtenerVista()`, ya contenida
     * por `realpath()` dentro del directorio del modulo.
     */
    public const PATRON_IDENTIFICADOR = '/^[a-z0-9_]+$/';

    /**
     * Criterio canonico de clave de permiso `<vista>.<capacidad>`, el mismo con
     * el que se siembra `module_group_permissions`. Una clave que no encaje
     * aqui no recibe fila, queda denegada para siempre a cualquier grupo no
     * administrador y ademas desaparece del editor de permisos.
     */
    public const PATRON_CLAVE_PERMISO = '/^[a-z0-9_]+\.[a-z0-9_]+$/';

    /**
     * Metodos HTTP que asume una accion de modulo que no declara `methods`.
     *
     * Un dato, un dueno: lo aplica el cargador (`normalizarManifestExterno()`)
     * y por eso mismo tiene que aplicarlo el diagnostico de contrato. Cuando
     * el diagnostico usaba `[]` como defecto, una accion sin `methods` -valida
     * en disco, donde el cargador le pone POST- hacia fracasar la instalacion
     * por ZIP del modulo entero.
     *
     * @var array<int, string>
     */
    public const METODOS_HTTP_ACCION_POR_DEFECTO = ['POST'];

    /**
     * Permisos del núcleo que implican capacidad de administración del CRM.
     * Los permisos de consulta y los permisos operativos de módulos no activan
     * por sí solos el indicador administrativo.
     *
     * @var array<int, string>
     */
    private const ADMINISTRATIVE_PERMISSION_KEYS = [
        'informes.administrar',
        'usuarios.crear',
        'usuarios.editar',
        'usuarios.eliminar',
        'grupos.crear',
        'grupos.editar',
        'grupos.eliminar',
        'configuracion_general.gestionar',
        'configuracion_campos.gestionar',
        'configuracion_temas.gestionar',
        'configuracion_modulos.abrir_laboratorio',
        'configuracion_modulos.invitar_laboratorio',
        'configuracion_modulos.publicar_laboratorio',
        'configuracion_seguridad.ver',
        'configuracion_papelera.gestionar',
        'configuracion_auditoria.gestionar',
        'configuracion_auditoria.exportar',
        'configuracion_usuarios.crear',
        'configuracion_usuarios.editar',
        'configuracion_usuarios.eliminar',
        'configuracion_grupos.crear',
        'configuracion_grupos.editar',
        'configuracion_grupos.eliminar',
        'configuracion_api.ver_keys',
        'configuracion_api.ver_webhooks',
        'configuracion_api.ver_inbound',
        'configuracion_pagos.gestionar',
        'configuracion_triggers.gestionar',
        'solicitudes_datos.gestionar',
        'modulos.activar',
        'modulos.permisos',
    ];

    private PDO $pdo;
    private string $rootPath;
    private string $modulesPath;
    /** @var array<int, string> */
    private array $externalModulePaths = [];
    /** @var array<string, array<int, array{priority:int,seq:int,callback:callable}>> */
    private array $hooks = [];
    /** @var array<string, bool> */
    private array $moduleHooksLoadedAnchors = [];
    private int $hookSequence = 0;
    /** @var array<int, bool> */
    private array $adminGroupByIdCache = [];
    /** Segundos que vive el mapa de manifiestos en la cache compartida. */
    private const TTL_CACHE_MANIFIESTOS = 300;

    /** @var array<string, array<string, mixed>>|null */
    private ?array $manifestCache = null;
    /**
     * Un `sincronizar(true)` desconfia de todo, tambien de la cache compartida:
     * a partir de ahi esta instancia siempre reescanea el arbol, aunque siga
     * publicando el resultado para las demas peticiones.
     */
    private bool $omitirCacheCompartidaManifiestos = false;
    /** @var array<string, array{enabled: bool, installed: bool}>|null */
    private ?array $stateCache = null;
    /** @var array<string, array<string, mixed>>|null */
    private ?array $sidebarConfigCache = null;
    /** @var array<int, int>|null */
    private ?array $protectedAdminGroupIdsCache = null;
    private ?bool $settingsTableAvailableCache = null;
    private bool $protectedAdminGroupIdsPersisted = false;
    /** @var array<string, bool> */
    private array $moduleAccessDecisionCache = [];
    /** @var array<string, bool> */
    private array $permissionDecisionCache = [];
    private bool $synchronizationCompleted = false;

    /**
     * Instancias compartidas por conexion y raiz, sin impedir la recoleccion
     * del PDO: la WeakMap suelta la entrada en cuanto la conexion desaparece.
     *
     * @var \WeakMap<PDO, array<string, self>>|null
     */
    private static ?\WeakMap $instanciasCompartidas = null;

    /**
     * Devuelve la instancia de la peticion en curso en lugar de crear una nueva.
     *
     * `sincronizar()` es idempotente pero cuesta una reconciliacion completa por
     * instancia (`synchronizationCompleted` es estado de instancia), de modo que
     * cada `new GestorModulos()` dentro de una misma peticion vuelve a escanear
     * los manifiestos y a reconciliar el registro. Los lectores que solo
     * consultan el registro deben pedir la instancia compartida.
     *
     * Reutiliza `$GLOBALS['gestor_modulos']` cuando coincide con la misma
     * conexion y raiz, que es el canal que ya usan `src/Forms/lib.php` y los
     * guards de modulo para no duplicar el gestor del router.
     *
     * No sirve para caminos que instalan, desinstalan o alteran modulos: esos
     * necesitan una instancia propia o `sincronizar(true)`, porque la compartida
     * conserva sus caches de manifiestos, estado y permisos durante la peticion.
     */
    public static function compartido(PDO $pdo, string $rootPath): self
    {
        $raiz = rtrim($rootPath, DIRECTORY_SEPARATOR);

        $delRouter = $GLOBALS['gestor_modulos'] ?? null;
        if ($delRouter instanceof self && $delRouter->pdo === $pdo && $delRouter->rootPath === $raiz) {
            return $delRouter;
        }

        self::$instanciasCompartidas ??= new \WeakMap();
        $porRaiz = self::$instanciasCompartidas[$pdo] ?? [];
        if (($porRaiz[$raiz] ?? null) instanceof self) {
            return $porRaiz[$raiz];
        }

        $instancia = new self($pdo, $raiz);
        $porRaiz[$raiz] = $instancia;
        self::$instanciasCompartidas[$pdo] = $porRaiz;

        return $instancia;
    }

    public function __construct(PDO $pdo, string $rootPath)
    {
        $this->pdo = $pdo;
        $this->rootPath = rtrim($rootPath, DIRECTORY_SEPARATOR);
        $this->modulesPath = $this->rootPath . DIRECTORY_SEPARATOR . 'modules';
        $this->externalModulePaths = $this->resolverRutasModulosExternos();
    }

    public function sincronizar(bool $force = false): void
    {
        if ($force) {
            $this->manifestCache = null;
            $this->omitirCacheCompartidaManifiestos = true;
            $this->stateCache = null;
            $this->sidebarConfigCache = null;
            $this->adminGroupByIdCache = [];
            $this->protectedAdminGroupIdsCache = null;
            $this->settingsTableAvailableCache = null;
            $this->protectedAdminGroupIdsPersisted = false;
            $this->moduleAccessDecisionCache = [];
            $this->permissionDecisionCache = [];
            $this->synchronizationCompleted = false;
        }
        if ($this->synchronizationCompleted) {
            return;
        }

        $manifiestos = $this->obtenerManifiestos();

        $select = $this->pdo->prepare('SELECT slug, name, description, version, is_core, enabled, installed, metadata FROM modules WHERE slug = :slug LIMIT 1');
        $insert = $this->pdo->prepare('
            INSERT INTO modules (slug, name, description, version, is_core, installed, enabled, metadata, created_at, updated_at)
            VALUES (:slug, :name, :description, :version, :is_core, :installed, :enabled, :metadata, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ');
        $update = $this->pdo->prepare('
            UPDATE modules
            SET name = :name,
                description = :description,
                version = :version,
                is_core = :is_core,
                metadata = :metadata,
                updated_at = CURRENT_TIMESTAMP
            WHERE slug = :slug
        ');

        foreach ($manifiestos as $slug => $manifest) {
            $select->execute([':slug' => $slug]);
            $existing = $select->fetch(PDO::FETCH_ASSOC);

            $params = [
                ':slug' => $slug,
                ':name' => $manifest['name'],
                ':description' => $manifest['description'],
                ':version' => $manifest['version'],
                ':is_core' => $manifest['is_core'] ? 1 : 0,
                ':metadata' => json_encode(
                    [
                        'views' => $manifest['views'],
                        'actions' => $manifest['actions'] ?? [],
                        'mounts' => $manifest['mounts'] ?? [],
                        'clickup_show' => $manifest['clickup_show'] ?? [],
                        'public_endpoints' => $manifest['public_endpoints'] ?? [],
                        'path' => $manifest['path'],
                        'source' => $manifest['source'],
                        'install_sql' => $manifest['install_sql'] ?? null,
                        'uninstall_sql' => $manifest['uninstall_sql'] ?? null,
                        'install_sql_mysql' => $manifest['install_sql_mysql'] ?? null,
                        'install_sql_sqlite' => $manifest['install_sql_sqlite'] ?? null,
                        'uninstall_sql_mysql' => $manifest['uninstall_sql_mysql'] ?? null,
                        'uninstall_sql_sqlite' => $manifest['uninstall_sql_sqlite'] ?? null,
                        'depends_on' => $manifest['depends_on'] ?? [],
                        'suggests' => $manifest['suggests'] ?? [],
                        'conflicts_with' => $manifest['conflicts_with'] ?? [],
                        'provides' => $manifest['provides'] ?? [],
                        'consumes' => $manifest['consumes'] ?? [],
                        'hooks' => $manifest['hooks'] ?? [],
                        'integration_points' => $manifest['integration_points'] ?? [],
                        'staff_mobile' => $manifest['staff_mobile'] ?? null,
                        'companion_api' => $manifest['companion_api'] ?? null,
                    ],
                    JSON_UNESCAPED_UNICODE
                ),
            ];

            if ($existing) {
                $metadataUnchanged = (string) ($existing['metadata'] ?? '') === (string) $params[':metadata'];
                $moduleUnchanged = (string) ($existing['name'] ?? '') === (string) $params[':name']
                    && (string) ($existing['description'] ?? '') === (string) $params[':description']
                    && (string) ($existing['version'] ?? '') === (string) $params[':version']
                    && (int) ($existing['is_core'] ?? 0) === (int) $params[':is_core']
                    && $metadataUnchanged;
                if (!$moduleUnchanged) {
                    $update->execute($params);
                }

                if ($manifest['is_core'] && (int) ($existing['enabled'] ?? 0) !== 1) {
                    $forceEnable = $this->pdo->prepare('UPDATE modules SET enabled = 1, updated_at = CURRENT_TIMESTAMP WHERE slug = :slug');
                    $forceEnable->execute([':slug' => $slug]);
                }
                if ($manifest['is_core'] && (int) ($existing['installed'] ?? 0) !== 1) {
                    $forceInstall = $this->pdo->prepare('UPDATE modules SET installed = 1, updated_at = CURRENT_TIMESTAMP WHERE slug = :slug');
                    $forceInstall->execute([':slug' => $slug]);
                }
                continue;
            }

            $params[':installed'] = $manifest['is_core'] ? 1 : 0;
            $params[':enabled'] = $manifest['is_core'] || $manifest['enabled_by_default'] ? 1 : 0;
            $insert->execute($params);
        }

        $this->sincronizarRegistrosModularesHuerfanos($manifiestos);

        $states = $this->obtenerEstados();
        $installedSlugs = [];
        $installedManifiestos = [];
        foreach ($manifiestos as $slug => $manifest) {
            $isInstalled = $manifest['is_core'] || ((bool) ($states[$slug]['installed'] ?? false));
            if (!$isInstalled) {
                continue;
            }
            $installedSlugs[] = $slug;
            $installedManifiestos[$slug] = $manifest;
        }

        $this->sincronizarIdentidadGrupoAdministrador();
        $this->sincronizarAccesosGrupo($installedSlugs);
        $this->aplicarPlantillaPermisosRecomendadaSiCorresponde();
        $this->reconciliarGruposLegacyDesdeUsuarios();
        $this->sincronizarPermisosGrupo($installedManifiestos);
        $this->sincronizarDefinicionesCamposPersonalizados($installedManifiestos);
        $this->repararGrupoUsuariosStockSiEstaDaniado();
        $this->repararGruposAdministradorStock();
        $this->inicializarBaselinesFaltantes();
        $this->sincronizarJerarquiaSidebarErpDesdeEstado($manifiestos, $states);
        $this->sincronizarExposicionesPublicasDesdeManifiestos($manifiestos, $states);
        $this->sincronizarDispatchersPublicos();
        $this->synchronizationCompleted = true;
    }

    private function sincronizarRegistrosModularesHuerfanos(array $manifiestos): void
    {
        $knownSlugs = array_fill_keys(array_keys($manifiestos), true);
        $stmt = $this->pdo->query('SELECT slug, is_core FROM modules');
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $markMissing = $this->pdo->prepare('
            UPDATE modules
            SET installed = 0,
                enabled = 0,
                updated_at = CURRENT_TIMESTAMP
            WHERE slug = :slug
        ');
        $deleteAccess = $this->pdo->prepare('DELETE FROM module_group_access WHERE module_slug = :slug');
        $deletePerms = $this->pdo->prepare('DELETE FROM module_group_permissions WHERE module_slug = :slug');

        foreach ($rows as $row) {
            $slug = strtolower(trim((string) ($row['slug'] ?? '')));
            if ($slug === '' || isset($knownSlugs[$slug])) {
                continue;
            }
            if ((int) ($row['is_core'] ?? 0) === 1) {
                continue;
            }

            $markMissing->execute([':slug' => $slug]);
            $deleteAccess->execute([':slug' => $slug]);
            $deletePerms->execute([':slug' => $slug]);
        }
    }

    public function obtenerModulos(): array
    {
        $this->sincronizar();
        $manifiestos = $this->obtenerManifiestos();
        $manifestSlugs = [];
        foreach ($manifiestos as $manifest) {
            $slug = strtolower(trim((string) ($manifest['slug'] ?? '')));
            if ($slug === '') {
                continue;
            }
            $manifestSlugs[$slug] = true;
        }

        $stmt = $this->pdo->query('SELECT slug, name, description, version, is_core, installed, enabled, metadata, created_at, updated_at FROM modules ORDER BY is_core DESC, name ASC');
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $externalSlugs = [];
        foreach ($rows as $rowCandidate) {
            $isCore = (int) ($rowCandidate['is_core'] ?? 0) === 1;
            $slug = strtolower(trim((string) ($rowCandidate['slug'] ?? '')));
            if (!$isCore && $slug !== '' && isset($manifestSlugs[$slug])) {
                $externalSlugs[] = $slug;
            }
        }
        $executedMigrationsMap = $this->obtenerMigracionesEjecutadasPorModulo($externalSlugs);

        $visibleRows = [];
        foreach ($rows as $row) {
            $row['is_core'] = (int) ($row['is_core'] ?? 0) === 1;
            $row['installed'] = (int) ($row['installed'] ?? 0) === 1;
            $row['enabled'] = (int) ($row['enabled'] ?? 0) === 1;
            $row['metadata'] = $this->decodeJson((string) ($row['metadata'] ?? '{}'));

            $slug = (string) ($row['slug'] ?? '');
            $normalizedSlug = strtolower(trim($slug));
            if (!$row['is_core'] && ($normalizedSlug === '' || !isset($manifestSlugs[$normalizedSlug]))) {
                continue;
            }

            $files = $row['is_core'] ? [] : $this->obtenerArchivosMigracionModulo($row['metadata']);
            $executed = $executedMigrationsMap[$normalizedSlug]['filenames'] ?? [];
            $appliedCount = 0;
            foreach ($files as $filename) {
                if (isset($executed[$filename])) {
                    $appliedCount++;
                }
            }
            $totalCount = count($files);
            $pendingCount = max(0, $totalCount - $appliedCount);
            $last = $executedMigrationsMap[$normalizedSlug]['last'] ?? null;

            $row['migration_status'] = [
                'total' => $totalCount,
                'applied' => $appliedCount,
                'pending' => $pendingCount,
                'failed' => (int) ($executedMigrationsMap[$normalizedSlug]['failed_count'] ?? 0),
                'last_failed_filename' => (string) ($executedMigrationsMap[$normalizedSlug]['last_failed_filename'] ?? ''),
                'last_failed_at' => (string) ($executedMigrationsMap[$normalizedSlug]['last_failed_at'] ?? ''),
                'last_filename' => is_array($last) ? (string) ($last['filename'] ?? '') : '',
                'last_executed_at' => is_array($last) ? (string) ($last['executed_at'] ?? '') : '',
            ];

            $visibleRows[] = $row;
        }

        return $visibleRows;
    }

    private function obtenerArchivosMigracionModulo(array $metadata): array
    {
        $modulePath = (string) ($metadata['path'] ?? '');
        if ($modulePath === '' || !is_dir($modulePath)) {
            return [];
        }

        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $driverDir = $driver === 'sqlite' ? 'sqlite' : 'mysql';
        $dir = $modulePath . DIRECTORY_SEPARATOR . 'db' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . $driverDir;
        if (!is_dir($dir)) {
            return [];
        }

        $files = glob($dir . DIRECTORY_SEPARATOR . '*.sql') ?: [];
        $names = array_map(static fn(string $path): string => basename($path), $files);
        sort($names, SORT_STRING);
        return array_values(array_unique($names));
    }

    private function obtenerMigracionesEjecutadasPorModulo(array $moduleSlugs): array
    {
        $result = [];
        $slugs = array_values(array_filter(array_map(static fn($v): string => strtolower(trim((string) $v)), $moduleSlugs)));
        if ($slugs === []) {
            return $result;
        }

        $this->asegurarTablaMigracionesModulo();
        $placeholders = implode(',', array_fill(0, count($slugs), '?'));
        $stmt = $this->pdo->prepare("
            SELECT module_slug, filename, executed_at, status, last_attempted_at
            FROM module_schema_migrations
            WHERE module_slug IN ({$placeholders})
            ORDER BY module_slug ASC, id DESC
        ");
        $stmt->execute($slugs);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $slug = strtolower(trim((string) ($row['module_slug'] ?? '')));
            $filename = (string) ($row['filename'] ?? '');
            if ($slug === '' || $filename === '') {
                continue;
            }
            if (!isset($result[$slug])) {
                $result[$slug] = [
                    'filenames' => [],
                    'last' => null,
                    'failed_count' => 0,
                    'last_failed_filename' => '',
                    'last_failed_at' => '',
                ];
            }
            $status = strtolower(trim((string) ($row['status'] ?? 'applied')));
            if ($status === 'applied') {
                $result[$slug]['filenames'][$filename] = true;
            }
            if ($status === 'failed') {
                $result[$slug]['failed_count'] = (int) $result[$slug]['failed_count'] + 1;
                if ((string) $result[$slug]['last_failed_filename'] === '') {
                    $result[$slug]['last_failed_filename'] = $filename;
                    $result[$slug]['last_failed_at'] = (string) ($row['last_attempted_at'] ?? '');
                }
            }
            if ($result[$slug]['last'] === null && $status === 'applied') {
                $result[$slug]['last'] = [
                    'filename' => $filename,
                    'executed_at' => (string) ($row['executed_at'] ?? ''),
                ];
            }
        }

        return $result;
    }

    public function obtenerVista(string $view, ?int $groupId = null): ?array
    {
        $view = strtolower(trim($view));
        if ($view === '') {
            return null;
        }

        $this->sincronizar();
        $manifiestos = $this->obtenerManifiestos();
        $status = $this->obtenerEstados();

        foreach ($manifiestos as $slug => $manifest) {
            $installed = $manifest['is_core'] || ((bool) ($status[$slug]['installed'] ?? false));
            $enabled = $installed && ($manifest['is_core'] || ((bool) ($status[$slug]['enabled'] ?? false)));
            $allowed = $this->puedeAccederModulo($slug, $groupId);
            foreach ($manifest['views'] as $entry) {
                if (($entry['id'] ?? '') !== $view) {
                    continue;
                }

                return [
                    'slug' => $slug,
                    'view' => $view,
                    'title' => $entry['title'] ?? $view,
                    'path' => $entry['path'] ?? null,
                    'enabled' => $enabled,
                    'allowed' => $allowed,
                    'is_core' => $manifest['is_core'],
                    'menu' => (bool) ($entry['menu'] ?? false),
                    'order' => (int) ($entry['order'] ?? 999),
                    'permissions' => is_array($entry['permissions'] ?? null) ? $entry['permissions'] : ['ver'],
                ];
            }
        }

        return null;
    }

    /**
     * Comprueba el acceso a una vista según el contrato declarado en su manifiesto.
     * Las vistas de formulario pueden declarar sólo capacidades operativas, sin `.ver`.
     */
    public function tienePermisoVista(string $view, ?int $groupId = null): bool
    {
        $view = strtolower(trim($view));
        if ($view === '') {
            return false;
        }

        $this->sincronizar();
        $manifiestos = $this->obtenerManifiestos();
        $status = $this->obtenerEstados();

        foreach ($manifiestos as $slug => $manifest) {
            $installed = $manifest['is_core'] || ((bool) ($status[$slug]['installed'] ?? false));
            $enabled = $installed && ($manifest['is_core'] || ((bool) ($status[$slug]['enabled'] ?? false)));
            if (!$enabled || !$this->puedeAccederModulo($slug, $groupId)) {
                continue;
            }

            foreach ($manifest['views'] as $entry) {
                if (($entry['id'] ?? '') !== $view) {
                    continue;
                }

                return $this->tienePermisoEntradaVista($slug, $view, $entry, $groupId);
            }
        }

        return false;
    }

    /** @param array<string,mixed> $entry */
    private function tienePermisoEntradaVista(string $slug, string $view, array $entry, ?int $groupId): bool
    {
        $permissions = $this->normalizarPermisos($entry['permissions'] ?? ['ver']);
        // Configuración API tiene permisos finos por sección. El permiso
        // legacy `.ver` sigue concediendo acceso completo, pero una
        // capacidad concreta también debe permitir abrir la vista para que
        // su propia UI pueda ocultar el resto de secciones.
        $required = $view !== 'configuracion_api' && in_array('ver', $permissions, true)
            ? ['ver']
            : $permissions;
        foreach ($required as $permission) {
            if ($this->tienePermiso($slug, $view . '.' . $permission, $groupId)) {
                return true;
            }
        }

        return false;
    }

    public function obtenerAccionModulo(string $viewId, string $actionId, ?int $groupId = null): ?array
    {
        $viewId = strtolower(trim($viewId));
        $actionId = strtolower(trim($actionId));
        if ($viewId === '' || $actionId === '') {
            return null;
        }

        $this->sincronizar();
        $manifiestos = $this->obtenerManifiestos();
        $status = $this->obtenerEstados();

        foreach ($manifiestos as $slug => $manifest) {
            $installed = $manifest['is_core'] || ((bool) ($status[$slug]['installed'] ?? false));
            $enabled = $installed && ($manifest['is_core'] || ((bool) ($status[$slug]['enabled'] ?? false)));
            if (!$enabled) {
                continue;
            }
            if (!$this->puedeAccederModulo($slug, $groupId)) {
                continue;
            }

            foreach (($manifest['actions'] ?? []) as $action) {
                if (!is_array($action)) {
                    continue;
                }

                if (($action['view'] ?? '') !== $viewId || ($action['id'] ?? '') !== $actionId) {
                    continue;
                }

                return [
                    'slug' => $slug,
                    'view' => $viewId,
                    'id' => $actionId,
                    'permission' => (string) ($action['permission'] ?? ''),
                    'methods' => is_array($action['methods'] ?? null) ? $action['methods'] : [],
                    'path' => (string) ($action['path'] ?? ''),
                ];
            }
        }

        return null;
    }

    /**
     * Resuelve una acción publicada por una capability instalada y habilitada.
     *
     * Los consumidores no deben conocer el slug ni la ruta física del proveedor;
     * este método mantiene esa resolución dentro del contrato del core.
     *
     * @return array<string, mixed>|null
     */
    public function obtenerAccionPorCapacidad(string $capability, string $actionId, ?int $groupId = null): ?array
    {
        $capability = strtolower(trim($capability));
        $actionId = strtolower(trim($actionId));
        if ($capability === '' || $actionId === '') {
            return null;
        }

        $this->sincronizar();
        $manifiestos = $this->obtenerManifiestos();
        $status = $this->obtenerEstados();

        foreach ($manifiestos as $slug => $manifest) {
            $provides = is_array($manifest['provides'] ?? null) ? $manifest['provides'] : [];
            if (!in_array($capability, $provides, true)) {
                continue;
            }

            $installed = !empty($manifest['is_core']) || ((bool) ($status[$slug]['installed'] ?? false));
            $enabled = $installed && (!empty($manifest['is_core']) || ((bool) ($status[$slug]['enabled'] ?? false)));
            if (!$enabled || !$this->puedeAccederModulo((string) $slug, $groupId)) {
                continue;
            }

            foreach (($manifest['actions'] ?? []) as $action) {
                if (!is_array($action) || (string) ($action['id'] ?? '') !== $actionId) {
                    continue;
                }

                return [
                    'capability' => $capability,
                    'slug' => (string) $slug,
                    'view' => (string) ($action['view'] ?? ''),
                    'id' => $actionId,
                    'permission' => (string) ($action['permission'] ?? ''),
                    'methods' => is_array($action['methods'] ?? null) ? $action['methods'] : [],
                    'path' => (string) ($action['path'] ?? ''),
                ];
            }
        }

        return null;
    }

    public function obtenerNavegacionModular(?int $groupId = null, bool $includeMobileOverrides = false): array
    {
        $this->sincronizar();
        $manifiestos = $this->obtenerManifiestos();
        $status = $this->obtenerEstados();
        $iconCatalog = $this->obtenerCatalogoIconosSidebar();
        $sidebarConfig = $includeMobileOverrides ? $this->obtenerConfiguracionSidebar() : [];
        $result = [];

        foreach ($manifiestos as $slug => $manifest) {
            $installed = $manifest['is_core'] || ((bool) ($status[$slug]['installed'] ?? false));
            $enabled = $installed && ($manifest['is_core'] || ((bool) ($status[$slug]['enabled'] ?? false)));
            if (!$enabled) {
                continue;
            }
            if (!$this->puedeAccederModulo($slug, $groupId)) {
                continue;
            }

            $clickupShowLinks = !($manifest['is_core'] ?? false)
                ? $this->resolverEnlacesClickupShow($slug, $manifest, $groupId)
                : [];

            foreach ($manifest['views'] as $entry) {
                if (!($entry['menu'] ?? false)) {
                    continue;
                }
                $viewId = strtolower(trim((string) ($entry['id'] ?? '')));
                if ($viewId === '' || !$this->tienePermisoVista($viewId, $groupId)) {
                    continue;
                }

                $result[] = [
                    'slug' => $slug,
                    'view' => $entry['id'],
                    'title' => $entry['title'],
                    'url' => '',
                    'order' => (int) ($entry['order'] ?? 999),
                    'parent_view' => strtolower(trim((string) ($entry['parent_view'] ?? ''))),
                    'icon_key' => $this->resolverIconoSidebar($entry['id'], (string) ($entry['icon'] ?? '')),
                    'is_core' => $manifest['is_core'],
                    'is_custom' => false,
                    'hidden' => false,
                    'clickup_show_links' => $clickupShowLinks,
                    // Las vistas modulares pueden solicitar una presentación contextual sin
                    // acoplar el sidebar a cada módulo (por ejemplo, una calculadora modal).
                    'presentation' => is_array($entry['presentation'] ?? null) ? $entry['presentation'] : [],
                ];
            }
        }

        $byView = [];
        foreach ($result as $idx => $entry) {
            $view = (string) ($entry['view'] ?? '');
            if ($view !== '') {
                $byView[$view] = $idx;
            }
        }

        foreach ($sidebarConfig as $viewId => $override) {
            if (!isset($byView[$viewId])) {
                continue;
            }
            $idx = (int) $byView[$viewId];
            if (isset($override['order']) && is_numeric((string) $override['order'])) {
                $result[$idx]['order'] = max(1, min(99999, (int) $override['order']));
            }
            $overrideTitle = trim((string) ($override['title'] ?? ''));
            if ($overrideTitle !== '') {
                $result[$idx]['title'] = $overrideTitle;
            }
            $overrideUrl = trim((string) ($override['url'] ?? ''));
            if ($overrideUrl !== '') {
                $result[$idx]['url'] = $overrideUrl;
            }
            $iconKey = $this->normalizarIconoSidebarKey((string) ($override['icon'] ?? ''));
            if ($iconKey !== '' && isset($iconCatalog[$iconKey])) {
                $result[$idx]['icon_key'] = $iconKey;
            }
            $result[$idx]['hidden'] = !empty($override['hidden']);
        }

        foreach ($sidebarConfig as $viewId => $override) {
            $isCustom = (bool) ($override['custom'] ?? false);
            if (!$isCustom || isset($byView[$viewId])) {
                continue;
            }
            $customTitle = trim((string) ($override['title'] ?? ''));
            if ($customTitle === '') {
                $customTitle = strtoupper(str_replace('_', ' ', $viewId));
            }
            $customOrder = max(1, min(99999, (int) ($override['order'] ?? 999)));
            $customParent = strtolower(trim((string) ($override['parent_view'] ?? '')));
            if ($customParent === $viewId) {
                $customParent = '';
            }
            $customIconKey = $this->normalizarIconoSidebarKey((string) ($override['icon'] ?? ''));
            if ($customIconKey === '' || !isset($iconCatalog[$customIconKey])) {
                $customIconKey = 'folder';
            }
            $customUrl = trim((string) ($override['url'] ?? ''));
            if ($customUrl === '') {
                $customUrl = '#';
            }
            $result[] = [
                'slug' => 'crm_core',
                'view' => $viewId,
                'title' => $customTitle,
                'url' => $customUrl,
                'order' => $customOrder,
                'parent_view' => $customParent,
                'icon_key' => $customIconKey,
                'is_core' => true,
                'is_custom' => true,
                'hidden' => !empty($override['hidden']),
            ];
            $byView[$viewId] = count($result) - 1;
        }

        // Segunda pasada de jerarquía: ya con nodos custom cargados, aplicar parent_view global.
        foreach ($sidebarConfig as $viewId => $override) {
            $viewId = strtolower(trim((string) $viewId));
            if ($viewId === '' || !isset($byView[$viewId])) {
                continue;
            }
            $parentView = strtolower(trim((string) ($override['parent_view'] ?? '')));
            if ($parentView === '' || $parentView === $viewId || !isset($byView[$parentView])) {
                continue;
            }
            $idx = (int) $byView[$viewId];
            $result[$idx]['parent_view'] = $parentView;
        }

        $result = $this->normalizarJerarquiaSidebar($result);

        usort($result, static function (array $a, array $b): int {
            if ($a['order'] === $b['order']) {
                return strcmp((string) $a['title'], (string) $b['title']);
            }
            return $a['order'] <=> $b['order'];
        });

        return $result;
    }

    /**
     * La navegación legacy es la superficie responsive/móvil y consume la
     * estructura global administrada, nunca una preferencia individual.
     */
    public function obtenerNavegacionMovil(?int $groupId = null): array
    {
        return $this->obtenerNavegacionModular($groupId, true);
    }

    /**
     * Nombre visible de cada módulo por slug, incluido core.
     *
     * Reutiliza el manifiesto ya memoizado en $this->manifestCache por
     * obtenerManifiestos(): no ejecuta una consulta nueva. Lo consume el rail
     * del shell (src/UI/ClickupSidebarCatalog::buildContextSections) para
     * etiquetar el botón propio de un módulo externo con 2 o más entradas,
     * en vez de mostrar su slug crudo (CONTRATO_CORE_SHELL.md §7).
     *
     * @return array<string,string> slug => nombre del módulo
     */
    public function obtenerNombresModulos(): array
    {
        $this->sincronizar();
        $names = [];
        foreach ($this->obtenerManifiestos() as $slug => $manifest) {
            $slug = strtolower(trim((string) $slug));
            if ($slug === '') {
                continue;
            }
            $name = trim((string) ($manifest['name'] ?? ''));
            $names[$slug] = $name !== '' ? $name : $slug;
        }

        return $names;
    }

    /**
     * Icono declarado por cada módulo en su manifiesto, por slug.
     *
     * Gemelo exacto de self::obtenerNombresModulos(): misma fuente
     * (self::obtenerManifiestos(), ya memoizado en $this->manifestCache, sin
     * consulta nueva) y mismo consumidor -el rail del shell,
     * src/UI/ClickupSidebarCatalog::buildContextSections(), que lo recibe como
     * $module_icons y lo usa como icono deseado del pin propio de un módulo
     * externo con 2 o más entradas-.
     *
     * Sólo devuelve los slugs que DECLARAN el campo: un módulo sin `icon` no
     * aparece, y su pin sigue resolviéndose como hasta ahora (icon_key de su
     * primera entrada y, si no, reparto automático). Así un módulo de terceros
     * escrito antes de este campo no cambia de comportamiento.
     *
     * @return array<string,string> slug => clave de icono declarada
     */
    public function obtenerIconosModulos(): array
    {
        $this->sincronizar();
        $icons = [];
        foreach ($this->obtenerManifiestos() as $slug => $manifest) {
            $slug = strtolower(trim((string) $slug));
            if ($slug === '') {
                continue;
            }
            $icon = $this->normalizarIconoModuloKey((string) ($manifest['icon'] ?? ''));
            if ($icon === '') {
                continue;
            }
            $icons[$slug] = $icon;
        }

        return $icons;
    }

    /**
     * Catálogo HEREDADO de iconos del sidebar: trazados sueltos (sin <svg>),
     * estilo Heroicons outline 24x24 con `stroke-width=2`, que la vista
     * envuelve al pintar (views/sidebar_clickup.php, $clickupGroupIcon).
     *
     * NO es el catálogo que decide el icono de un pin del rail. La resolución
     * real es, en este orden: App\UI\LineMdSidebarIcons primero -la familia
     * animada, y la ÚNICA que alimenta el fondo de reserva de
     * ClickupSidebarCatalog::fallbackIconPool()-, y este catálogo después.
     * Un glifo de negocio nuevo para un módulo externo va en
     * LineMdSidebarIcons::paths(), no aquí: aquí sólo viven las claves que
     * alimentan el desplegable de configuracion_sidebar.php y la resolución
     * por vista de self::resolverIconoSidebar().
     */
    public function obtenerCatalogoIconosSidebar(): array
    {
        return [
            'dashboard' => "<path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'></path>",
            'users' => "<path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M12 4.354a4 4 0 110 7.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z'></path>",
            'mail' => "<path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z'></path>",
            'clients' => "<path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z'></path>",
            'prospects' => "<path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M8 10h.01M12 10h.01M16 10h.01M9 16h6M4 6h16M5 20h14a1 1 0 001-1V7a1 1 0 00-1-1H5a1 1 0 00-1 1v12a1 1 0 001 1z'></path>",
            'tasks' => "<path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M9 5H7a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2V9m-7-4h5m0 0v5m0-5L10 14'></path>",
            'calendar' => "<path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M8 7V3m8 4V3m-9 8h10m-11 9h12a2 2 0 002-2V7a2 2 0 00-2-2H6a2 2 0 00-2 2v11a2 2 0 002 2z'></path>",
            'notes' => "<path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M7 8h10M7 12h8m-8 4h6M5 4h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V5a1 1 0 011-1z'></path>",
            'lightbulb' => "<path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M9 18h6M10 22h4M12 2a7 7 0 00-4 12.74c.76.52 1.25 1.25 1.47 2.1h5.06c.22-.85.71-1.58 1.47-2.1A7 7 0 0012 2z'></path>",
            'shield' => "<path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z'></path>",
            'modules' => "<path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M7 7h.01M3 17l4-4m0 0l3-3m-3 3l-4-4m4 4h10m4 0h.01M17 17l4-4m0 0l-4-4m4 4H11'></path>",
            'settings' => "<path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z'></path>",
            'briefcase' => "<path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M20 13V7a2 2 0 00-2-2h-3V4a2 2 0 00-2-2h-2a2 2 0 00-2 2v1H6a2 2 0 00-2 2v6m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0H4m8 0v1m-4 0h8'></path>",
            'chart' => "<path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M11 3v18m-4-4v4m8-10v10m4-14v14'></path>",
            'clock' => "<path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'></path>",
            'folder' => "<path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M3 7a2 2 0 012-2h3l2 2h9a2 2 0 012 2v1H3V7z'></path><path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M3 10h18l-2 9a2 2 0 01-2 1H7a2 2 0 01-2-1l-2-9z'></path>",
            'file' => "<path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h7.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'></path>",
        ];
    }

    public function obtenerOpcionesConfiguracionSidebar(?int $groupId = null): array
    {
        $items = $this->obtenerNavegacionMovil($groupId);
        $knownViews = [];
        foreach ($items as $item) {
            $viewId = strtolower(trim((string) ($item['view'] ?? '')));
            if ($viewId !== '') {
                $knownViews[$viewId] = true;
            }
        }

        // Las secciones de Configuración no forman parte del menú principal,
        // pero se administran desde este editor. Esta proyección no modifica
        // obtenerNavegacionMovil(), que sigue sirviendo sólo al sidebar general.
        require_once dirname(__DIR__) . '/UI/AdminSettingsCatalog.php';
        $overrides = $this->obtenerConfiguracionSidebar();
        foreach (\App\UI\AdminSettingsCatalog::entries() as $entry) {
            $viewId = strtolower(trim((string) ($entry['view'] ?? '')));
            if ($viewId === '' || isset($knownViews[$viewId])) {
                continue;
            }

            $items[] = [
                'slug' => 'crm_core',
                'view' => $viewId,
                'title' => (string) ($entry['label'] ?? $viewId),
                'url' => '',
                'order' => 90000,
                'parent_view' => '',
                'icon_key' => 'settings',
                'is_core' => true,
                'is_custom' => false,
                'is_settings_entry' => true,
                'hidden' => !empty($overrides[$viewId]['hidden']),
            ];
            $knownViews[$viewId] = true;
        }

        return $items;
    }

    /**
     * Vistas que el administrador ha retirado del menú lateral desde
     * configuracion_sidebar («En el menú» desmarcado).
     *
     * Lote "panel del CRM base" (2026-09): de todo lo que gobierna esa
     * pantalla -orden, título, URL, jerarquía, icono y visibilidad- la
     * visibilidad es lo ÚNICO que cruza al escritorio. El resto sigue siendo
     * estructura del cajón móvil (self::obtenerNavegacionMovil()), porque el
     * rail y el panel contextual derivan su taxonomía del catálogo y de los
     * permisos, no de una preferencia guardada
     * (src/UI/ClickupSidebarCatalog::CONTEXT_SECTION_BY_VIEW).
     *
     * Por eso este método existe aparte de $includeMobileOverrides: el shell
     * de escritorio necesita el filtro de visibilidad SIN heredar la
     * reordenación ni el reparentado del cajón. Ocultar sigue sin ser un
     * permiso: la ruta y el permiso de la vista quedan intactos, sólo
     * desaparece su entrada del menú.
     *
     * @return array<string,bool> viewId => true (sólo las ocultas)
     */
    public function obtenerVistasOcultasSidebar(): array
    {
        $hidden = [];
        foreach ($this->obtenerConfiguracionSidebar() as $viewId => $override) {
            $viewId = strtolower(trim((string) $viewId));
            if ($viewId === '' || empty($override['hidden'])) {
                continue;
            }
            $hidden[$viewId] = true;
        }

        return $hidden;
    }

    public function guardarConfiguracionSidebar(array $items, ?int $groupId = null): array
    {
        $availableItems = $this->obtenerOpcionesConfiguracionSidebar($groupId);
        $allowedViews = [];
        // Entradas del CRM base: vistas de `crm_core` que NO son un nodo
        // creado a mano. Lote "panel del CRM base" (2026-09): su sitio dentro
        // del menú del CRM no es organizable -ni padre ni URL-, porque esa
        // taxonomía la declara el catálogo del núcleo
        // (src/UI/ClickupSidebarCatalog::CONTEXT_SECTION_BY_VIEW) y sacarlas
        // de ahí deja el bloque del CRM desmembrado en el cajón y sin efecto
        // ninguno en el escritorio. Lo que sí se puede es OCULTARLAS, además
        // de retitularlas, reordenarlas y cambiarles el icono.
        $baseCrmViews = [];
        $settingsViews = [];
        foreach ($availableItems as $entry) {
            $view = (string) ($entry['view'] ?? '');
            if ($view !== '') {
                $allowedViews[$view] = true;
                if (!empty($entry['is_core']) && empty($entry['is_custom'])) {
                    $baseCrmViews[strtolower(trim($view))] = true;
                }
                if (!empty($entry['is_settings_entry'])) {
                    $settingsViews[strtolower(trim($view))] = true;
                }
            }
        }

        if ($allowedViews === []) {
            return ['ok' => false, 'error' => 'No hay vistas de menú disponibles para configurar.'];
        }

        $iconCatalog = $this->obtenerCatalogoIconosSidebar();
        $normalized = [];
        foreach ($items as $viewId => $row) {
            $viewId = strtolower(trim((string) $viewId));
            if ($viewId === '' || !is_array($row)) {
                continue;
            }
            $isCustom = (bool) ((int) ($row['is_custom'] ?? 0));
            if (!isset($allowedViews[$viewId]) && !$isCustom) {
                continue;
            }
            if ($isCustom && !preg_match('/^custom_[a-z0-9_]+$/', $viewId)) {
                continue;
            }

            $isBaseCrmView = isset($baseCrmViews[$viewId]);
            $isSettingsView = isset($settingsViews[$viewId]);

            $order = max(1, min(99999, (int) ($row['order'] ?? 999)));
            $parentView = strtolower(trim((string) ($row['parent_view'] ?? '')));
            if ($parentView === $viewId || (!isset($allowedViews[$parentView]) && !isset($items[$parentView]))) {
                $parentView = '';
            }
            $iconKey = $this->normalizarIconoSidebarKey((string) ($row['icon'] ?? ''));
            if ($iconKey === '' || !isset($iconCatalog[$iconKey])) {
                $iconKey = '';
            }
            $title = trim((string) ($row['title'] ?? ''));
            $url = trim((string) ($row['url'] ?? ''));
            if ($url === '') {
                $url = '#';
            }
            // El editor ya no pinta esos dos campos para una entrada del CRM
            // base (views/configuracion_sidebar.php), pero el guardado no
            // puede confiar en el formulario: una petición fabricada a mano
            // reparentaría igual. Se neutralizan aquí, que es donde se decide.
            // `url` vuelve a cadena vacía -no '#'-, para que
            // self::obtenerNavegacionModular() no aplique ningún override y la
            // entrada conserve su ruta natural.
            if ($isBaseCrmView) {
                $parentView = '';
                $url = '';
            }

            // La casilla del editor viaja como "visible": una fila que no la trae
            // -por ejemplo un nodo recien anadido desde el navegador- se guarda
            // visible, que es el comportamiento historico.
            $isHidden = ((int) ($row['visible'] ?? 1)) === 0;

            if ($isSettingsView) {
                // El catálogo administrativo conserva etiqueta, grupo, icono
                // y ruta; aquí sólo se persiste su presencia en navegación.
                $normalized[$viewId] = ['hidden' => $isHidden];
                continue;
            }

            $normalized[$viewId] = [
                'order' => $order,
                'parent_view' => $parentView,
                'icon' => $iconKey,
                'title' => $title,
                'url' => $url,
                'custom' => $isCustom,
                'hidden' => $isHidden,
            ];
        }

        $payload = json_encode([
            'version' => 1,
            'updated_at' => date('c'),
            'items' => $normalized,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($payload)) {
            return ['ok' => false, 'error' => 'No se pudo serializar la configuración del sidebar.'];
        }

        $this->guardarSetting('sidebar_menu_overrides_v1', $payload);
        return ['ok' => true, 'message' => 'Configuración global del sidebar guardada.'];
    }

    /**
     * Devuelve los títulos legibles de todas las vistas modulares accesibles,
     * incluidas las vistas internas que no aparecen en la barra lateral.
     *
     * @return array<string, string>
     */
    public function obtenerTitulosVistas(?int $groupId = null): array
    {
        $this->sincronizar();
        $manifiestos = $this->obtenerManifiestos();
        $status = $this->obtenerEstados();
        $titulos = [];

        foreach ($manifiestos as $slug => $manifest) {
            $installed = $manifest['is_core'] || ((bool) ($status[$slug]['installed'] ?? false));
            $enabled = $installed && ($manifest['is_core'] || ((bool) ($status[$slug]['enabled'] ?? false)));
            if (!$enabled || !$this->puedeAccederModulo($slug, $groupId)) {
                continue;
            }

            foreach (($manifest['views'] ?? []) as $entry) {
                $viewId = strtolower(trim((string) ($entry['id'] ?? '')));
                $title = trim((string) ($entry['title'] ?? ''));
                if ($viewId === '' || $title === '' || !$this->tienePermiso($slug, $viewId . '.ver', $groupId)) {
                    continue;
                }
                $titulos[$viewId] = $title;
            }
        }

        return $titulos;
    }

    /**
     * Proyecta la ubicación navegable de cada vista accesible para el shell.
     * Incluye vistas internas que no aparecen en el menú y conserva como
     * destino superior la raíz autorizada de su módulo.
     *
     * @return array<string,array{module_slug:string,module_label:string,view_label:string,home_view:string,root_view:string,parent_view:string,parent_label:string}>
     */
    public function obtenerContextosNavegacionVistas(?int $groupId = null): array
    {
        $this->sincronizar();
        $manifiestos = $this->obtenerManifiestos();
        $status = $this->obtenerEstados();
        $contexts = [];

        foreach ($manifiestos as $slug => $manifest) {
            $isCore = (bool) ($manifest['is_core'] ?? false);
            $installed = $isCore || (bool) ($status[$slug]['installed'] ?? false);
            $enabled = $installed && ($isCore || (bool) ($status[$slug]['enabled'] ?? false));
            if (!$enabled || !$this->puedeAccederModulo($slug, $groupId)) {
                continue;
            }

            $accessibleViews = [];
            foreach (($manifest['views'] ?? []) as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $viewId = strtolower(trim((string) ($entry['id'] ?? '')));
                $title = trim((string) ($entry['title'] ?? ''));
                if ($viewId === '' || $title === '' || !$this->tienePermisoEntradaVista($slug, $viewId, $entry, $groupId)) {
                    continue;
                }
                $accessibleViews[$viewId] = [
                    'title' => $title,
                    'menu' => !empty($entry['menu']),
                    'order' => (int) ($entry['order'] ?? 999),
                    'parent_view' => strtolower(trim((string) ($entry['parent_view'] ?? ''))),
                ];
            }
            if ($accessibleViews === []) {
                continue;
            }

            uasort($accessibleViews, static function (array $a, array $b): int {
                return $a['order'] <=> $b['order'] ?: strcmp($a['title'], $b['title']);
            });
            $menuViews = array_filter($accessibleViews, static fn (array $entry): bool => $entry['menu']);
            $rootView = $isCore && isset($accessibleViews['dashboard'])
                ? 'dashboard'
                : (string) array_key_first($menuViews !== [] ? $menuViews : $accessibleViews);
            $moduleLabel = $isCore
                ? 'CRM'
                : trim((string) ($manifest['name'] ?? $slug));
            if ($moduleLabel === '') {
                $moduleLabel = ucwords(str_replace(['_', '-'], ' ', (string) $slug));
            }

            foreach ($accessibleViews as $viewId => $entry) {
                $declaredParent = (string) $entry['parent_view'];
                $parentView = $declaredParent !== '' && isset($accessibleViews[$declaredParent])
                    ? $declaredParent
                    : $rootView;
                $parentLabel = $parentView === $rootView
                    ? $moduleLabel
                    : (string) ($accessibleViews[$parentView]['title'] ?? $moduleLabel);
                $contexts[$viewId] = [
                    'module_slug' => (string) $slug,
                    'module_label' => $moduleLabel,
                    'view_label' => (string) $entry['title'],
                    // `root_view` es la raíz de un módulo y se conserva para
                    // describir jerarquía. La casa siempre abandona ese módulo
                    // y vuelve al inicio global del CRM.
                    'home_view' => 'dashboard',
                    'root_view' => $rootView,
                    'parent_view' => $parentView,
                    'parent_label' => $parentLabel,
                ];
            }
        }

        return $contexts;
    }

    public function restablecerConfiguracionSidebar(): array
    {
        $payload = json_encode([
            'version' => 1,
            'updated_at' => date('c'),
            'items' => [],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($payload)) {
            return ['ok' => false, 'error' => 'No se pudo serializar el reseteo del sidebar.'];
        }
        $this->guardarSetting('sidebar_menu_overrides_v1', $payload);
        return ['ok' => true, 'message' => 'Sidebar restaurado a configuración de fábrica.'];
    }

    public function obtenerMontajes(string $point, ?int $groupId = null): array
    {
        $point = $this->normalizarMountPoint($point);
        if ($point === '') {
            return [];
        }

        $this->sincronizar();
        $manifiestos = $this->obtenerManifiestos();
        $status = $this->obtenerEstados();
        $manifiestos = $this->aplicarInterconexionDeclarativa($manifiestos, $status);
        $result = [];

        foreach ($manifiestos as $slug => $manifest) {
            $installed = $manifest['is_core'] || ((bool) ($status[$slug]['installed'] ?? false));
            $enabled = $installed && ($manifest['is_core'] || ((bool) ($status[$slug]['enabled'] ?? false)));
            if (!$enabled) {
                continue;
            }
            if (!$this->puedeAccederModulo($slug, $groupId)) {
                continue;
            }

            foreach (($manifest['mounts'] ?? []) as $mount) {
                if (!is_array($mount)) {
                    continue;
                }
                if (($mount['point'] ?? '') !== $point) {
                    continue;
                }

                $permission = strtolower(trim((string) ($mount['permission'] ?? '')));
                if ($permission !== '' && !$this->tienePermiso($slug, $permission, $groupId)) {
                    continue;
                }

                $mount['slug'] = $slug;
                $result[] = $mount;
            }
        }

        usort($result, static function (array $a, array $b): int {
            $orderA = (int) ($a['order'] ?? 999);
            $orderB = (int) ($b['order'] ?? 999);
            if ($orderA === $orderB) {
                $titleA = (string) ($a['title'] ?? $a['id'] ?? '');
                $titleB = (string) ($b['title'] ?? $b['id'] ?? '');
                return strcmp($titleA, $titleB);
            }
            return $orderA <=> $orderB;
        });

        return $result;
    }

    public function add_hook(string $anchor, callable $callback, int $priority = 10): void
    {
        $anchor = $this->normalizarHookAnchor($anchor);
        if ($anchor === '') {
            return;
        }

        $this->hookSequence++;
        $this->hooks[$anchor][] = [
            'priority' => $priority,
            'seq' => $this->hookSequence,
            'callback' => $callback,
        ];
    }

    public function do_hook(string $anchor, mixed ...$args): void
    {
        $anchor = $this->normalizarHookAnchor($anchor);
        if ($anchor === '') {
            return;
        }

        $this->cargarHooksDeclaradosParaAnchor($anchor);
        if (empty($this->hooks[$anchor])) {
            return;
        }

        $entries = $this->hooks[$anchor];
        usort($entries, static function (array $a, array $b): int {
            $priorityCmp = ((int) ($a['priority'] ?? 10)) <=> ((int) ($b['priority'] ?? 10));
            if ($priorityCmp !== 0) {
                return $priorityCmp;
            }

            return ((int) ($a['seq'] ?? 0)) <=> ((int) ($b['seq'] ?? 0));
        });

        foreach ($entries as $entry) {
            $callback = $entry['callback'] ?? null;
            if (!is_callable($callback)) {
                continue;
            }

            try {
                $callback(...$args);
            } catch (\Throwable $e) {
                error_log('[hooks] Error en anchor "' . $anchor . '": ' . $e->getMessage());
            }
        }
    }

    public function obtenerCapacidadesDisponibles(bool $onlyEnabled = true): array
    {
        $this->sincronizar();
        $manifiestos = $this->obtenerManifiestos();
        $status = $this->obtenerEstados();
        $manifiestos = $this->aplicarInterconexionDeclarativa($manifiestos, $status);

        $catalog = [];
        foreach ($manifiestos as $slug => $manifest) {
            $installed = ($manifest['is_core'] ?? false) === true || ((bool) ($status[$slug]['installed'] ?? false));
            $enabled = $installed && (($manifest['is_core'] ?? false) === true || ((bool) ($status[$slug]['enabled'] ?? false)));
            if (!$installed) {
                continue;
            }
            if ($onlyEnabled && !$enabled) {
                continue;
            }

            $caps = is_array($manifest['provides'] ?? null) ? $manifest['provides'] : [];
            foreach ($caps as $capability) {
                $capability = strtolower(trim((string) $capability));
                if ($capability === '') {
                    continue;
                }
                if (!isset($catalog[$capability])) {
                    $catalog[$capability] = [];
                }
                $catalog[$capability][] = $slug;
            }
        }

        ksort($catalog);
        foreach ($catalog as &$providers) {
            sort($providers);
        }

        return $catalog;
    }

    public function alternarModulo(string $slug, bool $enabled): array
    {
        $slug = strtolower(trim($slug));
        if ($slug === '') {
            return ['ok' => false, 'error' => 'Slug de módulo inválido.'];
        }

        $this->sincronizar();
        $modulos = $this->obtenerModulos();
        $target = null;
        foreach ($modulos as $mod) {
            if (($mod['slug'] ?? '') === $slug) {
                $target = $mod;
                break;
            }
        }

        if (!$target) {
            return ['ok' => false, 'error' => 'El módulo no existe.'];
        }

        if (!empty($target['is_core'])) {
            return ['ok' => false, 'error' => 'No se puede desactivar un módulo del núcleo.'];
        }
        if (empty($target['installed'])) {
            return ['ok' => false, 'error' => 'El módulo no está instalado.'];
        }

        $manifiestos = $this->obtenerManifiestos();
        $status = $this->obtenerEstados();
        $manifest = $manifiestos[$slug] ?? null;
        if (!$manifest || !is_array($manifest)) {
            return ['ok' => false, 'error' => 'No se encontró el manifiesto del módulo.'];
        }

        if ($enabled) {
            $enablePlan = $this->resolverPlanActivacion($slug, $manifiestos, $status);
            if (!($enablePlan['ok'] ?? false)) {
                return $enablePlan;
            }
            $commercialError = $this->validarPlanComercial($enablePlan['enable'] ?? [], $manifiestos);
            if ($commercialError !== null) {
                return ['ok' => false, 'error' => $commercialError];
            }
        } else {
            $disablePlan = $this->resolverPlanDesactivacion($slug, $manifiestos, $status);
            if (!($disablePlan['ok'] ?? false)) {
                return $disablePlan;
            }
        }

        $slugsToToggle = $enabled
            ? array_values(array_unique(array_map('strval', $enablePlan['enable'] ?? [$slug])))
            : array_values(array_unique(array_map('strval', $disablePlan['disable'] ?? [$slug])));
        if ($slugsToToggle === []) {
            $slugsToToggle = [$slug];
        }

        $stmt = $this->pdo->prepare('UPDATE modules SET enabled = :enabled, updated_at = CURRENT_TIMESTAMP WHERE slug = :slug');
        foreach ($slugsToToggle as $toggleSlug) {
            $toggleSlug = strtolower(trim((string) $toggleSlug));
            if ($toggleSlug === '') {
                continue;
            }
            $stmt->execute([
                ':enabled' => $enabled ? 1 : 0,
                ':slug' => $toggleSlug,
            ]);
        }
        $this->stateCache = null;
        $this->sidebarConfigCache = null;

        $verb = $enabled ? 'activados' : 'desactivados';
        return [
            'ok' => true,
            'message' => 'Módulos ' . $verb . ': ' . implode(', ', $slugsToToggle) . '.',
            $enabled ? 'enabled_slugs' : 'disabled_slugs' => $slugsToToggle,
        ];
    }

    public function instalarModulo(string $slug, bool $enable = true, ?int $actorGroupId = null): array
    {
        $slug = strtolower(trim($slug));
        if ($slug === '') {
            return ['ok' => false, 'error' => 'Slug de módulo inválido.'];
        }

        $this->sincronizar();
        $manifiestos = $this->obtenerManifiestos();
        $manifest = $manifiestos[$slug] ?? null;
        if (!$manifest || !is_array($manifest)) {
            return ['ok' => false, 'error' => 'No se encontró el manifiesto del módulo.'];
        }
        if (!empty($manifest['is_core'])) {
            return ['ok' => false, 'error' => 'El módulo núcleo siempre está instalado.'];
        }

        $target = $this->obtenerModuloPorSlug($slug);
        if (!$target) {
            return ['ok' => false, 'error' => 'No se encontró el registro interno del módulo.'];
        }
        if (!empty($target['installed'])) {
            return ['ok' => false, 'error' => 'El módulo ya está instalado.'];
        }

        $status = $this->obtenerEstados();
        $installPlan = $this->resolverPlanInstalacion($slug, $manifiestos, $status, $enable);
        if (!($installPlan['ok'] ?? false)) {
            return $installPlan;
        }
        $commercialError = $this->validarPlanComercial(
            array_merge($installPlan['install'] ?? [], $enable ? ($installPlan['enable'] ?? []) : []),
            $manifiestos
        );
        if ($commercialError !== null) {
            return ['ok' => false, 'error' => $commercialError];
        }

        $transactionStarted = false;
        try {
            $transactionStarted = !$this->pdo->inTransaction() && $this->pdo->beginTransaction();
            $installedNow = [];
            foreach (($installPlan['install'] ?? []) as $installSlug) {
                $installSlug = strtolower(trim((string) $installSlug));
                if ($installSlug === '') {
                    continue;
                }
                $installManifest = $manifiestos[$installSlug] ?? null;
                if (!is_array($installManifest) || !empty($installManifest['is_core'])) {
                    continue;
                }

                // No se puede marcar un módulo como instalado si no ha sido
                // posible localizar y ejecutar su esquema base.
                $this->ejecutarScriptModulo($installManifest, 'install', true);
                $this->ejecutarMigracionesModulo($installSlug, $installManifest);

                $stmt = $this->pdo->prepare('
                    UPDATE modules
                    SET installed = 1,
                        enabled = :enabled,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE slug = :slug
                ');
                $stmt->execute([
                    ':enabled' => $enable ? 1 : 0,
                    ':slug' => $installSlug,
                ]);

                if ($actorGroupId !== null && $actorGroupId > 0) {
                    $this->setAccesoModulo($actorGroupId, $installSlug, true);
                    $this->setPermisos($actorGroupId, $installSlug, $this->obtenerPermissionKeysDeManifest($installManifest), true);
                }
                $this->sincronizarJerarquiaSidebarFamiliaErp($installSlug, $installManifest, true);
                $installedNow[] = $installSlug;
            }

            if ($enable) {
                foreach (($installPlan['enable'] ?? []) as $enableSlug) {
                    $enableSlug = strtolower(trim((string) $enableSlug));
                    if ($enableSlug === '') {
                        continue;
                    }
                    $stmt = $this->pdo->prepare('UPDATE modules SET enabled = 1, updated_at = CURRENT_TIMESTAMP WHERE slug = :slug');
                    $stmt->execute([':slug' => $enableSlug]);

                    $enableManifest = $manifiestos[$enableSlug] ?? null;
                    if ($actorGroupId !== null && $actorGroupId > 0 && is_array($enableManifest)) {
                        $this->setAccesoModulo($actorGroupId, $enableSlug, true);
                        $this->setPermisos($actorGroupId, $enableSlug, $this->obtenerPermissionKeysDeManifest($enableManifest), true);
                    }
                }
            }

            if ($transactionStarted && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
            $this->sincronizar(true);
            $message = 'Módulo instalado correctamente.';
            if ($installedNow !== []) {
                $message = 'Módulos instalados: ' . implode(', ', $installedNow) . '.';
            }
            if ($enable && ($installPlan['enable'] ?? []) !== []) {
                $message .= ' Dependencias reactivadas: ' . implode(', ', array_values($installPlan['enable'])) . '.';
            }
            return [
                'ok' => true,
                'message' => $message,
                'installed_slugs' => $installedNow,
                'enabled_slugs' => array_values($installPlan['enable'] ?? []),
            ];
        } catch (\Throwable $e) {
            if ($transactionStarted && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['ok' => false, 'error' => 'No se pudo instalar el módulo: ' . $e->getMessage()];
        }
    }

    public function instalarModuloDesdeZip(array $uploadedFile): array
    {
        if (!class_exists('\ZipArchive')) {
            return ['ok' => false, 'error' => 'La extensión ZipArchive no está disponible en este servidor.'];
        }

        $uploadError = (int) ($uploadedFile['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($uploadError !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => $this->traducirErrorSubida($uploadError)];
        }

        $tmpPath = (string) ($uploadedFile['tmp_name'] ?? '');
        $originalName = (string) ($uploadedFile['name'] ?? '');
        if ($tmpPath === '' || !is_file($tmpPath)) {
            return ['ok' => false, 'error' => 'No se encontró el archivo ZIP subido.'];
        }

        if (!is_uploaded_file($tmpPath)) {
            return ['ok' => false, 'error' => 'Archivo de subida inválido.'];
        }

        $extension = strtolower((string) pathinfo($originalName, PATHINFO_EXTENSION));
        if ($extension !== 'zip') {
            return ['ok' => false, 'error' => 'El archivo debe ser .zip'];
        }

        $installBasePath = $this->resolverRutaInstalacionZip();
        if (!is_dir($installBasePath) && !@mkdir($installBasePath, 0775, true) && !is_dir($installBasePath)) {
            return ['ok' => false, 'error' => 'No se pudo crear el directorio de módulos ' . $installBasePath . '. Comprueba que el servidor web puede escribir en su carpeta padre.'];
        }

        return $this->instalarModuloDesdeZipPath($tmpPath, true);
    }

    public function instalarModuloDesdeZipPath(string $zipPath, bool $requirePackageAttestation = false): array
    {
        if (!class_exists('\ZipArchive')) {
            return ['ok' => false, 'error' => 'La extensión ZipArchive no está disponible en este servidor.'];
        }
        $zipPath = trim($zipPath);
        if ($zipPath === '' || !is_file($zipPath)) {
            return ['ok' => false, 'error' => 'No se encontró el ZIP a instalar.'];
        }

        $extractPath = rtrim((string) sys_get_temp_dir(), DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR
            . 'crm_mod_' . uniqid('', true);

        $zip = new \ZipArchive();
        $zipOpened = false;
        $codigoApertura = $zip->open($zipPath);
        if ($codigoApertura !== true) {
            return ['ok' => false, 'error' => 'No se pudo abrir el ZIP: ' . $this->explicarErrorAperturaZip((int) $codigoApertura)];
        }
        $zipOpened = true;

        if (!@mkdir($extractPath, 0775, true) && !is_dir($extractPath)) {
            $zip->close();
            $zipOpened = false;
            return ['ok' => false, 'error' => 'No se pudo preparar un directorio temporal para extraer el ZIP en ' . $extractPath . '. Revisa los permisos y el espacio libre del directorio temporal del servidor.'];
        }

        try {
            $zipSafety = $this->validarZipModuloSeguro($zip);
            if (!($zipSafety['ok'] ?? false)) {
                return ['ok' => false, 'error' => (string) ($zipSafety['error'] ?? 'ZIP inválido.')];
            }

            if ($requirePackageAttestation) {
                $signature = ModulePackageSignatureService::fromEnvironment()->verifyZip($zip);
                if (!($signature['ok'] ?? false)) {
                    return ['ok' => false, 'error' => (string) ($signature['error'] ?? 'La atestación del ZIP no es válida.')];
                }
            }

            if (!$zip->extractTo($extractPath)) {
                $motivoExtraccion = trim((string) $zip->getStatusString());
                return [
                    'ok' => false,
                    'error' => 'No se pudo extraer el ZIP en ' . $extractPath . '.'
                        . ($motivoExtraccion !== '' ? ' El archivador informa: ' . $motivoExtraccion . '.' : '')
                        . ' Suele deberse a falta de espacio o de permisos de escritura en el directorio temporal del servidor.',
                ];
            }
            $zip->close();
            $zipOpened = false;

            $packageInspection = $this->inspeccionarPaqueteModuloExtraido($extractPath);
            if (!($packageInspection['ok'] ?? false)) {
                return [
                    'ok' => false,
                    'error' => (string) ($packageInspection['error'] ?? 'El ZIP no contiene un módulo válido.'),
                    'diagnostics' => $packageInspection['diagnostics'] ?? [],
                ];
            }

            $manifestInfo = $packageInspection;

            $slug = (string) ($manifestInfo['slug'] ?? '');
            $modulePathFromZip = (string) ($manifestInfo['module_path'] ?? '');
            if ($slug === '' || $modulePathFromZip === '' || !is_dir($modulePathFromZip)) {
                return [
                    'ok' => false,
                    'error' => 'No se pudo resolver la carpeta del módulo dentro del ZIP: se leyó el manifest.json pero su carpeta contenedora no existe tras extraerlo. Vuelve a comprimir el módulo con su carpeta raíz incluida (una sola carpeta con manifest.json dentro).',
                ];
            }

            $installBasePath = $this->resolverRutaInstalacionZip();
            $destination = $installBasePath . DIRECTORY_SEPARATOR . $slug;

            // El falso exito: si otra copia del mismo slug gana la
            // precedencia, copiar el ZIP aqui no sustituye nada y el CRM
            // sigue sirviendo la otra. Se comprueba antes de tocar el disco,
            // asi que no hay nada que restaurar si se rechaza.
            $conflictoPrecedencia = $this->detectarConflictoPrecedenciaZip($slug, $destination);
            if ($conflictoPrecedencia !== null) {
                return ['ok' => false, 'error' => $conflictoPrecedencia, 'diagnostics' => [$conflictoPrecedencia]];
            }

            $isUpdate = is_dir($destination);
            $backupPath = '';
            $moduleRowBefore = $this->obtenerModuloPorSlug($slug);
            $wasInstalled = (bool) ($moduleRowBefore['installed'] ?? false);
            $wasEnabled = (bool) ($moduleRowBefore['enabled'] ?? false);

            if ($isUpdate) {
                $backupPath = $this->generarRutaBackupModuloZip($destination, $slug);
                if (!$this->moverDirectorioRecursivo($destination, $backupPath)) {
                    return [
                        'ok' => false,
                        'error' => 'No se pudo preparar el backup de ' . $destination . ' antes de actualizarlo, así que no se ha tocado nada. Comprueba que el servidor web puede escribir en ' . $installBasePath . '.',
                    ];
                }
            }

            if (!$this->moverDirectorioRecursivo($modulePathFromZip, $destination)) {
                if ($isUpdate) {
                    $this->restaurarDirectorioDesdeBackup($destination, $backupPath);
                }
                return [
                    'ok' => false,
                    'error' => 'No se pudo copiar el módulo a ' . $destination . '.'
                        . ($isUpdate ? ' Se restauró la versión anterior, que sigue operativa.' : '')
                        . ' Comprueba que el servidor web puede escribir en ' . $installBasePath . ' y que queda espacio en disco.',
                ];
            }

            // Compatibilidad de transición: las versiones antiguas podían
            // guardar datos dentro del árbol del módulo. Un ZIP lo reemplaza
            // completo, así que los extraemos antes de eliminar el backup.
            // Las versiones nuevas deben escribir directamente en uploads/media.
            if ($isUpdate && !$this->preservarDatosOperativosModulo($backupPath, $slug)) {
                $this->eliminarDirectorioRecursivo($destination);
                $this->restaurarDirectorioDesdeBackup($destination, $backupPath);
                return [
                    'ok' => false,
                    'error' => 'No se pudieron preservar los datos operativos (storage/ y uploads/) de «' . $slug . '» al actualizarlo, así que se restauró la versión anterior y sigue operativa. Comprueba los permisos de escritura en ' . $destination . '.',
                ];
            }

            // `force` obligatorio: esta instancia ya sincronizo antes en la misma
            // peticion (router.php llama obtenerVista() antes de despachar la
            // accion), de modo que sin el `synchronizationCompleted` corta la
            // llamada y obtenerManifiestos() devuelve el mapa memoizado ANTES de
            // extraer el ZIP. El modulo recien copiado no figuraba, y el camino
            // lo borraba acusando al manifiesto de un incumplimiento inexistente.
            $this->sincronizar(true);
            $manifiestos = $this->obtenerManifiestos();
            if (!isset($manifiestos[$slug]) || !is_array($manifiestos[$slug])) {
                $motivos = $this->diagnosticarModuloInstaladoDescartado($destination, $slug);
                $this->eliminarDirectorioRecursivo($destination);
                if ($isUpdate) {
                    $this->restaurarDirectorioDesdeBackup($destination, $backupPath);
                }
                $this->sincronizar(true);
                return [
                    'ok' => false,
                    'error' => 'El módulo «' . $slug . '» se copió pero el CRM no pudo cargarlo: ' . implode(' ', $motivos),
                    'diagnostics' => $motivos,
                ];
            }

            if ($isUpdate && $wasInstalled) {
                try {
                    $this->ejecutarMigracionesModulo($slug, $manifiestos[$slug]);
                    $stmt = $this->pdo->prepare('
                        UPDATE modules
                        SET updated_at = CURRENT_TIMESTAMP
                        WHERE slug = :slug
                    ');
                    $stmt->execute([':slug' => $slug]);
                    $this->sincronizar(true);
                } catch (\Throwable $e) {
                    $this->eliminarDirectorioRecursivo($destination);
                    $this->restaurarDirectorioDesdeBackup($destination, $backupPath);
                    $this->sincronizar(true);
                    return ['ok' => false, 'error' => 'El ZIP sustituyó archivos pero la actualización interna falló y se restauró el backup: ' . $e->getMessage()];
                }
            }

            if ($isUpdate) {
                $this->eliminarDirectorioRecursivo($backupPath);
            }

            return [
                'ok' => true,
                'message' => $isUpdate
                    ? 'Módulo ZIP actualizado correctamente en modules_custom del tenant.'
                    : 'Módulo ZIP promocionado correctamente a modules_custom del tenant.',
                'slug' => $slug,
                'target_path' => $destination,
                'target_scope' => $this->detectarFuenteModuloExterno($destination),
                'operation' => $isUpdate ? 'update' : 'install',
                'installed_before' => $wasInstalled,
                'enabled_before' => $wasEnabled,
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => 'No se pudo procesar el ZIP: ' . $e->getMessage()];
        } finally {
            if ($zipOpened) {
                $zip->close();
            }
            $this->eliminarDirectorioRecursivo($extractPath);
        }
    }

    public function desinstalarModulo(string $slug, bool $purgeData = true): array
    {
        $slug = strtolower(trim($slug));
        if ($slug === '') {
            return ['ok' => false, 'error' => 'Slug de módulo inválido.'];
        }

        $this->sincronizar();
        $manifiestos = $this->obtenerManifiestos();
        $manifest = $manifiestos[$slug] ?? null;
        if (!$manifest || !is_array($manifest)) {
            return ['ok' => false, 'error' => 'No se encontró el manifiesto del módulo.'];
        }
        if (!empty($manifest['is_core'])) {
            return ['ok' => false, 'error' => 'No se puede desinstalar el módulo núcleo.'];
        }

        $target = $this->obtenerModuloPorSlug($slug);
        if (!$target || empty($target['installed'])) {
            return ['ok' => false, 'error' => 'El módulo no está instalado.'];
        }

        $status = $this->obtenerEstados();
        $uninstallPlan = $this->resolverPlanDesinstalacion($slug, $manifiestos, $status);
        if (!($uninstallPlan['ok'] ?? false)) {
            return $uninstallPlan;
        }

        $transactionStarted = false;
        try {
            $uninstalledNow = [];
            $customFieldsCleaned = [];
            if ($purgeData) {
                // Ejecutar purge de datos fuera de transacción de metadatos:
                // el DDL (DROP TABLE, ALTER, etc.) puede provocar commits implícitos en MySQL.
                foreach (($uninstallPlan['uninstall'] ?? []) as $uninstallSlug) {
                    $uninstallSlug = strtolower(trim((string) $uninstallSlug));
                    if ($uninstallSlug === '') {
                        continue;
                    }
                    $uninstallManifest = $manifiestos[$uninstallSlug] ?? null;
                    if (!is_array($uninstallManifest) || !empty($uninstallManifest['is_core'])) {
                        continue;
                    }
                    $this->ejecutarScriptModulo($uninstallManifest, 'uninstall', true);
                }
            }

            /*
             * LOS CAMPOS EXTENSIBLES, SEGUN LO QUE EL USUARIO PIDIO.
             * -------------------------------------------------------------
             * Viven en tablas del core y no forman parte del `uninstall.sql`
             * de cada módulo, así que la baja tiene que ocuparse de ellos. Lo
             * que hace depende de `$purgeData`, y hasta este cambio NO
             * dependía: el borrado corría fuera del `if ($purgeData)`, así que
             * «conservar mis datos» borraba definiciones Y valores igual.
             *
             *   purgar      -> borrar definiciones, valores y las secciones que
             *                  se quedan sin ningún campo.
             *   conservar   -> DESACTIVAR las definiciones (`is_active = 0`)
             *                  con marca de baja. Ni un valor se toca, los `id`
             *                  se conservan y reinstalar los vuelve a encender.
             *
             * En los dos casos el servicio filtra estrictamente por
             * `owner_module_slug`: la baja de un módulo nunca toca un campo del
             * core ni de otro módulo instalado.
             */
            foreach (($uninstallPlan['uninstall'] ?? []) as $uninstallSlug) {
                $uninstallSlug = strtolower(trim((string) $uninstallSlug));
                if ($uninstallSlug === '') {
                    continue;
                }
                if ($purgeData) {
                    $cleanup = CustomFieldService::deleteDefinitionsOwnedByModule($this->pdo, $uninstallSlug);
                    if (!($cleanup['ok'] ?? false)) {
                        throw new \RuntimeException((string) ($cleanup['error'] ?? 'No se pudieron limpiar los campos extensibles.'));
                    }
                    if (
                        (int) ($cleanup['definitions_deleted'] ?? 0) > 0
                        || (int) ($cleanup['values_deleted'] ?? 0) > 0
                        || (int) ($cleanup['sections_deleted'] ?? 0) > 0
                    ) {
                        $customFieldsCleaned[$uninstallSlug] = [
                            'mode' => 'purged',
                            'definitions_deleted' => (int) $cleanup['definitions_deleted'],
                            'values_deleted' => (int) $cleanup['values_deleted'],
                            'sections_deleted' => (int) ($cleanup['sections_deleted'] ?? 0),
                        ];
                    }
                    continue;
                }

                $cleanup = CustomFieldService::deactivateDefinitionsOwnedByModule($this->pdo, $uninstallSlug);
                if (!($cleanup['ok'] ?? false)) {
                    throw new \RuntimeException((string) ($cleanup['error'] ?? 'No se pudieron desactivar los campos extensibles.'));
                }
                if ((int) ($cleanup['definitions_deactivated'] ?? 0) > 0) {
                    $customFieldsCleaned[$uninstallSlug] = [
                        'mode' => 'deactivated',
                        'definitions_deactivated' => (int) $cleanup['definitions_deactivated'],
                        'values_deleted' => 0,
                    ];
                }
            }

            $transactionStarted = !$this->pdo->inTransaction() && $this->pdo->beginTransaction();
            foreach (($uninstallPlan['uninstall'] ?? []) as $uninstallSlug) {
                $uninstallSlug = strtolower(trim((string) $uninstallSlug));
                if ($uninstallSlug === '') {
                    continue;
                }
                $uninstallManifest = $manifiestos[$uninstallSlug] ?? null;
                if (!is_array($uninstallManifest) || !empty($uninstallManifest['is_core'])) {
                    continue;
                }

                $stmtDisable = $this->pdo->prepare('
                    UPDATE modules
                    SET installed = 0,
                        enabled = 0,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE slug = :slug
                ');
                $stmtDisable->execute([':slug' => $uninstallSlug]);

                $stmtDeleteAccess = $this->pdo->prepare('DELETE FROM module_group_access WHERE module_slug = :slug');
                $stmtDeleteAccess->execute([':slug' => $uninstallSlug]);
                $stmtDeletePerms = $this->pdo->prepare('DELETE FROM module_group_permissions WHERE module_slug = :slug');
                $stmtDeletePerms->execute([':slug' => $uninstallSlug]);
                $this->sincronizarJerarquiaSidebarFamiliaErp($uninstallSlug, $uninstallManifest, false);

                if ($purgeData) {
                    $this->limpiarRegistroMigracionesModulo($uninstallSlug);
                }
                $uninstalledNow[] = $uninstallSlug;
            }

            if ($transactionStarted && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
            $this->sincronizar(true);
            $message = 'Módulo desinstalado correctamente.';
            if ($uninstalledNow !== []) {
                $message = 'Módulos desinstalados: ' . implode(', ', $uninstalledNow) . '.';
            }
            return [
                'ok' => true,
                'message' => $message,
                'uninstalled_slugs' => $uninstalledNow,
                'custom_fields_cleaned' => $customFieldsCleaned,
            ];
        } catch (\Throwable $e) {
            if ($transactionStarted && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['ok' => false, 'error' => 'No se pudo desinstalar el módulo: ' . $e->getMessage()];
        }
    }

    public function puedeAccederModulo(string $slug, ?int $groupId = null): bool
    {
        if ($groupId === null || $groupId <= 0) {
            return false;
        }
        if ($this->isAdminGroupId($groupId)) {
            return true;
        }

        $slug = strtolower(trim($slug));
        $cacheKey = $slug . ':' . $groupId;
        if (array_key_exists($cacheKey, $this->moduleAccessDecisionCache)) {
            return $this->moduleAccessDecisionCache[$cacheKey];
        }

        $stmt = $this->pdo->prepare('
            SELECT can_access
            FROM module_group_access
            WHERE module_slug = :slug AND group_id = :group_id
            LIMIT 1
        ');
        $stmt->execute([
            ':slug' => $slug,
            ':group_id' => $groupId,
        ]);

        $value = $stmt->fetchColumn();
        if ($value === false) {
            return $this->moduleAccessDecisionCache[$cacheKey] = false;
        }

        return $this->moduleAccessDecisionCache[$cacheKey] = (int) $value === 1;
    }

    public function isModuleEnabled(string $slug): bool
    {
        $slug = strtolower(trim($slug));
        if ($slug === '') {
            return false;
        }

        $this->sincronizar();
        $manifiestos = $this->obtenerManifiestos();
        $status = $this->obtenerEstados();
        $manifest = $manifiestos[$slug] ?? null;
        if (!is_array($manifest)) {
            return false;
        }

        $installed = !empty($manifest['is_core']) || ((bool) ($status[$slug]['installed'] ?? false));
        if (!$installed) {
            return false;
        }

        return !empty($manifest['is_core']) || ((bool) ($status[$slug]['enabled'] ?? false));
    }

    /**
     * Cada módulo externo presente en la imagen publicada pertenece al tenant.
     * Los módulos custom también pertenecen al tenant que los instaló; los
     * módulos core no se pueden desinstalar por este flujo.
     */
    public function tieneDerechoComercialModulo(string $slug): bool
    {
        $slug = strtolower(trim($slug));
        if ($slug === '') {
            return false;
        }

        $this->sincronizar();
        $manifest = $this->obtenerManifiestos()[$slug] ?? null;
        if (!is_array($manifest) || !empty($manifest['is_core'])) {
            return false;
        }
        return true;
    }

    /**
     * Devuelve los módulos que el usuario puede utilizar desde el tenant actual.
     * El resultado se usa para acotar el corpus de ayuda firmado que recibe Labs.
     *
     * @return array<int, string>
     */
    public function obtenerModulosAyudaDisponibles(?int $groupId = null): array
    {
        $this->sincronizar();
        $manifiestos = $this->obtenerManifiestos();
        $status = $this->obtenerEstados();
        $slugs = [];

        foreach ($manifiestos as $manifestSlug => $manifest) {
            $slug = strtolower(trim((string) ($manifest['slug'] ?? $manifestSlug)));
            if ($slug === '') {
                continue;
            }

            $installed = !empty($manifest['is_core']) || ((bool) ($status[$slug]['installed'] ?? false));
            $enabled = $installed && (!empty($manifest['is_core']) || ((bool) ($status[$slug]['enabled'] ?? false)));
            if (!$enabled || !$this->puedeAccederModulo($slug, $groupId)) {
                continue;
            }

            $slugs[] = $slug;
        }

        $slugs = array_values(array_unique($slugs));
        sort($slugs);
        return $slugs;
    }

    public function obtenerMatrizAccesos(): array
    {
        $this->sincronizar();

        $groupsStmt = $this->pdo->query('SELECT id, name FROM groups ORDER BY name ASC');
        $groups = $groupsStmt->fetchAll(PDO::FETCH_ASSOC);

        $modulos = $this->obtenerModulos();
        $accessStmt = $this->pdo->query('SELECT module_slug, group_id, can_access FROM module_group_access');
        $accessRows = $accessStmt->fetchAll(PDO::FETCH_ASSOC);

        $map = [];
        foreach ($accessRows as $row) {
            $moduleSlug = (string) ($row['module_slug'] ?? '');
            $groupId = (int) ($row['group_id'] ?? 0);
            $map[$moduleSlug][$groupId] = (int) ($row['can_access'] ?? 0) === 1;
        }

        foreach ($modulos as &$modulo) {
            $slug = (string) ($modulo['slug'] ?? '');
            $modulo['group_access'] = [];

            foreach ($groups as $group) {
                $groupId = (int) ($group['id'] ?? 0);
                $modulo['group_access'][] = [
                    'group_id' => $groupId,
                    'group_name' => (string) ($group['name'] ?? ''),
                    'can_access' => $map[$slug][$groupId] ?? false,
                ];
            }
        }

        return [
            'groups' => $groups,
            'modules' => $modulos,
        ];
    }

    public function obtenerMatrizPermisos(): array
    {
        $this->sincronizar();
        $groupsStmt = $this->pdo->query('SELECT id, name FROM groups ORDER BY name ASC');
        $groups = $groupsStmt->fetchAll(PDO::FETCH_ASSOC);
        $manifiestos = $this->obtenerManifiestos();
        $status = $this->obtenerEstados();

        $permStmt = $this->pdo->query('SELECT module_slug, group_id, permission_key, is_allowed FROM module_group_permissions');
        $permRows = $permStmt->fetchAll(PDO::FETCH_ASSOC);

        $permMap = [];
        foreach ($permRows as $row) {
            $moduleSlug = (string) ($row['module_slug'] ?? '');
            $groupId = (int) ($row['group_id'] ?? 0);
            $key = (string) ($row['permission_key'] ?? '');
            $permMap[$moduleSlug][$groupId][$key] = (int) ($row['is_allowed'] ?? 0) === 1;
        }

        $result = [];
        foreach ($manifiestos as $slug => $manifest) {
            $keys = $this->obtenerPermissionKeysDeManifest($manifest);
            sort($keys);

            $entries = [];
            foreach ($keys as $key) {
                $groupEntries = [];
                foreach ($groups as $group) {
                    $groupId = (int) ($group['id'] ?? 0);
                    $groupEntries[] = [
                        'group_id' => $groupId,
                        'group_name' => (string) ($group['name'] ?? ''),
                        'is_allowed' => $permMap[$slug][$groupId][$key] ?? false,
                    ];
                }
                $entries[] = [
                    'permission_key' => $key,
                    'groups' => $groupEntries,
                ];
            }

            $result[] = [
                'slug' => $slug,
                'name' => (string) ($manifest['name'] ?? $slug),
                'is_core' => (bool) ($manifest['is_core'] ?? false),
                'installed' => (bool) ($manifest['is_core'] ?? false) || ((bool) ($status[$slug]['installed'] ?? false)),
                'permissions' => $entries,
            ];
        }

        return [
            'groups' => $groups,
            'modules' => $result,
        ];
    }

    public function obtenerExposicionesPublicas(): array
    {
        $this->sincronizar();
        $manifiestos = $this->obtenerManifiestos();
        $status = $this->obtenerEstados();
        $manifiestos = $this->aplicarInterconexionDeclarativa($manifiestos, $status);

        $aliasStmt = $this->pdo->query('
            SELECT module_slug, endpoint_id, alias_path, is_enabled, is_iframe_enabled, iframe_height
            FROM public_route_aliases
        ');
        $aliasRows = $aliasStmt->fetchAll(PDO::FETCH_ASSOC);
        $aliasMap = [];
        foreach ($aliasRows as $row) {
            $key = (string) ($row['module_slug'] ?? '') . '::' . (string) ($row['endpoint_id'] ?? '');
            $aliasMap[$key] = $row;
        }

        $result = [];
        foreach ($manifiestos as $slug => $manifest) {
            if (($manifest['is_core'] ?? false) === true) {
                continue;
            }

            $installed = (bool) ($status[$slug]['installed'] ?? false);
            $enabled = $installed && (bool) ($status[$slug]['enabled'] ?? false);
            $endpoints = $this->obtenerPublicEndpointsDeManifest($manifest);
            foreach ($endpoints as $endpoint) {
                $endpointId = (string) ($endpoint['id'] ?? '');
                if ($endpointId === '') {
                    continue;
                }

                $mapKey = $slug . '::' . $endpointId;
                $saved = $aliasMap[$mapKey] ?? null;
                $aliasPath = trim((string) ($saved['alias_path'] ?? ($endpoint['suggested_alias'] ?? '')));
                $aliasPath = $this->normalizarAliasPath($aliasPath);

                $result[] = [
                    'module_slug' => $slug,
                    'module_name' => (string) ($manifest['name'] ?? $slug),
                    'module_installed' => $installed,
                    'module_enabled' => $enabled,
                    'endpoint_id' => $endpointId,
                    'title' => (string) ($endpoint['title'] ?? $endpointId),
                    'file' => (string) ($endpoint['file'] ?? ''),
                    'methods' => is_array($endpoint['methods'] ?? null) ? $endpoint['methods'] : ['GET'],
                    'suggested_alias' => (string) ($endpoint['suggested_alias'] ?? ''),
                    'alias_path' => $aliasPath,
                    'is_enabled' => $saved !== null ? ((int) ($saved['is_enabled'] ?? 0) === 1) : false,
                    'is_iframe_enabled' => $saved !== null ? ((int) ($saved['is_iframe_enabled'] ?? 0) === 1) : (bool) ($endpoint['iframe_enabled'] ?? true),
                    'iframe_height' => $saved !== null ? max(280, (int) ($saved['iframe_height'] ?? 820)) : max(280, (int) ($endpoint['iframe_height'] ?? 820)),
                    'legacy_path' => 'modules/' . $slug . '/' . (string) ($endpoint['file'] ?? ''),
                ];
            }
        }

        usort($result, static function (array $a, array $b): int {
            $moduleCmp = strcmp((string) ($a['module_name'] ?? ''), (string) ($b['module_name'] ?? ''));
            if ($moduleCmp !== 0) {
                return $moduleCmp;
            }
            return strcmp((string) ($a['title'] ?? ''), (string) ($b['title'] ?? ''));
        });

        return $result;
    }

    /**
     * Catálogo público para la app staff. Sólo devuelve descriptores seguros
     * de módulos activos a los que el grupo ya tiene acceso y permiso.
     *
     * @return array<int, array<string, mixed>>
     */
    /**
     * Superficies de campos personalizados declaradas por los modulos instalados.
     *
     * Es la SEGUNDA via de alta del registro de superficies -la primera son las
     * del core, declaradas en `CustomFieldSurfaceRegistry::CORE_SURFACES`-, y
     * las dos desembocan en el mismo sitio: `CustomFieldSurfaceRegistry::surfaces()`.
     *
     * Filtra por instalado, habilitado y acceso al modulo, como
     * `obtenerModulosStaffMobile()`. NO filtra por el permiso de la superficie:
     * ese lo decide `CustomFieldSurfaceRegistry::canManage()` en el punto de uso,
     * porque ver el conmutador y poder escribir en el son dos cosas distintas.
     *
     * @return array<int,array<string,mixed>>
     */
    public function obtenerSuperficiesCamposPersonalizados(?int $groupId = null): array
    {
        $this->sincronizar();
        $manifiestos = $this->obtenerManifiestos();
        $status = $this->obtenerEstados();
        $result = [];

        foreach ($manifiestos as $slug => $manifest) {
            $declared = $manifest['custom_field_surfaces'] ?? null;
            if (!is_array($declared) || $declared === []) {
                continue;
            }
            $installed = !empty($manifest['is_core']) || ((bool) ($status[$slug]['installed'] ?? false));
            $enabled = $installed && (!empty($manifest['is_core']) || ((bool) ($status[$slug]['enabled'] ?? false)));
            if (!$enabled || !$this->puedeAccederModulo((string) $slug, $groupId)) {
                continue;
            }

            foreach ($declared as $surface) {
                if (!is_array($surface) || ($surface['entity_type'] ?? '') === '') {
                    continue;
                }
                $surface['owner_module_slug'] = (string) $slug;
                $surface['permission_module'] = (string) $slug;
                $result[] = $surface;
            }
        }

        usort($result, static fn (array $left, array $right): int
            => [(string) $left['label'], (string) $left['entity_type']]
            <=> [(string) $right['label'], (string) $right['entity_type']]);

        return $result;
    }

    public function obtenerModulosStaffMobile(?int $groupId = null): array
    {
        $this->sincronizar();
        $manifiestos = $this->obtenerManifiestos();
        $status = $this->obtenerEstados();
        $result = [];

        foreach ($manifiestos as $slug => $manifest) {
            $contract = $manifest['staff_mobile'] ?? null;
            if (!is_array($contract)) {
                continue;
            }
            $installed = !empty($manifest['is_core']) || ((bool) ($status[$slug]['installed'] ?? false));
            $enabled = $installed && (!empty($manifest['is_core']) || ((bool) ($status[$slug]['enabled'] ?? false)));
            if (!$enabled || !$this->puedeAccederModulo($slug, $groupId)) {
                continue;
            }
            $permission = (string) ($contract['permission'] ?? '');
            if ($permission === '' || !$this->tienePermiso($slug, $permission, $groupId)) {
                continue;
            }

            $operations = [];
            foreach ((array) ($contract['operations'] ?? []) as $operation) {
                if (!is_array($operation)) {
                    continue;
                }
                $operationId = (string) ($operation['id'] ?? '');
                $operationPermission = (string) ($operation['permission'] ?? '');
                $methods = is_array($operation['methods'] ?? null) ? array_values($operation['methods']) : [];
                if ($operationId === '' || $operationPermission === '' || $methods === []) {
                    continue;
                }
                if (!$this->tienePermiso($slug, $operationPermission, $groupId)) {
                    continue;
                }
                $operations[] = [
                    'id' => $operationId,
                    'methods' => $methods,
                ];
            }

            $authorizedOperationIds = array_column($operations, 'id');
            $ui = is_array($contract['ui'] ?? null) ? $contract['ui'] : [];
            foreach (['list' => 'operation', 'form' => 'save_operation'] as $screen => $operationKey) {
                $operationId = (string) ($ui[$screen][$operationKey] ?? '');
                if ($operationId === '' || !in_array($operationId, $authorizedOperationIds, true)) {
                    unset($ui[$screen]);
                }
            }

            $result[] = [
                'slug' => $slug,
                'version' => (int) ($contract['version'] ?? 1),
                'title' => (string) ($contract['title'] ?? $manifest['name'] ?? $slug),
                'icon' => (string) ($contract['icon'] ?? 'extension'),
                'order' => (int) ($contract['order'] ?? 999),
                'screen_type' => (string) ($contract['screen_type'] ?? ''),
                'capabilities' => is_array($contract['capabilities'] ?? null) ? array_values($contract['capabilities']) : [],
                'operations' => $operations,
                'ui' => $ui,
            ];
        }

        usort($result, static fn (array $left, array $right): int => [$left['order'], $left['title'], $left['slug']] <=> [$right['order'], $right['title'], $right['slug']]);
        return $result;
    }

    /**
     * Resuelve una operación móvil autorizada sin revelar al cliente la ruta
     * local del adaptador ni permitir operaciones no declaradas.
     *
     * @return array<string, mixed>|null
     */
    public function resolverOperacionStaffMobile(string $slug, string $operation, string $method, ?int $groupId = null): ?array
    {
        $slug = strtolower(trim($slug));
        $operation = strtolower(trim($operation));
        $method = strtoupper(trim($method));
        if (!preg_match('/^[a-z0-9_]+$/', $slug) || !preg_match('/^[a-z0-9_]+$/', $operation)) {
            return null;
        }

        $this->sincronizar();
        $manifiestos = $this->obtenerManifiestos();
        $manifest = $manifiestos[$slug] ?? null;
        if (!is_array($manifest) || !$this->isModuleEnabled($slug) || !$this->puedeAccederModulo($slug, $groupId)) {
            return null;
        }
        $contract = $manifest['staff_mobile'] ?? null;
        if (!is_array($contract) || !$this->tienePermiso($slug, (string) ($contract['permission'] ?? ''), $groupId)) {
            return null;
        }
        $adapterPath = (string) ($contract['adapter_path'] ?? '');
        if ($adapterPath === '' || !is_file($adapterPath)) {
            return null;
        }

        foreach ((is_array($contract['operations'] ?? null) ? $contract['operations'] : []) as $entry) {
            if (!is_array($entry) || (string) ($entry['id'] ?? '') !== $operation) {
                continue;
            }
            $methods = is_array($entry['methods'] ?? null) ? $entry['methods'] : [];
            if (!in_array($method, $methods, true) || !$this->tienePermiso($slug, (string) ($entry['permission'] ?? ''), $groupId)) {
                return null;
            }
            return [
                'slug' => $slug,
                'operation' => $operation,
                'adapter_path' => $adapterPath,
                'screen_type' => (string) ($contract['screen_type'] ?? ''),
                'capabilities' => is_array($contract['capabilities'] ?? null) ? array_values($contract['capabilities']) : [],
            ];
        }

        return null;
    }

    /** @return array<string, mixed>|null */
    public function resolverOperacionPortalMobile(string $slug, string $operation, string $method): ?array
    {
        $slug = strtolower(trim($slug));
        $operation = strtolower(trim($operation));
        $method = strtoupper(trim($method));
        if (!preg_match('/^[a-z0-9_]+$/', $slug) || !preg_match('/^[a-z0-9_]+$/', $operation)) return null;
        $this->sincronizar();
        $manifest = $this->obtenerManifiestos()[$slug] ?? null;
        if (!is_array($manifest) || !$this->isModuleEnabled($slug)) return null;
        $contract = $manifest['portal_mobile'] ?? null;
        if (!is_array($contract) || !is_file((string) ($contract['adapter_path'] ?? ''))) return null;
        foreach ((array) ($contract['operations'] ?? []) as $entry) {
            if (is_array($entry) && (string) ($entry['id'] ?? '') === $operation
                && in_array($method, (array) ($entry['methods'] ?? []), true)) {
                return ['slug' => $slug, 'operation' => $operation, 'adapter_path' => $contract['adapter_path']];
            }
        }
        return null;
    }

    /**
     * Resuelve una operación de companion autenticada por el propio módulo.
     * El core solo valida que el módulo esté activo y que la operación esté
     * declarada; la identidad del dispositivo se valida en el adapter.
     *
     * @return array<string, mixed>|null
     */
    public function resolverOperacionCompanion(string $slug, string $operation, string $method): ?array
    {
        $slug = strtolower(trim($slug));
        $operation = strtolower(trim($operation));
        $method = strtoupper(trim($method));
        if (!preg_match('/^[a-z0-9_]+$/', $slug) || !preg_match('/^[a-z0-9_]+$/', $operation)) {
            return null;
        }

        $this->sincronizar();
        $manifest = $this->obtenerManifiestos()[$slug] ?? null;
        if (!is_array($manifest) || !$this->isModuleEnabled($slug)) {
            return null;
        }
        $contract = $manifest['companion_api'] ?? null;
        if (!is_array($contract)) {
            return null;
        }
        $adapterPath = (string) ($contract['adapter_path'] ?? '');
        if ($adapterPath === '' || !is_file($adapterPath)) {
            return null;
        }

        foreach ((array) ($contract['operations'] ?? []) as $entry) {
            if (!is_array($entry) || (string) ($entry['id'] ?? '') !== $operation) {
                continue;
            }
            $methods = is_array($entry['methods'] ?? null) ? $entry['methods'] : [];
            if (!in_array($method, $methods, true)) {
                return null;
            }
            return [
                'slug' => $slug,
                'module' => $manifest,
                'operation' => $operation,
                'adapter_path' => $adapterPath,
            ];
        }

        return null;
    }

    public function obtenerDiagnosticoExposicionesLegacy(): array
    {
        $this->sincronizar();
        $manifiestos = $this->obtenerManifiestos();
        $status = $this->obtenerEstados();
        $manifiestos = $this->aplicarInterconexionDeclarativa($manifiestos, $status);

        $issues = [];
        foreach ($manifiestos as $slug => $manifest) {
            if (($manifest['is_core'] ?? false) === true) {
                continue;
            }
            $modulePublicDir = $this->modulesPath . DIRECTORY_SEPARATOR . $slug . DIRECTORY_SEPARATOR . 'public';
            if (!is_dir($modulePublicDir)) {
                continue;
            }

            $declaredTargets = [];
            $endpoints = $this->obtenerPublicEndpointsDeManifest($manifest);
            foreach ($endpoints as $endpoint) {
                $file = trim((string) ($endpoint['file'] ?? ''));
                if ($file !== '') {
                    $declaredTargets[] = str_replace('\\', '/', $file);
                }
            }

            $files = glob($modulePublicDir . DIRECTORY_SEPARATOR . '*.php');
            if (!is_array($files)) {
                continue;
            }
            foreach ($files as $file) {
                $relative = 'public/' . basename((string) $file);
                $normalized = str_replace('\\', '/', $relative);
                if (!in_array($normalized, $declaredTargets, true)) {
                    $issues[] = [
                        'module_slug' => $slug,
                        'module_name' => (string) ($manifest['name'] ?? $slug),
                        'file' => $normalized,
                        'issue' => 'Archivo público sin declarar en public_endpoints',
                        'suggestion' => 'Declarar endpoint en manifest.json y consumir con app_public_url().',
                    ];
                }
            }
        }

        usort($issues, static function (array $a, array $b): int {
            $c = strcmp((string) ($a['module_name'] ?? ''), (string) ($b['module_name'] ?? ''));
            if ($c !== 0) {
                return $c;
            }
            return strcmp((string) ($a['file'] ?? ''), (string) ($b['file'] ?? ''));
        });

        return $issues;
    }

    public function guardarAliasPublico(
        string $moduleSlug,
        string $endpointId,
        string $aliasPath,
        bool $isEnabled = true,
        bool $isIframeEnabled = true,
        int $iframeHeight = 820
    ): array {
        $moduleSlug = strtolower(trim($moduleSlug));
        $endpointId = strtolower(trim($endpointId));
        $aliasPath = $this->normalizarAliasPath($aliasPath);
        $iframeHeight = max(280, min(2000, $iframeHeight));

        if ($moduleSlug === '' || $endpointId === '') {
            return ['ok' => false, 'error' => 'Módulo o endpoint público inválido.'];
        }

        if ($aliasPath === '') {
            return ['ok' => false, 'error' => 'Debes indicar un alias público (ejemplo: cita).'];
        }
        if (!$this->esAliasValido($aliasPath)) {
            return ['ok' => false, 'error' => 'Alias inválido. Usa letras, números, guiones y opcionalmente subrutas con /.'];
        }
        if ($this->esAliasReservado($aliasPath)) {
            return ['ok' => false, 'error' => 'Ese alias está reservado por el sistema.'];
        }

        $this->sincronizar();
        $manifiestos = $this->obtenerManifiestos();
        $manifest = $manifiestos[$moduleSlug] ?? null;
        if (!$manifest || !is_array($manifest) || !empty($manifest['is_core'])) {
            return ['ok' => false, 'error' => 'El módulo indicado no existe o no admite exposición pública.'];
        }

        $endpoints = $this->obtenerPublicEndpointsDeManifest($manifest);
        $targetEndpoint = null;
        foreach ($endpoints as $entry) {
            if ((string) ($entry['id'] ?? '') === $endpointId) {
                $targetEndpoint = $entry;
                break;
            }
        }
        if ($targetEndpoint === null) {
            return ['ok' => false, 'error' => 'El endpoint público no existe en ese módulo.'];
        }

        $checkAlias = $this->pdo->prepare('
            SELECT id
            FROM public_route_aliases
            WHERE alias_path = :alias_path
              AND NOT (module_slug = :module_slug AND endpoint_id = :endpoint_id)
            LIMIT 1
        ');
        $checkAlias->execute([
            ':alias_path' => $aliasPath,
            ':module_slug' => $moduleSlug,
            ':endpoint_id' => $endpointId,
        ]);
        if ($checkAlias->fetchColumn()) {
            return ['ok' => false, 'error' => 'El alias ya está en uso por otra exposición pública.'];
        }

        $methods = is_array($targetEndpoint['methods'] ?? null) ? $targetEndpoint['methods'] : ['GET'];
        $methodsCsv = implode(',', array_values(array_unique(array_map(static fn ($v) => strtoupper((string) $v), $methods))));
        $targetFile = (string) ($targetEndpoint['file'] ?? '');
        $title = (string) ($targetEndpoint['title'] ?? $endpointId);

        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $stmt = $this->pdo->prepare('
                INSERT INTO public_route_aliases (
                    module_slug, endpoint_id, title, target_file, methods, alias_path, is_enabled, is_iframe_enabled, iframe_height, created_at, updated_at
                )
                VALUES (:module_slug, :endpoint_id, :title, :target_file, :methods, :alias_path, :is_enabled, :is_iframe_enabled, :iframe_height, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                ON CONFLICT(module_slug, endpoint_id) DO UPDATE SET
                    title = excluded.title,
                    target_file = excluded.target_file,
                    methods = excluded.methods,
                    alias_path = excluded.alias_path,
                    is_enabled = excluded.is_enabled,
                    is_iframe_enabled = excluded.is_iframe_enabled,
                    iframe_height = excluded.iframe_height,
                    updated_at = CURRENT_TIMESTAMP
            ');
        } else {
            $stmt = $this->pdo->prepare('
                INSERT INTO public_route_aliases (
                    module_slug, endpoint_id, title, target_file, methods, alias_path, is_enabled, is_iframe_enabled, iframe_height, created_at, updated_at
                )
                VALUES (:module_slug, :endpoint_id, :title, :target_file, :methods, :alias_path, :is_enabled, :is_iframe_enabled, :iframe_height, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                ON DUPLICATE KEY UPDATE
                    title = VALUES(title),
                    target_file = VALUES(target_file),
                    methods = VALUES(methods),
                    alias_path = VALUES(alias_path),
                    is_enabled = VALUES(is_enabled),
                    is_iframe_enabled = VALUES(is_iframe_enabled),
                    iframe_height = VALUES(iframe_height),
                    updated_at = CURRENT_TIMESTAMP
            ');
        }

        $stmt->execute([
            ':module_slug' => $moduleSlug,
            ':endpoint_id' => $endpointId,
            ':title' => $title,
            ':target_file' => $targetFile,
            ':methods' => $methodsCsv,
            ':alias_path' => $aliasPath,
            ':is_enabled' => $isEnabled ? 1 : 0,
            ':is_iframe_enabled' => $isIframeEnabled ? 1 : 0,
            ':iframe_height' => $iframeHeight,
        ]);

        return ['ok' => true, 'message' => 'Ruta pública guardada correctamente.'];
    }

    public function resolverAliasPublico(string $aliasPath): ?array
    {
        $aliasPath = $this->normalizarAliasPath($aliasPath);
        if ($aliasPath === '') {
            return null;
        }
        if ($this->esAliasReservado($aliasPath)) {
            return null;
        }

        $this->sincronizar();
        $stmt = $this->pdo->prepare('
            SELECT
                pra.module_slug,
                pra.endpoint_id,
                pra.title,
                pra.target_file,
                pra.methods,
                pra.alias_path,
                pra.is_enabled,
                pra.is_iframe_enabled,
                pra.iframe_height,
                m.installed,
                m.enabled,
                m.is_core
            FROM public_route_aliases pra
            INNER JOIN modules m ON m.slug = pra.module_slug
            WHERE pra.alias_path = :alias_path
            LIMIT 1
        ');
        $stmt->execute([':alias_path' => $aliasPath]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }

        if ((int) ($row['is_enabled'] ?? 0) !== 1) {
            return null;
        }

        $isCore = (int) ($row['is_core'] ?? 0) === 1;
        $installed = (int) ($row['installed'] ?? 0) === 1;
        $enabled = (int) ($row['enabled'] ?? 0) === 1;
        if (!$isCore && (!$installed || !$enabled)) {
            return null;
        }

        $moduleSlug = (string) ($row['module_slug'] ?? '');
        $targetFile = trim((string) ($row['target_file'] ?? ''));
        if ($moduleSlug === '' || $targetFile === '') {
            return null;
        }

        $modulePath = $isCore
            ? $this->rootPath
            : ($this->modulesPath . DIRECTORY_SEPARATOR . $moduleSlug);
        $moduleRealPath = realpath($modulePath);
        if ($moduleRealPath === false) {
            return null;
        }

        $candidate = $modulePath . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $targetFile);
        $candidateRealPath = realpath($candidate);
        if ($candidateRealPath === false || !is_file($candidateRealPath)) {
            return null;
        }
        if (strpos($candidateRealPath, $moduleRealPath) !== 0) {
            return null;
        }

        $methodsRaw = trim((string) ($row['methods'] ?? 'GET'));
        $methodsParts = array_filter(array_map(static fn ($m) => strtoupper(trim((string) $m)), explode(',', $methodsRaw)));
        $methods = array_values(array_unique($methodsParts));
        if ($methods === []) {
            $methods = ['GET'];
        }

        return [
            'module_slug' => $moduleSlug,
            'endpoint_id' => (string) ($row['endpoint_id'] ?? ''),
            'title' => (string) ($row['title'] ?? ''),
            'alias_path' => $aliasPath,
            'target_file' => $targetFile,
            'path' => $candidateRealPath,
            'methods' => $methods,
            'is_iframe_enabled' => (int) ($row['is_iframe_enabled'] ?? 0) === 1,
            'iframe_height' => max(280, (int) ($row['iframe_height'] ?? 820)),
        ];
    }

    private function sincronizarDispatchersPublicos(): void
    {
        try {
            $stmt = $this->pdo->query("
                SELECT alias_path
                FROM public_route_aliases
                WHERE is_enabled = 1
            ");
            $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
            $activeAliases = [];
            foreach ($rows as $row) {
                $aliasRaw = (string) ($row['alias_path'] ?? '');
                $alias = $this->normalizarAliasPath($aliasRaw);
                if ($alias === '') {
                    continue;
                }
                if ($this->esAliasReservado($alias)) {
                    continue;
                }
                $activeAliases[$alias] = true;
                $parts = array_values(array_filter(explode('/', $alias), static fn(string $p): bool => $p !== ''));
                if ($parts === []) {
                    continue;
                }
                $aliasDir = $this->rootPath . DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, $parts);
                $markerPath = $aliasDir . DIRECTORY_SEPARATOR . '.nex_public_alias';
                $indexPath = $aliasDir . DIRECTORY_SEPARATOR . 'index.php';

                if (!is_dir($aliasDir)) {
                    @mkdir($aliasDir, 0755, true);
                }
                if (!is_dir($aliasDir)) {
                    continue;
                }

                $isManaged = is_file($markerPath);
                if (!$isManaged && (is_file($indexPath) || is_dir($indexPath))) {
                    // Existe contenido no gestionado por el core; no sobrescribir.
                    continue;
                }

                $depth = count($parts);
                $prefix = str_repeat('../', $depth);
                $routerRel = $prefix . 'router.php';
                $php = "<?php\n";
                $php .= "declare(strict_types=1);\n";
                $php .= "if (!isset(\$_GET['public_alias']) || trim((string) \$_GET['public_alias']) === '') {\n";
                $php .= "    \$_GET['public_alias'] = '" . addslashes($alias) . "';\n";
                $php .= "}\n";
                $php .= "require __DIR__ . '/" . $routerRel . "';\n";

                @file_put_contents($indexPath, $php);
                @file_put_contents($markerPath, "managed-by-nexgestion\nalias=" . $alias . "\n");
            }

            $this->limpiarDispatchersPublicosHuerfanos(array_keys($activeAliases));
        } catch (\Throwable $e) {
            error_log('sincronizarDispatchersPublicos: ' . $e->getMessage());
        }
    }

    /**
     * Decide si la purga de dispatchers publicos puede ejecutarse.
     *
     * Existe como metodo puro para poder probarla sin base de datos: la purga
     * borra ficheros del repositorio, y durante el desarrollo llego a hacerlo
     * cuatro veces por ejecutarse desde scripts que solo querian leer.
     *
     * Dos guardas:
     *
     * 1. Lista vacia. La consulta de alias activos puede devolver cero filas
     *    porque de verdad no hay ninguno, o porque se esta mirando otra base o
     *    un contexto sin datos. Son indistinguibles, y confundirlos borra todos
     *    los dispatchers gestionados. Se prefiere dejar uno huerfano hasta la
     *    siguiente sincronizacion con al menos un alias que destruir los seis.
     * 2. Fuera de una peticion web. Un script de mantenimiento, una prueba o una
     *    herramienta no deben reescribir el arbol como efecto colateral de
     *    sincronizar. En CLI se sincroniza el estado, no el sistema de ficheros.
     */
    public static function puedePurgarDispatchersPublicos(array $activeAliases, ?string $sapi = null): bool
    {
        if ($activeAliases === []) {
            return false;
        }

        $sapi = $sapi ?? PHP_SAPI;

        return $sapi !== 'cli' && $sapi !== 'phpdbg';
    }

    private function limpiarDispatchersPublicosHuerfanos(array $activeAliases): void
    {
        if (!self::puedePurgarDispatchersPublicos($activeAliases)) {
            return;
        }

        $activeMap = [];
        foreach ($activeAliases as $alias) {
            $normalized = $this->normalizarAliasPath((string) $alias);
            if ($normalized !== '') {
                $activeMap[$normalized] = true;
            }
        }

        foreach ($this->localizarDispatchersPublicosGestionados() as $dispatcher) {
            $alias = $this->normalizarAliasPath((string) ($dispatcher['alias'] ?? ''));
            $dir = (string) ($dispatcher['dir'] ?? '');
            $indexPath = (string) ($dispatcher['index'] ?? '');
            $markerPath = (string) ($dispatcher['marker'] ?? '');

            if ($alias === '' || $dir === '' || $markerPath === '') {
                continue;
            }
            if (isset($activeMap[$alias]) && !$this->esAliasReservado($alias)) {
                continue;
            }

            $this->eliminarDispatcherPublicoGestionado($dir, $indexPath, $markerPath);
        }
    }

    /**
     * @return array<int, array{alias:string,dir:string,index:string,marker:string}>
     */
    private function localizarDispatchersPublicosGestionados(): array
    {
        $result = [];
        $excludedDirs = [
            '.git',
            '.idea',
            '.vscode',
            'modules',
            'vendor',
            'node_modules',
            'uploads',
            'storage',
            'src',
            'views',
            'assets',
            'themes',
            'tmp',
            'cache',
        ];

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($this->rootPath, \FilesystemIterator::SKIP_DOTS),
                function (\SplFileInfo $current) use ($excludedDirs): bool {
                    if ($current->isDir()) {
                        $name = $current->getFilename();
                        if (in_array($name, $excludedDirs, true)) {
                            return false;
                        }

                        $relative = ltrim(str_replace('\\', '/', substr($current->getPathname(), strlen($this->rootPath))), '/');
                        if ($relative !== '' && substr_count($relative, '/') >= 3) {
                            return false;
                        }
                    }

                    return true;
                }
            ),
            \RecursiveIteratorIterator::LEAVES_ONLY,
            \RecursiveIteratorIterator::CATCH_GET_CHILD
        );

        foreach ($iterator as $fileInfo) {
            if (!$fileInfo instanceof \SplFileInfo || !$fileInfo->isFile() || $fileInfo->getFilename() !== '.nex_public_alias') {
                continue;
            }

            $markerPath = $fileInfo->getPathname();
            $dirPath = dirname($markerPath);
            $relativeDir = ltrim(str_replace('\\', '/', substr($dirPath, strlen($this->rootPath))), '/');
            $alias = $this->normalizarAliasPath($relativeDir);
            $indexPath = $dirPath . DIRECTORY_SEPARATOR . 'index.php';

            $markerContent = (string) @file_get_contents($markerPath);
            if (preg_match('/^alias=(.+)$/m', $markerContent, $matches) === 1) {
                $markerAlias = $this->normalizarAliasPath((string) ($matches[1] ?? ''));
                if ($markerAlias !== '') {
                    $alias = $markerAlias;
                }
            }

            $result[] = [
                'alias' => $alias,
                'dir' => $dirPath,
                'index' => $indexPath,
                'marker' => $markerPath,
            ];
        }

        return $result;
    }

    private function eliminarDispatcherPublicoGestionado(string $dirPath, string $indexPath, string $markerPath): void
    {
        if (!is_dir($dirPath) || !is_file($markerPath)) {
            return;
        }

        $entries = @scandir($dirPath);
        if (!is_array($entries)) {
            return;
        }

        $allowed = [
            basename($markerPath) => true,
            basename($indexPath) => true,
        ];

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            if (!isset($allowed[$entry])) {
                return;
            }
        }

        if (is_file($indexPath)) {
            @unlink($indexPath);
        }
        @unlink($markerPath);
        @rmdir($dirPath);

        $parent = dirname($dirPath);
        while ($parent !== '' && $parent !== $this->rootPath && strpos($parent, $this->rootPath . DIRECTORY_SEPARATOR) === 0) {
            $scan = @scandir($parent);
            if (!is_array($scan)) {
                break;
            }
            $remaining = array_values(array_filter($scan, static fn(string $entry): bool => $entry !== '.' && $entry !== '..'));
            if ($remaining !== []) {
                break;
            }
            if (!@rmdir($parent)) {
                break;
            }
            $parent = dirname($parent);
        }
    }

    private function sincronizarExposicionesPublicasDesdeManifiestos(array $manifiestos, array $states): void
    {
        $driver = (string) ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) ?? '');
        $isSqlite = strtolower($driver) === 'sqlite';

        // Estado persistido actual, leido de una sola vez. Antes se consultaba
        // una vez por modulo y se reescribia cada endpoint declarado en cada
        // peticion, aunque la fila ya dijera exactamente lo mismo.
        $existentes = [];
        try {
            $todasStmt = $this->pdo->query('SELECT module_slug, endpoint_id, title, target_file, methods, alias_path, is_enabled, is_iframe_enabled, iframe_height FROM public_route_aliases');
            foreach ((($todasStmt ? $todasStmt->fetchAll(PDO::FETCH_ASSOC) : []) ?: []) as $fila) {
                $existentes[(string) ($fila['module_slug'] ?? '')][] = $fila;
            }
        } catch (\Throwable $e) {
            // Sin tabla todavia (instalacion nueva): se reconcilia como hasta ahora.
            $existentes = [];
        }
        $upsertStmt = null;

        foreach ($manifiestos as $slug => $manifest) {
            $isCoreManifest = ($manifest['is_core'] ?? false) === true;
            $isInstalled = $isCoreManifest ? true : (bool) ($states[$slug]['installed'] ?? false);
            $isEnabledModule = $isCoreManifest ? true : ($isInstalled && (bool) ($states[$slug]['enabled'] ?? false));
            if (!$isInstalled) {
                // Si el módulo no está instalado, no debe mantener exposiciones públicas persistidas.
                try {
                    $deleteAllStmt = $this->pdo->prepare('DELETE FROM public_route_aliases WHERE module_slug = :slug');
                    $deleteAllStmt->execute([':slug' => $slug]);
                } catch (\Throwable $e) {
                    error_log('sincronizarExposicionesPublicasDesdeManifiestos purge [' . $slug . ']: ' . $e->getMessage());
                }
                continue;
            }

            $endpoints = $this->obtenerPublicEndpointsDeManifest($manifest);
            $declaredEndpointIds = [];
            foreach ($endpoints as $ep) {
                $epId = strtolower(trim((string) ($ep['id'] ?? '')));
                if ($epId !== '') {
                    $declaredEndpointIds[$epId] = true;
                }
            }

            // Limpieza legacy: elimina endpoints públicos de este módulo que ya no están declarados en manifest.
            $existingRows = $existentes[$slug] ?? [];
            $filaPorEndpoint = [];
            foreach ($existingRows as $filaExistente) {
                $filaPorEndpoint[(string) ($filaExistente['endpoint_id'] ?? '')] = $filaExistente;
            }
            try {
                foreach ($existingRows as $existingRow) {
                    $existingEndpointId = strtolower(trim((string) ($existingRow['endpoint_id'] ?? '')));
                    if ($existingEndpointId === '') {
                        continue;
                    }
                    if (!isset($declaredEndpointIds[$existingEndpointId])) {
                        $deleteStmt = $this->pdo->prepare('DELETE FROM public_route_aliases WHERE module_slug = :slug AND endpoint_id = :endpoint_id');
                        $deleteStmt->execute([
                            ':slug' => $slug,
                            ':endpoint_id' => $existingEndpointId,
                        ]);
                    }
                }
            } catch (\Throwable $e) {
                error_log('sincronizarExposicionesPublicasDesdeManifiestos cleanup [' . $slug . ']: ' . $e->getMessage());
            }

            foreach ($endpoints as $endpoint) {
                $endpointId = (string) ($endpoint['id'] ?? '');
                $targetFile = trim((string) ($endpoint['file'] ?? ''));
                if ($endpointId === '' || $targetFile === '') {
                    continue;
                }

                $aliasPath = $this->normalizarAliasPath((string) ($endpoint['suggested_alias'] ?? ''));
                if ($aliasPath === '') {
                    $aliasPath = $this->normalizarAliasPath($slug . '/' . $endpointId);
                }
                if ($aliasPath === '') {
                    try {
                        $deleteStmt = $this->pdo->prepare('DELETE FROM public_route_aliases WHERE module_slug = :slug AND endpoint_id = :endpoint_id');
                        $deleteStmt->execute([
                            ':slug' => $slug,
                            ':endpoint_id' => $endpointId,
                        ]);
                    } catch (\Throwable $e) {
                        error_log('sincronizarExposicionesPublicasDesdeManifiestos invalid-empty [' . $slug . '/' . $endpointId . ']: ' . $e->getMessage());
                    }
                    continue;
                }
                if (!$this->esAliasValido($aliasPath) || $this->esAliasReservado($aliasPath)) {
                    try {
                        $deleteStmt = $this->pdo->prepare('DELETE FROM public_route_aliases WHERE module_slug = :slug AND endpoint_id = :endpoint_id');
                        $deleteStmt->execute([
                            ':slug' => $slug,
                            ':endpoint_id' => $endpointId,
                        ]);
                    } catch (\Throwable $e) {
                        error_log('sincronizarExposicionesPublicasDesdeManifiestos invalid-alias [' . $slug . '/' . $endpointId . ']: ' . $e->getMessage());
                    }
                    continue;
                }

                $methods = is_array($endpoint['methods'] ?? null) ? $endpoint['methods'] : ['GET'];
                $methodsCsv = implode(',', array_values(array_unique(array_map(static fn ($v) => strtoupper((string) $v), $methods))));
                $title = (string) ($endpoint['title'] ?? $endpointId);
                $iframeEnabled = isset($endpoint['iframe_enabled']) ? (bool) $endpoint['iframe_enabled'] : true;
                $iframeHeight = max(280, (int) ($endpoint['iframe_height'] ?? 820));
                $enabledFlag = $isEnabledModule ? 1 : 0;

                $filaActual = $filaPorEndpoint[$endpointId] ?? null;
                if ($filaActual !== null
                    && (string) ($filaActual['title'] ?? '') === $title
                    && (string) ($filaActual['target_file'] ?? '') === $targetFile
                    && (string) ($filaActual['methods'] ?? '') === $methodsCsv
                    && (string) ($filaActual['alias_path'] ?? '') === $aliasPath
                    && (int) ($filaActual['is_enabled'] ?? 0) === $enabledFlag
                    && (int) ($filaActual['is_iframe_enabled'] ?? 0) === ($iframeEnabled ? 1 : 0)
                    && (int) ($filaActual['iframe_height'] ?? 0) === $iframeHeight) {
                    // La fila ya describe esta exposicion. Reescribirla solo
                    // moveria updated_at, que ningun lector consulta, a cambio
                    // de un INSERT por endpoint y peticion.
                    continue;
                }

                try {
                    if ($upsertStmt !== null) {
                        $stmt = $upsertStmt;
                    } elseif ($isSqlite) {
                        $stmt = $this->pdo->prepare('
                            INSERT INTO public_route_aliases (
                                module_slug, endpoint_id, title, target_file, methods, alias_path, is_enabled, is_iframe_enabled, iframe_height, created_at, updated_at
                            )
                            VALUES (:module_slug, :endpoint_id, :title, :target_file, :methods, :alias_path, :is_enabled, :is_iframe_enabled, :iframe_height, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                            ON CONFLICT(module_slug, endpoint_id) DO UPDATE SET
                                title = excluded.title,
                                target_file = excluded.target_file,
                                methods = excluded.methods,
                                alias_path = excluded.alias_path,
                                is_enabled = excluded.is_enabled,
                                is_iframe_enabled = excluded.is_iframe_enabled,
                                iframe_height = excluded.iframe_height,
                                updated_at = CURRENT_TIMESTAMP
                        ');
                    } else {
                        $stmt = $this->pdo->prepare('
                            INSERT INTO public_route_aliases (
                                module_slug, endpoint_id, title, target_file, methods, alias_path, is_enabled, is_iframe_enabled, iframe_height, created_at, updated_at
                            )
                            VALUES (:module_slug, :endpoint_id, :title, :target_file, :methods, :alias_path, :is_enabled, :is_iframe_enabled, :iframe_height, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                            ON DUPLICATE KEY UPDATE
                                title = VALUES(title),
                                target_file = VALUES(target_file),
                                methods = VALUES(methods),
                                alias_path = VALUES(alias_path),
                                is_enabled = VALUES(is_enabled),
                                is_iframe_enabled = VALUES(is_iframe_enabled),
                                iframe_height = VALUES(iframe_height),
                                updated_at = CURRENT_TIMESTAMP
                        ');
                    }

                    $upsertStmt = $stmt;

                    $stmt->execute([
                        ':module_slug' => $slug,
                        ':endpoint_id' => $endpointId,
                        ':title' => $title,
                        ':target_file' => $targetFile,
                        ':methods' => $methodsCsv,
                        ':alias_path' => $aliasPath,
                        ':is_enabled' => $enabledFlag,
                        ':is_iframe_enabled' => $iframeEnabled ? 1 : 0,
                        ':iframe_height' => $iframeHeight,
                    ]);
                } catch (\Throwable $e) {
                    error_log('sincronizarExposicionesPublicasDesdeManifiestos [' . $slug . '::' . $endpointId . ']: ' . $e->getMessage());
                    continue;
                }
            }
        }
    }

    public function actualizarAccesoGrupo(string $slug, int $groupId, bool $canAccess): array
    {
        $slug = strtolower(trim($slug));
        if ($slug === '' || $groupId <= 0) {
            return ['ok' => false, 'error' => 'Datos inválidos para actualizar acceso.'];
        }

        $this->sincronizar();
        $modulos = $this->obtenerModulos();
        $target = null;
        foreach ($modulos as $mod) {
            if (($mod['slug'] ?? '') === $slug) {
                $target = $mod;
                break;
            }
        }

        if (!$target) {
            return ['ok' => false, 'error' => 'El módulo indicado no existe.'];
        }

        $checkGroup = $this->pdo->prepare('SELECT id FROM groups WHERE id = :id LIMIT 1');
        $checkGroup->execute([':id' => $groupId]);
        if (!$checkGroup->fetchColumn()) {
            return ['ok' => false, 'error' => 'El grupo indicado no existe.'];
        }
        if ($this->esGrupoClientesId($groupId)) {
            return ['ok' => false, 'error' => 'El grupo Clientes es técnico y no se puede configurar.'];
        }
        if ($this->esGrupoAdministradorProtegido($groupId)) {
            return ['ok' => false, 'error' => 'El grupo Administrador es una plantilla protegida y siempre conserva acceso total.'];
        }

        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $stmt = $this->pdo->prepare('
                INSERT INTO module_group_access (module_slug, group_id, can_access, created_at, updated_at)
                VALUES (:module_slug, :group_id, :can_access, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                ON CONFLICT(module_slug, group_id) DO UPDATE SET
                    can_access = excluded.can_access,
                    updated_at = CURRENT_TIMESTAMP
            ');
        } else {
            $stmt = $this->pdo->prepare('
                INSERT INTO module_group_access (module_slug, group_id, can_access, created_at, updated_at)
                VALUES (:module_slug, :group_id, :can_access, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                ON DUPLICATE KEY UPDATE
                    can_access = VALUES(can_access),
                    updated_at = CURRENT_TIMESTAMP
            ');
        }

        $stmt->execute([
            ':module_slug' => $slug,
            ':group_id' => $groupId,
            ':can_access' => $canAccess ? 1 : 0,
        ]);

        unset($this->moduleAccessDecisionCache[$slug . ':' . $groupId]);

        return ['ok' => true];
    }

    public function tienePermiso(string $moduleSlug, string $permissionKey, ?int $groupId = null): bool
    {
        if ($groupId === null || $groupId <= 0) {
            return false;
        }
        if ($this->isAdminGroupId($groupId)) {
            return true;
        }

        $moduleSlug = strtolower(trim($moduleSlug));
        $permissionKey = strtolower(trim($permissionKey));
        if ($moduleSlug === '' || $permissionKey === '') {
            return false;
        }

        $cacheKey = $moduleSlug . ':' . $groupId . ':' . $permissionKey;
        if (array_key_exists($cacheKey, $this->permissionDecisionCache)) {
            return $this->permissionDecisionCache[$cacheKey];
        }

        $stmt = $this->pdo->prepare('
            SELECT is_allowed
            FROM module_group_permissions
            WHERE module_slug = :module_slug
              AND group_id = :group_id
              AND permission_key = :permission_key
            LIMIT 1
        ');
        $stmt->execute([
            ':module_slug' => $moduleSlug,
            ':group_id' => $groupId,
            ':permission_key' => $permissionKey,
        ]);

        $value = $stmt->fetchColumn();
        if ($value === false) {
            return $this->permissionDecisionCache[$cacheKey] = false;
        }

        return $this->permissionDecisionCache[$cacheKey] = (int) $value === 1;
    }

    /**
     * Devuelve los grupos con capacidades administrativas efectivas.
     *
     * La comprobación se hace contra las filas concedidas del núcleo, no
     * contra el nombre del grupo. Los aliases admin integrados se conservan
     * como excepción de compatibilidad para instalaciones antiguas. Clientes
     * es un perfil técnico de sistema y nunca se clasifica como admin aunque
     * conserve filas históricas de permisos.
     *
     * @param array<int, int> $groupIds
     * @return array<int, int>
     */
    public function obtenerIdsGruposAdministrativos(array $groupIds): array
    {
        $normalizedIds = [];
        foreach ($groupIds as $groupId) {
            $groupId = (int) $groupId;
            if ($groupId > 0) {
                $normalizedIds[$groupId] = $groupId;
            }
        }
        if ($normalizedIds === []) {
            return [];
        }

        $ids = array_values($normalizedIds);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $groupsStmt = $this->pdo->prepare("SELECT id, name FROM groups WHERE id IN ($placeholders)");
        $groupsStmt->execute($ids);

        $administrativeIds = [];
        $nonAdministrativeSystemIds = [];
        foreach ($groupsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $group) {
            $groupId = (int) ($group['id'] ?? 0);
            $groupName = strtolower(trim((string) ($group['name'] ?? '')));
            if ($groupId > 0 && $groupName === 'clientes') {
                $nonAdministrativeSystemIds[$groupId] = true;
                continue;
            }
            if ($groupId > 0 && $this->isAdminGroupName($groupName)) {
                $administrativeIds[$groupId] = $groupId;
            }
        }

        $permissionsStmt = $this->pdo->prepare("\n            SELECT group_id, permission_key\n            FROM module_group_permissions\n            WHERE module_slug = 'crm_core'\n              AND is_allowed = 1\n              AND group_id IN ($placeholders)\n        ");
        $permissionsStmt->execute($ids);
        $administrativePermissionKeys = array_fill_keys(self::ADMINISTRATIVE_PERMISSION_KEYS, true);
        foreach ($permissionsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $permission) {
            $groupId = (int) ($permission['group_id'] ?? 0);
            $permissionKey = strtolower(trim((string) ($permission['permission_key'] ?? '')));
            if ($groupId > 0 && !isset($nonAdministrativeSystemIds[$groupId]) && isset($administrativePermissionKeys[$permissionKey])) {
                $administrativeIds[$groupId] = $groupId;
            }
        }

        sort($administrativeIds);
        return array_values($administrativeIds);
    }

    public function esGrupoAdministrativo(int $groupId): bool
    {
        return in_array($groupId, $this->obtenerIdsGruposAdministrativos([$groupId]), true);
    }

    public function actualizarPermisoGrupo(string $slug, int $groupId, string $permissionKey, bool $isAllowed): array
    {
        $slug = strtolower(trim($slug));
        $permissionKey = strtolower(trim($permissionKey));
        if ($slug === '' || $groupId <= 0 || $permissionKey === '') {
            return ['ok' => false, 'error' => 'Datos inválidos para actualizar permiso.'];
        }
        if ($this->esGrupoClientesId($groupId)) {
            return ['ok' => false, 'error' => 'El grupo Clientes es técnico y no se puede configurar.'];
        }
        if ($this->esGrupoAdministradorProtegido($groupId)) {
            return ['ok' => false, 'error' => 'El grupo Administrador es una plantilla protegida y siempre conserva todos los permisos.'];
        }

        $this->sincronizar();

        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $stmt = $this->pdo->prepare('
                INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
                VALUES (:module_slug, :group_id, :permission_key, :is_allowed, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                ON CONFLICT(module_slug, group_id, permission_key) DO UPDATE SET
                    is_allowed = excluded.is_allowed,
                    updated_at = CURRENT_TIMESTAMP
            ');
        } else {
            $stmt = $this->pdo->prepare('
                INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
                VALUES (:module_slug, :group_id, :permission_key, :is_allowed, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                ON DUPLICATE KEY UPDATE
                    is_allowed = VALUES(is_allowed),
                    updated_at = CURRENT_TIMESTAMP
            ');
        }

        $stmt->execute([
            ':module_slug' => $slug,
            ':group_id' => $groupId,
            ':permission_key' => $permissionKey,
            ':is_allowed' => $isAllowed ? 1 : 0,
        ]);

        unset($this->permissionDecisionCache[$slug . ':' . $groupId . ':' . $permissionKey]);

        return ['ok' => true];
    }

    /**
     * CIERRE DE UNA ESCRITURA DE PERMISOS QUE HA FALLADO A MITAD.
     *
     * -----------------------------------------------------------------------
     * QUE PROBLEMA RESUELVE
     * -----------------------------------------------------------------------
     * Los bloques de permisos de esta clase escriben en dos o tres pasos
     * (`setAccesoTodosModulos()` + `setTodosPermisos()` + `setPermisos()`) y
     * abren transaccion CONDICIONALMENTE:
     *
     *     $transactionStarted = !$this->pdo->inTransaction() && $this->pdo->beginTransaction();
     *
     * Con eso hay dos escenarios distintos y solo uno estaba resuelto:
     *
     *   LA TRANSACCION ES NUESTRA  -> se revierte aqui. El grupo vuelve a como
     *                                 estaba y quien llamo recibe su `ok=false`.
     *
     *   LA TRANSACCION ES DEL LLAMADOR -> NO se puede revertir sin cancelar
     *                                 trabajo ajeno que no conocemos (el caso
     *                                 real es `actions/grupos/create.php:43`,
     *                                 que abre transaccion, inserta el grupo y
     *                                 despues llama al gestor). Tragarse la
     *                                 excepcion y devolver `ok=false` deja la
     *                                 transaccion del llamador SUCIA: si el
     *                                 llamador no mira el resultado, hace commit
     *                                 de un grupo con acceso y permisos a cero
     *                                 -exactamente el estado que
     *                                 `repararGrupoUsuariosStockSiEstaDaniado()`
     *                                 existe para arreglar, aplicado del reves-.
     *                                 Asi que se PROPAGA: el unico que puede
     *                                 revertir es el que abrio.
     *
     * Propagar es ademas la forma que este fichero YA aplica en el hermano de
     * estos metodos: `copiarConfiguracionAccesoGrupo()` no tiene captura y deja
     * subir la excepcion hasta el `catch` de `actions/grupos/create.php:66`.
     *
     * Los tres llamadores web absorben la propagacion con su propio `catch`
     * (`router.php` en el bloque de acciones de modulos y
     * `actions/grupos/reset_permissions.php:20`), asi que el usuario sigue
     * viendo un mensaje estable, no una traza.
     *
     * @param bool $transaccionPropia resultado del `beginTransaction()` condicional
     * @throws \Throwable cuando la transaccion es del llamador
     */
    private function cerrarTransaccionDePermisosFallida(bool $transaccionPropia, \Throwable $e, string $contexto): void
    {
        if ($transaccionPropia) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return;
        }

        error_log('[GestorModulos] ' . $contexto . ' falló dentro de una transacción ajena; se propaga para que la revierta quien la abrió: ' . $e->getMessage());
        throw $e;
    }

    /**
     * Actualiza de una vez las capacidades visibles de un área para un grupo.
     * Solo acepta claves declaradas por el manifiesto del módulo.
     *
     * @param array<string, bool|int|string> $permissions
     * @return array{ok:bool,changed?:int,error?:string}
     */
    public function actualizarPermisosGrupo(string $slug, int $groupId, array $permissions): array
    {
        $slug = strtolower(trim($slug));
        if ($slug === '' || $groupId <= 0 || $permissions === []) {
            return ['ok' => false, 'error' => 'No hay permisos válidos para actualizar.'];
        }
        if ($this->esGrupoClientesId($groupId)) {
            return ['ok' => false, 'error' => 'El grupo Clientes es técnico y no se puede configurar.'];
        }
        if ($this->esGrupoAdministradorProtegido($groupId)) {
            return ['ok' => false, 'error' => 'El grupo Administrador es una plantilla protegida y siempre conserva todos los permisos.'];
        }

        $matrix = $this->obtenerMatrizPermisos();
        $validKeys = [];
        foreach ((array) ($matrix['modules'] ?? []) as $module) {
            if (strtolower((string) ($module['slug'] ?? '')) !== $slug) {
                continue;
            }
            foreach ((array) ($module['permissions'] ?? []) as $permission) {
                $key = strtolower(trim((string) ($permission['permission_key'] ?? '')));
                if ($key !== '') {
                    $validKeys[$key] = true;
                }
            }
            break;
        }

        $normalized = [];
        foreach ($permissions as $key => $value) {
            $key = strtolower(trim((string) $key));
            if ($key === '' || !isset($validKeys[$key])) {
                continue;
            }
            $normalized[$key] = in_array($value, [true, 1, '1', 'true', 'on'], true);
        }
        if ($normalized === []) {
            return ['ok' => false, 'error' => 'El área no contiene permisos reconocidos.'];
        }

        $allow = [];
        $deny = [];
        foreach ($normalized as $key => $value) {
            if ($value) {
                $allow[] = $key;
            } else {
                $deny[] = $key;
            }
        }

        $started = !$this->pdo->inTransaction() && $this->pdo->beginTransaction();
        try {
            if ($allow !== []) {
                $this->setPermisos($groupId, $slug, $allow, true);
            }
            if ($deny !== []) {
                $this->setPermisos($groupId, $slug, $deny, false);
            }
            if ($started && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        } catch (\Throwable $e) {
            $this->cerrarTransaccionDePermisosFallida($started, $e, 'actualizarPermisosGrupo');
            error_log('[GestorModulos] No se pudo actualizar el bloque de permisos: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo actualizar el bloque de permisos.'];
        }

        return ['ok' => true, 'changed' => count($normalized)];
    }

    /**
     * Copia la configuración efectiva de acceso y permisos entre dos grupos.
     * El llamador decide si la operación debe formar parte de una transacción.
     *
     * @return array{ok:bool,error?:string,access_rows?:int,permission_rows?:int}
     */
    public function copiarConfiguracionAccesoGrupo(int $sourceGroupId, int $targetGroupId): array
    {
        if ($sourceGroupId <= 0 || $targetGroupId <= 0 || $sourceGroupId === $targetGroupId) {
            return ['ok' => false, 'error' => 'Los grupos de origen y destino no son válidos.'];
        }

        $groupStmt = $this->pdo->prepare('SELECT id, name FROM groups WHERE id IN (:source_id, :target_id)');
        $groupStmt->execute([
            ':source_id' => $sourceGroupId,
            ':target_id' => $targetGroupId,
        ]);
        $groupRows = $groupStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $groupIds = array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $groupRows);
        if (!in_array($sourceGroupId, $groupIds, true) || !in_array($targetGroupId, $groupIds, true)) {
            return ['ok' => false, 'error' => 'El grupo de origen o destino no existe.'];
        }
        foreach ($groupRows as $groupRow) {
            if (strtolower(trim((string) ($groupRow['name'] ?? ''))) === 'clientes') {
                return ['ok' => false, 'error' => 'El grupo Clientes es técnico y no se puede usar en copias de permisos.'];
            }
        }
        if ($this->esGrupoAdministradorProtegido($targetGroupId)) {
            return ['ok' => false, 'error' => 'El grupo Administrador es una plantilla protegida y no puede recibir cambios.'];
        }

        $accessStmt = $this->pdo->prepare('
            SELECT module_slug, can_access
            FROM module_group_access
            WHERE group_id = :group_id
        ');
        $accessStmt->execute([':group_id' => $sourceGroupId]);
        $accessRows = $accessStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $permissionStmt = $this->pdo->prepare('
            SELECT module_slug, permission_key, is_allowed
            FROM module_group_permissions
            WHERE group_id = :group_id
        ');
        $permissionStmt->execute([':group_id' => $sourceGroupId]);
        $permissionRows = $permissionStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        if ($permissionRows === []) {
            return ['ok' => false, 'error' => 'El grupo stock seleccionado no tiene una configuración que copiar.'];
        }

        foreach ($accessRows as $row) {
            $slug = strtolower(trim((string) ($row['module_slug'] ?? '')));
            if ($slug === '') {
                continue;
            }
            $this->setAccesoModulo($targetGroupId, $slug, (int) ($row['can_access'] ?? 0) === 1);
        }

        $permissionCount = 0;
        foreach ($permissionRows as $row) {
            $slug = strtolower(trim((string) ($row['module_slug'] ?? '')));
            $permissionKey = strtolower(trim((string) ($row['permission_key'] ?? '')));
            if ($slug === '' || $permissionKey === '') {
                continue;
            }
            $this->setPermisos(
                $targetGroupId,
                $slug,
                [$permissionKey],
                (int) ($row['is_allowed'] ?? 0) === 1,
            );
            $permissionCount++;
        }

        return [
            'ok' => true,
            'access_rows' => count($accessRows),
            'permission_rows' => $permissionCount,
        ];
    }

    /**
     * Guarda una instantánea inmutable de la configuración inicial de un grupo.
     * La instantánea se toma después de copiar la configuración del origen, por
     * lo que Restablecer no depende de cambios posteriores en dicho origen.
     *
     * @return array{ok:bool,error?:string}
     */
    public function registrarBaselinePermisosGrupo(int $groupId, int $sourceGroupId = 0, string $baselineType = 'initial_copy'): array
    {
        if ($groupId <= 0 || !$this->tablaBaselinesDisponible()) {
            return ['ok' => false, 'error' => 'No se pudo preparar la base inicial de permisos.'];
        }

        $groupStmt = $this->pdo->prepare('SELECT id, name FROM groups WHERE id = :id LIMIT 1');
        $groupStmt->execute([':id' => $groupId]);
        $target = $groupStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$target) {
            return ['ok' => false, 'error' => 'El grupo destino no existe.'];
        }

        $source = $target;
        if ($sourceGroupId > 0) {
            $sourceStmt = $this->pdo->prepare('SELECT id, name FROM groups WHERE id = :id LIMIT 1');
            $sourceStmt->execute([':id' => $sourceGroupId]);
            $source = $sourceStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        if (!$source) {
            return ['ok' => false, 'error' => 'El grupo origen no existe.'];
        }

        $snapshot = $this->capturarSnapshotPermisosGrupo($sourceGroupId > 0 ? $sourceGroupId : $groupId);
        if ($snapshot === null) {
            return ['ok' => false, 'error' => 'No se pudo capturar la configuración inicial de permisos.'];
        }

        $stmt = $this->pdo->prepare($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            ? 'INSERT INTO core_group_permission_baselines (group_id, source_group_id, source_group_name, snapshot_json, baseline_type, created_at, updated_at)
               VALUES (:group_id, :source_group_id, :source_group_name, :snapshot_json, :baseline_type, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
               ON CONFLICT(group_id) DO UPDATE SET
                   source_group_id = excluded.source_group_id,
                   source_group_name = excluded.source_group_name,
                   snapshot_json = excluded.snapshot_json,
                   baseline_type = excluded.baseline_type,
                   updated_at = CURRENT_TIMESTAMP'
            : 'INSERT INTO core_group_permission_baselines (group_id, source_group_id, source_group_name, snapshot_json, baseline_type, created_at, updated_at)
               VALUES (:group_id, :source_group_id, :source_group_name, :snapshot_json, :baseline_type, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
               ON DUPLICATE KEY UPDATE
                   source_group_id = VALUES(source_group_id),
                   source_group_name = VALUES(source_group_name),
                   snapshot_json = VALUES(snapshot_json),
                   baseline_type = VALUES(baseline_type),
                   updated_at = CURRENT_TIMESTAMP');
        $stmt->execute([
            ':group_id' => $groupId,
            ':source_group_id' => $sourceGroupId > 0 ? $sourceGroupId : null,
            ':source_group_name' => (string) ($source['name'] ?? $target['name'] ?? 'Grupo'),
            ':snapshot_json' => json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':baseline_type' => $baselineType !== '' ? $baselineType : 'initial_copy',
        ]);

        return ['ok' => true];
    }

    /**
     * Restaura el acceso y los permisos de un grupo desde su instantánea inicial.
     * Los permisos añadidos después de la creación quedan bloqueados hasta que
     * el administrador los conceda explícitamente.
     *
     * @return array{ok:bool,error?:string,source_group_name?:string}
     */
    public function restablecerConfiguracionAccesoGrupo(int $groupId): array
    {
        if ($groupId <= 0) {
            return ['ok' => false, 'error' => 'El grupo indicado no es válido.'];
        }
        $groupExistsStmt = $this->pdo->prepare('SELECT id FROM groups WHERE id = :id LIMIT 1');
        $groupExistsStmt->execute([':id' => $groupId]);
        if (!$groupExistsStmt->fetchColumn()) {
            return ['ok' => false, 'error' => 'El grupo indicado no existe.'];
        }
        if ($this->esGrupoClientesId($groupId)) {
            return ['ok' => false, 'error' => 'El grupo Clientes es técnico y no se puede configurar.'];
        }
        if ($this->esGrupoAdministradorProtegido($groupId)) {
            return ['ok' => false, 'error' => 'El grupo Administrador es una plantilla protegida y no necesita restablecimiento.'];
        }

        if (!$this->tablaBaselinesDisponible()) {
            return ['ok' => false, 'error' => 'La base inicial de permisos todavía no está disponible.'];
        }

        $baselineStmt = $this->pdo->prepare('SELECT source_group_name, snapshot_json FROM core_group_permission_baselines WHERE group_id = :group_id LIMIT 1');
        $baselineStmt->execute([':group_id' => $groupId]);
        $baseline = $baselineStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$baseline) {
            $seed = $this->registrarBaselinePermisosGrupo($groupId, 0, 'legacy_initial');
            if (empty($seed['ok'])) {
                return $seed;
            }
            $baselineStmt->execute([':group_id' => $groupId]);
            $baseline = $baselineStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        $snapshot = json_decode((string) ($baseline['snapshot_json'] ?? ''), true);
        if (!is_array($snapshot)) {
            return ['ok' => false, 'error' => 'La base inicial de permisos no es válida.'];
        }

        $started = !$this->pdo->inTransaction() && $this->pdo->beginTransaction();
        try {
            $this->setAccesoTodosModulos($groupId, false);
            $this->setTodosPermisos($groupId, false);

            foreach ((array) ($snapshot['access'] ?? []) as $row) {
                $slug = strtolower(trim((string) ($row['module_slug'] ?? '')));
                if ($slug !== '') {
                    $this->setAccesoModulo($groupId, $slug, (int) ($row['can_access'] ?? 0) === 1);
                }
            }
            foreach ((array) ($snapshot['permissions'] ?? []) as $row) {
                $slug = strtolower(trim((string) ($row['module_slug'] ?? '')));
                $key = strtolower(trim((string) ($row['permission_key'] ?? '')));
                if ($slug !== '' && $key !== '') {
                    $this->setPermisos($groupId, $slug, [$key], (int) ($row['is_allowed'] ?? 0) === 1);
                }
            }

            if ($started && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        } catch (\Throwable $e) {
            // EL PEOR DE LOS TRECE. El cuerpo del `try` empieza por apagarlo
            // todo (`setAccesoTodosModulos(false)` + `setTodosPermisos(false)`)
            // y despues reconstruye desde la instantanea. Una excepcion a mitad
            // deja el grupo SIN acceso y SIN permisos. Con la captura muerta no
            // habia `rollBack()` que valiera: la excepcion subia sin revertir.
            $this->cerrarTransaccionDePermisosFallida($started, $e, 'restablecerConfiguracionAccesoGrupo');
            error_log('[GestorModulos] No se pudo restablecer el grupo: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo restablecer la configuración inicial del grupo.'];
        }

        return [
            'ok' => true,
            'source_group_name' => (string) ($baseline['source_group_name'] ?? 'Configuración inicial'),
        ];
    }

    /**
     * Restaura un único permiso desde la instantánea inicial del grupo.
     * El resto de permisos y accesos permanece intacto.
     *
     * @return array{ok:bool,is_allowed?:bool,error?:string}
     */
    public function restablecerPermisoGrupo(int $groupId, string $moduleSlug, string $permissionKey): array
    {
        $moduleSlug = strtolower(trim($moduleSlug));
        $permissionKey = strtolower(trim($permissionKey));
        if ($groupId <= 0 || $moduleSlug === '' || $permissionKey === '') {
            return ['ok' => false, 'error' => 'El permiso indicado no es válido.'];
        }
        if ($this->esGrupoClientesId($groupId)) {
            return ['ok' => false, 'error' => 'El grupo Clientes es técnico y no se puede configurar.'];
        }
        if ($this->esGrupoAdministradorProtegido($groupId)) {
            return ['ok' => false, 'error' => 'El grupo Administrador es una plantilla protegida.'];
        }
        if (!$this->tablaBaselinesDisponible()) {
            return ['ok' => false, 'error' => 'La base inicial de permisos todavía no está disponible.'];
        }

        $baselineStmt = $this->pdo->prepare('SELECT snapshot_json FROM core_group_permission_baselines WHERE group_id = :group_id LIMIT 1');
        $baselineStmt->execute([':group_id' => $groupId]);
        $baseline = $baselineStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$baseline) {
            $seed = $this->registrarBaselinePermisosGrupo($groupId, 0, 'legacy_initial');
            if (empty($seed['ok'])) {
                return $seed;
            }
            $baselineStmt->execute([':group_id' => $groupId]);
            $baseline = $baselineStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        $snapshot = json_decode((string) ($baseline['snapshot_json'] ?? ''), true);
        if (!is_array($snapshot)) {
            return ['ok' => false, 'error' => 'La base inicial de permisos no es válida.'];
        }

        $isAllowed = false;
        foreach ((array) ($snapshot['permissions'] ?? []) as $row) {
            if (
                strtolower(trim((string) ($row['module_slug'] ?? ''))) === $moduleSlug
                && strtolower(trim((string) ($row['permission_key'] ?? ''))) === $permissionKey
            ) {
                $isAllowed = (int) ($row['is_allowed'] ?? 0) === 1;
                break;
            }
        }

        try {
            $this->setPermisos($groupId, $moduleSlug, [$permissionKey], $isAllowed);
        } catch (\Throwable $e) {
            error_log('[GestorModulos] No se pudo restablecer un permiso: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo restablecer el permiso.'];
        }

        return ['ok' => true, 'is_allowed' => $isAllowed];
    }

    /**
     * Restaura todas las capacidades de un área desde el baseline inicial.
     * Las claves que no existían en el baseline quedan denegadas.
     *
     * @return array{ok:bool,changed?:int,error?:string}
     */
    public function restablecerPermisosGrupoPorDominio(int $groupId, string $moduleSlug, string $domain): array
    {
        $moduleSlug = strtolower(trim($moduleSlug));
        $domain = strtolower(trim($domain));
        if ($groupId <= 0 || $moduleSlug === '' || $domain === '') {
            return ['ok' => false, 'error' => 'El área de permisos indicada no es válida.'];
        }
        if ($this->esGrupoClientesId($groupId)) {
            return ['ok' => false, 'error' => 'El grupo Clientes es técnico y no se puede configurar.'];
        }
        if ($this->esGrupoAdministradorProtegido($groupId)) {
            return ['ok' => false, 'error' => 'El grupo Administrador es una plantilla protegida.'];
        }
        if (!$this->tablaBaselinesDisponible()) {
            return ['ok' => false, 'error' => 'La base inicial de permisos todavía no está disponible.'];
        }

        $baselineStmt = $this->pdo->prepare('SELECT snapshot_json FROM core_group_permission_baselines WHERE group_id = :group_id LIMIT 1');
        $baselineStmt->execute([':group_id' => $groupId]);
        $baseline = $baselineStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$baseline) {
            $seed = $this->registrarBaselinePermisosGrupo($groupId, 0, 'legacy_initial');
            if (empty($seed['ok'])) {
                return $seed;
            }
            $baselineStmt->execute([':group_id' => $groupId]);
            $baseline = $baselineStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        $snapshot = json_decode((string) ($baseline['snapshot_json'] ?? ''), true);
        if (!is_array($snapshot)) {
            return ['ok' => false, 'error' => 'La base inicial de permisos no es válida.'];
        }

        $baselineMap = [];
        foreach ((array) ($snapshot['permissions'] ?? []) as $row) {
            $slug = strtolower(trim((string) ($row['module_slug'] ?? '')));
            $key = strtolower(trim((string) ($row['permission_key'] ?? '')));
            if ($slug !== '' && $key !== '') {
                $baselineMap[$slug . '::' . $key] = (int) ($row['is_allowed'] ?? 0) === 1;
            }
        }

        $matrix = $this->obtenerMatrizPermisos();
        $keys = [];
        foreach ((array) ($matrix['modules'] ?? []) as $module) {
            if (strtolower((string) ($module['slug'] ?? '')) !== $moduleSlug) {
                continue;
            }
            foreach ((array) ($module['permissions'] ?? []) as $permission) {
                $key = strtolower(trim((string) ($permission['permission_key'] ?? '')));
                if ($key === '') {
                    continue;
                }
                $dot = strpos($key, '.');
                $prefix = $dot === false ? $key : substr($key, 0, $dot);
                if ($prefix === $domain) {
                    $keys[$key] = $baselineMap[$moduleSlug . '::' . $key] ?? false;
                }
            }
            break;
        }
        if ($keys === []) {
            return ['ok' => false, 'error' => 'No se encontraron permisos para esta área.'];
        }

        $allow = [];
        $deny = [];
        foreach ($keys as $key => $value) {
            if ($value) {
                $allow[] = $key;
            } else {
                $deny[] = $key;
            }
        }

        $started = !$this->pdo->inTransaction() && $this->pdo->beginTransaction();
        try {
            if ($allow !== []) {
                $this->setPermisos($groupId, $moduleSlug, $allow, true);
            }
            if ($deny !== []) {
                $this->setPermisos($groupId, $moduleSlug, $deny, false);
            }
            if ($started && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        } catch (\Throwable $e) {
            $this->cerrarTransaccionDePermisosFallida($started, $e, 'restablecerPermisosGrupoPorDominio');
            error_log('[GestorModulos] No se pudo restablecer el área de permisos: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo restablecer el área de permisos.'];
        }

        return ['ok' => true, 'changed' => count($keys)];
    }

    /** @return array<string, array{label:string,description:string}> */
    public function obtenerPlantillasPermisosMasivos(): array
    {
        return [
            'administrador' => ['label' => 'Administrador', 'description' => 'Acceso completo a módulos y acciones.'],
            'operacion' => ['label' => 'Operación CRM', 'description' => 'Trabajo diario en el CRM, sin administración del sistema.'],
            'consulta' => ['label' => 'Solo consulta', 'description' => 'Acceso de lectura al núcleo del CRM.'],
            'sin_acceso' => ['label' => 'Sin acceso', 'description' => 'Revoca accesos y acciones del grupo.'],
            'copiar' => ['label' => 'Copiar otro grupo', 'description' => 'Replica la configuración actual de un grupo existente.'],
        ];
    }

    /** @param array<int, int> $groupIds */
    public function previsualizarPlantillaPermisosMasivos(array $groupIds, string $template, ?int $sourceGroupId = null): array
    {
        $this->sincronizar();
        $groupIds = array_values(array_unique(array_filter(array_map('intval', $groupIds), static fn (int $id): bool => $id > 0)));
        $templates = $this->obtenerPlantillasPermisosMasivos();
        if ($groupIds === [] || !isset($templates[$template])) {
            return ['ok' => false, 'error' => 'Selecciona al menos un grupo y una plantilla válida.'];
        }
        if ($template === 'copiar' && ($sourceGroupId === null || $sourceGroupId <= 0)) {
            return ['ok' => false, 'error' => 'Selecciona el grupo que servirá como origen.'];
        }

        $matrix = $this->obtenerMatrizPermisos();
        $accessMatrix = $this->obtenerMatrizAccesos();
        $groupsById = [];
        $nonConfigurableGroupIds = [];
        foreach ((array) ($matrix['groups'] ?? []) as $group) {
            $groupId = (int) ($group['id'] ?? 0);
            $groupName = (string) ($group['name'] ?? 'Grupo');
            $groupsById[$groupId] = $groupName;
            if (strtolower(trim($groupName)) === 'clientes') {
                $nonConfigurableGroupIds[$groupId] = true;
            }
        }
        $invalid = array_filter($groupIds, static fn (int $id): bool => !isset($groupsById[$id]));
        if ($invalid !== []) {
            return ['ok' => false, 'error' => 'Uno de los grupos seleccionados ya no existe.'];
        }
        if (array_intersect($groupIds, array_keys($nonConfigurableGroupIds)) !== []) {
            return ['ok' => false, 'error' => 'El grupo Clientes no puede recibir plantillas de permisos.'];
        }
        if ($sourceGroupId !== null && isset($nonConfigurableGroupIds[$sourceGroupId])) {
            return ['ok' => false, 'error' => 'El grupo Clientes no puede ser origen de una copia de permisos.'];
        }
        foreach ($groupIds as $groupId) {
            if ($this->isAdminGroupId($groupId)) {
                return ['ok' => false, 'error' => 'Los grupos administradores conservan acceso total y no pueden recibir una plantilla masiva.'];
            }
        }

        $current = $this->normalizarEstadoPermisosMasivos($matrix, $accessMatrix);
        $target = $this->construirEstadoPlantillaPermisosMasivos($template, $current, $sourceGroupId);
        if ($target === null) {
            return ['ok' => false, 'error' => 'No se pudo construir la plantilla seleccionada.'];
        }
        $changes = [];
        foreach ($groupIds as $groupId) {
            $grant = 0; $revoke = 0; $accessGrant = 0; $accessRevoke = 0;
            foreach ($target['permissions'] as $slug => $keys) {
                foreach ($keys as $key => $allowed) {
                    $before = (bool) ($current['permissions'][$groupId][$slug][$key] ?? false);
                    if ($before !== $allowed) { $allowed ? $grant++ : $revoke++; }
                }
            }
            foreach ($target['access'] as $slug => $allowed) {
                $before = (bool) ($current['access'][$groupId][$slug] ?? false);
                if ($before !== $allowed) { $allowed ? $accessGrant++ : $accessRevoke++; }
            }
            $changes[] = ['group_id' => $groupId, 'group_name' => $groupsById[$groupId], 'grant' => $grant, 'revoke' => $revoke, 'access_grant' => $accessGrant, 'access_revoke' => $accessRevoke];
        }
        return ['ok' => true, 'template' => $template, 'template_label' => $templates[$template]['label'], 'changes' => $changes];
    }

    /** @param array<int, int> $groupIds */
    public function aplicarPlantillaPermisosMasivos(array $groupIds, string $template, ?int $sourceGroupId = null): array
    {
        $preview = $this->previsualizarPlantillaPermisosMasivos($groupIds, $template, $sourceGroupId);
        if (empty($preview['ok'])) { return $preview; }
        $matrix = $this->obtenerMatrizPermisos();
        $accessMatrix = $this->obtenerMatrizAccesos();
        $current = $this->normalizarEstadoPermisosMasivos($matrix, $accessMatrix);
        $target = $this->construirEstadoPlantillaPermisosMasivos($template, $current, $sourceGroupId);
        if ($target === null) { return ['ok' => false, 'error' => 'No se pudo aplicar la plantilla.']; }
        $started = !$this->pdo->inTransaction() && $this->pdo->beginTransaction();
        try {
            foreach ($groupIds as $groupId) {
                foreach ($target['access'] as $slug => $allowed) { $this->setAccesoModulo((int) $groupId, $slug, $allowed); }
                foreach ($target['permissions'] as $slug => $keys) { $this->setPermisos((int) $groupId, $slug, array_keys($keys), false); foreach ($keys as $key => $allowed) { if ($allowed) { $this->setPermisos((int) $groupId, $slug, [$key], true); } } }
            }
            if ($started && $this->pdo->inTransaction()) { $this->pdo->commit(); }
        } catch (\Throwable $e) {
            if ($started && $this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            return ['ok' => false, 'error' => 'No se pudieron aplicar los permisos masivos.'];
        }
        return ['ok' => true, 'message' => sprintf('Plantilla %s aplicada a %d grupo(s).', (string) ($preview['template_label'] ?? ''), count($groupIds)), 'changes' => $preview['changes'] ?? []];
    }

    private function normalizarEstadoPermisosMasivos(array $matrix, array $accessMatrix): array
    {
        $permissions = []; $access = [];
        foreach ((array) ($matrix['modules'] ?? []) as $module) foreach ((array) ($module['permissions'] ?? []) as $permission) foreach ((array) ($permission['groups'] ?? []) as $group) $permissions[(int) ($group['group_id'] ?? 0)][(string) ($module['slug'] ?? '')][(string) ($permission['permission_key'] ?? '')] = (bool) ($group['is_allowed'] ?? false);
        foreach ((array) ($accessMatrix['modules'] ?? []) as $module) foreach ((array) ($module['group_access'] ?? []) as $group) $access[(int) ($group['group_id'] ?? 0)][(string) ($module['slug'] ?? '')] = (bool) ($group['can_access'] ?? false);
        return ['permissions' => $permissions, 'access' => $access];
    }

    private function construirEstadoPlantillaPermisosMasivos(string $template, array $current, ?int $sourceGroupId): ?array
    {
        $allPermissions = $current['permissions']; $allAccess = $current['access'];
        $basePermissions = reset($allPermissions) ?: []; $baseAccess = reset($allAccess) ?: [];
        if ($template === 'copiar') return isset($current['permissions'][$sourceGroupId], $current['access'][$sourceGroupId]) ? ['permissions' => $current['permissions'][$sourceGroupId], 'access' => $current['access'][$sourceGroupId]] : null;
        foreach ($basePermissions as $slug => &$keys) foreach ($keys as $key => &$allowed) $allowed = $template === 'administrador'; unset($allowed, $keys);
        foreach ($baseAccess as $slug => &$allowed) $allowed = $template === 'administrador'; unset($allowed);
        if ($template === 'sin_acceso' || $template === 'administrador') return ['permissions' => $basePermissions, 'access' => $baseAccess];
        $baseAccess['crm_core'] = true;
        foreach ($basePermissions['crm_core'] ?? [] as $key => &$allowed) {
            $allowed = $template === 'consulta' ? str_ends_with($key, '.ver') : in_array($key, ['dashboard.ver','clientes.ver','clientes.crear','clientes.editar','prospectos.ver','prospectos.crear','prospectos.editar','prospectos.convertir','tareas.ver','tareas.crear','tareas.editar','notas.ver','notas.crear','notas.editar','media.ver','media.crear','calendario.ver','calendario.crear','mensajes.ver','mensajes.crear','perfil.ver','spotlight.ver','topbar_icons.ver'], true);
        } unset($allowed);
        return ['permissions' => $basePermissions, 'access' => $baseAccess];
    }

    private function obtenerEstados(): array
    {
        if ($this->stateCache !== null) {
            return $this->stateCache;
        }
        $stmt = $this->pdo->query('SELECT slug, enabled, installed FROM modules');
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $status = [];
        foreach ($rows as $row) {
            $slug = (string) ($row['slug'] ?? '');
            if ($slug === '') {
                continue;
            }
            $status[$slug] = [
                'enabled' => (int) ($row['enabled'] ?? 0) === 1,
                'installed' => (int) ($row['installed'] ?? 0) === 1,
            ];
        }
        $this->stateCache = $status;
        return $this->stateCache;
    }

    private function obtenerManifiestos(): array
    {
        if ($this->manifestCache !== null) {
            return $this->manifestCache;
        }
        $claveCache = $this->claveCacheManifiestos();
        if ($claveCache !== null) {
            try {
                $enCache = app_cache()->get($claveCache);
                if (is_array($enCache) && $enCache !== []) {
                    return $this->manifestCache = $enCache;
                }
            } catch (\Throwable $e) {
                // La cache es solo una optimizacion: el escaneo real manda.
            }
        }

        $manifiestos = $this->obtenerManifiestosCore();
        $externos = $this->obtenerManifiestosExternos();

        foreach ($externos as $slug => $manifest) {
            if (isset($manifiestos[$slug]) && (bool) ($manifiestos[$slug]['is_core'] ?? false)) {
                continue;
            }
            $manifiestos[$slug] = $manifest;
        }

        $this->manifestCache = $manifiestos;

        if ($claveCache !== null) {
            try {
                app_cache()->set($claveCache, $this->manifestCache, self::TTL_CACHE_MANIFIESTOS);
            } catch (\Throwable $e) {
                // Idem: no poder escribir en cache no rompe la lectura.
            }
        }

        return $this->manifestCache;
    }

    /**
     * Clave de cache compartida para el mapa de manifiestos, o null si no hay
     * cache disponible o no se debe usar.
     *
     * La clave es la propia huella del arbol, de modo que un cambio en disco
     * produce una clave distinta y no hace falta invalidar nada: la entrada
     * vieja caduca sola. La huella cubre lo que decide el contenido del mapa:
     * el manifest.json de cada modulo (mtime y tamano) y los directorios
     * `views/`, `actions/` y `mounts/`, porque `normalizarManifestExterno()`
     * descarta las entradas cuyo fichero no existe. Incluye tambien el mtime de
     * esta clase y el descriptor local de Fichador core.
     */
    private function claveCacheManifiestos(): ?string
    {
        if ($this->omitirCacheCompartidaManifiestos || !function_exists('app_cache')) {
            return null;
        }

        $huella = ['v1', $this->rootPath, (string) @filemtime(__FILE__)];
        $fichadorCorePath = $this->rootPath . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Fichador';
        foreach (['manifest.json', 'views', 'actions', 'api', 'public'] as $entry) {
            $stat = @stat($fichadorCorePath . DIRECTORY_SEPARATOR . $entry);
            $huella[] = $entry . ':' . ($stat === false ? '-' : (string) $stat['mtime'] . ':' . (string) $stat['size']);
        }
        foreach ($this->externalModulePaths as $basePath) {
            $huella[] = $basePath;
            $entradas = @scandir($basePath);
            if ($entradas === false) {
                continue;
            }
            sort($entradas);
            foreach ($entradas as $entrada) {
                // Mismo conjunto que `obtenerManifiestosExternos()`: si la huella
                // contase entradas que el escaneo ignora, cambiaria de clave sin
                // que cambie el mapa.
                if (str_starts_with($entrada, '.')) {
                    continue;
                }
                $modulePath = $basePath . DIRECTORY_SEPARATOR . $entrada;
                $manifestStat = @stat($modulePath . DIRECTORY_SEPARATOR . 'manifest.json');
                if ($manifestStat === false) {
                    continue;
                }
                $partes = [$entrada, (string) $manifestStat['mtime'], (string) $manifestStat['size']];
                foreach (['', 'views', 'actions', 'mounts'] as $subdirectorio) {
                    $ruta = $subdirectorio === ''
                        ? $modulePath
                        : $modulePath . DIRECTORY_SEPARATOR . $subdirectorio;
                    $statDirectorio = @stat($ruta);
                    $partes[] = $statDirectorio === false ? '-' : (string) $statDirectorio['mtime'];
                }
                $huella[] = implode(':', $partes);
            }
        }

        return 'modulos:manifiestos:' . hash('sha256', implode('|', $huella));
    }

    private function obtenerManifiestosCore(): array
    {
        $coreViews = [
            ['id' => 'dashboard', 'title' => 'Panel', 'menu' => true, 'order' => 10, 'icon' => 'dashboard', 'permissions' => ['ver']],
            ['id' => 'informes', 'title' => 'Informes', 'menu' => true, 'order' => 53, 'icon' => 'chart', 'permissions' => ['ver', 'exportar', 'administrar']],
            ['id' => 'gestion', 'title' => 'Gestión', 'menu' => true, 'order' => 55, 'icon' => 'briefcase', 'permissions' => ['ver']],
            ['id' => 'usuarios', 'title' => 'Usuarios', 'menu' => false, 'order' => 20, 'icon' => 'users', 'permissions' => ['ver', 'crear', 'editar', 'eliminar']],
            ['id' => 'mensajes', 'title' => 'Campañas Email', 'menu' => false, 'order' => 30, 'icon' => 'mail', 'permissions' => ['ver', 'crear']],
            ['id' => 'clientes', 'title' => 'Clientes', 'menu' => true, 'order' => 40, 'icon' => 'clients', 'permissions' => ['ver', 'crear', 'editar', 'eliminar', 'importar', 'exportar']],
            ['id' => 'cliente_ficha', 'title' => 'Ficha de cliente', 'menu' => false, 'order' => 41, 'icon' => 'clients', 'permissions' => ['ver'], 'parent_view' => 'clientes'],
            ['id' => 'prospectos', 'title' => 'Prospectos', 'menu' => true, 'order' => 45, 'icon' => 'prospects', 'permissions' => ['ver', 'crear', 'editar', 'eliminar', 'convertir', 'importar', 'exportar']],
            ['id' => 'prospecto_ficha', 'title' => 'Ficha de prospecto', 'menu' => false, 'order' => 46, 'icon' => 'prospects', 'permissions' => ['ver'], 'parent_view' => 'prospectos'],
            ['id' => 'calendario', 'title' => 'Calendario', 'menu' => true, 'order' => 47, 'icon' => 'calendar', 'permissions' => ['ver', 'crear']],
            // MD4-500 retiró views/espacios.php: sus siete áreas son ya vistas
            // sueltas de primer nivel. La entrada permanece fuera del menú para
            // no borrar el permiso `espacios.ver` de los grupos existentes; el
            // alias de compatibilidad vive en src/UI/EspaciosLegacyRoutes.php.
            ['id' => 'espacios', 'title' => 'Espacios', 'menu' => false, 'order' => 47, 'icon' => 'modules', 'permissions' => ['ver']],
            ['id' => 'tareas', 'title' => 'Tareas', 'menu' => true, 'order' => 48, 'icon' => 'tasks', 'permissions' => ['ver', 'crear', 'editar', 'eliminar', 'configurar_flujo', 'importar', 'exportar']],
            ['id' => 'knowledge', 'title' => 'Conocimiento', 'menu' => true, 'order' => 48, 'icon' => 'notes', 'permissions' => ['ver', 'crear', 'editar', 'eliminar', 'gestionar_estructura', 'gestionar_miembros', 'gestionar_tags', 'ver_revisiones', 'restaurar_revisiones', 'publicar_portal', 'api.read', 'api.write', 'api.publish']],
            ['id' => 'notas', 'title' => 'Notas', 'menu' => true, 'order' => 49, 'icon' => 'notes', 'permissions' => ['ver', 'crear', 'editar', 'eliminar', 'importar', 'exportar', 'layout_editar']],
            ['id' => 'whiteboards', 'title' => 'Pizarra', 'menu' => true, 'order' => 50, 'icon' => 'lightbulb', 'permissions' => ['ver', 'crear', 'editar', 'eliminar']],
            ['id' => 'tickets', 'title' => 'Tickets', 'menu' => true, 'order' => 51, 'icon' => 'briefcase', 'permissions' => ['ver', 'gestionar']],
            ['id' => 'extracciones', 'title' => 'Extracciones', 'menu' => false, 'order' => 51, 'icon' => 'folder', 'permissions' => ['ver', 'editar']],
            ['id' => 'media', 'title' => 'Medios', 'menu' => false, 'order' => 52, 'icon' => 'folder', 'permissions' => ['ver', 'crear']],
            ['id' => 'intranet', 'title' => 'Intranet', 'menu' => true, 'order' => 53, 'icon' => 'mail', 'permissions' => ['ver', 'crear', 'editar', 'eliminar', 'publicar', 'layout_editar']],
            ['id' => 'propuestas_presupuestos', 'title' => 'Propuestas y presupuestos', 'menu' => true, 'order' => 56, 'icon' => 'file', 'permissions' => ['ver', 'crear', 'editar', 'eliminar', 'exportar'], 'parent_view' => 'gestion'],
            ['id' => 'gastos', 'title' => 'Gastos', 'menu' => false, 'order' => 57, 'icon' => 'wallet-cards', 'permissions' => ['ver', 'crear', 'editar', 'eliminar', 'exportar'], 'parent_view' => 'gestion'],
            ['id' => 'solicitudes_datos', 'title' => 'Solicitudes RGPD', 'menu' => false, 'order' => 6041, 'icon' => 'shield', 'permissions' => ['ver', 'gestionar']],
            ['id' => 'tickets_view', 'title' => 'Ver Ticket', 'menu' => false, 'order' => 53, 'icon' => 'briefcase', 'permissions' => ['ver', 'gestionar'], 'parent_view' => 'tickets'],
            ['id' => 'grupos', 'title' => 'Grupos', 'menu' => false, 'order' => 50, 'icon' => 'shield', 'permissions' => ['ver', 'crear', 'editar', 'eliminar']],
            ['id' => 'configuracion', 'title' => 'Configuración', 'menu' => false, 'order' => 60, 'icon' => 'settings', 'permissions' => ['ver']],
            ['id' => 'configuracion_general', 'title' => 'Configuración general', 'menu' => false, 'order' => 6010, 'icon' => 'settings', 'permissions' => ['ver', 'gestionar']],
            ['id' => 'configuracion_campos', 'title' => 'Campos personalizados', 'menu' => false, 'order' => 6012, 'icon' => 'file', 'permissions' => ['ver', 'gestionar']],
            ['id' => 'configuracion_temas', 'title' => 'Temas', 'menu' => false, 'order' => 6015, 'icon' => 'settings', 'permissions' => ['ver', 'gestionar']],
            ['id' => 'configuracion_modulos', 'title' => 'Configuración de módulos', 'menu' => false, 'order' => 6020, 'icon' => 'modules', 'permissions' => ['ver', 'abrir_laboratorio', 'invitar_laboratorio', 'publicar_laboratorio']],
            ['id' => 'configuracion_sidebar', 'title' => 'Configuración de barra lateral', 'menu' => false, 'order' => 6025, 'icon' => 'folder', 'permissions' => ['ver']],
            ['id' => 'configuracion_seguridad', 'title' => 'Configuración de seguridad', 'menu' => false, 'order' => 6030, 'icon' => 'shield', 'permissions' => ['ver']],
            ['id' => 'configuracion_papelera', 'title' => 'Papelera', 'menu' => false, 'order' => 6031, 'icon' => 'folder', 'permissions' => ['ver', 'gestionar']],
            ['id' => 'configuracion_portal_clientes', 'title' => 'Configuración portal clientes', 'menu' => false, 'order' => 6032, 'icon' => 'clients', 'permissions' => ['ver']],
            ['id' => 'configuracion_auditoria', 'title' => 'Configuración auditoría', 'menu' => false, 'order' => 6033, 'icon' => 'shield', 'permissions' => ['ver', 'gestionar', 'exportar']],
            ['id' => 'configuracion_usuarios', 'title' => 'Configuración de usuarios', 'menu' => false, 'order' => 6035, 'icon' => 'users', 'permissions' => ['ver', 'crear', 'editar', 'eliminar']],
            ['id' => 'configuracion_grupos', 'title' => 'Configuración de grupos', 'menu' => false, 'order' => 6036, 'icon' => 'shield', 'permissions' => ['ver', 'crear', 'editar', 'eliminar']],
            ['id' => 'configuracion_prospectos_etiquetas', 'title' => 'Configuración de etiquetas de prospectos', 'menu' => false, 'order' => 6037, 'icon' => 'prospects', 'permissions' => ['ver']],
            ['id' => 'configuracion_api', 'title' => 'API &amp; Webhooks', 'menu' => false, 'order' => 6038, 'icon' => 'settings', 'permissions' => ['ver', 'ver_general', 'ver_keys', 'ver_webhooks', 'ver_inbound', 'ver_salud', 'ver_referencia']],
            ['id' => 'configuracion_agentes', 'title' => 'Configuración de agentes IA', 'menu' => false, 'order' => 60381, 'icon' => 'settings', 'permissions' => ['ver']],
            ['id' => 'configuracion_pagos', 'title' => 'Pagos', 'menu' => false, 'order' => 60385, 'icon' => 'briefcase', 'permissions' => ['ver', 'gestionar']],
            ['id' => 'configuracion_triggers', 'title' => 'Automatizaciones', 'menu' => false, 'order' => 6039, 'icon' => 'clock', 'permissions' => ['ver', 'gestionar', 'exportar']],
            ['id' => 'payments', 'title' => 'Payments Core', 'menu' => false, 'order' => 6043, 'icon' => 'briefcase', 'permissions' => ['ver', 'crear']],
            ['id' => 'prospectos_etiquetas', 'title' => 'Etiquetas de prospectos', 'menu' => false, 'order' => 6037, 'icon' => 'prospects', 'permissions' => ['ver', 'crear', 'editar', 'eliminar']],
            ['id' => 'modulos', 'title' => 'Módulos', 'menu' => false, 'order' => 6040, 'icon' => 'modules', 'permissions' => ['ver', 'activar', 'permisos']],
            ['id' => 'perfil', 'title' => 'Mi perfil', 'menu' => false, 'order' => 6045, 'icon' => 'users', 'permissions' => ['ver']],
            ['id' => 'apps', 'title' => 'Mis Aplicaciones', 'menu' => false, 'order' => 6046, 'icon' => 'monitor', 'permissions' => ['ver']],
            ['id' => 'spotlight', 'title' => 'Búsqueda global', 'menu' => false, 'order' => 7000, 'icon' => 'file', 'permissions' => ['ver']],
            ['id' => 'sidebar_menu', 'title' => 'Menú lateral', 'menu' => false, 'order' => 9999, 'icon' => 'folder', 'permissions' => ['ver']],
            ['id' => 'topbar_icons', 'title' => 'Iconos topbar', 'menu' => false, 'order' => 10000, 'icon' => 'file', 'permissions' => ['ver']],
            ['id' => 'ayuda', 'title' => 'Ayuda y novedades', 'menu' => false, 'order' => 10010, 'icon' => 'file', 'permissions' => ['ver']],
        ];

        $views = [];
        foreach ($coreViews as $entry) {
            $id = $entry['id'];
            $views[] = [
                'id' => $id,
                'title' => $entry['title'],
                'menu' => $entry['menu'],
                'order' => $entry['order'],
                'icon' => $entry['icon'] ?? '',
                'parent_view' => strtolower(trim((string) ($entry['parent_view'] ?? ''))),
                'permissions' => $entry['permissions'] ?? ['ver'],
                'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . $id . '.php',
            ];
        }

        $core = [
            'crm_core' => [
                'slug' => 'crm_core',
                'name' => 'Núcleo CRM',
                'description' => 'Módulo base con funcionalidades troncales.',
                'version' => '1.0.0',
                'is_core' => true,
                'enabled_by_default' => true,
                'source' => 'core',
                'path' => $this->rootPath,
                'views' => $views,
                'actions' => [],
                'mounts' => [
                    [
                        'id' => 'tickets_dashboard',
                        'point' => 'dashboard.widgets',
                        'widget_id' => 'tickets_dashboard',
                        'title' => 'Tickets Pendientes',
                        'file' => 'mounts/tickets_dashboard.php',
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'mounts' . DIRECTORY_SEPARATOR . 'tickets_dashboard.php',
                        'size' => 'normal',
                        'order' => 80,
                        'permission' => 'tickets.ver',
                    ],
                    [
                        'id' => 'core_client_budgets_panel',
                        'point' => 'client.profile.panels',
                        'tab_id' => 'vista_general',
                        'title' => 'Presupuestos',
                        'file' => 'mounts/core_client_budgets_panel.php',
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'mounts' . DIRECTORY_SEPARATOR . 'core_client_budgets_panel.php',
                        'order' => 140,
                        'permission' => 'propuestas_presupuestos.ver',
                    ],
                    [
                        'id' => 'core_client_billing_panel',
                        'point' => 'client.profile.panels',
                        'tab_id' => 'vista_general',
                        'title' => 'Facturas',
                        'file' => 'mounts/core_client_billing_panel.php',
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'mounts' . DIRECTORY_SEPARATOR . 'core_client_billing_panel.php',
                        'order' => 141,
                        'permission' => 'propuestas_presupuestos.ver',
                    ],
                ],
                'hooks' => [],
                'public_endpoints' => [],
                'depends_on' => [],
                'suggests' => [],
                'conflicts_with' => [],
                'provides' => [],
                'consumes' => [],
                'integration_points' => [],
            ],
            'booking' => [
                'slug' => 'booking',
                'name' => 'Reservas y Citas',
                'description' => 'Motor de reservas online, calendario de citas y gestión de disponibilidad.',
                'version' => '1.0.0',
                'is_core' => true,
                'enabled_by_default' => true,
                'source' => 'core',
                'path' => $this->rootPath,
                'views' => [
                    [
                        'id' => 'booking_panel',
                        'title' => 'Agenda',
                        'menu' => true,
                        'order' => 130,
                        'icon' => 'clock',
                        'parent_view' => '',
                        'permissions' => ['ver', 'gestionar'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'booking_panel.php',
                    ],
                ],
                'actions' => [
                    [
                        'id' => 'save_service',
                        'view' => 'booking_panel',
                        'permission' => 'booking_panel.gestionar',
                        'methods' => ['POST'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . 'booking' . DIRECTORY_SEPARATOR . 'save_service.php',
                    ],
                    [
                        'id' => 'delete_service',
                        'view' => 'booking_panel',
                        'permission' => 'booking_panel.gestionar',
                        'methods' => ['POST'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . 'booking' . DIRECTORY_SEPARATOR . 'delete_service.php',
                    ],
                    [
                        'id' => 'update_appointment',
                        'view' => 'booking_panel',
                        'permission' => 'booking_panel.gestionar',
                        'methods' => ['POST'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . 'booking' . DIRECTORY_SEPARATOR . 'update_appointment.php',
                    ],
                    [
                        'id' => 'move_appointment',
                        'view' => 'booking_panel',
                        'permission' => 'booking_panel.gestionar',
                        'methods' => ['POST'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . 'booking' . DIRECTORY_SEPARATOR . 'move_appointment.php',
                    ],
                    [
                        'id' => 'delete_appointment',
                        'view' => 'booking_panel',
                        'permission' => 'booking_panel.gestionar',
                        'methods' => ['POST'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . 'booking' . DIRECTORY_SEPARATOR . 'delete_appointment.php',
                    ],
                    [
                        'id' => 'create_block',
                        'view' => 'booking_panel',
                        'permission' => 'booking_panel.gestionar',
                        'methods' => ['POST'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . 'booking' . DIRECTORY_SEPARATOR . 'create_block.php',
                    ],
                    [
                        'id' => 'delete_block',
                        'view' => 'booking_panel',
                        'permission' => 'booking_panel.gestionar',
                        'methods' => ['POST'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . 'booking' . DIRECTORY_SEPARATOR . 'delete_block.php',
                    ],
                    [
                        'id' => 'save_settings',
                        'view' => 'booking_panel',
                        'permission' => 'booking_panel.gestionar',
                        'methods' => ['POST'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . 'booking' . DIRECTORY_SEPARATOR . 'save_settings.php',
                    ],
                    [
                        'id' => 'save_schedule',
                        'view' => 'booking_panel',
                        'permission' => 'booking_panel.gestionar',
                        'methods' => ['POST'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . 'booking' . DIRECTORY_SEPARATOR . 'save_schedule.php',
                    ],
                    [
                        'id' => 'save_profile',
                        'view' => 'booking_panel',
                        'permission' => 'booking_panel.gestionar',
                        'methods' => ['POST'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . 'booking' . DIRECTORY_SEPARATOR . 'save_profile.php',
                    ],
                    [
                        'id' => 'save_group',
                        'view' => 'booking_panel',
                        'permission' => 'booking_panel.gestionar',
                        'methods' => ['POST'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . 'booking' . DIRECTORY_SEPARATOR . 'save_group.php',
                    ],
                    [
                        'id' => 'delete_group',
                        'view' => 'booking_panel',
                        'permission' => 'booking_panel.gestionar',
                        'methods' => ['POST'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . 'booking' . DIRECTORY_SEPARATOR . 'delete_group.php',
                    ],
                    [
                        'id' => 'save_resource',
                        'view' => 'booking_panel',
                        'permission' => 'booking_panel.gestionar',
                        'methods' => ['POST'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . 'booking' . DIRECTORY_SEPARATOR . 'save_resource.php',
                    ],
                    [
                        'id' => 'delete_resource',
                        'view' => 'booking_panel',
                        'permission' => 'booking_panel.gestionar',
                        'methods' => ['POST'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . 'booking' . DIRECTORY_SEPARATOR . 'delete_resource.php',
                    ],
                    [
                        'id' => 'assign_resource',
                        'view' => 'booking_panel',
                        'permission' => 'booking_panel.gestionar',
                        'methods' => ['POST'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . 'booking' . DIRECTORY_SEPARATOR . 'assign_resource.php',
                    ],
                ],
                'mounts' => [
                    [
                        'id' => 'booking_dashboard',
                        'point' => 'dashboard.widgets',
                        'widget_id' => 'booking_dashboard',
                        'title' => 'Citas de Hoy',
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'mounts' . DIRECTORY_SEPARATOR . 'booking_dashboard.php',
                        'size' => 'normal',
                        'order' => 60,
                        'permission' => 'booking_panel.ver',
                    ],
                    [
                        'id' => 'booking_client_panel',
                        'point' => 'client.profile.panels',
                        'tab_id' => 'booking',
                        'title' => 'Historial de Citas',
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'mounts' . DIRECTORY_SEPARATOR . 'booking_client_panel.php',
                        'order' => 300,
                        'permission' => 'booking_panel.ver',
                    ],
                    [
                        'id' => 'booking_client_widget',
                        'point' => 'layout.widgets',
                        'title' => 'Reservas y Citas',
                        'scope' => 'client_profile',
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'mounts' . DIRECTORY_SEPARATOR . 'booking_client_panel.php',
                        'order' => 305,
                        'defaults' => [
                            'x' => 0,
                            'y' => 30,
                            'w' => 8,
                            'h' => 3,
                            'span_desktop' => 2,
                            'span_tablet' => 2,
                            'span_mobile' => 1,
                        ],
                        'constraints' => [
                            'minW' => 4,
                            'maxW' => 12,
                            'minH' => 1,
                            'maxH' => 24,
                        ],
                        'permission' => 'booking_panel.ver',
                    ],
                    [
                        'id' => 'booking_calendar_provider',
                        'point' => 'calendar.providers',
                        'title' => 'Proveedor calendario booking',
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'mounts' . DIRECTORY_SEPARATOR . 'booking_calendar_provider.php',
                        'order' => 200,
                        'permission' => 'booking_panel.ver',
                    ],
                ],
                'hooks' => [],
                'public_endpoints' => [
                    [
                        'id' => 'booking_form',
                        'title' => 'Formulario de reserva',
                        'file' => 'public/booking_form.php',
                        'methods' => ['GET', 'POST'],
                        'suggested_alias' => 'cita',
                        'iframe_enabled' => true,
                        'iframe_height' => 900,
                    ],
                ],
                'depends_on' => ['crm_core'],
                'suggests' => ['time_tracker', 'work_reports', 'wp_connector', 'servicios_recurrentes'],
                'conflicts_with' => [],
                'provides' => [],
                'consumes' => [],
                'integration_points' => [],
            ],
            'formularios' => [
                'slug' => 'formularios',
                'name' => 'Formularios',
                'description' => 'Constructor simple de formularios públicos con respuestas recibidas, publicación por enlace y vinculación automática con clientes o prospectos.',
                'version' => '1.0.0',
                'is_core' => true,
                'enabled_by_default' => true,
                'source' => 'core',
                'path' => $this->rootPath,
                'views' => [
                    [
                        'id' => 'formularios_submissions',
                        'title' => 'Formularios',
                        'menu' => true,
                        'order' => 57,
                        'icon' => 'file',
                        'parent_view' => '',
                        'permissions' => ['ver', 'crear', 'editar', 'eliminar', 'gestionar'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'formularios' . DIRECTORY_SEPARATOR . 'submissions.php',
                    ],
                    [
                        'id' => 'formularios_manage',
                        'title' => 'Formularios · Gestión',
                        'menu' => false,
                        'order' => 58,
                        'icon' => 'file',
                        'parent_view' => '',
                        'permissions' => ['ver', 'crear', 'editar', 'eliminar', 'gestionar'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'formularios' . DIRECTORY_SEPARATOR . 'manage.php',
                    ],
                    [
                        'id' => 'formularios_builder',
                        'title' => 'Formularios · Constructor',
                        'menu' => false,
                        'order' => 59,
                        'icon' => 'file',
                        'parent_view' => '',
                        'permissions' => ['ver', 'crear', 'editar', 'gestionar'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'formularios' . DIRECTORY_SEPARATOR . 'builder.php',
                    ],
                ],
                'actions' => [
                    [
                        'id' => 'save_form',
                        'view' => 'formularios_builder',
                        'permission' => 'formularios_builder.editar',
                        'methods' => ['POST'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . 'formularios' . DIRECTORY_SEPARATOR . 'save_form.php',
                    ],
                    [
                        'id' => 'delete_form',
                        'view' => 'formularios_manage',
                        'permission' => 'formularios_manage.eliminar',
                        'methods' => ['POST'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . 'formularios' . DIRECTORY_SEPARATOR . 'delete_form.php',
                    ],
                    [
                        'id' => 'update_form_meta',
                        'view' => 'formularios_manage',
                        'permission' => 'formularios_manage.editar',
                        'methods' => ['POST'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . 'formularios' . DIRECTORY_SEPARATOR . 'update_form_meta.php',
                    ],
                    [
                        'id' => 'save_public_link',
                        'view' => 'formularios_manage',
                        'permission' => 'formularios_manage.gestionar',
                        'methods' => ['POST'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . 'formularios' . DIRECTORY_SEPARATOR . 'save_public_link.php',
                    ],
                    [
                        'id' => 'send_public_link_email',
                        'view' => 'formularios_manage',
                        'permission' => 'formularios_manage.gestionar',
                        'methods' => ['POST'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . 'formularios' . DIRECTORY_SEPARATOR . 'send_public_link_email.php',
                    ],
                    [
                        'id' => 'delete_submission',
                        'view' => 'formularios_submissions',
                        'permission' => 'formularios_submissions.eliminar',
                        'methods' => ['POST'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . 'formularios' . DIRECTORY_SEPARATOR . 'delete_submission.php',
                    ],
                    [
                        'id' => 'update_submission_meta',
                        'view' => 'formularios_submissions',
                        'permission' => 'formularios_submissions.editar',
                        'methods' => ['POST'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . 'formularios' . DIRECTORY_SEPARATOR . 'update_submission_meta.php',
                    ],
                    [
                        'id' => 'generate_submission_pdf',
                        'view' => 'formularios_submissions',
                        'permission' => 'formularios_submissions.ver',
                        'methods' => ['POST'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . 'formularios' . DIRECTORY_SEPARATOR . 'generate_submission_pdf.php',
                    ],
                    [
                        'id' => 'save_submission_statuses',
                        'view' => 'formularios_submissions',
                        'permission' => 'formularios_submissions.gestionar',
                        'methods' => ['POST'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . 'formularios' . DIRECTORY_SEPARATOR . 'save_submission_statuses.php',
                    ],
                    [
                        'id' => 'submission_detail',
                        'view' => 'formularios_submissions',
                        'permission' => 'formularios_submissions.ver',
                        'methods' => ['GET'],
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . 'formularios' . DIRECTORY_SEPARATOR . 'submission_detail.php',
                    ],
                ],
                'mounts' => [
                    [
                        'id' => 'formularios_client_panel',
                        'point' => 'client.profile.panels',
                        'tab_id' => 'vista_general',
                        'title' => 'Formularios',
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'mounts' . DIRECTORY_SEPARATOR . 'formularios_client_panel.php',
                        'order' => 238,
                        'permission' => 'formularios_submissions.ver',
                    ],
                    [
                        'id' => 'formularios_prospect_panel',
                        'point' => 'prospect.profile.panels',
                        'tab_id' => 'vista_general',
                        'title' => 'Formularios',
                        'path' => $this->rootPath . DIRECTORY_SEPARATOR . 'mounts' . DIRECTORY_SEPARATOR . 'formularios_prospect_panel.php',
                        'order' => 238,
                        'permission' => 'formularios_submissions.ver',
                    ],
                ],
                'hooks' => [],
                'public_endpoints' => [
                    [
                        'id' => 'form',
                        'title' => 'Formulario público',
                        'file' => 'public/formularios_form.php',
                        'methods' => ['GET', 'POST'],
                        'suggested_alias' => 'formularios/form',
                        'iframe_enabled' => false,
                        'iframe_height' => 980,
                    ],
                ],
                'depends_on' => ['crm_core'],
                'suggests' => [],
                'conflicts_with' => [],
                'provides' => ['formularios.capability.public_forms'],
                'consumes' => ['crm_core.clients', 'crm_core.prospects'],
                'integration_points' => [],
            ],
        ];

        $fichadorPath = $this->rootPath . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Fichador';
        if (!is_dir($fichadorPath)) {
            return $core;
        }
        $fichadorManifest = json_decode((string) file_get_contents($fichadorPath . '/manifest.json'), true);
        if (!is_array($fichadorManifest)) {
            throw new \RuntimeException('No se puede cargar el manifiesto core de Fichador.');
        }
        $fichador = $this->normalizarManifestExterno($fichadorManifest, $fichadorPath);
        if ($fichador === null) {
            throw new \RuntimeException('El manifiesto core de Fichador no es válido.');
        }
        $fichador['is_core'] = true;
        $fichador['enabled_by_default'] = true;
        $fichador['source'] = 'core';
        foreach ($fichador['public_endpoints'] as &$endpoint) {
            $endpoint['file'] = 'src/Fichador/' . $endpoint['file'];
        }
        unset($endpoint);
        $core['fichador'] = $fichador;

        return $core;
    }

    public function actualizarModulosInstalados(): array
    {
        $this->sincronizar();
        $manifiestos = $this->obtenerManifiestos();
        $status = $this->obtenerEstados();

        try {
            $migrationOrder = $this->resolverOrdenMigracionModulosInstalados($manifiestos, $status);
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'error' => 'No se pudo resolver el orden de actualización modular: ' . $e->getMessage(),
            ];
        }

        $updated = [];
        foreach ($migrationOrder as $slug) {
            $manifest = $manifiestos[$slug];

            try {
                $this->ejecutarMigracionesModulo($slug, $manifest);
                $updated[] = (string) ($manifest['name'] ?? $slug);
            } catch (\Throwable $e) {
                return [
                    'ok' => false,
                    'error' => 'Error actualizando el módulo "' . $slug . '": ' . $e->getMessage(),
                ];
            }
        }

        if ($updated === []) {
            return ['ok' => true, 'message' => 'No hay módulos externos instalados para actualizar.'];
        }

        sort($updated, SORT_NATURAL | SORT_FLAG_CASE);
        return [
            'ok' => true,
            'message' => 'Migraciones de módulos ejecutadas: ' . implode(', ', $updated) . '.',
        ];
    }

    /**
     * @return array<int, string>
     */
    private function resolverOrdenMigracionModulosInstalados(array $manifiestos, array $status): array
    {
        $installed = [];
        foreach ($manifiestos as $slug => $manifest) {
            if (!is_array($manifest) || (bool) ($manifest['is_core'] ?? false)) {
                continue;
            }
            if ((bool) ($status[$slug]['installed'] ?? false)) {
                $installed[(string) $slug] = true;
            }
        }
        ksort($installed, SORT_STRING);

        $ordered = [];
        $visiting = [];
        $visited = [];
        $walk = function (string $slug) use (&$walk, &$ordered, &$visiting, &$visited, $installed, $manifiestos): void {
            if (isset($visited[$slug])) {
                return;
            }
            if (isset($visiting[$slug])) {
                throw new \RuntimeException('Dependencia circular detectada: ' . $slug . '.');
            }

            $manifest = $manifiestos[$slug] ?? null;
            if (!is_array($manifest)) {
                throw new \RuntimeException('Dependencia no encontrada en manifiestos: ' . $slug . '.');
            }

            $visiting[$slug] = true;
            foreach ($this->normalizarModuleSlugList($manifest['depends_on'] ?? []) as $dependencySlug) {
                $dependencyManifest = $manifiestos[$dependencySlug] ?? null;
                if (!is_array($dependencyManifest)) {
                    throw new \RuntimeException('Dependencia no encontrada en manifiestos: ' . $dependencySlug . '.');
                }
                if ((bool) ($dependencyManifest['is_core'] ?? false)) {
                    continue;
                }
                if (!isset($installed[$dependencySlug])) {
                    throw new \RuntimeException('Falta dependencia obligatoria instalada: ' . $dependencySlug . '.');
                }
                $walk($dependencySlug);
            }
            unset($visiting[$slug]);
            $visited[$slug] = true;
            $ordered[] = $slug;
        };

        foreach (array_keys($installed) as $slug) {
            $walk($slug);
        }

        return $ordered;
    }

    private function obtenerManifiestosExternos(): array
    {
        $manifiestos = [];
        foreach ($this->externalModulePaths as $basePath) {
            if (!is_dir($basePath)) {
                continue;
            }

            $dirs = scandir($basePath);
            if ($dirs === false) {
                continue;
            }

            foreach ($dirs as $dir) {
                // Las entradas ocultas no son modulos servibles, y una de ellas
                // se estaba sirviendo: `generarRutaBackupModuloZip()` deja el
                // backup de una actualizacion por ZIP como `.<slug>__backup_...`
                // DENTRO de este mismo directorio. `scandir()` lo devuelve antes
                // que la carpeta real y aqui gana la primera coincidencia del
                // slug, de modo que la sincronizacion posterior a la copia
                // registraba el modulo VIEJO -version, metadatos y una `path`
                // que se borra acto seguido- y las migraciones del update
                // recibian el manifiesto anterior.
                if (str_starts_with($dir, '.')) {
                    continue;
                }

                $modulePath = $basePath . DIRECTORY_SEPARATOR . $dir;
                if (!is_dir($modulePath)) {
                    continue;
                }

                $manifestPath = $modulePath . DIRECTORY_SEPARATOR . 'manifest.json';
                if (!is_file($manifestPath)) {
                    continue;
                }

                $raw = file_get_contents($manifestPath);
                if ($raw === false) {
                    continue;
                }

                $decoded = json_decode($raw, true);
                if (!is_array($decoded)) {
                    continue;
                }

                $manifest = $this->normalizarManifestExterno($decoded, $modulePath);
                if ($manifest === null) {
                    continue;
                }

                if (!isset($manifiestos[$manifest['slug']])) {
                    $manifiestos[$manifest['slug']] = $manifest;
                }
            }
        }

        return $manifiestos;
    }

    private function normalizarManifestExterno(array $decoded, string $modulePath): ?array
    {
        $slug = strtolower(trim((string) ($decoded['slug'] ?? '')));
        if (!preg_match(self::PATRON_IDENTIFICADOR, $slug)) {
            return null;
        }

        $name = trim((string) ($decoded['name'] ?? $slug));
        $description = trim((string) ($decoded['description'] ?? ''));
        $version = trim((string) ($decoded['version'] ?? '1.0.0'));
        $icon = $this->normalizarIconoModuloKey((string) ($decoded['icon'] ?? ''));
        $enabledByDefault = (bool) ($decoded['enabled_by_default'] ?? false);
        $installSql = $this->normalizarRutaScriptModulo((string) ($decoded['install_sql'] ?? ''), $modulePath);
        $uninstallSql = $this->normalizarRutaScriptModulo((string) ($decoded['uninstall_sql'] ?? ''), $modulePath);
        $installSqlMysql = $this->normalizarRutaScriptModulo((string) ($decoded['install_sql_mysql'] ?? ''), $modulePath);
        $installSqlSqlite = $this->normalizarRutaScriptModulo((string) ($decoded['install_sql_sqlite'] ?? ''), $modulePath);
        $uninstallSqlMysql = $this->normalizarRutaScriptModulo((string) ($decoded['uninstall_sql_mysql'] ?? ''), $modulePath);
        $uninstallSqlSqlite = $this->normalizarRutaScriptModulo((string) ($decoded['uninstall_sql_sqlite'] ?? ''), $modulePath);

        $viewsInput = is_array($decoded['views'] ?? null) ? $decoded['views'] : [];
        $views = [];

        foreach ($viewsInput as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $id = strtolower(trim((string) ($entry['id'] ?? '')));
            $title = trim((string) ($entry['title'] ?? $id));
            $file = trim((string) ($entry['file'] ?? ''));

            if (!preg_match(self::PATRON_IDENTIFICADOR, $id) || $file === '') {
                continue;
            }

            if (!array_key_exists('permissions', $entry) || !is_array($entry['permissions']) || count($entry['permissions']) === 0) {
                continue;
            }

            $viewPath = $modulePath . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . $file;
            $realViewPath = realpath($viewPath);
            $realModulePath = realpath($modulePath);
            if ($realViewPath === false || $realModulePath === false) {
                continue;
            }

            if (strpos($realViewPath, $realModulePath) !== 0 || !is_file($realViewPath)) {
                continue;
            }

            $views[] = [
                'id' => $id,
                'title' => $title !== '' ? $title : $id,
                'menu' => (bool) ($entry['menu'] ?? false),
                'order' => (int) ($entry['order'] ?? 999),
                'icon' => $this->normalizarIconoSidebarKey((string) ($entry['icon'] ?? '')),
                'parent_view' => strtolower(trim((string) ($entry['parent_view'] ?? ''))),
                'permissions' => $this->normalizarPermisos($entry['permissions']),
                'path' => $realViewPath,
            ];
        }

        if ($views === []) {
            return null;
        }

        $viewIds = [];
        foreach ($views as $view) {
            $viewId = (string) ($view['id'] ?? '');
            if ($viewId === '') {
                continue;
            }
            $viewIds[$viewId] = true;
        }
        foreach ($views as &$view) {
            $viewId = (string) ($view['id'] ?? '');
            $parentView = strtolower(trim((string) ($view['parent_view'] ?? '')));
            $view['parent_view'] = $parentView !== ''
                && $parentView !== $viewId
                && isset($viewIds[$parentView])
                ? $parentView
                : '';
        }
        unset($view);

        $actionsInput = is_array($decoded['actions'] ?? null) ? $decoded['actions'] : [];
        $actionsMap = [];
        foreach ($actionsInput as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $id = strtolower(trim((string) ($entry['id'] ?? '')));
            $view = strtolower(trim((string) ($entry['view'] ?? '')));
            $file = trim((string) ($entry['file'] ?? ''));
            $permission = strtolower(trim((string) ($entry['permission'] ?? '')));
            if (!preg_match(self::PATRON_IDENTIFICADOR, $id) || !isset($viewIds[$view]) || $file === '') {
                continue;
            }
            if (!preg_match(self::PATRON_CLAVE_PERMISO, $permission)) {
                continue;
            }

            $actionPath = $modulePath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . $file;
            $realActionPath = realpath($actionPath);
            $realModulePath = realpath($modulePath);
            if ($realActionPath === false || $realModulePath === false) {
                continue;
            }
            if (strpos($realActionPath, $realModulePath) !== 0 || !is_file($realActionPath)) {
                continue;
            }

            $methods = $this->normalizarMetodosHttp($entry['methods'] ?? self::METODOS_HTTP_ACCION_POR_DEFECTO);
            if ($methods === []) {
                continue;
            }

            $actionsMap[$view . '::' . $id] = [
                'id' => $id,
                'view' => $view,
                'permission' => $permission,
                'methods' => $methods,
                'path' => $realActionPath,
            ];
        }
        $actions = array_values($actionsMap);

        $mountsInput = is_array($decoded['mounts'] ?? null) ? $decoded['mounts'] : [];
        $mountsMap = [];
        foreach ($mountsInput as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $id = strtolower(trim((string) ($entry['id'] ?? '')));
            $point = $this->normalizarMountPoint((string) ($entry['point'] ?? ''));
            $file = trim((string) ($entry['file'] ?? ''));
            if (!preg_match(self::PATRON_IDENTIFICADOR, $id) || $point === '' || $file === '') {
                continue;
            }

            $mountPath = $modulePath . DIRECTORY_SEPARATOR . 'mounts' . DIRECTORY_SEPARATOR . $file;
            $realMountPath = realpath($mountPath);
            $realModulePath = realpath($modulePath);
            if ($realMountPath === false || $realModulePath === false) {
                continue;
            }
            if (strpos($realMountPath, $realModulePath) !== 0 || !is_file($realMountPath)) {
                continue;
            }

            $permission = strtolower(trim((string) ($entry['permission'] ?? '')));
            if ($permission !== '' && !preg_match(self::PATRON_CLAVE_PERMISO, $permission)) {
                continue;
            }

            $tabId = strtolower(trim((string) ($entry['tab_id'] ?? '')));
            if ($tabId !== '' && !preg_match(self::PATRON_IDENTIFICADOR, $tabId)) {
                continue;
            }

            $widgetId = strtolower(trim((string) ($entry['widget_id'] ?? '')));
            if ($widgetId !== '' && !preg_match(self::PATRON_IDENTIFICADOR, $widgetId)) {
                continue;
            }

            $size = strtolower(trim((string) ($entry['size'] ?? 'small')));
            if (!in_array($size, ['small', 'wide'], true)) {
                $size = 'small';
            }

            $mountsMap[$point . '::' . $id] = [
                'id' => $id,
                'point' => $point,
                'title' => trim((string) ($entry['title'] ?? $id)),
                'order' => (int) ($entry['order'] ?? 999),
                'permission' => $permission,
                'tab_id' => $tabId,
                'widget_id' => $widgetId,
                'size' => $size,
                'path' => $realMountPath,
            ];
        }
        $mounts = array_values($mountsMap);
        $hooks = $this->normalizarHooksDesdeManifest($decoded, $modulePath);
        $publicEndpoints = $this->normalizarPublicEndpoints($decoded, $modulePath);
        $dependsOn = $this->normalizarModuleSlugList($decoded['depends_on'] ?? []);
        $suggests = $this->normalizarModuleSlugList($decoded['suggests'] ?? []);
        $conflictsWith = $this->normalizarModuleSlugList($decoded['conflicts_with'] ?? []);
        $provides = $this->normalizarCapabilityList($decoded['provides'] ?? []);
        $consumes = $this->normalizarCapabilityList($decoded['consumes'] ?? []);
        $integrationPoints = $this->normalizarPuntosIntegracion($decoded, $modulePath, $viewIds);
        $staffMobile = $this->normalizarContratoStaffMobile($decoded, $modulePath, $viewIds);
        $portalMobile = $this->normalizarContratoPortalMobile($decoded, $modulePath);
        $companionApi = $this->normalizarContratoCompanionApi($decoded, $modulePath);
        $customFieldSurfaces = $this->normalizarSuperficiesCamposPersonalizados($decoded, $slug, $viewIds);
        $customFieldSections = $this->normalizarSeccionesCamposPersonalizados($decoded, $slug, $customFieldSurfaces);
        $customFields = $this->normalizarDefinicionesCamposPersonalizados($decoded, $slug, $customFieldSurfaces);

        $dependsOn = array_values(array_filter($dependsOn, static fn (string $dep): bool => $dep !== $slug));
        $suggests = array_values(array_filter($suggests, static fn (string $dep): bool => $dep !== $slug));
        $conflictsWith = array_values(array_filter($conflictsWith, static fn (string $dep): bool => $dep !== $slug));

        return [
            'slug' => $slug,
            'name' => $name !== '' ? $name : $slug,
            'description' => $description,
            'version' => $version,
            'icon' => $icon,
            'is_core' => false,
            'enabled_by_default' => $enabledByDefault,
            'source' => $this->detectarFuenteModuloExterno($modulePath),
            'path' => $modulePath,
            'views' => $views,
            'actions' => $actions,
            'mounts' => $mounts,
            'hooks' => $hooks,
            'public_endpoints' => $publicEndpoints,
            'install_sql' => $installSql,
            'uninstall_sql' => $uninstallSql,
            'install_sql_mysql' => $installSqlMysql,
            'install_sql_sqlite' => $installSqlSqlite,
            'uninstall_sql_mysql' => $uninstallSqlMysql,
            'uninstall_sql_sqlite' => $uninstallSqlSqlite,
            'depends_on' => $dependsOn,
            'suggests' => $suggests,
            'conflicts_with' => $conflictsWith,
            'provides' => $provides,
            'consumes' => $consumes,
            'integration_points' => $integrationPoints,
            'staff_mobile' => $staffMobile,
            'portal_mobile' => $portalMobile,
            'companion_api' => $companionApi,
            'custom_field_surfaces' => $customFieldSurfaces,
            'custom_field_sections' => $customFieldSections,
            'custom_fields' => $customFields,
        ];
    }

    /**
     * Contrato declarativo para agentes de escritorio autenticados por
     * credencial de dispositivo. No expone rutas PHP del módulo al cliente.
     *
     * @param array<string, mixed> $decoded
     * @return array<string, mixed>|null
     */
    private function normalizarContratoCompanionApi(array $decoded, string $modulePath): ?array
    {
        $entry = $decoded['companion_api'] ?? null;
        if (!is_array($entry) || (int) ($entry['version'] ?? 0) !== 1) {
            return null;
        }

        $adapter = trim((string) ($entry['adapter'] ?? ''));
        if ($adapter === '' || !preg_match('#^[A-Za-z0-9_./-]+\.php$#', $adapter) || str_contains($adapter, '..')) {
            return null;
        }
        $candidate = $modulePath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $adapter);
        $realCandidate = realpath($candidate);
        $realModulePath = realpath($modulePath);
        if ($realCandidate === false || $realModulePath === false || !is_file($realCandidate)
            || !str_starts_with($realCandidate, $realModulePath . DIRECTORY_SEPARATOR)) {
            return null;
        }

        $operations = [];
        foreach ((is_array($entry['operations'] ?? null) ? $entry['operations'] : []) as $operation) {
            if (!is_array($operation)) {
                continue;
            }
            $id = strtolower(trim((string) ($operation['id'] ?? '')));
            $methods = $this->normalizarMetodosHttp($operation['methods'] ?? []);
            if (preg_match('/^[a-z0-9_]+$/', $id) && $methods !== []) {
                $operations[$id] = ['id' => $id, 'methods' => $methods];
            }
        }
        if ($operations === []) {
            return null;
        }

        return [
            'version' => 1,
            'adapter' => $adapter,
            'adapter_path' => $realCandidate,
            'operations' => array_values($operations),
        ];
    }

    /**
     * Contrato declarativo que un módulo opcional puede exponer a la app staff.
     * No contiene paths ni código ejecutable: Flutter solo conoce renderizadores
     * nativos versionados y el core decide después si el usuario puede verlo.
     *
     * @param array<string, mixed> $decoded
     * @param array<string, bool> $viewIds
     * @return array<string, mixed>|null
     */
    private function normalizarContratoStaffMobile(array $decoded, string $modulePath, array $viewIds): ?array
    {
        $entry = $decoded['staff_mobile'] ?? null;
        if (!is_array($entry) || (int) ($entry['version'] ?? 0) !== 1) {
            return null;
        }

        $title = trim((string) ($entry['title'] ?? ''));
        $icon = strtolower(trim((string) ($entry['icon'] ?? '')));
        $permission = strtolower(trim((string) ($entry['permission'] ?? '')));
        $screenType = strtolower(trim((string) ($entry['screen_type'] ?? '')));
        if ($title === ''
            || !preg_match('/^[a-z0-9_]+$/', $icon)
            || !preg_match('/^[a-z0-9_]+\.[a-z0-9_]+$/', $permission)
            || !in_array($screenType, ['time_clock_v1', 'list_v1', 'form_v1', 'route_execution_v1', 'workshop_v1', 'vehicle_capture_v1', 'energy_contracts_v1'], true)) {
            return null;
        }

        [$viewId] = explode('.', $permission, 2);
        if (!isset($viewIds[$viewId])) {
            return null;
        }

        $adapter = trim((string) ($entry['adapter'] ?? ''));
        $adapterPath = null;
        if ($adapter !== '') {
            if (!preg_match('#^[A-Za-z0-9_./-]+\.php$#', $adapter) || str_contains($adapter, '..')) {
                return null;
            }
            $candidate = $modulePath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $adapter);
            $realCandidate = realpath($candidate);
            $realModulePath = realpath($modulePath);
            if ($realCandidate === false || $realModulePath === false || !is_file($realCandidate)
                || !str_starts_with($realCandidate, $realModulePath . DIRECTORY_SEPARATOR)) {
                return null;
            }
            $adapterPath = $realCandidate;
        }

        $capabilities = [];
        foreach ((is_array($entry['capabilities'] ?? null) ? $entry['capabilities'] : []) as $capability) {
            $capability = strtolower(trim((string) $capability));
            if (preg_match('/^[a-z0-9_]+$/', $capability)) {
                $capabilities[$capability] = true;
            }
        }

        $operations = [];
        foreach ((is_array($entry['operations'] ?? null) ? $entry['operations'] : []) as $operation) {
            if (!is_array($operation)) {
                continue;
            }
            $operationId = strtolower(trim((string) ($operation['id'] ?? '')));
            $operationPermission = strtolower(trim((string) ($operation['permission'] ?? '')));
            $methods = $this->normalizarMetodosHttp($operation['methods'] ?? []);
            if (!preg_match('/^[a-z0-9_]+$/', $operationId)
                || !preg_match('/^[a-z0-9_]+\.[a-z0-9_]+$/', $operationPermission)
                || $methods === []) {
                continue;
            }
            [$operationView] = explode('.', $operationPermission, 2);
            if (!isset($viewIds[$operationView])) {
                continue;
            }
            $operations[$operationId] = [
                'id' => $operationId,
                'permission' => $operationPermission,
                'methods' => $methods,
            ];
        }

        $ui = $this->normalizarUiStaffMobile($entry, $operations);
        if (in_array($screenType, ['list_v1', 'form_v1'], true) && $ui === null) {
            return null;
        }

        return [
            'version' => 1,
            'title' => $title,
            'icon' => $icon,
            'order' => max(0, min(9999, (int) ($entry['order'] ?? 999))),
            'permission' => $permission,
            'screen_type' => $screenType,
            'capabilities' => array_keys($capabilities),
            'adapter' => $adapter,
            'adapter_path' => $adapterPath,
            'operations' => array_values($operations),
            'ui' => $ui ?? [],
        ];
    }

    /** @return array<string, mixed>|null */
    private function normalizarContratoPortalMobile(array $decoded, string $modulePath): ?array
    {
        $entry = $decoded['portal_mobile'] ?? null;
        if (!is_array($entry) || (int) ($entry['version'] ?? 0) !== 1) {
            return null;
        }
        $adapter = trim((string) ($entry['adapter'] ?? ''));
        if (!preg_match('#^[A-Za-z0-9_./-]+\.php$#', $adapter) || str_contains($adapter, '..')) {
            return null;
        }
        $path = realpath($modulePath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $adapter));
        $root = realpath($modulePath);
        if ($path === false || $root === false || !is_file($path) || !str_starts_with($path, $root . DIRECTORY_SEPARATOR)) {
            return null;
        }
        $operations = [];
        foreach ((array) ($entry['operations'] ?? []) as $operation) {
            if (!is_array($operation)) continue;
            $id = strtolower(trim((string) ($operation['id'] ?? '')));
            $methods = $this->normalizarMetodosHttp($operation['methods'] ?? []);
            if (preg_match('/^[a-z0-9_]+$/', $id) && $methods !== []) {
                $operations[$id] = ['id' => $id, 'methods' => $methods];
            }
        }
        if ($operations === []) return null;
        return [
            'version' => 1,
            'title' => trim((string) ($entry['title'] ?? 'Módulo')),
            'icon' => strtolower(trim((string) ($entry['icon'] ?? 'extension'))),
            'adapter_path' => $path,
            'operations' => array_values($operations),
        ];
    }

    /**
     * Normaliza la declaracion visual cerrada de los renderers genericos.
     * Nunca acepta widgets, HTML, rutas ni nombres de clases enviados por un modulo.
     *
     * @param array<string, mixed> $entry
     * @param array<string, array<string, mixed>> $operations
     * @return array<string, mixed>|null
     */
    private function normalizarUiStaffMobile(array $entry, array $operations): ?array
    {
        $rawUi = $entry['ui'] ?? null;
        if ($rawUi === null) {
            return [];
        }
        if (!is_array($rawUi)) {
            return null;
        }

        $list = $this->normalizarListaUiStaffMobile($rawUi['list'] ?? null, $operations);
        $form = $this->normalizarFormularioUiStaffMobile($rawUi['form'] ?? null, $operations);
        if (($rawUi['list'] ?? null) !== null && $list === null) {
            return null;
        }
        if (($rawUi['form'] ?? null) !== null && $form === null) {
            return null;
        }
        return array_filter(['list' => $list, 'form' => $form], static fn ($value): bool => is_array($value));
    }

    /**
     * @param mixed $raw
     * @param array<string, array<string, mixed>> $operations
     * @return array<string, mixed>|null
     */
    private function normalizarListaUiStaffMobile(mixed $raw, array $operations): ?array
    {
        if ($raw === null) {
            return null;
        }
        if (!is_array($raw)) {
            return null;
        }
        $operation = strtolower(trim((string) ($raw['operation'] ?? '')));
        if (!$this->staffMobileOperationAllows($operations, $operation, ['GET'])) {
            return null;
        }
        $columns = [];
        foreach ((is_array($raw['columns'] ?? null) ? $raw['columns'] : []) as $column) {
            if (!is_array($column)) {
                continue;
            }
            $key = strtolower(trim((string) ($column['key'] ?? '')));
            $label = trim((string) ($column['label'] ?? $key));
            $type = strtolower(trim((string) ($column['type'] ?? 'text')));
            if (preg_match('/^[a-z][a-z0-9_]{0,50}$/', $key)
                && $label !== ''
                && mb_strlen($label) <= 120
                && in_array($type, ['text', 'number', 'date', 'currency', 'status', 'boolean'], true)) {
                $columns[] = ['key' => $key, 'label' => $label, 'type' => $type];
            }
            if (count($columns) >= 8) {
                break;
            }
        }
        if ($columns === []) {
            return null;
        }
        return [
            'operation' => $operation,
            'item_id' => $this->normalizarUiKey($raw['item_id'] ?? 'id'),
            'title_field' => $this->normalizarUiKey($raw['title_field'] ?? $columns[0]['key']),
            'subtitle_fields' => $this->normalizarUiKeys($raw['subtitle_fields'] ?? []),
            'empty_label' => mb_substr(trim((string) ($raw['empty_label'] ?? 'No hay registros.')), 0, 160),
            'columns' => $columns,
        ];
    }

    /**
     * @param mixed $raw
     * @param array<string, array<string, mixed>> $operations
     * @return array<string, mixed>|null
     */
    private function normalizarFormularioUiStaffMobile(mixed $raw, array $operations): ?array
    {
        if ($raw === null) {
            return null;
        }
        if (!is_array($raw)) {
            return null;
        }
        $operation = strtolower(trim((string) ($raw['save_operation'] ?? '')));
        if (!$this->staffMobileOperationAllows($operations, $operation, ['POST', 'PUT', 'PATCH'])) {
            return null;
        }
        $fields = [];
        foreach ((is_array($raw['fields'] ?? null) ? $raw['fields'] : []) as $field) {
            if (!is_array($field)) {
                continue;
            }
            $key = $this->normalizarUiKey($field['key'] ?? '');
            $label = trim((string) ($field['label'] ?? $key));
            $type = strtolower(trim((string) ($field['type'] ?? 'text')));
            if ($key === '' || $label === '' || mb_strlen($label) > 120
                || !in_array($type, ['text', 'multiline', 'number', 'currency', 'date', 'select', 'checkbox'], true)) {
                continue;
            }
            $options = [];
            foreach ((is_array($field['options'] ?? null) ? $field['options'] : []) as $option) {
                if (!is_array($option)) {
                    continue;
                }
                $value = trim((string) ($option['value'] ?? ''));
                $optionLabel = trim((string) ($option['label'] ?? $value));
                if ($value !== '' && $optionLabel !== '' && mb_strlen($value) <= 80 && mb_strlen($optionLabel) <= 120) {
                    $options[] = ['value' => $value, 'label' => $optionLabel];
                }
                if (count($options) >= 50) {
                    break;
                }
            }
            if ($type === 'select' && $options === []) {
                continue;
            }
            $fields[] = [
                'key' => $key,
                'label' => $label,
                'type' => $type,
                'required' => ($field['required'] ?? false) === true,
                'options' => $options,
            ];
            if (count($fields) >= 20) {
                break;
            }
        }
        if ($fields === []) {
            return null;
        }
        return [
            'save_operation' => $operation,
            'submit_label' => mb_substr(trim((string) ($raw['submit_label'] ?? 'Guardar')), 0, 80),
            'fields' => $fields,
        ];
    }

    /**
     * @param array<string, array<string, mixed>> $operations
     * @param array<int, string> $methods
     */
    private function staffMobileOperationAllows(array $operations, string $operation, array $methods): bool
    {
        if ($operation === '' || !isset($operations[$operation])) {
            return false;
        }
        return count(array_intersect($methods, (array) ($operations[$operation]['methods'] ?? []))) > 0;
    }

    private function normalizarUiKey(mixed $value): string
    {
        $value = strtolower(trim((string) $value));
        return preg_match('/^[a-z][a-z0-9_]{0,50}$/', $value) ? $value : '';
    }

    /**
     * @param mixed $values
     * @return array<int, string>
     */
    private function normalizarUiKeys(mixed $values): array
    {
        if (!is_array($values)) {
            return [];
        }
        $keys = [];
        foreach ($values as $value) {
            $key = $this->normalizarUiKey($value);
            if ($key !== '' && !in_array($key, $keys, true)) {
                $keys[] = $key;
            }
            if (count($keys) >= 3) {
                break;
            }
        }
        return $keys;
    }

    private function decodeJson(string $json): array
    {
        $decoded = json_decode($json, true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array<int, string>
     */
    private function resolverRutasModulosExternos(): array
    {
        $paths = [$this->modulesPath];
        $customPath = trim((string) app_env('MODULES_CUSTOM_PATH', ''));
        if ($customPath !== '') {
            $normalized = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $customPath);
            if (!preg_match('/^(?:[A-Za-z]:)?[\\\\\\/]/', $normalized)) {
                $normalized = $this->rootPath . DIRECTORY_SEPARATOR . ltrim($normalized, DIRECTORY_SEPARATOR);
            }
            $paths[] = rtrim($normalized, DIRECTORY_SEPARATOR);
        }

        $unique = [];
        foreach ($paths as $path) {
            $real = realpath($path);
            $finalPath = $real !== false ? $real : $path;
            $key = strtolower($finalPath);
            if (!isset($unique[$key])) {
                $unique[$key] = $finalPath;
            }
        }

        return array_values($unique);
    }

    private function resolverRutaInstalacionZip(): string
    {
        $customPath = trim((string) app_env('MODULES_CUSTOM_PATH', ''));
        if ($customPath !== '') {
            $normalized = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $customPath);
            if (!preg_match('/^(?:[A-Za-z]:)?[\\\\\\/]/', $normalized)) {
                $normalized = $this->rootPath . DIRECTORY_SEPARATOR . ltrim($normalized, DIRECTORY_SEPARATOR);
            }
            return rtrim($normalized, DIRECTORY_SEPARATOR);
        }

        return $this->modulesPath;
    }

    private function detectarFuenteModuloExterno(string $modulePath): string
    {
        $realModulePath = realpath($modulePath) ?: $modulePath;
        $realDefaultPath = realpath($this->modulesPath) ?: $this->modulesPath;
        $moduleLower = strtolower($realModulePath);
        $defaultLower = strtolower(rtrim($realDefaultPath, DIRECTORY_SEPARATOR));
        if ($moduleLower === $defaultLower || str_starts_with($moduleLower, $defaultLower . strtolower(DIRECTORY_SEPARATOR))) {
            return 'externo';
        }

        return 'tenant_custom';
    }

    /**
     * La imagen ya contiene únicamente los módulos publicados por la allowlist.
     * Si un manifiesto participa en el plan de instalación, queda autorizado
     * para el tenant actual. Los ZIP/Labs siguen siendo módulos del tenant.
     *
     * @param array<int, string> $slugs
     * @param array<string, array<string, mixed>> $manifiestos
     */
    private function validarPlanComercial(array $slugs, array $manifiestos): ?string
    {
        return null;
    }

    /**
     * LA CLAVE `custom_field_surfaces` DEL MANIFIESTO, Y POR QUE NO CALLA.
     *
     * El resto de este cargador descarta en SILENCIO: una vista sin
     * `permissions` desaparece -y con ella el modulo entero-, un `id` fuera de
     * criterio se cae, un `public_endpoints[].file` que no empieza por
     * `public/` se ignora. Ninguno deja rastro, y por eso hay claves como
     * `migrate_sql_mysql` o `billing` en manifiestos vivos que no hacen nada.
     *
     * Esta clave NO hereda ese defecto. El criterio lo aplica
     * `CustomFieldSurfaceRegistry::normalizeManifestKey()` -el MISMO que usa
     * `scripts/validate_module_manifests.php`, para que el validador no apruebe
     * lo que la aplicacion rechaza- y cada rechazo vuelve con su motivo, que se
     * escribe en el log del servidor. Un modulo que declare mal su superficie se
     * entera.
     *
     * @param array<string,mixed> $decoded
     * @param array<string,bool> $viewIds
     * @return array<int,array<string,mixed>>
     */
    private function normalizarSuperficiesCamposPersonalizados(array $decoded, string $slug, array $viewIds): array
    {
        if (!array_key_exists('custom_field_surfaces', $decoded)) {
            return [];
        }

        require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'CustomFields'
            . DIRECTORY_SEPARATOR . 'CustomFieldSurfaceRegistry.php';

        $result = \App\CustomFields\CustomFieldSurfaceRegistry::normalizeManifestKey(
            $decoded['custom_field_surfaces'],
            $slug,
            $viewIds
        );

        foreach ($result['errors'] as $error) {
            error_log(
                '[modulos] ' . $slug . ': ' . $error
                . ' La superficie NO aparecera en la zona de campos personalizados.'
            );
        }

        return $result['surfaces'];
    }

    /**
     * LAS CLAVES `custom_fields` Y `custom_field_sections` DEL MANIFIESTO.
     *
     * Es la fase 4 de campos personalizados: un modulo da de alta SUS
     * definiciones declarandolas, en vez de sembrarlas con INSERT crudo -que es
     * lo que hace hoy el unico precedente vivo,
     * `modules/energia/db/migrations/mysql/20260731_000024_*.sql`, saltandose de
     * paso las guardas del servicio- o de pagarse su propia tabla, que es lo que
     * hicieron los otros ocho.
     *
     * El criterio lo aplican `CustomFieldService::normalizeManifestDefinitions()`
     * y `::normalizeManifestSections()` -los MISMOS que usa
     * `scripts/validate_module_manifests.php`- y los motivos se escriben en el
     * log, como en `custom_field_surfaces`. Ninguna de las dos calla.
     *
     * @param array<string,mixed> $decoded
     * @param array<int,array<string,mixed>> $ownSurfaces superficies ya normalizadas
     * @return array<int,array<string,mixed>>
     */
    private function normalizarDefinicionesCamposPersonalizados(array $decoded, string $slug, array $ownSurfaces): array
    {
        if (!array_key_exists('custom_fields', $decoded)) {
            return [];
        }

        $this->cargarContratoCamposPersonalizados();
        $result = \App\CustomFields\CustomFieldService::normalizeManifestDefinitions(
            $decoded['custom_fields'],
            $slug,
            \App\CustomFields\CustomFieldSurfaceRegistry::manifestEntityTypeWhitelist($ownSurfaces)
        );

        foreach ($result['errors'] as $error) {
            error_log(
                '[modulos] ' . $slug . ': ' . $error
                . ' NINGUNA definicion declarada de este modulo se dara de alta hasta que el manifiesto sea valido.'
            );
        }

        return $result['definitions'];
    }

    /**
     * @param array<string,mixed> $decoded
     * @param array<int,array<string,mixed>> $ownSurfaces
     * @return array<int,array<string,mixed>>
     */
    private function normalizarSeccionesCamposPersonalizados(array $decoded, string $slug, array $ownSurfaces): array
    {
        if (!array_key_exists('custom_field_sections', $decoded)) {
            return [];
        }

        $this->cargarContratoCamposPersonalizados();
        $result = \App\CustomFields\CustomFieldService::normalizeManifestSections(
            $decoded['custom_field_sections'],
            $slug,
            \App\CustomFields\CustomFieldSurfaceRegistry::manifestEntityTypeWhitelist($ownSurfaces)
        );

        foreach ($result['errors'] as $error) {
            error_log(
                '[modulos] ' . $slug . ': ' . $error
                . ' La seccion NO recibira fila; sus campos se pintaran con la etiqueta derivada de la clave.'
            );
        }

        return $result['sections'];
    }

    /**
     * Las dos clases de campos por `require_once` explicito y no por autocarga:
     * este cargador se instancia tambien desde scripts que no arrancan Composer.
     */
    private function cargarContratoCamposPersonalizados(): void
    {
        $base = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'CustomFields' . DIRECTORY_SEPARATOR;
        require_once $base . 'CustomFieldSurfaceRegistry.php';
        require_once $base . 'CustomFieldService.php';
    }

    /**
     * DA DE ALTA LAS DEFINICIONES DECLARADAS POR LOS MODULOS INSTALADOS.
     *
     * ---------------------------------------------------------------------
     * POR QUE AQUI, EN LA SINCRONIZACION, Y NO EN `instalarModulo()`
     * ---------------------------------------------------------------------
     * Porque es donde ya se siembran las OTRAS filas que un manifiesto declara.
     * `instalarModulo()` no siembra los permisos del modulo: solo se los concede
     * al grupo que pulsa el boton. Las filas de `module_group_permissions` las
     * crea `sincronizarPermisosGrupo()`, aqui, RECONCILIANDO en cada llamada. Lo
     * mismo hacen los accesos, las exposiciones publicas y la jerarquia ERP.
     * Copiar esa forma no es simetria; es lo unico que cubre los tres caminos
     * medidos:
     *
     *   ZIP nuevo + boton Instalar  -> `instalarModulo()` termina llamando a
     *                                  `sincronizar(true)`. Cubierto.
     *   ZIP sobre un modulo YA instalado -> `instalarModuloDesdeZipPath()`
     *                                  rechaza pasar por `instalarModulo()` («El
     *                                  modulo ya esta instalado») y solo corre
     *                                  las migraciones. Un `custom_fields[]`
     *                                  nuevo en la version 2 NO llegaria nunca
     *                                  si el alta colgase de la instalacion.
     *   Alta por sincronizacion / fixture / restauracion -> cubierto.
     *
     * NO depende del barrido de dispatchers: esa purga es
     * `sincronizarDispatchersPublicos()`, hermana suya y ya cerrada a peticiones
     * web por `puedePurgarDispatchersPublicos()`. Este paso no escribe ni un
     * fichero, solo filas.
     *
     * ---------------------------------------------------------------------
     * COSTE
     * ---------------------------------------------------------------------
     * Cero mientras ningun manifiesto instalado declare la clave: se sale antes
     * de la primera consulta. Con declaraciones, dos SELECT acotados por
     * `entity_type`, un UPDATE acotado por `owner_module_slug` -el que reactiva
     * lo que una baja desactivo, y que normalmente no toca ninguna fila- y un
     * INSERT por definicion que falte. Es el perfil de
     * `sincronizarPermisosGrupo()`.
     *
     * @param array<string,array<string,mixed>> $manifiestos SOLO los instalados
     */
    private function sincronizarDefinicionesCamposPersonalizados(array $manifiestos): void
    {
        $definitions = [];
        $sections = [];
        foreach ($manifiestos as $manifest) {
            foreach ((array) ($manifest['custom_fields'] ?? []) as $definition) {
                if (is_array($definition) && ($definition['field_key'] ?? '') !== '') {
                    $definitions[] = $definition;
                }
            }
            foreach ((array) ($manifest['custom_field_sections'] ?? []) as $section) {
                if (is_array($section) && ($section['section_key'] ?? '') !== '') {
                    $sections[] = $section;
                }
            }
        }
        if ($definitions === [] && $sections === []) {
            return;
        }

        $this->cargarContratoCamposPersonalizados();

        try {
            // Las secciones PRIMERO: una definicion que nombra su seccion ya la
            // encuentra etiquetada, en vez de estrenarse con la etiqueta
            // derivada y corregirse en la siguiente vuelta.
            foreach (\App\CustomFields\CustomFieldService::planManifestSections($this->pdo, $sections) as $section) {
                $created = \App\CustomFields\CustomFieldService::upsertSection($this->pdo, $section);
                if (($created['ok'] ?? false) !== true) {
                    error_log(
                        '[modulos] ' . (string) ($section['owner_module_slug'] ?? '') . ': no se pudo declarar la seccion `'
                        . (string) ($section['section_key'] ?? '') . '` de `' . (string) ($section['entity_type'] ?? '')
                        . '`: ' . (string) ($created['error'] ?? 'motivo desconocido')
                    );
                }
            }

            /*
             * REINSTALAR RECUPERA LO QUE LA BAJA APAGO.
             *
             * Va ANTES del plan a proposito: `planManifestDefinitions()` ve una
             * definicion desactivada como `present` -la fila existe y es suya-,
             * asi que no la reencenderia nunca. La regla de la fase 4 no se
             * relaja para conseguirlo: esto no mira lo que el manifiesto
             * declara, mira la marca `deactivated_by_uninstall` que puso
             * `desinstalarModulo()` en el modo «conservar datos». Un campo que
             * apago una persona a mano no lleva esa marca y no se toca.
             *
             * Se acota a los modulos INSTALADOS que declaran campos, que es
             * exactamente el conjunto que llega a esta funcion.
             */
            $duenos = [];
            foreach ($definitions as $definition) {
                $dueno = strtolower(trim((string) ($definition['owner_module_slug'] ?? '')));
                if ($dueno !== '') {
                    $duenos[$dueno] = $dueno;
                }
            }
            if ($duenos !== []) {
                $reactivadas = \App\CustomFields\CustomFieldService::reactivateDefinitionsOwnedByModule($this->pdo, array_values($duenos));
                if ((int) ($reactivadas['definitions_reactivated'] ?? 0) > 0) {
                    error_log(
                        '[modulos] campos personalizados: se reactivaron '
                        . (int) $reactivadas['definitions_reactivated']
                        . ' definiciones que una baja habia desactivado.'
                    );
                }
            }

            $plan = \App\CustomFields\CustomFieldService::planManifestDefinitions($this->pdo, $definitions);
            foreach ($plan['conflicts'] as $conflict) {
                error_log('[modulos] campos personalizados: ' . $conflict);
            }
            foreach ($plan['missing'] as $definition) {
                // Por `upsertDefinition()` y no por INSERT: es quien rechaza la
                // identidad que el core gestiona en columna nativa. Sin este
                // paso `energia` seguiria sembrando `iban_cliente`,
                // `nacionalidad` y `tipo_documento_identidad`, tres campos que
                // se pintan, se rellenan y cuyo valor NUNCA se escribe.
                $saved = \App\CustomFields\CustomFieldService::upsertDefinition($this->pdo, $definition);
                if (($saved['ok'] ?? false) !== true) {
                    error_log(
                        '[modulos] ' . (string) ($definition['owner_module_slug'] ?? '') . ': la definicion `'
                        . (string) ($definition['field_key'] ?? '') . '` de `' . (string) ($definition['entity_type'] ?? '')
                        . '` NO se dio de alta: ' . (string) ($saved['error'] ?? 'motivo desconocido')
                    );
                }
            }
        } catch (\Throwable $e) {
            // `\Throwable` CON barra. Este fichero declara
            // `namespace App\Modulos;` y NO importa `Throwable`, asi que una
            // captura sin barra se resuelve a `App\Modulos\Throwable`, clase que
            // no existe en ningun sitio del repositorio: la captura no atrapa
            // nada y la excepcion sigue subiendo como si no hubiera `catch`.
            //
            // Cuando se escribio este comentario habia TRECE capturas asi
            // (decia «catorce»; el recuento real eran trece). Ya no queda
            // ninguna: se repararon todas, y `tests/namespaced_catch_resolution_test.php`
            // impide que vuelvan.
            //
            // Sin la migracion 20260428_000027 no hay tablas de campos. Que el
            // CRM entero deje de sincronizar por eso seria mucho peor que
            // quedarse sin las definiciones declaradas.
            error_log('sincronizarDefinicionesCamposPersonalizados: ' . $e->getMessage());
        }
    }

    private function normalizarPublicEndpoints(array $decoded, string $modulePath): array
    {
        $moduleSlug = strtolower(trim((string) ($decoded['slug'] ?? '')));
        $declared = is_array($decoded['public_endpoints'] ?? null) ? $decoded['public_endpoints'] : [];
        $map = [];

        foreach ($declared as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $id = strtolower(trim((string) ($entry['id'] ?? '')));
            if (!preg_match('/^[a-z0-9_]+$/', $id)) {
                continue;
            }

            $file = trim((string) ($entry['file'] ?? ''));
            if ($file === '') {
                continue;
            }

            $relativeFile = str_replace('\\', '/', $file);
            $relativeFile = ltrim($relativeFile, '/');
            if (!str_starts_with($relativeFile, 'public/')) {
                continue;
            }

            $realModulePath = realpath($modulePath);
            if ($realModulePath === false) {
                continue;
            }
            $candidate = $modulePath . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativeFile);
            $candidateRealPath = realpath($candidate);
            if ($candidateRealPath === false || !is_file($candidateRealPath)) {
                continue;
            }
            if (strpos($candidateRealPath, $realModulePath) !== 0) {
                continue;
            }

            $methods = $this->normalizarMetodosHttp($entry['methods'] ?? ['GET']);
            if ($methods === []) {
                $methods = ['GET'];
            }

            $suggestedAlias = $this->normalizarAliasPath((string) ($entry['suggested_alias'] ?? ''));
            if ($suggestedAlias === '') {
                $suggestedAlias = $this->normalizarAliasPath($moduleSlug . '-' . pathinfo($relativeFile, PATHINFO_FILENAME));
            }

            $map[$id] = [
                'id' => $id,
                'title' => trim((string) ($entry['title'] ?? $id)),
                'file' => $relativeFile,
                'methods' => $methods,
                'suggested_alias' => $suggestedAlias,
                'iframe_enabled' => isset($entry['iframe_enabled']) ? (bool) $entry['iframe_enabled'] : true,
                'iframe_height' => max(280, (int) ($entry['iframe_height'] ?? 820)),
            ];
        }

        return array_values($map);
    }

    private function obtenerPublicEndpointsDeManifest(array $manifest): array
    {
        $endpoints = is_array($manifest['public_endpoints'] ?? null) ? $manifest['public_endpoints'] : [];
        $result = [];
        foreach ($endpoints as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $id = strtolower(trim((string) ($entry['id'] ?? '')));
            $file = trim((string) ($entry['file'] ?? ''));
            if (!preg_match(self::PATRON_IDENTIFICADOR, $id) || $file === '') {
                continue;
            }

            $methods = is_array($entry['methods'] ?? null) ? $entry['methods'] : ['GET'];
            $methods = array_values(array_unique(array_filter(array_map(static fn ($v) => strtoupper(trim((string) $v)), $methods))));
            if ($methods === []) {
                $methods = ['GET'];
            }

            $result[] = [
                'id' => $id,
                'title' => (string) ($entry['title'] ?? $id),
                'file' => str_replace('\\', '/', $file),
                'methods' => $methods,
                'suggested_alias' => $this->normalizarAliasPath((string) ($entry['suggested_alias'] ?? '')),
                'iframe_enabled' => isset($entry['iframe_enabled']) ? (bool) $entry['iframe_enabled'] : true,
                'iframe_height' => max(280, (int) ($entry['iframe_height'] ?? 820)),
            ];
        }

        return $result;
    }

    private function normalizarAliasPath(string $aliasPath): string
    {
        $aliasPath = strtolower(trim($aliasPath));
        $aliasPath = str_replace('\\', '/', $aliasPath);
        $aliasPath = trim($aliasPath, '/');
        $aliasPath = preg_replace('#/+#', '/', $aliasPath) ?? '';
        return $aliasPath;
    }

    private function esAliasValido(string $aliasPath): bool
    {
        return preg_match('/^[a-z0-9][a-z0-9\-]*(?:\/[a-z0-9][a-z0-9\-]*)*$/', $aliasPath) === 1;
    }

    private function esAliasReservado(string $aliasPath): bool
    {
        $reserved = [
            'index.php',
            'router.php',
            'login.php',
            'login',
            'logout.php',
            'portal.php',
            'portal',
            'recuperar',
            'reset',
            'install.php',
            'actions',
            'assets',
            'uploads',
            'modules',
            'themes',
            'vendor',
            'src',
            'views',
            'db',
            'api',
            'admin',
        ];

        $firstSegment = strtolower((string) strtok($aliasPath, '/'));
        return in_array($firstSegment, $reserved, true);
    }

    private function obtenerModuloPorSlug(string $slug): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT slug, is_core, installed, enabled, metadata
            FROM modules
            WHERE slug = :slug
            LIMIT 1
        ');
        $stmt->execute([':slug' => $slug]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        $row['is_core'] = (int) ($row['is_core'] ?? 0) === 1;
        $row['installed'] = (int) ($row['installed'] ?? 0) === 1;
        $row['enabled'] = (int) ($row['enabled'] ?? 0) === 1;
        $row['metadata'] = $this->decodeJson((string) ($row['metadata'] ?? '{}'));
        return $row;
    }

    private function normalizarRutaScriptModulo(string $relativePath, string $modulePath): ?string
    {
        $relativePath = trim($relativePath);
        if ($relativePath === '') {
            return null;
        }
        $moduleRealPath = realpath($modulePath);
        if ($moduleRealPath === false) {
            return null;
        }
        $candidate = $modulePath . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativePath);
        $candidateRealPath = realpath($candidate);
        if ($candidateRealPath === false || !is_file($candidateRealPath)) {
            return null;
        }
        if (strpos($candidateRealPath, $moduleRealPath) !== 0) {
            return null;
        }
        return $candidateRealPath;
    }

    private function resolverRutaScriptPorDriver(array $manifest, string $kind): ?string
    {
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $preferred = null;
        if ($kind === 'install') {
            $preferred = $driver === 'sqlite'
                ? ($manifest['install_sql_sqlite'] ?? null)
                : ($manifest['install_sql_mysql'] ?? null);
            $preferred = is_string($preferred) && $preferred !== '' ? $preferred : ($manifest['install_sql'] ?? null);
        } else {
            $preferred = $driver === 'sqlite'
                ? ($manifest['uninstall_sql_sqlite'] ?? null)
                : ($manifest['uninstall_sql_mysql'] ?? null);
            $preferred = is_string($preferred) && $preferred !== '' ? $preferred : ($manifest['uninstall_sql'] ?? null);
        }

        if (!is_string($preferred) || trim($preferred) === '') {
            return null;
        }

        // Los manifiestos internos ya normalizan estas rutas a absolutas. La
        // segunda rama mantiene compatibilidad para llamados directos con un
        // manifiesto crudo (por ejemplo, herramientas de instalación).
        if (is_file($preferred)) {
            return $preferred;
        }
        return $this->normalizarRutaScriptModulo($preferred, (string) ($manifest['path'] ?? ''));
    }

    private function ejecutarScriptModulo(array $manifest, string $kind, bool $strict = false): void
    {
        $scriptPath = $this->resolverRutaScriptPorDriver($manifest, $kind);
        if (!is_string($scriptPath) || $scriptPath === '' || !is_file($scriptPath)) {
            if ($strict) {
                $moduleSlug = (string) ($manifest['slug'] ?? 'desconocido');
                throw new \RuntimeException("No existe script {$kind} para módulo {$moduleSlug} en este driver.");
            }
            return;
        }

        $sql = (string) file_get_contents($scriptPath);
        if (trim($sql) === '') {
            if ($strict) {
                $moduleSlug = (string) ($manifest['slug'] ?? 'desconocido');
                throw new \RuntimeException("El script {$kind} del módulo {$moduleSlug} está vacío.");
            }
            return;
        }

        foreach ($this->segmentarSentenciasSql($sql) as $statement) {
            $this->pdo->exec($statement);
        }
    }

    private function ejecutarMigracionesModulo(string $moduleSlug, array $manifest): void
    {
        $modulePath = (string) ($manifest['path'] ?? '');
        if ($modulePath === '' || !is_dir($modulePath)) {
            return;
        }

        $this->asegurarTablaMigracionesModulo();
        $this->asegurarColumnasMigracionesModulo();
        // Las migraciones fallidas se vuelven a intentar antes de avanzar. Así se
        // recuperan instalaciones parcialmente aplicadas sin saltarse ninguna.
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $driverDir = $driver === 'sqlite' ? 'sqlite' : 'mysql';
        $migrationsDir = $modulePath . DIRECTORY_SEPARATOR . 'db' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . $driverDir;
        if (!is_dir($migrationsDir)) {
            return;
        }

        $files = glob($migrationsDir . DIRECTORY_SEPARATOR . '*.sql') ?: [];
        sort($files, SORT_STRING);
        if ($files === []) {
            return;
        }

        $stmtSelect = $this->pdo->prepare("SELECT status FROM module_schema_migrations WHERE module_slug = :slug AND filename = :filename LIMIT 1");
        $migrationUpsertSql = $driver === 'sqlite'
            ? '
                INSERT INTO module_schema_migrations (module_slug, filename, checksum, status, error_message, executed_at, last_attempted_at)
                VALUES (:slug, :filename, :checksum, :status, :error_message, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                ON CONFLICT(module_slug, filename) DO UPDATE SET
                    checksum = excluded.checksum,
                    status = excluded.status,
                    error_message = excluded.error_message,
                    last_attempted_at = CURRENT_TIMESTAMP
            '
            : '
                INSERT INTO module_schema_migrations (module_slug, filename, checksum, status, error_message, executed_at, last_attempted_at)
                VALUES (:slug, :filename, :checksum, :status, :error_message, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                ON DUPLICATE KEY UPDATE
                    checksum = VALUES(checksum),
                    status = VALUES(status),
                    error_message = VALUES(error_message),
                    last_attempted_at = CURRENT_TIMESTAMP
            ';
        $stmtInsert = $this->pdo->prepare($migrationUpsertSql);

        foreach ($files as $filePath) {
            $filename = basename((string) $filePath);
            $stmtSelect->execute([
                ':slug' => $moduleSlug,
                ':filename' => $filename,
            ]);
            $existingStatus = strtolower(trim((string) ($stmtSelect->fetchColumn() ?: '')));
            if ($existingStatus === 'applied') {
                continue;
            }

            $sql = (string) file_get_contents($filePath);
            $checksum = hash('sha256', $sql);
            try {
                $inTx = false;
                if (!$this->pdo->inTransaction()) {
                    $this->pdo->beginTransaction();
                    $inTx = true;
                }
                if (trim($sql) !== '') {
                    foreach ($this->segmentarSentenciasSql($sql) as $statement) {
                        try {
                            $this->pdo->exec($statement);
                        } catch (\Throwable $e) {
                            if ($this->esErrorMigracionModuloIgnorable($e)) {
                                continue;
                            }
                            throw $e;
                        }
                    }
                }
                $stmtInsert->execute([
                    ':slug' => $moduleSlug,
                    ':filename' => $filename,
                    ':checksum' => $checksum,
                    ':status' => 'applied',
                    ':error_message' => null,
                ]);
                if ($inTx && $this->pdo->inTransaction()) {
                    $this->pdo->commit();
                }
            } catch (\Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                $stmtInsert->execute([
                    ':slug' => $moduleSlug,
                    ':filename' => $filename,
                    ':checksum' => $checksum,
                    ':status' => 'failed',
                    ':error_message' => mb_substr(trim($e->getMessage()), 0, 2000, 'UTF-8'),
                ]);
                error_log('[GestorModulos] Failed migration ' . $moduleSlug . '/' . $filename . ': ' . $e->getMessage());
                throw new \RuntimeException('No se pudo aplicar la migración ' . $filename . ': ' . $e->getMessage(), 0, $e);
            }
        }
    }

    private function asegurarTablaMigracionesModulo(): void
    {
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $this->pdo->exec("
                CREATE TABLE IF NOT EXISTS module_schema_migrations (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    module_slug TEXT NOT NULL,
                    filename TEXT NOT NULL,
                    checksum TEXT NULL,
                    status TEXT NOT NULL DEFAULT 'applied',
                    error_message TEXT NULL,
                    executed_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    last_attempted_at TEXT NULL,
                    UNIQUE (module_slug, filename)
                )
            ");
            return;
        }

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS module_schema_migrations (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                module_slug VARCHAR(120) NOT NULL,
                filename VARCHAR(255) NOT NULL,
                checksum VARCHAR(64) NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'applied',
                error_message TEXT NULL,
                executed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                last_attempted_at DATETIME NULL,
                UNIQUE KEY uq_module_schema_migration (module_slug, filename)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    private function asegurarColumnasMigracionesModulo(): void
    {
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $cols = $this->pdo->query('PRAGMA table_info(module_schema_migrations)')->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $names = [];
            foreach ($cols as $c) {
                $n = trim((string) ($c['name'] ?? ''));
                if ($n !== '') {
                    $names[$n] = true;
                }
            }
            if (!isset($names['status'])) $this->pdo->exec("ALTER TABLE module_schema_migrations ADD COLUMN status TEXT NOT NULL DEFAULT 'applied'");
            if (!isset($names['error_message'])) $this->pdo->exec('ALTER TABLE module_schema_migrations ADD COLUMN error_message TEXT NULL');
            if (!isset($names['last_attempted_at'])) $this->pdo->exec('ALTER TABLE module_schema_migrations ADD COLUMN last_attempted_at TEXT NULL');
            return;
        }
        $cols = $this->pdo->query('SHOW COLUMNS FROM module_schema_migrations')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $names = [];
        foreach ($cols as $c) {
            $n = trim((string) ($c['Field'] ?? ''));
            if ($n !== '') {
                $names[$n] = true;
            }
        }
        if (!isset($names['status'])) $this->pdo->exec("ALTER TABLE module_schema_migrations ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'applied'");
        if (!isset($names['error_message'])) $this->pdo->exec('ALTER TABLE module_schema_migrations ADD COLUMN error_message TEXT NULL');
        if (!isset($names['last_attempted_at'])) $this->pdo->exec('ALTER TABLE module_schema_migrations ADD COLUMN last_attempted_at DATETIME NULL');
    }

    private function tieneMigracionesModuloFallidas(string $moduleSlug): bool
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM module_schema_migrations WHERE module_slug = :slug AND status = 'failed'");
        $stmt->execute([':slug' => $moduleSlug]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private function limpiarRegistroMigracionesModulo(string $moduleSlug): void
    {
        $this->asegurarTablaMigracionesModulo();
        $stmt = $this->pdo->prepare('DELETE FROM module_schema_migrations WHERE module_slug = :slug');
        $stmt->execute([':slug' => $moduleSlug]);
    }

    private function esErrorMigracionModuloIgnorable(\Throwable $e): bool
    {
        $message = strtolower($e->getMessage());
        if (str_contains($message, 'duplicate column') || str_contains($message, 'duplicate column name')) {
            return true;
        }
        if (preg_match('/\b1060\b/', $message) === 1) {
            return true;
        }
        if (str_contains($message, 'duplicate key name') || preg_match('/\b1061\b/', $message) === 1) {
            return true;
        }
        if (str_contains($message, 'duplicate foreign key constraint') || preg_match('/\b1826\b/', $message) === 1) {
            return true;
        }
        if (str_contains($message, 'duplicate key on write or update') && preg_match('/\b121\b/', $message) === 1) {
            return true;
        }
        return false;
    }

    private function segmentarSentenciasSql(string $sql): array
    {
        $lines = preg_split('/\R/u', $sql) ?: [];
        $clean = [];
        foreach ($lines as $line) {
            $trimmed = ltrim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '--') || str_starts_with($trimmed, '#')) {
                continue;
            }
            if (preg_match('/^\/\*!/u', $trimmed) === 1) {
                continue;
            }
            $clean[] = $line;
        }

        $joined = implode("\n", $clean);
        $parts = array_map('trim', explode(';', $joined));
        $statements = [];
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            $statements[] = $part;
        }
        return $statements;
    }

    private function sincronizarAccesosGrupo(array $moduleSlugs): void
    {
        if ($moduleSlugs === []) {
            return;
        }

        $groupsStmt = $this->pdo->query('SELECT id, name FROM groups');
        $groups = $groupsStmt->fetchAll(PDO::FETCH_ASSOC);
        if ($groups === []) {
            return;
        }

        $groupIds = array_values(array_filter(array_map(
            static fn(array $group): int => (int) ($group['id'] ?? 0),
            $groups
        ), static fn(int $groupId): bool => $groupId > 0));
        if ($groupIds === []) {
            return;
        }

        $modulePlaceholders = implode(',', array_fill(0, count($moduleSlugs), '?'));
        $groupPlaceholders = implode(',', array_fill(0, count($groupIds), '?'));
        $existingStmt = $this->pdo->prepare("\n            SELECT module_slug, group_id\n            FROM module_group_access\n            WHERE module_slug IN ({$modulePlaceholders})\n              AND group_id IN ({$groupPlaceholders})\n        ");
        $existingStmt->execute(array_merge($moduleSlugs, $groupIds));
        $existing = [];
        foreach ($existingStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $existing[strtolower(trim((string) ($row['module_slug'] ?? ''))) . ':' . (int) ($row['group_id'] ?? 0)] = true;
        }

        $protectedAdminGroups = array_fill_keys($this->obtenerIdsGruposAdministradoresProtegidos(), true);

        $insert = $this->pdo->prepare('
            INSERT INTO module_group_access (module_slug, group_id, can_access, created_at, updated_at)
            VALUES (:module_slug, :group_id, :can_access, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ');

        foreach ($moduleSlugs as $slug) {
            foreach ($groups as $group) {
                $groupId = (int) ($group['id'] ?? 0);
                $defaultAccess = isset($protectedAdminGroups[$groupId]) || $slug === 'crm_core';
                $existingKey = strtolower(trim($slug)) . ':' . $groupId;
                if (isset($existing[$existingKey])) {
                    continue;
                }

                $insert->execute([
                    ':module_slug' => $slug,
                    ':group_id' => $groupId,
                    ':can_access' => $defaultAccess ? 1 : 0,
                ]);
            }
        }
    }

    private function sincronizarPermisosGrupo(array $manifiestos): void
    {
        if ($manifiestos === []) {
            return;
        }

        $groupsStmt = $this->pdo->query('SELECT id, name FROM groups');
        $groups = $groupsStmt->fetchAll(PDO::FETCH_ASSOC);
        if ($groups === []) {
            return;
        }

        $groupIds = array_values(array_filter(array_map(
            static fn(array $group): int => (int) ($group['id'] ?? 0),
            $groups
        ), static fn(int $groupId): bool => $groupId > 0));
        if ($groupIds === []) {
            return;
        }

        $moduleSlugs = array_values(array_keys($manifiestos));
        $modulePlaceholders = implode(',', array_fill(0, count($moduleSlugs), '?'));
        $groupPlaceholders = implode(',', array_fill(0, count($groupIds), '?'));
        $existingStmt = $this->pdo->prepare("\n            SELECT module_slug, group_id, permission_key\n            FROM module_group_permissions\n            WHERE module_slug IN ({$modulePlaceholders})\n              AND group_id IN ({$groupPlaceholders})\n        ");
        $existingStmt->execute(array_merge($moduleSlugs, $groupIds));
        $existing = [];
        foreach ($existingStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $key = strtolower(trim((string) ($row['module_slug'] ?? '')))
                . ':' . (int) ($row['group_id'] ?? 0)
                . ':' . strtolower(trim((string) ($row['permission_key'] ?? '')));
            $existing[$key] = true;
        }

        $protectedAdminGroups = array_fill_keys($this->obtenerIdsGruposAdministradoresProtegidos(), true);
        $insert = $this->pdo->prepare('
            INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
            VALUES (:module_slug, :group_id, :permission_key, :is_allowed, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ');

        foreach ($manifiestos as $slug => $manifest) {
            $keys = $this->obtenerPermissionKeysDeManifest($manifest);

            foreach ($groups as $group) {
                $groupId = (int) ($group['id'] ?? 0);
                foreach ($keys as $key) {
                    $defaultAllowed = (isset($protectedAdminGroups[$groupId]) || $key === 'perfil.ver') ? 1 : 0;
                    $existingKey = strtolower(trim($slug)) . ':' . $groupId . ':' . strtolower(trim($key));
                    if (isset($existing[$existingKey])) {
                        continue;
                    }

                    $insert->execute([
                        ':module_slug' => $slug,
                        ':group_id' => $groupId,
                        ':permission_key' => $key,
                        ':is_allowed' => $defaultAllowed,
                    ]);
                }
            }
        }
    }

    /**
     * Recupera grupos creados antes del sistema de plantillas que nunca
     * recibieron ninguna fila de permisos. Los grupos con filas explícitas,
     * aunque todas estén denegadas, se respetan como configuración deliberada.
     */
    private function reconciliarGruposLegacyDesdeUsuarios(): void
    {
        $sourceStmt = $this->pdo->query("SELECT id FROM groups WHERE LOWER(name) = 'usuarios' ORDER BY id ASC LIMIT 1");
        $sourceGroupId = (int) ($sourceStmt ? ($sourceStmt->fetchColumn() ?: 0) : 0);
        if ($sourceGroupId <= 0) {
            return;
        }

        $legacyStmt = $this->pdo->prepare('
            SELECT g.id, g.name
            FROM groups g
            LEFT JOIN module_group_permissions p ON p.group_id = g.id
            WHERE g.id <> :source_group_id
              AND p.group_id IS NULL
            ORDER BY g.id ASC
        ');
        $legacyStmt->execute([':source_group_id' => $sourceGroupId]);
        $legacyGroupIds = [];
        foreach ($legacyStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $groupName = strtolower(trim((string) ($row['name'] ?? '')));
            if (in_array($groupName, ['administrador', 'admin', 'administrator', 'usuarios', 'clientes'], true)) {
                continue;
            }
            $legacyGroupId = (int) ($row['id'] ?? 0);
            if ($legacyGroupId > 0) {
                $legacyGroupIds[] = $legacyGroupId;
            }
        }
        if ($legacyGroupIds === []) {
            return;
        }

        $transactionStarted = false;
        try {
            $transactionStarted = !$this->pdo->inTransaction() && $this->pdo->beginTransaction();
            foreach ($legacyGroupIds as $legacyGroupId) {
                $result = $this->copiarConfiguracionAccesoGrupo($sourceGroupId, $legacyGroupId);
                if (($result['ok'] ?? false) !== true) {
                    continue;
                }
            }
            if ($transactionStarted && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        } catch (\Throwable $e) {
            // EL DE MAYOR ALCANCE: corre dentro de `sincronizar()` (:306), que
            // se ejecuta en casi toda peticion autenticada. Con la captura
            // muerta una excepcion aqui era un 500 EN CUALQUIER PANTALLA y
            // cortaba en seco los pasos :307-:314 (permisos, campos, reparacion
            // del grupo Usuarios, del Administrador y baselines). Reparada, la
            // reconciliacion de grupos legacy se revierte y se registra, y la
            // sincronizacion sigue: es trabajo oportunista, no un requisito
            // para pintar la pagina.
            $this->cerrarTransaccionDePermisosFallida($transactionStarted, $e, 'reconciliarGruposLegacyDesdeUsuarios');
            error_log('[GestorModulos] No se pudieron reconciliar grupos legacy: ' . $e->getMessage());
        }
    }

    /**
     * Repara el grupo stock Usuarios cuando conserva filas de permisos pero
     * sin acceso real al CRM. Esto cubre instalaciones antiguas en las que el
     * grupo no estaba vacío a nivel de filas, aunque sí inutilizado. La
     * comprobación exige acceso al núcleo y dashboard.ver porque perfil.ver
     * puede existir por defecto incluso en un grupo que no puede entrar.
     */
    private function repararGrupoUsuariosStockSiEstaDaniado(): void
    {
        $sourceStmt = $this->pdo->query("SELECT id FROM groups WHERE LOWER(name) = 'usuarios' ORDER BY id ASC LIMIT 1");
        $groupId = (int) ($sourceStmt ? ($sourceStmt->fetchColumn() ?: 0) : 0);
        if ($groupId <= 0) {
            return;
        }

        $basePermissions = $this->obtenerPermisosBaseUsuarios();
        if ($basePermissions === []) {
            return;
        }

        $permissionStmt = $this->pdo->prepare('
            SELECT permission_key, is_allowed
            FROM module_group_permissions
            WHERE module_slug = \'crm_core\' AND group_id = :group_id
        ');
        $permissionStmt->execute([':group_id' => $groupId]);
        $basePermissionSet = array_fill_keys($basePermissions, true);
        $grantedPermissions = [];
        foreach ($permissionStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $key = strtolower(trim((string) ($row['permission_key'] ?? '')));
            if (isset($basePermissionSet[$key]) && (int) ($row['is_allowed'] ?? 0) === 1) {
                $grantedPermissions[$key] = true;
            }
        }

        $accessStmt = $this->pdo->prepare('
            SELECT can_access
            FROM module_group_access
            WHERE module_slug = \'crm_core\' AND group_id = :group_id
            LIMIT 1
        ');
        $accessStmt->execute([':group_id' => $groupId]);
        $hasCoreAccess = (int) ($accessStmt->fetchColumn() ?: 0) === 1;
        if ($hasCoreAccess && isset($grantedPermissions['dashboard.ver'])) {
            return;
        }

        $transactionStarted = false;
        try {
            $transactionStarted = !$this->pdo->inTransaction() && $this->pdo->beginTransaction();
            $this->setAccesoTodosModulos($groupId, false);
            $this->setAccesoModulo($groupId, 'crm_core', true);
            $this->setTodosPermisos($groupId, false);
            $this->setPermisos($groupId, 'crm_core', $basePermissions, true);
            if ($transactionStarted && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
            error_log('[GestorModulos] Grupo Usuarios stock reparado desde la plantilla base.');
        } catch (\Throwable $e) {
            // El `try` apaga acceso y permisos antes de reconstruirlos, asi que
            // una excepcion a mitad deja el grupo Usuarios EXACTAMENTE en el
            // estado que este metodo existe para reparar. Sin `rollBack()` real
            // -que es lo que habia- la reparacion podia romper mas de lo que
            // arreglaba, y en la siguiente peticion volveria a intentarlo desde
            // el mismo estado roto.
            $this->cerrarTransaccionDePermisosFallida($transactionStarted, $e, 'repararGrupoUsuariosStockSiEstaDaniado');
            error_log('[GestorModulos] No se pudo reparar el grupo Usuarios stock: ' . $e->getMessage());
        }
    }

    /** Repara el perfil Administrador stock y lo mantiene como acceso total. */
    private function repararGruposAdministradorStock(): void
    {
        foreach ($this->obtenerIdsGruposAdministradoresProtegidos() as $groupId) {
            try {
                $this->setAccesoTodosModulos($groupId, true, true);
                $this->setTodosPermisos($groupId, true, true);
            } catch (\Throwable $e) {
                error_log('[GestorModulos] No se pudo reparar el grupo Administrador: ' . $e->getMessage());
            }
        }
    }

    /**
     * Crea baselines para grupos existentes en instalaciones anteriores a esta
     * funcionalidad. Los grupos nuevos se registran con su origen real desde
     * actions/grupos/create.php.
     */
    private function inicializarBaselinesFaltantes(): void
    {
        if (!$this->tablaBaselinesDisponible()) {
            return;
        }

        $groups = $this->pdo->query('SELECT id FROM groups')->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $exists = $this->pdo->prepare('SELECT 1 FROM core_group_permission_baselines WHERE group_id = :group_id LIMIT 1');
        foreach ($groups as $groupId) {
            $groupId = (int) $groupId;
            if ($groupId <= 0 || $this->esGrupoClientesId($groupId)) {
                continue;
            }
            $exists->execute([':group_id' => $groupId]);
            if ($exists->fetchColumn()) {
                continue;
            }
            $this->registrarBaselinePermisosGrupo($groupId, 0, 'legacy_initial');
        }
    }

    /** @return array<int, string> */
    private function obtenerPermisosBaseUsuarios(): array
    {
        return [
            'dashboard.ver',
            'informes.ver',
            'clientes.ver',
            'clientes.crear',
            'clientes.editar',
            'prospectos.ver',
            'prospectos.crear',
            'prospectos.editar',
            'prospectos.convertir',
            'tareas.ver',
            'tareas.crear',
            'tareas.editar',
            'notas.ver',
            'notas.crear',
            'notas.editar',
            'media.ver',
            'media.crear',
            'calendario.ver',
            'calendario.crear',
            'mensajes.ver',
            'mensajes.crear',
            'perfil.ver',
            'spotlight.ver',
            'topbar_icons.ver',
        ];
    }

    private function aplicarPlantillaPermisosRecomendadaSiCorresponde(): void
    {
        $settingKey = 'seed_permisos_recomendados_v2';
        if ($this->settingExiste($settingKey)) {
            return;
        }

        $groupsStmt = $this->pdo->query('SELECT id, name FROM groups');
        $groups = $groupsStmt->fetchAll(PDO::FETCH_ASSOC);
        if ($groups === []) {
            $this->guardarSetting($settingKey, '1');
            return;
        }

        $roles = [
            'admin' => null,
            'usuarios' => null,
            'clientes' => null,
        ];

        foreach ($groups as $group) {
            $id = (int) ($group['id'] ?? 0);
            $name = strtolower(trim((string) ($group['name'] ?? '')));
            if ($id <= 0) {
                continue;
            }

            if ($this->isAdminGroupName($name)) {
                $roles['admin'] = $id;
            } elseif ($name === 'usuarios') {
                $roles['usuarios'] = $id;
            } elseif ($name === 'clientes') {
                $roles['clientes'] = $id;
            }
        }

        $transactionStarted = false;
        try {
            $transactionStarted = !$this->pdo->inTransaction() && $this->pdo->beginTransaction();
            if ($roles['admin']) {
                $this->setAccesoTodosModulos((int) $roles['admin'], true);
                $this->setTodosPermisos((int) $roles['admin'], true);
            }

            $basicPermissions = $this->obtenerPermisosBaseUsuarios();

            if ($roles['usuarios']) {
                $groupId = (int) $roles['usuarios'];
                $this->setAccesoTodosModulos($groupId, false);
                $this->setAccesoModulo($groupId, 'crm_core', true);

                $this->setTodosPermisos($groupId, false);
                $this->setPermisos($groupId, 'crm_core', $basicPermissions, true);
            }

            if ($roles['clientes']) {
                $groupId = (int) $roles['clientes'];
                $this->setAccesoTodosModulos($groupId, false);
                $this->setAccesoModulo($groupId, 'crm_core', true);

                $this->setTodosPermisos($groupId, false);
                $this->setPermisos($groupId, 'crm_core', $basicPermissions, true);
            }

            $this->guardarSetting($settingKey, '1');
            if ($transactionStarted && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($transactionStarted && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }

    private function setAccesoTodosModulos(int $groupId, bool $value, bool $onlyIfDifferent = false): void
    {
        $where = $onlyIfDifferent ? ' AND can_access <> :compare_value' : '';
        $stmt = $this->pdo->prepare("UPDATE module_group_access SET can_access = :value, updated_at = CURRENT_TIMESTAMP WHERE group_id = :group_id{$where}");
        $params = [
            ':value' => $value ? 1 : 0,
            ':group_id' => $groupId,
        ];
        if ($onlyIfDifferent) {
            $params[':compare_value'] = $value ? 1 : 0;
        }
        $stmt->execute($params);
    }

    private function setAccesoModulo(int $groupId, string $slug, bool $value): void
    {
        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $stmt = $this->pdo->prepare('
                INSERT INTO module_group_access (module_slug, group_id, can_access, created_at, updated_at)
                VALUES (:module_slug, :group_id, :can_access, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                ON CONFLICT(module_slug, group_id) DO UPDATE SET
                    can_access = excluded.can_access,
                    updated_at = CURRENT_TIMESTAMP
                ');
        } else {
            $stmt = $this->pdo->prepare('
                INSERT INTO module_group_access (module_slug, group_id, can_access, created_at, updated_at)
                VALUES (:module_slug, :group_id, :can_access, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                ON DUPLICATE KEY UPDATE can_access = VALUES(can_access), updated_at = CURRENT_TIMESTAMP
            ');
        }

        $stmt->execute([
            ':module_slug' => $slug,
            ':group_id' => $groupId,
            ':can_access' => $value ? 1 : 0,
        ]);
    }

    private function setTodosPermisos(int $groupId, bool $value, bool $onlyIfDifferent = false): void
    {
        $where = $onlyIfDifferent ? ' AND is_allowed <> :compare_value' : '';
        $stmt = $this->pdo->prepare("UPDATE module_group_permissions SET is_allowed = :value, updated_at = CURRENT_TIMESTAMP WHERE group_id = :group_id{$where}");
        $params = [
            ':value' => $value ? 1 : 0,
            ':group_id' => $groupId,
        ];
        if ($onlyIfDifferent) {
            $params[':compare_value'] = $value ? 1 : 0;
        }
        $stmt->execute($params);
    }

    private function setPermisos(int $groupId, string $moduleSlug, array $permissionKeys, bool $value): void
    {
        foreach ($permissionKeys as $permissionKey) {
            $permissionKey = strtolower(trim((string) $permissionKey));
            if ($permissionKey === '') {
                continue;
            }

            if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                $stmt = $this->pdo->prepare('
                    INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
                    VALUES (:module_slug, :group_id, :permission_key, :is_allowed, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    ON CONFLICT(module_slug, group_id, permission_key) DO UPDATE SET
                        is_allowed = excluded.is_allowed,
                        updated_at = CURRENT_TIMESTAMP
                ');
            } else {
                $stmt = $this->pdo->prepare('
                    INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed, created_at, updated_at)
                    VALUES (:module_slug, :group_id, :permission_key, :is_allowed, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    ON DUPLICATE KEY UPDATE
                        is_allowed = VALUES(is_allowed),
                        updated_at = CURRENT_TIMESTAMP
                ');
            }

            $stmt->execute([
                ':module_slug' => $moduleSlug,
                ':group_id' => $groupId,
                ':permission_key' => $permissionKey,
                ':is_allowed' => $value ? 1 : 0,
            ]);
        }
    }

    private function settingExiste(string $key): bool
    {
        $stmt = $this->pdo->prepare('SELECT `value` FROM settings WHERE `key` = :key LIMIT 1');
        $stmt->execute([':key' => $key]);
        return $stmt->fetchColumn() !== false;
    }

    private function guardarSetting(string $key, string $value): void
    {
        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $stmt = $this->pdo->prepare('
                INSERT INTO settings (`key`, `value`)
                VALUES (:key, :value)
                ON CONFLICT(`key`) DO UPDATE SET `value` = excluded.`value`
            ');
        } else {
            $stmt = $this->pdo->prepare('
                INSERT INTO settings (`key`, `value`)
                VALUES (:key, :value)
                ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)
            ');
        }

        $stmt->execute([
            ':key' => $key,
            ':value' => $value,
        ]);
    }

    /** @return array<int, int> */
    private function obtenerIdsGruposAdministradoresProtegidos(bool $persist = false): array
    {
        if ($this->protectedAdminGroupIdsCache !== null) {
            if ($persist && !$this->protectedAdminGroupIdsPersisted && $this->protectedAdminGroupIdsCache !== [] && $this->tablaSettingsDisponible()) {
                try {
                    $this->guardarSetting('core_protected_admin_group_ids_v1', json_encode($this->protectedAdminGroupIdsCache, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                    $this->protectedAdminGroupIdsPersisted = true;
                } catch (\Throwable $e) {
                    // No bloquear la sincronización por la configuración auxiliar,
                    // pero tampoco tragarsela: el registro es lo unico que separa
                    // «la persistencia auxiliar falla en cada peticion» de «todo va
                    // bien». Sin el, reparar la captura solo cambiaria un agujero
                    // negro por otro.
                    error_log('[GestorModulos] No se pudo persistir la lista de grupos administradores protegidos (cache): ' . $e->getMessage());
                }
            }
            return $this->protectedAdminGroupIdsCache;
        }

        $settingKey = 'core_protected_admin_group_ids_v1';
        $ids = [];
        if ($this->tablaSettingsDisponible()) {
            try {
            $stmt = $this->pdo->prepare('SELECT `value` FROM settings WHERE `key` = :key LIMIT 1');
            $stmt->execute([':key' => $settingKey]);
            $decoded = json_decode((string) ($stmt->fetchColumn() ?: ''), true);
            if (is_array($decoded)) {
                foreach ($decoded as $value) {
                    $value = (int) $value;
                    if ($value > 0) {
                        $ids[$value] = $value;
                    }
                }
            }
            } catch (\Throwable $e) {
                // Las instalaciones de transición pueden no tener settings; la
                // lectura del atajo es opcional y abajo queda el sondeo por
                // nombre. Opcional no es invisible: se registra.
                error_log('[GestorModulos] No se pudo leer el atajo de grupos administradores protegidos: ' . $e->getMessage());
            }
        }

        if ($ids === []) {
            try {
                $stmt = $this->pdo->query("SELECT id, name FROM groups WHERE LOWER(name) IN ('administrador', 'admin', 'administrator')");
                foreach ($stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [] as $row) {
                    $id = (int) ($row['id'] ?? 0);
                    if ($id > 0) {
                        $ids[$id] = $id;
                    }
                }
            } catch (\Throwable $e) {
                // ESTE `[]` NO ES «NINGUN GRUPO ES ADMINISTRADOR PROTEGIDO».
                //
                // La cadena que cuelga de aqui es
                // `esGrupoAdministradorProtegido()` -> `isAdminGroupId()` ->
                // `tienePermiso()`. Con la lista vacia el Administrador pierde
                // su atajo de privilegio y las guardas de plantilla protegida
                // dejan de disparar: fail-closed, que es lo correcto, pero
                // INDISTINGUIBLE de una instalacion que legitimamente no tiene
                // grupo Administrador. El registro es lo que las separa.
                //
                // Se devuelve SIN cachear a proposito -el `return` se adelanta a
                // `$this->protectedAdminGroupIdsCache = $ids`-, para que un fallo
                // transitorio no deje al Administrador sin privilegio durante el
                // resto de la peticion.
                error_log('[GestorModulos] No se pudieron resolver los grupos administradores protegidos; se asume ninguno (fail-closed, sin cachear): ' . $e->getMessage());
                return [];
            }
        }

        $ids = array_values($ids);
        sort($ids);
        $this->protectedAdminGroupIdsCache = $ids;
        if ($persist && $ids !== [] && $this->tablaSettingsDisponible()) {
            try {
                $this->guardarSetting($settingKey, json_encode($ids, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                $this->protectedAdminGroupIdsPersisted = true;
            } catch (\Throwable $e) {
                // Igual que la rama de cache: no bloquea, pero deja rastro.
                error_log('[GestorModulos] No se pudo persistir la lista de grupos administradores protegidos: ' . $e->getMessage());
            }
        }
        return $ids;
    }

    public function esGrupoAdministradorProtegido(int $groupId): bool
    {
        if ($groupId <= 0) {
            return false;
        }
        return in_array($groupId, $this->obtenerIdsGruposAdministradoresProtegidos(), true);
    }

    private function sincronizarIdentidadGrupoAdministrador(): void
    {
        $this->obtenerIdsGruposAdministradoresProtegidos(true);
    }

    private function capturarSnapshotPermisosGrupo(int $groupId): ?array
    {
        if ($groupId <= 0) {
            return null;
        }
        $accessStmt = $this->pdo->prepare('SELECT module_slug, can_access FROM module_group_access WHERE group_id = :group_id ORDER BY module_slug');
        $accessStmt->execute([':group_id' => $groupId]);
        $permissionStmt = $this->pdo->prepare('SELECT module_slug, permission_key, is_allowed FROM module_group_permissions WHERE group_id = :group_id ORDER BY module_slug, permission_key');
        $permissionStmt->execute([':group_id' => $groupId]);
        return [
            'version' => 1,
            'access' => array_map(static fn (array $row): array => [
                'module_slug' => strtolower(trim((string) ($row['module_slug'] ?? ''))),
                'can_access' => (int) ($row['can_access'] ?? 0),
            ], $accessStmt->fetchAll(PDO::FETCH_ASSOC) ?: []),
            'permissions' => array_map(static fn (array $row): array => [
                'module_slug' => strtolower(trim((string) ($row['module_slug'] ?? ''))),
                'permission_key' => strtolower(trim((string) ($row['permission_key'] ?? ''))),
                'is_allowed' => (int) ($row['is_allowed'] ?? 0),
            ], $permissionStmt->fetchAll(PDO::FETCH_ASSOC) ?: []),
        ];
    }

    private function tablaBaselinesDisponible(): bool
    {
        try {
            $driver = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $stmt = $this->pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'core_group_permission_baselines' LIMIT 1");
            } else {
                $stmt = $this->pdo->prepare("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'core_group_permission_baselines' LIMIT 1");
                $stmt->execute();
            }
            return (bool) ($stmt && $stmt->fetchColumn());
        } catch (\Throwable $e) {
            // UN SONDEO QUE FALLA NO ES UNA TABLA QUE FALTA.
            //
            // El `false` de un sondeo legitimo significa «esta instalacion
            // todavia no tiene la tabla»; el `false` de esta captura significa
            // «no se pudo preguntar». Los dos salen por el mismo `bool` -y
            // seguiran saliendo, porque quien llama solo sabe decidir si toca
            // o no toca la tabla-, pero el segundo NO puede ser silencioso: el
            // usuario lee «La base inicial de permisos todavia no esta
            // disponible.» y no hay nada en el log que lo desmienta.
            //
            // Fail-closed a proposito: sin poder confirmar la tabla, no se
            // escribe en ella.
            error_log('[GestorModulos] No se pudo comprobar core_group_permission_baselines (se asume no disponible): ' . $e->getMessage());
            return false;
        }
    }

    private function tablaSettingsDisponible(): bool
    {
        if ($this->settingsTableAvailableCache !== null) {
            return $this->settingsTableAvailableCache;
        }

        try {
            $driver = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $stmt = $this->pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'settings' LIMIT 1");
            } else {
                $stmt = $this->pdo->prepare("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'settings' LIMIT 1");
                $stmt->execute();
            }
            return $this->settingsTableAvailableCache = (bool) ($stmt && $stmt->fetchColumn());
        } catch (\Throwable $e) {
            // MISMO CRITERIO QUE `tablaBaselinesDisponible()`, MAS UNA COSA:
            // AQUI NO SE CACHEA.
            //
            // El `return` de exito graba `$settingsTableAvailableCache` porque
            // la respuesta de un sondeo que SI se pudo hacer no cambia dentro
            // de la peticion. La de un sondeo que fallo, si: grabar aqui el
            // `false` convertiria un error transitorio de la conexion en «esta
            // instalacion no tiene tabla `settings`» para TODO el resto de la
            // peticion, sin volver a preguntar ni una vez.
            error_log('[GestorModulos] No se pudo comprobar la tabla settings (se asume no disponible, sin cachear): ' . $e->getMessage());
            return false;
        }
    }

    private function isAdminGroupName(string $name): bool
    {
        $name = strtolower(trim($name));
        return in_array($name, ['administrador', 'admin', 'administrator'], true);
    }

    private function esGrupoClientesId(int $groupId): bool
    {
        if ($groupId <= 0) {
            return false;
        }

        $stmt = $this->pdo->prepare('SELECT name FROM groups WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $groupId]);
        return strtolower(trim((string) ($stmt->fetchColumn() ?: ''))) === 'clientes';
    }

    private function isAdminGroupId(int $groupId): bool
    {
        if ($groupId <= 0) {
            return false;
        }
        if (array_key_exists($groupId, $this->adminGroupByIdCache)) {
            return $this->adminGroupByIdCache[$groupId];
        }

        $stmt = $this->pdo->prepare('SELECT name FROM groups WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $groupId]);
        $name = (string) ($stmt->fetchColumn() ?: '');
        $isAdmin = $this->esGrupoAdministradorProtegido($groupId);
        $this->adminGroupByIdCache[$groupId] = $isAdmin;
        return $isAdmin;
    }

    private function obtenerConfiguracionSidebar(): array
    {
        if ($this->sidebarConfigCache !== null) {
            return $this->sidebarConfigCache;
        }
        $stmt = $this->pdo->prepare('SELECT `value` FROM settings WHERE `key` = :key LIMIT 1');
        $stmt->execute([':key' => 'sidebar_menu_overrides_v1']);
        $raw = $stmt->fetchColumn();
        if (!is_string($raw) || trim($raw) === '') {
            return $this->sidebarConfigCache = [];
        }

        $decoded = $this->decodeJson($raw);
        $items = is_array($decoded['items'] ?? null) ? $decoded['items'] : [];
        $result = [];
        foreach ($items as $viewId => $row) {
            $viewId = strtolower(trim((string) $viewId));
            if ($viewId === '' || !is_array($row)) {
                continue;
            }
            $result[$viewId] = [
                'order' => (int) ($row['order'] ?? 999),
                'parent_view' => strtolower(trim((string) ($row['parent_view'] ?? ''))),
                'icon' => $this->normalizarIconoSidebarKey((string) ($row['icon'] ?? '')),
                'title' => trim((string) ($row['title'] ?? '')),
                'url' => trim((string) ($row['url'] ?? '')),
                'custom' => (bool) ($row['custom'] ?? false),
                // CRMUI-061: visibilidad de MENU, no permiso. Ausente => visible,
                // asi que una configuracion guardada antes de este campo no cambia.
                'hidden' => !empty($row['hidden']),
            ];
        }

        $this->sidebarConfigCache = $result;
        return $this->sidebarConfigCache;
    }

    private function normalizarJerarquiaSidebar(array $items): array
    {
        $byView = [];
        foreach ($items as $idx => $entry) {
            $view = (string) ($entry['view'] ?? '');
            if ($view !== '') {
                $byView[$view] = $idx;
            }
        }

        foreach ($items as $idx => $entry) {
            $view = (string) ($entry['view'] ?? '');
            $parent = strtolower(trim((string) ($entry['parent_view'] ?? '')));
            if ($view === '' || $parent === '' || !isset($byView[$parent]) || $parent === $view) {
                $items[$idx]['parent_view'] = '';
                continue;
            }

            $seen = [$view => true];
            $cursor = $parent;
            $valid = true;
            while ($cursor !== '') {
                if (isset($seen[$cursor])) {
                    $valid = false;
                    break;
                }
                $seen[$cursor] = true;
                $parentIdx = $byView[$cursor] ?? null;
                if ($parentIdx === null) {
                    break;
                }
                $cursor = strtolower(trim((string) ($items[$parentIdx]['parent_view'] ?? '')));
            }

            if (!$valid) {
                $items[$idx]['parent_view'] = '';
            }
        }

        return $items;
    }

    private function normalizarIconoSidebarKey(string $iconKey): string
    {
        $iconKey = strtolower(trim($iconKey));
        if ($iconKey === '' || !preg_match('/^[a-z0-9_]+$/', $iconKey)) {
            return '';
        }
        return $iconKey;
    }

    /**
     * Clave del icono declarado por un módulo SOBRE SÍ MISMO (campo `icon` a
     * nivel de manifiesto, no de vista).
     *
     * Normalizador propio y no self::normalizarIconoSidebarKey() por una razón
     * concreta: aquél sólo admite `[a-z0-9_]`, que es el vocabulario del
     * catálogo heredado de self::obtenerCatalogoIconosSidebar() y del
     * desplegable de configuracion_sidebar.php. El catálogo que de verdad
     * pinta el rail -App\UI\LineMdSidebarIcons- tiene claves con guion
     * ('file-document', 'clipboard-check', 'hard-hat', 'map-pin'...), así que
     * un icono de módulo que no admitiera el guion dejaría fuera medio
     * catálogo. Aquí sólo se valida la FORMA; si la clave resuelve o no en un
     * catálogo lo decide después ClickupSidebarCatalog::assignUniqueAreaIcons(),
     * que ya sabe tratar una clave desconocida (cae al fondo de reserva, el
     * mismo comportamiento que un módulo sin icono declarado).
     */
    private function normalizarIconoModuloKey(string $iconKey): string
    {
        $iconKey = strtolower(trim($iconKey));
        if ($iconKey === '' || !preg_match('/^[a-z0-9][a-z0-9_-]{0,39}$/', $iconKey)) {
            return '';
        }
        return $iconKey;
    }

    /**
     * @param array<string,mixed> $manifest
     * @return list<array{view:string,label:string,icon:string,order:int}>
     */
    private function resolverEnlacesClickupShow(string $slug, array $manifest, ?int $groupId): array
    {
        $views = is_array($manifest['views'] ?? null) ? $manifest['views'] : [];
        $viewsById = [];
        foreach ($views as $view) {
            if (!is_array($view)) {
                continue;
            }
            $viewId = strtolower(trim((string) ($view['id'] ?? '')));
            if ($viewId !== '') {
                $viewsById[$viewId] = $view;
            }
        }

        $clickupShow = is_array($manifest['clickup_show'] ?? null) ? $manifest['clickup_show'] : [];
        $declaredLinks = is_array($clickupShow['links'] ?? null) ? $clickupShow['links'] : [];
        if ($declaredLinks === []) {
            $declaredLinks = array_values(array_filter(
                $views,
                static fn (mixed $view): bool => is_array($view) && !empty($view['menu'])
            ));
            usort($declaredLinks, static function (array $a, array $b): int {
                return (int) ($a['order'] ?? 999) <=> (int) ($b['order'] ?? 999);
            });
            $declaredLinks = array_slice($declaredLinks, 0, 6);
        }

        $links = [];
        $seen = [];
        foreach ($declaredLinks as $index => $link) {
            if (!is_array($link)) {
                continue;
            }
            $viewId = strtolower(trim((string) ($link['view'] ?? $link['id'] ?? '')));
            $view = $viewsById[$viewId] ?? null;
            if (!is_array($view) || isset($seen[$viewId]) || !$this->puedeAccederVistaClickupShow($slug, $viewId, $view, $groupId)) {
                continue;
            }
            $seen[$viewId] = true;
            $label = trim((string) ($link['label'] ?? $view['title'] ?? $viewId));
            $links[] = [
                'view' => $viewId,
                'label' => $label !== '' ? $label : $viewId,
                'icon' => $this->resolverIconoSidebar($viewId, (string) ($link['icon'] ?? $view['icon'] ?? '')),
                'order' => (int) ($link['order'] ?? $view['order'] ?? (1000 + $index)),
            ];
        }

        usort($links, static fn (array $a, array $b): int => $a['order'] <=> $b['order'] ?: strcmp($a['label'], $b['label']));
        return $links;
    }

    /** @param array<string,mixed> $view */
    private function puedeAccederVistaClickupShow(string $slug, string $viewId, array $view, ?int $groupId): bool
    {
        $permissions = $this->normalizarPermisos($view['permissions'] ?? ['ver']);
        $required = in_array('ver', $permissions, true) ? ['ver'] : $permissions;
        foreach ($required as $permission) {
            if ($this->tienePermiso($slug, $viewId . '.' . $permission, $groupId)) {
                return true;
            }
        }

        return false;
    }

    private function resolverIconoSidebar(string $viewId, string $manifestIcon): string
    {
        $catalog = $this->obtenerCatalogoIconosSidebar();

        $manifestIcon = $this->normalizarIconoSidebarKey($manifestIcon);
        if ($manifestIcon !== '' && isset($catalog[$manifestIcon])) {
            return $manifestIcon;
        }

        $legacyMap = [
            'usuarios' => 'users',
            'mensajes' => 'mail',
            'clientes' => 'clients',
            'prospectos' => 'prospects',
            'tareas' => 'tasks',
            'calendario' => 'calendar',
            'notas' => 'notes',
            'whiteboards' => 'lightbulb',
            'grupos' => 'shield',
            'configuracion' => 'settings',
            'modulos' => 'modules',
        ];

        $viewId = strtolower(trim($viewId));
        if (isset($legacyMap[$viewId])) {
            return $legacyMap[$viewId];
        }

        $keywordMap = [
            'mail' => ['mail', 'email', 'whatsapp', 'comunic'],
            'calendar' => ['calendar', 'agenda', 'planner'],
            'chart' => ['dashboard', 'resumen', 'analisis', 'analysis', 'forecast', 'informe', 'finanzas'],
            'settings' => ['config', 'ajustes', 'admin', 'credencial'],
            'users' => ['team', 'usuario', 'user', 'colaborador', 'alumno', 'cliente', 'perro', 'mascota', 'gerencia'],
            'clock' => ['seguim', 'followup', 'tracker', 'fichador', 'historial', 'trazabilidad', 'movimiento', 'llegada', 'salida', 'limpieza', 'acceso', 'reubic'],
            'briefcase' => ['ticket', 'contrato', 'compra', 'pedido', 'proveedor', 'banco', 'tpv', 'kiosko', 'venta', 'servicio', 'recepcion', 'estancia', 'repar', 'voip', 'panel', 'hub', 'cobro'],
            'folder' => ['producto', 'catalog', 'inventario', 'stock', 'ubicacion', 'entrada', 'salida', 'transfer', 'pack', 'precio', 'atributo', 'categoria', 'marca', 'tipo', 'etiqueta', 'inmueble', 'landing', 'store', 'workflow', 'pool', 'cribado'],
            'notes' => ['nota'],
        ];

        foreach ($keywordMap as $iconKey => $needles) {
            foreach ($needles as $needle) {
                if ($needle !== '' && str_contains($viewId, $needle) && isset($catalog[$iconKey])) {
                    return $iconKey;
                }
            }
        }

        return isset($catalog[$viewId]) ? $viewId : 'file';
    }

    private function normalizarPermisos($permissions): array
    {
        if (!is_array($permissions)) {
            return ['ver'];
        }

        $result = [];
        foreach ($permissions as $perm) {
            $perm = strtolower(trim((string) $perm));
            if ($perm !== '' && preg_match(self::PATRON_IDENTIFICADOR, $perm)) {
                $result[] = $perm;
            }
        }

        if ($result === []) {
            return ['ver'];
        }

        return array_values(array_unique($result));
    }

    private function normalizarMetodosHttp($methods): array
    {
        if (!is_array($methods)) {
            $methods = self::METODOS_HTTP_ACCION_POR_DEFECTO;
        }

        $valid = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];
        $result = [];
        foreach ($methods as $method) {
            $method = strtoupper(trim((string) $method));
            if ($method !== '' && in_array($method, $valid, true)) {
                $result[] = $method;
            }
        }

        return array_values(array_unique($result));
    }

    private function normalizarMountPoint(string $point): string
    {
        $point = strtolower(trim($point));
        if ($point === '' || !preg_match('/^[a-z0-9_]+(?:\.[a-z0-9_]+)+$/', $point)) {
            return '';
        }
        return $point;
    }

    private function normalizarHookAnchor(string $anchor): string
    {
        $anchor = strtolower(trim($anchor));
        if ($anchor === '' || !preg_match('/^[a-z0-9_]+(?:\.[a-z0-9_]+)*$/', $anchor)) {
            return '';
        }

        return $anchor;
    }

    private function normalizarModuleSlugList($value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $result = [];
        foreach ($value as $slug) {
            $slug = strtolower(trim((string) $slug));
            if ($slug === '' || !preg_match('/^[a-z0-9_]+$/', $slug)) {
                continue;
            }
            $result[] = $slug;
        }

        return array_values(array_unique($result));
    }

    private function manifestDependsOnSlug(array $manifest, string $slug): bool
    {
        $slug = strtolower(trim($slug));
        if ($slug === '') {
            return false;
        }

        $dependsOn = $this->normalizarModuleSlugList($manifest['depends_on'] ?? []);
        return in_array($slug, $dependsOn, true);
    }

    private function sincronizarJerarquiaSidebarFamiliaErp(string $slug, array $manifest, bool $isInstall): void
    {
        $slug = strtolower(trim($slug));
        if (!str_starts_with($slug, 'erp_logistica_')) {
            return;
        }

        $group = $this->obtenerGrupoSidebarErpPorSlug($slug);
        if ($group === null) {
            return;
        }
        $parentView = (string) $group['view'];
        $sidebar = $this->obtenerConfiguracionSidebar();
        $items = is_array($sidebar['items'] ?? null) ? $sidebar['items'] : [];

        if ($isInstall) {
            $items[$parentView] = [
                'order' => (int) ($group['order'] ?? 300),
                'parent_view' => '',
                'icon' => (string) ($group['icon'] ?? 'modules'),
                'title' => (string) ($group['title'] ?? 'ERP'),
                'url' => '#',
                'custom' => true,
            ];

            $views = is_array($manifest['views'] ?? null) ? $manifest['views'] : [];
            $baseOrder = 301;
            foreach ($views as $idx => $view) {
                if (!is_array($view)) {
                    continue;
                }
                $viewId = strtolower(trim((string) ($view['id'] ?? '')));
                if ($viewId === '' || !preg_match('/^[a-z0-9_]+$/', $viewId)) {
                    continue;
                }
                $viewOrder = (int) ($view['order'] ?? ($baseOrder + $idx));
                $items[$viewId] = [
                    'order' => max(1, min(99999, $viewOrder)),
                    'parent_view' => $parentView,
                    'icon' => '',
                    'title' => trim((string) ($view['title'] ?? '')),
                    'url' => '',
                    'custom' => false,
                ];
            }
        } else {
            $views = is_array($manifest['views'] ?? null) ? $manifest['views'] : [];
            foreach ($views as $view) {
                if (!is_array($view)) {
                    continue;
                }
                $viewId = strtolower(trim((string) ($view['id'] ?? '')));
                if ($viewId === '' || !isset($items[$viewId]) || !is_array($items[$viewId])) {
                    continue;
                }
                $entryParent = strtolower(trim((string) ($items[$viewId]['parent_view'] ?? '')));
                if ($entryParent === $parentView) {
                    unset($items[$viewId]);
                }
            }

            $children = 0;
            foreach ($items as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $entryParent = strtolower(trim((string) ($entry['parent_view'] ?? '')));
                if ($entryParent === $parentView) {
                    $children++;
                    break;
                }
            }
            if ($children === 0) {
                unset($items[$parentView]);
            }
        }

        $payload = json_encode(
            ['items' => $items],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        if (!is_string($payload)) {
            return;
        }
        $this->guardarSetting('sidebar_menu_overrides_v1', $payload);
    }

    private function obtenerGrupoSidebarErpPorSlug(string $slug): ?array
    {
        return match ($slug) {
            'erp_logistica_ventas' => ['view' => 'erp_ventas', 'title' => 'Ventas', 'order' => 210, 'icon' => 'shopping_cart'],
            'erp_logistica_catalogo' => ['view' => 'erp_catalogo', 'title' => 'Catalogo', 'order' => 220, 'icon' => 'inventory'],
            'erp_logistica_almacenes' => ['view' => 'erp_almacenes', 'title' => 'Almacenes', 'order' => 230, 'icon' => 'warehouse'],
            'erp_logistica_envios' => ['view' => 'erp_envios', 'title' => 'Envios', 'order' => 240, 'icon' => 'send'],
            'erp_logistica_pos' => ['view' => 'erp_tpv', 'title' => 'TPV / Kiosko', 'order' => 250, 'icon' => 'point_of_sale'],
            default => null,
        };
    }

    private function sincronizarJerarquiaSidebarErpDesdeEstado(array $manifiestos, array $states): void
    {
        $sidebar = $this->obtenerConfiguracionSidebar();
        $items = is_array($sidebar['items'] ?? null) ? $sidebar['items'] : [];

        $erpViewIds = [];
        $groupDefs = [];
        foreach ($manifiestos as $slug => $manifest) {
            if (!is_array($manifest) || !str_starts_with((string) $slug, 'erp_logistica_')) {
                continue;
            }
            $group = $this->obtenerGrupoSidebarErpPorSlug((string) $slug);
            if ($group === null) {
                continue;
            }
            $isInstalled = ((bool) ($manifest['is_core'] ?? false)) || ((bool) ($states[$slug]['installed'] ?? false));
            if (!$isInstalled) {
                continue;
            }
            $groupView = (string) ($group['view'] ?? '');
            if ($groupView !== '') {
                $groupDefs[$groupView] = $group;
            }
            $views = is_array($manifest['views'] ?? null) ? $manifest['views'] : [];
            foreach ($views as $view) {
                if (!is_array($view)) {
                    continue;
                }
                $viewId = strtolower(trim((string) ($view['id'] ?? '')));
                if ($viewId === '' || !preg_match('/^[a-z0-9_]+$/', $viewId)) {
                    continue;
                }
                $erpViewIds[$viewId] = true;
                $erpViewIds[$viewId] = $groupView;
                $erpViewIds[$viewId . '__def'] = [
                    'title' => trim((string) ($view['title'] ?? '')),
                    'order' => max(1, min(99999, (int) ($view['order'] ?? 999))),
                ];
            }
        }

        $knownGroupViews = ['erp_ventas', 'erp_catalogo', 'erp_almacenes', 'erp_envios', 'erp_tpv', 'erp_logistica'];
        foreach (array_keys($items) as $viewId) {
            $entry = $items[$viewId] ?? null;
            if (!is_array($entry)) {
                continue;
            }
            $entryParent = strtolower(trim((string) ($entry['parent_view'] ?? '')));
            if (in_array($entryParent, $knownGroupViews, true) || array_key_exists($viewId, $erpViewIds) || in_array($viewId, $knownGroupViews, true)) {
                unset($items[$viewId]);
            }
        }

        if ($groupDefs === []) {
            $payload = json_encode(['items' => $items], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (is_string($payload)) {
                $this->guardarSetting('sidebar_menu_overrides_v1', $payload);
            }
            return;
        }

        foreach ($groupDefs as $groupView => $group) {
            $items[$groupView] = [
                'order' => (int) ($group['order'] ?? 300),
                'parent_view' => '',
                'icon' => (string) ($group['icon'] ?? 'modules'),
                'title' => (string) ($group['title'] ?? 'ERP'),
                'url' => '#',
                'custom' => true,
            ];
        }

        foreach ($erpViewIds as $viewId => $groupView) {
            if (!is_string($groupView)) {
                continue;
            }
            $def = $erpViewIds[$viewId . '__def'] ?? null;
            if (!is_array($def)) {
                continue;
            }
            $items[$viewId] = [
                'order' => (int) $def['order'],
                'parent_view' => $groupView,
                'icon' => '',
                'title' => (string) $def['title'],
                'url' => '',
                'custom' => false,
            ];
        }

        $payload = json_encode(['items' => $items], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($payload)) {
            return;
        }
        $this->guardarSetting('sidebar_menu_overrides_v1', $payload);
    }

    private function normalizarCapabilityList($value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $result = [];
        foreach ($value as $capability) {
            $capability = strtolower(trim((string) $capability));
            if ($capability === '' || !preg_match('/^[a-z0-9_]+(?:\.[a-z0-9_]+)+$/', $capability)) {
                continue;
            }
            $result[] = $capability;
        }

        return array_values(array_unique($result));
    }

    private function aplicarInterconexionDeclarativa(array $manifiestos, array $status): array
    {
        $catalog = $this->construirCatalogoCapacidades($manifiestos, $status, true);
        foreach ($manifiestos as $slug => $manifest) {
            if (!is_array($manifest)) {
                continue;
            }
            $manifiestos[$slug] = $this->aplicarInterconexionEnManifest($manifest, $catalog);
        }
        return $manifiestos;
    }

    private function construirCatalogoCapacidades(array $manifiestos, array $status, bool $onlyEnabled): array
    {
        $catalog = [];
        foreach ($manifiestos as $slug => $manifest) {
            if (!is_array($manifest)) {
                continue;
            }
            $isInstalled = ($manifest['is_core'] ?? false) === true || ((bool) ($status[$slug]['installed'] ?? false));
            $isEnabled = $isInstalled && (($manifest['is_core'] ?? false) === true || ((bool) ($status[$slug]['enabled'] ?? false)));
            if (!$isInstalled || ($onlyEnabled && !$isEnabled)) {
                continue;
            }
            foreach (($manifest['provides'] ?? []) as $capability) {
                $capability = strtolower(trim((string) $capability));
                if ($capability === '') {
                    continue;
                }
                if (!isset($catalog[$capability])) {
                    $catalog[$capability] = [];
                }
                $catalog[$capability][] = (string) $slug;
            }
        }
        foreach ($catalog as &$providers) {
            $providers = array_values(array_unique(array_map(static fn ($v): string => (string) $v, $providers)));
            sort($providers);
        }
        ksort($catalog);
        return $catalog;
    }

    private function aplicarInterconexionEnManifest(array $manifest, array $capabilityCatalog): array
    {
        $points = is_array($manifest['integration_points'] ?? null) ? $manifest['integration_points'] : [];
        if ($points === []) {
            return $manifest;
        }

        $actions = is_array($manifest['actions'] ?? null) ? $manifest['actions'] : [];
        $mounts = is_array($manifest['mounts'] ?? null) ? $manifest['mounts'] : [];
        $hooks = is_array($manifest['hooks'] ?? null) ? $manifest['hooks'] : [];
        $actionsMap = [];
        foreach ($actions as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $key = strtolower(trim((string) (($entry['view'] ?? '') . '::' . ($entry['id'] ?? ''))));
            if ($key !== '::') {
                $actionsMap[$key] = $entry;
            }
        }
        $mountsMap = [];
        foreach ($mounts as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $key = strtolower(trim((string) (($entry['point'] ?? '') . '::' . ($entry['id'] ?? ''))));
            if ($key !== '::') {
                $mountsMap[$key] = $entry;
            }
        }
        $hooksMap = [];
        foreach ($hooks as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $key = strtolower(trim((string) (($entry['anchor'] ?? '') . '::' . ($entry['id'] ?? ''))));
            if ($key !== '::') {
                $hooksMap[$key] = $entry;
            }
        }

        foreach ($points as $point) {
            if (!is_array($point)) {
                continue;
            }
            $capability = strtolower(trim((string) ($point['capability'] ?? '')));
            if ($capability === '' || !isset($capabilityCatalog[$capability])) {
                continue;
            }

            $registerActions = is_array($point['register_actions'] ?? null) ? $point['register_actions'] : [];
            foreach ($registerActions as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $key = strtolower(trim((string) (($entry['view'] ?? '') . '::' . ($entry['id'] ?? ''))));
                if ($key === '::') {
                    continue;
                }
                $actionsMap[$key] = $entry;
            }
            $registerMounts = is_array($point['register_mounts'] ?? null) ? $point['register_mounts'] : [];
            foreach ($registerMounts as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $key = strtolower(trim((string) (($entry['point'] ?? '') . '::' . ($entry['id'] ?? ''))));
                if ($key === '::') {
                    continue;
                }
                $mountsMap[$key] = $entry;
            }
            $registerHooks = is_array($point['register_hooks'] ?? null) ? $point['register_hooks'] : [];
            foreach ($registerHooks as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $key = strtolower(trim((string) (($entry['anchor'] ?? '') . '::' . ($entry['id'] ?? ''))));
                if ($key === '::') {
                    continue;
                }
                $hooksMap[$key] = $entry;
            }
        }

        $manifest['actions'] = array_values($actionsMap);
        $manifest['mounts'] = array_values($mountsMap);
        $manifest['hooks'] = array_values($hooksMap);
        return $manifest;
    }

    private function cargarHooksDeclaradosParaAnchor(string $anchor): void
    {
        if (($this->moduleHooksLoadedAnchors[$anchor] ?? false) === true) {
            return;
        }
        $this->moduleHooksLoadedAnchors[$anchor] = true;

        $this->sincronizar();
        $manifiestos = $this->obtenerManifiestos();
        $status = $this->obtenerEstados();
        $manifiestos = $this->aplicarInterconexionDeclarativa($manifiestos, $status);

        foreach ($manifiestos as $slug => $manifest) {
            $installed = ($manifest['is_core'] ?? false) === true || ((bool) ($status[$slug]['installed'] ?? false));
            $enabled = $installed && (($manifest['is_core'] ?? false) === true || ((bool) ($status[$slug]['enabled'] ?? false)));
            if (!$enabled) {
                continue;
            }

            foreach (($manifest['hooks'] ?? []) as $hookEntry) {
                if (!is_array($hookEntry)) {
                    continue;
                }
                if (($hookEntry['anchor'] ?? '') !== $anchor) {
                    continue;
                }
                $path = (string) ($hookEntry['path'] ?? '');
                if ($path === '' || !is_file($path)) {
                    continue;
                }
                try {
                    $callback = require $path;
                    if (!is_callable($callback)) {
                        continue;
                    }
                    $priority = (int) ($hookEntry['priority'] ?? 10);
                    $this->add_hook($anchor, static function (...$args) use ($callback, $slug, $path): void {
                        try { $callback(...$args); } catch (\Throwable $e) { ModuleRuntimeDiagnostics::record((string) $slug, 'hook', (string) $path, $e); throw $e; }
                    }, $priority);
                } catch (\Throwable $e) {
                    ModuleRuntimeDiagnostics::record((string) $slug, 'hook', $path, $e);
                    error_log('[hooks] Error cargando hook declarado "' . $anchor . '" en módulo "' . $slug . '": ' . $e->getMessage());
                }
            }
        }
    }

    private function normalizarHooksDesdeManifest(array $decoded, string $modulePath): array
    {
        $hooksInput = is_array($decoded['hooks'] ?? null) ? $decoded['hooks'] : [];
        $map = [];
        foreach ($hooksInput as $entry) {
            $normalized = $this->normalizarHookEntry($entry, $modulePath);
            if ($normalized === null) {
                continue;
            }
            $map[$normalized['anchor'] . '::' . $normalized['id']] = $normalized;
        }
        return array_values($map);
    }

    private function normalizarPuntosIntegracion(array $decoded, string $modulePath, array $viewIds): array
    {
        $points = is_array($decoded['integration_points'] ?? null) ? $decoded['integration_points'] : [];
        $result = [];
        foreach ($points as $point) {
            if (!is_array($point)) {
                continue;
            }
            $capability = strtolower(trim((string) ($point['capability'] ?? '')));
            if ($capability === '' || !preg_match('/^[a-z0-9_]+(?:\.[a-z0-9_]+)+$/', $capability)) {
                continue;
            }

            $actionsMap = [];
            $registerActions = is_array($point['register_actions'] ?? null) ? $point['register_actions'] : [];
            foreach ($registerActions as $entry) {
                $normalized = $this->normalizarActionEntry($entry, $modulePath, $viewIds);
                if ($normalized === null) {
                    continue;
                }
                $actionsMap[$normalized['view'] . '::' . $normalized['id']] = $normalized;
            }
            $mountsMap = [];
            $registerMounts = is_array($point['register_mounts'] ?? null) ? $point['register_mounts'] : [];
            foreach ($registerMounts as $entry) {
                $normalized = $this->normalizarMountEntry($entry, $modulePath);
                if ($normalized === null) {
                    continue;
                }
                $mountsMap[$normalized['point'] . '::' . $normalized['id']] = $normalized;
            }
            $hooksMap = [];
            $registerHooks = is_array($point['register_hooks'] ?? null) ? $point['register_hooks'] : [];
            foreach ($registerHooks as $entry) {
                $normalized = $this->normalizarHookEntry($entry, $modulePath);
                if ($normalized === null) {
                    continue;
                }
                $hooksMap[$normalized['anchor'] . '::' . $normalized['id']] = $normalized;
            }

            $result[] = [
                'capability' => $capability,
                'register_actions' => array_values($actionsMap),
                'register_mounts' => array_values($mountsMap),
                'register_hooks' => array_values($hooksMap),
            ];
        }

        return $result;
    }

    private function normalizarActionEntry(mixed $entry, string $modulePath, array $viewIds): ?array
    {
        if (!is_array($entry)) {
            return null;
        }
        $id = strtolower(trim((string) ($entry['id'] ?? '')));
        $view = strtolower(trim((string) ($entry['view'] ?? '')));
        $file = trim((string) ($entry['file'] ?? ''));
        $permission = strtolower(trim((string) ($entry['permission'] ?? '')));
        if (!preg_match('/^[a-z0-9_]+$/', $id) || !isset($viewIds[$view]) || $file === '') {
            return null;
        }
        if (!preg_match('/^[a-z0-9_]+\.[a-z0-9_]+$/', $permission)) {
            return null;
        }
        $actionPath = $modulePath . DIRECTORY_SEPARATOR . 'actions' . DIRECTORY_SEPARATOR . $file;
        $realActionPath = realpath($actionPath);
        $realModulePath = realpath($modulePath);
        if ($realActionPath === false || $realModulePath === false || strpos($realActionPath, $realModulePath) !== 0 || !is_file($realActionPath)) {
            return null;
        }
        $methods = $this->normalizarMetodosHttp($entry['methods'] ?? ['POST']);
        if ($methods === []) {
            return null;
        }
        return [
            'id' => $id,
            'view' => $view,
            'permission' => $permission,
            'methods' => $methods,
            'path' => $realActionPath,
        ];
    }

    private function normalizarMountEntry(mixed $entry, string $modulePath): ?array
    {
        if (!is_array($entry)) {
            return null;
        }
        $id = strtolower(trim((string) ($entry['id'] ?? '')));
        $point = $this->normalizarMountPoint((string) ($entry['point'] ?? ''));
        $file = trim((string) ($entry['file'] ?? ''));
        if (!preg_match('/^[a-z0-9_]+$/', $id) || $point === '' || $file === '') {
            return null;
        }
        $mountPath = $modulePath . DIRECTORY_SEPARATOR . 'mounts' . DIRECTORY_SEPARATOR . $file;
        $realMountPath = realpath($mountPath);
        $realModulePath = realpath($modulePath);
        if ($realMountPath === false || $realModulePath === false || strpos($realMountPath, $realModulePath) !== 0 || !is_file($realMountPath)) {
            return null;
        }
        $permission = strtolower(trim((string) ($entry['permission'] ?? '')));
        if ($permission !== '' && !preg_match('/^[a-z0-9_]+\.[a-z0-9_]+$/', $permission)) {
            return null;
        }
        $tabId = strtolower(trim((string) ($entry['tab_id'] ?? '')));
        if ($tabId !== '' && !preg_match('/^[a-z0-9_]+$/', $tabId)) {
            return null;
        }
        $widgetId = strtolower(trim((string) ($entry['widget_id'] ?? '')));
        if ($widgetId !== '' && !preg_match('/^[a-z0-9_]+$/', $widgetId)) {
            return null;
        }
        $size = strtolower(trim((string) ($entry['size'] ?? 'small')));
        if (!in_array($size, ['small', 'wide'], true)) {
            $size = 'small';
        }
        return [
            'id' => $id,
            'point' => $point,
            'title' => trim((string) ($entry['title'] ?? $id)),
            'order' => (int) ($entry['order'] ?? 999),
            'permission' => $permission,
            'tab_id' => $tabId,
            'widget_id' => $widgetId,
            'size' => $size,
            'path' => $realMountPath,
        ];
    }

    private function normalizarHookEntry(mixed $entry, string $modulePath): ?array
    {
        if (!is_array($entry)) {
            return null;
        }
        $id = strtolower(trim((string) ($entry['id'] ?? '')));
        $anchor = $this->normalizarHookAnchor((string) ($entry['anchor'] ?? ''));
        $file = trim((string) ($entry['file'] ?? ''));
        if (!preg_match('/^[a-z0-9_]+$/', $id) || $anchor === '' || $file === '') {
            return null;
        }
        $hookPath = $modulePath . DIRECTORY_SEPARATOR . 'hooks' . DIRECTORY_SEPARATOR . $file;
        $realHookPath = realpath($hookPath);
        $realModulePath = realpath($modulePath);
        if ($realHookPath === false || $realModulePath === false || strpos($realHookPath, $realModulePath) !== 0 || !is_file($realHookPath)) {
            return null;
        }
        return [
            'id' => $id,
            'anchor' => $anchor,
            'priority' => (int) ($entry['priority'] ?? 10),
            'path' => $realHookPath,
        ];
    }

    private function validarDependenciasDeManifest(string $slug, array $manifest, array $manifiestos, array $status): array
    {
        $dependsOn = $this->normalizarModuleSlugList($manifest['depends_on'] ?? []);
        foreach ($dependsOn as $dependencySlug) {
            if (!isset($manifiestos[$dependencySlug])) {
                return ['ok' => false, 'error' => 'Dependencia no encontrada en manifiestos: ' . $dependencySlug . '.'];
            }
            $depManifest = $manifiestos[$dependencySlug];
            $isInstalled = ($depManifest['is_core'] ?? false) === true || ((bool) ($status[$dependencySlug]['installed'] ?? false));
            if (!$isInstalled) {
                return ['ok' => false, 'error' => 'Falta dependencia obligatoria: ' . $dependencySlug . '.'];
            }
        }

        $conflictsWith = is_array($manifest['conflicts_with'] ?? null) ? $manifest['conflicts_with'] : [];
        foreach ($conflictsWith as $conflictSlug) {
            if (!isset($manifiestos[$conflictSlug])) {
                continue;
            }
            $conflictManifest = $manifiestos[$conflictSlug];
            $isInstalled = ($conflictManifest['is_core'] ?? false) === true || ((bool) ($status[$conflictSlug]['installed'] ?? false));
            $isEnabled = $isInstalled && (($conflictManifest['is_core'] ?? false) === true || ((bool) ($status[$conflictSlug]['enabled'] ?? false)));
            if ($isEnabled) {
                return ['ok' => false, 'error' => 'Conflicto detectado con módulo activo: ' . $conflictSlug . '.'];
            }
        }

        return ['ok' => true];
    }

    private function obtenerDependientesInstalados(string $moduleSlug, array $manifiestos, array $status): array
    {
        $result = [];
        foreach ($manifiestos as $slug => $manifest) {
            if ($slug === $moduleSlug) {
                continue;
            }
            if (!$this->manifestDependsOnSlug($manifest, $moduleSlug)) {
                continue;
            }

            $isInstalled = ($manifest['is_core'] ?? false) === true || ((bool) ($status[$slug]['installed'] ?? false));
            if (!$isInstalled) {
                continue;
            }
            $result[] = (string) ($manifest['name'] ?? $slug);
        }

        sort($result);
        return array_values(array_unique($result));
    }

    private function obtenerDependientesActivos(string $moduleSlug, array $manifiestos, array $status): array
    {
        $result = [];
        foreach ($manifiestos as $slug => $manifest) {
            if ($slug === $moduleSlug) {
                continue;
            }
            if (!$this->manifestDependsOnSlug($manifest, $moduleSlug)) {
                continue;
            }

            $isInstalled = ($manifest['is_core'] ?? false) === true || ((bool) ($status[$slug]['installed'] ?? false));
            $isEnabled = $isInstalled && (($manifest['is_core'] ?? false) === true || ((bool) ($status[$slug]['enabled'] ?? false)));
            if (!$isEnabled) {
                continue;
            }
            $result[] = (string) ($manifest['name'] ?? $slug);
        }

        sort($result);
        return array_values(array_unique($result));
    }

    private function obtenerPermissionKeysDeManifest(array $manifest): array
    {
        $keys = [];
        foreach (($manifest['views'] ?? []) as $view) {
            $viewId = strtolower(trim((string) ($view['id'] ?? '')));
            if ($viewId === '') {
                continue;
            }
            $permissions = $this->normalizarPermisos($view['permissions'] ?? ['ver']);
            foreach ($permissions as $permission) {
                $keys[] = $viewId . '.' . $permission;
            }
        }

        foreach (($manifest['actions'] ?? []) as $action) {
            $permissionKey = strtolower(trim((string) ($action['permission'] ?? '')));
            if ($permissionKey === '' || !preg_match(self::PATRON_CLAVE_PERMISO, $permissionKey)) {
                continue;
            }
            $keys[] = $permissionKey;
        }

        foreach (($manifest['mounts'] ?? []) as $mount) {
            $permissionKey = strtolower(trim((string) ($mount['permission'] ?? '')));
            if ($permissionKey === '' || !preg_match(self::PATRON_CLAVE_PERMISO, $permissionKey)) {
                continue;
            }
            $keys[] = $permissionKey;
        }

        foreach (($manifest['integration_points'] ?? []) as $point) {
            if (!is_array($point)) {
                continue;
            }
            $registerActions = is_array($point['register_actions'] ?? null) ? $point['register_actions'] : [];
            foreach ($registerActions as $action) {
                if (!is_array($action)) {
                    continue;
                }
                $permissionKey = strtolower(trim((string) ($action['permission'] ?? '')));
                if ($permissionKey !== '' && preg_match(self::PATRON_CLAVE_PERMISO, $permissionKey)) {
                    $keys[] = $permissionKey;
                }
            }
            $registerMounts = is_array($point['register_mounts'] ?? null) ? $point['register_mounts'] : [];
            foreach ($registerMounts as $mount) {
                if (!is_array($mount)) {
                    continue;
                }
                $permissionKey = strtolower(trim((string) ($mount['permission'] ?? '')));
                if ($permissionKey !== '' && preg_match(self::PATRON_CLAVE_PERMISO, $permissionKey)) {
                    $keys[] = $permissionKey;
                }
            }
        }

        return array_values(array_unique($keys));
    }

    private function traducirErrorSubida(int $errorCode): string
    {
        return match ($errorCode) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'El archivo ZIP supera el tamaño máximo permitido.',
            UPLOAD_ERR_PARTIAL => 'La subida del ZIP se completó de forma parcial.',
            UPLOAD_ERR_NO_FILE => 'No se seleccionó ningún archivo ZIP.',
            UPLOAD_ERR_NO_TMP_DIR => 'El servidor no tiene directorio temporal para subidas.',
            UPLOAD_ERR_CANT_WRITE => 'No se pudo escribir el archivo ZIP en disco.',
            UPLOAD_ERR_EXTENSION => 'Una extensión del servidor detuvo la subida del ZIP.',
            default => 'Error desconocido al subir el ZIP.',
        };
    }

    private function buscarManifestEnDirectorio(string $rootPath): ?array
    {
        $inspection = $this->inspeccionarPaqueteModuloExtraido($rootPath);
        return ($inspection['ok'] ?? false) ? $inspection : null;
    }

    /** @return array{ok:bool,slug?:string,module_path?:string,error?:string,diagnostics?:array<int,string>} */
    private function inspeccionarPaqueteModuloExtraido(string $rootPath): array
    {
        if (!is_dir($rootPath)) {
            return ['ok' => false, 'error' => 'No se pudo inspeccionar el contenido extraído del ZIP.'];
        }

        $manifestPaths = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($rootPath, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $fileInfo) {
            if ($fileInfo instanceof \SplFileInfo && $fileInfo->isFile() && strtolower($fileInfo->getFilename()) === 'manifest.json') {
                $manifestPaths[] = $fileInfo->getPathname();
            }
        }

        if ($manifestPaths === []) {
            return ['ok' => false, 'error' => 'El ZIP debe contener exactamente un manifest.json de módulo.'];
        }
        if (count($manifestPaths) !== 1) {
            $relativePaths = array_map(fn (string $path): string => ltrim(str_replace('\\', '/', substr($path, strlen($rootPath))), '/'), $manifestPaths);
            return [
                'ok' => false,
                'error' => 'El ZIP contiene varios manifest.json y no identifica un único módulo.',
                'diagnostics' => $relativePaths,
            ];
        }

        $manifestPath = $manifestPaths[0];
        $modulePath = dirname($manifestPath);
        $raw = file_get_contents($manifestPath);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($decoded)) {
            return ['ok' => false, 'error' => 'El manifest.json del ZIP no contiene JSON válido.'];
        }

        $diagnostics = $this->diagnosticarContratoManifestModulo($decoded, $modulePath);
        if ($diagnostics !== []) {
            return [
                'ok' => false,
                'error' => 'El módulo ZIP no cumple el contrato de manifiesto: ' . implode(' ', $diagnostics),
                'diagnostics' => $diagnostics,
            ];
        }

        $slug = strtolower(trim((string) ($decoded['slug'] ?? '')));
        return ['ok' => true, 'slug' => $slug, 'module_path' => $modulePath];
    }

    /** @param array<string,mixed> $manifest @return array<int,string> */
    private function diagnosticarContratoManifestModulo(array $manifest, string $modulePath): array
    {
        $errors = [];
        $slug = strtolower(trim((string) ($manifest['slug'] ?? '')));
        if (!preg_match(self::PATRON_IDENTIFICADOR, $slug)) {
            $errors[] = 'slug inválido (solo minúsculas, números y guion bajo).';
        }

        $views = $manifest['views'] ?? null;
        if (!is_array($views) || $views === []) {
            return array_merge($errors, ['views debe declarar al menos una vista.']);
        }

        $viewIds = [];
        foreach ($views as $index => $view) {
            if (!is_array($view)) {
                $errors[] = "views[{$index}] no es un objeto válido.";
                continue;
            }
            $id = strtolower(trim((string) ($view['id'] ?? '')));
            $file = trim((string) ($view['file'] ?? ''));
            if (!preg_match(self::PATRON_IDENTIFICADOR, $id)) {
                $errors[] = "views[{$index}].id es inválido.";
            } else {
                $viewIds[$id] = true;
            }
            if (!is_array($view['permissions'] ?? null) || ($view['permissions'] ?? []) === []) {
                $errors[] = "views[{$index}] debe declarar permissions no vacío.";
            }
            if (!$this->esArchivoModuloExistente($modulePath, 'views', $file)) {
                $errors[] = "views[{$index}].file no existe en views/{$file}.";
            }
        }

        if (array_key_exists('clickup_show', $manifest)) {
            $clickupShow = $manifest['clickup_show'];
            if (!is_array($clickupShow)) {
                $errors[] = 'clickup_show debe ser un objeto.';
            } else {
                $links = $clickupShow['links'] ?? [];
                if (!is_array($links) || $links === []) {
                    $errors[] = 'clickup_show.links debe ser un array no vacío.';
                } else {
                    $seenClickupViews = [];
                    foreach ($links as $index => $link) {
                        if (!is_array($link)) {
                            $errors[] = "clickup_show.links[{$index}] no es un objeto válido.";
                            continue;
                        }
                        $viewId = strtolower(trim((string) ($link['view'] ?? '')));
                        if (!isset($viewIds[$viewId])) {
                            $errors[] = "clickup_show.links[{$index}].view no corresponde a una vista declarada.";
                        } elseif (isset($seenClickupViews[$viewId])) {
                            $errors[] = "clickup_show.links[{$index}] duplica {$viewId}.";
                        }
                        $seenClickupViews[$viewId] = true;
                    }
                }
            }
        }

        $actions = $manifest['actions'] ?? [];
        if (!is_array($actions)) {
            return array_merge($errors, ['actions debe ser un array cuando se declara.']);
        }
        foreach ($actions as $index => $action) {
            if (!is_array($action)) {
                $errors[] = "actions[{$index}] no es un objeto válido.";
                continue;
            }
            $id = strtolower(trim((string) ($action['id'] ?? '')));
            $view = strtolower(trim((string) ($action['view'] ?? '')));
            $file = trim((string) ($action['file'] ?? ''));
            $permission = strtolower(trim((string) ($action['permission'] ?? '')));
            if (!preg_match('/^[a-z0-9_]+$/', $id)) {
                $errors[] = "actions[{$index}].id es inválido.";
            }
            if (!isset($viewIds[$view])) {
                $errors[] = "actions[{$index}].view no corresponde a una vista declarada.";
            }
            if (!preg_match('/^[a-z0-9_]+\.[a-z0-9_]+$/', $permission)) {
                $errors[] = "actions[{$index}].permission debe usar formato vista.permiso.";
            }
            // El defecto sale de la constante, no de un literal: el cargador
            // acepta una accion sin `methods` y le pone POST, de modo que
            // exigirlo aqui rechazaba por ZIP un modulo valido en disco.
            if ($this->normalizarMetodosHttp($action['methods'] ?? self::METODOS_HTTP_ACCION_POR_DEFECTO) === []) {
                $errors[] = "actions[{$index}].methods debe declarar métodos HTTP válidos.";
            }
            if (!$this->esArchivoModuloExistente($modulePath, 'actions', $file)) {
                $errors[] = "actions[{$index}].file no existe en actions/{$file}.";
            }
        }

        return array_values(array_unique($errors));
    }

    /**
     * Traduce el codigo de `ZipArchive::open()` a una frase que el usuario
     * pueda accionar. Sin esto el camino respondia «No se pudo abrir el ZIP»
     * tanto para un fichero truncado como para uno cifrado o ilegible.
     */
    private function explicarErrorAperturaZip(int $codigo): string
    {
        return match ($codigo) {
            \ZipArchive::ER_NOZIP => 'el archivo no es un ZIP legible, o está truncado. Comprueba que subes el .zip del módulo (no un .rar ni un .tar.gz) y que la subida terminó completa.',
            \ZipArchive::ER_INCONS, \ZipArchive::ER_CRC => 'el ZIP está dañado o incompleto. Vuelve a descargarlo o a generarlo y súbelo otra vez.',
            \ZipArchive::ER_NOENT => 'el archivo ya no está en el servidor. Vuelve a subirlo.',
            \ZipArchive::ER_OPEN, \ZipArchive::ER_READ => 'el servidor no pudo leer el archivo subido. Revisa los permisos del directorio temporal de PHP.',
            \ZipArchive::ER_MEMORY => 'el servidor se quedó sin memoria al abrirlo. Sube un ZIP más pequeño o avisa al administrador.',
            \ZipArchive::ER_INVAL => 'la ruta del archivo subido no es válida.',
            default => 'el archivador devolvió el error ' . $codigo . '. Vuelve a generar el ZIP del módulo.',
        };
    }

    /**
     * Rechaza un ZIP cuyo slug ya lo sirve otra copia con mas precedencia,
     * que es el unico caso en el que instalar habria mentido.
     *
     * La precedencia no se reimplementa aqui: se PREGUNTA al resolutor real,
     * `obtenerManifiestos()`. Ese mapa antepone los manifiestos del nucleo y,
     * entre los externos, la primera ruta de `externalModulePaths`, que es
     * siempre `modules/` antes que `MODULES_CUSTOM_PATH`. De modo que una
     * copia en `modules_custom/` NUNCA desplaza a la de `modules/` mientras
     * esta cargue: el ZIP quedaba en disco, invisible, y la respuesta decia
     * "promocionado correctamente".
     *
     * Preguntar al mapa en vez de mirar si existe la carpeta tiene una
     * consecuencia buscada: si la copia con precedencia esta rota y el
     * cargador la descarta, no figura en el mapa, gana la del ZIP y la
     * instalacion se permite, porque entonces si se sirve lo que se instala.
     *
     * @return string|null Mensaje de rechazo, o null si el ZIP se servira.
     */
    private function detectarConflictoPrecedenciaZip(string $slug, string $destination): ?string
    {
        $manifiestos = $this->obtenerManifiestos();
        $servido = $manifiestos[$slug] ?? null;
        if (!is_array($servido)) {
            return null;
        }

        $rutaServida = (string) ($servido['path'] ?? '');
        $realServida = $rutaServida !== '' ? realpath($rutaServida) : false;
        $realDestino = realpath($destination);
        if ($realServida !== false && $realDestino !== false && $realServida === $realDestino) {
            // Se sirve justo la carpeta que el ZIP va a sustituir: es una
            // actualizacion legitima y sigue su camino de backup/restauracion.
            return null;
        }

        $otroSlug = ' Si es un módulo distinto que coincide en el identificador, publica el ZIP'
            . ' con otro «slug» en su manifest.json.';
        $noSeSirve = ' No se ha copiado nada: la copia en ' . $destination
            . ' habría quedado guardada ahí sin llegar a servirse nunca.';

        if (($servido['is_core'] ?? false) === true) {
            return 'El módulo «' . $slug . '» forma parte del núcleo del CRM, que tiene precedencia sobre cualquier ZIP.'
                . $noSeSirve
                . ' El núcleo no se puede sustituir desde aquí: publica el ZIP con otro «slug» en su manifest.json.';
        }

        $rutaMostrada = $realServida !== false ? $realServida : $rutaServida;
        $mensaje = 'El módulo «' . $slug . '» ya lo sirve el CRM desde ' . $rutaMostrada
            . ', que tiene precedencia sobre ' . $destination . '.' . $noSeSirve;

        if ($this->detectarFuenteModuloExterno($rutaMostrada) === 'externo') {
            return $mensaje
                . ' Esa copia viene incluida en esta instalación del CRM y se actualiza con el CRM, no por ZIP.'
                . ' Si lo que querías era activarla, hazlo desde la lista de módulos.'
                . $otroSlug;
        }

        return $mensaje . ' Desinstala antes la copia de ' . $rutaMostrada . ' y vuelve a subir el ZIP.' . $otroSlug;
    }

    /**
     * Explica por que un modulo recien copiado no aparece en el mapa de
     * manifiestos.
     *
     * `inspeccionarPaqueteModuloExtraido()` ya valido el contrato ANTES de
     * mover nada, asi que llegar aqui significa una de tres: el manifiesto no
     * sobrevivio a la copia, el cargador `normalizarManifestExterno()` descarta
     * algo que `diagnosticarContratoManifestModulo()` acepta, o el slug ya lo
     * ocupa otro modulo. Ninguna causa se inventa: si no se identifica, se dice
     * exactamente eso en vez de acusar al manifiesto.
     *
     * @return array<int, string>
     */
    private function diagnosticarModuloInstaladoDescartado(string $destination, string $slug): array
    {
        $manifestPath = $destination . DIRECTORY_SEPARATOR . 'manifest.json';
        if (!is_file($manifestPath)) {
            return ['no se encontró manifest.json en la carpeta instalada. Vuelve a comprimir el módulo con su manifest.json en la raíz de la carpeta.'];
        }

        $raw = @file_get_contents($manifestPath);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($decoded)) {
            return ['manifest.json dejó de ser JSON válido después de copiarlo. Vuelve a generar el ZIP del módulo.'];
        }

        $errores = $this->diagnosticarContratoManifestModulo($decoded, $destination);
        if ($errores !== []) {
            return $errores;
        }

        $realDestino = realpath($destination);
        foreach ($this->externalModulePaths as $basePath) {
            $otro = $basePath . DIRECTORY_SEPARATOR . $slug;
            $realOtro = realpath($otro);
            if ($realOtro === false || $realOtro === $realDestino) {
                continue;
            }
            if (is_file($realOtro . DIRECTORY_SEPARATOR . 'manifest.json')) {
                return ['el identificador «' . $slug . '» ya lo ocupa otro módulo instalado en ' . $basePath . '. Cambia el slug del manifiesto o desinstala antes el módulo que lo ocupa.'];
            }
        }

        return ['el manifiesto cumple el contrato pero el CRM lo descartó al cargarlo. Avisa a soporte con este dato: slug=' . $slug . ', ruta=' . $destination . '.'];
    }

    private function esArchivoModuloExistente(string $modulePath, string $directory, string $file): bool
    {
        if ($file === '' || str_contains($file, '..') || str_starts_with($file, '/') || str_starts_with($file, '\\')) {
            return false;
        }
        $basePath = realpath($modulePath . DIRECTORY_SEPARATOR . $directory);
        $candidate = realpath($modulePath . DIRECTORY_SEPARATOR . $directory . DIRECTORY_SEPARATOR . $file);
        return $basePath !== false && $candidate !== false && is_file($candidate)
            && str_starts_with($candidate, $basePath . DIRECTORY_SEPARATOR);
    }

    private function moverDirectorioRecursivo(string $source, string $destination): bool
    {
        if (!is_dir($source)) {
            return false;
        }

        $destinationParent = dirname($destination);
        if (!is_dir($destinationParent) && !@mkdir($destinationParent, 0775, true) && !is_dir($destinationParent)) {
            return false;
        }

        if (@rename($source, $destination)) {
            return true;
        }

        if (!$this->copiarDirectorioRecursivo($source, $destination)) {
            return false;
        }

        $this->eliminarDirectorioRecursivo($source);
        return true;
    }

    private function generarRutaBackupModuloZip(string $destination, string $slug): string
    {
        $parent = dirname($destination);
        return $parent . DIRECTORY_SEPARATOR . '.' . $slug . '__backup_' . uniqid('', true);
    }

    private function restaurarDirectorioDesdeBackup(string $destination, string $backupPath): void
    {
        if ($backupPath === '' || !is_dir($backupPath)) {
            return;
        }
        $this->eliminarDirectorioRecursivo($destination);
        $this->moverDirectorioRecursivo($backupPath, $destination);
    }

    /**
     * Migra el contenido histórico de storage/ y uploads/ de un módulo ZIP a
     * la raíz persistente. Se copian (no se mueven) para que un rollback siga
     * siendo íntegro hasta que el update haya finalizado.
     */
    private function preservarDatosOperativosModulo(string $backupPath, string $slug): bool
    {
        if ($backupPath === '' || !is_dir($backupPath)) {
            return true;
        }

        $persistentRoot = $this->rootPath . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'media' . DIRECTORY_SEPARATOR . $slug;
        foreach (['storage' => '', 'uploads' => 'uploads'] as $legacyDirectory => $targetSuffix) {
            $source = $backupPath . DIRECTORY_SEPARATOR . $legacyDirectory;
            if (!is_dir($source)) {
                continue;
            }
            $target = $persistentRoot . ($targetSuffix !== '' ? DIRECTORY_SEPARATOR . $targetSuffix : '');
            if (!$this->copiarDirectorioRecursivo($source, $target)) {
                return false;
            }
        }

        return true;
    }

    private function copiarDirectorioRecursivo(string $source, string $destination): bool
    {
        if (!is_dir($source)) {
            return false;
        }

        if (!is_dir($destination) && !@mkdir($destination, 0775, true) && !is_dir($destination)) {
            return false;
        }

        $items = scandir($source);
        if ($items === false) {
            return false;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $from = $source . DIRECTORY_SEPARATOR . $item;
            $to = $destination . DIRECTORY_SEPARATOR . $item;

            if (is_dir($from)) {
                if (!$this->copiarDirectorioRecursivo($from, $to)) {
                    return false;
                }
                continue;
            }

            if (!@copy($from, $to)) {
                return false;
            }
        }

        return true;
    }

    private function eliminarDirectorioRecursivo(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        $items = scandir($path);
        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $fullPath = $path . DIRECTORY_SEPARATOR . $item;
            if (is_dir($fullPath)) {
                $this->eliminarDirectorioRecursivo($fullPath);
            } else {
                @unlink($fullPath);
            }
        }

        @rmdir($path);
    }

    private function validarZipModuloSeguro(\ZipArchive $zip): array
    {
        $maxEntries = 2500;
        $maxTotalBytes = 120 * 1024 * 1024;
        $maxFileBytes = 25 * 1024 * 1024;

        $numFiles = (int) $zip->numFiles;
        if ($numFiles <= 0) {
            return ['ok' => false, 'error' => 'El ZIP está vacío.'];
        }
        if ($numFiles > $maxEntries) {
            return ['ok' => false, 'error' => 'El ZIP contiene demasiados archivos para una instalación segura.'];
        }

        $totalSize = 0;
        for ($i = 0; $i < $numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if ($name === '') {
                return ['ok' => false, 'error' => 'ZIP inválido: entrada sin nombre.'];
            }

            $name = str_replace('\\', '/', $name);
            if (str_contains($name, "\0")) {
                return ['ok' => false, 'error' => 'ZIP inválido: nombre de archivo malformado.'];
            }
            if (preg_match('#^(?:/|[a-zA-Z]:/)#', $name) === 1) {
                return ['ok' => false, 'error' => 'ZIP inválido: contiene rutas absolutas.'];
            }
            foreach (explode('/', $name) as $part) {
                if ($part === '..') {
                    return ['ok' => false, 'error' => 'ZIP inválido: intento de path traversal detectado.'];
                }
            }

            $stat = $zip->statIndex($i);
            if (!is_array($stat)) {
                return ['ok' => false, 'error' => 'ZIP inválido: no se pudieron leer metadatos de una entrada.'];
            }
            $size = (int) ($stat['size'] ?? 0);
            if ($size < 0 || $size > $maxFileBytes) {
                return ['ok' => false, 'error' => 'ZIP inválido: archivo demasiado grande para instalación segura.'];
            }
            $totalSize += $size;
            if ($totalSize > $maxTotalBytes) {
                return ['ok' => false, 'error' => 'ZIP inválido: tamaño total descomprimido excede el límite seguro.'];
            }

            $external = (int) ($stat['external_attributes'] ?? 0);
            $mode = ($external >> 16) & 0xF000;
            if ($mode === 0xA000) {
                return ['ok' => false, 'error' => 'ZIP inválido: no se permiten enlaces simbólicos.'];
            }
        }

        return ['ok' => true];
    }

    private function resolverPlanInstalacion(string $slug, array $manifiestos, array $status, bool $enable): array
    {
        $installPlan = [];
        $enablePlan = [];
        $visiting = [];
        $visited = [];

        $walk = function (string $currentSlug) use (&$walk, &$installPlan, &$enablePlan, &$visiting, &$visited, $manifiestos, $status, $enable): array {
            $currentSlug = strtolower(trim($currentSlug));
            if ($currentSlug === '') {
                return ['ok' => false, 'error' => 'Slug de dependencia inválido.'];
            }
            if (isset($visited[$currentSlug])) {
                return ['ok' => true];
            }
            if (isset($visiting[$currentSlug])) {
                return ['ok' => false, 'error' => 'Dependencia circular detectada: ' . $currentSlug . '.'];
            }

            $manifest = $manifiestos[$currentSlug] ?? null;
            if (!is_array($manifest)) {
                return ['ok' => false, 'error' => 'Dependencia no encontrada en manifiestos: ' . $currentSlug . '.'];
            }

            $visiting[$currentSlug] = true;
            $dependsOn = $this->normalizarModuleSlugList($manifest['depends_on'] ?? []);
            foreach ($dependsOn as $dependencySlug) {
                $result = $walk((string) $dependencySlug);
                if (!($result['ok'] ?? false)) {
                    return $result;
                }
            }

            $conflictsWith = is_array($manifest['conflicts_with'] ?? null) ? $manifest['conflicts_with'] : [];
            foreach ($conflictsWith as $conflictSlug) {
                $conflictSlug = strtolower(trim((string) $conflictSlug));
                if ($conflictSlug === '' || !isset($manifiestos[$conflictSlug])) {
                    continue;
                }
                $conflictManifest = $manifiestos[$conflictSlug];
                $isInstalled = ($conflictManifest['is_core'] ?? false) === true || ((bool) ($status[$conflictSlug]['installed'] ?? false));
                $isEnabled = $isInstalled && (($conflictManifest['is_core'] ?? false) === true || ((bool) ($status[$conflictSlug]['enabled'] ?? false)));
                $willBeInstalled = in_array($conflictSlug, $installPlan, true);
                $willBeEnabled = $enable && ($willBeInstalled || in_array($conflictSlug, $enablePlan, true));
                if ($isEnabled || $willBeEnabled) {
                    unset($visiting[$currentSlug]);
                    return ['ok' => false, 'error' => 'Conflicto detectado con módulo activo: ' . $conflictSlug . '.'];
                }
            }

            $isCore = (bool) ($manifest['is_core'] ?? false);
            $isInstalled = $isCore || ((bool) ($status[$currentSlug]['installed'] ?? false));
            $isEnabled = $isInstalled && ($isCore || ((bool) ($status[$currentSlug]['enabled'] ?? false)));

            if (!$isCore) {
                if (!$isInstalled) {
                    $installPlan[] = $currentSlug;
                } elseif ($enable && !$isEnabled) {
                    $enablePlan[] = $currentSlug;
                }
            }

            unset($visiting[$currentSlug]);
            $visited[$currentSlug] = true;
            return ['ok' => true];
        };

        $result = $walk($slug);
        if (!($result['ok'] ?? false)) {
            return $result;
        }

        return [
            'ok' => true,
            'install' => array_values(array_unique($installPlan)),
            'enable' => array_values(array_unique($enablePlan)),
        ];
    }

    private function resolverPlanActivacion(string $slug, array $manifiestos, array $status): array
    {
        $slug = strtolower(trim($slug));
        if ($slug === '') {
            return ['ok' => false, 'error' => 'Slug de módulo inválido.'];
        }

        $enablePlan = [];
        $visiting = [];
        $visited = [];

        $walk = function (string $currentSlug) use (&$walk, &$enablePlan, &$visiting, &$visited, $manifiestos, $status): array {
            $currentSlug = strtolower(trim($currentSlug));
            if ($currentSlug === '') {
                return ['ok' => false, 'error' => 'Slug de dependencia inválido.'];
            }
            if (isset($visited[$currentSlug])) {
                return ['ok' => true];
            }
            if (isset($visiting[$currentSlug])) {
                return ['ok' => false, 'error' => 'Dependencia circular detectada: ' . $currentSlug . '.'];
            }

            $manifest = $manifiestos[$currentSlug] ?? null;
            if (!is_array($manifest)) {
                return ['ok' => false, 'error' => 'Dependencia no encontrada en manifiestos: ' . $currentSlug . '.'];
            }

            $isInstalled = ($manifest['is_core'] ?? false) === true || ((bool) ($status[$currentSlug]['installed'] ?? false));
            if (!$isInstalled) {
                return ['ok' => false, 'error' => 'Falta dependencia obligatoria instalada: ' . $currentSlug . '.'];
            }

            $visiting[$currentSlug] = true;
            $dependsOn = $this->normalizarModuleSlugList($manifest['depends_on'] ?? []);
            foreach ($dependsOn as $dependencySlug) {
                $result = $walk((string) $dependencySlug);
                if (!($result['ok'] ?? false)) {
                    return $result;
                }
            }
            unset($visiting[$currentSlug]);
            $visited[$currentSlug] = true;

            if (!($manifest['is_core'] ?? false) && !((bool) ($status[$currentSlug]['enabled'] ?? false))) {
                $enablePlan[] = $currentSlug;
            }

            return ['ok' => true];
        };

        $result = $walk($slug);
        if (!($result['ok'] ?? false)) {
            return $result;
        }

        return [
            'ok' => true,
            'enable' => array_values(array_unique($enablePlan)),
        ];
    }

    private function resolverPlanDesactivacion(string $slug, array $manifiestos, array $status): array
    {
        $slug = strtolower(trim($slug));
        if ($slug === '') {
            return ['ok' => false, 'error' => 'Slug de módulo inválido.'];
        }

        $manifest = $manifiestos[$slug] ?? null;
        if (!is_array($manifest)) {
            return ['ok' => false, 'error' => 'No se encontró el manifiesto del módulo.'];
        }
        if (!empty($manifest['is_core'])) {
            return ['ok' => false, 'error' => 'No se puede desactivar el módulo núcleo.'];
        }

        $removeSet = [];
        $collectDependents = function (string $currentSlug) use (&$collectDependents, &$removeSet, $manifiestos, $status): void {
            $currentSlug = strtolower(trim($currentSlug));
            if ($currentSlug === '' || isset($removeSet[$currentSlug])) {
                return;
            }

            $currentManifest = $manifiestos[$currentSlug] ?? null;
            if (!is_array($currentManifest) || !empty($currentManifest['is_core'])) {
                return;
            }

            $isInstalled = (bool) ($status[$currentSlug]['installed'] ?? false);
            $isEnabled = $isInstalled && (bool) ($status[$currentSlug]['enabled'] ?? false);
            if (!$isEnabled) {
                return;
            }

            $removeSet[$currentSlug] = true;

            foreach ($manifiestos as $candidateSlug => $candidateManifest) {
                $candidateSlug = strtolower(trim((string) $candidateSlug));
                if ($candidateSlug === '' || $candidateSlug === $currentSlug || isset($removeSet[$candidateSlug])) {
                    continue;
                }
                if (!is_array($candidateManifest) || !empty($candidateManifest['is_core'])) {
                    continue;
                }
                $candidateInstalled = (bool) ($status[$candidateSlug]['installed'] ?? false);
                $candidateEnabled = $candidateInstalled && (bool) ($status[$candidateSlug]['enabled'] ?? false);
                if (!$candidateEnabled) {
                    continue;
                }

                if (!$this->manifestDependsOnSlug($candidateManifest, $currentSlug)) {
                    continue;
                }

                $collectDependents($candidateSlug);
            }
        };
        $collectDependents($slug);

        $changed = true;
        while ($changed) {
            $changed = false;
            foreach (array_keys($removeSet) as $candidateSlug) {
                $candidateManifest = $manifiestos[$candidateSlug] ?? null;
                if (!is_array($candidateManifest)) {
                    continue;
                }
                $dependsOn = $this->normalizarModuleSlugList($candidateManifest['depends_on'] ?? []);
                foreach ($dependsOn as $dependencySlug) {
                    $dependencySlug = strtolower(trim((string) $dependencySlug));
                    if ($dependencySlug === '' || isset($removeSet[$dependencySlug])) {
                        continue;
                    }
                    $dependencyManifest = $manifiestos[$dependencySlug] ?? null;
                    if (!is_array($dependencyManifest) || !empty($dependencyManifest['is_core'])) {
                        continue;
                    }
                    $isInstalled = (bool) ($status[$dependencySlug]['installed'] ?? false);
                    $isEnabled = $isInstalled && (bool) ($status[$dependencySlug]['enabled'] ?? false);
                    if (!$isEnabled) {
                        continue;
                    }
                    if ($this->dependenciaTieneConsumidoresActivosFueraDelConjunto($dependencySlug, $manifiestos, $status, $removeSet)) {
                        continue;
                    }
                    $removeSet[$dependencySlug] = true;
                    $changed = true;
                }
            }
        }

        $disablePlan = [];
        $remaining = array_fill_keys(array_keys($removeSet), true);
        while ($remaining !== []) {
            $batch = [];
            foreach (array_keys($remaining) as $candidateSlug) {
                $hasEnabledDependentInsideSet = false;
                foreach (array_keys($remaining) as $otherSlug) {
                    if ($otherSlug === $candidateSlug) {
                        continue;
                    }
                    $otherManifest = $manifiestos[$otherSlug] ?? null;
                    if (!is_array($otherManifest)) {
                        continue;
                    }
                    if ($this->manifestDependsOnSlug($otherManifest, $candidateSlug)) {
                        $hasEnabledDependentInsideSet = true;
                        break;
                    }
                }

                if (!$hasEnabledDependentInsideSet) {
                    $batch[] = $candidateSlug;
                }
            }

            if ($batch === []) {
                return ['ok' => false, 'error' => 'No se pudo resolver el orden de desactivación por dependencias cruzadas.'];
            }

            sort($batch, SORT_STRING);
            foreach ($batch as $candidateSlug) {
                $disablePlan[] = $candidateSlug;
                unset($remaining[$candidateSlug]);
            }
        }

        return [
            'ok' => true,
            'disable' => array_values(array_unique($disablePlan)),
        ];
    }

    private function resolverPlanDesinstalacion(string $slug, array $manifiestos, array $status): array
    {
        $slug = strtolower(trim($slug));
        if ($slug === '') {
            return ['ok' => false, 'error' => 'Slug de módulo inválido.'];
        }

        $manifest = $manifiestos[$slug] ?? null;
        if (!is_array($manifest)) {
            return ['ok' => false, 'error' => 'No se encontró el manifiesto del módulo.'];
        }
        if (!empty($manifest['is_core'])) {
            return ['ok' => false, 'error' => 'No se puede desinstalar el módulo núcleo.'];
        }

        $removeSet = [];
        $collectDependents = function (string $currentSlug) use (&$collectDependents, &$removeSet, $manifiestos, $status): void {
            $currentSlug = strtolower(trim($currentSlug));
            if ($currentSlug === '' || isset($removeSet[$currentSlug])) {
                return;
            }

            $currentManifest = $manifiestos[$currentSlug] ?? null;
            if (!is_array($currentManifest) || !empty($currentManifest['is_core'])) {
                return;
            }

            $isInstalled = (bool) ($status[$currentSlug]['installed'] ?? false);
            if (!$isInstalled) {
                return;
            }

            $removeSet[$currentSlug] = true;

            foreach ($manifiestos as $candidateSlug => $candidateManifest) {
                $candidateSlug = strtolower(trim((string) $candidateSlug));
                if ($candidateSlug === '' || $candidateSlug === $currentSlug || isset($removeSet[$candidateSlug])) {
                    continue;
                }
                if (!is_array($candidateManifest) || !empty($candidateManifest['is_core'])) {
                    continue;
                }
                $candidateInstalled = (bool) ($status[$candidateSlug]['installed'] ?? false);
                if (!$candidateInstalled) {
                    continue;
                }

                if (!$this->manifestDependsOnSlug($candidateManifest, $currentSlug)) {
                    continue;
                }

                $collectDependents($candidateSlug);
            }
        };
        $collectDependents($slug);

        $changed = true;

        while ($changed) {
            $changed = false;
            foreach (array_keys($removeSet) as $candidateSlug) {
                $candidateManifest = $manifiestos[$candidateSlug] ?? null;
                if (!is_array($candidateManifest)) {
                    continue;
                }
                $dependsOn = $this->normalizarModuleSlugList($candidateManifest['depends_on'] ?? []);
                foreach ($dependsOn as $dependencySlug) {
                    $dependencySlug = strtolower(trim((string) $dependencySlug));
                    if ($dependencySlug === '' || isset($removeSet[$dependencySlug])) {
                        continue;
                    }
                    $dependencyManifest = $manifiestos[$dependencySlug] ?? null;
                    if (!is_array($dependencyManifest) || !empty($dependencyManifest['is_core'])) {
                        continue;
                    }
                    $isInstalled = (bool) ($status[$dependencySlug]['installed'] ?? false);
                    if (!$isInstalled) {
                        continue;
                    }
                    if ($this->dependenciaTieneConsumidoresInstaladosFueraDelConjunto($dependencySlug, $manifiestos, $status, $removeSet)) {
                        continue;
                    }
                    $removeSet[$dependencySlug] = true;
                    $changed = true;
                }
            }
        }

        $uninstallPlan = [];
        $remaining = array_fill_keys(array_keys($removeSet), true);
        while ($remaining !== []) {
            $batch = [];
            foreach (array_keys($remaining) as $candidateSlug) {
                $hasInstalledDependentInsideSet = false;
                foreach (array_keys($remaining) as $otherSlug) {
                    if ($otherSlug === $candidateSlug) {
                        continue;
                    }
                    $otherManifest = $manifiestos[$otherSlug] ?? null;
                    if (!is_array($otherManifest)) {
                        continue;
                    }
                    if ($this->manifestDependsOnSlug($otherManifest, $candidateSlug)) {
                        $hasInstalledDependentInsideSet = true;
                        break;
                    }
                }

                if (!$hasInstalledDependentInsideSet) {
                    $batch[] = $candidateSlug;
                }
            }

            if ($batch === []) {
                return ['ok' => false, 'error' => 'No se pudo resolver el orden de desinstalación por dependencias cruzadas.'];
            }

            sort($batch, SORT_STRING);
            foreach ($batch as $candidateSlug) {
                $uninstallPlan[] = $candidateSlug;
                unset($remaining[$candidateSlug]);
            }
        }

        return [
            'ok' => true,
            'uninstall' => array_values(array_unique($uninstallPlan)),
        ];
    }

    private function dependenciaTieneConsumidoresInstaladosFueraDelConjunto(string $moduleSlug, array $manifiestos, array $status, array $removeSet): bool
    {
        foreach ($manifiestos as $slug => $manifest) {
            $slug = strtolower(trim((string) $slug));
            if ($slug === '' || isset($removeSet[$slug])) {
                continue;
            }
            if (!$this->manifestDependsOnSlug($manifest, $moduleSlug)) {
                continue;
            }

            $isInstalled = ($manifest['is_core'] ?? false) === true || ((bool) ($status[$slug]['installed'] ?? false));
            if ($isInstalled) {
                return true;
            }
        }

        return false;
    }

    private function dependenciaTieneConsumidoresActivosFueraDelConjunto(string $moduleSlug, array $manifiestos, array $status, array $removeSet): bool
    {
        foreach ($manifiestos as $slug => $manifest) {
            $slug = strtolower(trim((string) $slug));
            if ($slug === '' || isset($removeSet[$slug])) {
                continue;
            }
            if (!$this->manifestDependsOnSlug($manifest, $moduleSlug)) {
                continue;
            }

            $isInstalled = ($manifest['is_core'] ?? false) === true || ((bool) ($status[$slug]['installed'] ?? false));
            $isEnabled = $isInstalled && (($manifest['is_core'] ?? false) === true || ((bool) ($status[$slug]['enabled'] ?? false)));
            if ($isEnabled) {
                return true;
            }
        }

        return false;
    }
}
