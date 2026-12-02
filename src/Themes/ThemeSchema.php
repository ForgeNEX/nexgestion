<?php

declare(strict_types=1);

namespace App\Themes;

final class ThemeSchema
{
    public const VERSION = '2.0';
    public const LEGACY_VERSION = '1.0';

    public static function legacyDefaults(): array
    {
        return [
            'colors' => [
                'primary' => '#17191C',
                'secondary' => '#636870',
                'tertiary' => '#FF6A00',
                'neutral' => '#F2F3F5',
                'surface' => '#FFFFFF',
                'on_primary' => '#FFFFFF',
            ],
            'typography' => [
                'display' => ['fontFamily' => 'Space Grotesk'],
                'h1' => ['fontFamily' => 'Space Grotesk'],
                'body' => ['fontFamily' => 'Inter'],
                'label' => ['fontFamily' => 'IBM Plex Mono'],
            ],
            'rounded' => [
                'none' => '0px',
                'xs' => '2px',
                'sm' => '3px',
                'md' => '6px',
                'lg' => '10px',
                'xl' => '16px',
                'full' => '9999px',
            ],
            'spacing' => [
                'none' => '0px',
                'xxs' => '4px',
                'xs' => '6px',
                'sm' => '8px',
                'md' => '16px',
                'lg' => '32px',
                'xl' => '40px',
            ],
            'shadow' => [
                'xs' => '0 1px 2px rgba(15, 23, 42, 0.05)',
                'sm' => '0 2px 8px rgba(15, 23, 42, 0.08)',
                'md' => '0 12px 30px rgba(15, 23, 42, 0.10)',
                'lg' => '0 24px 60px rgba(15, 23, 42, 0.16)',
                'focus' => '0 0 0 3px rgba(37, 99, 235, 0.20)',
            ],
            'motion' => [
                'fast' => '150ms',
                'normal' => '220ms',
                'easing' => 'cubic-bezier(0.2, 0, 0, 1)',
            ],
            'components' => [],
        ];
    }

