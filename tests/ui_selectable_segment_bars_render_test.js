const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');

/**
 * Barras que NO habían elegido patrón — prueba de RECORRIDO sobre cada barra
 * entera, conmutándola.
 *
 * QUÉ SE REPORTÓ: "que las pestañas funcionen igual allá donde haya pestañas",
 * y en particular "en clientes no están".
 *
 * QUÉ SE MIDIÓ. Tres barras seguían fuera del criterio escrito en
 * `assets/css/src/app.css` junto a `.ui-selectable--tab`:
 *
 *   - `views/configuracion_pagos.php` (4) y `views/configuracion_triggers.php`
 *     (5) usaban la forma `tab`, cuya marca es un filete que se alinea con la
 *     LÍNEA BASE del contenedor. Sus contenedores no tenían `border-b` ni
 *     pista, así que el filete caía dentro de una píldora y no tocaba nada.
 *   - `views/partials/clientes/detalle.php` -las pestañas del 360 de Clientes,
 *     gemelas de las de Prospectos- usaban `chip` y NINGUNA geometría en el
 *     marcado. `chip` sólo cambia el matiz de la superficie, así que activa e
 *     inactiva quedaban en dos grises contiguos sobre texto suelto: eso es
 *     "en clientes no están".
 *
 * QUÉ FIJA. Las tres adoptan pista en el contenedor y forma `segment`, el
 * patrón de `views/notas.php`. Esta prueba monta cada barra completa, la
 * conmuta pestaña a pestaña y afirma en cada paso que queda EXACTAMENTE UNA
 * activa y que se distingue de la pista y de sus hermanas.
 *
 * CÓMO SE CONMUTA. En Pagos y en Automatizaciones el servidor imprime todas en
 * `aria-selected="false"` y es el JavaScript de la vista quien activa una; ese
 * JavaScript sólo escribe el ATRIBUTO -la piel la pone `.ui-selectable` desde
 * el CSS-, así que la prueba conmuta escribiendo ese mismo atributo, y además
 * comprueba sobre el fuente que la vista no toca clases de color. En el 360 de
 * Clientes es el servidor quien marca la activa, así que se conmuta volviendo a
 * renderizar.
 *
 * POR QUÉ UN NAVEGADOR. Todo lo anterior son colores calculados: jsdom no
 * resuelve `var()` en cascada ni pinta, así que allí no se distingue un gris de
 * otro.
 */

const root = path.resolve(__dirname, '..');
const fixture = path.join(root, 'tests/fixtures/ui_selectable_tabs_render.php');

const findChromium = () => [
    process.env.CHROMIUM_BIN,
    '/usr/local/bin/chromium',
    '/usr/bin/chromium',
    '/usr/bin/chromium-browser',
    '/usr/bin/google-chrome',
].filter(Boolean).find((candidate) => {
    try {
        fs.accessSync(candidate, fs.constants.X_OK);
        return true;
    } catch (error) {
        return false;
    }
}) || null;

let failures = 0;
const assert = (condition, message) => {
    console.log(`${condition ? '[PASS]' : '[FAIL]'} ${message}`);
    if (!condition) {
        failures += 1;
    }
};

/* ---------------------------------------------------------------------------
 * 0. Sobre el FUENTE: el estado es el atributo, no una clase de color.
 *
 * Es la regla que hace posible que la piel viva una sola vez en el CSS. Si una
 * vista volviera a escribir `bg-*`/`text-*` al conmutar, la utilidad ganaría
 * por capa y la primitiva dejaría de mandar sin que ningún color lo delate.
 * ------------------------------------------------------------------------ */
