<?php
/**
 * Ajustes del módulo, por la vía declarativa de CoreForm: cada campo se DECLARA
 * y lo emite `views/partials/core_form_field.php` (misma piel que la primitiva).
 */

require_once __DIR__ . '/../lib.php';

$levResultado = is_array($module_action_result ?? null) ? $module_action_result : [];
$levOk = ($levResultado['ok'] ?? null) === true;
$levError = (string) ($levResultado['error'] ?? '');

$levVista = 'lev_ajustes';
$levAdminUrl = 'admin.php?view=' . $levVista;
$levRouteUrl = 'router.php?view=' . $levVista;
$levAjustes = lev_leer_ajustes($pdo);
?>
<?php
    $moduleHeroTitle = 'Ajustes';
    $moduleHeroDescription = 'Preferencias de la lista de espera de vehículos.';
    $moduleHeroOnCanvas = true;
    $moduleHeroSectionClass = 'mb-6';
    $levSectionActive = $levVista;
    ob_start();
    include __DIR__ . '/partials/section_nav.php';
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="space-y-6" data-core-select-engine="native">

    <?php if ($levOk || $levError !== ''): ?>
        <div data-action-feedback="1"
             data-feedback-type="<?php echo $levOk ? 'success' : 'error'; ?>"
             data-feedback-message="<?php echo s($levOk ? 'Ajustes guardados.' : $levError); ?>"
             hidden></div>
    <?php endif; ?>

    <section class="rounded-2xl border border-secondary/20 bg-surface p-4">
        <form method="post"
              action="<?php echo s($levRouteUrl . '&action=guardar_ajustes'); ?>"
              hx-post="<?php echo s($levRouteUrl . '&action=guardar_ajustes'); ?>"
              hx-target="#main-content"
              hx-swap="innerHTML"
              hx-push-url="<?php echo s($levAdminUrl); ?>">
            <div class="core-form-grid">
                <?php
                $levCampos = [
                    [
                        'name' => 'titulo_listado',
                        'label' => 'Título del listado',
                        'type' => 'text',
                        'value' => $levAjustes['titulo_listado'],
                        'required' => true,
                        'span' => 'full',
                        'help' => 'Se muestra como cabecera de la bandeja de espera.',
                    ],
                    [
                        'name' => 'prioridad_por_defecto',
                        'label' => 'Prioridad por defecto',
                        'type' => 'select',
                        'value' => $levAjustes['prioridad_por_defecto'],
                        'options' => array_map(
                            static fn (string $clave, string $etiqueta): array => ['value' => $clave, 'label' => $etiqueta],
                            array_keys(lev_prioridades()),
                            array_values(lev_prioridades())
                        ),
                        'attributes' => ['data-core-select' => true, 'data-core-select-search' => 'false'],
                    ],
                    [
                        'name' => 'origen_por_defecto',
                        'label' => 'Origen por defecto',
                        'type' => 'select',
                        'value' => $levAjustes['origen_por_defecto'],
                        'options' => array_map(
                            static fn (string $clave, string $etiqueta): array => ['value' => $clave, 'label' => $etiqueta],
                            array_keys(lev_origenes()),
                            array_values(lev_origenes())
                        ),
                        'attributes' => ['data-core-select' => true, 'data-core-select-search' => 'false'],
                    ],
                    [
                        'name' => 'plazo_dias_defecto',
                        'label' => 'Días de plazo sugeridos',
                        'type' => 'number',
                        'value' => $levAjustes['plazo_dias_defecto'],
                        'attributes' => ['min' => '0', 'max' => '365'],
                        'help' => 'Orientativo para el equipo al fijar el plazo de una entrada.',
                    ],
                ];
                foreach ($levCampos as $coreFormField) {
                    include __DIR__ . '/../../../views/partials/core_form_field.php';
                }
                ?>
            </div>
            <div class="mt-4 flex justify-end gap-3">
                <?php
                $coreAction = ['label' => 'Guardar ajustes', 'variant' => 'primary', 'type' => 'submit'];
                include __DIR__ . '/../../../views/partials/core_action.php';
                ?>
            </div>
        </form>
    </section>
</div>
