<?php
/**
 * Barra de seccion del modulo: una pestana por superficie.
 *
 * ---------------------------------------------------------------------------
 * POR QUE ESTE FICHERO Y NO UN TERNARIO EN CADA VISTA
 * ---------------------------------------------------------------------------
 * Con dos vistas, un ternario por vista ya son dos pieles que pueden divergir.
 * La barra se escribe UNA vez, la vista solo dice cual esta activa.
 *
 * ---------------------------------------------------------------------------
 * LAS TRES PIEZAS DE UNA PESTANA, Y POR QUE HACEN FALTA LAS TRES
 * ---------------------------------------------------------------------------
 * 1. LA PISTA. `ui-selectable-track` en el CONTENEDOR. La forma `segment`
 *    marca lo seleccionado pintandolo de blanco y elevandolo; sobre un
 *    contenedor blanco eso es blanco sobre blanco y la barra parece migrada
 *    sin distinguirse nada. La pista es el escalon hundido contra el que se
 *    recorta. Sin ella la barra esta rota y no da ningun error.
 * 2. EL GANCHO. `ui_selectable_classes('segment')` en cada disparador. La
 *    primitiva NO devuelve la piel -el estado cambia en ejecucion y una cadena
 *    de clases solo cubre la familia del servidor-: devuelve el gancho, y la
 *    piel vive en `@layer components` de `assets/css/src/app.css` seleccionando
 *    por ATRIBUTO.
 * 3. EL ATRIBUTO. `ui_selected_attribute($activo, 'current')`. Aqui la
 *    semantica correcta es `aria-current`, no `aria-selected`: son ENLACES a
 *    otra vista, no pestanas de un `role="tablist"` local. Emitir la ARIA
 *    equivocada es peor que no emitirla.
 *
 * La GEOMETRIA -alto, relleno, radio, tipografia- se queda en el marcado: la
 * primitiva no la declara, y por eso una barra sin `h-8 px-3` sale sin caja.
 *
 * Variables esperadas:
 * - $plantillaSectionActive (string): id de vista activa.
 */

$plantillaSectionActive = isset($plantillaSectionActive) ? (string) $plantillaSectionActive : '';
?>
<div class="ui-selectable-track inline-flex max-w-full flex-wrap items-center gap-1 rounded-md p-1 align-middle">
    <?php foreach (plt_navegacion() as $plantillaSectionItem):
        $plantillaSectionView = (string) $plantillaSectionItem['view'];
        $plantillaSectionOn = $plantillaSectionView === $plantillaSectionActive;
    ?>
        <a href="admin.php?view=<?php echo s($plantillaSectionView); ?>"
           hx-get="router.php?view=<?php echo s($plantillaSectionView); ?>"
           hx-target="#main-content"
           hx-swap="innerHTML"
           hx-push-url="admin.php?view=<?php echo s($plantillaSectionView); ?>"
           <?php echo ui_selected_attribute($plantillaSectionOn, 'current'); ?>
           class="<?php echo s(ui_selectable_classes('segment')); ?> inline-flex h-8 items-center rounded-md px-3 text-xs font-semibold">
            <?php echo s((string) $plantillaSectionItem['label']); ?>
        </a>
    <?php endforeach; ?>
</div>
