<?php
/**
 * Valida manifiestos de módulos externos para contrato mínimo de permisos.
 *
 * Reglas:
 * - view.id válido + view.permissions explícito (array no vacío).
 * - action.id/view/file válidos + action.permission explícito (formato view.perm) + methods válidos.
 * - depends_on/suggests/conflicts_with como arrays de slugs válidos.
 * - provides/consumes como arrays de capacidades (dot notation) válidas.
 * - Todos los ficheros declarados existen en el subdirectorio canónico del módulo.
 * - No hay IDs duplicados que el runtime pudiera descartar silenciosamente.
 *
 * Los patrones de identificador y de clave de permiso NO se reescriben aqui:
 * se leen de App\Modulos\GestorModulos, que es quien decide en ejecucion. Un
 * validador que aplica un criterio propio aprueba manifiestos que la aplicacion
 * rechaza, y eso es peor que no validar.
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$defaultModulesDir = $root . DIRECTORY_SEPARATOR . 'modules';
// Un primer argumento permite validar otro arbol de modulos (MODULES_CUSTOM_PATH,
// un paquete recien extraido o un fixture de prueba) sin tocar el arbol real.
$modulesDir = isset($argv[1]) && trim((string) $argv[1]) !== ''
    ? rtrim((string) $argv[1], DIRECTORY_SEPARATOR)
    : $defaultModulesDir;
// Un segundo argumento apunta la linea base de conformidad de UI a otro
// fichero. Sin el, el trinquete de UI solo corre sobre el arbol real (igual
// que la auditoria de almacenamiento de mas abajo): un arbol ajeno medido
// contra la linea base de este repositorio saldria entero como «paquetes
// nuevos con deuda», que seria ruido, no un hallazgo.
$uiBaselineFile = isset($argv[2]) && trim((string) $argv[2]) !== '' ? trim((string) $argv[2]) : null;

require_once $root . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Modulos'
    . DIRECTORY_SEPARATOR . 'GestorModulos.php';
require_once $root . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Modulos'
    . DIRECTORY_SEPARATOR . 'ModuleApiRegistry.php';
// Mismo criterio que aplica el cargador: `normalizarSuperficiesCamposPersonalizados()`
// llama a esta misma clase. Un validador con reglas propias aprobaria superficies
// que la aplicacion descarta.
require_once $root . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'CustomFields'
    . DIRECTORY_SEPARATOR . 'CustomFieldSurfaceRegistry.php';
// Y el servicio, que es quien decide el criterio de `custom_fields` y de
// `custom_field_sections` (fase 4). Mismo motivo: un validador con reglas
// propias aprobaria definiciones que la aplicacion no llega a dar de alta.
require_once $root . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'CustomFields'
    . DIRECTORY_SEPARATOR . 'CustomFieldService.php';

/** Mismo criterio que router.php, admin.php y normalizarManifestExterno(). */
$idPattern = \App\Modulos\GestorModulos::PATRON_IDENTIFICADOR;
/** Mismo criterio con el que se siembra module_group_permissions. */
$permissionKeyPattern = \App\Modulos\GestorModulos::PATRON_CLAVE_PERMISO;

if (!is_dir($modulesDir)) {
    fwrite(STDERR, "No existe directorio modules/\n");
    exit(1);
}

$manifestFiles = [];
$iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($modulesDir));
foreach ($iter as $fileInfo) {
    if (!$fileInfo instanceof SplFileInfo || !$fileInfo->isFile()) {
        continue;
    }
    if (strtolower($fileInfo->getFilename()) === 'manifest.json') {
        $manifestFiles[] = $fileInfo->getPathname();
    }
}

sort($manifestFiles);
$errors = [];
$warnings = [];
$validMethods = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];
$capabilityPattern = '/^[a-z0-9_]+(?:\.[a-z0-9_]+)+$/';
$staffMobileScreenTypes = ['time_clock_v1', 'list_v1', 'form_v1', 'route_execution_v1', 'workshop_v1', 'vehicle_capture_v1', 'energy_contracts_v1'];
$agentApiMethods = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];

foreach (['router.php', 'index.php', 'public.php', 'api.php', 'webhook.php'] as $sharedEntrypoint) {
    $sharedEntrypointPath = $modulesDir . DIRECTORY_SEPARATOR . $sharedEntrypoint;
    if (is_file($sharedEntrypointPath)) {
        $errors[] = "{$sharedEntrypointPath}: modules/ no admite entrypoints compartidos; debe vivir en el core.";
    }
}

