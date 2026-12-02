<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string) file_get_contents($root . '/views/usuarios.php');
$deleteAction = (string) file_get_contents($root . '/actions/usuarios/delete.php');
$lifecycleService = (string) file_get_contents($root . '/src/Application/Service/UserLifecycleService.php');

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$deleteStart = strpos($view, 'id="user-delete-modal"');
$deleteEnd = strpos($view, '<?php endif; ?>', $deleteStart ?: 0);
$deleteModal = $deleteStart !== false && $deleteEnd !== false
    ? substr($view, $deleteStart, $deleteEnd - $deleteStart)
    : '';

$assert(
    str_contains($deleteModal, 'data-core-pines-modal-root="1"')
        && str_contains($deleteModal, 'data-core-pines-modal-variant="settings"')
        && str_contains($deleteModal, 'hidden')
        && str_contains($deleteModal, 'aria-hidden="true"'),
    'La eliminación declara una raíz CorePines settings inicialmente oculta.'
);
$assert(
    str_contains($deleteModal, 'data-core-pines-modal-backdrop="1"')
        && str_contains($deleteModal, 'core-pines-modal__viewport')
        && str_contains($deleteModal, 'role="dialog"')
        && str_contains($deleteModal, 'aria-modal="true"')
        && str_contains($deleteModal, 'aria-labelledby="user-delete-modal-title"')
        && str_contains($deleteModal, 'tabindex="-1"')
        && str_contains($deleteModal, 'data-core-pines-modal-dialog="1"')
        && str_contains($deleteModal, 'id="user-delete-modal-title"')
        && substr_count($deleteModal, 'data-core-pines-modal-close="1"') >= 2,
    'La eliminación declara backdrop, diálogo accesible y controles de cierre CorePines.'
);
$assert(
    str_contains($deleteModal, 'id="user-delete-form"')
        && str_contains($deleteModal, 'hx-post="router.php?view=<?php echo urlencode($usuarios_action_view); ?>&action=delete"')
        && str_contains($deleteModal, 'hx-target="<?php echo s($usuarios_hx_target); ?>"')
        && str_contains($deleteModal, 'hx-swap="innerHTML"')
        && str_contains($deleteModal, 'type="hidden" name="id" id="user-delete-id"')
        && str_contains($deleteModal, 'name="transfer_to_user_id" required data-core-select')
        && str_contains($deleteModal, '<?php foreach ($transferCandidates as $transferUser): ?>')
        && str_contains($deleteModal, 'type="submit"'),
    'La migración conserva formulario, transferencia requerida, CoreSelect, candidatos y submit.'
);
$assert(
    str_contains($view, '<?php if ($canDeleteUsers): ?>')
        && str_contains($view, '$isProtectedPrimaryAdmin || $isCurrentUser')
        && str_contains($view, 'deleteName.textContent = String(')
        && str_contains($deleteAction, 'auth_get_current_user($pdo)')
        && str_contains($deleteAction, 'new \\App\\Application\\Service\\UserLifecycleService')
        && str_contains($lifecycleService, 'deleteAndTransfer(int $sourceUserId, int $targetUserId, int $actorUserId)'),
    'Los gates y la transferencia segura de backend permanecen fuera del modal.'
);
$assert(
    str_contains($view, "window.CorePines.openModal('user-delete-modal', { initialFocus: '#user-delete-cancel' })")
        && str_contains($view, 'option.disabled = isSource;')
        && str_contains($view, 'option.hidden = isSource;')
        && str_contains($view, 'const firstAvailable = Array.from(deleteTransferSelect.options)')
        && str_contains($view, 'window.requestAnimationFrame(() => {')
        && str_contains($view, 'window.CoreSelect.remount(deleteModal)'),
    'La apertura prepara candidatos y delega foco/remontaje a CorePines.'
);
$assert(
    !str_contains($view, 'const closeDeleteModal = () =>')
        && !str_contains($view, 'user-delete-backdrop')
        && !str_contains($view, "deleteModal.classList.remove('hidden')")
        && !str_contains($view, "deleteModal?.classList.add('hidden')"),
    'La eliminación no conserva backdrop, cierre ni clases vanilla paralelas.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
