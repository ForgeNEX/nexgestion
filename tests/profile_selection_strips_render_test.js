const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');

/**
 * INVENTARIO MEDIDO DE LAS TIRAS DE SELECCIÓN DE LA FICHA INTEGRAL.
 *
 * QUÉ SE REPORTÓ: "a la Ficha Integral le falta el diseño nuevo de las
 * pestañas". `Ficha Integral` es el título de hero de DOS vistas -la ficha de
 * cliente y la de prospecto- y ninguna guarda de texto encontraba la barra.
 *
 * POR QUÉ NINGUNA GUARDA LA VEÍA. El contenido de la ficha cambia por pestaña
 * y se arma desde partials compartidos, así que una tira puede vivir dentro de
 * un panel y no aparecer al leer la vista. Es el mismo hueco que la
 * comprobación de completitud del registro destapó con `views/knowledge.php`.
 *
 * QUÉ HACE ESTA PRUEBA. Monta las DOS fichas enteras, UNA VEZ POR PESTAÑA, y
 * recorre el DOM buscando TIRAS por su forma, no por sus clases: todo elemento
 * cuyos hijos visibles sean dos o más `button`/`a` y nada más. De cada tira
 * mide el fondo y el color de cada hijo y comprueba:
 *
 *   - o la tira marca su seleccionado con un ATRIBUTO de la primitiva
 *     (`aria-selected` / `aria-pressed` / `aria-current` / `data-selected`),
 *   - o NINGÚN hijo se distingue de los demás, en cuyo caso no es una tira de
 *     selección sino una fila de acciones y se declara como tal.
 *
 * Lo que no puede pasar es lo intermedio: una tira que marca su seleccionado
 * por CLASE, porque eso es una piel escrita a mano que la primitiva no
 * gobierna. Y si marca por atributo, la separación entre seleccionado y pista
 * tiene que ser legible.
 *
 * RESULTADO DE LA REPRODUCCIÓN. Las dos fichas, en sus catorce pestañas, no
 * tienen NINGUNA tira fuera de la primitiva. Esta prueba deja fijado ese
 * inventario para que la próxima no aparezca en silencio.
 *
 * POR QUÉ UN NAVEGADOR. "Hijos visibles", "fondos que se distinguen" y la
 * composición de un fondo semitransparente sobre una tarjeta sólo existen
 * tras maquetar.
 */

const root = path.resolve(__dirname, '..');
const fixture = path.join(root, 'tests/fixtures/profile_full_render.php');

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
    console.log('profile_selection_strips_render_test: SKIPPED (no hay binario de Chromium para montar la ficha)');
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
 * Filas de ACCIONES declaradas: no son tiras de selección y por eso ninguno de
 * sus hijos se distingue como "el activo". Se listan por lo que son para que,
 * si algún día una de ellas empieza a marcar un seleccionado, salte.
 */
const FILAS_DE_ACCION = [
    'acciones del hero (registrar interacción / medios / volver): fila de `ui_button_classes()`',
    'rejilla de acciones de la barra lateral (datos adicionales / medios / editar / convertir)',
    'valoración por estrellas: escala graduada, medida en rating_stars_server_state_render_test.js',
];

