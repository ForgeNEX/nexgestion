<?php

function fl_require($permission): void
{
}
    $root = dirname(__DIR__, 3);
    $module = dirname(__DIR__);
    require_once $root . '/helpers.php';

    $failures = [];
    $assert = static function (bool $condition, string $message) use (&$failures): void {
        if (!$condition) {
            $failures[] = $message;
        }
    };

    $manifest = json_decode((string) file_get_contents($module . '/manifest.json'), true);
    $configView = null;
    foreach (($manifest['views'] ?? []) as $view) {
        if (($view['id'] ?? '') === 'flota_config') {
            $configView = $view;
            break;
        }
    }
    $assert(is_array($configView) && ($configView['permissions'] ?? []) === ['ver', 'gestionar'], 'La vista conserva lectura y gestión.');

    $actionIds = ['estado_save', 'estado_delete', 'fuente_save', 'fuente_delete', 'config_save'];
    foreach ($actionIds as $actionId) {
        $action = null;
        foreach (($manifest['actions'] ?? []) as $candidate) {
            if (($candidate['id'] ?? '') === $actionId) {
                $action = $candidate;
                break;
            }
        }
        $assert(is_array($action), $actionId . ' sigue declarado en el manifest.');
        $assert(($action['view'] ?? '') === 'flota_config' && ($action['permission'] ?? '') === 'flota_config.gestionar' && ($action['methods'] ?? []) === ['POST'], $actionId . ' conserva vista, permiso y método POST.');
        $actionSource = (string) file_get_contents($module . '/actions/' . $actionId . '.php');
        $assert(str_contains($actionSource, "['flota_config.gestionar']") && str_contains($actionSource, "['POST']"), $actionId . ' mantiene el guard actual.');
    }

    $pdo = new \PDO('sqlite::memory:');
    $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE fl_estados (id INTEGER PRIMARY KEY, nombre TEXT, color TEXT, orden INTEGER, activo INTEGER, es_sistema INTEGER)');
    $pdo->exec('CREATE TABLE fl_vehiculos (id INTEGER PRIMARY KEY, estado_id INTEGER, fuente_id INTEGER, deleted_at TEXT)');
    $pdo->exec('CREATE TABLE fl_fuentes (id INTEGER PRIMARY KEY, nombre TEXT, veces_usada INTEGER, created_at TEXT)');
    $pdo->exec('CREATE TABLE fl_settings (clave TEXT PRIMARY KEY, valor TEXT, updated_at TEXT)');
    $pdo->exec("INSERT INTO fl_estados (id, nombre, color, orden, activo, es_sistema) VALUES (1, 'Disponible', 'emerald', 30, 1, 1), (2, 'En taller externo', 'amber', 40, 0, 0)");
    $pdo->exec("INSERT INTO fl_vehiculos (id, estado_id, fuente_id, deleted_at) VALUES (1, 1, 1, NULL)");
    $pdo->exec("INSERT INTO fl_fuentes (id, nombre, veces_usada, created_at) VALUES (1, 'Subasta', 1, '2026-01-01 10:00:00')");
    $pdo->exec("INSERT INTO fl_settings (clave, valor) VALUES ('fl_empresa_nombre', 'Empresa Ejemplo'), ('fl_empresa_direccion', 'Calle Prueba 1'), ('fl_empresa_logo_url', '')");

    $render = static function (bool $canManage) use ($module, $pdo): string {
        $GLOBALS['pdo'] = $pdo;
        $GLOBALS['nexgestion_db_bootstrapped'] = true;
        $GLOBALS['current_group_id'] = 3;
        $GLOBALS['gestor_modulos'] = new class($canManage) {
            public function __construct(private bool $canManage)
            {
            }

            public function tienePermiso(string $module, string $permission, ?int $groupId = null): bool
            {
                return $module === 'flota'
                    && $permission === 'flota_config.gestionar'
                    && $this->canManage;
            }
        };
        $gestor_modulos = $GLOBALS['gestor_modulos'];
        $current_group_id = 3;
        $module_action_result = null;
        $_GET['view'] = 'flota_config';

        ob_start();
        include $module . '/views/config.php';
        return (string) ob_get_clean();
    };

    $readOnlyHtml = $render(false);
    $readOnlyVisibleHtml = preg_replace('~<script\b[^>]*>.*?</script>~is', '', $readOnlyHtml) ?? $readOnlyHtml;
    $assert(!preg_match('/<(?:input|select|textarea|form)\b/i', $readOnlyVisibleHtml), 'El permiso ver conserva la configuración visible sin controles mutables.');
    preg_match_all('/<button\b[^>]*>/i', $readOnlyVisibleHtml, $readOnlyButtons);
    $readOnlyActions = array_filter($readOnlyButtons[0], static fn (string $button): bool => !str_contains($button, 'flGuideStart'));
    $assert($readOnlyActions === [], 'El permiso ver no publica botones de mutación.');
    $assert(str_contains($readOnlyHtml, 'Disponible') && str_contains($readOnlyHtml, 'Subasta') && str_contains($readOnlyHtml, 'Empresa Ejemplo'), 'La vista de solo lectura conserva los valores configurados.');
    $assert(!str_contains($readOnlyHtml, 'Guardar cambios de esta fila') && !str_contains($readOnlyHtml, 'Añadir estado') && !str_contains($readOnlyHtml, 'Eliminar fuente'), 'La vista de solo lectura no publica acciones de gestión.');

    $editableHtml = $render(true);
    $assert(str_contains($editableHtml, 'name="fl_empresa_nombre"') && str_contains($editableHtml, 'name="fl_empresa_direccion"') && str_contains($editableHtml, 'name="fl_empresa_logo_url"'), 'La edición conserva los tres nombres de campo de empresa.');
    $assert(str_contains($editableHtml, 'data-core-select') && str_contains($editableHtml, 'x-model="destinoId"') && str_contains($editableHtml, 'name="destinoId"') === false, 'El selector de reasignación declara CoreSelect sin introducir un campo de payload nuevo.');
    $assert(str_contains($editableHtml, 'router.php?view=flota_config&action=estado_save') && str_contains($editableHtml, 'router.php?view=flota_config&action=estado_delete'), 'La edición conserva los endpoints de estados.');
    $assert(str_contains($editableHtml, 'router.php?view=flota_config&action=fuente_save') && str_contains($editableHtml, 'router.php?view=flota_config&action=fuente_delete'), 'La edición conserva los endpoints de fuentes.');
    $assert(str_contains($editableHtml, 'router.php?view=flota_config&action=config_save') && str_contains($editableHtml, 'new FormData($el)'), 'La edición conserva el guardado de empresa por FormData.');

    $editableVisibleHtml = preg_replace('~<script\b[^>]*>.*?</script>~is', '', $editableHtml) ?? $editableHtml;
    preg_match_all('/<(?:input|select)\b[^>]*>/i', $editableVisibleHtml, $fieldTags);
    foreach ($fieldTags[0] as $fieldTag) {
        $assert(str_contains($fieldTag, 'ui-field'), 'Cada campo visible adopta la primitiva de piel adecuada.');
    }
    preg_match_all('/<button\b[^>]*>/i', $editableVisibleHtml, $buttonTags);
    foreach ($buttonTags[0] as $buttonTag) {
        if (str_contains($buttonTag, 'flGuideStart')) {
            continue;
        }
        $assert(str_contains($buttonTag, 'ui-btn'), 'Acción local sin ui_button_classes(): ' . $buttonTag);
    }
    $assert(substr_count($editableVisibleHtml, 'data-core-form-choice="1"') === 2, 'El checkbox de cada estado conserva x-model mediante CoreChoice compacto.');

    if ($failures !== []) {
        fwrite(STDERR, implode("\n", $failures) . "\n");
        exit(1);
    }

    echo "OK: Flota config mantiene permisos, payloads y primitivas UIX.\n";
