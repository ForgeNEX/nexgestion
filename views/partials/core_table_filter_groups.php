<?php
/**
 * VOCABULARIO DECLARATIVO DE LOS GRUPOS DE FILTRO.
 *
 * ---------------------------------------------------------------------------
 * QUE ARREGLA
 * ---------------------------------------------------------------------------
 * `core_table_filters_popover.php` y `core_table_filters_panel.php` ya eran un
 * contenedor unico: siete vistas del core los incluyen. Pero los dos reciben
 * un unico parametro -`$tableFiltersPopoverContentHtml` / `$tableFiltersContentHtml`-
 * que es un BLOQUE DE HTML que cada vista arma a mano. Mismo contenedor, siete
 * contenidos: es el mismo patron que esta serie lleva retirando en el boton,
 * la insignia, el seleccionado y el campo.
 *
 * Aqui la vista DECLARA sus grupos y este parcial los pinta. Cambiar la forma
 * de un filtro pasa a ser un cambio en un sitio que llega a las siete.
 *
 * ---------------------------------------------------------------------------
 * TRES FORMAS, Y EL CRITERIO PARA ELEGIR
 * ---------------------------------------------------------------------------
 *   chips   hasta SEIS opciones fijas, eleccion unica. Se pintan con la
 *           primitiva de seleccionado (`ui_selectable_classes()` +
 *           `ui_selected_attribute()`).
 *   select  mas de seis, o conjunto abierto/venido de datos. CoreSelect.
 *   labels  etiquetas: lista desplazable con contador.
 *
 * EL CORTE EN SEIS NO ES ARBITRARIO. Con siete chips el popover necesita tres
 * filas y deja de leerse de un vistazo, que es justo lo que lo hacia mejor que
 * un desplegable; por debajo de seis un desplegable obliga a dos clics para
 * ver lo que ya cabia. La opcion NEUTRA de reinicio ("Todos", "Todas") no
 * cuenta para el corte: no es una opcion mas, es el "sin filtro".
 *
 * `labels` NO SE DEDUCE DEL NOMBRE DEL PARAMETRO. Esta serie ya se equivoco
 * dos veces clasificando un control por como se llama en vez de por lo que
 * escribe. Una lista de etiquetas se declara: `'shape' => 'labels'`.
 *
 * ---------------------------------------------------------------------------
 * LAS DOS CABLEADOS QUE EXISTEN EN EL ARBOL, Y POR QUE NO SON UN EJE APARTE
 * ---------------------------------------------------------------------------
 * Medido sobre las siete vistas: TODOS los grupos de chips y de etiquetas del
 * core son NAVEGACIONALES -cada opcion lleva su propia URL completa en `href`
 * y/o `hx-get`- y TODOS los desplegables son CAMPOS -llevan `name`/`id` y los
 * recoge un `<form>`, un `hx-include` o el JavaScript de la vista-. No hay ni
 * un chip-campo ni un desplegable-navegacional. Por eso el cableado no es un
 * segundo eje del contrato: va implicito en la forma, y el contrato no se
 * duplica para cubrir combinaciones que no existen.
 *
 * ---------------------------------------------------------------------------
 * QUE NO DECIDE ESTE PARCIAL
 * ---------------------------------------------------------------------------
 * La URL. Ni una sola. Cada opcion trae sus atributos ya construidos por el
 * dominio (`hx-get`, `href`, `hx-target`, `hx-include`, `hx-push-url`...) y
 * este parcial los emite literales. Un filtro es funcion, no decoracion: si
 * este fichero tocara un nombre de parametro, el filtro dejaria de filtrar.
 *
 * La GEOMETRIA. Igual que `ui_selectable_classes()`, que devuelve solo las dos
 * clases de piel: el relleno, el radio y la tipografia siguen viniendo del
 * grupo (`option_class`), de modo que la migracion no mueve la caja.
 *
 * ---------------------------------------------------------------------------
 * CONTRATO
 * ---------------------------------------------------------------------------
 * $tableFilterGroups = [ grupo, ... ], y cada grupo:
 *
 *   'label'            string  OBLIGATORIO. Encabezado del grupo.
 *   'parameter'        string  OBLIGATORIO. El parametro que ESCRIBE el grupo.
 *                              Es la marca de exclusividad: dos controles que
 *                              escriben el mismo parametro con valores
 *                              distintos son excluyentes; uno con parametro
 *                              propio es combinable. Se declara para poder
 *                              auditarlo, no para deducir la forma de el.
 *   'shape'            string  'chips' | 'select' | 'labels'. Si falta se
 *                              deduce: `open` o mas de seis opciones no
 *                              neutras => 'select'; en otro caso 'chips'.
 *   'open'             bool    El conjunto viene de datos y puede crecer.
 *   'options'          list    chips/labels: cada opcion trae 'label',
 *                              'selected' y 'attributes' (su URL completa);
 *                              'element' ('a' por defecto), 'count' opcional.
 *                              select: 'value', 'label', 'selected'.
 *   'field'            array   Solo 'select': 'name', 'id', 'class',
 *                              'attributes'.
 *   'container_class'  string  Clase del contenedor de opciones. Si contiene
 *                              `ui-selectable-track` las opciones se pintan
 *                              con la forma `segment` -la pista hundida es un
 *                              hecho estructural del marcado, no un nombre-;
 *                              si no, con `chip`.
 *   'option_class'     string  Geometria de cada opcion (relleno, radio,
 *                              tipografia). La piel la pone la primitiva.
 *   'option_shape'     string  Forma de la primitiva de seleccionado, cuando
 *                              la deducida no marca. UN solo caso real: los
 *                              chips de insight de Clientes, donde el COLOR ya
 *                              lo pone la escala semantica de insignia y
 *                              `chip` -que marca justamente con fondo, borde y
 *                              peso- se quedaria sin marca visible; `toggle`
 *                              aporta un anillo interior que se suma al tono
 *                              sin taparlo. No es una cuarta forma: es la
 *                              misma forma `chips` con otra marca.
 *   'html'             string  SALIDA DE ESCAPE del grupo: se emite tal cual
 *                              en lugar de las opciones. Para lo que no es un
 *                              conjunto de opciones (un rango de fechas, un
 *                              boton de aplicar).
 *
 * Variable de entrada: $tableFilterGroups.
 */