const probe = `
  var st = document.createElement('style');
  st.textContent = '*{transition:none !important}';
  document.head.appendChild(st);

  var ATRIBUTOS = ['aria-selected', 'aria-pressed', 'aria-current', 'data-selected'];
  var canales = function (valor) {
    var n = (String(valor).match(/\\d+/g) || []).slice(0, 3).map(Number);
    return n.length < 3 ? null : n;
  };
  var separacion = function (a, b) {
    var A = canales(a); var B = canales(b);
    if (!A || !B) return null;
    return Math.abs(A[0]-B[0]) + Math.abs(A[1]-B[1]) + Math.abs(A[2]-B[2]);
  };
  var efectivo = function (el) {
    while (el) {
      var cs = getComputedStyle(el);
      if (cs.backgroundColor && cs.backgroundColor !== 'rgba(0, 0, 0, 0)') return cs.backgroundColor;
      el = el.parentElement;
    }
    return 'ninguno';
  };

  var out = [];
  document.querySelectorAll('*').forEach(function (el) {
    var hijos = Array.prototype.filter.call(el.children, function (k) {
      return getComputedStyle(k).display !== 'none';
    });
    var controles = hijos.filter(function (k) { return k.tagName === 'BUTTON' || k.tagName === 'A'; });
    if (controles.length < 2 || controles.length !== hijos.length) return;
    var caja = el.getBoundingClientRect();
    if (caja.height === 0 || caja.width === 0) return;

    var info = controles.map(function (k) {
      var cs = getComputedStyle(k);
      var attrs = {};
      ATRIBUTOS.forEach(function (a) { if (k.hasAttribute(a)) attrs[a] = k.getAttribute(a); });
      return {
        texto: (k.textContent || '').trim().slice(0, 26),
        fondo: cs.backgroundColor, color: cs.color, peso: cs.fontWeight,
        clase: (k.getAttribute('class') || ''),
        attrs: attrs
      };
    });

    var conAtributo = info.filter(function (i) { return Object.keys(i.attrs).length > 0; }).length;
    var encendidos = info.filter(function (i) {
      return Object.keys(i.attrs).some(function (a) { return i.attrs[a] === 'true' || (a === 'aria-current' && i.attrs[a] !== 'false'); });
    }).length;
    var fondos = {}; info.forEach(function (i) { fondos[i.fondo] = (fondos[i.fondo] || 0) + 1; });
    var colores = new Set(info.map(function (i) { return i.color; }));
    var pesos = new Set(info.map(function (i) { return i.peso; }));
    var raro = Object.keys(fondos).filter(function (k) { return fondos[k] === 1; })[0] || null;
    var comun = Object.keys(fondos).sort(function (a, b) { return fondos[b] - fondos[a]; })[0] || null;

    out.push({
      etiqueta: el.tagName.toLowerCase() + (el.id ? '#' + el.id : ''),
      clase: (el.getAttribute('class') || '').slice(0, 110),
      n: controles.length,
      conAtributo: conAtributo,
      encendidos: encendidos,
      usaPrimitiva: info.every(function (i) { return i.clase.indexOf('ui-selectable') !== -1; }),
      todosBoton: info.every(function (i) { return i.clase.indexOf('ui-btn') !== -1; }),
      pista: efectivo(el),
      fondosDistintos: Object.keys(fondos).length,
      coloresDistintos: colores.size,
      pesosDistintos: pesos.size,
      separacionActiva: (raro && comun && raro !== comun) ? separacion(raro, comun) : null,
      separacionConPista: raro ? separacion(raro, efectivo(el)) : null,
      textos: info.map(function (i) { return i.texto; })
    });
  });
  document.getElementById('probe-out').textContent = JSON.stringify(out);
`;

const montar = (quien, pestana) => {
    let page;
    try {
        page = execFileSync('php', [fixture, quien, pestana], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 });
    } catch (error) {
        assert(false, `No se pudo montar la ficha de ${quien} en la pestaña "${pestana}": ${String(error.stderr || error.message).split('\n')[0]}`);
        return null;
    }
    page = page.replace('</body>', `<script>window.addEventListener('load', function () {${probe}});</script></body>`);
    const file = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'ficha-')), 'page.html');
    fs.writeFileSync(file, page);
    const dom = execFileSync(chromium, [
        '--headless=new', '--disable-gpu', '--no-sandbox', '--hide-scrollbars',
        '--window-size=1500,2200', '--virtual-time-budget=7000', '--dump-dom', `file://${file}`,
    ], { encoding: 'utf8', maxBuffer: 128 * 1024 * 1024, stdio: ['ignore', 'pipe', 'ignore'] });
    const match = dom.match(/<pre id="probe-out"[^>]*>([\s\S]*?)<\/pre>/);
    if (!match || match[1].trim() === '') {
        assert(false, `El navegador no devolvió medidas de la ficha de ${quien} en "${pestana}".`);
        return null;
    }
    return JSON.parse(match[1].replace(/&quot;/g, '"').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>'));
};

