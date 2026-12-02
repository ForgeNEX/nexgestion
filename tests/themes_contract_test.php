<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use App\Themes\ThemeCompiler;
use App\Themes\ThemeManager;
use App\Themes\ThemeResolver;
use App\Themes\ThemeSchema;
use App\Themes\ThemeValidator;

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$manager = new ThemeManager(__DIR__ . '/../themes');
$themes = $manager->getThemes();
$assert(count($themes) >= 1, 'Se cargan todos los temas instalados');
$assert(($manager->resolveTheme(null)['slug'] ?? '') === 'nexo-foundation', 'Nexo Foundation es el tema predeterminado');

$readThemeToken = static function (array $tokens, string $path): ?string {
    foreach (explode('.', $path) as $segment) {
        if (!is_array($tokens) || !array_key_exists($segment, $tokens)) {
            return null;
        }
        $tokens = $tokens[$segment];
    }
    return is_string($tokens) ? $tokens : null;
};
$contrastRatio = static function (?string $left, ?string $right): ?float {
    $toRgb = static function (?string $color): ?array {
        if (!is_string($color) || preg_match('/^#([a-f0-9]{3}|[a-f0-9]{6})$/i', $color, $match) !== 1) {
            return null;
        }
        $hex = $match[1];
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    };
    $relativeLuminance = static function (array $rgb): float {
        $channels = array_map(static function (int $channel): float {
            $channel /= 255;
            return $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
        }, $rgb);
        return (0.2126 * $channels[0]) + (0.7152 * $channels[1]) + (0.0722 * $channels[2]);
    };
    $leftRgb = $toRgb($left);
    $rightRgb = $toRgb($right);
    if ($leftRgb === null || $rightRgb === null) {
        return null;
    }
    $leftLuminance = $relativeLuminance($leftRgb);
    $rightLuminance = $relativeLuminance($rightRgb);
    return (max($leftLuminance, $rightLuminance) + 0.05) / (min($leftLuminance, $rightLuminance) + 0.05);
};