require_once __DIR__ . '/core_list_attributes.php';

if (!function_exists('core_table_filter_group_shape')) {
    /**
     * Deduce la forma de un grupo cuando no la declara.
     *
     * @param array<string, mixed> $group
     */
    function core_table_filter_group_shape(array $group): string
    {
        $declared = strtolower(trim((string) ($group['shape'] ?? '')));
        if (in_array($declared, ['chips', 'select', 'labels'], true)) {
            return $declared;
        }
        if (!empty($group['open'])) {
            return 'select';
        }
        $options = is_array($group['options'] ?? null) ? $group['options'] : [];
        // La opcion neutra de reinicio no cuenta para el corte: no es una
        // opcion mas, es el "sin filtro".
        $effective = 0;
        foreach ($options as $option) {
            $value = $option['value'] ?? null;
            if ($value === null || $value === '' || $value === '0' || $value === 0) {
                continue;
            }
            $effective++;
        }

        return $effective > 6 ? 'select' : 'chips';
    }
}

if (!function_exists('core_table_filter_group_count')) {
    /** Cuenta los grupos por forma; sirve a las pruebas de contrato. */
    function core_table_filter_group_count(array $groups, string $shape): int
    {
        $total = 0;
        foreach ($groups as $group) {
            if (!is_array($group)) {
                continue;
            }
            if (trim((string) ($group['html'] ?? '')) !== '') {
                if ($shape === 'escape') {
                    $total++;
                }
                continue;
            }
            if (core_table_filter_group_shape($group) === $shape) {
                $total++;
            }
        }

        return $total;
    }
}

$tableFilterGroups = isset($tableFilterGroups) && is_array($tableFilterGroups) ? $tableFilterGroups : [];
if ($tableFilterGroups === []) {
    return;
}

