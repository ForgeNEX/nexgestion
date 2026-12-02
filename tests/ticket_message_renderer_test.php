<?php
declare(strict_types=1);

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
require_once $baseDir . '/src/Tickets/ticket_message_renderer.php';

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$rich = tickets_render_message_html('<p>Necesito el <strong>catálogo</strong>.</p>');
$assert(str_contains($rich, '<p>Necesito el <strong>catálogo</strong>.</p>'), 'Conserva el HTML permitido del editor en ambos paneles.');

$checklist = tickets_render_message_html('<ul class="ce-checklist-readonly"><li><label><input type="checkbox" disabled checked> <span>Revisado</span></label></li></ul>');
$assert(str_contains($checklist, 'ce-checklist-readonly') && str_contains($checklist, 'type="checkbox"'), 'Conserva la checklist readonly producida por CoreRichEditor.');

$image = tickets_render_message_html('<figure><img src="/media/catalogo.jpg" alt="Catálogo"><figcaption>Catálogo</figcaption></figure>');
$assert(str_contains($image, '<img src="/media/catalogo.jpg" alt="Catálogo">'), 'Conserva imágenes internas producidas por CoreRichEditor.');

$link = tickets_render_message_html('<a href="https://example.test" target="_blank">Ver catálogo</a>');
$assert(str_contains($link, 'href="https://example.test"') && str_contains($link, 'rel="noopener noreferrer"'), 'Conserva enlaces seguros y protege las aperturas externas.');

$unsafe = tickets_render_message_html('<script>alert(1)</script><a href="javascript:alert(1)" onclick="alert(1)">Enlace</a><img src="javascript:alert(1)" onerror="alert(1)">');
$assert(!str_contains($unsafe, '<script') && !str_contains($unsafe, 'javascript:') && !str_contains($unsafe, 'onclick') && !str_contains($unsafe, '<img'), 'Elimina elementos, atributos y URLs no seguros.');

$plain = tickets_render_message_html("Una línea\notra línea");
$assert($plain === 'Una línea<br />' . PHP_EOL . 'otra línea', 'Mantiene texto plano con saltos de línea seguros.');

$plainText = tickets_render_message_text('<p>Necesito el <strong>catálogo</strong>.</p><ul><li>PDF</li><li>Precio</li></ul>');
$assert($plainText === "Necesito el catálogo.\nPDF\nPrecio", 'Expone una representación de texto seguro para clientes no HTML.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
