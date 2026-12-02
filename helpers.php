<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// helpers.php - Funciones de utilidad reutilizables

/**
 * Sanitiza una cadena para su salida en HTML.
 * Algunos módulos declaran su helper compatible antes de cargar el core;
 * mantener esta definición idempotente evita errores 500 por redeclaración.
 */
if (!function_exists('s')) {
    function s($text) {
        return htmlspecialchars((string) ($text ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

/**
 * Atributos HTML para iconos del runtime core (Lucide autoalojado).
 *
 * Ejemplo:
 * echo '<i ' . core_icon_attrs("calendar", "w-5 h-5 text-secondary") . '></i>';
 */
if (!function_exists('core_icon_attrs')) {
    function core_icon_attrs(string $iconName, string $className = '', string $strokeWidth = '1.9'): string
    {
        $safeName = strtolower(trim($iconName));
        if ($safeName === '' || preg_match('/^[a-z0-9-]+$/', $safeName) !== 1) {
            $safeName = 'circle';
        }
        $attrs = [
            'data-core-icon="' . s($safeName) . '"',
            'aria-hidden="true"',
        ];
        $safeClass = trim($className);
        if ($safeClass !== '') {
            $attrs[] = 'class="' . s($safeClass) . '"';
        }
        $safeStroke = trim($strokeWidth);
        if ($safeStroke !== '') {
            $attrs[] = 'data-core-icon-stroke="' . s($safeStroke) . '"';
        }
        return implode(' ', $attrs);
    }
}

/**
 * ---------------------------------------------------------------------------
 * PRIMITIVA ÚNICA DE INSIGNIA
 * ---------------------------------------------------------------------------
 *
 * Antes de este lote convivían cuatro dialectos de insignia que no se parecían
 * entre sí: esta función (`rounded-md` + borde, matices Tailwind), las píldoras
 * a mano de prospectos/tareas (`rounded-xs`, sin borde), las de cliente
 * (opacidades `/15` y `/40`, otra escala de texto) y las etiquetas con
 * hexadecimal crudo de base de datos. Los tres primeros pasan ahora por aquí.
 *
 * Lo que decide el color YA NO es un matiz de la paleta de Tailwind, sino los
 * tokens semánticos del tema (`--ds-semantic-status-*`, declarados en
 * `src/Themes/ThemeSchema.php` y emitidos por `ThemeCompiler`). Cada valor
 * lleva su color por defecto dentro del `var()` porque las páginas fuera del
 * shell (formularios públicos) no montan Theme V2 y sin fallback la utilidad
 * se descartaría entera.
 *
 * TONOS (`$color`)
 *   neutral · info · success · warning · danger · special
 * Se aceptan además los nombres de matiz históricos (slate, emerald, amber,
 * red, blue, indigo, sky, teal, rose, fuchsia, gray) para no romper los ~80
 * sitios que ya llamaban a esta función; cada uno se resuelve al tono que le
 * corresponde. Un tono desconocido cae a `neutral` sin romper.
 *
 * VARIANTES (`$variant`)
 *   'dot'   Punto de color pequeño y texto casi negro, SIN relleno ni borde.
 *           Es la de las referencias del usuario y la que usan los estados de
 *           dominio migrados. El punto es un `::before` (utilidades `before:`
 *           de Tailwind), así que la cadena de clases basta: ningún sitio
 *           necesita cambiar su marcado para tener el punto.
 *   'soft'  Superficie de estado tenue + borde de estado + texto de estado.
 *           Conserva la geometría exacta que ya tenían los sitios que llamaban
 *           a esta función; sólo cambia de dónde sale el color.
 *   'solid' Relleno de estado y texto invertido. Para el caso raro en que la
 *           insignia tiene que gritar.
 *
 * `dot` no fuerza mayúsculas ni fuente mono: el texto es el que escribe el
 * dominio. `soft` y `solid` mantienen `label-mono uppercase` porque es la
 * apariencia que ya tenían sus sitios y el barrido general de mayúsculas de la
 * interfaz no entra en este lote.
 */

/**
 * Clases de color por tono y variante.
 *
 * Las cadenas se escriben ENTERAS y literales a propósito: Tailwind 4 extrae
 * las clases leyendo el fichero fuente (`@source "../../../*.php"` en
 * `assets/css/src/app.css`), así que una clase compuesta por interpolación
 * —`before:bg-[{$token}]`— no llegaría nunca a `compiled.css`. Los literales
 * hexadecimales son el valor por defecto de `ThemeSchema` y sólo se ven en una
 * página sin Theme V2 (formularios públicos), donde el `var()` no resolvería.
 *
 * @return array<string, array{dot:string,soft:string,solid:string}>
 */
if (!function_exists('ui_badge_tone_classes')) {
    function ui_badge_tone_classes(): array
    {
        return [
            'neutral' => [
                'dot'   => 'before:bg-[var(--ds-semantic-content-secondary,#98A2B3)]',
                'soft'  => 'bg-[var(--ds-semantic-surface-sunken,#F2F4F7)] text-[var(--ds-semantic-content-secondary,#475467)] border border-[var(--ds-semantic-border-subtle,#E4E7EC)]',
                'solid' => 'bg-[var(--ds-semantic-content-secondary,#475467)] text-white border border-transparent',
            ],
            'info' => [
                'dot'   => 'before:bg-[var(--ds-semantic-status-info,#175CD3)]',
                'soft'  => 'bg-[var(--ds-semantic-status-info-surface,#EFF4FF)] text-[var(--ds-semantic-status-info,#175CD3)] border border-[var(--ds-semantic-status-info-border,#B2CCFF)]',
                'solid' => 'bg-[var(--ds-semantic-status-info,#175CD3)] text-white border border-transparent',
            ],
            'success' => [
                'dot'   => 'before:bg-[var(--ds-semantic-status-success,#067647)]',
                'soft'  => 'bg-[var(--ds-semantic-status-success-surface,#ECFDF3)] text-[var(--ds-semantic-status-success,#067647)] border border-[var(--ds-semantic-status-success-border,#ABEFC6)]',
                'solid' => 'bg-[var(--ds-semantic-status-success,#067647)] text-white border border-transparent',
            ],
            'warning' => [
                'dot'   => 'before:bg-[var(--ds-semantic-status-warning,#B54708)]',
                'soft'  => 'bg-[var(--ds-semantic-status-warning-surface,#FFFAEB)] text-[var(--ds-semantic-status-warning,#B54708)] border border-[var(--ds-semantic-status-warning-border,#FEDF89)]',
                'solid' => 'bg-[var(--ds-semantic-status-warning,#B54708)] text-white border border-transparent',
            ],
            'danger' => [
                'dot'   => 'before:bg-[var(--ds-semantic-status-danger,#B42318)]',
                'soft'  => 'bg-[var(--ds-semantic-status-danger-surface,#FEF3F2)] text-[var(--ds-semantic-status-danger,#B42318)] border border-[var(--ds-semantic-status-danger-border,#FECDCA)]',
                'solid' => 'bg-[var(--ds-semantic-status-danger,#B42318)] text-white border border-transparent',
            ],
            /*
             * SUPERFICIE INVERSA. No es un estado del dominio: es la piel de
             * una superficie oscura -hoy el editor de documentos- donde el
             * contraste se invierte. Se declara aqui para que esas insignias
             * salgan de la primitiva en vez de una hoja de vista, y sus dos
             * tonos son los que esa superficie ya usaba: pizarra para lo
             * neutro y naranja para el acento.
             */
            'inverse' => [
                'dot'   => 'before:bg-[var(--ds-semantic-inverse-content,#CBD5E1)]',
                'soft'  => 'bg-[var(--ds-semantic-inverse-surface-sunken,rgba(15,23,42,0.48))] text-[var(--ds-semantic-inverse-content,#CBD5E1)] border border-[var(--ds-semantic-inverse-border,rgba(148,163,184,0.14))]',
                'solid' => 'bg-[var(--ds-semantic-inverse-surface,#0F172A)] text-[var(--ds-semantic-inverse-content,#CBD5E1)] border border-transparent',
            ],
            'accent' => [
                'dot'   => 'before:bg-[var(--ds-semantic-inverse-accent,#F97316)]',
                'soft'  => 'bg-[var(--ds-semantic-inverse-accent-surface,rgba(249,115,22,0.14))] text-[var(--ds-semantic-inverse-accent-content,#FDBA74)] border border-[var(--ds-semantic-inverse-accent-border,rgba(249,115,22,0.24))]',
                'solid' => 'bg-[var(--ds-semantic-inverse-accent,#F97316)] text-[var(--ds-semantic-inverse-surface,#0F172A)] border border-transparent',
            ],
            'special' => [
                'dot'   => 'before:bg-[var(--ds-semantic-status-special,#6941C6)]',
                'soft'  => 'bg-[var(--ds-semantic-status-special-surface,#F9F5FF)] text-[var(--ds-semantic-status-special,#6941C6)] border border-[var(--ds-semantic-status-special-border,#E9D7FE)]',
                'solid' => 'bg-[var(--ds-semantic-status-special,#6941C6)] text-white border border-transparent',
            ],
        ];
    }
}

/**
 * Normaliza un nombre de tono. Acepta los seis tonos semánticos y los nombres
 * de matiz Tailwind históricos. Cualquier otra cosa cae a `neutral`.
 */
if (!function_exists('ui_badge_tone')) {
    function ui_badge_tone(string $tone): string
    {
        $tone = strtolower(trim($tone));
        if (isset(ui_badge_tone_classes()[$tone])) {
            return $tone;
        }
        // Matices Tailwind heredados de la firma anterior de ui_badge_classes().
        $legacyHues = [
            'slate' => 'neutral', 'gray' => 'neutral', 'zinc' => 'neutral',
            'stone' => 'neutral', 'grey' => 'neutral',
            'emerald' => 'success', 'green' => 'success', 'teal' => 'success', 'lime' => 'success',
            'amber' => 'warning', 'yellow' => 'warning', 'orange' => 'warning',
            'red' => 'danger', 'rose' => 'danger', 'pink' => 'danger',
            'blue' => 'info', 'sky' => 'info', 'indigo' => 'info', 'cyan' => 'info',
            'violet' => 'special', 'purple' => 'special', 'fuchsia' => 'special',
        ];
        return $legacyHues[$tone] ?? 'neutral';
    }
}

/**
 * ESCALA DE ESTADO DEL DOMINIO.
 *
 * Los 19 estados que el CRM pinta hoy como insignia, cada uno con su tono. No
 * se fuerzan a tres ranuras: donde un estado no comunica ni urgencia ni éxito
 * el tono es `neutral`, que es una respuesta legítima y no un hueco.
 *
 * @return array<string, array<string, string>> dominio => (estado => tono)
 */
if (!function_exists('ui_badge_state_scale')) {
    function ui_badge_state_scale(): array
    {
        return [
            // Prospectos (views/prospectos.php).
            'prospecto' => [
                'nuevo'      => 'neutral', // entra en el embudo: no dice nada todavía
                'contactado' => 'info',    // hay movimiento
                'calificado' => 'success', // avanza bien
                'descartado' => 'danger',  // cierre negativo
                'convertido' => 'special', // desenlace excepcional del embudo
            ],
            // Tickets. Un ticket abierto comunica trabajo entrante (`info`), no
            // éxito; la bandeja del Dashboard y la ficha ya consumen esta
            // escala. Las migraciones de listados legacy permanecen separadas.
            'ticket' => [
                'open'               => 'info',    // abierto, aún sin desenlace
                'answered_customer'  => 'warning', // la pelota está en nuestro tejado
                'answered_staff'     => 'info',    // respondido, a la espera
                'closed'             => 'neutral', // terminado: ya no informa
            ],
            // Prioridad de Tickets. La urgencia es una señal de atención, no
            // un badge local con colores físicos: los consumidores usan la
            // misma primitive `ui_badge_state_classes()` que el resto del CRM.
            'ticket_priority' => [
                'low'    => 'neutral',
                'normal' => 'neutral',
                'high'   => 'warning',
                'urgent' => 'danger',
            ],
            // Tareas (views/tareas.php). Los pasos configurables caen a estos
            // cuatro por slug y, si no coinciden, a `neutral`.
            'tarea' => [
                'por_hacer'   => 'neutral',
                'pendiente'   => 'neutral',
                'en_progreso' => 'info',
                'review'      => 'warning',
                'realizada'   => 'success',
                'completada'  => 'success',
            ],
            // Prioridad de tarea. `baja` es neutra a propósito: una prioridad
            // baja no comunica ni urgencia ni éxito. Antes se pintaba en verde,
            // que decía "está bien" cuando sólo decía "puede esperar".
            'prioridad' => [
                'alta'  => 'danger',
                'media' => 'warning',
                'baja'  => 'neutral',
            ],
            // Insignias insight de cliente (views/clientes.php).
            'cliente_insight' => [
                'overdue_task'   => 'danger',
                'health_low'     => 'danger',
                'due_24h'        => 'warning',
                'no_contact_14d' => 'warning',
                'health_mid'     => 'neutral', // ni urgencia ni éxito
                'health_high'    => 'success',
            ],
        ];
    }
}

/**
 * Tono de un estado de dominio. Estado o dominio desconocido => `neutral`.
 */
if (!function_exists('ui_badge_state_tone')) {
    function ui_badge_state_tone(string $domain, string $state): string
    {
        $scale = ui_badge_state_scale();
        $domain = strtolower(trim($domain));
        $state = strtolower(trim($state));
        return $scale[$domain][$state] ?? 'neutral';
    }
}

/**
 * Clases de la insignia. Firma intacta: los sitios que ya llamaban con
 * (matiz, 'soft', tamaño) siguen funcionando igual.
 */
function ui_badge_classes(string $color = 'slate', string $variant = 'soft', string $size = 'sm', bool $roundedFull = false): string {
    $tone = ui_badge_tone($color);
    $toneClasses = ui_badge_tone_classes()[$tone];
    $variant = strtolower(trim($variant));
    if (!isset($toneClasses[$variant])) {
        $variant = 'soft';
    }

    if ($variant === 'dot') {
        // Sin relleno, sin borde, sin radio: el color vive SOLO en el punto.
        $base = "inline-flex items-center font-medium whitespace-nowrap text-[var(--ds-semantic-content-primary,#101828)]"
            . " before:content-[''] before:inline-block before:shrink-0 before:rounded-full";
        $dotSizes = [
            'xs' => 'gap-1 text-[10px] before:w-1 before:h-1',
            'sm' => 'gap-1.5 text-[11px] before:w-1.5 before:h-1.5',
            'md' => 'gap-1.5 text-xs before:w-1.5 before:h-1.5',
            'lg' => 'gap-2 text-sm before:w-2 before:h-2',
        ];
        $sz = $dotSizes[$size] ?? $dotSizes['sm'];
        return "{$base} {$sz} {$toneClasses['dot']}";
    }

    $base = "inline-flex items-center justify-center font-semibold label-mono uppercase";
    $rounded = $roundedFull ? 'rounded-full' : 'rounded-md';

    $sizeClasses = [
        'xs' => "px-1.5 py-0.5 text-[9px] {$rounded}",
        'sm' => "px-2 py-0.5 text-[9px] {$rounded}",
        'md' => "px-2.5 py-1 text-[10px] {$rounded}",
        'lg' => "px-3 py-1.5 text-xs {$rounded}",
    ];
    $sz = $sizeClasses[$size] ?? $sizeClasses['sm'];

    return "{$base} {$sz} {$toneClasses[$variant]}";
}

/**
 * PIEL SIN GEOMETRÍA: los tokens de color de un tono, y nada más.
 *
 * ---------------------------------------------------------------------------
 * POR QUÉ EXISTE
 * ---------------------------------------------------------------------------
 * `ui_badge_classes()` devuelve piel Y geometría: relleno, radio, tamaño de
 * letra y `uppercase`. Eso sirve mientras la insignia acepte una de las cuatro
 * tallas del escalón. Pero el inventario de este lote encontró 124 insignias
 * escritas a mano repartidas en 23 GEOMETRÍAS distintas, y ninguna escala de
 * cuatro tallas las absorbe sin mover la caja.
 *
 * El criterio ya estaba fijado por `d29d582` para el estado seleccionado: «la
 * geometría no entra en la primitiva: relleno, radio y tipografía se quedan en
 * el marcado, de modo que la migración no mueve un pixel de caja». Este
 * accesor aplica el mismo criterio a la insignia.
 *
 * No es una primitiva nueva ni una segunda cascada: `ui_badge_tone_classes()`
 * YA devuelve piel pura —tres clases de color por tono y variante, sin una
 * sola utilidad de geometría—. Aquí sólo se expone con la misma normalización
 * de tono y variante que usa `ui_badge_classes()`, que es quien sigue
 * decidiendo el color. Cambiar un tono en la tabla cambia los dos caminos a la
 * vez, que es justo lo que esta serie persigue.
 *
 * Cuándo usar cuál:
 *   - `ui_badge_classes()`   cuando la insignia es nueva o su geometría cabe
 *                            en el escalón: da la píldora entera.
 *   - `ui_badge_skin_classes()` cuando la geometría ya existe en el marcado y
 *                            moverla sería un cambio visible no pedido: da
 *                            SÓLO el color, y el marcado conserva su caja.
 *
 * Ojo: la variante `dot` de la tabla es `before:bg-…`, y sin la base de
 * `ui_badge_classes()` (`before:content-['']`, `before:inline-block`, el
 * tamaño del punto) no pinta nada. `dot` se acepta porque la tabla la tiene,
 * pero quien la pida tiene que aportar esa base; para una insignia de punto lo
 * correcto es `ui_badge_classes(..., 'dot', ...)`.
 */
if (!function_exists('ui_badge_skin_classes')) {
    function ui_badge_skin_classes(string $color = 'neutral', string $variant = 'soft'): string
    {
        $toneClasses = ui_badge_tone_classes()[ui_badge_tone($color)];
        $variant = strtolower(trim($variant));
        if (!isset($toneClasses[$variant])) {
            $variant = 'soft';
        }
        return $toneClasses[$variant];
    }
}

/**
 * Clases de la insignia a partir de un estado del dominio.
 * Atajo de `ui_badge_classes(ui_badge_state_tone($domain, $state), ...)`.
 */
if (!function_exists('ui_badge_state_classes')) {
    function ui_badge_state_classes(string $domain, string $state, string $variant = 'dot', string $size = 'sm'): string
    {
        return ui_badge_classes(ui_badge_state_tone($domain, $state), $variant, $size);
    }
}

/**
 * Renders a full badge span element.
 */
function ui_render_badge(string $label, string $color = 'slate', string $variant = 'soft', string $size = 'sm', bool $roundedFull = false): string {
    $classes = ui_badge_classes($color, $variant, $size, $roundedFull);
    $escapedLabel = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
    return "<span class=\"{$classes}\">{$escapedLabel}</span>";
}

/**
 * ---------------------------------------------------------------------------
 * INSIGNIA DE IDENTIDAD (el "cuarto dialecto" de `ui_badge_classes()`).
 * ---------------------------------------------------------------------------
 *
 * `ui_badge_classes()` resuelve TONOS SEMÁNTICOS fijos (info/success/warning/
 * danger/special/neutral): sirve para comunicar un ESTADO del dominio. Las
 * etiquetas de `prospect_labels` y `task_labels` no son un estado, son una
 * IDENTIDAD que el usuario eligió a mano en un `<input type="color">`
 * (`views/prospectos_etiquetas.php`, modal de etiquetas en `views/tareas.php`).
 * Forzarlas al tono semántico más parecido borraría esa elección: si alguien
 * pintó "Alta prioridad" de rojo y "Inversión" de morado, las dos acabarían
 * del mismo tono.
 *
 * Esta primitiva conserva el color pero lo confina a la marca más pequeña —el
 * punto, igual que la variante `dot` de arriba— y nunca lo escribe como
 * `background-color`/`color` sueltos: sólo fija una ÚNICA propiedad CSS
 * personalizada (`--ui-label-dot-color`), ya validada, en un atributo `style`.
 * Es el mismo mecanismo que ya usa `--profile-collection-color` en
 * `views/prospectos.php` y `--core-pines-assignment-picker-item-color` en
 * `assets/js/core-pines.js`: la clase de Tailwind es un LITERAL fijo (por eso
 * la extracción de Tailwind 4 la encuentra) y sólo el VALOR de la variable
 * llega en tiempo de ejecución, nunca la propiedad CSS completa.
 */

/**
 * Valida un color hexadecimal de 6 dígitos que llega de datos
 * (`prospect_labels.color`, `task_labels.color`, un formulario de usuario).
 * Cualquier otra cosa —vacío, `null`, HTML, un valor corrupto— cae al color
 * por defecto. El resultado sólo puede ser `#` + 6 hex, así que es seguro
 * para interpolar en un atributo `style`.
 */
if (!function_exists('ui_label_color')) {
    function ui_label_color(?string $color, string $default = '#3B82F6'): string
    {
        $safeDefault = preg_match('/^#[0-9A-Fa-f]{6}$/', $default) === 1 ? strtoupper($default) : '#3B82F6';
        $candidate = strtoupper(trim((string) $color));
        return preg_match('/^#[0-9A-F]{6}$/', $candidate) === 1 ? $candidate : $safeDefault;
    }
}

/**
 * Clases de una insignia de identidad. El color vive SOLO en el punto, vía
 * la propiedad personalizada `--ui-label-dot-color`; el texto es casi negro,
 * igual que `ui_badge_classes(..., 'dot', ...)`. El anillo fijo del punto (una
 * utilidad `shadow` arbitraria) no depende del color de la etiqueta: sin él,
 * un color de usuario pálido (amarillo claro, blanco) desaparece sobre el
 * fondo claro del panel o de la fila.
 *
 * OJO al documentar esta función: no escribas aquí una utilidad Tailwind
 * completa entre backticks con corchetes truncados (p. ej. una elipsis
 * dentro de `[...]`). El extractor de Tailwind 4 lee TEXTO, no PHP: una
 * clase de ejemplo mal cerrada en un comentario se cuela en `compiled.css`
 * como una regla real e inválida, y jsdom deja de poder parsear la hoja
 * entera (así se rompió `tests/ui_badge_render_test.js` la primera vez que
 * se escribió esta primitiva).
 */
if (!function_exists('ui_label_dot_classes')) {
    function ui_label_dot_classes(string $size = 'sm'): string
    {
        $base = "inline-flex items-center font-medium whitespace-nowrap text-[var(--ds-semantic-content-primary,#101828)]"
            . " before:content-[''] before:inline-block before:shrink-0 before:rounded-full"
            . " before:bg-[var(--ui-label-dot-color,var(--ds-semantic-content-secondary,#98A2B3))]"
            . " before:shadow-[0_0_0_1px_rgba(15,23,42,0.18)]";
        $dotSizes = [
            'xs' => 'gap-1 text-[10px] before:w-1 before:h-1',
            'sm' => 'gap-1.5 text-[11px] before:w-1.5 before:h-1.5',
            'md' => 'gap-1.5 text-xs before:w-1.5 before:h-1.5',
            'lg' => 'gap-2 text-sm before:w-2 before:h-2',
        ];
        $sz = $dotSizes[$size] ?? $dotSizes['sm'];
        return "{$base} {$sz}";
    }
}

/**
 * Atributo `style` de una insignia de identidad: fija ÚNICAMENTE la
 * propiedad CSS personalizada que `ui_label_dot_classes()` consume. Nunca
 * `background-color` ni `color` sueltos, y el valor siempre pasa por
 * `ui_label_color()` antes de llegar aquí.
 */
if (!function_exists('ui_label_dot_style')) {
    function ui_label_dot_style(?string $color, string $default = '#3B82F6'): string
    {
        return '--ui-label-dot-color:' . ui_label_color($color, $default) . ';';
    }
}

/**
 * Renderiza una insignia de identidad completa: para los sitios de sólo
 * lectura (listas, tarjetas kanban, vista de detalle). Los sitios
 * interactivos (filtro/quitar en `views/prospectos.php`) componen la clase y
 * el estilo a mano porque necesitan un `<button>` con atributos `data-*`.
 */
if (!function_exists('ui_render_label_dot')) {
    function ui_render_label_dot(string $label, ?string $color, string $size = 'sm', string $default = '#3B82F6'): string
    {
        $classes = ui_label_dot_classes($size);
        $style = s(ui_label_dot_style($color, $default));
        $escapedLabel = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
        return "<span class=\"{$classes}\" style=\"{$style}\">{$escapedLabel}</span>";
    }
}

/**
 * ---------------------------------------------------------------------------
 * PRIMITIVA ÚNICA DE BOTÓN
 * ---------------------------------------------------------------------------
 *
 * QUÉ ARREGLA. `ui_badge_classes()` llevaba tiempo resolviendo insignias, pero
 * el BOTÓN no tenía equivalente: cada vista reescribía la cadena entera. Medido
 * con `rg` sobre `views/`, `src/`, `mounts/` y `router.php` antes de este lote:
 * 1.167 etiquetas `<button` en el núcleo y 108 elementos pintados como acción
 * primaria a mano (101 `<button>`, 3 `<a>` y 4 `<span>` que no son botones),
 * repartidos en 35 ficheros y escritos con 74 cadenas distintas. Las alturas
 * resultantes iban de 31 a 46 píxeles.
 *
 * FORMA. Sigue la de `ui_badge_classes()`: una tabla de variantes, una tabla de
 * tamaños, todo LITERAL, y lo desconocido cae a algo seguro sin romper.
 *
 * POR QUÉ LAS CLASES SON LITERALES. Tailwind 4 extrae leyendo el TEXTO del
 * fichero (`assets/css/src/app.css` declara `@source "../../../*.php"`, que
 * incluye este archivo). Una clase compuesta por interpolación
 * —`bg-[{$token}]`— no se genera nunca y el botón se queda sin piel SIN NINGÚN
 * error visible. `tests/ui_button_primitive_contract_test.php` compara la
 * salida contra `assets/css/compiled.css` justo para cazar eso.
 *
 * POR QUÉ EL COLOR SALE DE `component.button.*` Y NO DE `bg-tertiary`. Los
 * tokens de botón existen en `src/Themes/ThemeSchema.php` y Theme V2 ya los
 * emitía: `assets/css/theme-runtime-v2.css` reescribía `.bg-tertiary` dentro de
 * `#main-content` con `!important` para forzarlos. Consumirlos directamente
 * quita ese rodeo y hace que el botón se pinte igual dentro y fuera de
 * `#main-content`.
 *
 * POR QUÉ EL FALLBACK ES DOBLE. `--ds-*` sólo se emite cuando Theme V2 está
 * activo (`admin.php` únicamente llama a `compileThemeCss()` si
 * `$theme_v2_active`). En un tema legacy, o en una página pública sin tema, el
 * primer `var()` no resuelve; el segundo escalón —`--color-tertiary` y
 * compañía, que PHP sí escribe siempre— conserva EXACTAMENTE el color que
 * pintaba `bg-tertiary` antes del lote. El literal hexadecimal final es el
 * valor por defecto de `ThemeSchema` y sólo se ve donde no hay ninguna de las
 * dos capas.
 *
 * OJO al documentar esta función: no escribas en un comentario una utilidad de
 * Tailwind con los corchetes mal cerrados. El extractor lee texto, no PHP, y
 * una clase de ejemplo rota acaba en `compiled.css` como regla inválida.
 */

/**
 * ESCALA DE ALTURA. Dos tamaños, no cinco.
 *
 * `md` = 40 px porque 40 px es la altura de control del CRM y no una elección
 * nueva: `component.input.height`, `component.button.secondary.height` y
 * `component.button.danger.height` valen `40px` en `ThemeSchema`, y era también
 * la altura que `assets/css/core-pines.css` declaraba para CoreAction antes de
 * que éste delegara la piel aquí. Un botón `md` junto a un campo queda a ras.
 *
 * `sm` = 32 px es la fila densa: el botón que vive DENTRO de una tarjeta, una
 * fila o una barra de filtros, rodeado de tipografía micro (`label-mono`, 9–10
 * px). Es también la altura que ya tenían de hecho esos botones (`px-3 py-2`
 * con `label-mono` mide ~32 px), así que la fila no se mueve.
 *
 * Los mapas de tamaño se devuelven en píxeles para que la prueba de render
 * pueda comprobar la altura DECLARADA sin volver a escribirla.
 *
 * @return array<string, int>
 */
if (!function_exists('ui_button_heights')) {
    function ui_button_heights(): array
    {
        return ['sm' => 32, 'md' => 40];
    }
}

/**
 * Normaliza un tamaño. Cualquier cosa que no esté en la escala cae a `md`,
 * que es el tamaño por defecto del botón de página.
 */
if (!function_exists('ui_button_size')) {
    function ui_button_size(string $size): string
    {
        $size = strtolower(trim($size));
        return isset(ui_button_heights()[$size]) ? $size : 'md';
    }
}

/**
 * PIEL DE CADA VARIANTE.
 *
 * Las cuatro variantes son las que ya declara el contrato CoreAction
 * (`views/partials/core_action.php`, `PROMPTS/arquitectura/CONTRATO_CORE_FORM.md`):
 * `primary`, `secondary`, `danger` y `ghost`. No se inventa ninguna: las cuatro
 * existen en el marcado y las cuatro tienen tokens en `ThemeSchema`.
 *
 * ESTE LOTE MIGRA SÓLO `primary`. Las otras tres se publican aquí porque
 * comparten la misma tabla de tokens y porque la segunda fase no debe tener que
 * cambiar la firma ni la guarda para usarlas; que estén escritas no significa
 * que estén adoptadas.
 *
 * @return array<string, string>
 */
if (!function_exists('ui_button_variant_classes')) {
    function ui_button_variant_classes(): array
    {
        return [
            'primary' => 'bg-[var(--ds-component-button-primary-background,var(--color-tertiary,#FF6A00))]'
                . ' text-[var(--ds-component-button-primary-content,#FFFFFF)]'
                . ' border-[var(--ds-component-button-primary-border,var(--color-tertiary,#FF6A00))]'
                . ' shadow-ds-xs'
                . ' hover:bg-[var(--ds-component-button-primary-backgroundhover,var(--color-primary,#17191C))]'
                . ' hover:border-[var(--ds-component-button-primary-backgroundhover,var(--color-primary,#17191C))]',
            'secondary' => 'bg-[var(--ds-component-button-secondary-background,var(--color-surface,#FFFFFF))]'
                . ' text-[var(--ds-component-button-secondary-content,var(--color-primary,#17191C))]'
                . ' border-[var(--ds-component-button-secondary-border,var(--ds-semantic-border-default,#E4E7EC))]'
                . ' hover:bg-[var(--ds-component-button-secondary-backgroundhover,var(--color-neutral,#F2F3F5))]'
                . ' hover:border-[var(--ds-semantic-action-primary,var(--color-tertiary,#FF6A00))]',
            'danger' => 'bg-[var(--ds-component-button-danger-background,var(--ds-semantic-action-destructive,#B42318))]'
                . ' text-[var(--ds-component-button-danger-content,#FFFFFF)]'
                . ' border-[var(--ds-component-button-danger-border,var(--ds-semantic-action-destructive,#B42318))]'
                . ' hover:brightness-110',
            'ghost' => 'bg-transparent'
                . ' text-[var(--ds-semantic-content-secondary,var(--color-secondary,#636870))]'
                . ' border-transparent'
                . ' hover:text-[var(--ds-semantic-content-primary,var(--color-primary,#17191C))]'
                . ' hover:bg-[var(--ds-semantic-surface-sunken,var(--color-neutral,#F2F3F5))]',
        ];
    }
}

/**
 * Normaliza una variante. Lo desconocido cae a `secondary`, igual que el
 * `soft` de la insignia: la caída tiene que ser la variante DISCRETA, porque
 * un valor mal escrito no debe convertir un botón cualquiera en la acción
 * principal de la pantalla.
 */
if (!function_exists('ui_button_variant')) {
    function ui_button_variant(string $variant): string
    {
        $variant = strtolower(trim($variant));
        return isset(ui_button_variant_classes()[$variant]) ? $variant : 'secondary';
    }
}

/**
 * CLASES DEL BOTÓN.
 *
 *   $variant  primary | secondary | danger | ghost   (desconocido => secondary)
 *   $size     md (40 px) | sm (32 px)                (desconocido => md)
 *   $iconOnly true convierte el botón en un cuadrado de la MISMA altura, para
 *             que un botón de icono quede a ras del botón de texto que tiene
 *             al lado en la misma barra.
 *
 * La geometría, la tipografía y el radio son literales; el color y el radio
 * salen de los tokens del tema. No se declara `type`, `element` ni ningún
 * atributo: esta función devuelve SÓLO la cadena de clases, para poder
 * migrar marcado existente sin tocar `hx-*`, `@click`, `data-*` ni `type`.
 *
 * POR QUÉ EL DISPLAY NO ES UNA UTILIDAD. La primera versión abría con la
 * utilidad de caja en línea flexible. Tenía un fallo silencioso: en el CSS
 * compilado esa utilidad se emite DESPUÉS de la que oculta, ambas con la misma
 * especificidad, así que un botón que se oculta por clase quedaba SIEMPRE
 * VISIBLE al adoptar la primitiva. La fase 2 dejó nueve botones fuera por eso.
 *
 * El arreglo es de cascada, no de orden: `ui-btn` es una clase de COMPONENTE,
 * declarada en `assets/css/src/app.css` dentro de `@layer components`. Las
 * utilidades de Tailwind viven en `@layer utilities`, que es una capa
 * posterior, y una capa posterior gana SIEMPRE a la anterior sin importar el
 * orden de emisión ni la especificidad. Resultado: cualquier utilidad de
 * display que el consumidor escriba —ocultar, ocultar sólo en móvil, mostrar
 * sólo a partir de cierto ancho— manda sobre el componente, que es justo la
 * semántica que se espera. Ninguna otra vía lo consigue sin romper algo:
 * redeclarar la clase que oculta al final del CSS rompe los pares
 * «oculto abajo, visible arriba», y subirle la especificidad con un `:not()`
 * rompe el caso contrario, «visible abajo, oculto arriba».
 *
 * `ui-btn` es además el MARCADOR legible del marcado adoptado: la guarda lo usa
 * para distinguir un botón que ya pasa por la primitiva de uno que todavía
 * lleva una piel escrita a mano.
 */
if (!function_exists('ui_button_classes')) {
    function ui_button_classes(string $variant = 'primary', string $size = 'md', bool $iconOnly = false): string
    {
        $variant = ui_button_variant($variant);
        $size = ui_button_size($size);

        $base = 'ui-btn items-center justify-center whitespace-nowrap border align-middle'
            . ' cursor-pointer select-none transition-all'
            . ' rounded-[var(--ds-component-button-primary-radius,6px)]'
            . ' focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40'
            . ' disabled:opacity-50 disabled:pointer-events-none';

        $sizeClasses = [
            'sm' => $iconOnly
                ? 'h-8 w-8 gap-1.5 label-mono text-[10px]'
                : 'h-8 px-3 gap-1.5 label-mono text-[10px]',
            'md' => $iconOnly
                ? 'h-10 w-10 gap-2 font-display text-sm font-bold uppercase tracking-tight'
                : 'h-10 px-4 gap-2 font-display text-sm font-bold uppercase tracking-tight',
        ];

        return $base . ' ' . $sizeClasses[$size] . ' ' . ui_button_variant_classes()[$variant];
    }
}

/**
 * PRIMITIVA DE SELECCIONADO.
 *
 * ---------------------------------------------------------------------------
 * QUÉ RESUELVE
 * ---------------------------------------------------------------------------
 * Antes de esta primitiva, cada pestaña, chip de filtro, control segmentado,
 * fila de navegación y tarjeta seleccionable del core decidía por su cuenta
 * qué aspecto tiene el hermano activo. Medido sobre el árbol: 87 sitios en
 * tres familias que no se parecen entre sí —57 resueltos por un ternario PHP,
 * 14 por un ternario de Alpine y 16 grupos de `classList` en JavaScript—.
 *
 * ---------------------------------------------------------------------------
 * POR QUÉ ESTA PRIMITIVA NO DEVUELVE LA PIEL, SINO UN GANCHO Y UN ATRIBUTO
 * ---------------------------------------------------------------------------
 * `ui_button_classes()` y `ui_badge_classes()` devuelven una cadena que se
 * imprime UNA vez. Aquí no sirve: el mismo elemento tiene que pasar de
 * inactivo a activo SIN recargar. Una función que devolviera la cadena activa
 * y la inactiva cubriría la familia del servidor y obligaría a exponer las dos
 * cadenas al cliente para Alpine y para JavaScript, que es exactamente la
 * trampa de la que salimos: dos pieles para lo mismo. `views/configuracion.php`
 * lo demostraba escribiendo la piel activa dos veces, en el ternario PHP y en
 * un `activeClasses` de JavaScript, con libertad para divergir.
 *
 * Así que el estado es un ATRIBUTO y la piel vive en `@layer components` de
 * `assets/css/src/app.css` seleccionando por ese atributo. El servidor lo
 * imprime, Alpine lo enlaza con `:aria-selected="..."` y el JavaScript lo
 * conmuta con `setAttribute`. Una sola piel, tres formas de accionarla.
 *
 * La vía del atributo además no se inventa aquí: `core-pines.css` ya pintaba
 * `.core-pines-tabs__trigger[aria-selected="true"]`, y `admin.php` y
 * `views/configuracion_facturacion.php` ya escribían `aria-selected` AL LADO
 * de las clases pintadas a mano. El atributo estaba; lo que sobraba eran las
 * clases.
 *
 * ---------------------------------------------------------------------------
 * LA LÍNEA VISUAL
 * ---------------------------------------------------------------------------
 * Gris por defecto, color sólo donde informa. El seleccionado se distingue por
 * CONTRASTE y PESO —superficie elevada o hundida, contenido primario, 600— y
 * el color de acción aparece únicamente como marca de posición: un filete
 * inferior en la pestaña, un filete izquierdo en la fila, el borde de la
 * tarjeta. Ningún relleno saturado.
 *
 * ---------------------------------------------------------------------------
 * CÓMO SE MIGRA
 * ---------------------------------------------------------------------------
 * Se retira el ternario ENTERO del atributo `class`, incluidas las utilidades
 * de color EN REPOSO de la rama inactiva: las utilidades viven en una capa
 * posterior y ganarían a la piel. Se conservan el relleno, el radio y la
 * tipografía, que son distintos en cada sitio y no son de esta primitiva.
 */

/**
 * FORMAS DE SELECCIONADO.
 *
 * Cinco, y las cinco salen del inventario, no de una simetría inventada:
 *
 *   tab      pestaña de una barra de pestañas; la marca es un filete inferior.
 *   chip     píldora de filtro; contraste de superficie y borde definido.
 *   segment  botón dentro de una pista hundida; el activo se eleva sobre ella.
 *   row      renglón de navegación a ancho completo; filete izquierdo.
 *   card     tarjeta seleccionable; el borde toma el color de acción.
 *   toggle   conmutador que ADEMÁS es un botón de `ui_button_classes()`: la
 *            piel sigue siendo la del botón —sus utilidades ganan a la capa de
 *            componente, y ése es el contrato— y esta forma sólo añade la
 *            marca de anillo interior que el botón no declara en reposo.
 *
 * @return array<string, string>
 */
if (!function_exists('ui_selectable_shapes')) {
    function ui_selectable_shapes(): array
    {
        return [
            'tab' => 'ui-selectable--tab',
            'chip' => 'ui-selectable--chip',
            'segment' => 'ui-selectable--segment',
            'row' => 'ui-selectable--row',
            'card' => 'ui-selectable--card',
            'toggle' => 'ui-selectable--toggle',
        ];
    }
}

/**
 * Normaliza una forma. Lo desconocido cae a `chip`, que es la forma más
 * neutra y la más frecuente del inventario: un valor mal escrito no debe
 * convertir un control cualquiera en la pestaña de una barra.
 */
if (!function_exists('ui_selectable_shape')) {
    function ui_selectable_shape(string $shape): string
    {
        $shape = strtolower(trim($shape));
        return isset(ui_selectable_shapes()[$shape]) ? $shape : 'chip';
    }
}

/**
 * GANCHO DE LA PIEL.
 *
 * Devuelve SÓLO las dos clases de componente. No declara relleno, radio,
 * tipografía, `type`, `hx-*` ni `@click`: se aplica a marcado existente sin
 * moverle la caja.
 *
 * Las clases se escriben LITERALES. No son utilidades de Tailwind —están
 * declaradas a mano en `assets/css/src/app.css`— pero la regla vale igual: una
 * clase compuesta por interpolación no se puede auditar con `rg` ni con la
 * guarda, y el control se quedaría sin piel sin ningún error visible.
 */
if (!function_exists('ui_selectable_classes')) {
    function ui_selectable_classes(string $shape = 'chip'): string
    {
        return 'ui-selectable ' . ui_selectable_shapes()[ui_selectable_shape($shape)];
    }
}

/**
 * ACCIONADORES DEL ESTADO.
 *
 * El atributo correcto depende del control, y por eso hay cuatro y no uno:
 *
 *   selected  `aria-selected`  pestaña (`role="tab"`) u opción de una lista.
 *   pressed   `aria-pressed`   conmutador de filtro: un botón que queda hundido.
 *   current   `aria-current`   "estás aquí" de navegación: un enlace a la vista
 *                              que ya se está viendo.
 *   data      `data-selected`  salida para el envoltorio que NO es un control y
 *                              al que ninguna ARIA le encaja.
 *
 * Emitir la ARIA equivocada es peor que no emitirla: `aria-selected` en un
 * botón suelto no es válido y un lector de pantalla no lo anuncia. La piel
 * acepta las cuatro formas, así que elegir la correcta no cuesta nada.
 *
 * @return array<string, string>
 */
if (!function_exists('ui_selected_attributes')) {
    function ui_selected_attributes(): array
    {
        return [
            'selected' => 'aria-selected',
            'pressed' => 'aria-pressed',
            'current' => 'aria-current',
            'data' => 'data-selected',
        ];
    }
}

/**
 * ATRIBUTO DE ESTADO, ya escapado y listo para pegar en la etiqueta.
 *
 *   ui_selected_attribute($mode === 'lista', 'selected')  =>  aria-selected="true"
 *
 * El atributo se emite SIEMPRE, también en falso. Es deliberado: el JavaScript
 * y Alpine conmutan un atributo que ya existe, y una prueba puede afirmar que
 * exactamente uno de los hermanos vale `true` sin tener que distinguir entre
 * «vale false» y «no está».
 *
 * `aria-current` es la excepción de valor, no de presencia: su forma verdadera
 * es un token —`page` por defecto, porque en este CRM el "estás aquí" siempre
 * apunta a una vista— y su forma falsa es el literal `false`, que es válido.
 */
if (!function_exists('ui_selected_attribute')) {
    function ui_selected_attribute(bool $selected, string $semantics = 'pressed', string $currentToken = 'page'): string
    {
        $map = ui_selected_attributes();
        $key = strtolower(trim($semantics));
        $name = $map[$key] ?? $map['pressed'];

        if ($name === 'aria-current') {
            $token = trim($currentToken);
            if (!in_array($token, ['page', 'step', 'location', 'date', 'time', 'true'], true)) {
                $token = 'page';
            }
            return 'aria-current="' . ($selected ? $token : 'false') . '"';
        }

        return $name . '="' . ($selected ? 'true' : 'false') . '"';
    }
}

/**
 * PRIMITIVA DEL CAMPO DE FORMULARIO.
 *
 * ---------------------------------------------------------------------------
 * QUÉ ARREGLA
 * ---------------------------------------------------------------------------
 * Es la última primitiva del core sin unificar y la que más se toca. Medido
 * sobre el árbol antes de escribir nada: 1.111 campos escritos a mano en 60
 * ficheros -398 de texto, 314 desplegables, 125 casillas, 86 áreas, 80
 * numéricos y el resto repartido entre color, fecha, correo, contraseña,
 * fichero, radio, url y búsqueda- contra 6 usos del partial declarativo
 * `views/partials/core_form_field.php`, todos en un solo fichero.
 *
 * El motivo es de FORMA, no de calidad, y está medido en esta misma serie:
 * `6a68f12` documentó por qué CoreAction tenía 15 usos y `ui_button_classes()`
 * 574. Una función que devuelve una cadena de clases se aplica a marcado que YA
 * existe; un partial declarativo exige reescribirlo. Con 1.111 campos, eso
 * explica los 6 usos.
 *
 * ---------------------------------------------------------------------------
 * POR QUÉ SEIS VARIANTES Y NO CIENTO SETENTA Y CINCO
 * ---------------------------------------------------------------------------
 * El censo encuentra 219 cadenas de clase distintas. No son 219 intenciones:
 * son divergencia. Las cinco más repetidas -que cubren 265 campos- dicen todas
 * lo mismo con distinto reparto: caja a ancho completo, borde de 1px, radio
 * medio, relleno pequeño y cuerpo 14. Lo que SÍ cambia de verdad es el TIPO DE
 * CONTROL, porque cambia la caja:
 *
 *   text      una línea: text, email, password, tel, url, search, number, date
 *   textarea  varias líneas: tres filas y crece con el contenido
 *   select    desplegable: la misma caja, con sitio para la flecha nativa
 *   choice    casilla y radio: no es una caja de texto, es una marca
 *   file      selector de fichero: la caja lleva dentro un botón del navegador
 *   color     muestra de color: la caja ES el color
 *
 * Y un eje de TAMAÑO de dos escalones, el mismo que la escala del botón:
 * `md` (40px) para formularios y modales, `sm` (32px) para filas de tabla,
 * barras de filtro y controles en línea.
 *
 * Seis por dos. Cualquier otra diferencia del censo -`px-3` frente a `px-4`,
 * `bg-neutral` frente a `bg-white`, con o sin `focus:border-tertiary`- no es
 * una intención distinta: es la misma repetida a mano con otro reparto.
 *
 * ---------------------------------------------------------------------------
 * QUÉ DEVUELVE Y QUÉ NO
 * ---------------------------------------------------------------------------
 * SÓLO la cadena de clases, como `ui_button_classes()`. No declara `type`,
 * `name`, `id`, `required`, `pattern`, `min`, `max`, `step`, `accept`,
 * `multiple`, `rows`, `hx-*`, `x-model`, `data-core-select` ni `data-*`: se
 * aplica a marcado existente sin tocarle un solo atributo, que es la única
 * forma de migrar 1.111 campos sin romper lo que envían.
 *
 * Las clases se escriben LITERALES. Una clase compuesta por interpolación no la
 * extrae Tailwind: el campo se queda sin piel, sin ningún error visible.
 *
 * El color sale de los tokens del tema con el escalón de respaldo de las
 * variables que PHP escribe siempre. Ni un matiz de la paleta de Tailwind.
 *
 * ---------------------------------------------------------------------------
 * LOS TRES DEFECTOS QUE ESTA PRIMITIVA CORRIGE
 * ---------------------------------------------------------------------------
 * 1. EL BORDE AZUL NO ERA FOCO, ERA PERMANENTE. Medido en Chromium sobre el
 *    modal real: el borde en reposo es #C7D1DE -1.54:1 contra la tarjeta
 *    blanca, por debajo del 3:1 que WCAG 1.4.11 exige al contorno de un
 *    componente-. Y al enfocar un `input` NO CAMBIABA: la rama de `input` de
 *    la regla de reposo de `theme-runtime-v2.css` lleva cinco
 *    `:not([type=...])` y gana en especificidad a su propia regla de
 *    `:focus-visible`, así que ese `border-color` -también `!important`- nunca
 *    llegaba a pintarse. En `select` sí cambiaba, porque su rama no lleva los
 *    `:not()`: el foco se veía en unos campos y en otros no. Medido campo a
 *    campo en el modal real. Ahora el reposo es
 *    `semantic.border.strong` (#6D7A91, 4.32:1) y el color aparece sólo al
 *    enfocar. El mecanismo está en `assets/css/src/app.css`.
 * 2. LA ALTURA. 46px medidos en los `input` y 44px en los `select`, por un
 *    relleno vertical de 12px. Con `py-2` quedan en los 40px de la escala.
 * 3. EL ÁREA DE DESCRIPCIÓN. 220px vacíos de alto mínimo. Tres filas y que
 *    crezca con el contenido.
 *
 * @return array<string, array<string, string>>
 */
if (!function_exists('ui_field_geometry')) {
    function ui_field_geometry(): array
    {
        return [
            // `node` NO es un escalon de densidad mas: es la geometria EXACTA
            // del constructor de disparadores -8 px por los cuatro lados, 12 px
            // de cuerpo, 38 px de alto-, que no coincide con ninguno de los dos
            // escalones. Existe para que esos 39 campos puedan adoptar la
            // primitiva SIN mover un lienzo que el usuario arrastra: lo unico
            // que cambia al migrarlos es de donde sale el color.
            'text' => ['md' => 'px-3 py-2 text-sm', 'sm' => 'px-2.5 py-1 text-xs', 'node' => 'px-2 py-2 text-xs'],
            'textarea' => ['md' => 'px-3 py-2 text-sm', 'sm' => 'px-2.5 py-1 text-xs', 'node' => 'px-2 py-2 text-xs'],
            // Reparto por lados, no `px`: el hueco de la flecha nativa es
            // sólo de la derecha y con `px-3 pr-8` el resultado dependeria del
            // orden de emisión de dos utilidades de la misma propiedad.
            'select' => ['md' => 'pl-3 pr-8 py-2 text-sm', 'sm' => 'pl-2.5 pr-7 py-1 text-xs', 'node' => 'px-2 py-2 text-xs'],
            // El botón que el navegador mete dentro ya trae su propia caja.
            'file' => ['md' => 'px-3 py-1.5 text-sm', 'sm' => 'px-2.5 py-1 text-xs', 'node' => 'px-2 py-1.5 text-xs'],
            // La caja ES el color: el relleno es el marco que lo separa del borde.
            'color' => ['md' => 'p-1', 'sm' => 'p-0.5', 'node' => 'p-0.5'],
            // Ni caja ni ancho completo: una marca de 18px que no se encoge.
            'choice' => ['md' => 'size-[18px]', 'sm' => 'size-4', 'node' => 'size-4'],
        ];
    }
}

/**
 * Normaliza una variante. Lo desconocido cae a `text`, que es la caja más
 * neutra y la más frecuente del censo: un valor mal escrito no debe convertir
 * un campo cualquiera en una casilla ni en una muestra de color.
 */
if (!function_exists('ui_field_variant')) {
    function ui_field_variant(string $variant): string
    {
        $variant = strtolower(trim($variant));
        return isset(ui_field_geometry()[$variant]) ? $variant : 'text';
    }
}

/**
 * Normaliza un tamaño. Dos escalones, como el botón. Lo desconocido cae a
 * `md`, que es el del formulario.
 */
if (!function_exists('ui_field_size')) {
    function ui_field_size(string $size): string
    {
        $size = strtolower(trim($size));
        return in_array($size, ['sm', 'node'], true) ? $size : 'md';
    }
}

/**
 * Normaliza el EJE DE ANCHO.
 *
 * ---------------------------------------------------------------------------
 * POR QUE EXISTE, Y POR QUE NO ES UNA VARIANTE MAS
 * ---------------------------------------------------------------------------
 * La primitiva nacio con `w-full` cosido a la caja porque el piloto -el modal
 * de nueva tarea- es una rejilla de campos a ancho completo y ahí era cierto
 * para los 19. Al migrar el resto del censo deja de serlo, y esto es medido
 * sobre los 1.093 campos escritos a mano que faltan:
 *
 *     w-full ....................... 719
 *     otro ancho (`w-24`, `flex-1`)   45
 *     sin ancho, casilla o radio ... 117
 *     sin ancho, el resto .......... 212
 *
 * 257 de los campos con caja NO son de ancho completo: son los controles en
 * línea de una fila de tabla o de una barra de filtros, donde el ancho lo
 * decide el contenido o el contenedor flexible. Migrarlos con `w-full` no es
 * unificar la piel, es cambiarles la maqueta -y `w-full` GANA a `w-24` en el
 * CSS compilado, así que añadir el ancho original al lado no lo arregla: el
 * orden lo decide Tailwind, no el atributo-.
 *
 * Por eso el ancho es un EJE y no una séptima variante: no cambia la forma del
 * control -un `select` en línea sigue siendo un `select`- y multiplicar seis
 * variantes por dos anchos daría doce nombres para seis cajas.
 *
 *   block  (por defecto)  `w-full`, el campo de formulario
 *   auto                  sin utilidad de ancho: lo decide el contenido o el
 *                         contenedor, y el autor añade el suyo sin competir
 *
 * `block` es el valor por defecto A PROPÓSITO: así las llamadas ya escritas
 * devuelven exactamente la misma cadena que antes de existir este eje.
 */
if (!function_exists('ui_field_width')) {
    function ui_field_width(string $width): string
    {
        $width = strtolower(trim($width));
        return $width === 'auto' ? 'auto' : 'block';
    }
}

/**
 * Normaliza el EJE DE FAMILIA.
 *
 * ---------------------------------------------------------------------------
 * POR QUE EXISTE, Y ES EL MISMO MOTIVO QUE EL EJE DE ANCHO
 * ---------------------------------------------------------------------------
 * La primitiva emite `font-sans` siempre. `8607b9a` retiro `.label-mono` de 27
 * campos que NO querian monoespaciada, y al medir aparecio el reverso exacto:
 *
 *     18 campos escriben `font-mono` AL LADO de la primitiva y NO la reciben.
 *
 * MEDIDO sobre `assets/css/compiled.css`: `.font-mono` se emite en la posicion
 * 155.984 y `.font-sans` en la 156.046. La primitiva gana por ORDEN DE EMISION,
 * no por el atributo, exactamente como `w-full` ganaba a `w-24`. Los 18 son
 * mapas de campos JSON, reglas de transformacion, secretos de firma, IBAN,
 * NIF, el HTML de un correo, el HTML de incrustacion de un formulario, el flujo
 * de n8n y la URL del tenant del QR: piden cifras de ancho fijo CON MOTIVO, y
 * llevan sin tenerlas desde que se migraron. Es INTENCION INERTE -el consumidor
 * declaro algo legitimo y la primitiva se lo comio en silencio-, que es la cara
 * simetrica de la adopcion falsa que persigue esta serie.
 *
 * `5c152d3` resolvio el ancho con un EJE y no con un parche en el marcado,
 * porque un parche al lado NO PUEDE GANAR. Aqui pasa lo mismo, asi que se
 * sigue el precedente: la familia la declara quien llama, y la EMITE la
 * primitiva. Anadir `font-mono` al lado no vale; retirar `font-sans` de la
 * primitiva tampoco, porque entonces la familia de un `input` la decidiria la
 * hoja del navegador o la que herede el contenedor, que es cambiar un decisor
 * ajeno por otro.
 *
 *   body  (por defecto)  `font-sans` -> `--font-body`, la tipografia de cuerpo
 *   mono                 `font-mono` -> `--font-label`, la unica familia de
 *                        ancho fijo del tema
 *
 * ---------------------------------------------------------------------------
 * POR QUE `--font-label` NO ES REUTILIZAR LA ETIQUETA POR COMODIDAD
 * ---------------------------------------------------------------------------
 * El tema declara DOS familias: `typography.body` (IBM Plex Sans) y
 * `typography.label` (IBM Plex Mono). No hay una tercera, y la clave de
 * tipografia monoespaciada de `app.css` esta definida COMO el token de
 * etiqueta, asi que la monoespaciada del proyecto ya ES esa; no hay nada mas
 * que elegir.
 *
 * (Ese nombre de clave NO se escribe aqui a proposito: Tailwind 4 barre este
 * fichero como fuente y nombrar una clave de `@theme` en un comentario le hace
 * emitir la variable en `@layer theme`. MEDIDO: la primera version de este
 * texto engordo `compiled.css` en 51 bytes de CSS muerto.)
 *
 * Lo que hace de `.label-mono` un DIALECTO DE ETIQUETA no es la familia: son
 * las otras tres propiedades que declara -0,72 rem de cuerpo, 0,08 em de
 * interletraje y VERSALITAS-. La utilidad `font-mono` no trae ninguna de las
 * tres. Un campo con este eje se queda en el cuerpo de su escalon, con
 * interletraje normal y sin transformar: recibe las cifras de ancho fijo y NO
 * la piel de la etiqueta. Eso es lo que un IBAN o un token quieren.
 *
 * `body` es el valor por defecto A PROPOSITO: las llamadas ya escritas
 * devuelven la MISMA cadena byte a byte que antes de existir el eje, como se
 * exigio en el de ancho.
 */
if (!function_exists('ui_field_family')) {
    function ui_field_family(string $family): string
    {
        $family = strtolower(trim($family));
        return $family === 'mono' ? 'mono' : 'body';
    }
}

/**
 * CLASES DEL CAMPO.
 *
 *   $variant  text | textarea | select | choice | file | color  (=> text)
 *   $size     md (40px) | sm (32px)                             (=> md)
 *
 * `ui-field` es además el MARCADOR legible del marcado adoptado: la guarda lo
 * usa para distinguir un campo que ya pasa por la primitiva de uno que todavía
 * lleva su piel escrita a mano, y `core-pines.css` lo usa para APARTAR la piel
 * heredada -`:not(.ui-field)`- sin borrarla, porque `modules/` sigue con ella.
 */
if (!function_exists('ui_field_classes')) {
    function ui_field_classes(
        string $variant = 'text',
        string $size = 'md',
        string $width = 'block',
        string $family = 'body'
    ): string {
        $variant = ui_field_variant($variant);
        $size = ui_field_size($size);
        $width = ui_field_width($width);
        $family = ui_field_family($family);

        /*
         * `ui-field--mono` NO PINTA NADA: es el MARCADOR de que la familia la
         * decidio la primitiva. Sin el, `font-mono` en el atributo `class`
         * significa dos cosas opuestas -la que emite la primitiva y la que un
         * autor escribio al lado y la primitiva se come-, y una medida hecha
         * en el navegador no las puede distinguir: las dos se leen igual en el
         * marcado y solo una llega a la pantalla. Con el marcador,
         * `ui_field_view_stylesheet_geometry_render_test.js` separa RECONOCIDA
         * de IGNORADA, que es justo lo que dejo pasar 18 campos.
         */
        $base = 'ui-field' . ($size === 'sm' ? ' ui-field--sm' : ($size === 'node' ? ' ui-field--node' : ''))
            . ($family === 'mono' ? ' ui-field--mono font-mono' : ' font-sans')
            . ' transition-colors focus-visible:outline-hidden'
            . ' disabled:cursor-not-allowed disabled:opacity-60';

        // Casilla y radio no comparten la caja: se pintan con `accent-color`,
        // que es lo único que colorea un control nativo sin quitarle la marca.
        if ($variant === 'choice') {
            return $base . ' ui-field--choice shrink-0 cursor-pointer'
                . ' accent-[var(--ds-semantic-action-primary,var(--color-tertiary,#2F63D9))]'
                . ' ' . ui_field_geometry()['choice'][$size];
        }

        $box = ($width === 'auto' ? '' : 'w-full ')
            . 'border rounded-[var(--ds-component-input-radius,6px)]'
            . ' bg-[var(--ds-component-input-background,var(--color-surface,#FFFFFF))]'
            . ' text-[var(--ds-component-input-content,var(--color-primary,#17191C))]'
            . ' border-[var(--ds-component-input-border,var(--ds-semantic-border-strong,#6D7A91))]'
            . ' placeholder:text-[var(--ds-component-input-placeholder,var(--color-secondary,#636870))]';

        $extras = [
            'text' => '',
            // Tres filas las pone `rows` en el marcado; `field-sizing-content`
            // hace que crezca a partir de ahí, y `resize-y` deja el tirador.
            'textarea' => ' ui-field--area resize-y field-sizing-content',
            'select' => ' cursor-pointer',
            'file' => ' file:mr-3 file:h-7 file:cursor-pointer file:rounded-md file:border-0'
                . ' file:bg-[var(--ds-semantic-action-secondary,var(--color-neutral,#F2F3F5))]'
                . ' file:px-3 file:text-xs file:font-semibold'
                . ' file:text-[var(--ds-semantic-content-primary,var(--color-primary,#17191C))]',
            'color' => ' cursor-pointer',
        ];

        return $base . ' ' . $box . ' ' . ui_field_geometry()[$variant][$size] . $extras[$variant];
    }
}

/**
 * DENSIDAD DEL BLOQUE DE CAMPO: LA ETIQUETA.
 *
 * ---------------------------------------------------------------------------
 * POR QUE ESTA AQUI Y NO EN EL BARRIDO DE MAYUSCULAS
 * ---------------------------------------------------------------------------
 * El barrido de mayusculas es otro lote y el usuario lo separo expresamente.
 * Esto no es aquel barrido: es la ETIQUETA QUE EMITE EL BLOQUE DE CAMPO, la
 * pieza que acompana a `ui_field_classes()` en el mismo trozo de marcado y que
 * `views/partials/core_form_field.php` ya escribe por su cuenta. Sin ella la
 * primitiva unifica la caja y deja fuera lo que la caja lleva encima.
 *
 * ---------------------------------------------------------------------------
 * QUE SE MIDIO, Y POR QUE EL CUERPO SUBE MIENTRAS EL BLOQUE BAJA
 * ---------------------------------------------------------------------------
 * Medido en Chromium sobre el modal real de nueva tarea, etiqueta a etiqueta:
 *
 *     hoy      10 px de cuerpo, 15 px de linea, peso 400, `mb-2` (8 px)
 *              => el bloque de la etiqueta ocupa 23 px
 *     ahora    12 px de cuerpo, 16 px de linea, peso 600, `mb-1` (4 px)
 *              => el bloque de la etiqueta ocupa 20 px
 *
 * La etiqueta se lee MEJOR -dos puntos mas de cuerpo y peso semibold, que es
 * lo que el reporte pedia- y a la vez el bloque pierde 3 px. Sobre las diez
 * filas con etiqueta del modal son 26 px medidos.
 *
 * `normal-case` y `tracking-normal` van EXPLICITOS. No son ruido: el marcado
 * que se migra trae `uppercase` y `tracking-*` sueltos en el mismo atributo, y
 * sin neutralizarlos la etiqueta migrada seguiria en versalitas segun el orden
 * de emision de las utilidades.
 *
 * `mb-1` VIAJA EN LA CLASE a proposito. La separacion etiqueta->campo es parte
 * del bloque, y en el marcado escrito a mano no hay ningun contenedor donde
 * declararla: son 1.093 campos cuyo unico punto comun es el atributo `class` de
 * su etiqueta. El envoltorio declarativo -que SI tiene contenedor- apaga su
 * propia rejilla con `ui-field-block`, para que las dos separaciones no se
 * sumen.
 */
if (!function_exists('ui_field_label_classes')) {
    function ui_field_label_classes(string $size = 'md'): string
    {
        $size = ui_field_size($size);

        $base = 'ui-field-label block font-sans font-semibold normal-case tracking-normal'
            . ' text-[var(--ds-semantic-content-primary,var(--color-primary,#17191C))]';

        return $size === 'sm'
            ? $base . ' mb-0.5 text-[11px] leading-4'
            : $base . ' mb-1 text-xs leading-4';
    }
}

/**
 * DENSIDAD DEL BLOQUE DE CAMPO: LA NOTA DE AYUDA.
 *
 * Medido en el mismo modal: la nota va hoy a 12 px de cuerpo, 16 px de linea y
 * `mt-2` (8 px). A 11 px de cuerpo, 15 px de linea y `mt-1` son 6 px menos por
 * fila con nota. Es el menor de los tres ajustes de densidad de este lote y se
 * declara como tal: en el modal de tarea solo hay dos notas, y las dos caen en
 * la misma fila de la rejilla.
 *
 * El color sale del token de contenido secundario: la nota es apoyo, no
 * contenido principal, y bajarla de contraste es lo unico que la distingue de
 * la etiqueta sin recurrir a otro cuerpo mas pequeno todavia.
 */
if (!function_exists('ui_field_help_classes')) {
    function ui_field_help_classes(string $size = 'md'): string
    {
        $size = ui_field_size($size);

        $base = 'ui-field-help font-sans text-[11px] leading-[15px]'
            . ' text-[var(--ds-semantic-content-secondary,var(--color-secondary,#636870))]';

        return $size === 'sm' ? $base . ' mt-0.5' : $base . ' mt-1';
    }
}

/**
 * Devuelve la ruta base web de la instalación (incluye subcarpeta si existe).
 */
function app_base_path(): string
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if ($script === '') {
        $cached = '';
        return $cached;
    }

    // Los entry points físicos dentro del proyecto comparten la misma base
    // web, aunque estén bajo actions/, api/ o modules/. Resolver el sufijo
    // relativo evita mantener una lista manual de superficies.
    $scriptFilename = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $appRoot = realpath(__DIR__);
    if ($scriptFilename !== false && $appRoot !== false) {
        $normalizedFilename = str_replace('\\', '/', $scriptFilename);
        $normalizedRoot = rtrim(str_replace('\\', '/', $appRoot), '/');
        if (str_starts_with($normalizedFilename, $normalizedRoot . '/')) {
            $relativeEntrypoint = substr($normalizedFilename, strlen($normalizedRoot) + 1);
            $urlSuffix = '/' . ltrim($relativeEntrypoint, '/');
            if ($urlSuffix !== '/' && str_ends_with($script, $urlSuffix)) {
                $script = substr($script, 0, -strlen($urlSuffix));
            }
        }
    }

    $patterns = [
        '#/(?:LOGIN|PORTAL|ADMIN|RECUPERAR|RESET|login|portal|admin|recuperar|reset)/index\.php$#i',
        '#/(?:index|login|portal|admin|forgot_password|reset_password|invite_accept|install|logout|portal_logout|portal_impersonate|router|elfinder_host|public_whiteboard|public_peluqueria|payments_webhook|payments_checkout|theme_preview|privacy)\.php$#i',
    ];
    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $script, $match) === 1) {
            $suffix = (string) ($match[0] ?? '');
            if ($suffix !== '' && str_ends_with($script, $suffix)) {
                $script = substr($script, 0, -strlen($suffix));
                break;
            }
        }
    }

    // Soporta render directo de endpoints públicos de módulos:
    // /{base}/modules/{slug}/public/{file}.php  => base = /{base}
    if (preg_match('#^(.*)/modules/[^/]+/public/[^/]+\.php$#i', $script, $m) === 1) {
        $script = (string) ($m[1] ?? '');
    }

    // Soporta dispatchers públicos generados por el core:
    // /{base}/{alias...}/index.php (con marcador .nex_public_alias) => base = /{base}
    // Usamos DOCUMENT_ROOT + SCRIPT_NAME porque en algunos hostings SCRIPT_FILENAME viene resuelto por symlink.
    $scriptDirUrl = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '')));
    $scriptBase = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $docRoot = rtrim(str_replace('\\', '/', (string) ($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
    if ($scriptBase === 'index.php' && $docRoot !== '') {
        $dirCandidate = $docRoot . ($scriptDirUrl === '/' ? '' : $scriptDirUrl);
        $markerFile = rtrim($dirCandidate, '/') . '/.nex_public_alias';
        if (is_file($markerFile)) {
            $suffix = ($scriptDirUrl === '/' ? '' : $scriptDirUrl) . '/index.php';
            if ($suffix !== '' && str_ends_with($script, $suffix)) {
                $script = substr($script, 0, -strlen($suffix));
            }
        }
    }

    $script = rtrim($script, '/');
    $cached = $script === '/' ? '' : $script;
    return $cached;
}

/**
 * Construye una ruta interna absoluta (sin dominio) desde la base de la app.
 */
function app_path(string $path = ''): string
{
    $base = app_base_path();
    $suffix = trim($path, '/');
    if ($suffix === '') {
        return $base !== '' ? $base . '/' : '/';
    }

    if ($base === '') {
        return '/' . $suffix;
    }

    return $base . '/' . $suffix;
}

/**
 * Token de invalidación de caché para un asset concreto.
 *
 * Dueño único del versionado de assets del CRM. Combina la identidad de
 * compilación (`APP_VERSION`, que sólo avanza al reconstruir la imagen) con el
 * `mtime` del fichero servido, de forma que editar un CSS/JS en un entorno vivo
 * invalide sólo la URL de ese fichero y al instante, sin reconstruir ni tocar
 * `.env`. En Docker los `mtime` proceden de la imagen, así que el valor es
 * estable durante todo el despliegue.
 *
 * Reglas:
 * - `ASSET_VERSION` en el entorno manda tal cual y no se le añade `mtime`: es
 *   el escape previsto para despliegues con CDN.
 * - Sin `ASSET_VERSION`, devuelve `<APP_VERSION>.<mtime>` si el fichero existe,
 *   es legible y queda dentro de la raíz del proyecto.
 * - En cualquier otro caso (asset generado, ruta remota, `..` fuera de la raíz o
 *   `stat` fallido) degrada a `<APP_VERSION>` sin emitir warnings.
 * - Con `$path` vacío devuelve la identidad de compilación global, que es lo que
 *   consume `window.CRM_ASSET_VERSION` y, a través de ella, el Service Worker.
 *
 * El `stat` se cachea en memoria por ruta dentro de la misma petición.
 */
function app_asset_build_token(string $path = ''): string
{
    static $deployVersion = null;
    static $assetVersionOverride = null;
    static $tokenCache = [];

    if ($deployVersion === null) {
        $override = function_exists('app_env') ? (string) app_env('ASSET_VERSION', '') : '';
        $assetVersionOverride = (string) preg_replace('/[^A-Za-z0-9._-]/', '', $override);
        if ($assetVersionOverride !== '') {
            $deployVersion = $assetVersionOverride;
        } else {
            $appVersion = defined('APP_VERSION') ? (string) APP_VERSION : '';
            $deployVersion = (string) preg_replace('/[^A-Za-z0-9._-]/', '', $appVersion);
            if ($deployVersion === '') {
                $deployVersion = (string) @filemtime(__FILE__);
            }
        }
    }

    // El override de entorno tiene prioridad y se emite sin sufijo de fichero.
    if ($assetVersionOverride !== '') {
        return $assetVersionOverride;
    }

    // El path puede llegar con query o fragmento previos; sólo interesa el fichero.
    $relative = $path;
    $cut = strcspn($relative, '?#');
    if ($cut < strlen($relative)) {
        $relative = substr($relative, 0, $cut);
    }
    $relative = trim($relative);
    if ($relative === '' || str_contains($relative, '://') || str_starts_with($relative, '//')) {
        return $deployVersion;
    }

    if (array_key_exists($relative, $tokenCache)) {
        return $tokenCache[$relative];
    }

    $tokenCache[$relative] = $deployVersion;

    $root = realpath(__DIR__);
    if ($root === false) {
        return $tokenCache[$relative];
    }

    // Resolver contra la raíz del proyecto y descartar lo que escape de ella.
    $candidate = @realpath($root . DIRECTORY_SEPARATOR . ltrim(str_replace('\\', '/', $relative), '/'));
    if ($candidate === false || !str_starts_with($candidate, rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
        return $tokenCache[$relative];
    }
    if (!is_file($candidate)) {
        return $tokenCache[$relative];
    }

    $mtime = @filemtime($candidate);
    if ($mtime === false || $mtime <= 0) {
        return $tokenCache[$relative];
    }

    $tokenCache[$relative] = $deployVersion . '.' . $mtime;

    return $tokenCache[$relative];
}

/**
 * URL interna de un asset con su parámetro de invalidación de caché.
 *
 * Conserva el contrato previo de `admin.php`: ruta root-relative vía
 * `app_path()`, separador `?`/`&` según la query que ya traiga el path y
 * parámetro `build`. Nunca devuelve una URL sin `build`.
 */
function app_asset_url(string $path): string
{
    $separator = str_contains($path, '?') ? '&' : '?';

    return app_path($path . $separator . 'build=' . rawurlencode(app_asset_build_token($path)));
}

/**
 * Returns the tenant identity that may be displayed before authentication.
 *
 * The values are intentionally limited to the business data configured in the
 * general settings. This keeps login, public legal pages and future public
 * entry points aligned without exposing private tenant configuration.
 *
 * @return array{name:string,legal_name:string,tax_id:string,email:string,website:string,privacy_policy_url:string}
 */
function app_tenant_public_identity(PDO $pdo): array
{
    $identity = [
        'name' => defined('APP_NAME') && trim((string) APP_NAME) !== '' ? trim((string) APP_NAME) : 'NexGestión',
        'legal_name' => '',
        'tax_id' => '',
        'email' => '',
        'website' => '',
        'privacy_policy_url' => '',
    ];

    $keys = [
        'business_name',
        'business_legal_name',
        'business_tax_id',
        'business_email',
        'business_website',
        'business_privacy_policy_url',
    ];

    try {
        $placeholders = implode(', ', array_fill(0, count($keys), '?'));
        $stmt = $pdo->prepare("SELECT `key`, `value` FROM settings WHERE `key` IN ({$placeholders})");
        $stmt->execute($keys);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $key = (string) ($row['key'] ?? '');
            $value = trim((string) ($row['value'] ?? ''));
            $map = [
                'business_name' => 'name',
                'business_legal_name' => 'legal_name',
                'business_tax_id' => 'tax_id',
                'business_email' => 'email',
                'business_website' => 'website',
                'business_privacy_policy_url' => 'privacy_policy_url',
            ];
            if (isset($map[$key]) && $value !== '') {
                $identity[$map[$key]] = $value;
            }
        }
    } catch (Throwable $e) {
        // Public access must remain available while a tenant is being installed
        // or when an older database has not created the settings table yet.
    }

    if (!filter_var($identity['email'], FILTER_VALIDATE_EMAIL)) {
        $identity['email'] = '';
    }
    foreach (['website', 'privacy_policy_url'] as $urlKey) {
        $scheme = strtolower((string) parse_url($identity[$urlKey], PHP_URL_SCHEME));
        if (!filter_var($identity[$urlKey], FILTER_VALIDATE_URL) || !in_array($scheme, ['http', 'https'], true)) {
            $identity[$urlKey] = '';
        }
    }

    return $identity;
}

/**
 * Construye URL pública canónica para un alias (preferente /alias/, fallback router.php?public_alias=...).
 *
 * @param array<string, scalar|null> $params
 */
if (!function_exists('app_public_url')) {
    function app_public_url(string $aliasPath, array $params = []): string
    {
        $aliasPath = trim(strtolower($aliasPath), " \t\n\r\0\x0B/");
        if ($aliasPath === '') {
            return app_path('router.php');
        }

        $query = ['public_alias' => $aliasPath];
        foreach ($params as $k => $v) {
            if ($v === null) {
                continue;
            }
            $query[(string) $k] = (string) $v;
        }
        return app_path('router.php') . '?' . http_build_query($query);
    }
}

/**
 * Resuelve la base pública canónica del tenant actual.
 */
function app_public_base_url(?PDO $pdo = null): ?string
{
    static $cache = [];

    $cacheKey = $pdo instanceof PDO ? 'pdo:' . spl_object_id($pdo) : 'nopdo';
    if (array_key_exists($cacheKey, $cache)) {
        return $cache[$cacheKey];
    }

    // En procesos CLI no existe una request fiable. El dominio del tenant se
    // inyecta como APP_URL y debe gobernar enlaces operativos y correos.
    foreach (['CRM_PUBLIC_BASE_URL', 'APP_URL'] as $envKey) {
        $env = trim((string) (function_exists('app_env') ? app_env($envKey, '') : ''));
        if ($env !== '') {
            if (!str_starts_with(strtolower($env), 'http://') && !str_starts_with(strtolower($env), 'https://')) {
                $env = 'https://' . $env;
            }
            if (filter_var($env, FILTER_VALIDATE_URL)) {
                return $cache[$cacheKey] = rtrim($env, '/');
            }
        }
    }

    if ($pdo instanceof PDO) {
        // business_website es una web comercial, no necesariamente el CRM.
        // No debe usarse para CTA operativos ni restablecimientos de contraseña.
        foreach (['crm_public_base_url'] as $settingKey) {
            try {
                $stmt = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = :key LIMIT 1");
                $stmt->execute([':key' => $settingKey]);
                $value = trim((string) ($stmt->fetchColumn() ?: ''));
                if ($value === '') {
                    continue;
                }
                if (!str_starts_with(strtolower($value), 'http://') && !str_starts_with(strtolower($value), 'https://')) {
                    $value = 'https://' . $value;
                }
                if (filter_var($value, FILTER_VALIDATE_URL)) {
                    return $cache[$cacheKey] = rtrim($value, '/');
                }
            } catch (Throwable) {
                continue;
            }
        }
    }

    $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if ($host === '') {
        return $cache[$cacheKey] = null;
    }

    $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
    $scheme = ($https !== '' && $https !== 'off' && $https !== '0') ? 'https' : 'http';
    if ($https === '' && isset($_SERVER['REQUEST_SCHEME'])) {
        $requestScheme = strtolower(trim((string) $_SERVER['REQUEST_SCHEME']));
        if (in_array($requestScheme, ['http', 'https'], true)) {
            $scheme = $requestScheme;
        }
    }

    return $cache[$cacheKey] = $scheme . '://' . $host . rtrim(app_base_path(), '/');
}

/**
 * Convierte una ruta relativa de la app en URL absoluta pública.
 */
function app_absolute_url(string $path = '', ?PDO $pdo = null): string
{
    $path = trim($path);
    if ($path !== '' && preg_match('#^https?://#i', $path) === 1) {
        return $path;
    }

    $base = app_public_base_url($pdo);
    if ($base === null) {
        return $path !== '' ? app_path(ltrim($path, '/')) : app_path();
    }

    // La base canónica ya contiene cualquier subcarpeta de instalación. No
    // reutilizamos SCRIPT_NAME: en API/CLI puede ser /api/... o cron_entry.php.
    return rtrim($base, '/') . '/' . ltrim($path, '/');
}

/**
 * Devuelve la base pública del CRM para la superficie agentica.
 *
 * La API se publica bajo /api/v1, mientras que app_public_base_url() puede
 * devolver la raíz de la aplicación o una URL ya configurada con /api.
 * Normalizar aquí evita duplicar el prefijo y fuerza HTTPS en enlaces que un
 * agente externo puede reutilizar directamente.
 */
function app_agent_public_base_url(?PDO $pdo = null): ?string
{
    $base = function_exists('app_public_base_url') ? app_public_base_url($pdo) : null;
    $base = is_string($base) ? trim($base) : '';
    if ($base === '') {
        return null;
    }

    $base = rtrim($base, '/');
    $base = (string) preg_replace('#/api(?:/v1)?$#i', '', $base);
    $base = (string) preg_replace('#^http://#i', 'https://', $base);

    return rtrim($base, '/') !== '' ? rtrim($base, '/') : null;
}

/**
 * Base absoluta canónica para la API agentica.
 */
function app_agent_api_base_url(?PDO $pdo = null): ?string
{
    $base = app_agent_public_base_url($pdo);
    return $base !== null ? $base . '/api/v1' : null;
}

/**
 * Convierte una ruta del CRM en URL absoluta sin volver a concatenar /api.
 */
function app_agent_absolute_url(string $path = '', ?PDO $pdo = null): string
{
    $path = trim($path);
    if ($path !== '' && preg_match('#^https?://#i', $path) === 1) {
        return $path;
    }

    $base = app_agent_public_base_url($pdo);
    if ($base === null) {
        return $path;
    }

    return $base . '/' . ltrim($path, '/');
}

/**
 * Renderiza un componente o vista parcial
 */
function render($path, $data = []) {
    extract($data);
    include __DIR__ . "/views/{$path}.php";
}

/**
 * Redirección simple
 */
function redirect($url) {
    header("Location: $url");
    exit;
}

/**
 * Catálogo de avatares pregenerados para usuarios.
 *
 * @return array<int, array{key:string,style:string,seed:string,label:string}>
 */
function user_avatar_presets(): array
{
    return [
        ['key' => 'tech_circuit', 'style' => 'bottts-neutral', 'seed' => 'circuit', 'label' => 'Tech Circuit'],
        ['key' => 'tech_quantum', 'style' => 'bottts-neutral', 'seed' => 'quantum', 'label' => 'Tech Quantum'],
        ['key' => 'tech_vector', 'style' => 'bottts-neutral', 'seed' => 'vector', 'label' => 'Tech Vector'],
        ['key' => 'tech_matrix', 'style' => 'bottts-neutral', 'seed' => 'matrix', 'label' => 'Tech Matrix'],
        ['key' => 'tech_nexus', 'style' => 'bottts-neutral', 'seed' => 'nexus', 'label' => 'Tech Nexus'],
        ['key' => 'tech_orbit', 'style' => 'bottts-neutral', 'seed' => 'orbit', 'label' => 'Tech Orbit'],
        ['key' => 'dots_amber', 'style' => 'identicon', 'seed' => 'amber-dot', 'label' => 'Dots Amber'],
        ['key' => 'dots_azure', 'style' => 'identicon', 'seed' => 'azure-dot', 'label' => 'Dots Azure'],
        ['key' => 'dots_coral', 'style' => 'identicon', 'seed' => 'coral-dot', 'label' => 'Dots Coral'],
        ['key' => 'dots_emerald', 'style' => 'identicon', 'seed' => 'emerald-dot', 'label' => 'Dots Emerald'],
        ['key' => 'dots_lime', 'style' => 'identicon', 'seed' => 'lime-dot', 'label' => 'Dots Lime'],
        ['key' => 'dots_violet', 'style' => 'identicon', 'seed' => 'violet-dot', 'label' => 'Dots Violet'],
    ];
}

/**
 * Resuelve un avatar persistible del catálogo para un usuario.
 *
 * @return array{style:string,seed:string}
 */
function user_avatar_catalog_choice(?string $style, ?string $seed, ?string $fallbackSeed = null): array
{
    $presets = user_avatar_presets();
    $presetMap = [];
    foreach ($presets as $preset) {
        $presetStyle = strtolower(trim((string) ($preset['style'] ?? '')));
        $presetSeed = trim((string) ($preset['seed'] ?? ''));
        if ($presetStyle === '' || $presetSeed === '') {
            continue;
        }
        $presetMap[$presetStyle . '::' . $presetSeed] = [
            'style' => $presetStyle,
            'seed' => $presetSeed,
        ];
    }

    $style = strtolower(trim((string) $style));
    $seed = trim((string) $seed);
    if ($style !== '' && $seed !== '' && isset($presetMap[$style . '::' . $seed])) {
        return $presetMap[$style . '::' . $seed];
    }

    if ($presets === []) {
        return ['style' => 'identicon', 'seed' => 'default-user'];
    }

    $fallback = trim((string) $fallbackSeed);
    if ($fallback === '') {
        $fallback = 'default-user';
    }

    $index = abs((int) crc32(mb_strtolower($fallback, 'UTF-8'))) % count($presets);
    $selected = $presets[$index];

    return [
        'style' => strtolower(trim((string) ($selected['style'] ?? 'identicon'))),
        'seed' => trim((string) ($selected['seed'] ?? 'default-user')),
    ];
}

/**
 * Devuelve la instancia única de cache (PSR-16).
 * Usa Redis si CACHE_DRIVER=redis y está disponible, o FileCache como fallback.
 */
function app_cache(): \Psr\SimpleCache\CacheInterface
{
    return \App\Cache\CacheManager::getInstance();
}

/**
 * Devuelve el logger Monolog del sistema.
 * Escribe en storage/logs/crm-YYYY-MM-DD.log
 * Uso: app_log()->info('Mensaje', ['contexto' => $valor]);
 */
function app_log(): \Monolog\Logger
{
    return \App\Log\Logger::getInstance();
}

/**
 * Devuelve un JobDispatcher listo para encolar jobs.
 * Uso: app_queue()->dispatch('App\\Jobs\\SendEmail', ['to' => 'a@b.com']);
 */
function app_queue(): \App\Queue\JobDispatcher
{
    global $pdo;
    return new \App\Queue\JobDispatcher($pdo);
}

/**
 * Renderizador de PDF. Wrapper sobre DomPDF.
 * Uso: app_pdf()->download($html, 'propuesta.pdf');
 */
function app_pdf(): \App\Pdf\PdfRenderer
{
    return new \App\Pdf\PdfRenderer();
}

/**
 * Contrato de entrega de notificaciones:
 * - in_app: campana y push web opcional. Es el comportamiento por defecto.
 * - urgent: además envía email transaccional directo al destinatario concreto.
 *
 * El toast es feedback efímero del cliente que ejecuta una acción y no se
 * persiste aquí. Los correos transaccionales ricos pueden seguir usando su
 * propio renderizador y deben indicar skip_email al crear la campana.
 *
 * @param int|null $userId  null = enviar a todos los usuarios conectados
 * @param string   $type    'info' | 'warning' | 'success' | 'error' (libre)
 * @param string   $message Texto corto visible en el badge/dropdown
 * @param string|null $href Enlace interno opcional (ej: 'router.php?view=clientes')
 */
function app_notify(?int $userId, string $type, string $message, ?string $href = null, array $meta = []): ?int
{
    global $pdo;
    $meta = app_notification_normalize_meta($meta);
    $idempotencyKey = trim((string) ($meta['idempotency_key'] ?? ''));
    try {
        $hasIdempotencyKey = app_notification_column_exists($pdo, 'idempotency_key');
        if ($idempotencyKey !== '' && $hasIdempotencyKey) {
            $existingStmt = $pdo->prepare('SELECT id FROM notifications WHERE idempotency_key = :idempotency_key LIMIT 1');
            $existingStmt->execute([':idempotency_key' => mb_substr($idempotencyKey, 0, 190, 'UTF-8')]);
            $existingId = (int) ($existingStmt->fetchColumn() ?: 0);
            if ($existingId > 0) {
                return $existingId;
            }
        }

        $columns = ['user_id', 'type', 'message', 'href'];
        $values = [':uid', ':type', ':message', ':href'];
        $params = [
            ':uid'     => $userId,
            ':type'    => $type,
            ':message' => mb_substr($message, 0, 255),
            ':href'    => $href,
        ];
        if ($idempotencyKey !== '' && $hasIdempotencyKey) {
            $columns[] = 'idempotency_key';
            $values[] = ':idempotency_key';
            $params[':idempotency_key'] = mb_substr($idempotencyKey, 0, 190, 'UTF-8');
        }
        $stmt = $pdo->prepare('INSERT INTO notifications (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $values) . ')');
        try {
            $stmt->execute($params);
        } catch (\Throwable $insertError) {
            // La clave única cubre carreras entre dos cron/requests.
            if ($idempotencyKey !== '' && $hasIdempotencyKey) {
                $existingStmt = $pdo->prepare('SELECT id FROM notifications WHERE idempotency_key = :idempotency_key LIMIT 1');
                $existingStmt->execute([':idempotency_key' => mb_substr($idempotencyKey, 0, 190, 'UTF-8')]);
                return (int) ($existingStmt->fetchColumn() ?: 0) ?: null;
            }
            throw $insertError;
        }
        $notificationId = (int) $pdo->lastInsertId();
        if ($notificationId > 0) {
            try {
                $entityRefs = app_notification_infer_entity_refs($href, $meta);
                if (!empty($entityRefs)) {
                    $linkStmt = $pdo->prepare("
                        INSERT INTO notification_entities (notification_id, entity_type, entity_id)
                        VALUES (:notification_id, :entity_type, :entity_id)
                    ");
                    foreach ($entityRefs as $entityRef) {
                        $entityType = strtolower(trim((string) ($entityRef['entity_type'] ?? '')));
                        $entityId = (int) ($entityRef['entity_id'] ?? 0);
                        if ($entityType === '' || $entityId <= 0) {
                            continue;
                        }
                        $linkStmt->execute([
                            ':notification_id' => $notificationId,
                            ':entity_type' => mb_substr($entityType, 0, 80),
                            ':entity_id' => $entityId,
                        ]);
                    }
                }
            } catch (\Throwable $e) {
                // noop
            }

            // Registro de entrega in_app para trazabilidad cross-canal.
            $pdo->prepare("
                INSERT INTO notification_deliveries (notification_id, channel, status, delivered_at, provider_message)
                VALUES (:notification_id, 'in_app', 'delivered', CURRENT_TIMESTAMP, :provider_message)
            ")->execute([
                ':notification_id' => $notificationId,
                ':provider_message' => isset($meta['source']) ? (string) $meta['source'] : null,
            ]);

            // El correo operativo se deriva de la notificación, no de cada
            // controlador. Así cualquier módulo (core o externo) que use
            // core_notify/app_notify conserva el mismo transporte SMTP
            // transaccional directo, sin depender de cron ni de workers.
            app_notification_send_email_delivery($pdo, $notificationId, $userId, $type, $message, $href, $meta);

            // Encola los canales push para usuarios concretos. Web y FCM son
            // independientes: el fallo de uno no interrumpe al otro.
            $skipPush = !empty($meta['skip_push']);
            if (!$skipPush && $userId !== null && $userId > 0 && function_exists('app_queue')) {
                try {
                    app_queue()->dispatch(\App\Jobs\SendWebPushNotificationJob::class, [
                        'notification_id' => $notificationId,
                    ], 0, 'default', 3, 'notification:' . $notificationId . ':web');
                    app_queue()->dispatch(\App\Jobs\SendFcmNotificationJob::class, [
                        'notification_id' => $notificationId,
                    ], 0, 'default', 3, 'notification:' . $notificationId . ':fcm');
                } catch (\Throwable $e) {
                    // noop
                }
            }
            return $notificationId;
        }
    } catch (\Throwable $e) {
        // No interrumpir el flujo principal si falla la notificación
    }
    return null;
}

/**
 * Indica si la instalación ya tiene el ciclo de vida de avisos recurrentes.
 * La comprobación permite que una actualización de código siga funcionando
 * durante el intervalo entre publicar PHP y aplicar la migración.
 */
function app_notification_attention_table_exists(PDO $pdo): bool
{
    static $cache = [];
    $cacheKey = spl_object_id($pdo);
    if (array_key_exists($cacheKey, $cache)) {
        return $cache[$cacheKey];
    }

    try {
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
            $stmt->execute([':name' => 'notification_attention']);
            return $cache[$cacheKey] = (bool) $stmt->fetchColumn();
        }
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'notification_attention'");
        $stmt->execute();
        return $cache[$cacheKey] = ((int) $stmt->fetchColumn()) > 0;
    } catch (\Throwable) {
        return $cache[$cacheKey] = false;
    }
}

/**
 * Emite un aviso recurrente una sola vez por asunto lógico y usuario.
 *
 * Leer el aviso no cambia el estado de la entidad: solo evita volver a
 * generar el mismo ruido. Una nueva revisión de fecha/actividad debe usar
 * una nueva attention_key.
 */
function app_notify_attention(
    ?int $userId,
    string $attentionKey,
    string $type,
    string $message,
    ?string $href = null,
    array $meta = []
): void {
    global $pdo;

    $attentionKey = trim($attentionKey);
    if ($attentionKey === '' || !app_notification_attention_table_exists($pdo)) {
        app_notify($userId, $type, $message, $href, $meta);
        return;
    }

    if ($userId === null || $userId <= 0) {
        // Un aviso global no tiene un usuario dueño para aplazarlo, pero sí
        // debe conservar una identidad estable y no repetirse en cada ciclo.
        $meta['idempotency_key'] = 'attention:broadcast:' . hash('sha256', $attentionKey);
        app_notify(null, $type, $message, $href, $meta);
        return;
    }

    $entityType = strtolower(trim((string) ($meta['attention_entity_type'] ?? $meta['entity_type'] ?? '')));
    $entityId = (int) ($meta['attention_entity_id'] ?? $meta['entity_id'] ?? 0);
    if ($entityType === '' || $entityId <= 0) {
        $meta['idempotency_key'] = 'attention:unscoped:' . hash('sha256', $attentionKey . '|' . $userId);
        app_notify($userId, $type, $message, $href, $meta);
        return;
    }

    try {
        app_notification_attention_resolve_stale($pdo, $userId, $entityType, $entityId, $attentionKey);

        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        $insertSql = $driver === 'sqlite'
            ? "INSERT OR IGNORE INTO notification_attention
                (user_id, attention_key, entity_type, entity_id, state)
               VALUES (:user_id, :attention_key, :entity_type, :entity_id, 'open')"
            : "INSERT IGNORE INTO notification_attention
                (user_id, attention_key, entity_type, entity_id, state)
               VALUES (:user_id, :attention_key, :entity_type, :entity_id, 'open')";
        $insert = $pdo->prepare($insertSql);
        $insert->execute([
            ':user_id' => $userId,
            ':attention_key' => mb_substr($attentionKey, 0, 190, 'UTF-8'),
            ':entity_type' => mb_substr($entityType, 0, 80, 'UTF-8'),
            ':entity_id' => $entityId,
        ]);

        $claim = $pdo->prepare("UPDATE notification_attention
            SET state = 'open',
                snoozed_until = NULL,
                last_notified_at = CURRENT_TIMESTAMP,
                resolved_at = NULL,
                revision = revision + 1,
                updated_at = CURRENT_TIMESTAMP
            WHERE user_id = :user_id
              AND attention_key = :attention_key
              AND state NOT IN ('resolved', 'ignored')
              AND (
                    (state = 'open' AND last_notified_at IS NULL)
                    OR (state = 'snoozed' AND snoozed_until IS NOT NULL AND snoozed_until <= CURRENT_TIMESTAMP)
                  )");
        $claim->execute([
            ':user_id' => $userId,
            ':attention_key' => mb_substr($attentionKey, 0, 190, 'UTF-8'),
        ]);
        if ($claim->rowCount() !== 1) {
            return;
        }

        $stateStmt = $pdo->prepare('SELECT id, revision FROM notification_attention WHERE user_id = :user_id AND attention_key = :attention_key LIMIT 1');
        $stateStmt->execute([
            ':user_id' => $userId,
            ':attention_key' => mb_substr($attentionKey, 0, 190, 'UTF-8'),
        ]);
        $state = $stateStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $attentionId = (int) ($state['id'] ?? 0);
        $revision = (int) ($state['revision'] ?? 0);
        if ($attentionId <= 0 || $revision <= 0) {
            return;
        }

        $deliveryMeta = $meta;
        $deliveryMeta['attention_key'] = $attentionKey;
        $deliveryMeta['idempotency_key'] = 'attention:' . hash('sha256', $userId . '|' . $attentionKey) . ':' . $revision;
        $notificationId = app_notify($userId, $type, $message, $href, $deliveryMeta);
        if ($notificationId === null || $notificationId <= 0) {
            $reset = $pdo->prepare("UPDATE notification_attention
                SET last_notified_at = NULL, state = 'open', updated_at = CURRENT_TIMESTAMP
                WHERE id = :id AND revision = :revision");
            $reset->execute([':id' => $attentionId, ':revision' => $revision]);
            return;
        }

        $update = $pdo->prepare('UPDATE notification_attention SET notification_id = :notification_id, updated_at = CURRENT_TIMESTAMP WHERE id = :id AND revision = :revision');
        $update->execute([
            ':notification_id' => $notificationId,
            ':id' => $attentionId,
            ':revision' => $revision,
        ]);
    } catch (\Throwable $e) {
        // El fallo de la atención no debe romper el cron ni el flujo original.
        error_log('[Notifications] No se pudo persistir el ciclo de atención: ' . $e->getMessage());
    }
}

function app_notification_attention_resolve_stale(PDO $pdo, int $userId, string $entityType, int $entityId, string $currentKey): void
{
    if ($userId <= 0 || $entityId <= 0 || $entityType === '' || $currentKey === '' || !app_notification_attention_table_exists($pdo)) {
        return;
    }
    try {
        $stmt = $pdo->prepare("SELECT notification_id FROM notification_attention
            WHERE user_id = :user_id
              AND entity_type = :entity_type
              AND entity_id = :entity_id
              AND attention_key <> :current_key
              AND state NOT IN ('resolved', 'ignored')");
        $stmt->execute([
            ':user_id' => $userId,
            ':entity_type' => $entityType,
            ':entity_id' => $entityId,
            ':current_key' => $currentKey,
        ]);
        $notificationIds = array_values(array_filter(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []), static fn (int $id): bool => $id > 0));
        $update = $pdo->prepare("UPDATE notification_attention
            SET state = 'resolved', resolved_at = CURRENT_TIMESTAMP, snoozed_until = NULL, updated_at = CURRENT_TIMESTAMP
            WHERE user_id = :user_id AND entity_type = :entity_type AND entity_id = :entity_id
              AND attention_key <> :current_key AND state NOT IN ('resolved', 'ignored')");
        $update->execute([
            ':user_id' => $userId,
            ':entity_type' => $entityType,
            ':entity_id' => $entityId,
            ':current_key' => $currentKey,
        ]);
        if ($notificationIds !== []) {
            $placeholders = implode(',', array_fill(0, count($notificationIds), '?'));
            $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id IN ({$placeholders})")->execute($notificationIds);
        }
    } catch (\Throwable) {
    }
}

function app_notification_attention_resolve_entity(PDO $pdo, string $entityType, int $entityId): void
{
    $entityType = app_notification_normalize_entity_type($entityType);
    if ($entityType === '' || $entityId <= 0) {
        return;
    }
    try {
        $notificationIds = [];
        try {
            $linked = $pdo->prepare('SELECT notification_id FROM notification_entities WHERE entity_type = :entity_type AND entity_id = :entity_id');
            $linked->execute([':entity_type' => $entityType, ':entity_id' => $entityId]);
            $notificationIds = array_map('intval', $linked->fetchAll(PDO::FETCH_COLUMN) ?: []);
        } catch (\Throwable) {
            $notificationIds = [];
        }
        if (app_notification_attention_table_exists($pdo)) {
            $stmt = $pdo->prepare('SELECT notification_id FROM notification_attention WHERE entity_type = :entity_type AND entity_id = :entity_id AND state NOT IN (\'resolved\', \'ignored\')');
            $stmt->execute([':entity_type' => $entityType, ':entity_id' => $entityId]);
            $notificationIds = array_merge($notificationIds, array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []));
            $pdo->prepare("UPDATE notification_attention
                SET state = 'resolved', resolved_at = CURRENT_TIMESTAMP, snoozed_until = NULL, updated_at = CURRENT_TIMESTAMP
                WHERE entity_type = :entity_type AND entity_id = :entity_id AND state NOT IN ('resolved', 'ignored')")->execute([
                ':entity_type' => $entityType,
                ':entity_id' => $entityId,
            ]);
        }
        $notificationIds = array_values(array_unique(array_filter($notificationIds, static fn (int $id): bool => $id > 0)));
        if ($notificationIds !== []) {
            $placeholders = implode(',', array_fill(0, count($notificationIds), '?'));
            $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id IN ({$placeholders})")->execute($notificationIds);
        }
    } catch (\Throwable) {
    }
}

function app_notification_attention_reopen_entity(PDO $pdo, string $entityType, int $entityId): void
{
    if ($entityType === '' || $entityId <= 0 || !app_notification_attention_table_exists($pdo)) {
        return;
    }
    try {
        $pdo->prepare("UPDATE notification_attention
            SET state = 'open', last_notified_at = NULL, snoozed_until = NULL, resolved_at = NULL, updated_at = CURRENT_TIMESTAMP
            WHERE entity_type = :entity_type AND entity_id = :entity_id AND state IN ('resolved', 'ignored')")->execute([
            ':entity_type' => $entityType,
            ':entity_id' => $entityId,
        ]);
    } catch (\Throwable) {
    }
}

function app_notification_attention_mark_read(PDO $pdo, int $userId, int $notificationId): void
{
    if ($userId <= 0 || $notificationId <= 0 || !app_notification_attention_table_exists($pdo)) {
        return;
    }
    try {
        $pdo->prepare("UPDATE notification_attention
            SET state = 'read', snoozed_until = NULL, updated_at = CURRENT_TIMESTAMP
            WHERE user_id = :user_id AND notification_id = :notification_id AND state NOT IN ('resolved', 'ignored')")->execute([
            ':user_id' => $userId,
            ':notification_id' => $notificationId,
        ]);
    } catch (\Throwable) {
    }
}

