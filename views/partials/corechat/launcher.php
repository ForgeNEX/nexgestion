<?php
$corechatLauncherRoute = 'admin.php?view=corechat';
$corechatLauncherFragment = 'router.php?view=corechat';
?>
<a
    href="<?php echo s($corechatLauncherRoute); ?>"
    hx-get="<?php echo s($corechatLauncherFragment); ?>"
    hx-target="#main-content"
    hx-push-url="<?php echo s($corechatLauncherRoute); ?>"
    id="corechat-launcher"
    class="corechat-launcher corechat-launcher--topbar topbar-tool-button group"
    data-corechat-launcher="1"
    data-corechat-unread="0"
    data-corechat-mentions="0"
    title="Abrir CoreChat"
    aria-label="Abrir CoreChat"
>
    <span class="corechat-launcher__icon" aria-hidden="true">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9">
            <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v10Z"></path>
            <path d="M8 8h8M8 12h5"></path>
        </svg>
    </span>
    <span class="corechat-launcher__label">CoreChat</span>
    <span class="corechat-launcher__badge" data-corechat-launcher-badge hidden>0</span>
</a>
