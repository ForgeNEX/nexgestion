const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');

/**
 * EL CONTORNO DE LOS CONTROLES QUE NO SON UN `<input>` DE TEXTO — medido en un
 * navegador.
 *
 * QUE MIDE, Y POR QUE NO LO CUBRIA NINGUNA PRUEBA.
 * `60407e3` subio `component.input.border` de 1.54:1 a 4.34:1 y con el vinieron
 * `select.triggerBorder` y `select.searchBorder`, que lo referencian. Quedaron
 * fuera dos hermanos que NO lo referencian y que tambien son contorno de
 * control:
 *
 *   component.choice.border      -> `.core-pines-choice` / `.core-form-choice`
 *   component.tagInput.border    -> el envoltorio `<tags>` que genera Tagify
 *
 * Ninguna prueba los miraba. La de campos migrados solo ve `.ui-field`; la de
 * campos a mano extrae etiquetas `<input>/<select>/<textarea>` y la regla
 * global de campo excluye expresamente `[type=checkbox]`, asi que la eleccion
 * en tarjeta no cae en su muestra; y el envoltorio de Tagify NI SIQUIERA EXISTE
 * en el marcado -lo crea el JS al montar-.
 *
 * POR QUE SON CONTORNO DE CONTROL, que es lo que hace vinculante el 3:1 de
 * WCAG 1.4.11:
 *
 *  - En la eleccion en tarjeta el control no es la casilla: es el `<label>`
 *    entero. Es clicable entero, `:has(input:checked)` le cambia el borde y su
 *    fondo seleccionado (#EAF1FF) esta a 1.09:1 de la tarjeta, asi que el
 *    borde es lo unico que delimita el control Y lo unico que separa sus dos
 *    estados con fuerza.
 *  - El envoltorio de Tagify SUSTITUYE al `<input>`: es el campo que el
 *    usuario ve y toca.
 *
 * Y POR QUE `tagInput.dropdownBorder` NO ENTRA. Se mide aparte y se declara:
 * el desplegable de sugerencias se cuelga de `document.body`
 * -`settings.dropdown.appendTarget === document.body`, comprobado abajo- y es
 * un `role="listbox"` con superficie elevada y sombra propias. Es un PANEL
 * FLOTANTE, no un control: el analogo exacto de `select.menuBorder`, que
 * `60407e3` dejo igual a proposito. 1.4.11 no le exige contorno perceptible
 * -sus opciones se identifican por el texto y por el fondo de hover/seleccion-
 * y oscurecerlo lo separaria de todas las demas superficies flotantes del
 * sistema, que comparten `semantic.border.default`.
 *
 * POR QUE UN NAVEGADOR Y NO UNA PRUEBA DE CADENA. Dos motivos medidos:
 * el envoltorio de Tagify no existe hasta que corre el JS, y -esto es lo que
 * una prueba de cadena no habria visto nunca- MIGRAR EL INPUT FUENTE A LA
 * PRIMITIVA NO ARREGLA SU BORDE. `views/partials/clientes/lista.php:922` ya
 * pasa por `ui_field_classes()`, y su envoltorio seguia en 1.54:1 igual que el
 * de `prospectos.php`, que no esta migrado: el borde del envoltorio lo decide
 * `tagify.css` a traves de `--tags-border-color`, y a esa variable solo llega
 * `component.tagInput.border`. Aqui el tema es el unico arreglo posible.
 */

const root = path.resolve(__dirname, '..');
const fixture = path.join(root, 'tests/fixtures/ui_control_outline_render.php');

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

const chromium = findChromium();
if (!chromium) {
    console.log('ui_control_outline_contrast_render_test: SKIPPED (no hay binario de Chromium para resolver la cascada)');
    process.exit(0);
}

let failures = 0;
const assert = (condition, message) => {
    console.log(`${condition ? '[PASS]' : '[FAIL]'} ${message}`);
    if (!condition) {
        failures += 1;
    }
};