foreach ($manifestFiles as $manifestPath) {
    $modulePath = dirname($manifestPath);
    $moduleRouter = $modulePath . DIRECTORY_SEPARATOR . 'router.php';
    if (is_file($moduleRouter)) {
        $errors[] = "{$moduleRouter}: un módulo externo no puede declarar un router propio; el core despacha views/actions desde manifest.json.";
    }
    $raw = (string) file_get_contents($manifestPath);
    $json = json_decode($raw, true);
    if (!is_array($json)) {
        $errors[] = "{$manifestPath}: JSON inválido.";
        continue;
    }

    $slug = strtolower(trim((string) ($json['slug'] ?? '')));
    if (!preg_match($idPattern, $slug)) {
        $errors[] = "{$manifestPath}: slug inválido.";
    }

    // El runtime solo carga modules/<slug>/manifest.json: obtenerManifiestosExternos()
    // hace un unico scandir sin recursion. Un manifiesto mas profundo nunca se
    // lee, asi que sus reglas duras se degradan a aviso.
    $isRuntimeLoaded = dirname($modulePath) === $modulesDir;
    if (!$isRuntimeLoaded) {
        $warnings[] = "{$manifestPath}: el runtime no carga este manifiesto (solo lee modules/<slug>/manifest.json).";
    }

    $views = is_array($json['views'] ?? null) ? $json['views'] : [];
    $actions = is_array($json['actions'] ?? null) ? $json['actions'] : [];
    $viewIds = [];
    $menuViewIds = [];
    $usableViews = 0;
    $actionKeys = [];
    $mountKeys = [];
    $hookKeys = [];

    foreach ($views as $idx => $view) {
        if (!is_array($view)) {
            $errors[] = "{$manifestPath}: views[{$idx}] debe ser objeto.";
            continue;
        }
        $viewId = strtolower(trim((string) ($view['id'] ?? '')));
        if (!preg_match($idPattern, $viewId)) {
            $errors[] = "{$manifestPath}: views[{$idx}].id inválido.";
            continue;
        }
        $viewIds[$viewId] = true;

        $viewUsable = true;

        // normalizarIconoSidebarKey() solo admite [a-z0-9_]: un icono con guion
        // se descarta y el sidebar cae a adivinar por palabras clave.
        $viewIcon = strtolower(trim((string) ($view['icon'] ?? '')));
        if ($viewIcon !== '' && !preg_match($idPattern, $viewIcon)) {
            $warnings[] = "{$manifestPath}: views[{$idx}] ({$viewId}) icon '{$viewIcon}' se descarta; el sidebar adivinara el icono.";
        }

        $viewFile = trim((string) ($view['file'] ?? ''));
        if ($viewFile === '' || str_contains($viewFile, '..') || !is_file($modulePath . '/views/' . $viewFile)) {
            $errors[] = "{$manifestPath}: views[{$idx}] ({$viewId}) debe apuntar a un fichero existente dentro de views/.";
            $viewUsable = false;
        }

        if (!array_key_exists('permissions', $view) || !is_array($view['permissions']) || count($view['permissions']) === 0) {
            $errors[] = "{$manifestPath}: views[{$idx}] ({$viewId}) debe declarar permissions[] explícito; una lista vacía descarta la vista en silencio.";
            continue;
        }

        // normalizarPermisos() descarta cada token que no encaje y cae a ['ver']
        // sin avisar: la clave derivada nunca llega a module_group_permissions.
        // Por eso se exige que TODOS los tokens sean válidos, no solo uno.
        foreach ($view['permissions'] as $permIdx => $perm) {
            $perm = strtolower(trim((string) $perm));
            if (!preg_match($idPattern, $perm)) {
                $errors[] = "{$manifestPath}: views[{$idx}] ({$viewId}) permissions[{$permIdx}] inválido ({$perm}); el runtime lo descarta sin traza.";
                $viewUsable = false;
            }
        }

        if ($viewUsable) {
            $usableViews++;
            if (!empty($view['menu'])) {
                $menuViewIds[$viewId] = true;
            }
        }

    }

    foreach ($views as $idx => $view) {
        if (!is_array($view)) {
            continue;
        }
        $viewId = strtolower(trim((string) ($view['id'] ?? '')));
        $parentView = strtolower(trim((string) ($view['parent_view'] ?? '')));
        if ($parentView !== '' && ($parentView === $viewId || !isset($viewIds[$parentView]))) {
            $errors[] = "{$manifestPath}: views[{$idx}] ({$viewId}) parent_view '{$parentView}' debe referir otra vista declarada del mismo módulo.";
        }
    }

    if (array_key_exists('module_api', $json)) {
        if (!is_array($json['module_api'])) {
            $errors[] = "{$manifestPath}: module_api debe ser objeto.";
        } else {
            $moduleApi = \App\Modulos\ModuleApiRegistry::normalizeDeclaration($slug, $json['module_api']);
            foreach ($moduleApi['errors'] as $moduleApiError) {
                $errors[] = "{$manifestPath}: module_api: {$moduleApiError}";
            }
        }
    }

    // normalizarManifestExterno() devuelve null si no queda ninguna vista
    // utilizable: el módulo entero desaparece del CRM sin una sola llamada a
    // error_log. El validador es el único sitio donde eso puede verse.
    if ($usableViews === 0) {
        $message = "{$manifestPath}: ninguna vista utilizable; el módulo entero desaparece del CRM sin traza.";
        if ($isRuntimeLoaded) {
            $errors[] = $message;
        } else {
            $warnings[] = $message;
        }
    }

    if (array_key_exists('clickup_show', $json)) {
        // normalizarManifestExterno() no copia clickup_show al manifiesto
        // normalizado, así que resolverEnlacesClickupShow() siempre ve [] y cae
        // al fallback de las 6 primeras vistas de menú. Validarlo como si
        // decidiera algo es exactamente el falso verde que hay que nombrar.
        $warnings[] = "{$manifestPath}: clickup_show es un no-op en un módulo externo; el gestor no lo propaga y el sidebar usa el fallback de vistas de menú.";
        $clickupShow = $json['clickup_show'];
        if (!is_array($clickupShow)) {
            $errors[] = "{$manifestPath}: clickup_show debe ser objeto.";
        } else {
            $links = $clickupShow['links'] ?? [];
            if (!is_array($links) || $links === []) {
                $errors[] = "{$manifestPath}: clickup_show.links debe ser un array no vacío.";
            } else {
                $clickupViews = [];
                foreach ($links as $idx => $link) {
                    if (!is_array($link)) {
                        $errors[] = "{$manifestPath}: clickup_show.links[{$idx}] debe ser objeto.";
                        continue;
                    }
                    $linkView = strtolower(trim((string) ($link['view'] ?? '')));
                    if (!isset($viewIds[$linkView])) {
                        $errors[] = "{$manifestPath}: clickup_show.links[{$idx}].view debe referenciar una vista declarada.";
                    } elseif (isset($clickupViews[$linkView])) {
                        $errors[] = "{$manifestPath}: clickup_show.links[{$idx}] duplica la vista {$linkView}.";
                    }
                    $clickupViews[$linkView] = true;
                    if (array_key_exists('label', $link) && trim((string) $link['label']) === '') {
                        $errors[] = "{$manifestPath}: clickup_show.links[{$idx}].label no puede estar vacío.";
                    }
                    if (array_key_exists('icon', $link) && !preg_match($idPattern, strtolower(trim((string) $link['icon'])))) {
                        $errors[] = "{$manifestPath}: clickup_show.links[{$idx}].icon inválido.";
                    }
                    if (array_key_exists('order', $link) && !is_numeric($link['order'])) {
                        $errors[] = "{$manifestPath}: clickup_show.links[{$idx}].order debe ser numérico.";
                    }
                }
            }
        }
    }

    foreach ($actions as $idx => $action) {
        if (!is_array($action)) {
            $errors[] = "{$manifestPath}: actions[{$idx}] debe ser objeto.";
            continue;
        }

        $actionId = strtolower(trim((string) ($action['id'] ?? '')));
        $actionView = strtolower(trim((string) ($action['view'] ?? '')));
        $actionFile = trim((string) ($action['file'] ?? ''));
        $actionPermission = strtolower(trim((string) ($action['permission'] ?? '')));
        $methods = is_array($action['methods'] ?? null) ? $action['methods'] : [];

        if (!preg_match($idPattern, $actionId)) {
            $errors[] = "{$manifestPath}: actions[{$idx}].id inválido.";
        }
        if (!isset($viewIds[$actionView])) {
            $errors[] = "{$manifestPath}: actions[{$idx}] referencia view inexistente ({$actionView}).";
        }
        if ($actionFile === '') {
            $errors[] = "{$manifestPath}: actions[{$idx}] file vacío.";
        } elseif (str_contains($actionFile, '..') || !is_file($modulePath . '/actions/' . $actionFile)) {
            $errors[] = "{$manifestPath}: actions[{$idx}] debe apuntar a un fichero existente dentro de actions/.";
        }
        $actionKey = $actionView . '::' . $actionId;
        if (isset($actionKeys[$actionKey])) {
            $errors[] = "{$manifestPath}: actions[{$idx}] duplica {$actionKey}.";
        }
        $actionKeys[$actionKey] = true;
        if (!preg_match($permissionKeyPattern, $actionPermission)) {
            $errors[] = "{$manifestPath}: actions[{$idx}] ({$actionId}) permission inválido o ausente; sin fila en module_group_permissions queda denegado para siempre.";
        }
        if ($methods === []) {
            $errors[] = "{$manifestPath}: actions[{$idx}] ({$actionId}) methods[] vacío.";
        } else {
            foreach ($methods as $method) {
                $method = strtoupper(trim((string) $method));
                if (!in_array($method, $validMethods, true)) {
                    $errors[] = "{$manifestPath}: actions[{$idx}] ({$actionId}) método inválido ({$method}).";
                }
            }
        }
    }

    if (array_key_exists('staff_mobile', $json)) {
        $staffMobile = $json['staff_mobile'];
        if (!is_array($staffMobile)) {
            $errors[] = "{$manifestPath}: staff_mobile debe ser objeto.";
        } else {
            $version = (int) ($staffMobile['version'] ?? 0);
            $title = trim((string) ($staffMobile['title'] ?? ''));
            $icon = strtolower(trim((string) ($staffMobile['icon'] ?? '')));
            $permission = strtolower(trim((string) ($staffMobile['permission'] ?? '')));
            $screenType = strtolower(trim((string) ($staffMobile['screen_type'] ?? '')));
            $capabilities = $staffMobile['capabilities'] ?? [];
            $adapter = trim((string) ($staffMobile['adapter'] ?? ''));
            $operations = $staffMobile['operations'] ?? [];

            if ($version !== 1) {
                $errors[] = "{$manifestPath}: staff_mobile.version debe ser 1.";
            }
            if ($title === '') {
                $errors[] = "{$manifestPath}: staff_mobile.title es obligatorio.";
            }
            if (!preg_match($idPattern, $icon)) {
                $errors[] = "{$manifestPath}: staff_mobile.icon inválido.";
            }
            if (!preg_match($permissionKeyPattern, $permission)) {
                $errors[] = "{$manifestPath}: staff_mobile.permission inválido.";
            } elseif (!isset($viewIds[explode('.', $permission, 2)[0]])) {
                $errors[] = "{$manifestPath}: staff_mobile.permission debe pertenecer a una view declarada.";
            }
            if (!in_array($screenType, $staffMobileScreenTypes, true)) {
                $errors[] = "{$manifestPath}: staff_mobile.screen_type no está soportado.";
            }
            if (!is_array($capabilities)) {
                $errors[] = "{$manifestPath}: staff_mobile.capabilities debe ser array.";
            } else {
                foreach ($capabilities as $capabilityIdx => $capability) {
                    if (!preg_match($idPattern, strtolower(trim((string) $capability)))) {
                        $errors[] = "{$manifestPath}: staff_mobile.capabilities[{$capabilityIdx}] inválida.";
                    }
                }
            }
            if ($adapter !== '' && (!preg_match('#^[A-Za-z0-9_./-]+\.php$#', $adapter) || str_contains($adapter, '..'))) {
                $errors[] = "{$manifestPath}: staff_mobile.adapter inválido.";
            }
            if (!is_array($operations)) {
                $errors[] = "{$manifestPath}: staff_mobile.operations debe ser array.";
            } else {
                foreach ($operations as $operationIdx => $operation) {
                    if (!is_array($operation)) {
                        $errors[] = "{$manifestPath}: staff_mobile.operations[{$operationIdx}] debe ser objeto.";
                        continue;
                    }
                    $operationId = strtolower(trim((string) ($operation['id'] ?? '')));
                    $operationPermission = strtolower(trim((string) ($operation['permission'] ?? '')));
                    $operationMethods = is_array($operation['methods'] ?? null) ? $operation['methods'] : [];
                    if (!preg_match($idPattern, $operationId)) {
                        $errors[] = "{$manifestPath}: staff_mobile.operations[{$operationIdx}].id inválido.";
                    }
                    if (!preg_match($permissionKeyPattern, $operationPermission)) {
                        $errors[] = "{$manifestPath}: staff_mobile.operations[{$operationIdx}].permission inválido.";
                    } elseif (!isset($viewIds[explode('.', $operationPermission, 2)[0]])) {
                        $errors[] = "{$manifestPath}: staff_mobile.operations[{$operationIdx}].permission debe pertenecer a una view declarada.";
                    }
                    if ($operationMethods === []) {
                        $errors[] = "{$manifestPath}: staff_mobile.operations[{$operationIdx}].methods no puede estar vacío.";
                    }
                    foreach ($operationMethods as $operationMethod) {
                        if (!in_array(strtoupper(trim((string) $operationMethod)), $validMethods, true)) {
                            $errors[] = "{$manifestPath}: staff_mobile.operations[{$operationIdx}] método inválido.";
                        }
                    }
                }
            }
        }
    }

    foreach (['depends_on', 'suggests', 'conflicts_with'] as $listKey) {
        if (!array_key_exists($listKey, $json)) {
            continue;
        }
        if (!is_array($json[$listKey])) {
            $errors[] = "{$manifestPath}: {$listKey} debe ser array.";
            continue;
        }
        foreach ($json[$listKey] as $depIdx => $depSlug) {
            $depSlug = strtolower(trim((string) $depSlug));
            if (!preg_match($idPattern, $depSlug)) {
                $errors[] = "{$manifestPath}: {$listKey}[{$depIdx}] slug inválido.";
            }
            if ($depSlug === $slug) {
                $errors[] = "{$manifestPath}: {$listKey}[{$depIdx}] no puede apuntar al propio módulo.";
            }
        }
    }

    foreach (['provides', 'consumes'] as $capKey) {
        if (!array_key_exists($capKey, $json)) {
            continue;
        }
        if (!is_array($json[$capKey])) {
            $errors[] = "{$manifestPath}: {$capKey} debe ser array.";
            continue;
        }
        foreach ($json[$capKey] as $capIdx => $capability) {
            $capability = strtolower(trim((string) $capability));
            if (!preg_match($capabilityPattern, $capability)) {
                $errors[] = "{$manifestPath}: {$capKey}[{$capIdx}] capacidad inválida.";
            }
        }
    }

    $hooks = is_array($json['hooks'] ?? null) ? $json['hooks'] : [];

    if (array_key_exists('companion_api', $json)) {
        $companionApi = $json['companion_api'];
        if (!is_array($companionApi)) {
            $errors[] = "{$manifestPath}: companion_api debe ser objeto.";
        } else {
            if ((int) ($companionApi['version'] ?? 0) !== 1) {
                $errors[] = "{$manifestPath}: companion_api.version debe ser 1.";
            }
            $adapter = trim((string) ($companionApi['adapter'] ?? ''));
            if ($adapter === '' || !preg_match('#^[A-Za-z0-9_./-]+\.php$#', $adapter) || str_contains($adapter, '..')) {
                $errors[] = "{$manifestPath}: companion_api.adapter inválido.";
            } elseif (!is_file($modulePath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $adapter))) {
                $errors[] = "{$manifestPath}: companion_api.adapter no existe dentro del módulo.";
            }
            $operations = $companionApi['operations'] ?? null;
            if (!is_array($operations) || $operations === []) {
                $errors[] = "{$manifestPath}: companion_api.operations debe ser un array no vacío.";
            } else {
                $operationIds = [];
                foreach ($operations as $operationIdx => $operation) {
                    if (!is_array($operation)) {
                        $errors[] = "{$manifestPath}: companion_api.operations[{$operationIdx}] debe ser objeto.";
                        continue;
                    }
                    $operationId = strtolower(trim((string) ($operation['id'] ?? '')));
                    if (!preg_match($idPattern, $operationId)) {
                        $errors[] = "{$manifestPath}: companion_api.operations[{$operationIdx}].id inválido.";
                    } elseif (isset($operationIds[$operationId])) {
                        $errors[] = "{$manifestPath}: companion_api.operations[{$operationIdx}] duplica {$operationId}.";
                    }
                    $operationIds[$operationId] = true;
                    $methods = is_array($operation['methods'] ?? null) ? $operation['methods'] : [];
                    if ($methods === []) {
                        $errors[] = "{$manifestPath}: companion_api.operations[{$operationIdx}].methods no puede estar vacío.";
                    }
                    foreach ($methods as $method) {
                        $method = strtoupper(trim((string) $method));
                        if (!in_array($method, $validMethods, true)) {
                            $errors[] = "{$manifestPath}: companion_api.operations[{$operationIdx}] método inválido ({$method}).";
                        }
                    }
                }
            }
        }
    }

    $agentApi = null;
    if (array_key_exists('agent_api', $json)) {
        $agentApi = $json['agent_api'];
    } elseif (array_key_exists('agent_manifest', $json)) {
        $agentApi = $json['agent_manifest'];
    }
    if ($agentApi !== null) {
        if (!is_array($agentApi)) {
            $errors[] = "{$manifestPath}: agent_api debe ser objeto.";
        } else {
            if (isset($json['agent_api']) && (int) ($agentApi['version'] ?? 1) !== 1) {
                $errors[] = "{$manifestPath}: agent_api.version debe ser 1.";
            }
            foreach (['entities', 'events', 'search_fields'] as $key) {
                if (array_key_exists($key, $agentApi) && !is_array($agentApi[$key])) {
                    $errors[] = "{$manifestPath}: agent_api.{$key} debe ser array.";
                }
            }
            foreach (['read_models', 'read_endpoints', 'actions'] as $key) {
                if (array_key_exists($key, $agentApi) && !is_array($agentApi[$key])) {
                    $errors[] = "{$manifestPath}: agent_api.{$key} debe ser array.";
                }
            }
            foreach ((array) ($agentApi['read_endpoints'] ?? []) as $idx => $endpoint) {
                if (!is_array($endpoint)) {
                    $errors[] = "{$manifestPath}: agent_api.read_endpoints[{$idx}] debe ser objeto.";
                    continue;
                }
                $method = strtoupper(trim((string) ($endpoint['method'] ?? '')));
                $path = trim((string) ($endpoint['path'] ?? ''));
                if (!in_array($method, $agentApiMethods, true)) {
                    $errors[] = "{$manifestPath}: agent_api.read_endpoints[{$idx}].method inválido.";
                }
                if ($path === '' || !str_starts_with($path, '/api/v1/agent/modules/' . $slug . '/')) {
                    $errors[] = "{$manifestPath}: agent_api.read_endpoints[{$idx}].path debe apuntar al namespace agent del propio módulo.";
                }
            }
            foreach ((array) ($agentApi['actions'] ?? []) as $idx => $action) {
                if (!is_array($action) || !preg_match($idPattern, strtolower(trim((string) ($action['id'] ?? ''))))) {
                    $errors[] = "{$manifestPath}: agent_api.actions[{$idx}].id inválido.";
                }
            }
        }
    }
    /* ---------------------------------------------------------------------
     * SUPERFICIES DE CAMPOS PERSONALIZADOS.
     *
     * La clave `custom_field_surfaces` es la via por la que un modulo se declara
     * editable desde la zona de campos. Se valida con el MISMO normalizador que
     * usa el cargador, y todo lo que alli se descarta sale aqui como ERROR: es la
     * unica clave del manifiesto que no falla en silencio, y esa es la gracia.
     * ------------------------------------------------------------------ */
    // Se reinicia en cada manifiesto: es una variable de bucle, y arrastrar las
    // superficies del paquete anterior habilitaria aqui `entity_type` que este
    // no ha declarado.
    $ownSurfaces = [];
    if (array_key_exists('custom_field_surfaces', $json)) {
        $surfaceResult = \App\CustomFields\CustomFieldSurfaceRegistry::normalizeManifestKey(
            $json['custom_field_surfaces'],
            $slug,
            $viewIds
        );
        $ownSurfaces = $surfaceResult['surfaces'];
        foreach ($surfaceResult['errors'] as $surfaceError) {
            $errors[] = "{$manifestPath}: {$surfaceError}";
        }
        foreach ($surfaceResult['surfaces'] as $surfaceEntry) {
            // La tabla se lee del esquema vivo en ejecucion, asi que aqui no se
            // puede comprobar que exista; lo que si se puede es avisar de que el
            // modulo tiene que crearla en su install SQL o la superficie saldra
            // sin campos fijos.
            $surfaceTable = (string) ($surfaceEntry['table'] ?? '');
            $installFiles = array_filter([
                $modulePath . '/db/install.mysql.sql',
                $modulePath . '/db/install.sqlite.sql',
                $modulePath . '/db/install.sql',
            ], 'is_file');
            $tableDeclared = false;
            foreach ($installFiles as $installFile) {
                if (str_contains((string) file_get_contents($installFile), $surfaceTable)) {
                    $tableDeclared = true;
                    break;
                }
            }
            if ($installFiles !== [] && !$tableDeclared) {
                $warnings[] = "{$manifestPath}: custom_field_surfaces declara la tabla '{$surfaceTable}',"
                    . ' que no aparece en el SQL de instalación del módulo; la superficie se listará sin campos fijos.';
            }
        }
    }

    /* ---------------------------------------------------------------------
     * DEFINICIONES Y SECCIONES DECLARADAS (fase 4).
     *
     * Mismo trato y mismo normalizador que las superficies: lo que el cargador
     * descarta sale aqui como ERROR. Y la lista de `entity_type` permitidos se
     * calcula con `manifestEntityTypeWhitelist()`, o sea CON LAS SUPERFICIES YA
     * NORMALIZADAS de este mismo manifiesto: una superficie mal declarada no
     * habilita los campos que cuelgan de ella, que es lo correcto -si la
     * superficie no entra, sus campos tampoco deben-.
     * ------------------------------------------------------------------ */
    if (array_key_exists('custom_fields', $json) || array_key_exists('custom_field_sections', $json)) {
        $allowedEntityTypes = \App\CustomFields\CustomFieldSurfaceRegistry::manifestEntityTypeWhitelist($ownSurfaces);
        $declaredSections = [];

        if (array_key_exists('custom_field_sections', $json)) {
            $sectionResult = \App\CustomFields\CustomFieldService::normalizeManifestSections(
                $json['custom_field_sections'],
                $slug,
                $allowedEntityTypes
            );
            $declaredSections = $sectionResult['sections'];
            foreach ($sectionResult['errors'] as $sectionError) {
                $errors[] = "{$manifestPath}: {$sectionError}";
            }
        }

        if (array_key_exists('custom_fields', $json)) {
            $definitionResult = \App\CustomFields\CustomFieldService::normalizeManifestDefinitions(
                $json['custom_fields'],
                $slug,
                $allowedEntityTypes
            );
            foreach ($definitionResult['errors'] as $definitionError) {
                $errors[] = "{$manifestPath}: {$definitionError}";
            }

            // Lo que el normalizador NO puede ver porque es puro: la trampa de
            // identidad. `upsertDefinition()` rechaza en ejecucion toda clave o
            // etiqueta que `identityKind()` lea como tipo de documento,
            // nacionalidad o IBAN -esos tres viven en columnas nativas y un
            // campo personalizado con ese nombre se pinta, se rellena y su valor
            // no se guarda-. Avisarlo aqui evita descubrirlo en el log de
            // produccion.
            foreach ($definitionResult['definitions'] as $definitionEntry) {
                $identityKind = \App\CustomFields\CustomFieldService::identityKind($definitionEntry);
                if ($identityKind !== '') {
                    $errors[] = "{$manifestPath}: custom_fields declara `"
                        . (string) $definitionEntry['field_key'] . '` y el core rechazara darla de alta. '
                        . \App\CustomFields\CustomFieldService::identityRejectionMessage(
                            $identityKind,
                            (string) $definitionEntry['field_key'],
                            (string) $definitionEntry['label']
                        );
                }
            }

            // Una seccion nombrada y no declarada NO es un error -se pinta con
            // la etiqueta derivada de la clave, que es el contrato de la fase 1-,
            // pero casi siempre es un olvido.
            $declaredSectionKeys = [];
            foreach ($declaredSections as $sectionEntry) {
                $declaredSectionKeys[(string) $sectionEntry['entity_type'] . '::' . (string) $sectionEntry['section_key']] = true;
            }
            foreach ($definitionResult['definitions'] as $definitionEntry) {
                $sectionKey = (string) $definitionEntry['section_key'];
                if ($sectionKey === \App\CustomFields\CustomFieldService::DEFAULT_SECTION_KEY) {
                    continue;
                }
                if (!isset($declaredSectionKeys[(string) $definitionEntry['entity_type'] . '::' . $sectionKey])) {
                    $warnings[] = "{$manifestPath}: custom_fields[`" . (string) $definitionEntry['field_key']
                        . "`] nombra la sección '{$sectionKey}', que no está en custom_field_sections;"
                        . ' se pintará con la etiqueta derivada de la clave.';
                }
            }
        }
    }

    foreach ($hooks as $idx => $hook) {
        if (!is_array($hook)) {
            $errors[] = "{$manifestPath}: hooks[{$idx}] debe ser objeto.";
            continue;
        }
        $hookId = strtolower(trim((string) ($hook['id'] ?? '')));
        $hookAnchor = strtolower(trim((string) ($hook['anchor'] ?? '')));
        $hookFile = trim((string) ($hook['file'] ?? ''));
        if (!preg_match($idPattern, $hookId)) {
            $errors[] = "{$manifestPath}: hooks[{$idx}].id inválido.";
        }
        if (!preg_match('/^[a-z0-9_]+(?:\.[a-z0-9_]+)*$/', $hookAnchor)) {
            $errors[] = "{$manifestPath}: hooks[{$idx}] anchor inválido.";
        }
        if ($hookFile === '') {
            $errors[] = "{$manifestPath}: hooks[{$idx}] file vacío.";
        } elseif (str_contains($hookFile, '..') || !is_file($modulePath . '/hooks/' . $hookFile)) {
            $errors[] = "{$manifestPath}: hooks[{$idx}] debe apuntar a un fichero existente dentro de hooks/.";
        }
        $hookKey = $hookAnchor . '::' . $hookId;
        if (isset($hookKeys[$hookKey])) {
            $errors[] = "{$manifestPath}: hooks[{$idx}] duplica {$hookKey}.";
        }
        $hookKeys[$hookKey] = true;
    }

    $mounts = is_array($json['mounts'] ?? null) ? $json['mounts'] : [];
    foreach ($mounts as $idx => $mount) {
        if (!is_array($mount)) {
            $errors[] = "{$manifestPath}: mounts[{$idx}] debe ser objeto.";
            continue;
        }
        $mountId = strtolower(trim((string) ($mount['id'] ?? '')));
        $mountPoint = strtolower(trim((string) ($mount['point'] ?? '')));
        $mountFile = trim((string) ($mount['file'] ?? ''));
        if (!preg_match($idPattern, $mountId) || !preg_match('/^[a-z0-9_]+(?:\.[a-z0-9_]+)+$/', $mountPoint)) {
            $errors[] = "{$manifestPath}: mounts[{$idx}] id o point inválido.";
        }
        if ($mountFile === '' || str_contains($mountFile, '..') || !is_file($modulePath . '/mounts/' . $mountFile)) {
            $errors[] = "{$manifestPath}: mounts[{$idx}] debe apuntar a un fichero existente dentro de mounts/.";
        } elseif ($mountPoint === 'sidebar.main') {
            $mountSource = file_get_contents($modulePath . '/mounts/' . $mountFile);
            if (!is_string($mountSource)) {
                $errors[] = "{$manifestPath}: mounts[{$idx}] no se pudo leer para validar su navegación.";
            } elseif (preg_match_all('/(?:href|hx-get)\\s*=\\s*["\\\'][^"\\\']*[?&]view=([a-z0-9_]+)/i', $mountSource, $mountTargets) > 0) {
                foreach (array_unique(array_map('strtolower', $mountTargets[1])) as $mountTarget) {
                    if (isset($menuViewIds[$mountTarget])) {
                        $errors[] = "{$manifestPath}: mounts[{$idx}] repite la vista de menú {$mountTarget}; usar menu:false para esa vista o retirar el mount primario.";
                    }
                }
            }
        }
        // El runtime descarta el montaje entero, en silencio, si permission,
        // tab_id o widget_id no encajan.
        $mountPermission = strtolower(trim((string) ($mount['permission'] ?? '')));
        if ($mountPermission !== '' && !preg_match($permissionKeyPattern, $mountPermission)) {
            $errors[] = "{$manifestPath}: mounts[{$idx}] permission inválido ({$mountPermission}); el runtime descarta el montaje sin traza.";
        }
        foreach (['tab_id', 'widget_id'] as $mountKeyName) {
            $mountKeyValue = strtolower(trim((string) ($mount[$mountKeyName] ?? '')));
            if ($mountKeyValue !== '' && !preg_match($idPattern, $mountKeyValue)) {
                $errors[] = "{$manifestPath}: mounts[{$idx}].{$mountKeyName} inválido ({$mountKeyValue}); el runtime descarta el montaje sin traza.";
            }
        }
        $mountSize = strtolower(trim((string) ($mount['size'] ?? 'small')));
        if (!in_array($mountSize, ['small', 'wide'], true)) {
            $warnings[] = "{$manifestPath}: mounts[{$idx}] size '{$mountSize}' no existe; el runtime lo reescribe a 'small' sin avisar.";
        }
        $mountKey = $mountPoint . '::' . $mountId;
        if (isset($mountKeys[$mountKey])) {
            $errors[] = "{$manifestPath}: mounts[{$idx}] duplica {$mountKey}.";
        }
        $mountKeys[$mountKey] = true;
    }

    $publicEndpoints = is_array($json['public_endpoints'] ?? null) ? $json['public_endpoints'] : [];
    $publicEndpointIds = [];
    foreach ($publicEndpoints as $idx => $endpoint) {
        if (!is_array($endpoint)) {
            $errors[] = "{$manifestPath}: public_endpoints[{$idx}] debe ser objeto.";
            continue;
        }
        $endpointId = strtolower(trim((string) ($endpoint['id'] ?? '')));
        $endpointFile = trim((string) ($endpoint['file'] ?? ''));
        $endpointMethods = is_array($endpoint['methods'] ?? null) ? $endpoint['methods'] : [];
        if (!preg_match($idPattern, $endpointId)) {
            $errors[] = "{$manifestPath}: public_endpoints[{$idx}].id inválido.";
        }
        if ($endpointFile === '' || !str_starts_with($endpointFile, 'public/') || str_contains($endpointFile, '..') || !is_file($modulePath . '/' . $endpointFile)) {
            $errors[] = "{$manifestPath}: public_endpoints[{$idx}] debe apuntar a un fichero existente dentro de public/.";
        }
        if ($endpointMethods === []) {
            $errors[] = "{$manifestPath}: public_endpoints[{$idx}].methods no puede estar vacío.";
        }
        foreach ($endpointMethods as $endpointMethod) {
            if (!in_array(strtoupper(trim((string) $endpointMethod)), $validMethods, true)) {
                $errors[] = "{$manifestPath}: public_endpoints[{$idx}] método inválido.";
            }
        }
        if (isset($publicEndpointIds[$endpointId])) {
            $errors[] = "{$manifestPath}: public_endpoints[{$idx}] duplica {$endpointId}.";
        }
        $publicEndpointIds[$endpointId] = true;
    }

    $integrationPoints = is_array($json['integration_points'] ?? null) ? $json['integration_points'] : [];
    foreach ($integrationPoints as $idx => $point) {
        if (!is_array($point)) {
            $errors[] = "{$manifestPath}: integration_points[{$idx}] debe ser objeto.";
            continue;
        }
        $capability = strtolower(trim((string) ($point['capability'] ?? '')));
        if (!preg_match($capabilityPattern, $capability)) {
            $errors[] = "{$manifestPath}: integration_points[{$idx}] capability inválida.";
        }
        foreach (['register_actions', 'register_mounts', 'register_hooks'] as $registerKey) {
            if (!array_key_exists($registerKey, $point)) {
                continue;
            }
            if (!is_array($point[$registerKey])) {
                $errors[] = "{$manifestPath}: integration_points[{$idx}].{$registerKey} debe ser array.";
                continue;
            }
            if ($registerKey === 'register_hooks') {
                // normalizarHookEntry() antepone hooks/ al file declarado: un
                // "hooks/x.php" acaba buscando hooks/hooks/x.php y el gancho se
                // descarta sin traza, con el manifiesto en verde.
                foreach ($point[$registerKey] as $hookIdx => $hookEntry) {
                    if (!is_array($hookEntry)) {
                        continue;
                    }
                    $registerHookFile = trim((string) ($hookEntry['file'] ?? ''));
                    if ($registerHookFile === '') {
                        continue;
                    }
                    if (str_contains($registerHookFile, '..') || !is_file($modulePath . '/hooks/' . $registerHookFile)) {
                        $warnings[] = "{$manifestPath}: integration_points[{$idx}].register_hooks[{$hookIdx}] file '{$registerHookFile}' no resuelve bajo hooks/; el runtime descarta el gancho sin traza.";
                    }
                }
                continue;
            }
            // obtenerPermissionKeysDeManifest() siembra también estas claves; una
            // que no encaje no recibe fila y queda denegada para siempre.
            foreach ($point[$registerKey] as $registerIdx => $registerEntry) {
                if (!is_array($registerEntry)) {
                    continue;
                }
                $registerPermission = strtolower(trim((string) ($registerEntry['permission'] ?? '')));
                if ($registerPermission !== '' && !preg_match($permissionKeyPattern, $registerPermission)) {
                    $errors[] = "{$manifestPath}: integration_points[{$idx}].{$registerKey}[{$registerIdx}] permission inválido ({$registerPermission}).";
                }
            }
        }
    }
}

