const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');

/**
 * LA HOJA ESCRITA DENTRO DE LA VISTA DEJA DE DECIDIR LA PIEL DEL CAMPO
 * — medido en un navegador, antes y despues, con la hoja real y la
 * ascendencia real.
 *
 * ---------------------------------------------------------------------------
 * QUE MIDE, Y POR QUE NINGUNA PRUEBA DE CADENA VALDRIA
 * ---------------------------------------------------------------------------
 * Tres superficies del core pintaban sus campos con un `<style>` escrito
 * DENTRO de la propia vista. Una regla sin capa gana a `@layer components`
 * -donde vive `.ui-field`- y a `@layer utilities`, asi que anadir la primitiva
 * a esos campos no cambiaba quien mandaba: cambiaba el `min-height` y nada
 * mas. Eso es adopcion falsa, y una guarda que solo contara clases la habria
 * dado por buena.
 *
 * Aqui se mide el pixel. Cada escena monta el contenedor real -`.df-node .box`,
 * `.billing-new-document__context`, `.core-pines-choice`, el asistente inicial
 * de `admin.php`- con la hoja de la vista inlineada VERBATIM desde el fichero
 * y las cuatro hojas de la aplicacion enlazadas. Lo que se compara es lo que
 * el navegador resuelve.
 *
 * ---------------------------------------------------------------------------
 * TRES COMPROBACIONES, Y LA TERCERA ES LA QUE IMPORTA
 * ---------------------------------------------------------------------------
 * 1. LO QUE NO SE TOCO NO SE MOVIO. Las escenas declaradas intactas se
 *    comparan contra `..._baseline.json`, grabado de HEAD antes de tocar una
 *    clase. Se conserva su geometria y su cascada local; color, fondo y
 *    familia son tokens globales de Theme V2 y pueden evolucionar para toda
 *    la aplicacion sin convertir esta prueba de geometria en un bloqueo.
 * 2. LO QUE SE MIGRO ESTA DONDE SE DIJO. Todas las escenas se comparan contra
 *    `..._expected.json`. El informe imprime SIEMPRE el antes -> despues de
 *    cada propiedad que cambio, para que la revision vea el movimiento en vez
 *    de tener que creerselo.
 * 3. NO HAY ADOPCION FALSA. Todo campo que lleve `.ui-field` tiene que medir
 *    lo que la primitiva prescribe -relleno de `ui_field_geometry()`, alto de
 *    `--ds-component-input-height`, radio y fondo del token-. Si una hoja de
 *    vista le sigue decidiendo el relleno o el alto, la clase estara puesta y
 *    esta comprobacion fallara igual.
 *
 * ---------------------------------------------------------------------------
 * COMO SE REGRABA
 * ---------------------------------------------------------------------------
 *     node tests/ui_field_view_stylesheet_geometry_render_test.js --record
 *
 * reescribe SOLO `..._expected.json`. El `_baseline.json` es historia: no se
 * regraba nunca, porque es la unica prueba de que la pantalla de HEAD medía
 * lo que este lote dice que medía.
 */

const root = path.resolve(__dirname, '..');
const fixture = path.join(root, 'tests/fixtures/ui_field_view_stylesheet_geometry.php');
const baselinePath = path.join(root, 'tests/fixtures/ui_field_view_stylesheet_geometry_baseline.json');
const expectedPath = path.join(root, 'tests/fixtures/ui_field_view_stylesheet_geometry_expected.json');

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
    console.log('ui_field_view_stylesheet_geometry_render_test: SKIPPED (no hay binario de Chromium para resolver la cascada)');
    process.exit(0);
}

let failures = 0;
const assert = (condition, message) => {
    console.log(`${condition ? '[PASS]' : '[FAIL]'} ${message}`);
    if (!condition) {
        failures += 1;
    }
};

/*
 * ESCENAS QUE NO PUEDEN MOVERSE NI UN PIXEL.
 *
 * Son las que este lote NO migro, y cada una lleva escrito por que. Se
 * comparan contra el estado de HEAD, no contra el esperado: si un dia alguien
 * acota o retira una regla de mas, aqui se ve.
 */
const intactas = {
    'triggers/vb-simple-fields':
        'Los campos de accion del constructor simple los construye `actionFieldsHtml`, la MISMA funcion que rellena el nodo de Drawflow. Una sola cadena de clases no puede servir dos geometrias (14 px/10 px aqui, 12 px/8 px en el nodo), asi que no migran y su piel sigue saliendo de la hoja.',
    'triggers/df-node-box':
        'El nodo de Drawflow comparte plantilla con el constructor simple y ademas su alto decide donde caen los conectores del lienzo. No migra en este lote.',
    'facturacion/client-search-shell':
        'Ya estaba migrado. Lo que cambio es de DONDE sale su relleno izquierdo -antes `padding-left: 2.6rem !important` en la hoja, ahora la utilidad `pl-[2.6rem]` en el marcado-, y el valor es el mismo: 41,6 px. Que esta escena no se mueva es la prueba de que cambiar el origen no cambio el pixel.',
    'admin/spotlight':
        'El buscador global NO es una caja de campo: es un `input` transparente y sin contorno dentro de la fila de la cabecera del panel, 20 px de alto. La caja es el panel. Migrarlo le pondria borde, fondo, radio y 40 px de alto donde hoy no hay ninguna caja.',
    'corechat/search-box':
        'El buscador de CoreChat tampoco es una caja de campo, y esta escena es la MEDIDA de esa afirmacion: `.corechat-search-box__input` declara `border: none` y `background: transparent`, y MEDIDO sale con 0 px de borde y 0 de relleno. La caja que el usuario ve es la cascara `.corechat-search-box`, que trae 1 px de borde, radio de 999 px, fondo propio y 2,6 rem de alto. Migrarlo meteria una segunda caja dentro de la primera. Mismo criterio que `admin/spotlight`.',
};