foreach ($tableFilterGroups as $filterGroup):
    if (!is_array($filterGroup)) {
        continue;
    }
    $groupLabel = trim((string) ($filterGroup['label'] ?? ''));
    $groupParameter = trim((string) ($filterGroup['parameter'] ?? ''));
    if ($groupLabel === '' || $groupParameter === '') {
        // Un grupo sin encabezado o sin parametro declarado no se puede
        // auditar: no se pinta a medias, se omite y se ve en la prueba.
        continue;
    }
    $groupEscapeHtml = trim((string) ($filterGroup['html'] ?? ''));
    $groupShape = core_table_filter_group_shape($filterGroup);
    $groupOptions = is_array($filterGroup['options'] ?? null) ? $filterGroup['options'] : [];
    $groupContainerClass = trim((string) ($filterGroup['container_class'] ?? ''));
    $groupOptionClass = trim((string) ($filterGroup['option_class'] ?? ''));
    ?>
    <div data-core-table-filter-group="<?php echo s($groupParameter); ?>" data-core-table-filter-shape="<?php echo s($groupEscapeHtml !== '' ? 'escape' : $groupShape); ?>">
        <p class="label-mono text-[9px] text-secondary mb-2"><?php echo s($groupLabel); ?></p>
        <?php if ($groupEscapeHtml !== ''): ?>
            <?php echo $groupEscapeHtml; ?>
        <?php elseif ($groupShape === 'select'): ?>
            <?php
            $groupField = is_array($filterGroup['field'] ?? null) ? $filterGroup['field'] : [];
            $fieldName = trim((string) ($groupField['name'] ?? ''));
            $fieldId = trim((string) ($groupField['id'] ?? ''));
            $fieldClass = trim((string) ($groupField['class'] ?? ''));
            $fieldAttributes = is_array($groupField['attributes'] ?? null) ? $groupField['attributes'] : [];
            // El `class` va PRIMERO y sin ninguna isla PHP que se cierre dentro
            // de la etiqueta: asi la guarda de campos escritos a mano
            // (`tests/ui_field_handwritten_guard_test.php`) puede leerlo y ver
            // que sale de la primitiva. El resto de atributos se compone antes.
            $fieldTagAttributes = core_list_render_attributes(array_merge(
                $fieldName !== '' ? ['name' => $fieldName] : [],
                $fieldId !== '' ? ['id' => $fieldId] : [],
                $fieldAttributes
            ));
            ?>
            <select class="<?php echo s($fieldClass !== '' ? $fieldClass : ui_field_classes('select')); ?>"<?php echo $fieldTagAttributes; ?>>
                <?php foreach ($groupOptions as $groupOption): ?>
                    <option value="<?php echo s((string) ($groupOption['value'] ?? '')); ?>"<?php echo !empty($groupOption['selected']) ? ' selected' : ''; ?>><?php echo s((string) ($groupOption['label'] ?? '')); ?></option>
                <?php endforeach; ?>
            </select>
        <?php else: ?>
            <?php
            // `labels` es una lista desplazable con contador; `chips` una fila
            // que cabe de un vistazo. La forma `segment` de la primitiva solo
            // se usa cuando el marcado APORTA la pista hundida sobre la que
            // esa forma se lee: sin pista, `segment` no se distingue.
            $isLabelsShape = $groupShape === 'labels';
            $hasTrack = str_contains($groupContainerClass, 'ui-selectable-track');
            $optionShape = trim((string) ($filterGroup['option_shape'] ?? ''));
            if ($optionShape === '') {
                $optionShape = $isLabelsShape ? 'row' : ($hasTrack ? 'segment' : 'chip');
            }
            if ($groupContainerClass === '') {
                $groupContainerClass = $isLabelsShape
                    ? 'max-h-48 space-y-1 overflow-y-auto pr-1'
                    : 'flex flex-wrap gap-2';
            }
            ?>
            <div class="<?php echo s($groupContainerClass); ?>">
                <?php foreach ($groupOptions as $groupOption): ?>
                    <?php
                    $optionElement = strtolower(trim((string) ($groupOption['element'] ?? 'a'))) === 'button' ? 'button' : 'a';
                    // El accionador correcto depende del control, no del gusto:
                    // un enlace a la vista que ya se ve es `aria-current`; un
                    // boton de filtro que queda hundido es `aria-pressed`.
                    $optionSemantics = $optionElement === 'a' ? 'current' : 'pressed';
                    $optionAttributes = is_array($groupOption['attributes'] ?? null) ? $groupOption['attributes'] : [];
                    $optionSelected = !empty($groupOption['selected']);
                    $optionCount = $groupOption['count'] ?? null;
                    $optionClass = trim($groupOptionClass . ' ' . trim((string) ($groupOption['class'] ?? '')));
                    ?>
                    <<?php echo $optionElement; ?><?php echo core_list_render_attributes($optionAttributes); ?> <?php echo ui_selected_attribute($optionSelected, $optionSemantics); ?> class="<?php echo ui_selectable_classes($optionShape); ?><?php echo $optionClass !== '' ? ' ' . s($optionClass) : ''; ?>"><?php
                        echo s((string) ($groupOption['label'] ?? ''));
                        if ($optionCount !== null) {
                            echo ' (' . (int) $optionCount . ')';
                        }
                    ?></<?php echo $optionElement; ?>>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
<?php endforeach; ?>