$defaults = ThemeSchema::legacyDefaults();
foreach ($themes as $theme) {
    $slug = (string) ($theme['slug'] ?? 'unknown');
    $tokens = is_array($theme['tokens'] ?? null) ? $theme['tokens'] : [];
    foreach (['colors', 'typography', 'rounded', 'spacing', 'components'] as $group) {
        $assert(isset($tokens[$group]) && is_array($tokens[$group]), $slug . ' conserva grupo legacy ' . $group);
    }
    foreach (array_keys($defaults['colors']) as $color) {
        $assert(isset($tokens['colors'][$color]), $slug . ' resuelve color legacy ' . $color);
    }
    $assert(($theme['resolved']['schemaVersion'] ?? '') === '2.0', $slug . ' se adapta al contrato v2');

    $contrastPairs = [
        ['semantic.content.primary', 'semantic.surface.canvas'],
        ['semantic.content.inverse', 'semantic.action.primary'],
        ['semantic.navigation.content', 'semantic.navigation.background'],
        ['semantic.navigation.active_content', 'semantic.navigation.active'],
        ['component.button.primary.content', 'component.button.primary.background'],
        ['component.button.secondary.content', 'component.button.secondary.background'],
        ['component.button.danger.content', 'component.button.danger.background'],
        ['component.input.content', 'component.input.background'],
        ['component.choice.content', 'component.choice.background'],
        ['component.select.triggerContent', 'component.select.triggerBackground'],
        ['component.card.content', 'component.card.background'],
        ['component.dashboardGrid.widget.content', 'component.dashboardGrid.widget.background'],
        ['component.dashboardGrid.kpi.content', 'component.dashboardGrid.kpi.background'],
        ['component.dashboardGrid.kpi.label', 'component.dashboardGrid.kpi.background'],
        ['component.dashboardGrid.kpi.value', 'component.dashboardGrid.kpi.background'],
        ['component.dashboardGrid.panel.content', 'component.dashboardGrid.panel.background'],
        ['component.table.headerContent', 'component.table.headerBackground'],
        ['component.table.rowContent', 'component.table.background'],
        ['component.modal.content', 'component.modal.background'],
        ['component.sidebar.content', 'component.sidebar.background'],
        ['component.sidebar.activeContent', 'component.sidebar.activeBackground'],
        ['component.topbar.content', 'component.topbar.background'],
        ['component.dropdown.content', 'component.dropdown.background'],
        ['component.toast.content', 'component.toast.background'],
        ['component.tooltip.content', 'component.tooltip.background'],
        ['component.tooltip.triggerContent', 'component.tooltip.triggerBackground'],
        ['component.tooltip.triggerHoverContent', 'component.tooltip.triggerHoverBackground'],
        ['component.tabs.content', 'component.tabs.background'],
        ['component.tabs.activeContent', 'component.tabs.activeBackground'],
        ['component.menu.content', 'component.menu.background'],
        ['component.hoverCard.content', 'component.hoverCard.background'],
        ['component.hoverCard.actionContent', 'component.hoverCard.actionBackground'],
        ['component.datepicker.content', 'component.datepicker.background'],
        ['component.datepicker.selectedContent', 'component.datepicker.selected'],
        ['component.filepond.content', 'component.filepond.background'],
        ['component.slideover.content', 'component.slideover.background'],
        ['component.floatingView.content', 'component.floatingView.background'],
        ['component.richEditor.content', 'component.richEditor.background'],
        ['component.richEditor.toolbarContent', 'component.richEditor.toolbarBackground'],
        ['component.richEditor.markerContent', 'component.richEditor.markerBackground'],
        ['component.tagInput.content', 'component.tagInput.background'],
        ['component.tagInput.tagContent', 'component.tagInput.tagBackground'],
        ['component.tagInput.dropdownContent', 'component.tagInput.dropdownBackground'],
        ['component.calendar.content', 'component.calendar.background'],
        ['component.calendar.buttonContent', 'component.calendar.buttonBackground'],
        ['component.calendar.eventContent', 'component.calendar.eventBackground'],
        ['component.dataGrid.content', 'component.dataGrid.background'],
        ['component.dataGrid.headerContent', 'component.dataGrid.headerBackground'],
        ['component.dataGrid.footerContent', 'component.dataGrid.footerBackground'],
        ['semantic.status.success', 'semantic.status.success_surface'],
        ['semantic.status.warning', 'semantic.status.warning_surface'],
        ['semantic.status.danger', 'semantic.status.danger_surface'],
        ['semantic.status.info', 'semantic.status.info_surface'],
        ['semantic.status.special', 'semantic.status.special_surface'],
    ];
    $contrastFailures = [];
    foreach ($contrastPairs as [$foreground, $background]) {
        $foregroundValue = $readThemeToken($theme['resolved']['tokens'] ?? [], $foreground);
        $backgroundValue = $readThemeToken($theme['resolved']['tokens'] ?? [], $background);
        if ($foregroundValue === null && $backgroundValue === null) {
            continue;
        }
        $ratio = $contrastRatio($foregroundValue, $backgroundValue);
        if ($ratio === null || $ratio < 4.5) {
            $contrastFailures[] = $foreground . ' / ' . $background;
        }
    }
    $assert($contrastFailures === [], $slug . ' mantiene contraste AA en pares contextuales: ' . implode(', ', $contrastFailures));
}

$nexoModalTokens = $manager->getThemeBySlug('nexo-foundation')['resolved']['tokens']['component'] ?? [];
$assert(isset($nexoModalTokens['button']['secondary'], $nexoModalTokens['button']['danger'], $nexoModalTokens['modal']['backdrop']), 'Nexo Foundation declara acciones secundarias, destructivas y backdrop para modales CorePines.');
$assert(isset($nexoModalTokens['choice']['accent'], $nexoModalTokens['select']['menuBackground']), 'Nexo Foundation declara choice y Select PineUI para controles CorePines.');
$assert(isset($nexoModalTokens['tabs']['activeBackground'], $nexoModalTokens['menu']['hoverBackground'], $nexoModalTokens['hoverCard']['actionBackground'], $nexoModalTokens['rating']['active']), 'Nexo Foundation declara la piel temática de interacciones CorePines.');
$assert(isset($nexoModalTokens['datepicker']['selected'], $nexoModalTokens['filepond']['accent'], $nexoModalTokens['slideover']['backdrop'], $nexoModalTokens['floatingView']['actionHover']), 'Nexo Foundation declara las primitives Core portalizadas de TVC-300.');
$assert(isset($nexoModalTokens['dashboardGrid']['gap'], $nexoModalTokens['dashboardGrid']['kpi']['accent'], $nexoModalTokens['dashboardGrid']['editor']['outline']), 'Nexo Foundation declara presentación completa para CoreDashboardGrid.');
$assert(isset($nexoModalTokens['richEditor']['toolbarBackground'], $nexoModalTokens['richEditor']['markerContent'], $nexoModalTokens['tagInput']['tagBackground'], $nexoModalTokens['calendar']['todayBackground'], $nexoModalTokens['dataGrid']['headerBackground']), 'Nexo Foundation declara la expansión visual TVC-500 para librerías compartidas.');

