<?php

declare(strict_types=1);

/**
 * FIRMA FUNCIONAL DE UN FORMULARIO, EXTRAIDA DEL CODIGO FUENTE DE LA VISTA.
 *
 * ---------------------------------------------------------------------------
 * POR QUE ESTE FICHERO EXISTE, Y POR QUE NO ES UNA SEXTA COPIA
 * ---------------------------------------------------------------------------
 * El lote 1 dejo `tests/tareas_task_modal_form_parity_test.php`: fija la firma
 * funcional del modal de nueva tarea -cada control, en orden de DOM, con todos
 * los atributos que deciden comportamiento- y demostro que migrar la piel no
 * cambiaba ni un `name`. Es la prueba correcta. Lo que no es correcto es
 * copiarla por vista: la serie entera va de retirar divergencia, y seis copias
 * del mismo comparador serian exactamente la divergencia que retira.
 *
 * Asi que el comparador vive aqui, una sola vez, y cada vista migrada aporta
 * SOLO su instantanea. `tests/ui_field_form_signature_parity_test.php` recorre
 * el manifiesto y las compara.
 *
 * ---------------------------------------------------------------------------
 * POR QUE SE LEE EL FUENTE Y NO EL HTML RENDERIZADO
 * ---------------------------------------------------------------------------
 * El modal de tarea tenia fixture porque cabia en una: es un fragmento. Las
 * vistas de este trabajo -`configuracion_api.php`, `propuestas_presupuestos.php`,
 * `partials/clientes/lista.php`- abren `$pdo` en su cabecera, consultan tablas y
 * componen su marcado a partir de esas filas. Montarles una fixture por vista
 * seria fabricar sesenta variables inventadas por fichero y comparar un
 * formulario que no es el de produccion.
 *
 * Y no hace falta, porque el sujeto de la medida no lo necesita. Lo que una
 * migracion de piel puede romper es el ATRIBUTO ESCRITO, y el atributo escrito
 * esta en el fuente. Las islas PHP se comparan TAL CUAL, sin evaluarlas: si
 * `name="<?= $campo['slug'] ?>"` sigue siendo esa isla byte a byte, el
 * formulario sigue enviando lo que enviaba, sea cual sea el valor de `$campo`.
 * Evaluarlas seria comparar los datos de una base de pruebas, que es
 * precisamente lo que no se esta cambiando.
 *
 * ---------------------------------------------------------------------------
 * QUE ENTRA EN LA FIRMA
 * ---------------------------------------------------------------------------
 * Por cada `<input>`, `<select>`, `<textarea>`, `<button>` y `<label>`, en
 * orden de aparicion: el nombre de la etiqueta, y todos los atributos que deciden que
 * se envia o como se comporta -`name`, `id`, `type`, `value`, `required`,
 * `pattern`, `min`, `max`, `step`, `accept`, `multiple`, `rows`, `readonly`,
 * `disabled`, `checked`, `selected`, `form`, `list`...- mas TODO `data-*`,
 * `hx-*`, `x-*`, `@*`, `:*` y `aria-*`, que son los ganchos de CoreSelect,
 * CoreFilePond, Tagify, flatpickr, EditorJS, HTMX y Alpine.
 *
 * Los `<select>` arrastran ademas la lista de sus `<option>` con su `value` y
 * su marca de seleccionado, para que borrar una opcion se vea.
 *
 * QUE NO ENTRA, A PROPOSITO:
 *
 *  - `class`: es justo lo que el lote cambia. Fijarla impediria migrar.
 *  - `style`: misma razon.
 *  - `placeholder` SI entra: es texto visible y un cambio ahi es un cambio de
 *    producto, no de piel.
 *
 * `<label>` entra por su `for`: es la mitad de la pareja `for`/`id` que
 * sostiene la etiqueta accesible y el `click` que enfoca el control. Migrar la
 * piel de la etiqueta es parte de este trabajo -la densidad del bloque la
 * manda `ui_field_label_classes()`- y esa pareja es lo que no puede moverse.
 *
 * ---------------------------------------------------------------------------
 * COMO SE TRATAN LAS ISLAS PHP
 * ---------------------------------------------------------------------------
 * Antes de buscar etiquetas, cada bloque `<?php ... ?>` / `<?= ... ?>` se
 * sustituye por un testigo sin `<`, `>`, comilla ni espacio. Es lo que permite
 * que `<input <?= $extra ?> name="x">` y `<option <?php if ($a): ?>selected<?php endif; ?>>`
 * se lean como una etiqueta y no rompan el analisis. Al emitir la firma el
 * testigo se restituye con su texto original, asi que la comparacion sigue
 * siendo byte a byte sobre lo que escribio el autor.
 *
 * ---------------------------------------------------------------------------
 * LIMITES DECLARADOS
 * ---------------------------------------------------------------------------
 *  - Un control que el JavaScript construya con `createElement` no tiene
 *    etiqueta que leer. No lo ve, y no puede.
 *  - Un atributo sin comillas cuyo valor contenga `>`.
 *  - Un `<select>` cuyo cierre no aparezca en el mismo fichero.
 *
 * Este fichero NO ejecuta nada al incluirse: solo declara funciones.
 */

