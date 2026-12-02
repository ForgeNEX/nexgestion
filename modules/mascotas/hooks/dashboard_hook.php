<?php
return static function (array $stats = [], array $activeWidgetIds = [], array $widgetCatalog = []): void {
    echo '<div class="rounded-md border border-secondary/15 bg-surface px-4 py-3">';
    echo '<p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Hook modular</p>';
    echo '<p class="text-sm text-primary mt-1">Render desde hooks/dashboard_hook.php (dashboard_widgets).</p>';
    echo '</div>';
};