$resolver = new ThemeResolver();
$resolved = $resolver->resolve([
    'slug' => 'contract-test',
    'name' => 'Contract Test',
    'schemaVersion' => '2.0',
    'extends' => 'enterprise',
    'tokens' => [
        'primitive' => [
            'colors' => [
                'primary' => '#111111',
                'tertiary' => '#22CC88',
            ],
        ],
        'semantic' => [
            'action' => ['primary' => '{primitive.colors.tertiary}'],
        ],
    ],
]);
$assert(($resolved['tokens']['semantic']['action']['primary'] ?? '') === '#22CC88', 'Resuelve referencias v2');
$assert(($resolved['tokens']['layout']['shell'] ?? '') === 'sidebar', 'Hereda preset estructural');

$validator = new ThemeValidator();
$unsafe = $validator->validate([
    'slug' => 'unsafe',
    'schemaVersion' => '2.0',
    'tokens' => ['primitive' => ['colors' => ['primary' => 'red; background:url(x)']]],
]);
$assert(($unsafe['ok'] ?? true) === false, 'Rechaza valores CSS inseguros');

$compiler = new ThemeCompiler();
$css = $compiler->compileCss($resolved['tokens']);
$assert(str_contains($css, '--ds-semantic-action-primary: #22CC88;'), 'Compila variables CSS deterministas');
$assert(str_contains($css, '--ds-component-dashboardgrid-gap:'), 'Compila el contrato DashboardGrid heredado como variables CSS.');
$managerCss = $manager->compileThemeCss([
    'slug' => 'contract-test',
    'name' => 'Contract Test',
    'schemaVersion' => '2.0',
    'tokens' => ['semantic' => ['action' => ['primary' => '#22CC88']]],
]);
$assert(str_contains($managerCss, '--ds-semantic-action-primary: #22CC88;'), 'ThemeManager expone compilación v2 sin activarla en el shell');

$circularRejected = false;
try {
    $resolver->resolve([
        'slug' => 'cycle',
        'name' => 'Cycle',
        'schemaVersion' => '2.0',
        'tokens' => ['semantic' => ['a' => '{semantic.b}', 'b' => '{semantic.a}']],
    ]);
} catch (RuntimeException $exception) {
    $circularRejected = true;
}
$assert($circularRejected, 'Detecta referencias circulares');

$missingRejected = false;
try {
    $resolver->resolve([
        'slug' => 'missing',
        'name' => 'Missing',
        'schemaVersion' => '2.0',
        'tokens' => ['semantic' => ['action' => ['primary' => '{primitive.colors.unknown}']]],
    ]);
} catch (RuntimeException $exception) {
    $missingRejected = true;
}
$assert($missingRejected, 'Rechaza referencias inexistentes en temas v2');

foreach (['enterprise', 'editorial', 'soft-saas', 'industrial', 'glass', 'minimal', 'terminal'] as $preset) {
    $previewTheme = $manager->resolveThemeWithPreset('nexo-foundation', $preset);
    $assert(($previewTheme['resolved']['extends'] ?? '') === $preset, 'Resuelve preset ' . $preset);
    $assert(
        trim((string) ($previewTheme['resolved']['tokens']['layout']['shell'] ?? '')) !== '',
        'Preset ' . $preset . ' declara layout de shell'
    );
}

