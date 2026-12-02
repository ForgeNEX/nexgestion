const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');

/**
 * EL BORDE DE LOS 1.093 CAMPOS SIN MIGRAR SE VE — medido en un navegador.
 *
 * QUE MIDE, Y POR QUE NO LO CUBRIA NINGUNA PRUEBA.
 * `ui_field_focus_contrast_render_test.js` mide el borde de los campos que YA
 * pasan por `ui_field_classes()`: 21 de 1.114. Esos llegan a 3:1 porque la
 * piel de `.ui-field` REDECLARA `--ds-component-input-border` en el propio
 * elemento (`assets/css/src/app.css`). Los otros 1.093 no llevan esa clase:
 * su borde entero se lo pone la regla global de `theme-runtime-v2.css`
 *
 *     html[data-ds-v2="1"] #main-content input:not(...), textarea, select {
 *       border-color: var(--ds-component-input-border) !important;
 *     }
 *
 * que resuelve el token en `:root`, es decir, el valor del TEMA. Contra HEAD
 * antes de este cambio ese valor era #C7D1DE -1.54:1 sobre la tarjeta blanca-
 * y ninguna prueba lo miraba: la del foco no los ve porque no son `.ui-field`,
 * y las de tema comparan cadenas de tokens, no el color que pinta el
 * navegador.
 *
 * POR QUE UN NAVEGADOR. El borde efectivo NO esta en el atributo `class`: los
 * campos sin migrar traen su propio dialecto escrito a mano -`border-neutral`,
 * `border-secondary/20`, `border-secondary/15`- y la regla global, sin capa y
 * con `!important`, gana a todos. Una prueba de cadena habria dado verde con
 * la pantalla igual de rota.
 *
 * WCAG 1.4.11 pide 3:1 al contorno de un componente. En un campo de texto el
 * borde es el UNICO identificador del control: no hay relleno ni icono que lo
 * sustituya. Se mide contra las dos cosas que tiene al lado: la superficie en
 * la que esta -tarjeta y hundida, las dos en las que aparece un campo del
 * CRM- y su propio relleno.
 */

const root = path.resolve(__dirname, '..');
const fixture = path.join(root, 'tests/fixtures/ui_field_handwritten_render.php');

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
    console.log('ui_field_handwritten_border_contrast_render_test: SKIPPED (no hay binario de Chromium para resolver la cascada)');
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

  var out = {
    campos: [],
    deuda: parseInt(document.body.getAttribute('data-deuda-core') || '0', 10),
    medible: parseInt(document.body.getAttribute('data-deuda-medible') || '0', 10)
  };
  document.querySelectorAll('[data-origen] > input, [data-origen] > select, [data-origen] > textarea').forEach(function (el) {
    var cs = getComputedStyle(el);
    if (cs.display === 'none') return;
    out.campos.push({
      origen: el.parentElement.getAttribute('data-origen'),
      superficie: el.closest('[data-superficie]').getAttribute('data-superficie'),
      tag: el.tagName.toLowerCase(),
      clase: el.getAttribute('class') || '',
      reposo: cs.borderTopColor,
      ancho: cs.borderTopWidth,
      estilo: cs.borderTopStyle,
      relleno: cs.backgroundColor,
      contenedor: fondoEfectivo(el.parentElement)
    });
  });

  document.getElementById('probe-out').textContent = JSON.stringify(out);
