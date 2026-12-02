<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string) file_get_contents($root . '/views/usuarios.php');

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$profileStart = strpos($view, 'id="user-profile-modal"');
$profileTemplateStart = strpos($view, 'id="user-profile-template"');
$deleteStart = strpos($view, 'id="user-delete-modal"');
$profileModal = $profileStart !== false && $profileTemplateStart !== false
    ? substr($view, $profileStart, $profileTemplateStart - $profileStart)
    : '';
$deleteModal = $deleteStart !== false ? substr($view, $deleteStart, 2600) : '';

$assert(
    str_contains($profileModal, 'data-core-pines-modal-root="1"')
        && str_contains($profileModal, 'data-core-pines-modal-variant="settings"')
        && str_contains($profileModal, 'data-core-pines-modal-size="wide"')
        && str_contains($profileModal, 'hidden')
        && str_contains($profileModal, 'aria-hidden="true"'),
    'El perfil declara la raíz CorePines settings/wide inicialmente oculta.'
);
$assert(
    str_contains($profileModal, 'data-core-pines-modal-backdrop="1"')
        && str_contains($profileModal, 'role="dialog"')
        && str_contains($profileModal, 'aria-modal="true"')
        && str_contains($profileModal, 'aria-labelledby="user-profile-modal-title"')
        && str_contains($profileModal, 'tabindex="-1"')
        && str_contains($profileModal, 'data-core-pines-modal-dialog="1"')
        && str_contains($profileModal, 'id="user-profile-modal-title"')
        && str_contains($profileModal, 'id="user-profile-close"')
        && str_contains($profileModal, 'data-core-pines-modal-close="1"'),
    'El perfil declara backdrop, diálogo accesible, título y cierre del primitive.'
);
$assert(
    str_contains($profileModal, 'id="user-profile-content"')
        && str_contains($view, "window.CorePines.openModal('user-profile-modal', { initialFocus: '#user-profile-close' })"),
    'El contenido del perfil permanece en su destino y la apertura delega foco en CorePines.'
);
$assert(
    !str_contains($view, 'closeProfileModal')
        && !str_contains($view, 'user-profile-backdrop')
        && !str_contains($view, "profileModal.classList.remove('hidden')")
        && !str_contains($view, "profileModal?.classList.add('hidden')"),
    'El perfil no conserva cierres, backdrop ni clases vanilla paralelas.'
);
$assert(
    str_contains($view, "fetch(`actions/usuarios/profile.php?id=\${encodeURIComponent(userId)}`, { credentials: 'same-origin' })")
        && str_contains($view, "renderProfileStatus('Cargando perfil...')")
        && str_contains($view, 'profileContent.replaceChildren(profileFragment)')
        && str_contains($view, 'new window.CalHeatmap()'),
    'La migración conserva fetch, estados, renderer seguro y CalHeatmap del perfil.'
);
$assert(
    str_contains($profileModal, 'data-core-pines-modal-root="1"')
        && str_contains($view, 'id="user-delete-modal"'),
    'El perfil permanece CorePines; la eliminación se cubre por su contrato focal.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
