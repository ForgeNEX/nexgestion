<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$render = static function (array $coreKpiCard) use ($root): string {
    ob_start();
    include $root . '/views/partials/core_kpi_card.php';
    return (string) ob_get_clean();
};

$rendered = $render([
    'id' => 'kpi_clients',
    'label' => 'Clientes <script>alert(1)</script>',
    'value' => '42',
    'unit' => 'clientes',
    'tone' => 'success',
    'description' => 'Total de clientes "activos".',
    'meta' => 'Cartera',
    'trend' => [
        'direction' => 'up',
        'tone' => 'success',
        'value' => '+12,4%',
        'label' => 'frente al mes anterior',
        'series' => [8, 10, 9, 12, 11, 14],
    ],
    'href' => 'admin.php?view=clientes&modo=lista',
    'hx' => [
        'get' => 'router.php?view=clientes&modo=lista',
        'target' => '#main-content',
        'swap' => 'innerHTML',
    ],
]);

$assert(
    str_contains($rendered, 'data-core-kpi-card="1"')
        && str_contains($rendered, 'data-core-kpi-card-id="kpi_clients"')
        && str_contains($rendered, 'data-ds-component="kpi-card"')
        && str_contains($rendered, 'data-ds-accent="success"'),
    'CoreKpiCard publica identidad, componente y tono semántico.'
);
$assert(
    str_contains($rendered, 'href="admin.php?view=clientes&amp;modo=lista"')
        && str_contains($rendered, 'hx-get="router.php?view=clientes&amp;modo=lista"')
        && str_contains($rendered, 'hx-target="#main-content"')
        && str_contains($rendered, 'hx-swap="innerHTML"'),
    'CoreKpiCard conserva fallback HTML y navegación HTMX declarada por el dominio.'
);
$assert(
    str_contains($rendered, 'data-ds-accent-role="label"')
        && str_contains($rendered, 'data-ds-accent-role="value"')
        && str_contains($rendered, 'data-core-kpi-card-unit="1"')
        && str_contains($rendered, 'data-core-kpi-card-region="trend"')
        && str_contains($rendered, 'core-kpi-card__sparkline')
        && str_contains($rendered, 'data-crm-chart="echarts"')
        && str_contains($rendered, 'data-crm-chart-variant="sparkline"')
        && str_contains($rendered, '&quot;type&quot;:&quot;sparkline&quot;')
        && str_contains($rendered, '+12,4%')
        && str_contains($rendered, 'frente al mes anterior'),
    'CoreKpiCard compone label, valor, unidad y una comparativa visual compacta.'
);
$assert(
    !str_contains($rendered, 'data-core-pines-tooltip')
        && !str_contains($rendered, 'data-ds-component="badge"')
        && !str_contains($rendered, 'Total de clientes')
        && !str_contains($rendered, 'Cartera')
        && str_contains($rendered, 'Clientes &lt;script&gt;alert(1)&lt;/script&gt;')
        && !str_contains($rendered, '<script>'),
    'CoreKpiCard elimina tooltip y badge, ignora metadatos legacy y escapa el contenido visible.'
);

$invalidTone = $render([
    'id' => 'kpi_clients',
    'label' => 'Clientes',
    'value' => '42',
    'tone' => 'not-a-tone',
]);
$assert(str_contains($invalidTone, 'data-ds-accent="neutral"'), 'CoreKpiCard normaliza tonos no reconocidos a neutral.');

$nonInteractive = $render([
    'id' => 'gastos_balance',
    'label' => 'Balance',
    'value' => '125,00',
    'tone' => 'success',
    'description' => 'Ingresos menos gastos visibles.',
    'meta' => 'Filtro actual',
    'surface' => true,
]);
$assert(
    str_contains($nonInteractive, 'data-core-kpi-card-id="gastos_balance"')
        && str_contains($nonInteractive, 'data-ds-surface="card"')
        && !str_contains($nonInteractive, ' href=')
        && !str_contains($nonInteractive, ' hx-get=')
        && !str_contains($nonInteractive, 'core-kpi-card__action--interactive')
        && !str_contains($nonInteractive, 'data-core-kpi-card-region="trend"'),
    'CoreKpiCard compone una métrica informativa sin inventar navegación ni hover interactivo.'
);

/* -------------------------------------------------------------------------
 * LO QUE LA PRIMITIVA GANO PARA ABSORBER LA TARJETA DE AJUSTES.
 *
 * Configuracion mantenia su propia tarjeta -55 usos- porque esta no sabia
 * hacer tres cosas: una tercera linea sin tendencia, una densidad compacta y
 * un valor que tome el acento cuando el numero ES la señal. Las tres son
 * OPT-IN: sin declararlas, la tarjeta rinde exactamente como antes.
 * ---------------------------------------------------------------------- */

$conExtras = $render([
    'id' => 'ajustes_grupos',
    'label' => 'Grupos protegidos',
    'value' => '3',
    'hint' => 'de 7 grupos con permisos propios',
    'density' => 'compact',
    'emphasis' => true,
    'tone' => 'info',
]);
$assert(
    str_contains($conExtras, 'data-core-kpi-card-region="hint"') && str_contains($conExtras, 'de 7 grupos con permisos propios'),
    'La tercera linea se rinde en su propia region, sin inventar una tendencia.'
);
$assert(
    !str_contains($conExtras, 'data-core-kpi-card-region="trend"'),
    'Una tarjeta con hint y sin tendencia NO dibuja flecha ni sparkline: son cosas distintas.'
);
$assert(
    str_contains($conExtras, 'data-core-kpi-card-density="compact"') && str_contains($conExtras, 'data-core-kpi-card-emphasis="1"'),
    'La densidad y el acento del valor viajan como atributo, que es lo que lee la hoja.'
);

$porDefecto = $render(['id' => 'sin_extras', 'label' => 'Pendientes', 'value' => '12']);
$assert(
    !str_contains($porDefecto, 'data-core-kpi-card-region="hint"')
        && !str_contains($porDefecto, 'data-core-kpi-card-density')
        && !str_contains($porDefecto, 'data-core-kpi-card-emphasis'),
    'Sin declararlas, las tres capacidades no dejan rastro: la tarjeta del dashboard rinde igual que antes.'
);

$densidadInventada = $render(['id' => 'x', 'label' => 'X', 'value' => '1', 'density' => 'gigante']);
$assert(
    !str_contains($densidadInventada, 'data-core-kpi-card-density'),
    'Una densidad no publicada cae a la normal en vez de emitir un atributo que nadie viste.'
);

$hoja = (string) file_get_contents(dirname(__DIR__) . '/assets/css/theme-runtime-v2.css');
$assert(
    str_contains($hoja, '[data-core-kpi-card="1"] .core-kpi-card__hint {')
        && str_contains($hoja, '[data-core-kpi-card-density="compact"] .core-kpi-card__value')
        && str_contains($hoja, '[data-core-kpi-card-emphasis="1"] .core-kpi-card__value'),
    'Las tres capacidades tienen regla: un atributo sin hoja no pinta nada.'
);
$assert(
    str_contains($hoja, 'html[data-ds-v2="1"] [data-core-kpi-card="1"][data-core-kpi-card-emphasis="1"] .core-kpi-card__value {'),
    'La regla del valor acentuado suma un atributo mas que la que fija content-primary: sin eso perderia la cascada.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