function app_notification_attention_mark_all_read(PDO $pdo, int $userId): void
{
    if ($userId <= 0 || !app_notification_attention_table_exists($pdo)) {
        return;
    }
    try {
        $pdo->prepare("UPDATE notification_attention
            SET state = 'read', snoozed_until = NULL, updated_at = CURRENT_TIMESTAMP
            WHERE user_id = :user_id AND state NOT IN ('resolved', 'ignored')
              AND notification_id IN (
                  SELECT id FROM notifications WHERE (user_id = :user_id_notifications OR user_id IS NULL) AND is_read = 1
              )")->execute([
            ':user_id' => $userId,
            ':user_id_notifications' => $userId,
        ]);
    } catch (\Throwable) {
    }
}

function app_notification_attention_snooze(PDO $pdo, int $userId, int $notificationId, string $until): bool
{
    if ($userId <= 0 || $notificationId <= 0 || !app_notification_attention_table_exists($pdo)) {
        return false;
    }
    try {
        $stmt = $pdo->prepare("UPDATE notification_attention
            SET state = 'snoozed', snoozed_until = :until, updated_at = CURRENT_TIMESTAMP
            WHERE user_id = :user_id AND notification_id = :notification_id AND state NOT IN ('resolved', 'ignored')");
        $stmt->execute([
            ':until' => $until,
            ':user_id' => $userId,
            ':notification_id' => $notificationId,
        ]);
        if ($stmt->rowCount() !== 1) {
            return false;
        }
        $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = :notification_id AND (user_id = :user_id OR user_id IS NULL)')->execute([
            ':notification_id' => $notificationId,
            ':user_id' => $userId,
        ]);
        return true;
    } catch (\Throwable) {
        return false;
    }
}

