<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string)file_get_contents($root . '/modules/correduria_seguros/views/agentes.php');
$manifest = json_decode((string)file_get_contents($root . '/modules/correduria_seguros/manifest.json'), true);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

preg_match_all('/<select\b[^>]*\bdata-core-select(?=[\s>])/i', $view, $mountedSelects);
$assert(count($mountedSelects[0]) === 5, 'Los cinco selects visibles deben montar CoreSelect.');
$assert(str_contains($view, 'data-core-select-engine="native"'), 'Los catálogos cortos conservan el motor nativo.');
$assert(str_contains($view, 'id="cs-age-period" type="month"') && str_contains($view, 'for="cs-age-period"'), 'Periodo conserva input month, primitive de campo y etiqueta enlazada.');
$assert(str_contains($view, 'id="cs-age-nif"') && str_contains($view, 'for="cs-age-nif"') && str_contains($view, "ui_field_classes('text', 'sm')") && str_contains($view, 'uppercase'), 'NIF enlaza su etiqueta y conserva uppercase sobre la primitive de campo.');
$assert(substr_count($view, "ui_selected_attribute(\$mode === 'cards', 'current')") === 1 && substr_count($view, "ui_selected_attribute(\$mode === 'table', 'current')") === 1, 'Las vistas de tarjetas/tabla emiten estado aria-current desde la primitive.');
$assert(str_contains($view, "ui_selectable_classes('segment')") && str_contains($view, 'ui-selectable-track'), 'El selector de modo compone segmento y pista canónicos.');
$assert(str_contains($view, 'aria-label="Ver agentes en tarjetas"') && str_contains($view, 'aria-label="Ver agentes en tabla"'), 'Los enlaces iconográficos de modo tienen nombre accesible.');
$assert(str_contains($view, "ui_button_classes('primary', 'sm')") && str_contains($view, "ui_button_classes('secondary', 'sm')"), 'Acciones de alta, guardado e impresión usan botones oficiales.');
$assert(str_contains($view, 'window.CoreSelect.sync(this.$root)'), 'Los selects ligados con x-model se sincronizan tras el tick de Alpine.');
$assert(str_contains($view, "csPost('router.php?view=correduria_agentes&action=age_save', this.form") && str_contains($view, "csPost('router.php?view=correduria_agentes&action=age_delete'"), 'Guardar y baja conservan sus acciones.');

$permissions = $manifest['views'] ?? [];
$agentView = null;
foreach ($permissions as $candidate) {
    if (($candidate['id'] ?? '') === 'correduria_agentes') $agentView = $candidate;
}
$assert(is_array($agentView) && in_array('ver', $agentView['permissions'] ?? [], true) && in_array('crear', $agentView['permissions'] ?? [], true) && in_array('editar', $agentView['permissions'] ?? [], true) && in_array('eliminar', $agentView['permissions'] ?? [], true) && in_array('exportar', $agentView['permissions'] ?? [], true), 'Se conservan los permisos declarados de la vista.');

if ($failures) {
    foreach ($failures as $failure) fwrite(STDERR, "[FAIL] {$failure}\n");
    exit(1);
}

echo "OK: Agentes usa CoreSelect y primitivas oficiales, conserva Alpine, filtros, acciones y permisos.\n";