    public static function preset(string $name): array
    {
        $legacy = self::legacyDefaults();
        $presets = [
            'legacy-default' => [
                'primitive' => $legacy,
                'semantic' => [
                    'surface' => [
                        'canvas' => '{primitive.colors.neutral}',
                        'card' => '{primitive.colors.surface}',
                        'elevated' => '{primitive.colors.surface}',
                        'sunken' => '{primitive.colors.neutral}',
                        'selected' => '{primitive.colors.neutral}',
                    ],
                    'content' => [
                        'primary' => '{primitive.colors.primary}',
                        'secondary' => '{primitive.colors.secondary}',
                        'muted' => '{primitive.colors.secondary}',
                        'inverse' => '{primitive.colors.on_primary}',
                    ],
                    'action' => [
                        'primary' => '{primitive.colors.tertiary}',
                        'primary_hover' => '{primitive.colors.primary}',
                        'secondary' => '{primitive.colors.surface}',
                        'secondary_hover' => '{primitive.colors.neutral}',
                        'destructive' => '#B42318',
                        'focus' => '{primitive.colors.tertiary}',
                    ],
                    'border' => [
                        'subtle' => '{primitive.colors.neutral}',
                        'default' => '{primitive.colors.secondary}',
                        // Escalon VINCULANTE de la escala: el contorno que es
                        // el unico identificador de un control y por tanto
                        // debe llegar a 3:1 (WCAG 1.4.11). `default` puede ser
                        // decorativo -en Nexo Foundation es #C7D1DE, 1.54:1
                        // sobre la tarjeta-; `strong` no. Se declara aqui
                        // ademas de en el tema porque el resolutor LANZA ante
                        // una referencia v2 que no resuelve: sin este escalon,
                        // cualquier tema que no lo traiga romperia al abrir.
                        'strong' => '{primitive.colors.secondary}',
                        'interactive' => '{primitive.colors.tertiary}',
                    ],
                    'status' => [
                        'success' => '#067647',
                        'success_surface' => '#ECFDF3',
                        'success_border' => '#ABEFC6',
                        'warning' => '#B54708',
                        'warning_surface' => '#FFFAEB',
                        'warning_border' => '#FEDF89',
                        'danger' => '{semantic.action.destructive}',
                        'danger_surface' => '#FEF3F2',
                        'danger_border' => '#FECDCA',
                        'info' => '{semantic.action.primary}',
                        'info_surface' => '{primitive.colors.neutral}',
                        'info_border' => '{semantic.border.default}',
                        'special' => '#6941C6',
                        'special_surface' => '#F9F5FF',
                        'special_border' => '#E9D7FE',
                    ],
                    /*
                     * SUPERFICIE INVERSA: el editor de documentos.
                     *
                     * El editor de facturacion es la unica superficie del CRM
                     * que se pinta en oscuro con acento naranja, y hasta este
                     * lote esa paleta vivia ESCRITA A MANO en el `<style>` de
                     * la vista: 274 literales de color, 87 distintos, contra
                     * 52 usos de token. No estaba en el tema, asi que no
                     * seguia al modo oscuro, no la podia cambiar un cliente y
                     * ninguna guarda la veia.
                     *
                     * Se declara con los valores EXACTOS que ya tenia: mismo
                     * pixel, otro origen. Los tonos alpha de la familia naranja
                     * convergen en un solo escalon -.14 de fondo y .24 de
                     * borde-, donde antes habia .10/.12/.14/.16 segun la
                     * pildora; la diferencia es de dos puntos de alpha sobre
                     * pizarra y no se distingue, pero conviene que este
                     * escrito.
                     */
                    'inverse' => [
                        'surface' => '#0F172A',
                        'surface_sunken' => 'rgba(15, 23, 42, 0.48)',
                        'border' => 'rgba(148, 163, 184, 0.14)',
                        'content' => '#CBD5E1',
                        'content_strong' => '#F8FAFC',
                        'content_muted' => '#94A3B8',
                        'accent' => '#F97316',
                        'accent_surface' => 'rgba(249, 115, 22, 0.14)',
                        'accent_border' => 'rgba(249, 115, 22, 0.24)',
                        'accent_content' => '#FDBA74',
                    ],
                    'interaction' => [
                        'focus_ring' => '{primitive.shadow.focus}',
                        'selection' => '{primitive.colors.neutral}',
                        'disabled_opacity' => 0.48,
                    ],
                    'navigation' => [
                        'background' => '{primitive.colors.primary}',
                        'content' => '{primitive.colors.on_primary}',
                        'muted' => '{primitive.colors.secondary}',
                        'active' => '{primitive.colors.tertiary}',
                        'active_content' => '{primitive.colors.on_primary}',
                        'divider' => '{primitive.colors.secondary}',
                    ],
                    'data' => [
                        'series_1' => '{primitive.colors.tertiary}',
                        'series_2' => '#6941C6',
                        'series_3' => '{semantic.status.success}',
                        'series_4' => '{semantic.status.warning}',
                        'series_5' => '{semantic.status.danger}',
                        'grid' => '{semantic.border.subtle}',
                        'axis' => '{semantic.content.secondary}',
                    ],
                ],
                'component' => [
                    'button' => [
                        'primary' => [
                            'background' => '{semantic.action.primary}',
                            'backgroundHover' => '{semantic.action.primary_hover}',
                            'content' => '{semantic.content.inverse}',
                            'border' => '{semantic.action.primary}',
                            'radius' => '{primitive.rounded.md}',
                            'shadow' => '{primitive.shadow.xs}',
                        ],
                        'secondary' => [
                            'background' => '{semantic.action.secondary}',
                            'backgroundHover' => '{semantic.action.secondary_hover}',
                            'content' => '{semantic.content.primary}',
                            'border' => '{semantic.border.default}',
                            'radius' => '{primitive.rounded.md}',
                            'height' => '40px',
                            'paddingInline' => '{primitive.spacing.md}',
                            'shadow' => 'none',
                        ],
                        'danger' => [
                            'background' => '{semantic.action.destructive}',
                            'content' => '{semantic.content.inverse}',
                            'border' => '{semantic.action.destructive}',
                            'radius' => '{primitive.rounded.md}',
                            'height' => '40px',
                            'paddingInline' => '{primitive.spacing.md}',
                            'shadow' => 'none',
                        ],
                    ],
                    'input' => [
                        'background' => '{semantic.surface.card}',
                        'content' => '{semantic.content.primary}',
                        'placeholder' => '{semantic.content.secondary}',
                        // El borde en reposo del campo sale de `strong`, no de
                        // `default`: en un campo el borde es el UNICO
                        // identificador del control y 1.4.11 le exige 3:1.
                        // Lo consumen ademas `select.triggerBorder` y
                        // `select.searchBorder`, que son igual de control.
                        'border' => '{semantic.border.strong}',
                        'borderFocus' => '{semantic.border.interactive}',
                        'radius' => '{primitive.rounded.md}',
                        'height' => '40px',
                        'focusShadow' => '{primitive.shadow.focus}',
                    ],
                    'choice' => [
                        'background' => '{semantic.surface.card}',
                        // MISMO ESCALON QUE `input.border`, Y POR EL MISMO
                        // MOTIVO. En la eleccion en tarjeta el control NO es
                        // la casilla: es el `<label>` entero -es clicable
                        // entero y su `:has(input:checked)` cambia el borde-,
                        // asi que su contorno es el unico limite perceptible
                        // del control y 1.4.11 le exige 3:1. `default`
                        // (#C7D1DE en Nexo Foundation) da 1.54:1 sobre la
                        // tarjeta y 1.32:1 sobre la superficie hundida.
                        'border' => '{semantic.border.strong}',
                        'selectedBackground' => '{semantic.surface.selected}',
                        'selectedBorder' => '{semantic.border.interactive}',
                        'content' => '{semantic.content.primary}',
                        'description' => '{semantic.content.secondary}',
                        'accent' => '{semantic.action.primary}',
                        'radius' => '{primitive.rounded.md}',
                        'controlSize' => '18px',
                        'focusShadow' => '{semantic.interaction.focus_ring}',
                    ],
                    'select' => [
                        'triggerBackground' => '{component.input.background}',
                        'triggerBorder' => '{component.input.border}',
                        'triggerContent' => '{component.input.content}',
                        'triggerPlaceholder' => '{component.input.placeholder}',
                        'triggerRadius' => '{component.input.radius}',
                        'triggerHeight' => '{component.input.height}',
                        'menuBackground' => '{semantic.surface.elevated}',
                        'menuBorder' => '{semantic.border.default}',
                        'menuRadius' => '{primitive.rounded.md}',
                        'menuShadow' => '{primitive.shadow.md}',
                        'searchBackground' => '{component.input.background}',
                        'searchBorder' => '{component.input.border}',
                        'optionContent' => '{semantic.content.primary}',
                        'optionMuted' => '{semantic.content.secondary}',
                        'optionHover' => '{semantic.surface.selected}',
                        'optionSelected' => '{semantic.surface.selected}',
                        'optionSelectedBorder' => '{semantic.border.interactive}',
                        'focusShadow' => '{semantic.interaction.focus_ring}',
                    ],
                    'card' => [
                        'background' => '{semantic.surface.card}',
                        'content' => '{semantic.content.primary}',
                        'border' => '{semantic.border.subtle}',
                        'radius' => '{primitive.rounded.lg}',
                        'padding' => '{primitive.spacing.md}',
                        'shadow' => '{primitive.shadow.sm}',
                    ],
                    'table' => [
                        'background' => '{semantic.surface.card}',
                        'headerBackground' => '{semantic.surface.sunken}',
                        'headerContent' => '{semantic.content.secondary}',
                        'rowContent' => '{semantic.content.primary}',
                        'rowHover' => '{semantic.surface.selected}',
                        'divider' => '{semantic.border.subtle}',
                        'rowHeight' => '48px',
                    ],
                    'modal' => [
                        'background' => '{semantic.surface.elevated}',
                        'content' => '{semantic.content.primary}',
                        'border' => '{semantic.border.default}',
                        'radius' => '{primitive.rounded.xl}',
                        'shadow' => '{primitive.shadow.lg}',
                        'backdrop' => '{semantic.navigation.background}',
                        'closeBackground' => '{semantic.action.secondary}',
                        'closeContent' => '{semantic.content.secondary}',
                        'closeBorder' => '{semantic.border.default}',
                    ],
                    'sidebar' => [
                        // Geometría del shell lateral. Nombres deliberadamente
                        // distintos de width/collapsedWidth: 35 de los 41 temas
                        // retirados declaraban esas dos claves como tokens
                        // huérfanos (248px/72px) sin consumidor en el schema.
                        // Registrarlas ahora haría que cualquier tema copiado de
                        // aquéllos impusiera 248/72 y rompiese el shell en
                        // silencio (PROMPTS/arquitectura/CONTRATO_CORE_SHELL.md §2).
                        'railWidth' => '56px',
                        'panelWidth' => '224px',
                        'background' => '{semantic.navigation.background}',
                        'content' => '{semantic.navigation.content}',
                        'muted' => '{semantic.navigation.muted}',
                        'iconColorMode' => 'monochrome',
                        'iconColor' => '{semantic.navigation.muted}',
                        'animatedIconBackground' => 'transparent',
                        'activeBackground' => '{semantic.navigation.active}',
                        'activeContent' => '{semantic.navigation.active_content}',
                        'buttonBackground' => 'transparent',
                        'buttonContent' => '{semantic.navigation.content}',
                        'buttonHoverBackground' => 'rgba(255,255,255,0.06)',
                        'buttonHoverContent' => '{semantic.navigation.content}',
                        'buttonActiveBackground' => 'rgba(255,255,255,0.08)',
                        'buttonActiveContent' => '{semantic.navigation.active_content}',
                        'divider' => '{semantic.navigation.divider}',
                    ],
                    'badge' => [
                        'radius' => '{primitive.rounded.full}',
                        'height' => '24px',
                        'paddingInline' => '{primitive.spacing.sm}',
                    ],
                    'iconTile' => [
                        'size' => '36px',
                        'radius' => '{primitive.rounded.md}',
                        'background' => '{semantic.surface.sunken}',
                        'content' => '{semantic.content.secondary}',
                        'border' => '{semantic.border.subtle}',
                    ],
                    'progress' => [
                        'height' => '6px',
                        'radius' => '{primitive.rounded.full}',
                        'track' => '{semantic.surface.sunken}',
                        'indicator' => '{semantic.action.primary}',
                    ],
                    'chart' => [
                        'seriesPrimary' => '{semantic.data.series_1}',
                        'seriesSecondary' => '{semantic.data.series_2}',
                        'seriesPositive' => '{semantic.data.series_3}',
                        'seriesAttention' => '{semantic.data.series_4}',
                        'seriesNegative' => '{semantic.data.series_5}',
                        'grid' => '{semantic.data.grid}',
                        'axis' => '{semantic.data.axis}',
                        'tooltipBackground' => '{semantic.surface.elevated}',
                    ],
                    'dashboardGrid' => [
                        // La presentación de una cuadrícula no participa en la
                        // persistencia de posiciones. Cada tema puede cambiar
                        // superficie, separación, profundidad y edición sin
                        // remigrar layouts de usuarios.
                        'canvas' => '{semantic.surface.canvas}',
                        'gap' => '{primitive.spacing.sm}',
                        'widget' => [
                            'background' => '{component.card.background}',
                            'content' => '{component.card.content}',
                            'border' => '{component.card.border}',
                            'radius' => '{component.card.radius}',
                            'shadow' => '{component.card.shadow}',
                        ],
                        'kpi' => [
                            'background' => '{component.card.background}',
                            'content' => '{component.card.content}',
                            'border' => '{component.card.border}',
                            'radius' => '{component.card.radius}',
                            'shadow' => '{component.card.shadow}',
                            'accent' => '{semantic.action.primary}',
                            'label' => '{semantic.content.secondary}',
                            'value' => '{semantic.content.primary}',
                        ],
                        'panel' => [
                            'background' => '{component.card.background}',
                            'content' => '{component.card.content}',
                            'border' => '{component.card.border}',
                            'radius' => '{component.card.radius}',
                            'shadow' => '{component.card.shadow}',
                        ],
                        'editor' => [
                            'outline' => '{semantic.border.interactive}',
                            'handleBackground' => '{semantic.surface.elevated}',
                            'handleContent' => '{semantic.content.secondary}',
                            'handleBorder' => '{semantic.border.default}',
                            'handleRadius' => '{primitive.rounded.sm}',
                            'handleShadow' => '{primitive.shadow.xs}',
                        ],
                    ],
                    'topbar' => [
                        'background' => '{semantic.surface.card}',
                        'content' => '{semantic.content.primary}',
                        'border' => '{semantic.border.subtle}',
                        // Altura única de la cabecera del workspace. La consume
                        // --nxg-topbar-height en assets/css/theme-runtime-v2.css;
                        // ningún CSS puede volver a declarar 3rem, 56px, 52px o 48px.
                        'height' => '44px',
                        'shadow' => '{primitive.shadow.xs}',
                    ],
                    'toast' => [
                        'background' => '{semantic.surface.elevated}',
                        'content' => '{semantic.content.primary}',
                        'border' => '{semantic.border.default}',
                        'radius' => '{primitive.rounded.lg}',
                        'shadow' => '{primitive.shadow.lg}',
                    ],
                    'tooltip' => [
                        'background' => '{primitive.colors.primary}',
                        'content' => '{semantic.content.inverse}',
                        'border' => '{semantic.border.default}',
                        'radius' => '{primitive.rounded.sm}',
                        'shadow' => '{primitive.shadow.md}',
                        'maxWidth' => '280px',
                        'triggerBackground' => '{semantic.surface.selected}',
                        'triggerBorder' => '{semantic.border.interactive}',
                        'triggerContent' => '{semantic.action.primary}',
                        'triggerHoverBackground' => '{semantic.action.primary}',
                        'triggerHoverBorder' => '{semantic.action.primary}',
                        'triggerHoverContent' => '{semantic.content.inverse}',
                        'focusShadow' => '{semantic.interaction.focus_ring}',
                    ],
                    'tabs' => [
                        'background' => '{semantic.surface.card}',
                        'border' => '{semantic.border.default}',
                        'content' => '{semantic.content.secondary}',
                        'hoverBackground' => '{semantic.surface.selected}',
                        'hoverContent' => '{semantic.content.primary}',
                        'activeBackground' => '{semantic.action.primary}',
                        'activeBorder' => '{semantic.action.primary}',
                        'activeContent' => '{semantic.content.inverse}',
                        'radius' => '{primitive.rounded.md}',
                        'focusShadow' => '{semantic.interaction.focus_ring}',
                    ],
                    'menu' => [
                        'background' => '{semantic.surface.elevated}',
                        'border' => '{semantic.border.default}',
                        'content' => '{semantic.content.primary}',
                        'hoverBackground' => '{semantic.surface.selected}',
                        'hoverBorder' => '{semantic.border.interactive}',
                        'danger' => '{semantic.status.danger}',
                        'separator' => '{semantic.border.subtle}',
                        'radius' => '{primitive.rounded.md}',
                        'shadow' => '{primitive.shadow.md}',
                    ],
                    'hoverCard' => [
                        'background' => '{semantic.surface.elevated}',
                        'border' => '{semantic.border.default}',
                        'content' => '{semantic.content.primary}',
                        'muted' => '{semantic.content.secondary}',
                        'actionBackground' => '{semantic.surface.selected}',
                        'actionBorder' => '{semantic.border.default}',
                        'actionContent' => '{semantic.content.primary}',
                        'actionHoverBackground' => '{semantic.surface.sunken}',
                        'radius' => '{primitive.rounded.md}',
                        'shadow' => '{primitive.shadow.md}',
                    ],
                    'rating' => [
                        'inactive' => '{semantic.content.muted}',
                        'active' => '{semantic.status.warning}',
                        'focusShadow' => '{semantic.interaction.focus_ring}',
                    ],
                    'datepicker' => [
                        'background' => '{semantic.surface.elevated}', 'content' => '{semantic.content.primary}', 'muted' => '{semantic.content.secondary}', 'border' => '{semantic.border.default}', 'hover' => '{semantic.surface.selected}', 'selected' => '{semantic.action.primary}', 'selectedContent' => '{semantic.content.inverse}', 'radius' => '{primitive.rounded.md}', 'shadow' => '{primitive.shadow.md}',
                    ],
                    'filepond' => [
                        'background' => '{semantic.surface.sunken}', 'border' => '{semantic.border.default}', 'content' => '{semantic.content.primary}', 'accent' => '{semantic.action.primary}', 'accentStrong' => '{semantic.action.primary_hover}', 'soft' => '{semantic.surface.selected}', 'radius' => '{primitive.rounded.lg}', 'shadow' => '{primitive.shadow.xs}',
                    ],
                    'slideover' => [
                        'background' => '{semantic.surface.elevated}', 'content' => '{semantic.content.primary}', 'muted' => '{semantic.content.secondary}', 'border' => '{semantic.border.default}', 'divider' => '{semantic.border.subtle}', 'backdrop' => '{semantic.navigation.background}', 'radius' => '{primitive.rounded.lg}', 'shadow' => '{primitive.shadow.lg}',
                    ],
                    'floatingView' => [
                        'background' => '{semantic.surface.elevated}', 'content' => '{semantic.content.primary}', 'muted' => '{semantic.content.secondary}', 'border' => '{semantic.border.default}', 'divider' => '{semantic.border.subtle}', 'actionBorder' => '{semantic.border.default}', 'actionHover' => '{semantic.action.primary}', 'danger' => '{semantic.status.danger}', 'backdrop' => '{semantic.navigation.background}', 'radius' => '{primitive.rounded.xl}', 'shadow' => '{primitive.shadow.lg}',
                    ],
                    'richEditor' => [
                        'background' => '{semantic.surface.card}', 'content' => '{semantic.content.primary}', 'muted' => '{semantic.content.secondary}', 'border' => '{semantic.border.default}', 'borderFocus' => '{semantic.border.interactive}', 'toolbarBackground' => '{semantic.surface.sunken}', 'toolbarContent' => '{semantic.content.secondary}', 'toolbarBorder' => '{semantic.border.subtle}', 'toolHover' => '{semantic.surface.selected}', 'toolActive' => '{semantic.action.primary}', 'popoverBackground' => '{semantic.surface.elevated}', 'popoverContent' => '{semantic.content.primary}', 'popoverBorder' => '{semantic.border.default}', 'inlineCodeBackground' => '{semantic.surface.sunken}', 'markerBackground' => '{semantic.status.warning_surface}', 'markerContent' => '{semantic.status.warning}', 'radius' => '{primitive.rounded.md}', 'shadow' => '{primitive.shadow.xs}', 'focusShadow' => '{semantic.interaction.focus_ring}',
                    ],
                    // `tagInput.border` es el contorno del envoltorio que
                    // Tagify GENERA en sustitucion del input fuente: es el
                    // campo que el usuario ve, asi que toma el mismo
                    // escalon `strong` que `input.border`. Migrar el input
                    // fuente a la primitiva NO lo arregla -medido-: la
                    // regla de `tagify.css` decide el borde del envoltorio
                    // a traves de `--tags-border-color`, y ese solo lo
                    // alimenta este token.
                    //
                    // `dropdownBorder` NO cambia: es el borde del panel
                    // flotante de sugerencias -portalizado, con superficie
                    // elevada y sombra propias-, el analogo exacto de
                    // `select.menuBorder`, que 60407e3 dejo igual a
                    // proposito. Un panel no es un control: 1.4.11 no le
                    // exige contorno, y oscurecerlo lo separaria de todas
                    // las demas superficies flotantes del sistema.
                    'tagInput' => [
                        'background' => '{semantic.surface.card}', 'content' => '{semantic.content.primary}', 'placeholder' => '{semantic.content.muted}', 'border' => '{semantic.border.strong}', 'borderFocus' => '{semantic.border.interactive}', 'tagBackground' => '{semantic.surface.selected}', 'tagContent' => '{semantic.content.primary}', 'tagBorder' => '{semantic.border.interactive}', 'tagHover' => '{semantic.surface.sunken}', 'dropdownBackground' => '{semantic.surface.elevated}', 'dropdownContent' => '{semantic.content.primary}', 'dropdownBorder' => '{semantic.border.default}', 'optionHover' => '{semantic.surface.selected}', 'optionSelected' => '{semantic.action.primary}', 'optionSelectedContent' => '{semantic.content.inverse}', 'danger' => '{semantic.status.danger}', 'radius' => '{primitive.rounded.md}', 'tagRadius' => '{primitive.rounded.sm}', 'shadow' => '{primitive.shadow.xs}', 'focusShadow' => '{semantic.interaction.focus_ring}',
                    ],
                    'calendar' => [
                        'background' => '{semantic.surface.card}', 'content' => '{semantic.content.primary}', 'muted' => '{semantic.content.secondary}', 'border' => '{semantic.border.default}', 'buttonBackground' => '{semantic.action.primary}', 'buttonContent' => '{semantic.content.inverse}', 'buttonBorder' => '{semantic.action.primary}', 'buttonHover' => '{semantic.action.primary_hover}', 'todayBackground' => '{semantic.surface.selected}', 'selection' => '{semantic.interaction.selection}', 'eventBackground' => '{semantic.action.primary}', 'eventContent' => '{semantic.content.inverse}', 'radius' => '{primitive.rounded.md}', 'shadow' => '{primitive.shadow.xs}',
                    ],
                    'dataGrid' => [
                        'background' => '{semantic.surface.card}', 'content' => '{semantic.content.primary}', 'border' => '{semantic.border.default}', 'headerBackground' => '{semantic.navigation.background}', 'headerContent' => '{semantic.navigation.content}', 'rowHover' => '{semantic.surface.selected}', 'rowSelected' => '{semantic.action.primary}', 'rowSelectedContent' => '{semantic.content.inverse}', 'footerBackground' => '{semantic.surface.sunken}', 'footerContent' => '{semantic.content.secondary}', 'menuBackground' => '{semantic.surface.elevated}', 'menuContent' => '{semantic.content.primary}', 'accent' => '{semantic.action.primary}', 'radius' => '{primitive.rounded.md}', 'shadow' => '{primitive.shadow.xs}',
                    ],
                ],
                'recipes' => [],
                'layout' => [],
            ],
            'enterprise' => [
                'primitive' => [
                    'shadow' => ['sm' => '0 1px 2px rgba(15, 23, 42, 0.08)', 'md' => '0 12px 30px rgba(15, 23, 42, 0.10)'],
                    'motion' => ['fast' => '150ms', 'normal' => '220ms', 'easing' => 'cubic-bezier(0.2, 0, 0, 1)'],
                ],
                'recipes' => [
                    'button' => ['variant' => 'solid', 'shape' => 'rounded', 'elevation' => 'none'],
                    'card' => ['variant' => 'outlined', 'padding' => 'comfortable'],
                    'table' => ['variant' => 'contained', 'density' => 'comfortable'],
                    'list' => ['variant' => 'contained', 'toolbar' => 'standard'],
                    'detail' => ['variant' => 'standard', 'header' => 'standard'],
                    'form' => ['variant' => 'sectioned', 'progress' => 'standard'],
                    'overlay' => ['variant' => 'standard', 'backdrop' => 'standard'],
                    'density' => 'comfortable',
                ],
                'layout' => [
                    'shell' => 'sidebar',
                    'dashboard' => 'modular-grid',
                    'form' => 'sectioned',
                    'table' => 'contained',
                    'list' => 'contained',
                    'detail' => ['mode' => 'split'],
                ],
            ],
            'editorial' => [
                'primitive' => [
                    'typography' => [
                        'display' => ['fontFamily' => 'Playfair Display', 'fontWeight' => 700, 'letterSpacing' => '-0.035em'],
                        'body' => ['fontFamily' => 'Inter', 'lineHeight' => 1.7],
                    ],
                    'rounded' => ['sm' => '0px', 'md' => '2px', 'lg' => '4px'],
                    'spacing' => ['sm' => '10px', 'md' => '20px', 'lg' => '44px'],
                    'shadow' => ['sm' => 'none', 'md' => '0 18px 45px rgba(15, 23, 42, 0.08)'],
                ],
                'recipes' => [
                    'button' => ['variant' => 'outline', 'shape' => 'square', 'labelStyle' => 'uppercase'],
                    'card' => ['variant' => 'editorial', 'padding' => 'spacious'],
                    'table' => ['variant' => 'ledger', 'density' => 'comfortable'],
                ],
                'layout' => ['shell' => 'editorial', 'dashboard' => 'asymmetric', 'form' => 'split-panel', 'table' => 'ledger'],
            ],
            'soft-saas' => [
                'primitive' => [
                    'rounded' => ['sm' => '10px', 'md' => '16px', 'lg' => '24px'],
                    'spacing' => ['sm' => '8px', 'md' => '18px', 'lg' => '36px'],
                    'shadow' => ['sm' => '0 4px 14px rgba(99, 102, 241, 0.08)', 'md' => '0 24px 60px rgba(99, 102, 241, 0.12)'],
                ],
                'recipes' => [
                    'button' => ['variant' => 'soft', 'shape' => 'pill', 'elevation' => 'soft'],
                    'card' => ['variant' => 'soft', 'padding' => 'comfortable'],
                    'table' => ['variant' => 'floating', 'density' => 'comfortable'],
                ],
                'layout' => ['shell' => 'floating-sidebar', 'dashboard' => 'modular-grid', 'form' => 'sectioned', 'table' => 'floating'],
            ],
            'industrial' => [
                'primitive' => [
                    'typography' => [
                        'display' => ['fontFamily' => 'IBM Plex Sans', 'fontWeight' => 700, 'letterSpacing' => '-0.02em'],
                        'label' => ['fontFamily' => 'IBM Plex Mono', 'letterSpacing' => '0.06em'],
                    ],
                    'rounded' => ['sm' => '0px', 'md' => '0px', 'lg' => '0px'],
                    'spacing' => ['sm' => '6px', 'md' => '12px', 'lg' => '24px'],
                    'shadow' => ['sm' => 'none', 'md' => '4px 4px 0 rgba(15, 23, 42, 0.22)'],
                ],
                'recipes' => [
                    'button' => ['variant' => 'solid', 'shape' => 'square', 'elevation' => 'hard'],
                    'card' => ['variant' => 'outlined', 'padding' => 'compact'],
                    'table' => ['variant' => 'grid', 'density' => 'compact'],
                ],
                'layout' => ['shell' => 'rail', 'dashboard' => 'dense-grid', 'form' => 'linear', 'table' => 'grid'],
            ],
            'glass' => [
                'primitive' => [
                    'rounded' => ['sm' => '10px', 'md' => '16px', 'lg' => '24px'],
                    'shadow' => ['sm' => '0 8px 24px rgba(15, 23, 42, 0.12)', 'md' => '0 30px 80px rgba(15, 23, 42, 0.20)'],
                    'effects' => ['blur' => '18px', 'surfaceOpacity' => 0.78],
                ],
                'recipes' => [
                    'button' => ['variant' => 'glass', 'shape' => 'pill', 'elevation' => 'soft'],
                    'card' => ['variant' => 'glass', 'padding' => 'comfortable'],
                    'table' => ['variant' => 'glass', 'density' => 'comfortable'],
                ],
                'layout' => ['shell' => 'floating-sidebar', 'dashboard' => 'layered', 'form' => 'split-panel', 'table' => 'floating'],
            ],
            'minimal' => [
                'primitive' => [
                    'rounded' => ['sm' => '4px', 'md' => '6px', 'lg' => '8px'],
                    'spacing' => ['sm' => '8px', 'md' => '16px', 'lg' => '40px'],
                    'shadow' => ['sm' => 'none', 'md' => 'none'],
                ],
                'recipes' => [
                    'button' => ['variant' => 'ghost', 'shape' => 'rounded', 'elevation' => 'none'],
                    'card' => ['variant' => 'flat', 'padding' => 'spacious'],
                    'table' => ['variant' => 'borderless', 'density' => 'comfortable'],
                ],
                'layout' => ['shell' => 'minimal', 'dashboard' => 'open-grid', 'form' => 'linear', 'table' => 'borderless'],
            ],
            'terminal' => [
                'primitive' => [
                    'typography' => [
                        'display' => ['fontFamily' => 'JetBrains Mono', 'fontWeight' => 700],
                        'body' => ['fontFamily' => 'JetBrains Mono', 'lineHeight' => 1.5],
                        'label' => ['fontFamily' => 'JetBrains Mono', 'letterSpacing' => '0.04em'],
                    ],
                    'rounded' => ['sm' => '0px', 'md' => '0px', 'lg' => '0px'],
                    'spacing' => ['sm' => '6px', 'md' => '12px', 'lg' => '20px'],
                    'shadow' => ['sm' => 'none', 'md' => '0 0 24px rgba(16, 185, 129, 0.14)'],
                    'motion' => ['fast' => '80ms', 'normal' => '120ms', 'easing' => 'steps(2, end)'],
                ],
                'recipes' => [
                    'button' => ['variant' => 'outline', 'shape' => 'square', 'labelStyle' => 'mono'],
                    'card' => ['variant' => 'terminal', 'padding' => 'compact'],
                    'table' => ['variant' => 'grid', 'density' => 'compact'],
                ],
                'layout' => ['shell' => 'rail', 'dashboard' => 'dense-grid', 'form' => 'linear', 'table' => 'grid'],
            ],
        ];

        return $presets[$name] ?? $presets['legacy-default'];
    }

    public static function presetNames(): array
    {
        return ['legacy-default', 'enterprise', 'editorial', 'soft-saas', 'industrial', 'glass', 'minimal', 'terminal'];
    }

    public static function hasPreset(string $name): bool
    {
        return in_array($name, self::presetNames(), true);
    }
}
