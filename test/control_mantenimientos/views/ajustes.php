<?php
/**
 * Segunda superficie del esqueleto: el MISMO formulario, por la via
 * declarativa.
 *
 * ---------------------------------------------------------------------------
 * POR QUE HAY DOS FORMAS Y NINGUNA SOBRA
 * ---------------------------------------------------------------------------
 * `views/servicios.php` compone el formulario llamando a la primitiva desde
 * marcado propio. Aqui el formulario se DECLARA y lo emite
 * `views/partials/core_form_field.php`. La piel es exactamente la misma -el
 * partial delega en `ui_field_classes()`-, lo que cambia es quien escribe la
 * etiqueta:
 *
 *   - LA PRIMITIVA se aplica a marcado que YA existe. Es la unica via para
 *     migrar un campo escrito a mano sin tocar `name`, `id`, `hx-*` ni el
 *     orden del DOM. Un formulario dentro de un modal con condiciones, o un
 *     control de una libreria, se quedan aqui.
 *   - EL PARTIAL aporta lo que una cadena de clases no puede: lista blanca de
 *     `type`, `for`/`id` derivados del `name`, `aria-invalid` y
 *     `aria-describedby` con el error, ayuda enlazada, escapado de valores y
 *     opciones, y bloqueo de `class`/`style` en los atributos. Un formulario
 *     regular de alta o de ajustes se escribe asi, en una linea por campo.
 *
 * Regla practica: si puedes describir el campo con datos, usa el partial. Si
 * necesitas envolverlo en marcado propio, usa la primitiva.
 */

require_once __DIR__ . '/../lib.php';

$plantillaResultado = is_array($module_action_result ?? null) ? $module_action_result : [];
$plantillaOk = ($plantillaResultado['ok'] ?? null) === true;
$plantillaError = (string) ($plantillaResultado['error'] ?? '');

$plantillaVista = 'plantilla_ajustes';
$plantillaAdminUrl = 'admin.php?view=' . $plantillaVista;
$plantillaRouteUrl = 'router.php?view=' . $plantillaVista;
$plantillaAjustes = plt_leer_ajustes($pdo);
?>
<?php
    $moduleHeroTitle = 'Ajustes';
    $moduleHeroDescription = 'Preferencias del modulo de plantilla.';
    $moduleHeroOnCanvas = true;
    $moduleHeroSectionClass = 'mb-6';
    $plantillaSectionActive = $plantillaVista;
    ob_start();
    include __DIR__ . '/partials/section_nav.php';
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="space-y-6" data-core-select-engine="native">

    <?php if ($plantillaOk || $plantillaError !== ''): ?>
        <div data-action-feedback="1"
             data-feedback-type="<?php echo $plantillaOk ? 'success' : 'error'; ?>"
             data-feedback-message="<?php echo s($plantillaOk ? 'Ajustes guardados.' : $plantillaError); ?>"
             hidden></div>
    <?php endif; ?>

    <section class="rounded-2xl border border-secondary/20 bg-surface p-4">
        <form method="post"
              action="<?php echo s($plantillaRouteUrl . '&action=save_ajustes'); ?>"
              hx-post="<?php echo s($plantillaRouteUrl . '&action=save_ajustes'); ?>"
              hx-target="#main-content"
              hx-swap="innerHTML"
              hx-push-url="<?php echo s($plantillaAdminUrl); ?>">
            <div class="core-form-grid">
                <?php
                /*
                 * Un campo por entrada del array. `span => full` ocupa la fila
                 * entera de `.core-form-grid`; el partial no acepta clases
                 * fisicas y esa es la unica palanca de ancho.
                 */
                $plantillaCampos = [
                    [
                        'name' => 'titulo_listado',
                        'label' => 'Titulo del listado',
                        'type' => 'text',
                        'value' => $plantillaAjustes['titulo_listado'],
                        'required' => true,
                        'span' => 'full',
                        'help' => 'Se muestra como cabecera de la superficie de servicios.',
                    ],
                    [
                        'name' => 'categoria_por_defecto',
                        'label' => 'Categoria por defecto',
                        'type' => 'select',
                        'value' => $plantillaAjustes['categoria_por_defecto'],
                        'options' => array_map(
                            static fn (string $clave, string $etiqueta): array => ['value' => $clave, 'label' => $etiqueta],
                            array_keys(plt_categorias()),
                            array_values(plt_categorias())
                        ),
                        'attributes' => ['data-core-select' => true, 'data-core-select-search' => 'false'],
                    ],
                    [
                        'name' => 'mostrar_inactivos',
                        'label' => 'Servicios inactivos',
                        'type' => 'select',
                        'value' => $plantillaAjustes['mostrar_inactivos'],
                        'options' => [
                            ['value' => '1', 'label' => 'Mostrarlos en el listado'],
                            ['value' => '0', 'label' => 'Ocultarlos por defecto'],
                        ],
                        'attributes' => ['data-core-select' => true, 'data-core-select-search' => 'false'],
                    ],
                ];
                foreach ($plantillaCampos as $coreFormField) {
                    include __DIR__ . '/../../../views/partials/core_form_field.php';
                }
                ?>
            </div>
            <div class="mt-4 flex justify-end gap-3">
                <?php
                /*
                 * CoreAction traduce su vocabulario declarativo al de
                 * `ui_button_classes()` y emite lo que esta devuelve. No hay una
                 * segunda piel: `core-action` sobrevive solo como gancho para
                 * pruebas y selectores.
                 */
                $coreAction = ['label' => 'Guardar ajustes', 'variant' => 'primary', 'type' => 'submit'];
                include __DIR__ . '/../../../views/partials/core_action.php';
                ?>
            </div>
        </form>
    </section>
</div>