function app_notification_column_exists(PDO $pdo, string $column): bool
{
    static $cache = [];
    $column = strtolower(trim($column));
    if ($column === '') {
        return false;
    }
    if (array_key_exists($column, $cache)) {
        return $cache[$column];
    }
    try {
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $stmt = $pdo->query('PRAGMA table_info(notifications)');
            foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
                if (strtolower((string) ($row['name'] ?? '')) === $column) {
                    return $cache[$column] = true;
                }
            }
            return $cache[$column] = false;
        }
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = \'notifications\' AND column_name = :column_name');
        $stmt->execute([':column_name' => $column]);
        return $cache[$column] = ((int) $stmt->fetchColumn()) > 0;
    } catch (\Throwable) {
        return $cache[$column] = false;
    }
}

/**
 * Envía email inmediato solo para eventos declarados explícitamente como urgentes.
 */
function app_notification_send_email_delivery(PDO $pdo, int $notificationId, ?int $userId, string $type, string $message, ?string $href, array $meta = []): void
{
    if ($notificationId <= 0 || $userId === null || $userId <= 0 || !app_notification_delivery_includes_email($meta)) {
        return;
    }

    $deliveryId = 0;
    try {
        $source = trim((string) ($meta['source'] ?? 'core_notify'));
        $recipientStmt = $pdo->prepare('SELECT name, email FROM users WHERE id = :id LIMIT 1');
        $recipientStmt->execute([':id' => $userId]);
        $recipient = $recipientStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $toEmail = strtolower(trim((string) ($recipient['email'] ?? '')));
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            app_notification_record_email_delivery($pdo, $notificationId, 'failed', $source, 'El destinatario no tiene un email válido.');
            return;
        }

        require_once __DIR__ . '/src/Mail/smtp_mailer.php';
        require_once __DIR__ . '/src/Mail/system_mail_template.php';
        $deliveryId = app_notification_record_email_delivery($pdo, $notificationId, 'sending', $source);
        if ($deliveryId <= 0) {
            return;
        }
        if (!smtp_mailer_is_available($pdo)) {
            app_notification_update_email_delivery($pdo, $deliveryId, 'failed', 'SMTP no disponible o incompleto.');
            return;
        }

        $absoluteHref = trim((string) $href) !== '' ? app_absolute_url((string) $href, $pdo) : app_absolute_url('', $pdo);
        $title = mb_substr(trim($message), 0, 180, 'UTF-8');
        if ($title === '') {
            $title = 'Nueva notificación del CRM';
        }
        $appName = defined('APP_NAME') ? (string) APP_NAME : 'CRM';
        $summaryRows = app_notification_email_summary_rows($meta);
        $detail = app_notification_email_detail($meta);
        $detailLabel = app_notification_email_detail_label($meta);
        $textLines = [$title];
        foreach ($summaryRows as $row) {
            $textLines[] = (string) $row['label'] . ': ' . (string) $row['value'];
        }
        if ($detail !== '') {
            $textLines[] = '';
            $textLines[] = $detailLabel . ':';
            $textLines[] = $detail;
        }
        $textLines[] = '';
        $textLines[] = 'Abrir en el CRM: ' . $absoluteHref;
        $textBody = implode("\n", $textLines);
        $sections = $detail === '' ? [] : [[
            'title' => $detailLabel,
            'content_html' => '<div style="white-space:pre-wrap;">' . system_mail_escape($detail) . '</div>',
        ]];
        $htmlBody = system_mail_render($pdo, [
            'eyebrow' => 'Notificación CRM',
            'title' => $title,
            'lead' => 'Tienes una actualización operativa pendiente de revisar.',
            'accent' => $type === 'warning' || $type === 'error' ? '#dc2626' : '#2563eb',
            'accent_soft' => $type === 'warning' || $type === 'error' ? '#fef2f2' : '#eff6ff',
            'cta_label' => 'Abrir en el CRM',
            'cta_url' => $absoluteHref,
            'summary_rows' => $summaryRows,
            'sections' => $sections,
            'badges' => $source !== '' ? [$source] : [],
            'footer_text' => 'Esta notificación se ha generado automáticamente por una actividad del CRM.',
        ]);
        $sent = smtp_mailer_transactional_send(
            $pdo,
            $toEmail,
            '[' . $appName . '] ' . $title,
            $textBody,
            $htmlBody,
            trim((string) ($recipient['name'] ?? '')) ?: null,
            [
                'notification_delivery_id' => $deliveryId,
                'headers' => [
                    'X-NEXGestion-Notification-ID' => (string) $notificationId,
                    'X-NEXGestion-Notification-Source' => mb_substr($source, 0, 120, 'UTF-8'),
                ],
            ]
        );
        if (($sent['ok'] ?? false) !== true) {
            app_notification_update_email_delivery($pdo, $deliveryId, 'failed', (string) ($sent['error'] ?? 'No se pudo enviar el correo.'));
        } else {
            app_notification_update_email_delivery($pdo, $deliveryId, 'accepted', (string) ($sent['message_id'] ?? 'SMTP aceptó el mensaje.'));
        }
    } catch (Throwable $e) {
        if ($deliveryId > 0) {
            try {
                app_notification_update_email_delivery($pdo, $deliveryId, 'failed', $e->getMessage());
            } catch (Throwable) {
                // Conserva el error original en el log aunque falle la traza.
            }
        }
        try {
            if (function_exists('app_log')) {
                app_log()->warning('No se pudo enviar el email de una notificación.', [
                    'notification_id' => $notificationId,
                    'user_id' => $userId,
                    'error' => $e->getMessage(),
                ]);
            }
        } catch (Throwable) {
            // La notificación in-app no debe fallar por el canal email.
        }
    }
}

