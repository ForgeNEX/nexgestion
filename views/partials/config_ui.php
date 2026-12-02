<?php
/**
 * Helpers visuales compartidos para la shell de Configuración.
 */

if (!function_exists('crm_config_ui_tooltip')) {
    function crm_config_ui_tooltip(string $content, string $placement = 'top', string $label = 'i'): string
    {
        $content = trim($content);
        if ($content === '') {
            return '';
        }

        return sprintf(
            '<span class="ml-1 inline-flex h-4 w-4 items-center justify-center rounded-full border border-secondary/15 text-[9px] text-secondary core-pines-tooltip-trigger cursor-help" data-core-pines-tooltip="1" data-tooltip-content="%s" data-tooltip-placement="%s">%s</span>',
            s($content),
            s($placement),
            s($label)
        );
    }
}

if (!function_exists('crm_config_ui_danger_zone')) {
    /**
     * Bloque de acciones IRREVERSIBLES.
     *
     * -----------------------------------------------------------------------
     * POR QUE EXISTE
     * -----------------------------------------------------------------------
     * En Auditoría, el explorador de eventos y el borrado masivo del historial
     * compartían tarjeta, superficie y tamaño de botón: una fila con siete
     * filtros y, justo debajo y con el mismo aspecto, dos formularios que
     * borran para siempre. Lo mismo en Papelera y en Automatizaciones. Agrupar
     * por CONSECUENCIA -mirar, cambiar, destruir- es lo que separa un ajuste
     * de un accidente.
     *
     * El bloque hace tres cosas y ninguna es decorativa:
     *   1. Se anuncia con una insignia `danger` de la primitiva, no con un
     *      color escrito a mano.
     *   2. Nace CERRADO. Una acción que no se puede deshacer no debe estar a
     *      un clic de distancia de un filtro.
     *   3. Dice en una línea qué se pierde, antes de que el usuario abra.
     *
     * El contenido lo sigue escribiendo el dominio: aquí no viven formularios,
     * rutas ni confirmaciones.
     */
    function crm_config_ui_danger_zone(string $title, string $warning, string $bodyHtml): string
    {
        if (trim($bodyHtml) === '') {
            return '';
        }

        ob_start();
        ?>
        <section data-config-danger-zone="1" class="overflow-hidden rounded-2xl border border-secondary/10 bg-surface/70">
            <details class="group">
                <summary class="flex cursor-pointer list-none items-center gap-3 px-4 py-3">
                    <span class="<?php echo s(ui_badge_classes('danger', 'soft', 'sm')); ?>">Irreversible</span>
                    <span class="min-w-0 flex-1 truncate text-sm font-semibold text-primary"><?php echo s($title); ?></span>
                    <i <?php echo core_icon_attrs('chevron-down', 'w-4 h-4 text-secondary transition-transform group-open:rotate-180'); ?>></i>
                </summary>
                <div class="space-y-3 border-t border-secondary/10 px-4 py-4">
                    <?php if (trim($warning) !== ''): ?>
                        <p class="text-xs text-secondary"><?php echo s($warning); ?></p>
                    <?php endif; ?>
                    <?php echo $bodyHtml; ?>
                </div>
            </details>
        </section>
        <?php
        return (string) ob_get_clean();
    }
}

if (!function_exists('crm_config_ui_stat_card')) {
    /**
     * Tarjeta métrica de Configuración.
     *
     * -----------------------------------------------------------------------
     * YA NO PINTA NADA: DELEGA EN CoreKpiCard
     * -----------------------------------------------------------------------
     * Esta función escribía su propia tarjeta -su caja, su sombra, sus tres
     * tamaños de texto- mientras la primitiva equivalente existía y la usaban
     * el dashboard, la topbar y las campañas. Configuración era la única zona
     * con tarjeta propia, y por eso era la única que no seguía al tema.
     *
     * No podía delegar hasta que la primitiva supo hacer tres cosas que estas
     * 55 tarjetas sí necesitan: una tercera línea sin tendencia, una densidad
     * compacta y un valor que tome el acento. Con esas tres, la función se
     * queda como ADAPTADOR: conserva su firma -para no tocar 55 llamadas- y
     * traduce sus argumentos al contrato de la primitiva.
     *
     * LA TRADUCCIÓN DEL ACENTO, medida antes de escribirla:
     *
     *     text-primary        ->  sin acento; el valor ya es `content-primary`
     *     text-tertiary       ->  tone `info`, que resuelve a `action.primary`,
     *                             que es exactamente `--color-tertiary`
     *     text-secondary      ->  tone `neutral`, que es `content-secondary`
     *     text-emerald-700    ->  tone `success`
     *
     * Los cuatro conservan el color que la tarjeta tenía; lo que cambia es de
     * dónde sale.
     */
    function crm_config_ui_stat_card(string $eyebrow, string $value, string $meta = '', string $accentClass = 'text-primary', bool $compact = false): string
    {
        static $secuencia = 0;
        $secuencia++;

        $acentos = [
            'text-primary' => ['tone' => 'neutral', 'emphasis' => false],
            'text-tertiary' => ['tone' => 'info', 'emphasis' => true],
            'text-secondary' => ['tone' => 'neutral', 'emphasis' => true],
            'text-emerald-700' => ['tone' => 'success', 'emphasis' => true],
        ];
        $acento = $acentos[trim($accentClass)] ?? ['tone' => 'neutral', 'emphasis' => false];

        $coreKpiCard = [
            // El id identifica la tarjeta en el DOM; ninguna de las 55 lo usa
            // para nada externo, asi que se deriva de su propio rotulo.
            'id' => 'config-stat-' . substr(hash('sha256', $eyebrow . '|' . $secuencia), 0, 10),
            'label' => $eyebrow,
            'value' => $value,
            'hint' => $meta,
            'tone' => $acento['tone'],
            'emphasis' => $acento['emphasis'],
            'density' => $compact ? 'compact' : 'comfortable',
            'surface' => true,
        ];

        ob_start();
        include __DIR__ . '/core_kpi_card.php';
        return (string) ob_get_clean();
    }
}