const revisarConmutadorJs = (relPath, marcador) => {
    const source = fs.readFileSync(path.join(root, relPath), 'utf8');
    const desde = source.indexOf(marcador);
    assert(desde !== -1, `${relPath}: se localiza el conmutador (${marcador}).`);
    if (desde === -1) return;
    const tramo = source.slice(desde, desde + 900);
    assert(
        /setAttribute\('aria-selected'/.test(tramo),
        `${relPath}: el conmutador escribe el ATRIBUTO de estado.`
    );
    assert(
        !/classList\.(add|remove|toggle)\(\s*['"](bg-|text-|border-|font-|shadow)/.test(tramo),
        `${relPath}: el conmutador NO escribe clases de color: la piel la pone la primitiva.`
    );
};

revisarConmutadorJs('views/configuracion_pagos.php', 'const activateView = (view) => {');
revisarConmutadorJs('views/configuracion_triggers.php', 'const applyTab = () => {');

if (!findChromium()) {
    console.log('ui_selectable_segment_bars_render_test: SKIPPED la parte medida (no hay binario de Chromium)');
    console.log(failures === 0 ? 'OK (sólo se comprobó el fuente).' : `Failures: ${failures}`);
    process.exit(failures === 0 ? 0 : 1);
}
const chromium = findChromium();

const probe = `
  // Sin la transicion de la primitiva, getComputedStyle devolveria el valor
  // INTERPOLADO del fotograma anterior al conmutar y mediriamos el estado que
  // se va, no el que llega.
  var sinAnimacion = document.createElement('style');
  sinAnimacion.textContent = '*{transition:none !important}';
  document.head.appendChild(sinAnimacion);

  var lee = function (el) {
    if (!el) return null;
    var cs = getComputedStyle(el);
    var r = el.getBoundingClientRect();
    return {
      fondo: cs.backgroundColor, texto: cs.color, sombra: cs.boxShadow,
      alto: Math.round(r.height), ancho: Math.round(r.width), relleno: cs.padding,
      radio: cs.borderRadius
    };
  };
  var activa = function (el) {
    return el.getAttribute('aria-selected') === 'true' || el.getAttribute('aria-pressed') === 'true';
  };
  var mide = function (marca, selectorBotones) {
    var caja = document.querySelector('[data-barra="' + marca + '"]');
    if (!caja) return null;
    var primero = caja.querySelector(selectorBotones);
    if (!primero) return null;
    var pista = primero.parentElement;
    var botones = Array.prototype.slice.call(pista.querySelectorAll(selectorBotones));
    var pasos = [];
    // Conmutar la barra ENTERA: una pasada por cada pestaña.
    for (var i = 0; i < botones.length; i += 1) {
      botones.forEach(function (b, j) {
        b.setAttribute(b.hasAttribute('aria-pressed') ? 'aria-pressed' : 'aria-selected', j === i ? 'true' : 'false');
      });
      var encendidas = botones.filter(activa);
      pasos.push({
        indice: i,
        encendidas: encendidas.length,
        etiqueta: encendidas.length ? encendidas[0].textContent.trim() : null,
        activa: lee(encendidas[0]),
        hermana: lee(botones.filter(function (b) { return !activa(b); })[0])
      });
    }
    return { botones: botones.length, pista: lee(pista), pasos: pasos };
  };
  var out = {
    pagos: mide('segmento-pagos', '[data-payments-view-tab]'),
    triggers: mide('segmento-triggers', '[data-trigger-tab-btn]'),
    cliente360: mide('segmento-cliente360', 'button'),
    seguridad: mide('segmento-seguridad', '[data-core-pines-tab-trigger]'),
    clickup: mide('segmento-clickup', '.clickup-context-panel__tab'),
    corechat: mide('chip-corechat', '.corechat-filter-chip'),
    clientesTipo: mide('segmento-clientes-tipo', 'button')
  };
  document.getElementById('probe-out').textContent = JSON.stringify(out);
`;

/*
 * Si una vista pierde su pista, la fixture ya no localiza la barra y aborta.
 * Sin esto la prueba moriría con una traza en vez de dar ROJO donde toca.
 */
const medirOMorir = (arg) => {
    try {
        return medir(arg);
    } catch (error) {
        assert(false, `No se pudo montar la barra desde la vista real: ${error.message.split('\n')[0]}. `
            + '¿Alguien retiró la pista del contenedor o cambió el marcado de la barra?');
        console.log(`Failures: ${failures}`);
        process.exit(1);
    }
};

const medir = (tabCliente) => {
    const args = [fixture, 'page', 'actividad', 'facturacion'];
    if (tabCliente) args.push(tabCliente);
    const page = execFileSync('php', args, { encoding: 'utf8', maxBuffer: 32 * 1024 * 1024 })
        .replace('</body>', `<script>window.addEventListener('load', function () {${probe}});</script></body>`);
    const file = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'segbars-')), 'page.html');
    fs.writeFileSync(file, page);
    const dom = execFileSync(chromium, [
        '--headless=new', '--disable-gpu', '--no-sandbox', '--hide-scrollbars',
        '--window-size=1400,1000', '--virtual-time-budget=6000', '--dump-dom', `file://${file}`,
    ], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024, stdio: ['ignore', 'pipe', 'ignore'] });
    const match = dom.match(/<pre id="probe-out"[^>]*>([\s\S]*?)<\/pre>/);
    if (!match || match[1].trim() === '') {
        throw new Error('El navegador no devolvió medidas de las barras.');
    }
    return JSON.parse(match[1].replace(/&quot;/g, '"').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>'));
};