/* -------------------------------------------------------------------------
 * CONFORMIDAD DE UI CON LAS PRIMITIVAS DEL CORE.
 *
 * El manifiesto describe el contrato del paquete; esto mira lo que el paquete
 * PINTA. Se apoya en el mismo criterio que las cuatro guardas del core
 * (`tests/lib/ui_handwritten_criteria.php`), a traves del informe que ya lo
 * usa, para que no haya un segundo criterio que divergir.
 *
 * COMO REPARTE ERROR Y AVISO, que es lo unico que decide aqui:
 *
 *   AVISO  un paquete que ya figura en la linea base y no ha empeorado. Son
 *          24.893 desvios repartidos en 79 paquetes en desarrollo activo:
 *          convertir eso en error hoy es levantar un muro delante de quien
 *          esta trabajando en ellos ahora mismo, y una puerta que no se puede
 *          cruzar se desactiva. Tambien avisa el paquete que MEJORA -su techo
 *          se quedo alto y hay que bajarlo- y la fila HUERFANA de un paquete
 *          borrado o renombrado.
 *
 *   ERROR  un paquete NUEVO con un solo desvio (arranca con techo cero: es la
 *          pieza que gana terreno) y cualquier paquete que EMPEORE, ya sea en
 *          total o en las dos familias de fallo vivo -`script` e
 *          `interpolacion`-, que llevan techo propio.
 * ---------------------------------------------------------------------- */

