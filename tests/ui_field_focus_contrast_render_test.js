const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');

/**
 * EL BORDE DEL CAMPO: NEUTRO EN REPOSO, DE COLOR SOLO AL ENFOCAR — medido.
 *
 * QUE SE REPORTO. "Cada input tiene bordes internos azules, hace que cubra
 * mucho espacio y se pierda el foco real". El diagnostico del usuario era
 * correcto: si todos los campos estan resaltados, ninguno lo esta.
 *
 * QUE SE MIDIO CONTRA HEAD, sobre el modal real de nueva tarea:
 *
 *   - el borde en reposo era #C7D1DE, 1.54:1 contra la tarjeta blanca. WCAG
 *     1.4.11 exige 3:1 al contorno de un componente, y en un campo el borde es
 *     el UNICO identificador del control: no hay relleno ni icono que lo
 *     sustituya. No es decorativo, es vinculante.
 *   - al enfocar, el borde cambiaba EN UNOS CAMPOS Y EN OTROS NO. La rama de
 *     `input` de la regla de reposo de `theme-runtime-v2.css` lleva cinco
 *     `:not([type=...])` y gana en especificidad a su propia regla de
 *     `:focus-visible`, asi que en un `input` su `border-color` de foco
 *     -tambien `!important`- nunca llegaba a pintarse; en un `select`, cuya
 *     rama no lleva los `:not()`, si. Medido campo a campo en el modal real:
 *     los tres `select` cambiaban a #2F63D9 y los once `input` se quedaban en
 *     #C7D1DE. Es decir: el azul permanente que el usuario veia NO era el
 *     foco, y en la mayoria de los campos el foco no tenia borde.
 *
 * QUE FIJA ESTA PRUEBA. Las dos cosas a la vez, porque por separado se pueden
 * satisfacer mal: un borde oscuro fijo pasaria el contraste y seguiria sin
 * marcar el foco, y un borde de color permanente marcaria el foco en todos los
 * campos a la vez, que es el defecto original.
 *
 * POR QUE UN NAVEGADOR Y NO UNA PRUEBA DE CADENA. El color efectivo del borde
 * NO esta en el atributo `class`: lo decide la cascada entre una hoja sin capa
 * con `!important`, las utilidades de Tailwind y el token que la primitiva
 * alimenta en el elemento. Una prueba de cadena habria dado verde con la
 * pantalla igual de rota; en esta serie ya paso cuatro veces.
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
    console.log('ui_field_focus_contrast_render_test: SKIPPED (no hay binario de Chromium para resolver la cascada)');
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
  // La primitiva anima el borde: sin desactivar la transicion getComputedStyle
  // devuelve el valor interpolado del fotograma anterior.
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

  var form = document.getElementById('task-modal-form');
  var out = { tarjeta: fondoEfectivo(document.getElementById('task-modal-card')), campos: [] };

  // El envoltorio del editor enriquecido NO es un control: no se puede
  // enfocar el mismo y su piel depende de :focus-within. Se le mete un hijo
  // enfocable temporal -que es exactamente lo que EditorJS le pone en
  // ejecucion, un contenteditable- y se retira despues.
  var enfocar = function (el) {
    if (typeof el.focus === 'function' && /^(input|select|textarea)$/i.test(el.tagName)) {
      el.focus();
      return function () { el.blur(); };
    }
    var cebo = document.createElement('span');
    cebo.setAttribute('tabindex', '-1');
    el.appendChild(cebo);
    cebo.focus();
    return function () { cebo.blur(); cebo.remove(); };
  };

  form.querySelectorAll('.ui-field').forEach(function (el) {
    if (getComputedStyle(el).display === 'none' || el.type === 'hidden') return;
    var reposo = getComputedStyle(el).borderTopColor;
    var soltar = enfocar(el);
    var cs = getComputedStyle(el);
    var enfocado = cs.borderTopColor;
    var halo = cs.boxShadow;
    soltar();
    out.campos.push({ id: el.id, tag: el.tagName.toLowerCase(), reposo: reposo, enfocado: enfocado, halo: halo, fondo: fondoEfectivo(el) });
  });

  document.getElementById('probe-out').textContent = JSON.stringify(out);
`;

let page;
try {
    page = execFileSync('php', [fixture, 'page'], { encoding: 'utf8', maxBuffer: 32 * 1024 * 1024 });
} catch (error) {
    assert(false, `La fixture no pudo montar el modal real: ${String(error.stderr || error.message).trim()}`);
    console.log(`Failures: ${failures}`);
    process.exit(1);
}
page = page.replace('</body>', `<script>window.addEventListener('load', function () {${probe}});</script></body>`);
const file = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'campo-foco-')), 'page.html');
fs.writeFileSync(file, page);
const dom = execFileSync(chromium, [
    '--headless=new', '--disable-gpu', '--no-sandbox', '--hide-scrollbars',
    '--window-size=1440,1080', '--virtual-time-budget=6000', '--dump-dom', `file://${file}`,
], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024, stdio: ['ignore', 'pipe', 'ignore'] });
const match = dom.match(/<pre id="probe-out"[^>]*>([\s\S]*?)<\/pre>/);
if (!match || match[1].trim() === '') {
    throw new Error('El navegador no devolvio medidas del borde.');
}
const medidas = JSON.parse(match[1].replace(/&quot;/g, '"').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>'));

/* Contraste WCAG 2.x sobre los canales que devuelve el navegador. */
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

assert(
    medidas.campos.length >= 14,
    `Se miden los campos migrados del modal de nueva tarea (obtenidos: ${medidas.campos.length}).`
);

/* WCAG 1.4.11: el contorno de un componente necesita 3:1. */
const MINIMO = 3;

medidas.campos.forEach((campo) => {
    const c = contraste(campo.reposo, campo.fondo);
    assert(
        c >= MINIMO,
        `${campo.id}: EL BORDE EN REPOSO SE VE (${campo.reposo} sobre ${campo.fondo}, ${redondo(c)}:1, minimo ${MINIMO}:1).`
    );
    assert(
        campo.enfocado !== campo.reposo,
        `${campo.id}: EL BORDE CAMBIA AL ENFOCAR (reposo ${campo.reposo}, foco ${campo.enfocado}).`
    );
    assert(
        campo.halo !== 'none' && !/^rgba\(0, 0, 0, 0\) 0px 0px 0px 0px/.test(campo.halo),
        `${campo.id}: el foco ademas trae halo (${campo.halo}).`
    );
});

/* El color del foco es UNO: si cada campo enfocado saliera de un sitio, la
   primitiva no seria el origen. */
const coloresDeFoco = [...new Set(medidas.campos.map((c) => c.enfocado))];
assert(
    coloresDeFoco.length === 1,
    `Todos los campos comparten el color de foco (obtenidos ${coloresDeFoco.length}: ${coloresDeFoco.join(' | ')}).`
);

const coloresDeReposo = [...new Set(medidas.campos.map((c) => c.reposo))];
assert(
    coloresDeReposo.length === 1,
    `Todos los campos comparten el borde en reposo (obtenidos ${coloresDeReposo.length}: ${coloresDeReposo.join(' | ')}).`
);

console.log(failures === 0
    ? `OK: ${medidas.campos.length} campos con borde neutro ${coloresDeReposo[0]} a ${redondo(contraste(coloresDeReposo[0], medidas.tarjeta))}:1 en reposo, y color ${coloresDeFoco[0]} solo al enfocar.`
    : `Failures: ${failures}`);
process.exit(failures === 0 ? 0 : 1);
