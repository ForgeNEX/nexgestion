const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');

/**
 * EL MODAL DE NUEVA TAREA: CUANTO OCUPA DE VERDAD — medido en Chromium.
 *
 * QUE SE REPORTO. "Modales con campos sobredimensionados al nivel que hay
 * scroll porque no cabe todo en la vista", "muy grande todo", con captura del
 * modal de nueva tarea.
 *
 * QUE SE MIDIO CONTRA HEAD, con el marcado real del modal y las hojas reales:
 *
 *   alto del contenido del modal ... 1251 px (sin grupos) / 1414 px (con grupos)
 *   alto de un `input` ............. 46 px   (relleno vertical de 12 px)
 *   alto de un `select` ............ 44 px
 *   area de descripcion ............ 220 px de alto minimo, vacios
 *
 * QUE FIJA ESTA PRUEBA. Los tres numeros que este lote controla: la altura de
 * cada campo, la del area de descripcion y la del contenido del modal. No es
 * una prueba de cadena: el alto efectivo NO esta en el atributo `class` -lo
 * decide la cascada entre una hoja sin capa, las utilidades de Tailwind y el
 * token que la primitiva alimenta-, y en esta serie ya fallaron cuatro lotes
 * con los contratos en verde y la pantalla rota.
 *
 * SUELO Y TECHO, PORQUE UN TECHO SOLO NO DETECTA UN COLAPSO. La primera
 * version de esta prueba anunciaba "el area de descripcion tres filas" y solo
 * afirmaba `alto <= 110`. Con ese contrato el area podia rendir UNA fila y
 * seguir verde -y eso es exactamente lo que pasaba: `field-sizing: content`
 * deja INERTE el atributo `rows`, asi que las 36 areas ya migradas de las 16
 * vistas salian a una fila declarasen `rows="1"` o `rows="14"`-. Desde este
 * lote cada area se mide en FILAS REALES -alto menos relleno y borde, dividido
 * por la altura de linea, todo leido del navegador- y se le exige el `rows`
 * que declara, o tres cuando no declara ninguno.
 *
 * SE MIDE LO QUE NACE OCULTO, DESTAPANDOLO. El respaldo de la descripcion y el
 * redactor de la conversacion nacen con `hidden`, y un elemento oculto mide
 * cero: dejarlos fuera es lo que permitio que el colapso pasara desapercibido,
 * porque el unico area visible del formulario es el envoltorio de EditorJS, un
 * `div` con `min-h-[6.5rem]` propio al que `rows` no le afecta. Se destapan
 * DESPUES de medir el alto del modal, para no falsear el trinquete.
 *
 * LO QUE ESTA PRUEBA NO AFIRMA, Y ES IMPORTANTE. NO afirma que el modal quepa,
 * porque MEDIDO NO CABE: con el campo a 40 px el contenido baja a 1089 px
 * (sin grupos), y en una ventana de 1080 el viewport son 993. Faltan 96 px.
 * Lo que sobra ya no son los campos: son las etiquetas -versalitas
 * monoespaciadas con `mb-2`-, las notas de ayuda y el `gap-4` de la rejilla,
 * y ninguna de las tres las emite esta primitiva. Afirmar aqui que el modal
 * cabe seria afirmar el fallo como si fuera el contrato, que es exactamente
 * lo que paso en un lote anterior de esta serie. Se mide, se reporta y se
 * deja escrito lo que falta.
 */

const root = path.resolve(__dirname, '..');
const fixture = path.join(root, 'tests/fixtures/tareas_task_modal_render.php');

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
    console.log('tareas_task_modal_fit_render_test: SKIPPED (no hay binario de Chromium para medir cajas)');
    process.exit(0);
}

let failures = 0;
const assert = (condition, message) => {
    console.log(`${condition ? '[PASS]' : '[FAIL]'} ${message}`);
    if (!condition) {
        failures += 1;
    }
};

/**
 * TECHOS DEL TRINQUETE. Son las medidas que este lote dejo, con un 2 % de
 * holgura para el redondeo de tipografia entre maquinas. Bajarlos cuando un
 * lote posterior baje la medida; subirlos exige explicar que se ha engordado.
 */
