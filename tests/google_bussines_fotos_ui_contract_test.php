<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$view = file_get_contents($root . '/modules/google_bussines/views/fotos.php');
$manifestJson = file_get_contents($root . '/modules/google_bussines/manifest.json');
if ($view === false || $manifestJson === false) {
    throw new RuntimeException('No se pudo leer la vista o manifiesto de Fotos.');
}
$manifest = json_decode($manifestJson, true, 512, JSON_THROW_ON_ERROR);

$checks = [
    'la vista conserva el permiso de lectura' => "gb_require('ver');",
    'la carga multipart conserva nombres de campos del action' => 'name="listing_id"',
    'el input de varias imágenes conserva el nombre del action' => 'name="fotos[]"',
    'el input de varias imágenes monta CoreFilePond' => 'data-core-filepond data-core-filepond-multiple="true"',
    'CoreFilePond mantiene la allowlist del servidor' => 'data-core-filepond-accepted-file-types=".jpg,.jpeg,.png,.webp,.gif,.svg"',
    'CoreFilePond mantiene storeAsFile para FormData' => 'data-core-filepond-store-as-file="true"',
    'el upload conserva categoría, programación y FormData del mismo form' => 'new FormData(form)',
    'CoreFilePond y CoreSelect se montan por el root del módulo' => 'window.CoreFilePond.mount(moduleRoot)',
    'los selects visibles declaran CoreSelect nativo' => 'data-core-select data-core-select-engine="native"',
    'las fechas se montan antes de portalizar el modal CorePines' => 'window.CoreDatepicker.mount(moduleRoot)',
    'el modal de programación usa CorePines con diálogo nombrado' => 'id="gb-foto-programar-modal" data-core-pines-modal-root="1"',
    'el modal de programación delega su foco inicial al core' => "window.CorePines.openModal('gb-foto-programar-modal', { initialFocus: '#gb-foto-programar-fecha' })",
    'el guardado de programación cierra con CorePines' => "window.CorePines.closeModal('gb-foto-programar-modal')",
    'los menús de foto usan el dropdown CorePines' => 'window.CorePines.openDropdownMenu({ anchor: anchor, items: items, placement: "bottom-end" })',
    'el lightbox sigue siendo local a su raíz Alpine' => 'x-data="gbFotosGaleria(',
    'las categorías usan CoreSelectable y ARIA pressed' => "ui_selectable_classes('chip')",
    'las fechas conservan el control nativo CoreDatepicker' => 'type="date" name="fecha_programada"',
    'labels de fecha y categoría quedan asociadas por ID' => 'for="gb-foto-programar-fecha"',
    'el estado de subida queda visual y semánticamente deshabilitado' => ':disabled="files.length === 0 || subiendo"',
    'los nombres dinámicos de confirmación se escapan' => 'escapeHtml(nombre)',
    'el job de programación vencida permanece en la vista' => "estado = 'programada' AND fecha_programada <= ?",
    'la región de galería conserva el target de refresco' => "gbReload('#gb-fotos-region')",
];

$failures = [];
foreach ($checks as $label => $needle) {
    if (!str_contains($view, $needle)) $failures[] = $label;
}

$legacy = [
    'no queda input/cola drag-drop paralelo a CoreFilePond' => 'function elegir(e)',
    'no queda Drop handler paralelo a CoreFilePond' => '@drop.prevent=',
    'no queda modal de programación Alpine artesanal' => 'x-show="progOpen"',
    'no queda CoreButton imitando una tarjeta de subida' => "ui_button_classes('secondary', 'sm', true)",
    'no quedan estilos de botón escritos a mano en acciones' => 'bg-slate-900 text-white text-[12.5px] font-semibold hover:bg-slate-700 disabled:',
];
foreach ($legacy as $label => $needle) {
    if (str_contains($view, $needle)) $failures[] = $label;
}

foreach ([
    'foto_upload' => ['gb_fotos.crear', ['POST']],
    'foto_delete' => ['gb_fotos.eliminar', ['POST']],
    'foto_programar' => ['gb_fotos.editar', ['POST']],
    'foto_categoria' => ['gb_fotos.editar', ['POST']],
    'foto_ver' => ['gb_fotos.ver', ['GET']],
    'foto_sugerencia' => ['gb_fotos.editar', ['POST']],
] as $id => [$permission, $methods]) {
    $action = null;
    foreach (($manifest['actions'] ?? []) as $declaration) {
        if (($declaration['id'] ?? '') === $id) {
            $action = $declaration;
            break;
        }
    }
    if ($action === null
        || ($action['view'] ?? '') !== 'gb_fotos'
        || ($action['permission'] ?? '') !== $permission
        || array_values($action['methods'] ?? []) !== $methods
    ) {
        $failures[] = 'action, permiso o método alterado: ' . $id;
    }
}

if ($failures !== []) {
    fwrite(STDERR, 'FALLO — ' . implode('; ', $failures) . PHP_EOL);
    exit(1);
}

echo 'OK — ' . count($checks) . ' contratos, ' . count($legacy) . ' regresiones y 6 actions/permisos verificados.' . PHP_EOL;
