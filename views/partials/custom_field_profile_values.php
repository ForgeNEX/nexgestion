<?php

/**
 * EL PERFIL PINTA LO QUE EL DISENADOR DISENO: UN SOLO RENDERIZADOR.
 *
 * `custom_field_control.php` es el renderizador EDITABLE de un campo -lo usan
 * el modal de cliente y el de prospecto-. Este es su contraparte de SOLO
 * LECTURA para la ficha: la misma agrupacion por seccion, el mismo orden, y la
 * misma forma de leer un valor.
 *
 * Existe porque el bloque vivia escrito a mano DENTRO de la ficha de cliente y
 * la de prospecto no lo tenia. Copiarlo habria dejado dos sitios donde arreglar
 * el dia que cambie como se lee un `multiselect` o un fichero; que es
 * exactamente la forma en la que este CRM acabo con nueve sistemas de campos.
 *
 * NO filtra las definiciones de identidad -`identityKind()`-, y es deliberado:
 * el modal si las oculta porque su valor ya no se puede ESCRIBIR, pero una fila
 * escrita antes de la migracion de identidad sigue en `custom_field_values` y
 * esconderla aqui haria desaparecer de la pantalla un dato que existe. La ficha
 * ENSEÑA lo que hay; quien no quiera verlo desactiva el campo en la zona.
 *
 * Variables esperadas:
 *   $custom_field_profile_groups  salida de `CustomFieldService::groupBySection()`
 *   $custom_field_profile_values  salida de `CustomFieldService::getEntityValues()`
 */

$custom_field_profile_groups = is_array($custom_field_profile_groups ?? null) ? $custom_field_profile_groups : [];
$custom_field_profile_values = is_array($custom_field_profile_values ?? null) ? $custom_field_profile_values : [];

if ($custom_field_profile_groups === []) {
    return;
}

// El encabezado sale solo cuando hay mas de una seccion: con todo en `general`
// -donde la migracion dejo lo que ya existia- el bloque se rinde igual que
// antes, sin un `<p>` de mas.
$custom_field_profile_multi_section = count($custom_field_profile_groups) > 1;
?>
<?php foreach ($custom_field_profile_groups as $custom_field_profile_group): ?>
    <?php if (($custom_field_profile_group['definitions'] ?? []) === []) { continue; } ?>
    <?php if ($custom_field_profile_multi_section): ?>
        <p class="label-mono text-[10px] text-secondary/70 uppercase mt-5"><?php echo s((string) ($custom_field_profile_group['label'] ?? '')); ?></p>
    <?php endif; ?>
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4 mt-5">
        <?php foreach ($custom_field_profile_group['definitions'] as $custom_field_profile_def): ?>
            <?php
            $custom_field_profile_key = strtolower(trim((string) ($custom_field_profile_def['field_key'] ?? '')));
            if ($custom_field_profile_key === '') {
                continue;
            }
            $custom_field_profile_label = (string) ($custom_field_profile_def['label'] ?? $custom_field_profile_key);
            $custom_field_profile_raw = $custom_field_profile_values[$custom_field_profile_key] ?? null;
            $custom_field_profile_media_id = 0;
            $custom_field_profile_text = '---';
            if (is_array($custom_field_profile_raw)) {
                $custom_field_profile_text = empty($custom_field_profile_raw)
                    ? '---'
                    : implode(', ', array_map(static fn ($v): string => (string) $v, $custom_field_profile_raw));
            } elseif (is_bool($custom_field_profile_raw)) {
                $custom_field_profile_text = $custom_field_profile_raw ? 'Sí' : 'No';
            } elseif ($custom_field_profile_raw !== null && trim((string) $custom_field_profile_raw) !== '') {
                $custom_field_profile_text = (string) $custom_field_profile_raw;
            }
            // Un campo de fichero guarda el `id` de `core_media`: el perfil lo
            // enseña como enlace de descarga en vez de como una cifra suelta,
            // que no le diría nada a nadie.
            if ((string) ($custom_field_profile_def['field_type'] ?? '') === 'file' && is_int($custom_field_profile_raw) && $custom_field_profile_raw > 0) {
                $custom_field_profile_media_id = $custom_field_profile_raw;
                $custom_field_profile_text = 'Archivo #' . $custom_field_profile_raw;
            }
            ?>
            <div>
                <p class="label-mono text-[10px] text-secondary"><?php echo s($custom_field_profile_label); ?></p>
                <?php if ($custom_field_profile_media_id > 0): ?>
                    <p class="text-sm text-primary">
                        <a href="router.php?view=media&amp;action=download&amp;id=<?php echo (int) $custom_field_profile_media_id; ?>" target="_blank" rel="noopener" class="text-tertiary hover:underline"><?php echo s($custom_field_profile_text); ?></a>
                    </p>
                <?php else: ?>
                    <p class="text-sm text-primary"><?php echo s($custom_field_profile_text); ?></p>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endforeach; ?>
