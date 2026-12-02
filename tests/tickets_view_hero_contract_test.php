<?php

declare(strict_types=1);

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$view = (string) file_get_contents($baseDir . '/views/tickets_view.php');
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(str_contains($view, "\$moduleHeroKey = 'tickets';"), 'El detalle declara la identidad Tickets del CoreHero.');
$assert(str_contains($view, "\$moduleHeroTitle = (string) \$ticket['subject'];"), 'El asunto permanece como título principal del detalle.');
$assert(str_contains($view, "include __DIR__ . '/partials/module_hero.php';"), 'El detalle compone el CoreHero compartido.');
$assert(str_contains($view, "\$moduleHeroSectionClass = 'ticket-detail-hero';"), 'El detalle limita sus ajustes tipográficos a su propia instancia.');
$assert(str_contains($view, 'data-ticket-detail-context'), 'Los metadatos operativos permanecen bajo el CoreHero.');
$assert(!str_contains($view, 'class="flex flex-col md:flex-row md:items-start justify-between gap-4 min-w-0"'), 'Se retira la cabecera paralela anterior.');

foreach ([
    'ticket-detail-next-unread-btn',
    'ticket-detail-manage-btn',
    'ticket-detail-contact-btn',
    'ticket-detail-tags-btn',
    'ticket-detail-mark-unread-btn',
    'ticket-detail-more-btn',
] as $actionId) {
    $assert(str_contains($view, 'id="' . $actionId . '"'), 'Se conserva la acción #' . $actionId . '.');
}

$assert(str_contains($view, 'router.php?view=tickets_view&action=close'), 'Cerrar conserva su endpoint HTMX.');
$assert(str_contains($view, 'router.php?view=tickets_view&action=reopen'), 'Reabrir conserva su endpoint HTMX.');
$assert(str_contains($view, 'router.php?view=tickets&modo=lista') && str_contains($view, 'admin.php?view=tickets&modo=lista'), 'Volver conserva ruta de fragmento e historial público.');
$assert(str_contains($view, "require_once __DIR__ . '/../src/Tickets/ticket_message_renderer.php';"), 'El detalle staff reutiliza el renderizador seguro de mensajes Tickets.');
$assert(!str_contains($view, "htmx.trigger(form, 'submit')"), 'La respuesta HTMX no vuelve a disparar el submit ni duplica mensajes.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