const probe = `
  var s = document.createElement('style');
  s.textContent = '*{transition:none !important}';
  document.head.appendChild(s);

  var fondoEfectivo = function (el) {
    while (el) {
      var cs = getComputedStyle(el);
      if (cs.backgroundColor && cs.backgroundColor !== 'rgba(0, 0, 0, 0)') return cs.backgroundColor;
      el = el.parentElement;
    }
    return 'ninguno';
  };

  var out = { controles: [], panel: null };

  document.querySelectorAll('[data-control]').forEach(function (caja) {
    var tipo = caja.getAttribute('data-control');
    var el = tipo === 'choice' ? caja.querySelector('label') : caja.querySelector('tags.tagify');
    if (!el) {
      out.controles.push({ tipo: tipo, origen: caja.getAttribute('data-origen'), montado: false });
      return;
    }
    var cs = getComputedStyle(el);
    out.controles.push({
      tipo: tipo,
      montado: true,
      origen: caja.getAttribute('data-origen'),
      superficie: caja.closest('[data-superficie]').getAttribute('data-superficie'),
      clase: el.getAttribute('class') || '',
      reposo: cs.borderTopColor,
      ancho: cs.borderTopWidth,
      estilo: cs.borderTopStyle,
      relleno: cs.backgroundColor,
      contenedor: fondoEfectivo(caja)
    });
  });

  // EL PANEL FLOTANTE, CARACTERIZADO. Tagify crea su desplegable al montar y
  // lo cuelga de \`appendTarget\` al abrirlo. Se anexa aqui al mismo
  // \`document.body\` al que lo anexaria en ejecucion, que es lo que permite
  // medir su borde y comprobar que queda FUERA del control.
  var fuente = document.querySelector('[data-superficie="card"] [data-control="taginput"] > input');
  var inst = fuente && fuente._coreTagifyInstance;
  if (inst && inst.DOM && inst.DOM.dropdown) {
    var dd = inst.DOM.dropdown;
    document.body.appendChild(dd);
    var dcs = getComputedStyle(dd);
    out.panel = {
      alBody: inst.settings.dropdown.appendTarget === document.body,
      rol: dd.getAttribute('role') || '',
      dentroDelControl: !!dd.closest('tags.tagify'),
      borde: dcs.borderTopColor,
      fondo: dcs.backgroundColor,
      sombra: dcs.boxShadow
    };
  }

  document.getElementById('probe-out').textContent = JSON.stringify(out);
`;

