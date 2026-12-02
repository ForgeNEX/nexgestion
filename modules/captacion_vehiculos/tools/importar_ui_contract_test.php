<?php

declare(strict_types=1);

$view = (string) file_get_contents(__DIR__ . '/../views/importar.php');
$manifest = json_decode((string) file_get_contents(__DIR__ . '/../manifest.json'), true, 512, JSON_THROW_ON_ERROR);

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$actions = [];
foreach (($manifest['actions'] ?? []) as $action) {
    if (isset($action['id'])) {
        $actions[$action['id']] = $action;
    }
}
foreach ([
    'import_template' => [['GET', 'POST'], 'capt_importar.ver'],
    'import_preview' => [['POST'], 'capt_importar.crear'],
    'import_commit' => [['POST'], 'capt_importar.crear'],
    'lote_detalle' => [['GET'], 'capt_importar.ver'],
] as $id => [$methods, $permission]) {
    $action = $actions[$id] ?? null;
    $assert(is_array($action), "manifest declara la acción {$id}");
    $assert(($action['methods'] ?? []) === $methods, "{$id} conserva métodos " . implode('/', $methods));
    $assert(($action['permission'] ?? null) === $permission, "{$id} conserva permiso {$permission}");
}

foreach ([
    'x-data="cvImportWizard()"',
    'accept=".csv,.txt,.xls,.xlsx"',
    'name="rows"',
    'name="descartadas"',
    "action=import_preview",
    "action=lote_detalle&id=",
    'hx-target="#cv-lote-detalle"',
    "target: '#cv-lote-detalle-res'",
    'hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false"',
    "fd.append('fichero', file)",
    'rows: self.$refs.payloadValidas.value',
    'descartadas: self.$refs.payloadDescartadas.value',
    'sync_retiradas: self.syncRetiradas ? 1 : 0',
    "['success', 'Nueva']",
    "['info', 'Se actualiza']",
    "['special', 'Ya gestionada']",
    "['warning', 'Republicada']",
    'ui_button_classes(\'primary\', \'md\')',
    'ui_field_classes(\'choice\'',
    'data-ds-accent-role="badge"',
] as $contract) {
    $assert(str_contains($view, $contract), 'vista conserva/adopta contrato: ' . $contract);
}

fwrite(STDOUT, "captacion_importar_ui_contract_test: OK\n");
