<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Modulos/GestorModulos.php';
require_once dirname(__DIR__) . '/src/Modulos/Developer/ModuleWorkspaceGuard.php';
require_once dirname(__DIR__) . '/src/Modulos/Developer/ModuleWorkspaceService.php';
require_once dirname(__DIR__) . '/src/Modulos/Developer/PublicModuleExtensionCatalog.php';
require_once dirname(__DIR__) . '/src/Modulos/Developer/ModuleValidationService.php';

use App\Modulos\Developer\ModuleValidationService;
use App\Modulos\Developer\ModuleWorkspaceGuard;
use App\Modulos\Developer\ModuleWorkspaceService;

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};
$issueCodes = static function (array $validation): array {
    $codes = [];
    foreach ($validation['issues'] ?? [] as $issue) {
        if (is_array($issue) && is_string($issue['code'] ?? null)) {
            $codes[] = $issue['code'];
        }
    }
    return $codes;
};
$levelStatus = static function (array $validation, string $level): ?string {
    $levels = $validation['levels'] ?? [];
    return is_array($levels[$level] ?? null) ? (string) ($levels[$level]['status'] ?? '') : null;
};

$root = sys_get_temp_dir() . '/nex_mcp_validation_' . bin2hex(random_bytes(6));
$custom = $root . '/modules_custom';
mkdir($custom, 0775, true);
$guard = new ModuleWorkspaceGuard($custom);
$workspace = new ModuleWorkspaceService($guard, dirname(__DIR__) . '/modules/_plantilla');
$workspace->scaffold('validacion_mcp', 'Validación MCP');
$validator = new ModuleValidationService($guard, dirname(__DIR__) . '/scripts/validate_module_manifests.php');

$validatorSource = (string) file_get_contents(dirname(__DIR__) . '/src/Modulos/Developer/ModuleValidationService.php');
$assert(
    str_contains($validatorSource, "PHP_SAPI === 'cli'")
    && str_contains($validatorSource, "'/usr/local/bin/php'")
    && !str_contains($validatorSource, '[PHP_BINARY, $this->validatorPath'),
    'El validador no intenta ejecutar PHP-FPM como si fuera PHP CLI.'
);

$result = $validator->validate('validacion_mcp');
$assert(($result['valid'] ?? false) === true, 'El validador canónico acepta la plantilla aislada del módulo.');
$assert(($result['checks']['install_scripts']['status'] ?? null) === 'passed' && ($result['checks']['php_syntax']['status'] ?? null) === 'passed' && ($result['checks']['static_contract']['status'] ?? null) === 'passed' && ($result['checks']['semantic_contract']['status'] ?? null) === 'passed', 'validate_module publica el resultado de scripts, sintaxis PHP, contrato estático y contrato semántico.');
$canonicalIssueCodes = $issueCodes($result);
$canonicalErrors = array_filter($result['issues'] ?? [], static fn(mixed $issue): bool => is_array($issue) && ($issue['severity'] ?? null) === 'error');
$assert($canonicalErrors === [] && !in_array('module.template.unadapted_symbol', $canonicalIssueCodes, true), 'El scaffold canónico sustituye los símbolos plt_* por su prefijo propio antes de validar.');
$assert(!str_contains(implode("\n", $result['diagnostics'] ?? []), $root), 'Los diagnósticos no exponen rutas temporales o del host.');

/*
 * LOS NIVELES. Un agente necesita distinguir «este nivel paso» de «este nivel
 * no se ha mirado», que es la diferencia entre poder avanzar de estado y no
 * poder. Los trece se publican siempre y en orden.
 */
$assert(
    array_keys($result['levels'] ?? []) === ModuleValidationService::LEVELS,
    'validate_module publica los trece niveles del hito, completos y en orden.'
);
$assert(
    $levelStatus($result, 'filesystem') === 'not_run' && $levelStatus($result, 'package') === 'not_run',
    'Un nivel sin regla se declara not_run y NUNCA passed: filesystem lo cubre el guard del workspace y package la atestacion del ZIP.'
);
$nivelesPasados = array_filter(
    $result['levels'] ?? [],
    static fn(array $nivel, string $clave): bool => !in_array($clave, ['filesystem', 'package'], true) && ($nivel['status'] ?? '') === 'passed',
    ARRAY_FILTER_USE_BOTH
);
$assert(count($nivelesPasados) === count(ModuleValidationService::LEVELS) - 2, 'El scaffold canonico pasa los once niveles que el validador si recorre.');

