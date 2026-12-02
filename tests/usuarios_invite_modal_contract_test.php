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

$inviteStart = strpos($view, 'id="user-invite-modal"');
$profileStart = strpos($view, 'id="user-profile-modal"');
$inviteModal = $inviteStart !== false && $profileStart !== false
    ? substr($view, $inviteStart, $profileStart - $inviteStart)
    : '';

$assert(
    str_contains($inviteModal, 'data-core-pines-modal-root="1"')
        && str_contains($inviteModal, 'data-core-pines-modal-variant="settings"')
        && str_contains($inviteModal, 'role="dialog"')
        && str_contains($inviteModal, 'aria-modal="true"')
        && str_contains($inviteModal, 'aria-labelledby="user-invite-modal-title"'),
    'La invitación declara el root settings y diálogo accesible de CorePines.'
);
$assert(
    str_contains($inviteModal, 'data-core-pines-modal-backdrop="1"')
        && substr_count($inviteModal, 'data-core-pines-modal-close="1"') >= 2,
    'El backdrop, la cabecera y cancelar delegan el cierre de la invitación en CorePines.'
);
$assert(
    str_contains($inviteModal, 'hx-post="router.php?view=<?php echo urlencode($usuarios_action_view); ?>&action=invite"')
        && str_contains($inviteModal, 'hx-target="<?php echo s($usuarios_hx_target); ?>"')
        && str_contains($inviteModal, 'hx-swap="innerHTML"')
        && str_contains($inviteModal, 'hx-on::after-request="window.CorePines.closeModal(\'user-invite-modal\')"')
        && str_contains($inviteModal, 'name="invite_email"')
        && str_contains($inviteModal, 'name="invite_group_id"')
        && str_contains($inviteModal, 'data-core-select'),
    'El formulario conserva su contrato invite HTMX, campos y CoreSelect, y cierra como user-modal tras la respuesta.'
);
$assert(
    str_contains($view, "window.CorePines.openModal('user-invite-modal'")
        && str_contains($view, 'window.CorePines.mountModals(document)')
        && str_contains($view, 'window.CoreSelect.remount(inviteModal)'),
    'La apertura y el montaje de la invitación delegan en CorePines y remontan CoreSelect.'
);
$assert(
    !str_contains($view, 'user-invite-backdrop')
        && !str_contains($view, "inviteModal?.classList.remove('hidden')")
        && !str_contains($view, "inviteModal?.classList.add('hidden')"),
    'La invitación no conserva ciclo de vida vanilla, para foco, Escape, scroll y retorno de foco del primitive.'
);
$assert(
    str_contains($view, '<?php if ($canCreateUsers): ?>')
        && str_contains($inviteModal, '<?php if ($canCreateUsers): ?>'),
    'La invitación conserva el renderizado de acciones condicionado al permiso de creación.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
