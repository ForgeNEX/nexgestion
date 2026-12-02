        <div class="space-y-4">
            <div>
                <p class="label-mono text-[9px] text-secondary mb-2">Tipo de prospecto</p>
                <div class="flex flex-wrap gap-2">
                    <?php
                    $prospectTypeOptions = [
                        ['value' => null, 'label' => 'Todos'],
                        ['value' => 'persona', 'label' => 'Personas'],
                        ['value' => 'autonomo', 'label' => 'Autónomos'],
                        ['value' => 'empresa', 'label' => 'Empresas'],
                    ];
                    foreach ($prospectTypeOptions as $option):
                        $isActive = $filter_type === (string) ($option['value'] ?? '');
                        $optionUrl = $prospectFilterUrl(['f_type' => $option['value']]);
                    ?>
                        <a
                            href="<?php echo s($prospectShellUrl($optionUrl)); ?>"
                            hx-get="<?php echo s($optionUrl); ?>"
                            hx-target="#main-content"
                            hx-swap="innerHTML"
                            <?php echo ui_selected_attribute($isActive, 'current'); ?> class="<?php echo ui_selectable_classes('chip'); ?> px-2 py-1 rounded-md border focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40"
                        ><?php echo s((string) $option['label']); ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
            <div>
                <p class="label-mono text-[9px] text-secondary mb-2">Estado</p>
                <div class="flex flex-wrap gap-2">
                    <?php
                    $prospectStatusOptions = [
                        ['value' => null, 'label' => 'Todos'],
                        ['value' => 'nuevo', 'label' => 'Nuevo'],
                        ['value' => 'contactado', 'label' => 'Contactado'],
                        ['value' => 'calificado', 'label' => 'Calificado'],
                        ['value' => 'active', 'label' => 'Activos'],
                        ['value' => 'descartado', 'label' => 'Descartado'],
                        ['value' => 'convertido', 'label' => 'Convertido'],
                    ];
                    foreach ($prospectStatusOptions as $option):
                        $isActive = $filter_status === (string) ($option['value'] ?? '');
                        $optionUrl = $prospectFilterUrl(['f_status' => $option['value']]);
                    ?>
                        <a
                            href="<?php echo s($prospectShellUrl($optionUrl)); ?>"
                            hx-get="<?php echo s($optionUrl); ?>"
                            hx-target="#main-content"
                            hx-swap="innerHTML"
                            <?php echo ui_selected_attribute($isActive, 'current'); ?> class="<?php echo ui_selectable_classes('chip'); ?> px-2 py-1 rounded-md border focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40"
                        ><?php echo s((string) $option['label']); ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
            <div>
                <p class="label-mono text-[9px] text-secondary mb-2">Vínculos</p>
                <div class="flex flex-wrap gap-2">
                    <?php foreach ([['value' => null, 'label' => 'Todos'], ['value' => 'with', 'label' => 'Con vínculos'], ['value' => 'without', 'label' => 'Sin vínculos']] as $option): ?>
                        <?php $isActive = $filter_links === (string) ($option['value'] ?? ''); $optionUrl = $prospectFilterUrl(['f_links' => $option['value']]); ?>
                        <a
                            href="<?php echo s($prospectShellUrl($optionUrl)); ?>"
                            hx-get="<?php echo s($optionUrl); ?>"
                            hx-target="#main-content"
                            hx-swap="innerHTML"
                            <?php echo ui_selected_attribute($isActive, 'current'); ?> class="<?php echo ui_selectable_classes('chip'); ?> px-2 py-1 rounded-md border focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40"
                        ><?php echo s((string) $option['label']); ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
            <div>
                <p class="label-mono text-[9px] text-secondary mb-2">Etiqueta</p>
                <div class="max-h-48 space-y-1 overflow-y-auto pr-1">
                    <?php $allLabelsUrl = $prospectFilterUrl(['f_label' => null]); ?>
                    <a href="<?php echo s($prospectShellUrl($allLabelsUrl)); ?>" hx-get="<?php echo s($allLabelsUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" <?php echo ui_selected_attribute($filter_label_id <= 0, 'current'); ?> class="<?php echo ui_selectable_classes('row'); ?> block w-full text-left focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40">Todas las etiquetas</a>
                    <?php foreach ($available_labels as $label): ?>
                        <?php $labelId = (int) ($label['id'] ?? 0); if ($labelId <= 0) continue; $labelUrl = $prospectFilterUrl(['f_label' => $labelId]); $isActive = $filter_label_id === $labelId; ?>
                        <a href="<?php echo s($prospectShellUrl($labelUrl)); ?>" hx-get="<?php echo s($labelUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" <?php echo ui_selected_attribute($isActive, 'current'); ?> class="<?php echo ui_selectable_classes('row'); ?> block w-full text-left focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40"><?php echo s((string) ($label['name'] ?? ('Etiqueta #' . $labelId))); ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
            <a href="<?php echo s($prospectShellUrl($prospectFilterUrl([], true))); ?>" hx-get="<?php echo s($prospectFilterUrl([], true)); ?>" hx-target="#main-content" hx-swap="innerHTML" class="block border-t border-secondary/10 pt-3 label-mono text-[9px] text-secondary underline decoration-secondary/40 underline-offset-2 hover:text-primary focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40">Limpiar filtros</a>
        </div>
