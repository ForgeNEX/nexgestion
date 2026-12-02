/**
 * Componentes Alpine declarados por un fragmento: reparación automática.
 *
 * El patrón es el normal en este repo -40 vistas de módulo lo usan hoy-:
 *
 *     <div x-data="miUI()"> … </div>
 *     <script data-fragment-script="…">window.miUI = function () { … };</script>
 *
 * y tiene una carrera incorporada. El shell inserta el HTML del fragmento y
 * EJECUTA sus <script> después, así que Alpine puede haber evaluado ya
 * `miUI()` cuando `window.miUI` todavía no existe. Alpine registra un
 * ReferenceError, se queda con un objeto vacío y a partir de ahí TODAS las
 * expresiones de esa vista fallan igual:
 *
 *     Uncaught ReferenceError: enviando is not defined
 *         at [Alpine] enviando && 'animate-pulse'
 *
 * El usuario no ve un error: ve botones y modales muertos, y formularios que
 * «no hacen nada». El primer nombre que aparece en consola es sólo el primero
 * por orden de DOM, no la causa.
 *
 * Un módulo había resuelto esto por su cuenta y bien -`x-ignore` en la raíz
 * más una función de reparación que el propio fragmento invoca-, pero eso
 * obliga a cada vista a acordarse de llamarla, y a cada módulo a reimplantarla.
 * Aquí la reparación la hace el core, sola, después de cada swap.
 *
 * Qué toca y qué no. Sólo un nodo cuyo `x-data` sea una LLAMADA A FÁBRICA
 * (`nombre(...)`) cuya función ya exista en `window`, y sólo si además:
 *   - lleva `x-ignore` -la vista pidió explícitamente montar más tarde-, o
 *   - Alpine ya lo montó y el objeto resultante NO tiene las claves que la
 *     fábrica produce, que es la huella exacta del fallo.
 * Un componente sano no se vuelve a montar, y un nodo que Alpine todavía no ha
 * mirado se deja en paz: ya lo hará, y entonces lo hará bien.
 */
(function () {
    if (window.__coreAlpineFragmentComponentsReady) {
        return;
    }
    window.__coreAlpineFragmentComponentsReady = true;

    var FACTORY_CALL = /^\s*([A-Za-z_$][A-Za-z0-9_$]*)\s*\(/;

    // Claves que produce la fábrica. Una fábrica que necesita argumentos, o que
    // revienta al llamarla en seco, no deja huella comparable: se ignora.
    //
    // Se llama a la fábrica para leer su forma, y se MEMORIZA el resultado: la
    // pasada se repite tras cada swap y no debe invocarla una vez por nodo y
    // por pasada. Llamarla es seguro por contrato de Alpine -una fábrica
    // devuelve el objeto de estado y los efectos van en `init()`, que Alpine
    // invoca aparte al montar-, pero una sola vez es mejor que muchas.
    var keysCache = (typeof WeakMap === 'function') ? new WeakMap() : null;

    function factoryKeys(factory) {
        if (keysCache && keysCache.has(factory)) {
            return keysCache.get(factory);
        }
        var keys = [];
        try {
            var value = factory();
            keys = (value && typeof value === 'object') ? Object.keys(value) : [];
        } catch (_) {
            keys = [];
        }
        if (keysCache) {
            keysCache.set(factory, keys);
        }
        return keys;
    }

    function isBroken(el, keys) {
        if (el.hasAttribute('x-ignore')) {
            return true;
        }
        if (!el._x_dataStack) {
            return false; // Alpine aún no ha pasado: lo hará con la fábrica ya definida.
        }
        var data = null;
        try {
            data = window.Alpine.$data(el);
        } catch (_) {
            return true;
        }
        if (!data) {
            return true;
        }
        for (var i = 0; i < keys.length; i++) {
            if (keys[i] in data) {
                return false;
            }
        }
        return true;
    }

    function remount(el) {
        var alpine = window.Alpine;
        if (el.hasAttribute('x-ignore')) {
            el.removeAttribute('x-ignore');
            try { delete el._x_ignore; } catch (_) {}
        }
        if (el._x_dataStack) {
            try {
                if (typeof alpine.destroyTree === 'function') { alpine.destroyTree(el); }
            } catch (_) {}
            try { delete el._x_dataStack; } catch (_) {}
            var inner = el.querySelectorAll('[x-data]');
            for (var i = 0; i < inner.length; i++) {
                try { delete inner[i]._x_dataStack; } catch (_) {}
            }
        }
        try { alpine.initTree(el); } catch (_) {}
    }

    function repair(root) {
        var alpine = window.Alpine;
        if (!alpine || typeof alpine.initTree !== 'function') {
            return;
        }
        var scope = (root && typeof root.querySelectorAll === 'function') ? root : document;
        var nodes = [];
        if (scope.matches && scope.matches('[x-data]')) {
            nodes.push(scope);
        }
        var found = scope.querySelectorAll('[x-data]');
        for (var i = 0; i < found.length; i++) {
            nodes.push(found[i]);
        }

        for (var n = 0; n < nodes.length; n++) {
            var el = nodes[n];
            var match = FACTORY_CALL.exec(el.getAttribute('x-data') || '');
            if (!match) {
                continue;
            }
            var factory = window[match[1]];
            if (typeof factory !== 'function') {
                continue; // La fábrica sigue sin llegar: no hay nada que reparar todavía.
            }
            var keys = factoryKeys(factory);
            if (keys.length === 0) {
                continue;
            }
            if (isBroken(el, keys)) {
                remount(el);
            }
        }
    }

    // Alpine monta en microtarea, así que la pasada no puede ser sincrónica al
    // evento: se hace justo después y se repite una vez como red de seguridad
    // (Alpine cargado con defer, fábricas que llegan en un <script src>).
    function schedule(root) {
        window.setTimeout(function () { repair(root); }, 0);
        window.setTimeout(function () { repair(root); }, 200);
    }

    document.addEventListener('alpine:initialized', function () { schedule(document); }, { once: true });

    // Los DOS eventos, no sólo uno. `htmx:afterSettle` cubre la navegación
    // normal, pero no todo el marcado llega por HTMX: la vista flotante
    // (assets/js/core-floating-view.js) inyecta el fragmento con fetch, ejecuta
    // sus <script> a mano y anuncia el montaje con un `htmx:afterSwap`
    // sintético, sin afterSettle detrás. Escuchando sólo afterSettle, una vista
    // de módulo abierta en modal se quedaba sin reparar.
    //
    // Escuchar los dos no duplica trabajo: la pasada se salta el componente
    // sano, así que la segunda no encuentra nada que hacer.
    ['htmx:afterSwap', 'htmx:afterSettle'].forEach(function (eventName) {
        document.addEventListener(eventName, function (event) {
            var detail = event && event.detail ? event.detail : {};
            schedule(detail.target || event.target || document);
        });
    });

    // Un fragmento que quiera adelantarse -o que no venga por HTMX- puede
    // registrar su fábrica y reparar en el acto. Es la misma pasada.
    window.crmAlpineFactory = function (name, factory) {
        if (typeof factory === 'function') {
            window[name] = factory;
        }
        var resolved = window[name];
        if (typeof resolved !== 'function') {
            return;
        }
        if (window.Alpine && typeof window.Alpine.data === 'function') {
            try { window.Alpine.data(name, resolved); } catch (_) {}
        }
        repair(document);
        schedule(document);
    };
})();