/**
 * Normaliza el contexto visual de una notificación urgente para que todos los
 * emisores puedan aportar datos útiles sin inyectar HTML en el correo.
 *
 * @return array<int, array{label:string,value:string}>
 */
function app_notification_email_summary_rows(array $meta): array
{
    $rows = is_array($meta['email_summary_rows'] ?? null) ? $meta['email_summary_rows'] : [];
    $normalized = [];
    foreach ($rows as $row) {
        if (!is_array($row) || count($normalized) >= 6) {
            continue;
        }
        $label = mb_substr(trim((string) ($row['label'] ?? '')), 0, 80, 'UTF-8');
        $value = mb_substr(trim((string) ($row['value'] ?? '')), 0, 300, 'UTF-8');
        if ($label !== '' && $value !== '') {
            $normalized[] = ['label' => $label, 'value' => $value];
        }
    }
    return $normalized;
}

function app_notification_email_detail(array $meta): string
{
    return mb_substr(trim((string) ($meta['email_detail'] ?? '')), 0, 1600, 'UTF-8');
}

function app_notification_email_detail_label(array $meta): string
{
    $label = mb_substr(trim((string) ($meta['email_detail_label'] ?? 'Detalle')), 0, 80, 'UTF-8');
    return $label !== '' ? $label : 'Detalle';
}

