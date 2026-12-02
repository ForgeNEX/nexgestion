/**
 * Desmontaje de componentes Alpine antes de un swap de HTMX. Primitiva única.
 *
 * El problema es real y lo sufrian varios modulos a la vez: cuando HTMX
 * sustituye un trozo de DOM que contiene componentes Alpine, los nodos quedan
 * desconectados pero Alpine puede conservar efectos reactivos pendientes sobre
 * ellos. Al dispararse, `x-for` intenta insertar con `referencia.after(...)`
 * sobre un nodo que ya no existe:
 *
 *     Cannot read properties of undefined (reading 'after')
 *
 * y esa excepcion aborta el resto del procesado del swap, asi que el sintoma
 * que ve el usuario no es un error sino un guardado que "no hace nada".
 *
 * Cuatro modulos habian escrito su propia copia de este gancho, y dos de ellas
 * destruian tambien EL PROPIO OBJETIVO del swap:
 *
 *     if (target.matches('[x-data]')) Alpine.destroyTree(target);   // <- danino
 *
 * Eso es incorrecto y ademas rompio el lateral del CRM. En un swap `innerHTML`
 * -el que usa el refresco del sidebar- el objetivo SOBREVIVE: solo se
 * reemplazan sus hijos. Destruirlo mata un componente que nadie va a volver a
 * montar, porque Alpine solo inicializa lo que se AÑADE al DOM. El shell se
 * quedaba sin su x-data, dejaba de proyectar `.is-expanded` y el panel no
 * volvia a abrirse en toda la sesion.
 *
 * Esta primitiva desmonta unicamente los DESCENDIENTES del objetivo, que son
 * los nodos que de verdad se van a retirar, sea cual sea el modo de swap. El
 * caso `outerHTML` -donde el objetivo si desaparece- no necesita nada: el
 * MutationObserver de Alpine ya desmonta lo que se elimina del documento.
 *
 * Es idempotente y global a proposito: es la unica copia que debe existir. Un
 * modulo NO tiene que registrar la suya (tests/module_global_hooks_ratchet_test.php
 * lo vigila); si necesita limpiar algo propio, que escuche su propio nodo.
 */
(function () {
    if (window.__coreAlpineSwapTeardownReady) {
        return;
    }
    window.__coreAlpineSwapTeardownReady = true;

    document.addEventListener('htmx:beforeSwap', function (event) {
        var detail = event && event.detail ? event.detail : {};
        var target = detail.target || event.target;
        var alpine = window.Alpine;
        if (!target || typeof target.querySelectorAll !== 'function') {
            return;
        }
        if (!alpine || typeof alpine.destroyTree !== 'function') {
            return;
        }

        // Solo descendientes. Nunca el objetivo: ver la cabecera.
        var nodes = target.querySelectorAll('[x-data]');
        for (var i = 0; i < nodes.length; i++) {
            try {
                alpine.destroyTree(nodes[i]);
            } catch (_) {
                // Un componente que ya estaba desmontado no es un error.
            }
        }
    });
})();
