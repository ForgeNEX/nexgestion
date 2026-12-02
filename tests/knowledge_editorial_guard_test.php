<?php

declare(strict_types=1);

require_once __DIR__ . '/../actions/knowledge/_knowledge_utils.php';

$failures = [];

$html = knowledge_sanitize_html('<p onclick="alert(1)">Guía <strong>segura</strong><script>alert(2)</script><a href="javascript:alert(3)">enlace</a></p>');
if (str_contains($html, '<script') || str_contains($html, 'onclick=') || str_contains($html, 'javascript:')) {
    $failures[] = 'El sanitizador no eliminó contenido ejecutable.';
}
if (!str_contains($html, '<strong>segura</strong>')) {
    $failures[] = 'El sanitizador eliminó contenido editorial permitido.';
}

$text = knowledge_normalize_content_text('<p>Regla <strong>operativa</strong></p>', '<b>Regla operativa</b>');
if ($text !== 'Regla operativa') {
    $failures[] = 'content_text no se normalizó como texto seguro.';
}

if (!in_array('published', ['draft', 'published', 'archived'], true)
    || knowledge_normalize_status('invalid') !== 'draft'
    || knowledge_normalize_visibility('invalid') !== 'internal') {
    $failures[] = 'Las normalizaciones editoriales no son coherentes.';
}

if ($failures !== []) {
    fwrite(STDERR, "Knowledge editorial guard test failed:\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}

echo "Knowledge editorial guard test passed.\n";
