<?php
/**
 * Acción declarativa CoreAction.
 *
 * Input: $coreAction según CONTRATO_CORE_FORM.md.
 *
 * ---------------------------------------------------------------------------
 * QUIÉN RESUELVE LA PIEL
 * ---------------------------------------------------------------------------
 * La PIEL la manda `ui_button_classes()` (`helpers.php`). CoreAction NO la
 * escribe: sólo traduce su vocabulario declarativo al de la primitiva y emite
 * la cadena que ésta devuelve.
 *
 * No son dos implementaciones de lo mismo, y por eso conviven:
 *
 *   - CoreAction aporta lo que una cadena de clases no puede aportar: lista
 *     blanca de elemento (`button`/`a`) y de `type`, bloqueo de `href` con
 *     esquema ejecutable, escapado de label y atributos, y composición de
 *     icono + etiqueta.
 *   - La primitiva aporta lo que un partial declarativo no puede aportar:
 *     aplicarse a marcado que YA existe, sin reescribirlo a forma declarativa.
 *     Son 574 llamadas frente a 15 includes de este partial.
 *
 * Lo que se duplicaba no era la fachada: era que cada una llevaba su propia
 * piel, en dos cascadas paralelas -las utilidades que Tailwind compila y una
 * hoja escrita a mano que Tailwind no lee-. Y ya habían divergido: `.core-action`
 * pintaba tipografía de cuerpo 14/600 mientras la primitiva pinta tipografía de
 * display en versalitas, y conservaba un escalón de 36 px que la escala de dos
 * alturas retiró.
 *
 * Las clases `core-action*` se conservan como GANCHO -nombre estable para
 * pruebas y para cualquier consumidor que quiera seleccionarlas-, no como piel:
 * sus reglas de color y geometría se vaciaron de `assets/css/core-pines.css`.
 *
 * ---------------------------------------------------------------------------
 * MAPA DE TAMAÑOS
 * ---------------------------------------------------------------------------
 * El vocabulario declarativo de CoreAction no cambia; su traducción es:
 *
 *   default → md (40 px)
 *   compact → sm (32 px)
 *   icon    → md (40 px) cuadrado, con la etiqueta sólo para lectores
 *
 * `compact` valía 36 px cuando CoreAction tenía piel propia. Ese escalón ya no
 * existe en la escala: la primitiva declara dos alturas, 40 y 32.
 */

(static function (array $action): void {
$escape = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$renderAttributes = static function (array $attributes) use ($escape): string {
    $html = '';
    foreach ($attributes as $name => $value) {
        $name = (string) $name;
        if (
            preg_match('/^[A-Za-z_:][A-Za-z0-9:._-]*$/', $name) !== 1
            || in_array(strtolower($name), ['class', 'style', 'href', 'type'], true)
            || $value === false
            || $value === null
        ) {
            continue;
        }
        $html .= ' ' . $escape($name);
        if ($value !== true) {
            $html .= '="' . $escape($value) . '"';
        }
    }
    return $html;
};

$element = ($action['element'] ?? 'button') === 'a' ? 'a' : 'button';
$variantCandidate = (string) ($action['variant'] ?? 'secondary');
$variant = in_array($variantCandidate, ['primary', 'secondary', 'danger', 'ghost'], true)
    ? $variantCandidate
    : 'secondary';
$sizeCandidate = (string) ($action['size'] ?? 'default');
$size = in_array($sizeCandidate, ['default', 'compact', 'icon'], true)
    ? $sizeCandidate
    : 'default';
$primitiveSize = $size === 'compact' ? 'sm' : 'md';
$primitiveIconOnly = $size === 'icon';
$label = (string) ($action['label'] ?? '');
$icon = trim((string) ($action['icon'] ?? ''));
$attributes = is_array($action['attributes'] ?? null) ? $action['attributes'] : [];
$htmlAttributes = $renderAttributes($attributes);
$buttonTypeCandidate = (string) ($action['type'] ?? 'button');
$buttonType = in_array($buttonTypeCandidate, ['button', 'submit', 'reset'], true) ? $buttonTypeCandidate : 'button';
$href = (string) ($action['href'] ?? '#');
if (preg_match('/^(?:javascript|data):/i', trim($href)) === 1) {
    $href = '#';
}
$elementAttribute = $element === 'a'
    ? ' href="' . $escape($href) . '"'
    : ' type="' . $escape($buttonType) . '"';
?>
<<?php echo $element; ?> class="core-action core-action--<?php echo $escape($variant); ?> core-action--<?php echo $escape($size); ?> <?php echo $escape(ui_button_classes($variant, $primitiveSize, $primitiveIconOnly)); ?>" data-core-action="<?php echo $escape($variant); ?>"<?php echo $elementAttribute . $htmlAttributes; ?>>
    <?php if ($icon !== ''): ?><i data-core-icon="<?php echo $escape($icon); ?>" class="core-action__icon h-4 w-4 shrink-0" aria-hidden="true"></i><?php endif; ?>
    <span class="core-action__label<?php echo $size === 'icon' ? ' sr-only' : ''; ?>"><?php echo $escape($label); ?></span>
</<?php echo $element; ?>>
<?php
})(is_array($coreAction ?? null) ? $coreAction : []);
