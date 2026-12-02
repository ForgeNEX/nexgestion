<?php
/**
 * Widget reusable de calendario core.
 * Parámetros esperados:
 * - $calendar_scope: global|client|prospect|module
 * - $calendar_scope_id: entero
 * - $calendar_mode: month|week
 * - $calendar_month: YYYY-MM (opcional)
 * - $calendar_week: YYYY-MM-DD (opcional)
 * - $calendar_sources: csv fuentes (opcional)
 * - $calendar_title: título visible del bloque (opcional)
 */

$calendar_scope = strtolower(trim((string) ($calendar_scope ?? 'global')));
if (!in_array($calendar_scope, ['global', 'client', 'prospect', 'module'], true)) {
    $calendar_scope = 'global';
}
$calendar_scope_id = (int) ($calendar_scope_id ?? 0);
$calendar_mode = strtolower(trim((string) ($calendar_mode ?? 'month')));
if (!in_array($calendar_mode, ['month', 'week'], true)) {
    $calendar_mode = 'month';
}
$calendar_month = trim((string) ($calendar_month ?? date('Y-m')));
if (!preg_match('/^\d{4}-\d{2}$/', $calendar_month)) {
    $calendar_month = date('Y-m');
}
$calendar_week = trim((string) ($calendar_week ?? date('Y-m-d')));
$calendar_sources = trim((string) ($calendar_sources ?? ''));
$calendar_title = trim((string) ($calendar_title ?? 'Calendario'));

$calendar_url = 'router.php?view=calendario'
    . '&mode=' . rawurlencode($calendar_mode)
    . '&month=' . rawurlencode($calendar_month)
    . '&week=' . rawurlencode($calendar_week)
    . '&scope=' . rawurlencode($calendar_scope)
    . '&scope_id=' . (int) $calendar_scope_id
    . '&embedded=1';
if ($calendar_sources !== '') {
    $calendar_url .= '&sources=' . rawurlencode($calendar_sources);
}
?>
<section class="bg-surface border border-secondary/10 rounded-lg p-4 space-y-3">
    <div class="flex items-center justify-between gap-3">
        <h3 class="font-display font-bold text-primary uppercase tracking-tight"><?php echo s($calendar_title); ?></h3>
        <span class="label-mono text-[9px] text-secondary"><?php echo s($calendar_scope); ?><?php echo $calendar_scope_id > 0 ? ' #' . (int) $calendar_scope_id : ''; ?></span>
    </div>
    <div
        data-calendar-widget-body="1"
        hx-get="<?php echo s($calendar_url); ?>"
        hx-trigger="load"
        hx-sync="this:drop"
        hx-target="this"
        hx-swap="innerHTML"
    >
        <p class="label-mono text-[10px] text-secondary">Cargando calendario...</p>
    </div>
</section>