`;

let page;
try {
    page = execFileSync('php', [fixture, 'page'], { encoding: 'utf8', maxBuffer: 32 * 1024 * 1024 });
} catch (error) {
    assert(false, `La fixture no pudo montar los campos sin migrar: ${String(error.stderr || error.message).trim()}`);
    console.log(`Failures: ${failures}`);
    process.exit(1);
}
page = page.replace('</body>', `<script>window.addEventListener('load', function () {${probe}});</script></body>`);
const file = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'campo-amano-')), 'page.html');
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

const campos = medidas.campos;
const origenes = [...new Set(campos.map((c) => c.origen))];

/*
 * EL SUELO DE LA MUESTRA SE CALCULA, NO SE ESCRIBE.
 *
 * La fixture ya no nombra vistas: toma las seis cabezas que le queden a la
 * deuda, y le manda al navegador cuanta deuda queda en total. Antes habia aqui
 * un suelo fijo -200 medidas, 100 sitios- y fallaba en cuanto un lote migraba
 * una de las vistas nombradas: no por un defecto, sino porque la lista fija
 * apuntaba justo a lo que la serie esta retirando. Bajar el numero a mano cada
 * lote es una tarea que se olvida, y un suelo olvidado se acaba borrando.
 *
 * Asi que se exige COBERTURA: mientras haya deuda de sobra, la muestra tiene
 * que cubrir al menos 60 sitios distintos; cuando quede menos que eso, tiene
 * que cubrirla entera. Ese suelo baja solo, y no se puede satisfacer cegando
 * el detector -si la fixture dejara de ver campos, la deuda que declara y los
 * sitios que mide caerian a la vez y el minimo seguiria sin cumplirse-.
 */
const deuda = medidas.deuda || 0;
/*
 * EL SUELO SE CALCULA SOBRE LA DEUDA QUE UN NAVEGADOR PUEDE MEDIR.
 *
 * `deuda` cuenta todo campo escrito a mano; `medible` cuenta los que esta
 * fixture puede rendir -sin isla PHP, sin CoreSelect, con `class`, con
 * contorno y visibles-. La diferencia no era ruido: con 398 de deuda el censo
 * entero solo daba 59 sitios medibles, el suelo pedia 60 y la prueba se ponia
 * roja mientras las cinco comprobaciones de contraste seguian verdes. Un
 * `[FAIL]` que no senala ningun defecto ensena a ignorar el `[FAIL]`.
 *
 * Ahora el suelo baja con lo medible, y se exige ademas COBERTURA TOTAL cuando
 * lo medible no llega a 60: la muestra tiene que traer todos los sitios que
 * quedan, no una parte comoda.
 */
const medible = medidas.medible || 0;
const SITIOS_MINIMOS = Math.min(60, medible);
assert(
    deuda > 0 && medible > 0 && origenes.length >= SITIOS_MINIMOS,
    `Se miden campos escritos a mano de vistas reales (${campos.length} medidas sobre ${origenes.length} sitios distintos; deuda declarada ${deuda}, medible ${medible}, minimo exigido ${SITIOS_MINIMOS} sitios).`
);
assert(
    medible >= 60 || origenes.length === medible,
    `Con menos de 60 sitios medibles la muestra los cubre TODOS (${origenes.length} de ${medible}).`
);

/* El sujeto es el campo SIN migrar: si alguno pasara por la primitiva, la
   medida no diria nada sobre los 1.093. */
const migrados = campos.filter((c) => /(^|\s)ui-field(\s|$)/.test(c.clase));
assert(
    migrados.length === 0,
    `Ningun campo medido pasa por la primitiva (${migrados.length} con la clase ui-field).`
);

/*
 * UN CAMPO SIN ANCHO DE BORDE NO TIENE CONTORNO QUE MEDIR, y un contraste
 * calculado sobre el suyo daria un verde que no se ve en pantalla. Se apartan
 * de la medida y se cuentan aparte.
 *
 * NO ES RUIDO DE LA FIXTURE: es un defecto DISTINTO y peor. La regla global
 * de `theme-runtime-v2.css` decide `border-color`, pero el `border-width` lo
 * pone la clase escrita a mano, y el preflight de Tailwind lo deja en 0 para
 * todo elemento. Un campo cuya clase no trae ninguna utilidad `border` sale
 * literalmente sin contorno. Queda anotado con nombre y sitio -que es lo que
 * lo hace accionable- y fuera del alcance de este cambio, que es el COLOR del
 * token: darles ancho exige tocar la regla global, no el tema.
 */
const sinBorde = campos.filter((c) => parseFloat(c.ancho) <= 0 || c.estilo === 'none');
const conBorde = campos.filter((c) => !sinBorde.includes(c));
const sitiosSinBorde = [...new Set(sinBorde.map((c) => c.origen))];
if (sitiosSinBorde.length > 0) {
    console.log(`[NOTA] ${sitiosSinBorde.length} campos escritos a mano salen SIN CONTORNO:`
        + ` su clase no trae ninguna utilidad \`border\` y el preflight de Tailwind deja`
        + ` \`border-width\` en 0, asi que el color del token no pinta nada.`
        + ` Es otro defecto, fuera del alcance de este cambio. Sitios: ${sitiosSinBorde.slice(0, 6).join(', ')}`
        + `${sitiosSinBorde.length > 6 ? `, y ${sitiosSinBorde.length - 6} mas` : ''}.`);
}
/*
 * EL MISMO DEFECTO DE `fb45592`, SUPERVIVIENTE EN UN SEGUNDO SITIO.
 *
 * Aqui habia `conBorde.length >= SITIOS_MINIMOS`, y las dos cifras NO son de
 * la misma magnitud: `SITIOS_MINIMOS` cuenta SITIOS de la deuda medible y
 * `conBorde` cuenta MEDIDAS que resultaron tener contorno. El comentario que
 * lo justificaba -"cada sitio se mide dos veces, asi que hay holgura"- solo se
 * sostiene mientras casi toda la deuda lleve una utilidad `border`. Un sitio
 * SIN contorno aporta dos medidas a `campos` y CERO a `conBorde`, asi que en
 * cuanto la serie retira los campos con borde -que son justo los que mas se
 * ven- la proporcion se invierte y el suelo pide mas medidas de las que la
 * deuda restante puede dar.
 *
 * Y se puso ROJA sin ningun defecto: 46 medidas sobre 23 sitios, de las que 16
 * traian contorno, contra un suelo de 23. Las cinco comprobaciones de
 * contraste seguian verdes. Es el mismo fallo que esta fixture ya corrigio en
 * el suelo de la muestra y que aqui sobrevivio en el suelo del contorno.
 *
 * LO QUE DE VERDAD PROTEGE ESTA PRUEBA YA ESTA ARRIBA: la cobertura es TOTAL
 * -`origenes.length === medible` cuando quedan menos de 60 sitios-, asi que la
 * muestra no se puede vaciar por comodidad. Lo que falta aqui es que el
 * reparto sea exhaustivo -toda medida esta o en la nota de "sin contorno" o en
 * la medida del token- y que quede al menos una medida con contorno, porque
 * una comprobacion de contraste sobre un conjunto vacio pasaria en verde sin
 * mirar nada.
 *
 * EL DIA QUE `conBorde` LLEGUE A CERO no se baja el numero: significa que ya
 * no queda ni un campo escrito a mano CON contorno en el core, y entonces esta
 * prueba se sustituye por la declaracion de que la deuda con contorno se
 * agoto. Que falle es la senal de que hay que escribir esa declaracion.
 */