$unknownPreset = $validator->validate([
    'slug' => 'unknown-preset',
    'name' => 'Unknown preset',
    'schemaVersion' => '2.0',
    'extends' => 'arbitrary-layout',
    'tokens' => [],
]);
$assert(($unknownPreset['ok'] ?? true) === false, 'Rechaza presets estructurales no registrados');

$foundation = $manager->getThemeBySlug('nexo-foundation');
$assert(is_array($foundation), 'Carga el tema canónico Nexo Foundation');
$assert(($foundation['resolved']['compatibility'] ?? '') === 'native', 'Nexo Foundation usa contrato v2 nativo');
foreach (['primitive', 'semantic', 'component', 'recipes', 'layout'] as $foundationLayer) {
    $assert(
        isset($foundation['resolved']['tokens'][$foundationLayer]) && is_array($foundation['resolved']['tokens'][$foundationLayer]),
        'Nexo Foundation cubre capa ' . $foundationLayer
    );
}
$foundationVariables = $compiler->compileVariables($foundation['resolved']['tokens'] ?? []);
$assert(count($foundationVariables) >= 300, 'Nexo Foundation compila al menos 300 variables de referencia');

$runtimeCss = file_get_contents(__DIR__ . '/../assets/css/theme-runtime-v2.css');
$runtimeReferences = [];
if (is_string($runtimeCss)) {
    preg_match_all('/var\\(\\s*(--ds-[a-z0-9-]+)\\s*\\)/', $runtimeCss, $runtimeMatches);
    $runtimeReferences = array_values(array_unique($runtimeMatches[1] ?? []));
}
$runtimeLocalVariables = [
    '--ds-view-accent',
    '--ds-tone',
    '--ds-tone-surface',
    '--ds-accent',
    '--ds-accent-surface',
    '--ds-accent-border',
];
$missingRuntimeVariables = array_values(array_filter(
    $runtimeReferences,
    static fn (string $name): bool => !in_array($name, $runtimeLocalVariables, true) && !array_key_exists($name, $foundationVariables)
));
$assert($runtimeReferences !== [], 'Runtime v2 declara referencias a Design Tokens');
$assert(
    str_contains((string) $runtimeCss, 'var(--ds-component-card-shadow-hover, var(--ds-component-card-shadow))'),
    'Runtime v2 conserva el fallback de sombra hover hacia la sombra base.'
);
$assert(
    str_contains((string) $runtimeCss, '.core-dashboard-grid .core-dashboard-grid__widget')
    && str_contains((string) $runtimeCss, 'data-ds-dashboard-kpi="accented"')
    && str_contains((string) $runtimeCss, 'data-ds-dashboard-surface="framed"'),
    'Runtime v2 aplica el contrato DashboardGrid al widget encapsulado por GridStack y sus recetas.'
);
$assert($missingRuntimeVariables === [], 'Nexo Foundation cubre todas las variables requeridas por el runtime v2');
// La receta elevated vacia los portadores de rejilla, pero desde CRMUI-100 la
// exclusion es explicita: quien declara `data-ds-surface` afirma que el es la
// superficie. Sin esa salida, un contenedor que si pinta la tarjeta perdia
// borde, fondo y sombra con !important por no llevar `card` en su clase.
// CRMUI-052: la regla se invirtio tras fallar tres veces. Ya no se adivina el
// portador por lo que NO es; se declara. Un widget recibe superficie por
// defecto y solo la pierde si afirma ser portador.
$assert(
    str_contains((string) $runtimeCss, '[data-layout-item]:is([data-ds-layout-profile="external"]')
        && str_contains((string) $runtimeCss, '[data-ds-surface="none"]')
        && !str_contains((string) $runtimeCss, '[data-layout-item]:not([data-ds-surface]):not([class*="bg-"])'),
    'La receta elevated solo vacia a quien se declara portador: mount externo, superficie propia en la clase o data-ds-surface="none"'
);
$assert(str_contains((string) $runtimeCss, '[data-ds-accent-role="badge"]'), 'Runtime v2 expone rol reusable de badge con acento semántico');
$assert(str_contains((string) $runtimeCss, '[data-ds-component="icon-tile"]'), 'Runtime v2 expone primitive de icon tile');
$assert(str_contains((string) $runtimeCss, '[data-ds-component="progress"]'), 'Runtime v2 expone primitive de progreso');