if (!function_exists('ui_field_signature_mask_php')) {
    /**
     * Sustituye cada isla PHP por un testigo opaco y devuelve el mapa.
     *
     * @return array{0: string, 1: array<int, string>}
     */
    function ui_field_signature_mask_php(string $source): array
    {
        $islands = [];
        $masked = preg_replace_callback(
            '#<\?(?:php|=)?.*?(?:\?>|$)#s',
            static function (array $m) use (&$islands): string {
                $islands[] = $m[0];
                return "\x01" . (count($islands) - 1) . "\x02";
            },
            $source
        );

        return [(string) $masked, $islands];
    }
}

if (!function_exists('ui_field_signature_unmask_php')) {
    /** Restituye los testigos con el texto PHP original, normalizando saltos. */
    function ui_field_signature_unmask_php(string $value, array $islands): string
    {
        $restored = preg_replace_callback(
            '#\x01(\d+)\x02#',
            static fn (array $m): string => $islands[(int) $m[1]] ?? $m[0],
            $value
        );

        // Una isla multilinea se aplana: el salto de linea dentro de un
        // atributo no es parte de la firma, y dejarlo partiria la instantanea
        // en lineas que ya no se corresponden con un control.
        return trim((string) preg_replace('/\s+/', ' ', (string) $restored));
    }
}

if (!function_exists('ui_field_signature_functional_attributes')) {
    /**
     * Los atributos que deciden QUE se envia y COMO se comporta.
     *
     * Es la misma lista que fijo el lote 1 en el piloto del modal de tarea,
     * ampliada con los que aparecen en las vistas de configuracion -`form`,
     * `checked`, `readonly`, `min`/`max` de fecha, `accept`, `capture`-.
     *
     * @return array<int, string>
     */
    function ui_field_signature_functional_attributes(): array
    {
        return [
            'name', 'id', 'type', 'value', 'required', 'multiple', 'size', 'rows', 'cols',
            'pattern', 'min', 'max', 'step', 'accept', 'capture', 'list', 'autocomplete',
            'placeholder', 'maxlength', 'minlength', 'disabled', 'readonly', 'checked',
            'selected', 'form', 'formaction', 'formmethod', 'novalidate', 'inputmode',
            'spellcheck', 'autofocus', 'for', 'role', 'tabindex', 'title',
        ];
    }
}

if (!function_exists('ui_field_signature_is_functional')) {
    function ui_field_signature_is_functional(string $attribute): bool
    {
        $attribute = strtolower($attribute);

        if (in_array($attribute, ui_field_signature_functional_attributes(), true)) {
            return true;
        }

        foreach (['data-', 'hx-', 'x-', 'aria-', '@', ':', 'v-', 'wire:'] as $prefix) {
            if (str_starts_with($attribute, $prefix)) {
                return true;
            }
        }

        return false;
    }
}