/*
 * TODO CODIGO TIENE NIVEL. Se comprueba contra el FUENTE del servicio, no
 * contra los issues de esta corrida: una regla nueva que nadie dispare aqui
 * tambien tiene que declarar su nivel.
 */
preg_match_all("/'(module\\.[a-z0-9_.]+)'/", $validatorSource, $codigosDelFuente);
$reflexion = new ReflectionClass(ModuleValidationService::class);
$mapaDeNiveles = $reflexion->getConstant('CODE_LEVELS');
$sinNivel = array_values(array_diff(array_unique($codigosDelFuente[1] ?? []), array_keys(is_array($mapaDeNiveles) ? $mapaDeNiveles : [])));
$assert($sinNivel === [], 'Cada codigo de validacion declara su nivel.' . ($sinNivel === [] ? '' : ' Sin nivel: ' . implode(', ', $sinNivel)));
$assert(
    array_diff(array_values(is_array($mapaDeNiveles) ? $mapaDeNiveles : []), ModuleValidationService::LEVELS) === [],
    'Ningun codigo apunta a un nivel que no exista.'
);

$manifestContents = (string) file_get_contents($custom . '/validacion_mcp/manifest.json');
$manifest = json_decode($manifestContents, true);
unset($manifest['install_sql_mysql']);
$workspace->write('validacion_mcp', 'manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');
$missingInstall = $validator->validate('validacion_mcp');
$assert(($missingInstall['valid'] ?? true) === false && str_contains(implode("\n", $missingInstall['diagnostics'] ?? []), 'install_sql_mysql'), 'validate_module rechaza un manifest que perdería el script de instalación MySQL.');
$assert(
    $levelStatus($missingInstall, 'manifest') === 'failed'
        && $levelStatus($missingInstall, 'php') === 'not_run'
        && $levelStatus($missingInstall, 'ui') === 'not_run'
        && $levelStatus($missingInstall, 'actions') === 'not_run',
    'Cuando el manifiesto falla, los niveles posteriores quedan not_run: no se ha mirado nada mas, asi que el estado no puede subir.'
);
$workspace->write('validacion_mcp', 'manifest.json', $manifestContents);