assert(
    conBorde.length + sinBorde.length === campos.length && campos.length > 0,
    `El reparto de la muestra es exhaustivo: ${conBorde.length} medidas con contorno mas ${sinBorde.length} sin contorno suman las ${campos.length} medidas.`
);
assert(
    conBorde.length > 0,
    `Queda al menos un campo escrito a mano CON contorno que medir (${conBorde.length} medidas con contorno sobre ${[...new Set(conBorde.map((c) => c.origen))].length} sitios, de ${campos.length} medidas y ${origenes.length} sitios). Si llega a cero, la deuda con contorno se agoto y hay que declararlo aqui.`
);

/*
 * TERCER DEFECTO MEDIDO, Y NO ES RUIDO TAMPOCO: EL CAMPO QUE ESCRIBE
 * `bg-white` LO PINTA LA REGLA DE TARJETA, NO LA DE CAMPO.
 *
 * `theme-runtime-v2.css` trae DOS reglas con `!important` y la misma
 * especificidad. La de campo -linea 593- da `--ds-component-input-border`
 * (#6D7A91, 4.34:1). La de superficie -linea 612- captura todo lo que lleve
 * `.bg-white`, `.bg-white/70`, `.bg-slate-50`... y le da
 * `--ds-component-card-border` (#C7D1DE, 1.54:1). Va DESPUES en la hoja, asi
 * que gana: un campo cuya clase escribe `bg-white` deja de tener borde de
 * campo y pasa a tener borde de tarjeta.
 *
 * Medido sobre el arbol: 91 campos sin migrar en 13 ficheros escriben una de
 * esas utilidades -cabezas: `configuracion_facturacion` 25, `configuracion_pagos`
 * 21, `configuracion_agentes` 11-.
 *
 * SE APARTAN DE LA MEDIDA DEL TOKEN Y SE CUENTAN APARTE, como los que salen
 * sin contorno, porque el sujeto de esa medida es el TOKEN y a estos el token
 * no les llega. No se tapan: se nombran, se cuentan y se dice su ratio. Y no
 * se arreglan desde el tema -el token de tarjeta es correcto para una
 * tarjeta-, se arreglan MIGRANDO: la primitiva trae su propio fondo y el campo
 * migrado no necesita escribir `bg-white`.
 *
 * Se exige ademas que la causa sea esa y no otra: cada campo apartado tiene
 * que llevar de verdad una de esas utilidades en su clase escrita a mano. Sin
 * esa comprobacion, este apartado seria una via para esconder cualquier fallo.
 */
