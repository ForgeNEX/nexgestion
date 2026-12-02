<?php
/**
 * Hero unificado de módulo.
 *
 * Variables esperadas:
 * - $moduleHeroTitle (string, requerido)
 * - $moduleHeroKey (string, opcional): dashboard|clientes|prospectos|tareas|calendario|notas|media|tickets
 * - $moduleHeroDescription (string, opcional)
 * - $moduleHeroActionsHtml (string, opcional)
 * - $moduleHeroSectionClass (string, opcional)
 * - $moduleHeroHideTitle (bool, opcional, por defecto false)
 * - $moduleHeroOnCanvas (bool, opcional): variante `hero-canvas`. Ajusta la
 *   geometría tipográfica sobre el lienzo continuo. La superficie transparente y
 *   la separación respecto al siguiente bloque pertenecen siempre a CoreHero.
 */
$moduleHeroTitle = isset($moduleHeroTitle) ? trim((string) $moduleHeroTitle) : '';
if ($moduleHeroTitle === '') {
    return;
}
$moduleHeroKey = isset($moduleHeroKey) ? strtolower(trim((string) $moduleHeroKey)) : 'default';
$moduleHeroDescription = isset($moduleHeroDescription) ? trim((string) $moduleHeroDescription) : '';
$moduleHeroActionsHtml = isset($moduleHeroActionsHtml) ? (string) $moduleHeroActionsHtml : '';
$moduleHeroActionsClass = trim($moduleHeroActionsHtml) === '' ? 'hero-actions--empty' : '';
$moduleHeroSectionClass = isset($moduleHeroSectionClass) ? trim((string) $moduleHeroSectionClass) : '';
$moduleHeroHideTitle = isset($moduleHeroHideTitle) ? (bool) $moduleHeroHideTitle : false;
$moduleHeroCanvas = !empty($moduleHeroOnCanvas);

$moduleHeroAccentMap = [
    'dashboard' => 'bg-emerald-500',
    'clientes' => 'bg-blue-600',
    'prospectos' => 'bg-teal-500',
    'tareas' => 'bg-amber-500',
    'calendario' => 'bg-indigo-500',
    'notas' => 'bg-cyan-600',
    'media' => 'bg-violet-500',
    'tickets' => 'bg-rose-500',
    'fichador' => 'bg-blue-600',
    'real_estate' => 'bg-teal-600',
    'default' => 'bg-tertiary',
];
$moduleHeroAccentClass = $moduleHeroAccentMap[$moduleHeroKey] ?? $moduleHeroAccentMap['default'];

// CoreHero no pinta superficie propia: la variante `hero-canvas` sólo ajusta su
// geometría (barra de acento 6x32, título de 24 px y subtítulo de 13 px).
$moduleHeroSurface = $moduleHeroCanvas ? 'hero-canvas' : 'hero';
$moduleHeroShellClass = $moduleHeroCanvas
    ? 'module-hero--canvas min-w-0'
    : 'module-hero min-w-0';
$moduleHeroRowClass = $moduleHeroCanvas
    ? 'flex flex-col sm:flex-row sm:items-center justify-between gap-3 min-w-0'
    : 'flex flex-col sm:flex-row sm:items-end justify-between gap-2 sm:gap-3 min-w-0';
$moduleHeroAccentGeometryClass = $moduleHeroCanvas ? 'module-hero__accent' : 'inline-block w-[3px] h-7 rounded-full';
$moduleHeroTitleTag = $moduleHeroCanvas ? 'h1' : 'h2';
$moduleHeroTitleClass = $moduleHeroCanvas
    ? 'module-hero__title'
    : 'text-xl md:text-2xl font-display font-bold tracking-tight text-primary uppercase truncate';
$moduleHeroDescriptionClass = $moduleHeroCanvas ? 'module-hero__subtitle' : 'text-sm text-secondary mt-1';
?>
<section data-ds-component="module-hero" data-ds-module="<?php echo s($moduleHeroKey); ?>" data-ds-surface="<?php echo s($moduleHeroSurface); ?>" class="<?php echo s($moduleHeroShellClass); ?> <?php echo s($moduleHeroSectionClass); ?>">
    <div class="<?php echo s($moduleHeroRowClass); ?>">
        <div class="min-w-0">
            <div data-ds-component="hero-heading" class="flex items-center gap-3 min-w-0">
                <span class="<?php echo s($moduleHeroAccentGeometryClass); ?> <?php echo s($moduleHeroAccentClass); ?>"></span>
                <?php if ($moduleHeroHideTitle): ?>
                    <<?php echo $moduleHeroTitleTag; ?> class="sr-only"><?php echo s($moduleHeroTitle); ?></<?php echo $moduleHeroTitleTag; ?>>
                <?php else: ?>
                    <<?php echo $moduleHeroTitleTag; ?> class="<?php echo s($moduleHeroTitleClass); ?>"><?php echo s($moduleHeroTitle); ?></<?php echo $moduleHeroTitleTag; ?>>
                <?php endif; ?>
            </div>
            <?php if ($moduleHeroDescription !== ''): ?>
                <p class="<?php echo s($moduleHeroDescriptionClass); ?>"><?php echo s($moduleHeroDescription); ?></p>
            <?php endif; ?>
        </div>
        <div data-ds-component="hero-actions" class="flex flex-wrap items-center gap-2 <?php echo s($moduleHeroActionsClass); ?>">
            <?php echo $moduleHeroActionsHtml; ?>
        </div>
    </div>
</section>
