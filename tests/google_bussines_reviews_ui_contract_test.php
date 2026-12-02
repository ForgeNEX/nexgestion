<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$view = file_get_contents($root . '/modules/google_bussines/views/reviews.php');
$manifestJson = file_get_contents($root . '/modules/google_bussines/manifest.json');
if ($view === false) {
    throw new RuntimeException('No se pudo leer la vista de Reseñas y preguntas.');
}
$manifest = json_decode($manifestJson ?: '', true, 512, JSON_THROW_ON_ERROR);

$checks = [
    'la vista conserva el permiso de lectura' => "gb_require('ver');",
    'búsqueda conserva el campo y HTMX' => 'id="gb-reviews-query" type="search" name="q"',
    'filtros conservan target y swap' => 'hx-target="#gb-reviews-region" hx-swap="outerHTML"',
    'filtros conservan el disparador de búsqueda' => 'input changed delay:350ms from:find input[name=q]',
    'filtros conservan sus nombres públicos' => 'name="resp"',
    'filtros conservan fechas y ficha seleccionada' => 'name="desde"',
    'filtros conservan fecha final y ficha seleccionada' => 'name="hasta"',
    'el borrador IA conserva el payload de solo id' => "ACTION('review_ia_borrador'), { id: id }",
    'la respuesta conserva el payload manual' => "ACTION('review_responder'), { id: id, respuesta: texto, origen: o ? o.value : 'manual' }",
    'la publicación automática conserva su payload diferenciado' => "ACTION('review_responder'), { id: id, auto: 1 }",
    'el ticket conserva el payload de solo id' => "ACTION('review_ticket'), { id: id }",
    'el borrador de pregunta conserva el payload de solo id' => "ACTION('pregunta_ia_borrador'), { id: id }",
    'la respuesta de pregunta conserva el payload manual' => "ACTION('pregunta_responder'), { id: id, respuesta: texto, origen: o ? o.value : 'manual' }",
    'el borrado conserva el payload de solo id' => "ACTION('pregunta_delete'), { id: id }",
    'select de respuesta conserva CoreSelect nativo' => 'id="gb-reviews-response-filter" name="resp" data-core-select',
    'fecha inicial queda asociada y usa CoreForm' => 'for="gb-reviews-from"',
    'fecha final queda asociada y usa CoreForm' => 'for="gb-reviews-to"',
    'selectores de estrellas usan CoreSelectable' => "ui_selectable_classes('chip')",
    'estado activo usa el contrato declarativo' => "ui_selected_attribute(\$on, 'data')",
    'campos de respuesta usan CoreForm textarea' => "ui_field_classes('textarea', 'sm')",
    'acciones estáticas usan CoreButton' => "ui_button_classes('primary', 'sm')",
    'badges usan tonos semánticos' => "ui_badge_classes('success', 'soft', 'sm')",
    'FAQ declara un modal CorePines accesible' => 'id="gb-faq-modal" data-core-pines-modal-root="1"',
    'modal FAQ declara diálogo nombrado' => 'role="dialog" aria-modal="true" aria-labelledby="gb-faq-title"',
    'apertura del modal delega foco al core' => "window.CorePines.openModal('gb-faq-modal', { initialFocus: '[name=\"pregunta\"]' })",
    'montaje idempotente incluye CorePines' => 'window.CorePines.mountModals(moduleRoot)',
    'montaje idempotente incluye CoreSelect' => 'window.CoreSelect.mount(moduleRoot)',
    'errores FAQ permanecen asociados por nombre' => 'data-err-for="pregunta"',
    'formulario conserva FormData' => 'new FormData(f)',
    'cierre exitoso delega el ciclo de vida a CorePines' => "window.CorePines.closeModal('gb-faq-modal')",
    'textos dinámicos de confirmación se escapan antes de insertar HTML' => "escapeHtml(autor)",
    'script conserva su guardia HTMX' => 'if (window.__gbReviewsInit) return;',
];

$failures = [];
foreach ($checks as $label => $needle) {
    if (!str_contains($view, $needle)) {
        $failures[] = $label;
    }
}

$legacy = [
    'el modal no conserva el overlay Alpine artesanal' => 'x-show="faq"',
    'el modal no conserva cierre fuera duplicado' => '@click.outside=',
    'el modal no conserva Escape paralelo' => '@keydown.escape.window=',
    'los campos no conservan gb_input_cls' => 'gb_input_cls(',
];
foreach ($legacy as $label => $needle) {
    if (str_contains($view, $needle)) {
        $failures[] = $label;
    }
}

foreach ([
    'review_responder' => ['gb_reviews.editar', ['POST']],
    'review_ia_borrador' => ['gb_reviews.editar', ['POST']],
    'review_ticket' => ['gb_reviews.crear', ['POST']],
    'reviews_export' => ['gb_reviews.ver', ['POST']],
    'pregunta_save' => ['gb_reviews.crear', ['POST']],
    'pregunta_responder' => ['gb_reviews.editar', ['POST']],
    'pregunta_ia_borrador' => ['gb_reviews.editar', ['POST']],
    'pregunta_delete' => ['gb_reviews.eliminar', ['POST']],
] as $id => [$permission, $methods]) {
    $action = null;
    foreach (($manifest['actions'] ?? []) as $declaration) {
        if (($declaration['id'] ?? '') === $id) {
            $action = $declaration;
            break;
        }
    }
    if ($action === null
        || ($action['view'] ?? '') !== 'gb_reviews'
        || ($action['permission'] ?? '') !== $permission
        || array_values($action['methods'] ?? []) !== $methods
        || !str_contains($view, "'" . $id . "'") && !str_contains($view, 'action=' . $id)
    ) {
        $failures[] = 'action, permiso o método alterado: ' . $id;
    }
}

if ($failures !== []) {
    fwrite(STDERR, 'FALLO — ' . implode('; ', $failures) . PHP_EOL);
    exit(1);
}

echo 'OK — ' . count($checks) . ' contratos, ' . count($legacy) . ' regresiones y 8 actions/permisos verificados.' . PHP_EOL;
