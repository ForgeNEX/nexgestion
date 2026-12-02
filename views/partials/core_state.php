<?php
/**
 * Estado visual declarativo CoreStates.
 *
 * Input: $coreState según CONTRATO_CORE_STATES.md.
 * El dominio decide kind, tone, texto y atributos; el core normaliza markup,
 * accesibilidad y presentación temática.
 */

(static function (array $state): void {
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

    $kind = strtolower(trim((string) ($state['kind'] ?? 'empty')));
    if (!in_array($kind, ['empty', 'no_results', 'error'], true)) {
        $kind = 'empty';
    }

    $tone = strtolower(trim((string) ($state['tone'] ?? 'neutral')));
    if (!in_array($tone, ['neutral', 'info', 'success', 'warning', 'attention', 'danger', 'special'], true)) {
        $tone = $kind === 'error' ? 'danger' : 'neutral';
    }

    $region = strtolower(trim((string) ($state['region'] ?? 'panel')));
    if (!in_array($region, ['table', 'panel', 'inline', 'toast', 'modal'], true)) {
        $region = 'panel';
    }

    $title = trim((string) ($state['title'] ?? ''));
    $message = trim((string) ($state['message'] ?? ''));
    $description = trim((string) ($state['description'] ?? ''));
    $icon = strtolower(trim((string) ($state['icon'] ?? '')));
    $class = trim((string) ($state['class'] ?? ''));
    $attributes = is_array($state['attributes'] ?? null) ? $state['attributes'] : [];
    $reservedAttributes = [
        'aria-live',
        'class',
        'data-core-state',
        'data-core-state-kind',
        'data-core-state-region',
        'data-ds-accent',
        'data-ds-component',
        'role',
    ];
    $attributes = array_filter(
        $attributes,
        static fn (mixed $value, mixed $name): bool => !in_array(strtolower((string) $name), $reservedAttributes, true),
        ARRAY_FILTER_USE_BOTH
    );

    $defaultRole = $kind === 'error' ? 'alert' : 'status';
    $role = trim((string) ($state['role'] ?? $defaultRole));
    $ariaLive = trim((string) ($state['aria_live'] ?? ($kind === 'error' ? 'assertive' : 'polite')));

    $iconMap = [
        'empty' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 7.5A2.5 2.5 0 016.5 5h11A2.5 2.5 0 0120 7.5v9a2.5 2.5 0 01-2.5 2.5h-11A2.5 2.5 0 014 16.5v-9z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 10h8M8 14h4"/></svg>',
        'no_results' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M11 18a7 7 0 100-14 7 7 0 000 14z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M20 20l-4.2-4.2M8.5 11h5"/></svg>',
        'error' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 9v4m0 4h.01M10.3 4.3l-8.4 14A2 2 0 003.6 21h16.8a2 2 0 001.7-3l-8.4-13.7a2 2 0 00-3.4 0z"/></svg>',
    ];
    if ($icon === '' || !array_key_exists($icon, $iconMap)) {
        $icon = $kind;
    }

    $componentClass = trim('core-state core-state--' . $kind . ' core-state--' . $region . ($class !== '' ? ' ' . $class : ''));
    $attributes = array_merge([
        'data-core-state' => '1',
        'data-core-state-kind' => $kind,
        'data-core-state-region' => $region,
        'data-ds-component' => 'state',
        'data-ds-accent' => $tone,
        'class' => $componentClass,
        'role' => $role !== '' ? $role : $defaultRole,
        'aria-live' => $ariaLive !== '' ? $ariaLive : ($kind === 'error' ? 'assertive' : 'polite'),
    ], $attributes);
    ?>
    <div<?php echo $renderAttributes($attributes); ?>>
        <?php if (($iconMap[$icon] ?? '') !== ''): ?>
            <span class="core-state__icon" data-ds-component="icon-tile" data-ds-accent="<?php echo $escape($tone); ?>" data-ds-accent-role="icon" aria-hidden="true"><?php echo $iconMap[$icon]; ?></span>
        <?php endif; ?>
        <span class="core-state__body">
            <?php if ($title !== ''): ?><span class="core-state__title"><?php echo $escape($title); ?></span><?php endif; ?>
            <?php if ($message !== ''): ?><span class="core-state__message"><?php echo $escape($message); ?></span><?php endif; ?>
            <?php if ($description !== ''): ?><span class="core-state__description"><?php echo $escape($description); ?></span><?php endif; ?>
        </span>
    </div>
    <?php
})($coreState ?? []);