$uiAudit = __DIR__ . DIRECTORY_SEPARATOR . 'audit_module_ui_primitives.php';
// El criterio compartido vive en tests/, y `.dockerignore` deja tests/ fuera de
// la imagen: en un árbol desplegado el informe no puede medir nada. Eso NO es
// un fallo, es el ámbito de la herramienta -se ejecuta desde un árbol de
// desarrollo completo-, así que se degrada a aviso en vez de teñir de rojo un
// validador ejecutado donde no hay con qué medir.
$uiCriteria = $root . DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR . 'lib'
    . DIRECTORY_SEPARATOR . 'ui_handwritten_criteria.php';
if (!is_file($uiAudit)) {
    $warnings[] = 'No se encuentra scripts/audit_module_ui_primitives.php: la conformidad de UI de los módulos NO se ha comprobado.';
} elseif (!is_file($uiCriteria)) {
    $warnings[] = 'No hay tests/lib/ui_handwritten_criteria.php en este árbol (imagen desplegada o copia parcial):'
        . ' la conformidad de UI de los módulos NO se ha comprobado. Ejecútalo desde el árbol de desarrollo.';
} elseif ($uiBaselineFile === null && $modulesDir !== $defaultModulesDir) {
    $warnings[] = "{$modulesDir}: árbol de módulos ajeno sin línea base propia; la conformidad de UI NO se ha comprobado."
        . ' Pásala como segundo argumento para exigirla también aquí.';
} else {
    $uiCommand = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($uiAudit)
        . ' --linea-base --json --modules=' . escapeshellarg($modulesDir)
        . ($uiBaselineFile !== null ? ' --base=' . escapeshellarg($uiBaselineFile) : '');
    $uiOutput = [];
    $uiStatus = 0;
    exec($uiCommand . ' 2>&1', $uiOutput, $uiStatus);
    $uiReport = json_decode(implode("\n", $uiOutput), true);

    if (!is_array($uiReport) || !is_array($uiReport['modulos'] ?? null)) {
        // Sin informe no hay puerta, y una puerta que falla en silencio es
        // peor que no tenerla: se dice, y se dice como error.
        $errors[] = 'La conformidad de UI de los módulos no se pudo medir (salida ' . $uiStatus . '): '
            . trim(implode(' ', array_slice($uiOutput, 0, 6)));
    } else {
        $uiConDeuda = 0;
        $uiDeuda = 0;
        foreach ($uiReport['modulos'] as $fila) {
            if (!is_array($fila)) {
                continue;
            }
            $uiSlug = (string) ($fila['slug'] ?? '?');
            $uiEstado = (string) ($fila['estado'] ?? '');
            $uiMotivo = (string) ($fila['motivo'] ?? '');
            if ($uiEstado === 'nuevo') {
                $errors[] = "modules/{$uiSlug}: paquete NUEVO y no escribe su UI desde las primitivas del core ({$uiMotivo})."
                    . ' Un paquete que no figura en la línea base arranca con techo cero.'
                    . " Detalle: php scripts/audit_module_ui_primitives.php {$uiSlug}."
                    . ' Si NO es nuevo sino un paquete RENOMBRADO o restaurado, la línea base lo ve como estreno:'
                    . ' regrábala con `php scripts/audit_module_ui_primitives.php --escribir-linea-base --motivo="..."`.';
            } elseif ($uiEstado === 'empeora') {
                $errors[] = "modules/{$uiSlug}: la conformidad de UI EMPEORA respecto a la línea base ({$uiMotivo})."
                    . " Detalle: php scripts/audit_module_ui_primitives.php {$uiSlug}";
            } elseif ($uiEstado === 'mejora') {
                $warnings[] = "modules/{$uiSlug}: la conformidad de UI ha MEJORADO ({$uiMotivo}); baja su techo con"
                    . ' `php scripts/audit_module_ui_primitives.php --escribir-linea-base`.';
                $uiConDeuda++;
                $uiDeuda += (int) ($fila['total'] ?? 0);
            } elseif ($uiEstado === 'huerfano') {
                $warnings[] = "modules/{$uiSlug}: {$uiMotivo}; retira su fila con"
                    . ' `php scripts/audit_module_ui_primitives.php --escribir-linea-base`.';
            } elseif ($uiEstado === 'igual') {
                $uiConDeuda++;
                $uiDeuda += (int) ($fila['total'] ?? 0);
            }
        }
        if ($uiConDeuda > 0) {
            // Un aviso por paquete serían 79 renglones encima de los 28 que ya
            // hay: el resumen es lo que se lee, y el detalle está a un comando.
            $warnings[] = $uiConDeuda . ' paquete(s) arrastran ' . $uiDeuda . ' desvíos de UI ya registrados en la línea'
                . ' base (' . (string) ($uiReport['linea_base'] ?? '?') . '): no bloquean, pero no pueden crecer.'
                . ' Censo: php scripts/audit_module_ui_primitives.php';
        }
    }
}

if ($warnings !== []) {
    fwrite(STDOUT, "Manifest validation WARNINGS (" . count($warnings) . ")\n");
    foreach ($warnings as $warning) {
        fwrite(STDOUT, " ! {$warning}\n");
    }
}

if ($errors !== []) {
    fwrite(STDERR, "Manifest validation FAILED\n");
    foreach ($errors as $error) {
        fwrite(STDERR, " - {$error}\n");
    }
    exit(1);
}

$storageAudit = __DIR__ . '/audit_module_storage_paths.php';
if ($modulesDir === $defaultModulesDir && is_file($storageAudit)) {
    $output = [];
    $status = 0;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($storageAudit) . ' 2>&1', $output, $status);
    if ($status !== 0) {
        fwrite(STDERR, "Manifest validation FAILED: almacenamiento de módulos inválido\n");
        fwrite(STDERR, implode("\n", $output) . "\n");
        exit(1);
    }
}

fwrite(STDOUT, "Manifest validation OK (" . count($manifestFiles) . " manifests)\n");
exit(0);