if (!function_exists('ui_field_signature_parse_attributes')) {
    /**
     * Descompone la cadena de atributos de una etiqueta ya enmascarada.
     *
     * @return array<string, string> nombre => valor (cadena vacia si es booleano)
     */
    function ui_field_signature_parse_attributes(string $raw): array
    {
        $attributes = [];
        $pattern = '#([:@a-zA-Z_\x01][-:@.a-zA-Z0-9_\[\]\x01\x02]*)\s*(?:=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+)))?#s';

        if (preg_match_all($pattern, $raw, $matches, PREG_SET_ORDER) === 0) {
            return $attributes;
        }

        foreach ($matches as $match) {
            $name = $match[1];
            if ($name === '') {
                continue;
            }
            $value = '';
            if (($match[2] ?? '') !== '') {
                $value = $match[2];
            } elseif (($match[3] ?? '') !== '') {
                $value = $match[3];
            } elseif (($match[4] ?? '') !== '') {
                $value = $match[4];
            }
            // Un mismo atributo repetido en la etiqueta se queda con el
            // primero, que es el que el navegador aplica.
            if (!array_key_exists($name, $attributes)) {
                $attributes[$name] = $value;
            }
        }

        return $attributes;
    }
}

if (!function_exists('ui_field_signature_of_source')) {
    /**
     * Firma funcional completa del fuente de una vista.
     *
     * @return array<int, string> una linea por control, en orden de aparicion
     */
    function ui_field_signature_of_source(string $source): array
    {
        [$masked, $islands] = ui_field_signature_mask_php($source);

        $tagPattern = '#<(input|textarea|select|button|label)\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>#si';
        if (preg_match_all($tagPattern, $masked, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) === 0) {
            return [];
        }

        $signature = [];
        foreach ($matches as $set) {
            $tag = strtolower($set[1][0]);
            $attributes = ui_field_signature_parse_attributes($set[2][0]);

            $kept = [];
            foreach ($attributes as $name => $value) {
                $plainName = ui_field_signature_unmask_php($name, $islands);
                if (!ui_field_signature_is_functional($plainName)) {
                    continue;
                }
                $kept[$plainName] = ui_field_signature_unmask_php($value, $islands);
            }
            ksort($kept);

            $row = ['<' . $tag];
            foreach ($kept as $name => $value) {
                $row[] = $name . '=' . $value;
            }

            if ($tag === 'select') {
                $row[] = 'options=[' . implode(',', ui_field_signature_select_options(
                    $masked,
                    $set[0][1] + strlen($set[0][0]),
                    $islands
                )) . ']';
            }

            $signature[] = implode(' ', $row);
        }

        return $signature;
    }
}

if (!function_exists('ui_field_signature_select_options')) {
    /**
     * Lista de `value` de las `<option>` de un `<select>`, con `*` si vienen
     * marcadas. Se lee del fuente enmascarado desde el final de la etiqueta de
     * apertura hasta el primer `</select>`.
     *
     * @return array<int, string>
     */
    function ui_field_signature_select_options(string $masked, int $offset, array $islands): array
    {
        $end = stripos($masked, '</select', $offset);
        $inner = $end === false ? '' : substr($masked, $offset, $end - $offset);
        if ($inner === '') {
            return [];
        }

        $options = [];
        if (preg_match_all('#<option\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>#si', $inner, $matches, PREG_SET_ORDER) === 0) {
            return $options;
        }

        foreach ($matches as $match) {
            $attributes = ui_field_signature_parse_attributes($match[1]);
            $value = '';
            $marked = false;
            foreach ($attributes as $name => $raw) {
                $plainName = strtolower(ui_field_signature_unmask_php($name, $islands));
                if ($plainName === 'value') {
                    $value = ui_field_signature_unmask_php($raw, $islands);
                } elseif ($plainName === 'selected' || str_contains($plainName, 'selected')) {
                    $marked = true;
                }
            }
            $options[] = $value . ($marked ? '*' : '');
        }

        return $options;
    }
}