const TECHOS = {
    'sin-grupos': { antes: 1251, ahora: 1089 },
    'con-grupos': { antes: 1414, ahora: 1252 },
};
const HOLGURA = 1.02;

/** Escala del campo: 40 px es el escalon `md` de la primitiva. */
const ALTO_CAMPO = 40;
/** Techo del envoltorio de EditorJS: tres filas de 20 px, relleno y borde. */
const ALTO_DESCRIPCION = 110;
/** Suelo de un area que no declara `rows`. Es el requisito 3 del plan. */
const FILAS_POR_DEFECTO = 3;
/**
 * Holgura en filas. Un area VACIA debe rendir su `rows` y no mas; medio
 * renglon cubre el redondeo de tipografia entre maquinas sin dejar pasar una
 * fila entera de mas.
 */
const HOLGURA_FILAS = 0.5;

const probe = `
  var s = document.createElement('style');
  s.textContent = '*{transition:none !important}';
  document.head.appendChild(s);

  var card = document.getElementById('task-modal-card');
  var form = document.getElementById('task-modal-form');
  var campos = [];
  form.querySelectorAll('.ui-field').forEach(function (el) {
    var cs = getComputedStyle(el);
    if (cs.display === 'none' || el.type === 'hidden') return;
    campos.push({
      id: el.id,
      tag: el.tagName.toLowerCase(),
      multiple: el.hasAttribute('multiple') || el.hasAttribute('size'),
      alto: Math.round(el.getBoundingClientRect().height * 100) / 100
    });
  });

  // El alto del modal se toma con el DOM INTACTO: destapar lo oculto antes
  // falsearia el trinquete con un panel que en "nueva tarea" no se ve.
  var altoModal = card.scrollHeight;

  // Y AHORA SE DESTAPA. El respaldo de la descripcion y el redactor de la
  // conversacion nacen con "hidden"; los ve el usuario en cuanto EditorJS no
  // carga o abre una tarea existente, y ocultos miden cero.
  card.querySelectorAll('.ui-field--area').forEach(function (el) {
    for (var n = el; n && n !== card.parentElement; n = n.parentElement) {
      n.classList.remove('hidden');
    }
  });

  var px = function (v) { return parseFloat(v) || 0; };
  var areas = [];
  card.querySelectorAll('.ui-field--area').forEach(function (el) {
    var cs = getComputedStyle(el);
    if (cs.display === 'none') return;
    var alto = el.getBoundingClientRect().height;
    var marco = px(cs.paddingTop) + px(cs.paddingBottom)
      + px(cs.borderTopWidth) + px(cs.borderBottomWidth);
    var linea = px(cs.lineHeight);
    areas.push({
      id: el.id || el.name || el.tagName.toLowerCase(),
      tag: el.tagName.toLowerCase(),
      rows: el.hasAttribute('rows') ? parseInt(el.getAttribute('rows'), 10) : null,
      alto: Math.round(alto * 100) / 100,
      linea: linea,
      // FILAS REALES: lo que de verdad cabe dentro de la caja, no un pixel
      // pactado. Si manana cambia el relleno de ui_field_geometry() o el
      // cuerpo de letra, esta cuenta sigue diciendo la verdad.
      filas: linea > 0 ? Math.round(((alto - marco) / linea) * 100) / 100 : 0
    });
  });

  document.getElementById('probe-out').textContent = JSON.stringify({
    alto: altoModal,
    viewport: window.innerHeight,
    campos: campos,
    areas: areas
  });
`;

const medir = (perfil) => {
    let page;
    try {
        page = execFileSync('php', [fixture, 'page', perfil], { encoding: 'utf8', maxBuffer: 32 * 1024 * 1024 });
    } catch (error) {
        assert(false, `La fixture no pudo montar el modal real (${perfil}): ${String(error.stderr || error.message).trim()}`);
        return null;
    }
    page = page.replace('</body>', `<script>window.addEventListener('load', function () {${probe}});</script></body>`);
    const file = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'modal-alto-')), 'page.html');
    fs.writeFileSync(file, page);
    const dom = execFileSync(chromium, [
        '--headless=new', '--disable-gpu', '--no-sandbox', '--hide-scrollbars',
        '--window-size=1440,1080', '--virtual-time-budget=6000', '--dump-dom', `file://${file}`,
    ], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024, stdio: ['ignore', 'pipe', 'ignore'] });
    const match = dom.match(/<pre id="probe-out"[^>]*>([\s\S]*?)<\/pre>/);
    if (!match || match[1].trim() === '') {
        throw new Error(`El navegador no devolvio medidas del modal (${perfil}).`);
    }
    return JSON.parse(match[1].replace(/&quot;/g, '"').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>'));
};