function app_notification_record_email_delivery(PDO $pdo, int $notificationId, string $status, string $source, ?string $providerMessage = null): int
{
    $stmt = $pdo->prepare("
        INSERT INTO notification_deliveries (notification_id, channel, status, provider_message)
        VALUES (:notification_id, 'email', :status, :provider_message)
    ");
    $stmt->execute([
        ':notification_id' => $notificationId,
        ':status' => $status,
        ':provider_message' => mb_substr($providerMessage ?? $source, 0, 255, 'UTF-8'),
    ]);
    return (int) $pdo->lastInsertId();
}

function app_notification_update_email_delivery(PDO $pdo, int $deliveryId, string $status, string $providerMessage): void
{
    if ($deliveryId <= 0) {
        return;
    }
    $deliveredAt = $status === 'accepted' ? ', delivered_at = CURRENT_TIMESTAMP' : '';
    $stmt = $pdo->prepare("UPDATE notification_deliveries SET status = :status{$deliveredAt}, provider_message = :message WHERE id = :id");
    $stmt->execute([
        ':status' => $status,
        ':message' => mb_substr($providerMessage, 0, 255, 'UTF-8'),
        ':id' => $deliveryId,
    ]);
}

function app_notification_normalize_meta(array $meta): array
{
    $delivery = strtolower(trim((string) ($meta['delivery'] ?? 'in_app')));
    if (!in_array($delivery, ['in_app', 'urgent'], true)) {
        $delivery = 'in_app';
    }
    if (!empty($meta['skip_email'])) {
        $delivery = 'in_app';
    }
    $meta['delivery'] = $delivery;
    return $meta;
}

function app_notification_delivery_includes_email(array $meta): bool
{
    $meta = app_notification_normalize_meta($meta);
    return $meta['delivery'] === 'urgent';
}

function app_notification_normalize_entity_type(string $entityType): string
{
    $entityType = strtolower(trim($entityType));
    $aliases = [
        'cliente' => 'client',
        'clientes' => 'client',
        'client' => 'client',
        'prospecto' => 'prospect',
        'prospectos' => 'prospect',
        'prospect' => 'prospect',
        'lead' => 'prospect',
        'leads' => 'prospect',
        'budget' => 'budget',
        'presupuesto' => 'budget',
        'presupuestos' => 'budget',
        'proposal' => 'proposal',
        'propuesta' => 'proposal',
        'propuestas' => 'proposal',
        'invoice' => 'invoice',
        'factura' => 'invoice',
        'facturas' => 'invoice',
        'ticket' => 'ticket',
        'tickets' => 'ticket',
        'task' => 'task',
        'tarea' => 'task',
        'tareas' => 'task',
        'note' => 'note',
        'nota' => 'note',
        'notas' => 'note',
        'event' => 'calendar_event',
        'calendar_event' => 'calendar_event',
        'calendar' => 'calendar_event',
    ];
    return $aliases[$entityType] ?? $entityType;
}

function app_notification_extract_query_param(string $href, string $key): int
{
    $query = parse_url($href, PHP_URL_QUERY);
    if (!is_string($query) || $query === '') {
        return 0;
    }
    parse_str($query, $params);
    return (int) ($params[$key] ?? 0);
}

function app_notification_infer_entity_refs(?string $href, array $meta = []): array
{
    $refs = [];
    $pushRef = static function (array &$bucket, string $entityType, int $entityId): void {
        $entityType = app_notification_normalize_entity_type($entityType);
        if ($entityType === '' || $entityId <= 0) {
            return;
        }
        $bucket[$entityType . ':' . $entityId] = [
            'entity_type' => $entityType,
            'entity_id' => $entityId,
        ];
    };

    if (isset($meta['entity_type'], $meta['entity_id'])) {
        $pushRef($refs, (string) $meta['entity_type'], (int) $meta['entity_id']);
    }
    if (isset($meta['entities']) && is_array($meta['entities'])) {
        foreach ($meta['entities'] as $candidate) {
            if (!is_array($candidate)) {
                continue;
            }
            $pushRef($refs, (string) ($candidate['entity_type'] ?? ''), (int) ($candidate['entity_id'] ?? 0));
        }
    }

    foreach ([
        'client_id' => 'client',
        'prospect_id' => 'prospect',
        'lead_id' => 'prospect',
        'budget_id' => 'budget',
        'proposal_id' => 'proposal',
        'invoice_id' => 'invoice',
        'ticket_id' => 'ticket',
        'task_id' => 'task',
        'note_id' => 'note',
        'event_id' => 'calendar_event',
    ] as $metaKey => $entityType) {
        $pushRef($refs, $entityType, (int) ($meta[$metaKey] ?? 0));
    }

    $href = trim((string) $href);
    if ($href !== '') {
        if (str_contains($href, 'view=clientes')) {
            $pushRef($refs, 'client', app_notification_extract_query_param($href, 'id'));
        }
        if (str_contains($href, 'view=prospectos')) {
            $pushRef($refs, 'prospect', app_notification_extract_query_param($href, 'id'));
        }
        if (str_contains($href, 'view=propuestas_presupuestos')) {
            $budgetId = app_notification_extract_query_param($href, 'budget_id');
            if ($budgetId > 0) {
                $pushRef($refs, 'budget', $budgetId);
            }
            $proposalId = app_notification_extract_query_param($href, 'proposal_id');
            if ($proposalId > 0) {
                $pushRef($refs, 'proposal', $proposalId);
            }
        }
        if (str_contains($href, 'view=gestion')) {
            $invoiceId = app_notification_extract_query_param($href, 'invoice_id');
            if ($invoiceId <= 0) {
                $invoiceId = app_notification_extract_query_param($href, 'download_billing_draft');
            }
            if ($invoiceId > 0) {
                $pushRef($refs, 'invoice', $invoiceId);
            }
        }
        if (str_contains($href, 'view=tickets_view')) {
            $pushRef($refs, 'ticket', app_notification_extract_query_param($href, 'id'));
        }
        if (str_contains($href, 'view=tareas')) {
            $pushRef($refs, 'task', app_notification_extract_query_param($href, 'task_id'));
        }
        if (str_contains($href, 'view=notas')) {
            $noteId = app_notification_extract_query_param($href, 'note_id');
            if ($noteId <= 0) {
                $noteId = app_notification_extract_query_param($href, 'focus_note');
            }
            if ($noteId <= 0) {
                $noteId = app_notification_extract_query_param($href, 'editar');
            }
            $pushRef($refs, 'note', $noteId);
        }
        if (str_contains($href, 'view=calendario')) {
            $calendarAction = strtolower(trim((string) parse_url($href, PHP_URL_QUERY)));
            if (str_contains($calendarAction, 'action=preview_event')) {
                $pushRef($refs, 'calendar_event', app_notification_extract_query_param($href, 'id'));
            } elseif (str_contains($calendarAction, 'action=preview_task')) {
                $pushRef($refs, 'task', app_notification_extract_query_param($href, 'id'));
            } elseif (str_contains($calendarAction, 'action=preview_note')) {
                $pushRef($refs, 'note', app_notification_extract_query_param($href, 'id'));
            } elseif (str_contains($calendarAction, 'action=preview_ticket')) {
                $pushRef($refs, 'ticket', app_notification_extract_query_param($href, 'id'));
            } elseif (str_contains($calendarAction, 'action=preview_prospect')) {
                $pushRef($refs, 'prospect', app_notification_extract_query_param($href, 'id'));
            } elseif (str_contains($calendarAction, 'action=preview_client')) {
                $pushRef($refs, 'client', app_notification_extract_query_param($href, 'id'));
            }
        }
    }

    return array_values($refs);
}

/**
 * Alias semántico para notificaciones core.
 * Mantiene compatibilidad con la nomenclatura del roadmap.
 */
function core_notify(?int $userId, string $message, string $type = 'info', ?string $href = null, array $meta = []): void
{
    app_notify($userId, $type, $message, $href, $meta);
}

/**
 * Devuelve el servicio de búsqueda FULLTEXT (MySQL) / LIKE (SQLite).
 * Uso: app_search()->search('García López')
 */
function app_search(): \App\Search\SearchService
{
    global $pdo;
    return new \App\Search\SearchService($pdo, DB_DRIVER);
}

/**
 * Devuelve el dispatcher de webhooks salientes.
 * Uso: app_webhook()->fire('client.created', $rowData);
 */
function app_webhook(): \App\Webhook\WebhookDispatcher
{
    global $pdo;
    return new \App\Webhook\WebhookDispatcher($pdo);
}

/**
 * Servicio de automatización para módulos externos.
 * Permite crear notificaciones/tareas/notas/eventos de calendario con contrato unificado.
 */
function app_module_automation(): \App\Automation\ModuleAutomationService
{
    global $pdo;
    return new \App\Automation\ModuleAutomationService($pdo);
}

/**
 * Motor core de pagos (providers, ordenes, checkout y webhooks).
 */
function app_payments(): \App\Payments\PaymentEngine
{
    global $pdo;
    return new \App\Payments\PaymentEngine($pdo);
}

/**
 * Motor core de facturación fiscal VERI*FACTU.
 */
function app_verifactu(): \App\Billing\Verifactu\VerifactuService
{
    global $pdo;
    return new \App\Billing\Verifactu\VerifactuService($pdo);
}

/**
 * Vault de secretos para integraciones externas.
 * Uso: app_secret_vault()->put('apify', 'api_token', 'xxx', $userId);
 */
function app_secret_vault(): \App\Integration\SecretVault
{
    global $pdo;
    return new \App\Integration\SecretVault($pdo);
}

/**
 * Dispatcher de integraciones externas en cola.
 * Uso: app_integrations()->dispatchExternalCall('apify', 'dataset.sync', $url, [...]);
 */
function app_integrations(): \App\Integration\IntegrationDispatcher
{
    global $pdo;
    return new \App\Integration\IntegrationDispatcher($pdo);
}

/**
 * Rate limiter de integraciones externas por proveedor.
 */
function app_integration_rate_limiter(): \App\Integration\IntegrationRateLimiter
{
    global $pdo;
    return new \App\Integration\IntegrationRateLimiter(app_cache(), $pdo);
}

/**
 * Servicio de media library (core_media).
 */
function app_media(): \App\Media\MediaLibrary
{
    global $pdo;
    return new \App\Media\MediaLibrary($pdo, __DIR__);
}

/**
 * Directorio persistente para ficheros operativos de un módulo.
 *
 * El código de un módulo se puede sustituir durante una promoción ZIP o una
 * actualización del CRM; por eso nunca debe almacenar datos en su propia
 * carpeta. Los ficheros nuevos viven siempre en uploads/media/<modulo>/.
 *
 * @throws InvalidArgumentException si el slug o el área no son seguros.
 * @throws RuntimeException si no se puede preparar el directorio.
 */
function app_module_upload_dir(string $moduleSlug, string $area = 'files'): string
{
    $moduleSlug = strtolower(trim($moduleSlug));
    if (preg_match('/^[a-z][a-z0-9_]{1,79}$/', $moduleSlug) !== 1) {
        throw new InvalidArgumentException('Slug de módulo inválido para almacenamiento persistente.');
    }

    $segments = array_values(array_filter(explode('/', trim($area, '/')), static fn(string $segment): bool => $segment !== ''));
    foreach ($segments as $segment) {
        if (preg_match('/^[a-z0-9][a-z0-9_-]{0,79}$/i', $segment) !== 1) {
            throw new InvalidArgumentException('Área de almacenamiento de módulo inválida.');
        }
    }

    $directory = __DIR__ . '/uploads/media/' . $moduleSlug;
    if ($segments !== []) {
        $directory .= '/' . implode('/', $segments);
    }
    if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
        throw new RuntimeException('No se pudo preparar el almacenamiento persistente del módulo.');
    }

    return $directory;
}

