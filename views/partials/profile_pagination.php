<?php

$profilePaginationPage = max(1, (int) ($profile_pagination_page ?? 1));
$profilePaginationPages = max(1, (int) ($profile_pagination_pages ?? 1));
$profilePaginationTotal = max(0, (int) ($profile_pagination_total ?? 0));
$profilePaginationItems = max(0, (int) ($profile_pagination_items ?? 0));
$profilePaginationLabel = trim((string) ($profile_pagination_label ?? 'registros')) ?: 'registros';
$profilePaginationBaseUrl = trim((string) ($profile_pagination_base_url ?? ''));
$profilePaginationPageParam = trim((string) ($profile_pagination_page_param ?? 'profile_page')) ?: 'profile_page';
$profilePaginationTarget = trim((string) ($profile_pagination_target ?? '#main-content')) ?: '#main-content';
$profilePaginationSelect = trim((string) ($profile_pagination_select ?? ''));
$profilePaginationSwap = trim((string) ($profile_pagination_swap ?? 'innerHTML')) ?: 'innerHTML';
$profilePaginationFrom = $profilePaginationTotal > 0 ? (($profilePaginationPage - 1) * max(1, (int) ($profile_pagination_per_page ?? 1))) + 1 : 0;
$profilePaginationTo = min($profilePaginationTotal, $profilePaginationFrom + $profilePaginationItems - 1);
$profilePaginationUrl = static function (int $page) use ($profilePaginationBaseUrl, $profilePaginationPageParam): string {
    $separator = str_contains($profilePaginationBaseUrl, '?') ? '&' : '?';
    return $profilePaginationBaseUrl . $separator . rawurlencode($profilePaginationPageParam) . '=' . max(1, $page);
};
$profilePaginationAttrs = static function (int $page) use ($profilePaginationUrl, $profilePaginationTarget, $profilePaginationSelect, $profilePaginationSwap): string {
    $url = $profilePaginationUrl($page);
    return ' href="' . s($url) . '" hx-get="' . s($url) . '" hx-target="' . s($profilePaginationTarget) . '"' . ($profilePaginationSelect !== '' ? ' hx-select="' . s($profilePaginationSelect) . '"' : '') . ' hx-swap="' . s($profilePaginationSwap) . '"';
};
?>
<?php if ($profilePaginationTotal > 0): ?>
    <nav class="profile-pagination mt-4 flex flex-col gap-3 border-t border-secondary/10 pt-3 sm:flex-row sm:items-center sm:justify-between" aria-label="Paginación de <?php echo s($profilePaginationLabel); ?>">
        <p class="label-mono text-[9px] text-secondary" aria-live="polite">Mostrando <?php echo (int) $profilePaginationFrom; ?>-<?php echo (int) $profilePaginationTo; ?> de <?php echo (int) $profilePaginationTotal; ?> <?php echo s($profilePaginationLabel); ?></p>
        <div class="flex items-center gap-2">
            <?php if ($profilePaginationPage > 1): ?>
                <a<?php echo $profilePaginationAttrs($profilePaginationPage - 1); ?> class="rounded-md border border-secondary/20 px-3 py-1.5 label-mono text-[9px] text-primary hover:border-tertiary/40 hover:text-tertiary">Anterior</a>
            <?php else: ?>
                <span class="rounded-md px-3 py-1.5 label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>" aria-disabled="true">Anterior</span>
            <?php endif; ?>
            <span class="label-mono text-[9px] text-secondary">Página <?php echo (int) $profilePaginationPage; ?> de <?php echo (int) $profilePaginationPages; ?></span>
            <?php if ($profilePaginationPage < $profilePaginationPages): ?>
                <a<?php echo $profilePaginationAttrs($profilePaginationPage + 1); ?> class="rounded-md border border-secondary/20 px-3 py-1.5 label-mono text-[9px] text-primary hover:border-tertiary/40 hover:text-tertiary">Siguiente</a>
            <?php else: ?>
                <span class="rounded-md px-3 py-1.5 label-mono text-[9px] <?php echo ui_badge_skin_classes('neutral'); ?>" aria-disabled="true">Siguiente</span>
            <?php endif; ?>
        </div>
    </nav>
<?php endif; ?>