$duplicateNavigationManifest = json_decode($manifestContents, true);
$duplicateNavigationManifest['views'][0]['menu'] = true;
$workspace->write('validacion_mcp', 'manifest.json', json_encode($duplicateNavigationManifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');
$duplicateNavigation = $validator->validate('validacion_mcp');
$assert(($duplicateNavigation['valid'] ?? true) === false && str_contains(implode("\n", $duplicateNavigation['diagnostics'] ?? []), 'repite la vista de menú'), 'validate_module rechaza un mount sidebar.main que duplica una vista de menú.');
$workspace->write('validacion_mcp', 'manifest.json', $manifestContents);

$canonicalView = $workspace->read('validacion_mcp', 'views/servicios.php')['content'];
$workspace->write('validacion_mcp', 'views/servicios.php', '<form><input type="text" class="p-4 bg-red-500 border"><button class="bg-blue-500 text-white px-4">Guardar</button></form>');
$plainUi = $validator->validate('validacion_mcp');
$assert(($plainUi['valid'] ?? true) === false && str_contains(implode("\n", $plainUi['diagnostics'] ?? []), 'conformidad de UI'), 'validate_module rechaza un módulo nuevo que sustituye el scaffold por controles UI planos.');
$workspace->write('validacion_mcp', 'views/servicios.php', $canonicalView);

$canonicalCreateAction = $workspace->read('validacion_mcp', 'actions/create_servicio.php')['content'];
$canonicalMount = $workspace->read('validacion_mcp', 'mounts/sidebar_link.php')['content'];
$canonicalRenderTest = $workspace->read('validacion_mcp', 'tools/validacion_mcp_render_test.php')['content'];
$canonicalSqliteInstall = $workspace->read('validacion_mcp', 'db/install.sqlite.sql')['content'];
$filterWithoutControls = str_replace(
    '$coreListFilterControlsHtml = trim((string) ob_get_clean());',
    '$coreListFilterControlsHtml = \'\';',
    $canonicalView
);
$workspace->write('validacion_mcp', 'views/servicios.php', $filterWithoutControls);
$workspace->write('validacion_mcp', 'actions/create_servicio.php', "<?php\ndeclare(strict_types=1);\nrequire_once __DIR__ . '/_guard.php';\necho 'debug';\nreturn ['ok' => true, 'message' => 'No debe llegar'];\n");
$workspace->write('validacion_mcp', 'mounts/sidebar_link.php', '<a href="admin.php?view=vista_inexistente" hx-get="router.php?view=vista_inexistente">Roto</a>');
$workspace->write('validacion_mcp', 'tools/validacion_mcp_render_test.php', "<?php\n\$pdo->exec('INSERT INTO tabla_plantilla_heredada (id) VALUES (1)');\n");
$semanticFailure = $validator->validate('validacion_mcp');
$semanticCodes = $issueCodes($semanticFailure);
$assert(($semanticFailure['valid'] ?? true) === false && ($semanticFailure['checks']['semantic_contract']['status'] ?? null) === 'failed', 'validate_module rechaza incoherencias semánticas sin incluir PHP del módulo.');
$assert(in_array('module.ui.core_list_filter_controls', $semanticCodes, true), 'validate_module detecta un ListFilter sin controles internos de CoreList.');
$assert(in_array('module.actions.guard_not_called', $semanticCodes, true), 'validate_module detecta una action que incluye el guard pero no lo ejecuta.');
$assert(in_array('module.actions.raw_output', $semanticCodes, true), 'validate_module detecta salida cruda desde una action staff.');
$assert(in_array('module.mounts.unknown_view', $semanticCodes, true), 'validate_module detecta un mount que navega a una vista no declarada.');
$assert(in_array('module.tests.table_not_declared', $semanticCodes, true), 'validate_module detecta una prueba heredada que referencia una tabla no instalada.');
$assert(
    $levelStatus($semanticFailure, 'ui') === 'failed'
        && $levelStatus($semanticFailure, 'actions') === 'failed'
        && $levelStatus($semanticFailure, 'extensions') === 'failed'
        && $levelStatus($semanticFailure, 'tests') === 'failed',
    'Cada defecto cae en SU nivel: filtro sin control en ui, guard y salida cruda en actions, mount roto en extensions y tabla de prueba en tests.'
);
$assert(
    $levelStatus($semanticFailure, 'php') === 'passed' && $levelStatus($semanticFailure, 'manifest') === 'passed',
    'Un nivel sin defecto no se contagia: el PHP sigue compilando y el manifiesto sigue siendo coherente.'
);
$issuesCompletos = array_filter(
    $semanticFailure['issues'] ?? [],
    static fn(mixed $issue): bool => is_array($issue)
        && in_array((string) ($issue['level'] ?? ''), ModuleValidationService::LEVELS, true)
        && ($issue['rule'] ?? '') !== ''
        && ($issue['expected'] ?? '') !== ''
        && ($issue['fix'] ?? '') !== ''
);
$assert(
    count($issuesCompletos) === count($semanticFailure['issues'] ?? []),
    'Cada issue lleva nivel, regla, expectativa y correccion: tres campos distintos -que exige el contrato, que se buscaba y que hacer-, no uno haciendo de tres.'
);
$firstSemanticIssue = ($semanticFailure['issues'] ?? [])[0] ?? [];
$assert(is_array($firstSemanticIssue) && isset($firstSemanticIssue['code'], $firstSemanticIssue['severity'], $firstSemanticIssue['message'], $firstSemanticIssue['path'], $firstSemanticIssue['rule'], $firstSemanticIssue['expected'], $firstSemanticIssue['resource']), 'Los diagnósticos semánticos incluyen código, severidad, ubicación, regla, corrección y resource MCP.');
$workspace->write('validacion_mcp', 'views/servicios.php', $canonicalView);
$workspace->write('validacion_mcp', 'actions/create_servicio.php', $canonicalCreateAction);
$workspace->write('validacion_mcp', 'mounts/sidebar_link.php', $canonicalMount);
$workspace->write('validacion_mcp', 'tools/validacion_mcp_render_test.php', $canonicalRenderTest);

$workspace->write('validacion_mcp', 'actions/create_servicio.php', "<?php\ndeclare(strict_types=1);\nrequire_once __DIR__ . '/_guard.php';\n\$guard = plt_action_bootstrap(['otra_vista.ver'], ['GET']);\nif (!\$guard['ok']) return \$guard;\nreturn ['ok' => true, 'message' => 'No debe llegar'];\n");
$workspace->write('validacion_mcp', 'db/install.sqlite.sql', str_replace('CREATE TABLE IF NOT EXISTS validacion_mcp_servicios', 'CREATE TABLE IF NOT EXISTS servicio_alternativo', $canonicalSqliteInstall));
$crossContractFailure = $validator->validate('validacion_mcp');
$crossContractCodes = $issueCodes($crossContractFailure);
$assert(($crossContractFailure['valid'] ?? true) === false, 'validate_module rechaza incoherencias entre guard, manifest y los dos instaladores SQL.');
$assert(in_array('module.actions.guard_permission_mismatch', $crossContractCodes, true) && in_array('module.actions.guard_methods_mismatch', $crossContractCodes, true), 'validate_module cruza los literales del bootstrap local con permiso y métodos de la action declarada.');
$assert(in_array('module.sql.table_missing_for_driver', $crossContractCodes, true), 'validate_module detecta una tabla usada por el módulo que falta para uno de sus drivers declarados.');
$assert(
    $levelStatus($crossContractFailure, 'permissions') === 'failed' && $levelStatus($crossContractFailure, 'sql') === 'failed',
    'El permiso desalineado cae en permissions -no en actions- y la tabla ausente de un driver cae en sql: quien arregla permisos los encuentra en su nivel.'
);
$workspace->write('validacion_mcp', 'actions/create_servicio.php', $canonicalCreateAction);
$workspace->write('validacion_mcp', 'db/install.sqlite.sql', $canonicalSqliteInstall);

$extensionManifest = json_decode($manifestContents, true);
$extensionManifest['mounts'][0]['point'] = 'admin.settings.modules';
$extensionManifest['hooks'] = [['id' => 'hook_invalido', 'anchor' => 'unknown.public.anchor', 'file' => 'hook_invalido.php']];
$workspace->write('validacion_mcp', 'manifest.json', json_encode($extensionManifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}');
$workspace->write('validacion_mcp', 'mounts/sidebar_link.php', "<?php\n\$clientId = \$module_mount_client_id;\n?><script>window.CRMAssetLoader.load('asset_inventado')</script>");
$workspace->write('validacion_mcp', 'hooks/hook_invalido.php', "<?php\ndeclare(strict_types=1);\n");
$extensionFailure = $validator->validate('validacion_mcp');
$extensionCodes = $issueCodes($extensionFailure);
$assert(($extensionFailure['valid'] ?? true) === false, 'validate_module rechaza extensiones que no pertenecen al contrato público.');
$assert($levelStatus($extensionFailure, 'extensions') === 'failed', 'Point, anchor y contexto inexistentes caen en el nivel de extensiones.');
$assert(in_array('module.hooks.unknown_anchor', $extensionCodes, true) && in_array('module.mounts.context_not_available', $extensionCodes, true) && in_array('module.assets.unknown_loader', $extensionCodes, true), 'validate_module cruza hooks, contexto del mount y loaders con sus catálogos MCP públicos.');
$workspace->write('validacion_mcp', 'manifest.json', $manifestContents);
$workspace->write('validacion_mcp', 'mounts/sidebar_link.php', $canonicalMount);

$workspace->write('validacion_mcp', 'views/servicios.php', "<?php\nfunction rota(\n");
$invalidPhp = $validator->validate('validacion_mcp');
$assert(($invalidPhp['valid'] ?? true) === false && ($invalidPhp['checks']['php_syntax']['status'] ?? null) === 'failed', 'validate_module rechaza PHP inválido sin ejecutar el módulo.');
$assert($levelStatus($invalidPhp, 'php') === 'failed', 'La sintaxis rota cae en el nivel php, que es el que tiene por juez a php_syntax.');
$workspace->write('validacion_mcp', 'views/servicios.php', $canonicalView);

$workspace->write('validacion_mcp', 'manifest.json', '{');
$invalid = $validator->validate('validacion_mcp');
$assert(($invalid['valid'] ?? true) === false, 'El validador canónico rechaza un manifest inválido.');

$cleanup = static function (string $directory) use (&$cleanup): void {
    foreach (scandir($directory) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') continue;
        $path = $directory . DIRECTORY_SEPARATOR . $entry;
        is_dir($path) && !is_link($path) ? $cleanup($path) : @unlink($path);
    }
    @rmdir($directory);
};
$cleanup($root);

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}
echo "mcp_module_validation_test: OK\n";