/**
 * Ruta relativa pública para un área persistente de módulo.
 */
function app_module_upload_relative_dir(string $moduleSlug, string $area = 'files'): string
{
    app_module_upload_dir($moduleSlug, $area);
    $relative = 'uploads/media/' . strtolower(trim($moduleSlug));
    $area = trim($area, '/');
    return $area === '' ? $relative : $relative . '/' . $area;
}

/**
 * Motor de automatización operativa (eventos + señales por cron).
 */
function app_automation(): \App\Automation\AutomationEngine
{
    global $pdo;
    return new \App\Automation\AutomationEngine($pdo);
}

/**
 * Construye URL SVG de avatar usando DiceBear.
 */
function user_avatar_url(string $style, string $seed, int $size = 64): string
{
    $safeStyle = preg_replace('/[^a-z0-9\-]/i', '', strtolower($style)) ?? '';
    $safeSeed = trim($seed);
    if ($safeStyle === '' || $safeSeed === '') {
        $safeStyle = 'identicon';
        $safeSeed = 'default-user';
    }

    $encodedSeed = rawurlencode($safeSeed);
    $size = max(24, min(256, $size));

    return "https://api.dicebear.com/9.x/{$safeStyle}/svg?seed={$encodedSeed}&size={$size}";
}

/**
 * Devuelve estilo/seed válidos para un usuario aplicando fallback.
 *
 * @return array{style:string,seed:string}
 */