$sidebarRuntime = file_get_contents(__DIR__ . '/../views/sidebar_clickup.php');
$assert(str_contains((string) $sidebarRuntime, '$v2_icon_mode === \'palette\''), 'Sidebar solo aplica paletas cuando el tema lo solicita');
$assert(
    preg_match('/use \([^\)]*\$accent_by_view[^\)]*\$sidebar_default_accent[^\)]*\)/', (string) $sidebarRuntime) === 1,
    'Renderer del sidebar captura el fallback monocromo dentro de la clausura'
);
$assert(str_contains((string) $sidebarRuntime, '$accent_by_view[$viewId] ?? $sidebar_default_accent'), 'Sidebar aplica el fallback del tema a views y módulos no catalogados');

$chartRuntime = file_get_contents(__DIR__ . '/../assets/js/core-echarts.js');
$assert(str_contains((string) $chartRuntime, '--ds-semantic-data-series-1'), 'ECharts degrada desde component.chart a semantic.data');
$assert(str_contains((string) $chartRuntime, '--ds-component-chart-tooltipbackground'), 'ECharts usa superficie de tooltip del tema');

$foundation = $manager->getThemeBySlug('nexo-foundation');
$assert(is_array($foundation), 'Carga Nexo Foundation');
$assert(($foundation['resolved']['compatibility'] ?? '') === 'native', 'Nexo Foundation usa contrato v2 nativo');
$assert(($foundation['resolved']['tokens']['recipes']['list']['variant'] ?? '') === 'airy', 'Nexo Foundation declara receta de listas');
$assert(($foundation['resolved']['tokens']['recipes']['card']['variant'] ?? '') === 'elevated', 'Nexo Foundation prioriza tarjetas ligeras sobre contornos fuertes');
$assert(($foundation['resolved']['tokens']['semantic']['navigation']['background'] ?? '') === '#172B4D', 'Nexo Foundation declara rail lateral azul marino');
$assert(($foundation['resolved']['tokens']['component']['sidebar']['iconColorMode'] ?? '') === 'monochrome', 'Nexo Foundation conserva iconografía monocroma');
$assert(($foundation['resolved']['tokens']['component']['sidebar']['iconColor'] ?? '') === '#A8BCD6', 'Nexo Foundation usa azul gris temático para iconos en reposo');
$assert(($foundation['resolved']['tokens']['component']['sidebar']['animatedIconBackground'] ?? '') === 'transparent', 'Nexo Foundation deja sin fondo los iconos animados.');
$assert(($foundation['resolved']['tokens']['component']['sidebar']['buttonActiveBackground'] ?? '') === '#213D66', 'Nexo Foundation conserva activo azul para icono blanco y borde azul');
$assert(trim((string) ($foundation['resolved']['tokens']['component']['chart']['seriesPrimary'] ?? '')) !== '', 'Nexo Foundation conecta la paleta semántica con charts');
$assert(trim((string) ($foundation['resolved']['tokens']['component']['progress']['track'] ?? '')) !== '', 'Nexo Foundation resuelve primitive de progreso');

$foundationDark = $manager->getThemeBySlug('nexo-foundation-dark');
$assert(is_array($foundationDark), 'Carga Nexo Foundation Oscuro');
$assert(($foundation['meta']['counterpart'] ?? '') === 'nexo-foundation-dark', 'Foundation declara su pareja oscura');
$assert(($foundationDark['resolved']['compatibility'] ?? '') === 'native', 'Nexo Foundation Oscuro usa contrato v2 nativo');
$assert(($foundationDark['meta']['appearance'] ?? '') === 'dark', 'Nexo Foundation Oscuro declara apariencia oscura');
$assert(($foundationDark['meta']['counterpart'] ?? '') === 'nexo-foundation', 'Foundation Oscuro declara su pareja clara');
$assert(($foundationDark['resolved']['tokens']['primitive']['typography']['body']['fontFamily'] ?? '') === 'Assistant', 'Foundation Oscuro conserva la tipografía de la receta');
$assert(($foundationDark['resolved']['tokens']['recipes']['dashboard']['surface'] ?? '') === 'framed', 'Foundation Oscuro conserva la receta de dashboard');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
