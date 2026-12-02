<?php
/**
 * Tarjeta métrica declarativa CoreKpiCard.
 *
 * Input: $coreKpiCard según CONTRATO_CORE_KPI_CARD.md.
 * El dominio conserva cálculo, formato, permisos, URLs y HTMX; este partial
 * compone únicamente la estructura semántica y los roles Theme V2.
 */

(static function (array $card): void {
    $escape = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $renderAttributes = static function (array $attributes) use ($escape): string {
        $html = '';
        foreach ($attributes as $name => $value) {
            $name = (string) $name;
            if (preg_match('/^[A-Za-z_:][A-Za-z0-9:._-]*$/', $name) !== 1 || $value === false || $value === null) {
                continue;
            }
            $html .= ' ' . $escape($name);
            if ($value !== true) {
                $html .= '="' . $escape($value) . '"';
            }
        }

        return $html;
    };

    $id = trim((string) ($card['id'] ?? ''));
    $label = trim((string) ($card['label'] ?? ''));
    if ($id === '' || $label === '') {
        return;
    }

    $value = (string) ($card['value'] ?? '');
    $unit = trim((string) ($card['unit'] ?? ''));
    $tone = strtolower(trim((string) ($card['tone'] ?? 'neutral')));
    if (!in_array($tone, ['neutral', 'info', 'success', 'warning', 'attention', 'danger', 'special'], true)) {
        $tone = 'neutral';
    }

    $trend = is_array($card['trend'] ?? null) ? $card['trend'] : [];
    $trendDirectionRaw = strtolower(trim((string) ($trend['direction'] ?? '')));
    $trendDirection = in_array($trendDirectionRaw, ['up', 'down', 'flat'], true) ? $trendDirectionRaw : 'flat';
    $trendTone = strtolower(trim((string) ($trend['tone'] ?? '')));
    if (!in_array($trendTone, ['neutral', 'info', 'success', 'warning', 'attention', 'danger', 'special'], true)) {
        $trendTone = $trendDirection === 'up' ? 'success' : ($trendDirection === 'down' ? 'danger' : 'neutral');
    }
    $trendValue = trim((string) ($trend['value'] ?? ''));
    $trendLabel = trim((string) ($trend['label'] ?? ''));
    $trendSeries = [];
    foreach (array_slice(is_array($trend['series'] ?? null) ? $trend['series'] : [], -8) as $point) {
        if (is_numeric($point)) {
            $trendSeries[] = (float) $point;
        }
    }
    $hasTrend = $trendDirectionRaw !== '' || $trendValue !== '' || $trendLabel !== '' || count($trendSeries) >= 2;
    $trendGlyph = ['up' => '↑', 'down' => '↓', 'flat' => '→'][$trendDirection];
    $trendAria = trim(implode(' ', array_filter([
        $trendValue,
        $trendLabel,
        $trendDirection === 'up' ? 'Tendencia ascendente' : ($trendDirection === 'down' ? 'Tendencia descendente' : 'Tendencia estable'),
    ])));
    $trendChartTone = [
        'success' => 'positive',
        'danger' => 'negative',
        'warning' => 'attention',
        'attention' => 'attention',
        'info' => 'info',
        'special' => 'special',
        'neutral' => 'neutral',
    ][$trendTone] ?? 'neutral';
    $trendChartConfig = count($trendSeries) >= 2 ? [
        'type' => 'sparkline',
        'height' => 40,
        'colors' => [$trendChartTone],
        'categories' => array_map(static fn (int $index): string => (string) ($index + 1), array_keys($trendSeries)),
        'series' => [[
            'name' => $label,
            'data' => $trendSeries,
            'smooth' => true,
            'symbol' => 'none',
            'areaStyle' => ['opacity' => 0.14],
        ]],
    ] : null;

    $href = trim((string) ($card['href'] ?? ''));
    $hx = is_array($card['hx'] ?? null) ? $card['hx'] : [];
    $hxGet = trim((string) ($hx['get'] ?? ''));
    $hxTarget = trim((string) ($hx['target'] ?? ''));
    $hxSwap = trim((string) ($hx['swap'] ?? ''));
    $hxPushUrl = trim((string) ($hx['pushUrl'] ?? $hx['push_url'] ?? ''));
    $interactiveTag = $href !== '' ? 'a' : ($hxGet !== '' ? 'button' : 'div');
    $interactiveAttributes = [
        'class' => $interactiveTag === 'div'
            ? 'core-kpi-card__action'
            : 'core-kpi-card__action core-kpi-card__action--interactive',
    ];
    if ($interactiveTag === 'a') {
        $interactiveAttributes['href'] = $href;
    } elseif ($interactiveTag === 'button') {
        $interactiveAttributes['type'] = 'button';
    }
    if ($hxGet !== '') {
        $interactiveAttributes['hx-get'] = $hxGet;
    }
    if ($hxTarget !== '') {
        $interactiveAttributes['hx-target'] = $hxTarget;
    }
    if ($hxSwap !== '') {
        $interactiveAttributes['hx-swap'] = $hxSwap;
    }
    // `hx.pushUrl` sólo acompaña a una petición HTMX declarada por el dominio.
    // Sin `hx.get` no hay navegación que empujar al historial y el atributo
    // quedaría inerte, así que no se emite.
    if ($hxGet !== '' && $hxPushUrl !== '') {
        $interactiveAttributes['hx-push-url'] = $hxPushUrl;
    }
    $surface = !empty($card['surface']);
    // Tercera linea sin tendencia: la comparacion de arriba dibuja flecha o
    // sparkline, y una tarjeta de ajustes no tiene nada que comparar.
    $hint = trim((string) ($card['hint'] ?? ''));
    $density = strtolower(trim((string) ($card['density'] ?? 'comfortable')));
    if (!in_array($density, ['comfortable', 'compact'], true)) {
        $density = 'comfortable';
    }
    // El valor toma el acento solo si la tarjeta lo pide: por defecto manda
    // `content-primary`, que es lo que hacen hoy dashboard y topbar.
    $emphasis = !empty($card['emphasis']);
    $rootAttributes = [
        'data-core-kpi-card' => '1',
        'data-core-kpi-card-id' => $id,
        'data-ds-component' => 'kpi-card',
        'data-ds-accent' => $tone,
    ];
    if ($surface) {
        $rootAttributes['data-ds-surface'] = 'card';
    }
    if ($density !== 'comfortable') {
        $rootAttributes['data-core-kpi-card-density'] = $density;
    }
    if ($emphasis) {
        $rootAttributes['data-core-kpi-card-emphasis'] = '1';
    }
    ?>
    <div<?php echo $renderAttributes($rootAttributes); ?>>
        <<?php echo $interactiveTag; ?><?php echo $renderAttributes($interactiveAttributes); ?>>
            <p data-core-kpi-card-region="label" data-ds-accent-role="label" class="core-kpi-card__label"><?php echo $escape($label); ?></p>
            <div class="core-kpi-card__metric-row">
                <p data-core-kpi-card-region="value" data-ds-accent-role="value" class="core-kpi-card__value">
                    <?php echo $escape($value); ?>
                    <?php if ($unit !== ''): ?><span data-core-kpi-card-unit="1" class="core-kpi-card__unit"><?php echo $escape($unit); ?></span><?php endif; ?>
                </p>
                <?php if ($hasTrend): ?>
                    <span data-core-kpi-card-region="trend" data-ds-accent="<?php echo $escape($trendTone); ?>" class="core-kpi-card__visual" role="img" aria-label="<?php echo $escape($trendAria); ?>">
                        <?php if ($trendChartConfig !== null): ?>
                            <span
                                data-crm-chart="echarts"
                                data-crm-chart-variant="sparkline"
                                data-chart-config="<?php echo $escape((string) json_encode($trendChartConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>"
                                class="core-kpi-card__sparkline"
                                aria-hidden="true"
                            ></span>
                        <?php else: ?>
                            <span class="core-kpi-card__trend-arrow" aria-hidden="true"><?php echo $trendGlyph; ?></span>
                        <?php endif; ?>
                    </span>
                <?php endif; ?>
            </div>
            <?php if ($hint !== ''): ?>
                <p data-core-kpi-card-region="hint" class="core-kpi-card__hint"><?php echo $escape($hint); ?></p>
            <?php endif; ?>
            <?php if ($trendValue !== '' || $trendLabel !== ''): ?>
                <p data-core-kpi-card-region="comparison" class="core-kpi-card__comparison">
                    <?php if ($trendValue !== ''): ?><span data-ds-accent="<?php echo $escape($trendTone); ?>"><?php echo $escape($trendValue); ?></span><?php endif; ?>
                    <?php echo $escape($trendLabel); ?>
                </p>
            <?php endif; ?>
        </<?php echo $interactiveTag; ?>>
    </div>
    <?php
})($coreKpiCard ?? []);