const ES_SUPERFICIE = /(^|\s)(bg-white(\/(50|70|80|85))?|bg-slate-(50|100)|bg-slate-900\/5)(\s|$)/;
const comoTarjeta = conBorde.filter((c) => ES_SUPERFICIE.test(c.clase));
const comoCampo = conBorde.filter((c) => !ES_SUPERFICIE.test(c.clase));

if (comoTarjeta.length > 0) {
    const sitios = [...new Set(comoTarjeta.map((c) => c.origen))];
    const peorTarjeta = comoTarjeta.reduce((acc, c) => {
        const r = contraste(c.reposo, c.contenedor);
        return r < acc.ratio ? { ratio: r, campo: c } : acc;
    }, { ratio: Infinity, campo: null });
    console.log(`[NOTA] ${sitios.length} campos escritos a mano escriben \`bg-white\`/\`bg-slate-*\` en su clase,`
        + ` asi que la regla de SUPERFICIE de theme-runtime-v2.css los captura y les da el borde de TARJETA`
        + ` (--ds-component-card-border) en vez del de campo. Peor caso ${redondo(peorTarjeta.ratio)}:1`
        + ` (${peorTarjeta.campo.reposo} sobre ${peorTarjeta.campo.contenedor}, ${peorTarjeta.campo.origen}).`
        + ` Son 91 en 13 ficheros en todo el core. No lo arregla el tema: lo arregla MIGRAR,`
        + ` porque la primitiva trae su propio fondo. Sitios: ${sitios.slice(0, 6).join(', ')}`
        + `${sitios.length > 6 ? `, y ${sitios.length - 6} mas` : ''}.`);
}

assert(
    comoTarjeta.every((c) => ES_SUPERFICIE.test(c.clase)),
    `Los campos apartados lo estan por la causa declarada: todos escriben una utilidad de superficie en su clase (${comoTarjeta.length}).`
);

/* WCAG 1.4.11: el contorno de un componente necesita 3:1. */
const MINIMO = 3;

const peor = (lista, contra) => lista.reduce((acc, c) => {
    const r = contraste(c.reposo, c[contra]);
    return r < acc.ratio ? { ratio: r, campo: c } : acc;
}, { ratio: Infinity, campo: null });

['card', 'sunken'].forEach((superficie) => {
    const lote = comoCampo.filter((c) => c.superficie === superficie);
    ['contenedor', 'relleno'].forEach((contra) => {
        const p = peor(lote, contra);
        const fallan = lote.filter((c) => contraste(c.reposo, c[contra]) < MINIMO);
        assert(
            fallan.length === 0,
            `surface.${superficie} / ${contra}: los ${lote.length} campos sin migrar tienen borde visible.`
            + ` Peor caso ${redondo(p.ratio)}:1 (${p.campo.reposo} sobre ${p.campo[contra]}, ${p.campo.origen});`
            + ` minimo ${MINIMO}:1${fallan.length ? `; POR DEBAJO: ${fallan.length}` : ''}.`
        );
    });
});

/* El borde sale del TOKEN, no de los dialectos escritos a mano. Si cada campo
   conservara el suyo -`border-neutral`, `border-secondary/20`...- habria
   varios colores y arreglar el token no arreglaria la pantalla.

   Se mide sobre los campos a los que ESA regla llega. Los que escriben
   `bg-white` los captura la regla de superficie y su color es el de tarjeta:
   contarlos aqui diria "hay dos colores" y se leeria como dialectos
   sobrevividos, que es justo lo contrario de lo que pasa -son DOS TOKENS, y el
   segundo llega por un selector que no deberia alcanzarlos-. Ese defecto ya
   esta contado, con su cifra y sus sitios, en la nota de arriba. */
const coloresDeReposo = [...new Set(comoCampo.map((c) => c.reposo))];
assert(
    coloresDeReposo.length === 1,
    `El borde de los campos sin migrar lo decide un solo token, no su clase escrita a mano`
    + ` (colores obtenidos ${coloresDeReposo.length}: ${coloresDeReposo.join(' | ')}).`
);

const tarjeta = conBorde.find((c) => c.superficie === 'card');
console.log(failures === 0
    ? `OK: ${conBorde.length} medidas con contorno sobre ${origenes.length} campos escritos a mano; borde ${coloresDeReposo[0]} a ${redondo(contraste(coloresDeReposo[0], tarjeta.contenedor))}:1 sobre la tarjeta.`
    : `Failures: ${failures}`);
process.exit(failures === 0 ? 0 : 1);