const revisarBarra = (etiqueta, barra, botonesEsperados) => {
    assert(barra !== null, `${etiqueta}: la barra monta.`);
    if (!barra) return;

    assert(
        barra.botones === botonesEsperados,
        `${etiqueta}: monta sus ${botonesEsperados} pestañas (obtenido: ${barra.botones}).`
    );

    assert(
        barra.pista !== null && barra.pista.fondo !== 'rgba(0, 0, 0, 0)',
        `${etiqueta}: EL CONTENEDOR ES UNA PISTA con fondo propio (obtenido: ${barra.pista && barra.pista.fondo}).`
    );
    assert(
        barra.pista !== null && barra.pista.relleno !== '0px',
        `${etiqueta}: la pista tiene relleno, que es lo que deja ver la elevación (obtenido: ${barra.pista && barra.pista.relleno}).`
    );

    barra.pasos.forEach((paso) => {
        assert(
            paso.encendidas === 1,
            `${etiqueta} [paso ${paso.indice}]: EXACTAMENTE UNA activa (obtenido: ${paso.encendidas}).`
        );
        assert(
            paso.activa.fondo !== barra.pista.fondo,
            `${etiqueta} [paso ${paso.indice}] "${paso.etiqueta}": la activa se distingue DE LA PISTA (${paso.activa.fondo} frente a ${barra.pista.fondo}).`
        );
        assert(
            paso.hermana !== null && paso.activa.fondo !== paso.hermana.fondo,
            `${etiqueta} [paso ${paso.indice}] "${paso.etiqueta}": y se distingue DE SUS HERMANAS (${paso.activa.fondo} frente a ${paso.hermana && paso.hermana.fondo}).`
        );
        assert(
            paso.activa.sombra !== 'none' && !/^rgba\(0, 0, 0, 0\)/.test(paso.activa.sombra),
            `${etiqueta} [paso ${paso.indice}] "${paso.etiqueta}": la activa va ELEVADA sobre la pista (sombra: ${paso.activa.sombra}).`
        );
        assert(
            paso.activa.relleno !== '0px' && paso.activa.alto >= 24,
            `${etiqueta} [paso ${paso.indice}] "${paso.etiqueta}": tiene caja de verdad, no texto suelto (alto ${paso.activa.alto}px, relleno ${paso.activa.relleno}).`
        );
    });

    const pieles = new Set(barra.pasos.map((paso) => `${paso.activa.fondo}|${paso.activa.sombra}`));
    assert(
        pieles.size === 1,
        `${etiqueta}: la marca de activa es la misma sea cual sea la pestaña: una sola piel (obtenido ${pieles.size}).`
    );
};

const a = medirOMorir(null);
revisarBarra('Pagos', a.pagos, 4);
revisarBarra('Automatizaciones', a.triggers, 5);
revisarBarra('360 de Clientes', a.cliente360, 3);

/* ---------------------------------------------------------------------------
 * Barras que venían de una PIEL PARALELA, no de una forma equivocada.
 *
 * `core-pines-tabs` y el CSS propio del panel de ClickUp pintaban su activo
 * aparte de `.ui-selectable`: mientras existieron, cambiar la primitiva no
 * cambiaba estas barras. Aquí se comprueba que ya responden a la primitiva.
 * ------------------------------------------------------------------------ */
