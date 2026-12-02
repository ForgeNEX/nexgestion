<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string) file_get_contents($root . '/views/usuarios.php');
$gate = (string) file_get_contents($root . '/actions/_http_gate.php');

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(
    str_contains($view, 'id="user-profile-template"')
        && str_contains($view, 'data-user-profile-text="name"')
        && str_contains($view, 'data-user-profile-history')
        && str_contains($view, 'data-user-profile-timeline'),
    'El perfil parte de una plantilla estática con slots de texto y colecciones controladas.'
);

$assert(
    !str_contains($view, 'profileContent.innerHTML'),
    'Los datos del perfil no alcanzan el sink innerHTML.'
);

$assert(
    str_contains($view, "node.textContent = String(value ?? '')")
        && str_contains($view, "setProfileText(profileFragment, 'name', u.name)")
        && str_contains($view, "setProfileText(profileFragment, 'email', u.email)")
        && str_contains($view, "setProfileText(profileFragment, 'department', u.department || 'Sin departamento')"),
    'Nombre, email y departamento se insertan mediante textContent.'
);

$assert(
    str_contains($view, 'historyDescription.textContent = String(item.description || \'\')')
        && str_contains($view, 'timelineTitle.textContent = String(item.title || \'\')')
        && str_contains($view, 'timelineMeta.textContent ='),
    'Historial y timeline construyen sus campos persistidos como texto.'
);

$assert(
    str_contains($view, 'profileContent.replaceChildren(profileFragment)')
        && str_contains($view, 'profileContent.replaceChildren(statusNode)'),
    'Estados y perfil sustituyen nodos sin parsear HTML dinámico.'
);

$assert(
    str_contains($gate, "'usuarios/profile.php'")
        && str_contains($gate, "'configuracion_usuarios.ver'")
        && str_contains($gate, "'usuarios.ver'"),
    'La corrección conserva la autorización central del endpoint de perfil.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