Object.keys(TECHOS).forEach((perfil) => {
    const m = medir(perfil);
    if (!m) {
        return;
    }
    const techo = TECHOS[perfil];

    assert(
        m.campos.length >= 14,
        `${perfil}: el modal real trae sus campos migrados (obtenidos: ${m.campos.length}).`
    );

    m.campos.forEach((campo) => {
        // Un `select` con `multiple`/`size` es una LISTA: crece con sus filas y
        // no se le puede exigir la altura de un campo de una linea. El area de
        // descripcion tiene su propio techo.
        if (campo.multiple) {
            return;
        }
        const limite = campo.id === 'task-description-editor' ? ALTO_DESCRIPCION : ALTO_CAMPO;
        assert(
            campo.alto <= limite,
            `${perfil}/${campo.id}: mide ${campo.alto}px (maximo ${limite}px).`
        );
    });

    // ------------------------------------------------------------------
    // SUELO Y TECHO DE CADA AREA DE TEXTO.
    // ------------------------------------------------------------------
    assert(
        m.areas.length >= 3,
        `${perfil}: el modal trae sus tres areas de texto -editor, respaldo y conversacion- (obtenidas: ${m.areas.length}).`
    );

    m.areas.forEach((area) => {
        const pedidas = area.rows === null ? FILAS_POR_DEFECTO : area.rows;

        assert(
            area.filas >= pedidas - HOLGURA_FILAS,
            `${perfil}/${area.id}: SUELO — rinde ${area.filas} filas y declara ${area.rows === null ? `ninguna (minimo ${FILAS_POR_DEFECTO})` : area.rows} (alto ${area.alto}px, linea ${area.linea}px).`
        );

        if (area.rows === null) {
            // Sin `rows` el techo es el del envoltorio de EditorJS, que lleva
            // su propio `min-h`: no se le puede exigir el suelo como techo.
            assert(
                area.alto <= ALTO_DESCRIPCION,
                `${perfil}/${area.id}: TECHO — mide ${area.alto}px (maximo ${ALTO_DESCRIPCION}px).`
            );
            return;
        }

        assert(
            area.filas <= pedidas + HOLGURA_FILAS,
            `${perfil}/${area.id}: TECHO — vacia rinde ${area.filas} filas y declara ${area.rows}; un area vacia no debe pasarse de su \`rows\`.`
        );
    });

    assert(
        m.alto <= Math.round(techo.ahora * HOLGURA),
        `${perfil}: EL CONTENIDO DEL MODAL NO CRECE. Mide ${m.alto}px; el techo del trinquete es ${Math.round(techo.ahora * HOLGURA)}px.`
    );

    assert(
        m.alto < techo.antes,
        `${perfil}: el modal encoge respecto a antes del lote (${techo.antes}px -> ${m.alto}px, ${techo.antes - m.alto}px menos).`
    );

    const sobra = m.alto - m.viewport;
    console.log(sobra > 0
        ? `[NOTA] ${perfil}: el modal TODAVIA no cabe en una ventana de 1080 (viewport ${m.viewport}px, contenido ${m.alto}px, faltan ${sobra}px). Lo que sobra ya no son los campos: son las etiquetas, las notas de ayuda y el gap de la rejilla.`
        : `[NOTA] ${perfil}: el modal cabe en una ventana de 1080 (viewport ${m.viewport}px, contenido ${m.alto}px).`);
});

console.log(failures === 0 ? 'OK: el campo mide 40px, cada area rinde las filas que declara -tres por defecto- y el modal no crece.' : `Failures: ${failures}`);
process.exit(failures === 0 ? 0 : 1);
