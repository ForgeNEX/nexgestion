<?php
/**
 * Ajustes del módulo, por la vía declarativa de CoreForm: cada campo se DECLARA
 * y lo emite `views/partials/core_form_field.php` (misma piel que la primitiva).
 */

require_once __DIR__ . '/../lib/lista_espera.php';

$gtlevResultado = is_array($module_action_result ?? null) ? $module_action_result : [];
$gtlevOk = ($gtlevResultado['ok'] ?? null) === true;
$gtlevError = (string) ($gtlevResultado['error'] ?? '');

$gtlevVista = 'gtlev_ajustes';
$gtlevAdminUrl = 'admin.php?view=' . $gtlevVista;
$gtlevRouteUrl = 'router.php?view=' . $gtlevVista;
$gtlevAjustes = gtlev_leer_ajustes($pdo);
?>
<?php
    $moduleHeroTitle = 'Ajustes';
    $moduleHeroDescription = 'Preferencias de la lista de espera de vehículos.';
    $moduleHeroOnCanvas = true;
    $moduleHeroSectionClass = 'mb-6';
    $gtlevSectionActive = $gtlevVista;
    ob_start();
    include __DIR__ . '/partials/gtlev_section_nav.php';
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gtlev_ajustes'); include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="space-y-6" data-core-select-engine="native">

    <?php if ($gtlevOk || $gtlevError !== ''): ?>
        <div data-action-feedback="1"
             data-feedback-type="<?php echo $gtlevOk ? 'success' : 'error'; ?>"
             data-feedback-message="<?php echo s($gtlevOk ? 'Ajustes guardados.' : $gtlevError); ?>"
             hidden></div>
    <?php endif; ?>

    <section class="rounded-2xl border border-secondary/20 bg-surface p-4" data-guia="levajustes-form">
        <form method="post"
              action="<?php echo s($gtlevRouteUrl . '&action=guardar_ajustes'); ?>"
              hx-post="<?php echo s($gtlevRouteUrl . '&action=guardar_ajustes'); ?>"
              hx-target="#main-content"
              hx-swap="innerHTML"
              hx-push-url="<?php echo s($gtlevAdminUrl); ?>">
            <div class="core-form-grid">
                <?php
                $gtlevCampos = [
                    [
                        'name' => 'titulo_listado',
                        'label' => 'Título del listado',
                        'type' => 'text',
                        'value' => $gtlevAjustes['titulo_listado'],
                        'required' => true,
                        'span' => 'full',
                        'help' => 'Se muestra como cabecera de la bandeja de espera.',
                    ],
                    [
                        'name' => 'prioridad_por_defecto',
                        'label' => 'Prioridad por defecto',
                        'type' => 'select',
                        'value' => $gtlevAjustes['prioridad_por_defecto'],
                        'options' => array_map(
                            static fn (string $clave, string $etiqueta): array => ['value' => $clave, 'label' => $etiqueta],
                            array_keys(gtlev_prioridades()),
                            array_values(gtlev_prioridades())
                        ),
                        'attributes' => ['data-core-select' => true, 'data-core-select-search' => 'false'],
                    ],
                    [
                        'name' => 'origen_por_defecto',
                        'label' => 'Origen por defecto',
                        'type' => 'select',
                        'value' => $gtlevAjustes['origen_por_defecto'],
                        'options' => array_map(
                            static fn (string $clave, string $etiqueta): array => ['value' => $clave, 'label' => $etiqueta],
                            array_keys(gtlev_origenes()),
                            array_values(gtlev_origenes())
                        ),
                        'attributes' => ['data-core-select' => true, 'data-core-select-search' => 'false'],
                    ],
                    [
                        'name' => 'plazo_dias_defecto',
                        'label' => 'Días de plazo sugeridos',
                        'type' => 'number',
                        'value' => $gtlevAjustes['plazo_dias_defecto'],
                        'attributes' => ['min' => '0', 'max' => '365'],
                        'help' => 'Orientativo para el equipo al fijar el plazo de una entrada.',
                    ],
                ];
                foreach ($gtlevCampos as $coreFormField) {
                    include __DIR__ . '/../../../views/partials/core_form_field.php';
                }
                ?>
            </div>
            <div class="mt-4 flex justify-end gap-3" data-guia="levajustes-guardar">
                <?php
                $coreAction = ['label' => 'Guardar ajustes', 'variant' => 'primary', 'type' => 'submit'];
                include __DIR__ . '/../../../views/partials/core_action.php';
                ?>
            </div>
        </form>
    </section>
</div>