function user_avatar_choice(?string $style, ?string $seed, ?string $fallbackSeed = null): array
{
    $presetMap = [];
    foreach (user_avatar_presets() as $preset) {
        $presetMap[$preset['style'] . '::' . $preset['seed']] = true;
    }

    $style = strtolower(trim((string) $style));
    $seed = trim((string) $seed);
    if ($style !== '' && $seed !== '' && isset($presetMap[$style . '::' . $seed])) {
        return ['style' => $style, 'seed' => $seed];
    }

    $fallback = trim((string) $fallbackSeed);
    if ($fallback === '') {
        $fallback = 'default-user';
    }

    return ['style' => 'identicon', 'seed' => $fallback];
}

function app_csrf_token(): string
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $token = (string) ($_SESSION['_csrf_token'] ?? '');
    if ($token === '') {
        $token = bin2hex(random_bytes(32));
        $_SESSION['_csrf_token'] = $token;
    }
    return $token;
}

function app_csrf_validate(?string $token): bool
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $sessionToken = (string) ($_SESSION['_csrf_token'] ?? '');
    if ($sessionToken === '' || !is_string($token) || $token === '') {
        return false;
    }
    return hash_equals($sessionToken, $token);
}

function app_verify_same_origin_request(): bool
{
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if (!in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
        return true;
    }

    $httpHostRaw = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
    if ($httpHostRaw === '') {
        error_log('[csrf-origin] blocked: empty HTTP_HOST');
        return false;
    }
    $targetHost = strtolower((string) preg_replace('/:\d+$/', '', $httpHostRaw));
    if ($targetHost === '') {
        error_log('[csrf-origin] blocked: invalid targetHost from HTTP_HOST=' . $httpHostRaw);
        return false;
    }
    $targetPort = 0;
    if (preg_match('/:(\d+)$/', $httpHostRaw, $m) === 1) {
        $targetPort = (int) ($m[1] ?? 0);
    }
    if ($targetPort <= 0) {
        $targetPort = (int) ($_SERVER['SERVER_PORT'] ?? 0);
    }
    $trustedRaw = trim((string) app_env('APP_TRUSTED_ORIGINS', ''));
    $trustedOrigins = [];
    if ($trustedRaw !== '') {
        foreach (explode(',', $trustedRaw) as $item) {
            $v = strtolower(trim((string) $item));
            if ($v !== '') {
                $trustedOrigins[] = $v;
            }
        }
    }
    $trustedOrigins = array_values(array_unique($trustedOrigins));
    $isTrustedOrigin = static function (string $originValue) use ($trustedOrigins): bool {
        if ($originValue === '' || empty($trustedOrigins)) {
            return false;
        }
        $originNorm = strtolower(trim($originValue));
        $originHost = strtolower((string) parse_url($originNorm, PHP_URL_HOST));
        $originPort = (int) (parse_url($originNorm, PHP_URL_PORT) ?? 0);
        foreach ($trustedOrigins as $trusted) {
            if ($trusted === $originNorm) {
                return true;
            }
            $trustedHost = strtolower((string) preg_replace('/:\d+$/', '', $trusted));
            $trustedPort = 0;
            if (preg_match('/:(\d+)$/', $trusted, $m) === 1) {
                $trustedPort = (int) ($m[1] ?? 0);
            }
            if ($originHost !== '' && $trustedHost !== '' && $originHost === $trustedHost) {
                if ($trustedPort === 0 || $originPort === 0 || $trustedPort === $originPort) {
                    return true;
                }
            }
        }
        return false;
    };

    $origin = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
    if ($origin !== '') {
        if ($isTrustedOrigin($origin)) {
            $origin = '';
        }
    }
    if ($origin !== '') {
        $originHost = strtolower((string) parse_url($origin, PHP_URL_HOST));
        $originPort = (int) (parse_url($origin, PHP_URL_PORT) ?? 0);
        if ($originHost !== '' && $originHost !== $targetHost) {
            error_log('[csrf-origin] blocked: originHost mismatch origin=' . $originHost . ' target=' . $targetHost . ' hostRaw=' . $httpHostRaw);
            return false;
        }
        if ($originHost !== '' && $originPort > 0 && $targetPort > 0 && $originPort !== $targetPort) {
            error_log('[csrf-origin] blocked: originPort mismatch origin=' . $originPort . ' target=' . $targetPort . ' hostRaw=' . $httpHostRaw);
            return false;
        }
    }

    $referer = trim((string) ($_SERVER['HTTP_REFERER'] ?? ''));
    if ($origin === '' && $referer !== '' && $isTrustedOrigin($referer)) {
        $referer = '';
    }
    if ($origin === '' && $referer !== '') {
        $refererHost = strtolower((string) parse_url($referer, PHP_URL_HOST));
        $refererPort = (int) (parse_url($referer, PHP_URL_PORT) ?? 0);
        if ($refererHost !== '' && $refererHost !== $targetHost) {
            error_log('[csrf-origin] blocked: refererHost mismatch referer=' . $refererHost . ' target=' . $targetHost . ' hostRaw=' . $httpHostRaw);
            return false;
        }
        if ($refererHost !== '' && $refererPort > 0 && $targetPort > 0 && $refererPort !== $targetPort) {
            error_log('[csrf-origin] blocked: refererPort mismatch referer=' . $refererPort . ' target=' . $targetPort . ' hostRaw=' . $httpHostRaw);
            return false;
        }
    }

    $csrfHeader = trim((string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    $csrfPost = trim((string) ($_POST['_csrf'] ?? ''));
    if ($csrfHeader !== '' || $csrfPost !== '') {
        return app_csrf_validate($csrfHeader !== '' ? $csrfHeader : $csrfPost);
    }

    return true;
}

function app_require_same_origin_for_public_write(string $responseType = 'html'): void
{
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if (!in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
        return;
    }

    if (app_verify_same_origin_request()) {
        return;
    }

    http_response_code(403);
    if ($responseType === 'json') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Peticion rechazada (Same-Origin).'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if (function_exists('crm_error_render')) {
        crm_error_render(403, ['code' => 'same_origin_required']);
    }
    header('Content-Type: text/html; charset=utf-8');
    echo 'Peticion rechazada (Same-Origin).';
    exit;
}

function app_client_ip(): string
{
    $candidates = [
        (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''),
        (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''),
        (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
    ];
    foreach ($candidates as $raw) {
        $raw = trim($raw);
        if ($raw === '') {
            continue;
        }
        $ip = trim(explode(',', $raw)[0] ?? '');
        if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
    }
    return '';
}

function app_rate_limit_allow(string $bucketKey, int $maxRequests, int $windowSeconds): bool
{
    $maxRequests = max(1, $maxRequests);
    $windowSeconds = max(1, $windowSeconds);
    $cacheKey = 'rl:' . $bucketKey;
    $cache = app_cache();
    try {
        $current = $cache->get($cacheKey);
        $count = is_numeric($current) ? (int) $current : 0;
        $count++;
        $cache->set($cacheKey, $count, $windowSeconds);
        return $count <= $maxRequests;
    } catch (\Throwable $e) {
        return true;
    }
}

function app_secret_encrypt_string(string $plain): string
{
    $plain = (string) $plain;
    if ($plain === '') {
        return '';
    }
    if (!defined('APP_CRYPTO_KEY') || strlen((string) APP_CRYPTO_KEY) < 32) {
        return $plain;
    }
    $key = hash('sha256', (string) APP_CRYPTO_KEY, true);
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    if (!is_string($cipher) || $cipher === '') {
        return $plain;
    }
    return 'enc:v1:' . base64_encode($iv . $tag . $cipher);
}

function app_secret_decrypt_string(string $value): string
{
    $value = (string) $value;
    if ($value === '' || !str_starts_with($value, 'enc:v1:')) {
        return $value;
    }
    if (!defined('APP_CRYPTO_KEY') || strlen((string) APP_CRYPTO_KEY) < 32) {
        return '';
    }
    $raw = base64_decode(substr($value, 7), true);
    if (!is_string($raw) || strlen($raw) < 29) {
        return '';
    }
    $iv = substr($raw, 0, 12);
    $tag = substr($raw, 12, 16);
    $cipher = substr($raw, 28);
    $key = hash('sha256', (string) APP_CRYPTO_KEY, true);
    $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    return is_string($plain) ? $plain : '';
}