const probe = `
  var s = document.createElement('style');
  s.textContent = '*{transition:none !important;animation:none !important}';
  document.head.appendChild(s);

  var raiz = getComputedStyle(document.documentElement);
  var tokens = {
    actionPrimary: raiz.getPropertyValue('--ds-semantic-action-primary').trim(),
    inputBorder: raiz.getPropertyValue('--ds-component-input-border').trim()
  };

  var campos = [];
  document.querySelectorAll('[data-campo]').forEach(function (envoltorio) {
    var el = document.querySelector('[data-vsg="' + envoltorio.getAttribute('data-campo') + '"]');
    if (!el) { return; }
    var cs = getComputedStyle(el);
    var r = el.getBoundingClientRect();
    campos.push({
      escena: envoltorio.closest('[data-escena]').getAttribute('data-escena'),
      campo: envoltorio.getAttribute('data-campo'),
      tag: envoltorio.getAttribute('data-tag'),
      // El TIPO, no solo la etiqueta: file y color son dos variantes de input
      // con geometria propia, y sin leerlo aqui la comprobacion de adopcion
      // falsa las juzga con la regla de text.
      tipo: (el.getAttribute('type') || '').toLowerCase(),
      clase: el.getAttribute('class') || '',
      alto: Math.round(r.height * 100) / 100,
      minAlto: cs.minHeight,
      pt: cs.paddingTop, pr: cs.paddingRight, pb: cs.paddingBottom, pl: cs.paddingLeft,
      bw: cs.borderTopWidth, bc: cs.borderTopColor, radio: cs.borderTopLeftRadius,
      fondo: cs.backgroundColor, cuerpo: cs.fontSize, color: cs.color, display: cs.display,
      acento: cs.accentColor,
      /*
       * LA TIPOGRAFIA COMPLETA, NO SOLO EL CUERPO.
       *
       * La clase .label-mono decide CUATRO propiedades y el sondeo solo leia
       * una. Con el cuerpo a secas, una clase ajena que solo cambiara la
       * familia o las versalitas -y las hay- seguiria pasando por adopcion
       * buena.
       */
      familia: cs.fontFamily, interletraje: cs.letterSpacing, versalitas: cs.textTransform
    });
  });

  /*
   * QUIEN MANDA EN EL ACENTO, PROBADO MOVIENDO EL TOKEN.
   *
   * --color-tertiary y semantic.action.primary resuelven al MISMO #2F63D9 en
   * el tema publicado, asi que comparar el color resultante NO distingue
   * quien lo decide: seria exactamente la clase de prueba que pasa por el
   * motivo equivocado. Aqui se SEPARAN los dos tokens -uno rojo, otro verde-
   * y se vuelve a leer la casilla: verde significa que manda la primitiva,
   * rojo que manda la hoja. COMPROBADO que discrimina: quitandole el
   * :not(.ui-field) a la regla de admin.php la medida pasa a rojo y esta
   * comprobacion falla.
   */
  document.documentElement.style.setProperty('--color-tertiary', 'rgb(200, 0, 0)');
  document.documentElement.style.setProperty('--ds-semantic-action-primary', 'rgb(0, 200, 0)');
  campos.forEach(function (c) {
    var el = document.querySelector('[data-vsg="' + c.campo + '"]');
    c.acentoSigueAlToken = getComputedStyle(el).accentColor === 'rgb(0, 200, 0)';
  });
  document.documentElement.style.removeProperty('--color-tertiary');
  document.documentElement.style.removeProperty('--ds-semantic-action-primary');

  var cajas = [];
  document.querySelectorAll('[data-rejilla]').forEach(function (el) {
    var cs = getComputedStyle(el);
    var r = el.getBoundingClientRect();
    cajas.push({
      rejilla: el.getAttribute('data-rejilla'),
      alto: Math.round(r.height * 100) / 100,
      ancho: Math.round(r.width * 100) / 100,
      display: cs.display, columnas: cs.gridTemplateColumns, hueco: cs.gap,
      pad: cs.paddingTop + '/' + cs.paddingRight + '/' + cs.paddingBottom + '/' + cs.paddingLeft,
      bw: cs.borderTopWidth, radio: cs.borderTopLeftRadius, fondo: cs.backgroundColor
    });
  });

  /*
   * LOS TESTIGOS DE FUERA DE LOS CAMPOS. Se leen las MISMAS cuatro
   * propiedades tipograficas, para poder afirmar con una medida que el lote
   * de .label-mono no movio lo que la clase viste fuera de los 27 campos.
   */
  var referencia = {};
  document.querySelectorAll('[data-referencia]').forEach(function (el) {
    var cs = getComputedStyle(el);
    referencia[el.getAttribute('data-referencia')] = {
      familia: cs.fontFamily, interletraje: cs.letterSpacing,
      versalitas: cs.textTransform, cuerpo: cs.fontSize
    };
  });

  var testigos = [];
  document.querySelectorAll('[data-testigo]').forEach(function (el) {
    var cs = getComputedStyle(el);
    testigos.push({
      testigo: el.getAttribute('data-testigo'),
      cuerpo: cs.fontSize, familia: cs.fontFamily,
      interletraje: cs.letterSpacing, versalitas: cs.textTransform,
      peso: cs.fontWeight, color: cs.color
    });
  });

  document.getElementById('probe-out').textContent = JSON.stringify({ campos: campos, cajas: cajas, testigos: testigos, referencia: referencia, tokens: tokens });
`;