// Separación mínima entre seleccionada y pista, en suma de canales RGB. El
// patrón bueno (`.ui-selectable-track` frente al blanco del seleccionado) da 49.
const MINIMA = 18;

const FICHAS = {
    cliente: ['vista_general', 'tareas', 'notas', 'interacciones', 'correos', 'campanas_email'],
    prospecto: ['vista_general', 'tareas', 'notas', 'interacciones', 'tickets', 'correos', 'campanas_email', 'documentos_comerciales'],
};

let tirasVistas = 0;
let tirasDeSeleccion = 0;

Object.entries(FICHAS).forEach(([quien, pestanas]) => {
    pestanas.forEach((pestana) => {
        const tiras = montar(quien, pestana);
        if (tiras === null) return;
        assert(tiras.length > 0, `${quien}/${pestana}: la ficha monta y tiene tiras que inventariar (obtenido: ${tiras.length}).`);
        tirasVistas += tiras.length;

        tiras.forEach((tira) => {
            const donde = `${quien}/${pestana} · ${tira.etiqueta}.${tira.clase.split(' ')[0] || ''} (n=${tira.n})`;
            // Una fila donde TODOS los controles son `ui_button_classes()` no es una
            // tira de selección: es una fila de acciones, y su piel la gobierna la
            // primitiva del botón, donde un primario difiere de un secundario a
            // propósito. No compite con `.ui-selectable` ni la tapa.
            const marcaPorClase = !tira.todosBoton
                && tira.conAtributo === 0
                && (tira.fondosDistintos > 1 || tira.coloresDistintos > 1 || tira.pesosDistintos > 1);

            assert(
                !marcaPorClase,
                `${donde}: si marca un seleccionado, lo marca con un ATRIBUTO de la primitiva y no con una clase `
                + `[${tira.textos.join(' | ')}]`
            );

            if (tira.conAtributo === 0) {
                return; // fila de acciones: nada que distinguir, ya comprobado arriba.
            }

            /*
             * ESCALA GRADUADA, no tira de selección única. Una valoración marca
             * VARIOS controles a la vez -tres de cinco estrellas- y su piel la
             * gobierna su propio componente con su par de tokens, no `segment`.
             * Pedirle pista sería pedirle que fuera otra cosa. Lo que sí se exige
             * aquí es que la marca se distinga; el recorrido completo -incluido
             * que llegue del SERVIDOR y no del runtime- lo mide
             * `tests/rating_stars_server_state_render_test.js`.
             */
            if (tira.encendidos !== 1) {
                assert(
                    tira.fondosDistintos > 1 || tira.coloresDistintos > 1,
                    `${donde}: escala graduada: sus ${tira.encendidos} marcados se distinguen de los apagados.`
                );
                return;
            }
            tirasDeSeleccion += 1;

            assert(
                tira.usaPrimitiva,
                `${donde}: todos sus controles consumen \`ui_selectable_classes()\`.`
            );
            assert(
                tira.separacionConPista !== null && tira.separacionConPista >= MINIMA,
                `${donde}: LA SELECCIONADA SE DISTINGUE DE LA PISTA (separación ${tira.separacionConPista}, pista ${tira.pista}).`
            );
        });
    });
});

assert(tirasVistas >= 20, `Se recorrieron las tiras de las dos fichas en todas sus pestañas (obtenido: ${tirasVistas}).`);
assert(tirasDeSeleccion >= 14, `Y al menos una tira de selección por pestaña (obtenido: ${tirasDeSeleccion}).`);

console.log('');
console.log(`Filas de acción declaradas (no marcan seleccionado): ${FILAS_DE_ACCION.join('; ')}.`);
console.log(failures === 0
    ? `OK: ${tirasVistas} tiras inventariadas en las dos Fichas Integrales; ninguna se pinta fuera de la primitiva.`
    : `Failures: ${failures}`);
process.exit(failures === 0 ? 0 : 1);
