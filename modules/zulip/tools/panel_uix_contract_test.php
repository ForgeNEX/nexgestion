<?php
declare(strict_types=1);

$moduleRoot = dirname(__DIR__);
$root = dirname(__DIR__, 3);
$view = (string) file_get_contents($moduleRoot . '/views/panel.php');
$manifest = json_decode((string) file_get_contents($moduleRoot . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

require_once $root . '/helpers.php';
require_once $moduleRoot . '/lib.php';

final class ZulipPanelPermissionFixture
{
    public function __construct(private bool $canManage) {}

    public function tienePermiso(string $module, string $permission, ?int $groupId = null): bool
    {
        return $module === 'zulip' && $permission === 'zulip_panel.gestionar' && $groupId === 8 && $this->canManage;
    }
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec((string) file_get_contents($moduleRoot . '/db/install.sqlite.sql'));
$pdo->exec("INSERT INTO zulip_settings (id, base_url, bot_email, channel, enabled, last_error) VALUES (1, 'https://chat.example.test', 'bot@example.test', 'support', 1, 'Error de prueba')");
$current_group_id = 8;
$gestor_modulos = new ZulipPanelPermissionFixture(true);
$module_action_result = ['ok' => true, 'message' => 'Ajustes guardados.'];
ob_start();
include $moduleRoot . '/views/panel.php';
$rendered = (string) ob_get_clean();

$assert(substr_count($rendered, 'ui-field') >= 8, 'Los cuatro campos de texto y sus etiquetas usan CoreForm.');
$assert(str_contains($rendered, 'data-core-form-choice="1"') && str_contains($rendered, 'name="zulip_enabled" value="1" checked'), 'El interruptor mantiene su name/value/checked mediante CoreChoice.');
$assert(substr_count($rendered, 'data-core-action="') === 2, 'Guardar y probar conexión se emiten con CoreAction.');
$assert(str_contains($rendered, 'name="zulip_base_url"') && str_contains($rendered, 'value="https://chat.example.test"') && str_contains($rendered, 'name="zulip_bot_email"') && str_contains($rendered, 'value="bot@example.test"'), 'Los campos configurados preservan nombres y valores no secretos.');
$keyInput = [];
preg_match('/<input\\b(?=[^>]*\\bname="zulip_api_key")[^>]*>/i', $rendered, $keyInput);
$assert(isset($keyInput[0]) && !str_contains($keyInput[0], ' value=') && str_contains($keyInput[0], 'autocomplete="new-password"'), 'La API key nunca vuelve al HTML como valor y conserva autocomplete seguro.');
$assert(str_contains($rendered, 'name="zulip_channel"') && str_contains($rendered, 'value="support"'), 'El stream mantiene su nombre y valor POST.');
$assert(str_contains($rendered, 'router.php?view=zulip_panel&amp;action=save_settings') && str_contains($rendered, 'router.php?view=zulip_panel&amp;action=test_connection'), 'Las actions siguen usando sus rutas HTMX declaradas.');
$assert(substr_count($rendered, 'hx-target="#main-content"') === 2 && substr_count($rendered, 'hx-swap="innerHTML"') === 2, 'Ambas respuestas HTMX mantienen target y swap.');
$assert(str_contains($rendered, 'role="status"') && str_contains($rendered, 'Ajustes guardados.') && str_contains($rendered, 'class="' . s(ui_badge_classes('success')) . '"'), 'Feedback y estados usan markup anunciable y badge semántico del core.');
$assert(str_contains($rendered, 'Atención') && str_contains($rendered, 'Error reciente'), 'Los avisos de bridge/error mantienen su severidad semántica.');

$saveAction = null;
$testAction = null;
foreach ($manifest['actions'] as $action) {
    if (($action['id'] ?? '') === 'save_settings') $saveAction = $action;
    if (($action['id'] ?? '') === 'test_connection') $testAction = $action;
}
$assert(($saveAction['permission'] ?? '') === 'zulip_panel.gestionar' && ($testAction['permission'] ?? '') === 'zulip_panel.gestionar', 'Las dos actions declaran el mismo permiso que consume la UI.');

$gestor_modulos = new ZulipPanelPermissionFixture(false);
$module_action_result = null;
ob_start();
include $moduleRoot . '/views/panel.php';
$readOnly = (string) ob_get_clean();
$assert(str_contains($readOnly, 'Estado del puente') && !str_contains($readOnly, '<form'), 'Un perfil sin gestionar conserva el estado de lectura y no recibe formularios mutadores.');

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

echo "OK: Zulip conserva settings, vault, HTMX y permisos con CoreForm/CoreChoice/CoreAction/CoreStates.\n";