let page;
try {
    page = execFileSync('php', [fixture, 'page'], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 });
} catch (error) {
    assert(false, `La fixture no pudo montar las escenas: ${String(error.stderr || error.message).trim()}`);
    console.log(`Failures: ${failures}`);
    process.exit(1);
}
page = page.replace('</body>', `<script>window.addEventListener('load', function () {${probe}});</script></body>`);
const file = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'campo-hoja-')), 'page.html');
fs.writeFileSync(file, page);
const dom = execFileSync(chromium, [
    '--headless=new', '--disable-gpu', '--no-sandbox', '--hide-scrollbars',
    '--window-size=1440,1400', '--virtual-time-budget=6000', '--dump-dom', `file://${file}`,
], { encoding: 'utf8', maxBuffer: 128 * 1024 * 1024, stdio: ['ignore', 'pipe', 'ignore'] });
const match = dom.match(/<pre id="probe-out"[^>]*>([\s\S]*?)<\/pre>/);
if (!match || match[1].trim() === '') {
    throw new Error('El navegador no devolvio medidas.');
}
const medido = JSON.parse(match[1]
    .replace(/&quot;/g, '"').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>'));

const PROPS_CAMPO = ['tag', 'alto', 'minAlto', 'pt', 'pr', 'pb', 'pl', 'bw', 'bc', 'radio', 'fondo', 'cuerpo', 'color', 'display', 'familia', 'interletraje', 'versalitas'];
const PROPS_CAJA = ['alto', 'ancho', 'display', 'columnas', 'hueco', 'pad', 'bw', 'radio', 'fondo'];
const PROPS_TESTIGO = ['cuerpo', 'familia', 'interletraje', 'versalitas', 'peso', 'color'];
const PROPS_GEOMETRIA_CAMPO = ['tag', 'alto', 'minAlto', 'pt', 'pr', 'pb', 'pl', 'bw', 'radio', 'display'];
const PROPS_GEOMETRIA_CAJA = ['alto', 'ancho', 'display', 'columnas', 'hueco', 'pad', 'bw', 'radio'];
const PROPS_TESTIGO_LOCAL = ['cuerpo', 'interletraje', 'versalitas', 'peso'];

const hexARgb = (color) => {
    const limpio = String(color).trim().replace(/^#/, '');
    if (!/^[0-9a-f]{6}$/i.test(limpio)) {
        throw new Error(`Token de color no hexadecimal: ${color}`);
    }
    const numero = Number.parseInt(limpio, 16);
    return `rgb(${(numero >> 16) & 255}, ${(numero >> 8) & 255}, ${numero & 255})`;
};

const aMapa = (lectura) => {
    const campos = {};
    const cajas = {};
    for (const c of lectura.campos) {
        campos[`${c.escena}#${c.campo}`] = Object.fromEntries(PROPS_CAMPO.map((p) => [p, c[p]]));
    }
    for (const c of lectura.cajas) {
        cajas[c.rejilla] = Object.fromEntries(PROPS_CAJA.map((p) => [p, c[p]]));
    }
    const testigos = {};
    for (const c of (lectura.testigos || [])) {
        testigos[c.testigo] = Object.fromEntries(PROPS_TESTIGO.map((p) => [p, c[p]]));
    }
    return { campos, cajas, testigos };
};

const ahora = aMapa(medido);

if (process.argv.includes('--record')) {
    fs.writeFileSync(expectedPath, `${JSON.stringify(ahora, null, 2)}\n`);
    console.log(`Grabadas ${Object.keys(ahora.campos).length} medidas de campo y ${Object.keys(ahora.cajas).length} de contenedor en ${path.relative(root, expectedPath)}`);
    process.exit(0);
}

const baseline = JSON.parse(fs.readFileSync(baselinePath, 'utf8'));
const esperado = JSON.parse(fs.readFileSync(expectedPath, 'utf8'));

/* -------------------------------------------------------------------------
 * 0. La muestra sigue siendo la muestra.
 * ---------------------------------------------------------------------- */

assert(
    Object.keys(ahora.campos).length === Object.keys(esperado.campos).length
        && Object.keys(ahora.campos).length >= 50,
    `Se miden todos los campos declarados (${Object.keys(ahora.campos).length}; esperados ${Object.keys(esperado.campos).length}, minimo 50).`
);
assert(
    Object.keys(ahora.cajas).length === Object.keys(esperado.cajas).length,
    `Se miden todos los contenedores declarados (${Object.keys(ahora.cajas).length}).`
);

/* -------------------------------------------------------------------------
 * 1. Lo que no se toco no se movio.
 * ---------------------------------------------------------------------- */

for (const [escena, motivo] of Object.entries(intactas)) {
    const claves = Object.keys(baseline.campos).filter((k) => k.startsWith(`${escena}#`));
    const movidos = [];
    for (const k of claves) {
        for (const p of PROPS_GEOMETRIA_CAMPO) {
            if (baseline.campos[k][p] === undefined) { continue; }
            if (String(baseline.campos[k][p]) !== String((ahora.campos[k] || {})[p])) {
                movidos.push(`${k} ${p}: ${baseline.campos[k][p]} -> ${(ahora.campos[k] || {})[p]}`);
            }
        }
    }
    const cajaMovida = PROPS_GEOMETRIA_CAJA.filter(
        (p) => String((baseline.cajas[escena] || {})[p]) !== String((ahora.cajas[escena] || {})[p])
    );
    assert(
        claves.length > 0 && movidos.length === 0 && cajaMovida.length === 0,
        `INTACTA ${escena} (${claves.length} campos): identica a HEAD.`
            + (movidos.length === 0 && cajaMovida.length === 0 ? '' : ` Movido: ${movidos.slice(0, 6).join(' | ')}`)
            + (cajaMovida.length === 0 ? '' : ` Contenedor: ${cajaMovida.join(', ')}`)
    );
    console.log(`       ${motivo}`);
}

/* -------------------------------------------------------------------------
 * 2. Lo que se migro esta donde se dijo, y el antes -> despues se imprime.
 * ---------------------------------------------------------------------- */

const desviados = [];
for (const k of Object.keys(esperado.campos)) {
    for (const p of PROPS_CAMPO) {
        if (String(esperado.campos[k][p]) !== String((ahora.campos[k] || {})[p])) {
            desviados.push(`${k} ${p}: esperado ${esperado.campos[k][p]}, medido ${(ahora.campos[k] || {})[p]}`);
        }
    }
}
assert(
    desviados.length === 0,
    `Cada campo mide lo declarado (${Object.keys(esperado.campos).length} campos).`
        + (desviados.length === 0 ? '' : ` Desviados ${desviados.length}: ${desviados.slice(0, 8).join(' | ')}`)
);

const desviadasCajas = [];
for (const k of Object.keys(esperado.cajas)) {
    for (const p of PROPS_CAJA) {
        if (String(esperado.cajas[k][p]) !== String((ahora.cajas[k] || {})[p])) {
            desviadasCajas.push(`${k} ${p}: esperado ${esperado.cajas[k][p]}, medido ${(ahora.cajas[k] || {})[p]}`);
        }
    }
}
assert(
    desviadasCajas.length === 0,
    `Cada contenedor mide lo declarado (${Object.keys(esperado.cajas).length} rejillas).`
        + (desviadasCajas.length === 0 ? '' : ` Desviados: ${desviadasCajas.slice(0, 8).join(' | ')}`)
);

console.log('[INFORME] Movimiento medido de HEAD a hoy, propiedad a propiedad:');
let camposMovidos = 0;
for (const k of Object.keys(baseline.campos)) {
    /*
     * SOLO SE COMPARAN LAS PROPIEDADES QUE EL BASELINE GRABO. `familia`,
     * `interletraje` y `versalitas` se anadieron al sondeo en el lote de
     * `.label-mono`, asi que los campos migrados en lotes ANTERIORES no las
     * tienen grabadas: su valor de entonces ya no se puede medir. Inventarlo
     * con la lectura de hoy convertiria el baseline en una tautologia.
     */
    const cambios = PROPS_CAMPO
        .filter((p) => baseline.campos[k][p] !== undefined)
        .filter((p) => String(baseline.campos[k][p]) !== String((esperado.campos[k] || {})[p]))
        .map((p) => `${p} ${baseline.campos[k][p]} -> ${esperado.campos[k][p]}`);
    if (cambios.length > 0) {
        camposMovidos += 1;
        console.log(`          ${k}: ${cambios.join('; ')}`);
    }
}
for (const k of Object.keys(baseline.cajas)) {
    const cambios = PROPS_CAJA
        .filter((p) => String(baseline.cajas[k][p]) !== String((esperado.cajas[k] || {})[p]))
        .map((p) => `${p} ${baseline.cajas[k][p]} -> ${esperado.cajas[k][p]}`);
    if (cambios.length > 0) {
        console.log(`          CONTENEDOR ${k}: ${cambios.join('; ')}`);
    }
}
console.log(`[INFORME] ${camposMovidos} de ${Object.keys(baseline.campos).length} campos medidos cambiaron de geometria.`);

/* -------------------------------------------------------------------------
 * 3. NO HAY ADOPCION FALSA.
 *
 * La comprobacion que da sentido al lote. Un campo con `.ui-field` puesta
 * cuya caja siga saliendo de la hoja de la vista mide distinto de lo que la
 * primitiva prescribe, y aqui se ve aunque la clase este.
 *
 * Los valores salen de `ui_field_geometry()` en `helpers.php`:
 *   text/textarea md  px-3 py-2  -> 12/8 px,  text-sm  -> 14 px
 *   select        md  pl-3 pr-8  -> 12/32 px
 *   choice        md  size-18    -> 18x18, sin alto de campo
 * y el alto de `--ds-component-input-height` (2.5rem = 40 px).
 * ---------------------------------------------------------------------- */

/*
 * EL RELLENO SE INDEXA POR VARIANTE, NO POR ETIQUETA. Y LA CORRECCION TIENE
 * MOTIVO MEDIDO.
 *
 * Esta tabla se escribio cuando en las escenas solo habia `text`, `textarea`,
 * `select` y `choice`, asi que bastaba mirar el nombre de la etiqueta y todo
 * `<input>` caia en `text`. La primera escena con un `input type="file"` -el
 * adjunto del panel de correo- puso la comprobacion ROJA SIN NINGUN DEFECTO:
 * `ui_field_geometry()['file']['md']` es `px-3 py-1.5`, o sea 6 px arriba y
 * abajo, y la tabla le exigia los 8 px de `text`. El campo media EXACTAMENTE
 * lo que la primitiva prescribe para su variante.
 *
 * Es la septima prueba de esta serie que falla por el motivo equivocado y la
 * segunda que lo hace poniendose roja en vez de verde. El arreglo no es anadir
 * una excepcion para ese campo: es que la clasificacion siga a
 * `ui_field_geometry()`, que es por VARIANTE. Y una variante que no este en la
 * tabla ya no cae a `text` en silencio: se declara como fallo, para que la
 * proxima laguna se vea en vez de juzgarse con la regla de otro.
 */
/*
 * LA NOVENA PRUEBA POR EL MOTIVO EQUIVOCADO, Y ES LA MISMA LECCION UNA TERCERA
 * VEZ.
 *
 * La septima se arreglo haciendo que la tabla siguiera a `ui_field_geometry()`
 * POR VARIANTE. Pero `ui_field_geometry()` tiene DOS EJES, variante y escalon,
 * y esta tabla solo copio uno: sus cinco filas eran los valores de `md`. Toda
 * escena tenia campos `md`, asi que el defecto no se veia; el primer campo
 * `sm` de una escena -los cinco de la fila en linea de CoreChat, que es
 * exactamente para lo que existe ese escalon- la habria puesto ROJA midiendo
 * el relleno que la primitiva prescribe.
 *
 * El arreglo no es exceptuar esos campos: es que la tabla tenga los dos ejes,
 * y que el alto y el cuerpo exigidos salgan del escalon en vez de estar
 * escritos a mano. Un escalon que no este en la tabla se declara como fallo,
 * igual que una variante que no este.
 */
const relleno = {
    text: {
        md: { pt: '8px', pr: '12px', pb: '8px', pl: '12px' },
        sm: { pt: '4px', pr: '10px', pb: '4px', pl: '10px' },
    },
    textarea: {
        md: { pt: '8px', pr: '12px', pb: '8px', pl: '12px' },
        sm: { pt: '4px', pr: '10px', pb: '4px', pl: '10px' },
    },
    select: {
        md: { pt: '8px', pr: '32px', pb: '8px', pl: '12px' },
        sm: { pt: '4px', pr: '28px', pb: '4px', pl: '10px' },
    },
    file: {
        md: { pt: '6px', pr: '12px', pb: '6px', pl: '12px' },
        sm: { pt: '4px', pr: '10px', pb: '4px', pl: '10px' },
    },
    color: {
        md: { pt: '4px', pr: '4px', pb: '4px', pl: '4px' },
        sm: { pt: '2px', pr: '2px', pb: '2px', pl: '2px' },
    },
};

/* El otro eje: `.ui-field--sm` baja el suelo a 2rem y el cuerpo a `text-xs`. */
const escalon = {
    md: { minAlto: '40px', cuerpo: '14px' },
    sm: { minAlto: '32px', cuerpo: '12px' },
};

/** La variante de `ui_field_classes()` que le toca a un campo medido. */
const varianteDe = (c) => {
    if (c.tag === 'select') return 'select';
    if (c.tag === 'textarea') return 'textarea';
    if (c.tipo === 'file' || c.tipo === 'color') return c.tipo;
    return 'text';
};
/** El escalon, leido de la clase que emite la propia primitiva. */
const escalonDe = (c) => (/(^|\s)ui-field--sm(\s|$)/.test(c.clase) ? 'sm' : 'md');
/*
 * DOS CAMPOS DECLARAN UN RELLENO LATERAL PROPIO, Y NO ES UNA EXCEPCION A LA
 * REGLA: es la regla. `pl-9` y `pl-[2.6rem]` son utilidades escritas EN EL
 * MARCADO, al lado de la primitiva; lo que este lote retira es que ese hueco
 * lo decidiera una hoja. El hueco existe porque los dos llevan una lupa
 * dibujada encima.
 */
const huecoDeIcono = {
    'admin/launchpad-search#vsg-admin-launchpad-search-0': { pl: '36px' },
    'facturacion/client-search-shell#vsg-facturacion-client-search-shell-0': { pl: '41.6px' },
    /*
     * El buscador del catalogo tiene adorno a LOS DOS LADOS: la lupa a la
     * izquierda y el aspa de limpiar a la derecha. Los dos huecos los escribia
     * `crm-compact-base.css`; desde este lote los escribe el marcado con
     * `pl-9 pr-10`, y miden lo mismo que median: 36 y 40 px.
     */
    'topbar/store-search#vsg-topbar-store-search-0': { pl: '36px', pr: '40px' },
    /*
     * LOS DOS BUSCADORES DE LISTA LLEVAN LA LUPA A LA DERECHA, no a la
     * izquierda: su `<div class="absolute right-3 ...">` va DESPUES del campo.
     * Por eso el hueco es `pr-9` (36 px) y no `pl-9`. Es el mismo caso que los
     * tres de arriba -una utilidad escrita EN EL MARCADO, al lado de la
     * primitiva- y no lo que este lote retira, que es que la tipografia se la
     * decidiera una clase ajena.
     */
    'labelmono/clientes-buscador#vsg-labelmono-clientes-buscador-0': { pr: '36px' },
    'labelmono/prospectos-buscador#vsg-labelmono-prospectos-buscador-0': { pr: '36px' },
};

const ACENTO_PRIMITIVA = hexARgb(medido.tokens.actionPrimary);
const BORDE_PRIMITIVA = hexARgb(medido.tokens.inputBorder);
const migrados = medido.campos.filter((c) => /(^|\s)ui-field(\s|$)/.test(c.clase));
assert(
    migrados.length >= 30,
    `La muestra cubre los campos migrados por este lote (${migrados.length} con la primitiva de ${medido.campos.length} medidos).`
);

const falsos = [];
for (const c of migrados) {
    const k = `${c.escena}#${c.campo}`;
    const esChoice = /ui-field--choice/.test(c.clase);
    if (esChoice) {
        if (c.alto !== 18 || c.minAlto !== '0px') {
            falsos.push(`${k}: casilla ${c.alto}px con min-height ${c.minAlto}; la primitiva pide 18px y min-height 0`);
        }
        /*
         * EL ACENTO ES LA PIEL DE UNA CASILLA. No tiene borde ni relleno que
         * comparar: lo unico que la identifica cuando esta marcada es el color
         * que pinta `accent-color`. `admin.php` lo decidia para TODA casilla
         * del workspace con `body.admin-workspace input[type="checkbox"]`, una
         * regla sin capa que ganaba a la utilidad de la primitiva; desde este
         * lote va acotada. El valor que se exige es el que resuelve
         * `semantic.action.primary` en el tema publicado.
         */
        if (c.acento !== ACENTO_PRIMITIVA) {
            falsos.push(`${k}: acento ${c.acento}, la primitiva pide ${ACENTO_PRIMITIVA} (semantic.action.primary)`);
        }
        if (c.acentoSigueAlToken !== true) {
            falsos.push(`${k}: el acento NO sigue a semantic.action.primary; lo decide otra hoja aunque el color coincida hoy`);
        }
        continue;
    }
    const variante = varianteDe(c);
    const paso = escalonDe(c);
    if (relleno[variante] === undefined || relleno[variante][paso] === undefined || escalon[paso] === undefined) {
        falsos.push(`${k}: variante ${variante} en escalon ${paso} sin relleno declarado en esta prueba; no se puede juzgar su adopcion`);
        continue;
    }
    const esperadoRelleno = { ...relleno[variante][paso] };
    Object.assign(esperadoRelleno, huecoDeIcono[k] || {});
    for (const p of ['pt', 'pr', 'pb', 'pl']) {
        if (c[p] !== esperadoRelleno[p]) {
            falsos.push(`${k}: ${p} = ${c[p]}, la primitiva pide ${esperadoRelleno[p]} (la hoja de la vista le sigue decidiendo el relleno)`);
        }
    }
    /*
     * -------------------------------------------------------------------
     * EL CUERPO QUE EL AUTOR ESCRIBE AL LADO SE RESPETA, Y SE EXIGE.
     * -------------------------------------------------------------------
     *
     * LA UNDECIMA PRUEBA ROJA POR EL MOTIVO EQUIVOCADO de la serie, y esta
     * vez la culpa era de aqui. Esta linea exigia a TODO campo migrado el
     * cuerpo de su escalon, y `ui_field_primitive_contract_test.php` dice
     * desde el lote 1 lo contrario: las areas de codigo bajan a `text-xs`
     * con una utilidad al lado y GANAN por orden de emision. Al medir por
     * primera vez esas areas -las ocho de JSON de `configuracion_api.php`
     * entre ellas- salieron 14 falsos que no lo eran: median 12 px porque
     * su marcado pide 12 px.
     *
     * El arreglo no es exceptuarlas -seria la cuarta vez que se rechaza esa
     * salida en este fichero-: es que lo esperado siga al MARCADO. La
     * primitiva emite exactamente una utilidad de cuerpo por escalon
     * (`text-sm` en md, `text-xs` en sm); cualquier OTRA que el campo lleve
     * es del autor, y entonces lo que se exige es lo que esa utilidad mide
     * por si sola, leido de la referencia que emite la fixture.
     *
     * SIGUE SIENDO ESTRICTO: si la utilidad del autor perdiera -que es
     * justo lo que le pasaba a `font-mono`-, el campo mediria el cuerpo de
     * la primitiva, la referencia otro, y esto se pondria rojo. Dos
     * utilidades de cuerpo del autor en el mismo campo tampoco pasan: el
     * ganador lo decidiria el orden de emision y no el autor.
     */
    const UTIL_CUERPO = /^(text-(?:xs|sm|base|lg|\d?xl)|text-\[\d+(?:\.\d+)?(?:px|rem|em)\])$/;
    const cuerpoDeLaPrimitiva = paso === 'sm' ? 'text-xs' : 'text-sm';
    const cuerposDelAutor = c.clase.split(/\s+/)
        .filter((u) => UTIL_CUERPO.test(u) && u !== cuerpoDeLaPrimitiva);
    if (cuerposDelAutor.length > 1) {
        falsos.push(`${k}: declara ${cuerposDelAutor.join(' y ')}; con dos cuerpos el ganador lo decide el orden de emision, no el autor`);
    } else if (cuerposDelAutor.length === 1) {
        const refUtil = medido.referencia[`util:${cuerposDelAutor[0]}`];
        if (refUtil === undefined) {
            falsos.push(`${k}: declara ${cuerposDelAutor[0]} y la fixture no emitio referencia de esa utilidad; no se puede juzgar su cuerpo`);
        } else if (c.cuerpo !== refUtil.cuerpo) {
            falsos.push(`${k}: cuerpo ${c.cuerpo}, y su marcado declara ${cuerposDelAutor[0]} que mide ${refUtil.cuerpo}. La utilidad esta ESCRITA pero no llega`);
        }
    } else if (c.cuerpo !== escalon[paso].cuerpo) {
        falsos.push(`${k}: cuerpo ${c.cuerpo}, la primitiva pide ${escalon[paso].cuerpo} en escalon ${paso}`);
    }
    // `textarea` resuelve su alto por filas; el resto por el token.
    if (c.tag !== 'textarea' && c.minAlto !== escalon[paso].minAlto) {
        falsos.push(`${k}: min-height ${c.minAlto}, la primitiva pide ${escalon[paso].minAlto} en escalon ${paso}`);
    }
    /*
     * -------------------------------------------------------------------
     * LA COMPROBACION QUE FALTABA: LA TIPOGRAFIA TAMBIEN ES PIEL.
     * -------------------------------------------------------------------
     *
     * Hasta este lote aqui solo se miraba el CUERPO. Con eso, un campo con
     * la primitiva puesta y una clase ajena al lado que le cambiara la
     * FAMILIA, el INTERLETRAJE o las VERSALITAS pasaba por adopcion buena.
     *
     * Y no era hipotetico: .label-mono -declarada en el <style> SIN CAPA de
     * admin.php, o sea ganando a @layer components y a @layer utilities-
     * decidia las cuatro propiedades en 27 campos YA MIGRADOS de 11 vistas.
     * MEDIDO en HEAD, los 27 iguales: 11,52 px en la familia de etiqueta,
     * 0,9216 px de interletraje y VERSALITAS, donde la primitiva pide 14 px
     * en la de cuerpo, interletraje normal y sin transformar. Toda la serie
     * los dio por migrados.
     *
     * Lo esperado NO va escrito a mano: sale de `referencia`, un campo que
     * lleva exactamente lo que emite `ui_field_classes()` y nada mas. Asi la
     * prueba compara contra la primitiva, no contra un tema.
     */
    /*
     * -------------------------------------------------------------------
     * RECONOCIDA O IGNORADA: LA FAMILIA SE JUZGA CONTRA LO QUE LA PRIMITIVA
     * DECLARA PARA ESE CAMPO, NO CONTRA UNA SOLA REFERENCIA.
     * -------------------------------------------------------------------
     *
     * Con una unica referencia -la de cuerpo- esta comprobacion tenia un
     * punto ciego del tamano del defecto que buscaba: 18 campos escribian
     * `font-mono` al lado de la primitiva, NO la recibian -`.font-sans` se
     * emite despues- y por eso median EXACTAMENTE lo que la referencia. La
     * prueba los daba por buenos precisamente porque su intencion estaba
     * inerte. Medir mas fino no lo habria visto: en el pixel, una familia
     * ignorada y una familia que nunca se pidio son la misma cosa.
     *
     * Asi que aqui se leen las dos caras:
     *
     *  a) EL PIXEL, contra la referencia del EJE que el campo declara. El
     *     marcador `ui-field--mono` -que no pinta nada y existe solo para
     *     esto- dice cual de las dos referencias le toca.
     *  b) EL MARCADO. Toda utilidad de familia que el campo lleve y que la
     *     primitiva NO haya emitido es intencion IGNORADA: esta escrita,
     *     pierde por orden de emision y nadie se entera. Es un fallo aunque
     *     el pixel salga perfecto.
     *
     * ESTO NO DEBILITA LA CAZA DE ADOPCION FALSA, LA ENSANCHA. (a) sigue
     * cogiendo cualquier REGLA que le decida la familia a un campo -que es
     * como se cazo `.label-mono`, declarada en el `<style>` sin capa de
     * `admin.php`-, porque una regla ajena hace medir distinto de la
     * referencia sea cual sea el eje. Devolverle `label-mono` a un campo
     * mono lo sigue poniendo rojo en cuerpo, interletraje y versalitas. Lo
     * que (b) anade es el caso contrario, que (a) sola no puede ver.
     */
    const familiaEmitida = /(^|\s)ui-field--mono(\s|$)/.test(c.clase) ? 'font-mono' : 'font-sans';
    const patron = medido.referencia[
        familiaEmitida === 'font-mono'
            ? (paso === 'sm' ? 'mono-sm' : 'mono-md')
            : (paso === 'sm' ? 'select-sm' : 'text-md')
    ] || {};
    if (patron.familia === undefined) {
        falsos.push(`${k}: no hay referencia de la primitiva para el escalon ${paso} en familia ${familiaEmitida}; no se puede juzgar su tipografia`);
    } else {
        if (c.familia !== patron.familia) {
            falsos.push(`${k}: familia ${c.familia}, la primitiva pide ${patron.familia} para ${familiaEmitida} (se la decide una clase ajena)`);
        }
        if (c.interletraje !== patron.interletraje) {
            falsos.push(`${k}: interletraje ${c.interletraje}, la primitiva pide ${patron.interletraje} (se lo decide una clase ajena)`);
        }
        /*
         * LA CAJA DEL TEXTO, CON EL MISMO CRITERIO QUE EL CUERPO. La
         * primitiva NO declara `text-transform` en el campo -solo en la
         * etiqueta-, asi que cualquier utilidad de caja que el campo lleve
         * es del autor y tiene que llegar. El IBAN y el BIC de
         * `configuracion_facturacion.php` la llevan, y son otros dos de los
         * catorce falsos que no lo eran.
         */
        const UTIL_CAJA = /^(uppercase|lowercase|capitalize|normal-case)$/;
        const cajasDelAutor = c.clase.split(/\s+/).filter((u) => UTIL_CAJA.test(u));
        if (cajasDelAutor.length > 1) {
            falsos.push(`${k}: declara ${cajasDelAutor.join(' y ')}; con dos el ganador lo decide el orden de emision`);
        } else if (cajasDelAutor.length === 1) {
            const refCaja = medido.referencia[`util:${cajasDelAutor[0]}`];
            if (refCaja === undefined) {
                falsos.push(`${k}: declara ${cajasDelAutor[0]} y la fixture no emitio referencia de esa utilidad; no se puede juzgar su caja`);
            } else if (c.versalitas !== refCaja.versalitas) {
                falsos.push(`${k}: text-transform ${c.versalitas}, y su marcado declara ${cajasDelAutor[0]} que da ${refCaja.versalitas}. La utilidad esta ESCRITA pero no llega`);
            }
        } else if (c.versalitas !== patron.versalitas) {
            falsos.push(`${k}: text-transform ${c.versalitas}, la primitiva pide ${patron.versalitas} (se lo decide una clase ajena)`);
        }
    }
    const declaradas = [...new Set((c.clase.match(/(?:^|\s)(font-(?:sans|mono|serif)|font-\[[^\]]*\])(?=\s|$)/g) || [])
        .map((u) => u.trim()))];
    const ignoradas = declaradas.filter((u) => u !== familiaEmitida);
    if (ignoradas.length > 0) {
        falsos.push(
            `${k}: declara ${ignoradas.join(' ')} y la primitiva emite ${familiaEmitida}, `
            + 'que gana por orden de emision. La familia esta ESCRITA pero IGNORADA; '
            + `se pide con el eje: ui_field_classes(..., 'mono')`
        );
    }
    if (c.radio !== '6px') {
        falsos.push(`${k}: radio ${c.radio}, el token pide 6px`);
    }
    if (c.bw !== '1px') {
        falsos.push(`${k}: borde de ${c.bw}; un campo sin contorno no se identifica`);
    }
    if (c.bc !== BORDE_PRIMITIVA) {
        falsos.push(`${k}: borde ${c.bc}, el token de campo es ${medido.tokens.inputBorder}`);
    }
}

assert(
    falsos.length === 0,
    `NINGUN campo migrado tiene adopcion falsa: los ${migrados.length} miden lo que la primitiva prescribe.`
        + (falsos.length === 0 ? '' : ` Falsos ${falsos.length}: ${falsos.slice(0, 10).join(' | ')}`)
);

/* -------------------------------------------------------------------------
 * 4. LO QUE `.label-mono` VISTE FUERA DE LOS CAMPOS NO SE MOVIO.
 *
 * `.label-mono` tiene 2.130 sujetos literales en el core y solo 27 son
 * campos. Por eso este lote no toca la regla: le quita la clase a los 27 y
 * deja el dialecto en pie. Esto lo MIDE, en vez de afirmarlo.
 *
 * Importa especialmente por el `text-transform: uppercase`: el barrido de
 * mayusculas es otro lote que el usuario separo expresamente, y ninguna
 * etiqueta, cabecera ni insignia puede perder sus versalitas por aqui.
 * ---------------------------------------------------------------------- */

const testigosMovidos = [];
for (const k of Object.keys(baseline.testigos || {})) {
    for (const p of PROPS_TESTIGO_LOCAL) {
        if (String(baseline.testigos[k][p]) !== String((ahora.testigos[k] || {})[p])) {
            testigosMovidos.push(`${k} ${p}: ${baseline.testigos[k][p]} -> ${(ahora.testigos[k] || {})[p]}`);
        }
    }
}
assert(
    Object.keys(baseline.testigos || {}).length > 0 && testigosMovidos.length === 0,
    `Los ${Object.keys(baseline.testigos || {}).length} sujetos de .label-mono de FUERA de los campos conservan su estilo local respecto a HEAD.`
        + (testigosMovidos.length === 0 ? '' : ` Movido: ${testigosMovidos.join(' | ')}`)
);

console.log(failures === 0
    ? `OK: la hoja de la vista ya no decide la piel de ${migrados.length} campos, y los ${Object.keys(intactas).length} sitios declarados intactos miden exactamente lo que median en HEAD.`
    : `Failures: ${failures}`);
process.exit(failures === 0 ? 0 : 1);