let page;
try {
    page = execFileSync('php', [fixture, 'page'], { encoding: 'utf8', maxBuffer: 32 * 1024 * 1024 });
} catch (error) {
    assert(false, `La fixture no pudo montar los controles: ${String(error.stderr || error.message).trim()}`);
    console.log(`Failures: ${failures}`);
    process.exit(1);
}
page = page.replace('</body>', `<script>window.addEventListener('load', function () { setTimeout(function () {${probe}}, 300); });</script></body>`);
const file = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'contorno-')), 'page.html');
fs.writeFileSync(file, page);
const dom = execFileSync(chromium, [
    '--headless=new', '--disable-gpu', '--no-sandbox', '--hide-scrollbars', '--allow-file-access-from-files',
    '--window-size=1440,1080', '--virtual-time-budget=8000', '--dump-dom', `file://${file}`,
], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024, stdio: ['ignore', 'pipe', 'ignore'] });
const match = dom.match(/<pre id="probe-out"[^>]*>([\s\S]*?)<\/pre>/);
if (!match || match[1].trim() === '') {
    throw new Error('El navegador no devolvio medidas del contorno.');
}
const medidas = JSON.parse(match[1].replace(/&quot;/g, '"').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>'));

const canales = (valor) => (String(valor).match(/[\d.]+/g) || []).slice(0, 3).map(Number);
const luminancia = (valor) => {
    const [r, g, b] = canales(valor).map((c) => {
        const s = c / 255;
        return s <= 0.04045 ? s / 12.92 : Math.pow((s + 0.055) / 1.055, 2.4);
    });
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
};
const contraste = (a, b) => {
    const la = luminancia(a);
    const lb = luminancia(b);
    return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
};
const redondo = (n) => Math.round(n * 100) / 100;

const controles = medidas.controles;
const sinMontar = controles.filter((c) => !c.montado);
assert(
    sinMontar.length === 0,
    `Todos los controles de la fixture se montan (${controles.length} medidos, ${sinMontar.length} sin montar${
        sinMontar.length > 0 ? `: ${sinMontar.map((c) => `${c.tipo} ${c.origen}`).join(', ')}` : ''}).`
);

/* LA MUESTRA TIENE QUE CUBRIR LOS DOS CONTROLES Y LAS DOS SUPERFICIES, o la
   medida no dice nada: un contorno se juzga contra lo que tiene al lado, y
   estos dos aparecen sobre tarjeta y sobre superficie hundida. */
const porTipo = (tipo) => controles.filter((c) => c.montado && c.tipo === tipo);
const superficies = [...new Set(controles.filter((c) => c.montado).map((c) => c.superficie))];
assert(
    porTipo('choice').length >= 6 && porTipo('taginput').length >= 4
        && superficies.includes('card') && superficies.includes('sunken'),
    `Se miden elecciones y campos de etiquetas reales sobre las dos superficies`
        + ` (${porTipo('choice').length} elecciones, ${porTipo('taginput').length} campos de etiquetas,`
        + ` superficies: ${superficies.join(', ')}).`
);

/* UN CONTROL SIN ANCHO DE BORDE NO TIENE CONTORNO QUE MEDIR: el contraste
   calculado sobre el suyo daria un verde que no se ve. Se separa y se dice. */
const sinContorno = controles.filter((c) => c.montado && (parseFloat(c.ancho) <= 0 || c.estilo === 'none'));
assert(
    sinContorno.length === 0,
    `Todos los controles medidos pintan un contorno de verdad (${sinContorno.length} sin \`border-width\`${
        sinContorno.length > 0 ? `: ${sinContorno.map((c) => c.origen).join(', ')}` : ''}).`
);

/* EL CONTORNO LO DECIDE EL TOKEN, NO EL DIALECTO DE CADA SITIO. Si salieran
   varios colores, el 3:1 de abajo se estaria cumpliendo por casualidad en unos
   sitios y no en otros. */
const colores = [...new Set(controles.filter((c) => c.montado).map((c) => c.reposo))];
assert(
    colores.length === 1,
    `El contorno de los dos controles sale de UN SOLO color, el del token (${colores.length}: ${colores.join(' | ')}).`
);

/*
 * LA MEDIDA. WCAG 1.4.11 pide 3:1 al contorno de un componente contra lo que
 * tiene ADYACENTE, y un control tiene dos vecinos: la superficie sobre la que
 * se apoya y su propio relleno. Se exigen los dos.
 */
const UMBRAL = 3;
const flojos = [];
for (const c of controles.filter((x) => x.montado)) {
    const contraSuperficie = contraste(c.reposo, c.contenedor);
    const contraRelleno = contraste(c.reposo, c.relleno);
    if (contraSuperficie < UMBRAL || contraRelleno < UMBRAL) {
        flojos.push(`${c.tipo} ${c.origen} sobre ${c.superficie}: ${redondo(contraSuperficie)}:1 contra la`
            + ` superficie y ${redondo(contraRelleno)}:1 contra su relleno (borde ${c.reposo})`);
    }
}
const peor = controles.filter((x) => x.montado)
    .reduce((min, c) => Math.min(min, contraste(c.reposo, c.contenedor), contraste(c.reposo, c.relleno)), Infinity);
assert(
    flojos.length === 0,
    `El contorno de cada eleccion y de cada campo de etiquetas llega a ${UMBRAL}:1 (WCAG 1.4.11);`
        + ` el peor de los ${controles.filter((x) => x.montado).length} medidos esta en ${redondo(peor)}:1.`
        + `${flojos.length > 0 ? ` Por debajo: ${flojos.slice(0, 8).join(' | ')}` : ''}`
);

/*
 * EL PANEL FLOTANTE, DECLARADO Y NO FORZADO.
 *
 * Esta comprobacion no exige contraste: exige que la PREMISA de la exclusion
 * siga siendo cierta. Si manana alguien deja de portalizar el desplegable y lo
 * mete dentro del control, la premisa cae, esta prueba se pone roja y hay que
 * volver a decidir. Asi la exclusion queda falsable en vez de ser una opinion
 * escrita en un commit.
 */
const panel = medidas.panel;
assert(
    panel !== null && panel.alBody === true && panel.dentroDelControl === false && panel.rol === 'listbox',
    `El desplegable de sugerencias es un PANEL FLOTANTE y no un control:`
        + ` se cuelga de document.body (${panel ? panel.alBody : 'sin medir'}),`
        + ` queda fuera del envoltorio del control (dentro=${panel ? panel.dentroDelControl : 'sin medir'})`
        + ` y se anuncia como \`${panel ? panel.rol : 'sin medir'}\`.`
        + ` Por eso \`component.tagInput.dropdownBorder\` NO toma el escalon \`strong\`:`
        + ` 1.4.11 no exige contorno perceptible a un panel, y es el analogo exacto de`
        + ` \`select.menuBorder\`, que 60407e3 dejo igual.`
);
if (panel) {
    console.log(`[NOTA] Panel de sugerencias: borde ${panel.borde}, fondo ${panel.fondo}, sombra ${panel.sombra}.`
        + ` Se mide y se anota; no se le exige el 3:1 del contorno de control.`);
}

console.log(`Failures: ${failures}`);
process.exit(failures === 0 ? 0 : 1);
