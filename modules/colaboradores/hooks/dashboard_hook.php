<?php
/** @var PDO $pdo */
return static function (array $stats = [], array $activeWidgetIds = [], array $widgetCatalog = []) use ($pdo): void {
    $activos = 0;
    try {
        $st = $pdo->query('SELECT COUNT(*) FROM col_colaboradores WHERE estado = "activo"');
        $activos = (int)($st ? $st->fetchColumn() : 0);
    } catch (Throwable $e) {}

    echo '<div class="rounded-md border border-secondary/15 bg-surface px-4 py-3 flex items-center gap-4">';
    echo '<span class="inline-flex h-8 w-8 items-center justify-center rounded-md bg-tertiary/10 text-tertiary"><i data-core-icon="users" class="w-4 h-4"></i></span>';
    echo '<div>';
    echo '<p class="label-mono text-[10px] text-secondary uppercase tracking-[0.16em]">Colaboradores activos</p>';
    echo '<p class="text-xl font-display font-bold text-primary">' . $activos . '</p>';
    echo '</div>';
    echo '</div>';
};