revisarBarra('Seguridad (venía de core-pines-tabs)', a.seguridad, 3);
revisarBarra('Panel de ClickUp (venía de CSS propio)', a.clickup, 2);

/* ---------------------------------------------------------------------------
 * SELECCIÓN ÚNICA: lo que decide la forma no es el nombre.
 *
 * Estas dos se clasificaron primero como "filtros" y "contadores" y se dejaron
 * en `chip`. El criterio correcto es si son MUTUAMENTE EXCLUYENTES:
 *
 *   - CoreChat: `scope` es un solo valor (`topic` | `channel` | `global`) y
 *     `getActiveFilterScope()` devuelve uno. Además era la única barra del core
 *     sin un solo atributo ARIA: el estado vivía sólo en `is-active`.
 *   - Clientes TODOS/EMPRESAS/PERSONAS: los tres escriben el MISMO parámetro
 *     `client_type` y el activo sale de comparar UNA variable del servidor.
 *
 * Medido sobre el marcado real, en `chip` la activa salía `rgb(234,241,255)` y
 * la inactiva `rgb(233,238,245)`: catorce puntos sumando los tres canales, dos
 * grises que se leen igual. Es lo que el usuario ve como "pestañas dañadas".
 * ------------------------------------------------------------------------ */
revisarBarra('CoreChat: alcance del filtro', a.corechat, 3);
revisarBarra('Clientes: TODOS / EMPRESAS / PERSONAS', a.clientesTipo, 3);

// Y sobre el fuente: que ninguna de las dos vuelva a `chip`.
const listaSource = fs.readFileSync(path.join(root, 'views/partials/clientes/lista.php'), 'utf8');
assert(
    (listaSource.match(/clients-count-chip-\w+[\s\S]{0,900}?ui_selectable_classes\('segment'\)/g) || []).length >= 1
        && !/clients-count-chip-all[\s\S]{0,900}?ui_selectable_classes\('chip'\)/.test(listaSource),
    'Clientes: la barra de tipo de cliente es `segment`, no `chip`: es selección única.'
);

// Y sobre el fuente: el estado es un ATRIBUTO enlazado, no una clase.
const corechatSource = fs.readFileSync(path.join(root, 'views/corechat.php'), 'utf8');
assert(
    (corechatSource.match(/corechat-filter-chip[^"]*"\s+:aria-pressed=/g) || []).length === 3,
    'CoreChat: los tres alcances enlazan `:aria-pressed`, que es lo que un lector de pantalla anuncia.'
);
assert(
    !/corechat-filter-chip[\s\S]{0,120}:class="\{\s*'is-active'/.test(corechatSource),
    'CoreChat: ya no enlaza `is-active`: el estado no se dice dos veces.'
);
const corechatCss = fs.readFileSync(path.join(root, 'assets/css/corechat.css'), 'utf8');
assert(
    !corechatCss.includes('.corechat-filter-chip.is-active'),
    'CoreChat: su hoja ya no pinta el seleccionado del chip de alcance.'
);

/* ---------------------------------------------------------------------------
 * El 360 de Clientes lo marca el SERVIDOR: se conmuta re-renderizando.
 * ------------------------------------------------------------------------ */
const b = medirOMorir('documentos');
assert(
    b.cliente360 !== null && b.cliente360.pasos[0].encendidas === 1,
    'Cliente 360: tras conmutar en el servidor sigue habiendo exactamente una activa.'
);
assert(
    b.cliente360 !== null && a.cliente360 !== null
        && b.cliente360.pasos[0].activa.fondo === a.cliente360.pasos[0].activa.fondo
        && b.cliente360.pasos[0].activa.sombra === a.cliente360.pasos[0].activa.sombra,
    'Cliente 360: la marca de activa no depende de cuál sea la pestaña.'
);

console.log(failures === 0
    ? 'OK: las tres barras que no habían elegido patrón tienen pista, y la activa se distingue de la pista y de sus hermanas en todos los pasos.'
    : `Failures: ${failures}`);
process.exit(failures === 0 ? 0 : 1);
