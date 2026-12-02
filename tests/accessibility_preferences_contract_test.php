<?php

$root = dirname(__DIR__);
$admin = (string) file_get_contents($root . '/admin.php');
$css = (string) file_get_contents($root . '/assets/css/crm-compact-base.css');

foreach ([
    'data-core-pines-modal-root="1"',
    'data-a11y-high-contrast="1"',
    'data-a11y-focus-visible="1"',
    'data-a11y-underlined-links="1"',
    'data-a11y-reduce-motion="1"',
    'data-a11y-line-height="1"',
    'class="core-pines-choice"',
    "window.CorePines.openModal(modal",
] as $needle) {
    if (!str_contains($admin, $needle)) {
        fwrite(STDERR, "Contrato de preferencias de accesibilidad incompleto: {$needle}\n");
        exit(1);
    }
}

foreach ([
    'body.a11y-focus-visible',
    'body.a11y-underlined-links',
    'html[data-a11y-reduce-motion="true"]',
    'body[data-a11y-line-height="1"]',
] as $needle) {
    if (!str_contains($css, $needle)) {
        fwrite(STDERR, "Regla visual de accesibilidad ausente: {$needle}\n");
        exit(1);
    }
}

foreach (['core-motion.js', 'core-auto-animate.js', 'core-confetti.js'] as $file) {
    $source = (string) file_get_contents($root . '/assets/js/' . $file);
    if (!str_contains($source, "document.documentElement.dataset.a11yReduceMotion === 'true'")) {
        fwrite(STDERR, "El runtime {$file} no respeta reducir movimiento.\n");
        exit(1);
    }
}

echo "accessibility preferences contract: OK\n";
