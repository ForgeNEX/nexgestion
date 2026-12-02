<?php

declare(strict_types=1);

$source = file_get_contents(__DIR__ . '/../views/prospectos.php');
if ($source === false) {
    fwrite(STDERR, "No se pudo leer views/prospectos.php\n");
    exit(1);
}
// Los grupos de filtro de Prospectos ya no se pintan en la vista: se DECLARAN
// y los pinta el vocabulario compartido. Las afirmaciones sobre la piel y el
// "estás aquí" del menú se comprueban donde de verdad viven ahora.
$groupsPartial = file_get_contents(__DIR__ . '/../views/partials/core_table_filter_groups.php');
if ($groupsPartial === false) {
    fwrite(STDERR, "No se pudo leer views/partials/core_table_filter_groups.php\n");
    exit(1);
}

$assertions = [
    'Prospectos compone el popover CoreList compartido' => str_contains($source, "core_table_filters_popover.php"),
    'Prospectos ya no renderiza el panel de filtros separado' => !str_contains($source, "core_table_filters_panel.php"),
    'el estado de filtros se conserva en inputs ocultos' => str_contains($source, 'id="prospect-filter-state"')
        && str_contains($source, 'id="prospect-filter-type" name="f_type"')
        && str_contains($source, 'id="prospect-filter-status" name="f_status"')
        && str_contains($source, 'id="prospect-filter-label" name="f_label"')
        && str_contains($source, 'id="prospect-filter-links" name="f_links"'),
    'el buscador y la paginación incluyen el estado compartido' => substr_count($source, 'hx-include="#prospect-filter-state"') >= 2,
    // El "estás aquí" del menú ya no se escribe a mano: lo emite la primitiva
    // de seleccionado (`ui_selected_attribute($cond, 'current')`, helpers.php),
    // que devuelve exactamente `aria-current="page"` o `aria-current="false"`.
    // Se aceptan las dos formas porque `modules/` todavía escribe la literal.
    //
    // Y EL DESTINO YA NO SE ESCRIBE UNA VEZ POR OPCIÓN. Los cuatro grupos de
    // filtro se DECLARAN (`$tableFilterGroups`) y los pinta
    // `views/partials/core_table_filter_groups.php`, así que el `hx-target` de
    // sus opciones vive una sola vez, en la declaración, con la sintaxis de
    // array. Se cuentan los dos dialectos: contar sólo el literal daría rojo
    // por un cambio de FORMA aunque el destino sea exactamente el mismo, que es
    // justo el fallo que esta serie no quiere repetir. Quien comprueba que las
    // URLs no cambiaron es `tests/core_table_filter_groups_contract_test.php`,
    // que rinde el bloque de antes y el de ahora y compara los dos conjuntos.
    'el menú aplica cada filtro mediante HTMX inmediato' => (substr_count($source, 'hx-target="#main-content"')
            + substr_count($source, "'hx-target' => '#main-content'")) >= 8
        && str_contains($source, '$tableFilterGroups = [')
        && substr_count($source, "'element' => 'a',") >= 1
        && (str_contains($groupsPartial, 'aria-current=')
            || preg_match('#ui_selected_attribute\(\$optionSelected, \$optionSemantics\)#', $groupsPartial) === 1),
    'los filtros activos se pueden quitar individualmente' => str_contains($source, 'aria-label="Filtros activos"')
        && str_contains($source, 'Quitar filtro'),
    'limpiar filtros conserva el buscador y elimina filtros f_*' => str_contains($source, '$prospectFilterUrl([], true)')
        && str_contains($source, "str_starts_with((string) \$key, 'f_')"),
    'la URL de filtro reinicia la página' => str_contains($source, "\$params['page'] = '1';"),
    'la URL de filtro añade parámetros con ampersand y no corrompe modo=lista' => str_contains($source, "\$list_base_url . (\$query !== '' ? '&' . \$query : '')")
        && !str_contains($source, "\$list_base_url . (\$query !== '' ? '?' . \$query : '')"),
    // Mismo motivo que arriba: el `href` de cada opción de filtro se declara una
    // vez en `$prospectFilterOption()`, no ocho veces en el marcado. Lo que
    // sigue importando es que TODA opción de filtro lleve su `href` de respaldo
    // dentro de `admin.php`, y eso se comprueba en la fábrica de opciones.
    'los enlaces conservan un fallback navegable dentro de admin si HTMX no intercepta' => str_contains($source, '$prospectShellUrl = static function')
        && str_contains($source, "'admin.php?' . substr(\$routerUrl, strlen('router.php?'))")
        && str_contains($source, "'href' => \$prospectShellUrl(\$optionUrl),")
        && substr_count($source, '$prospectShellUrl(') >= 4,
];

$failed = false;
foreach ($assertions as $label => $ok) {
    if ($ok) {
        echo "[PASS] {$label}\n";
        continue;
    }
    $failed = true;
    echo "[FAIL] {$label}\n";
}

if ($failed) {
    exit(1);
}

echo "prospect_filters_popover_contract_test: OK\n";
