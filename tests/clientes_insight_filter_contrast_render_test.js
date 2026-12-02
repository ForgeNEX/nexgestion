const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');

/**
 * LOS CINCO CHIPS DE INSIGHT DE CLIENTES -- contraste medido en los DOS estados.
 *
 * QUE SE REPORTO. Los chips de insight eran el ultimo origen suelto de piel de
 * seleccionado del core: cada opcion guardaba su propia piel activa e inactiva
 * en un array de PHP (`bg-red-600`, `bg-amber-500/25`, `text-amber-900`).
 *
 * QUE SE MIDIO. El seleccionado SUSTITUIA el color por el suyo, asi que cada
 * chip tenia DOS contrastes distintos y el del estado activo nadie lo habia
 * mirado: "Vence <24h" seleccionado (`text-amber-900` sobre `bg-amber-500/25`)
 * daba 4.19, por debajo del 4.5 de AA.
 *
 * QUE FIJA. El tono lo pone ahora la escala semantica de insignia y NO CAMBIA
 * entre estados; la seleccion la pone la primitiva por atributo en su forma
 * `toggle`, que solo añade un anillo interior. Esta prueba mide las dos cosas
 * sobre el marcado real:
 *
 *   1. TEXTO: >= 4.5 (WCAG 1.4.3 AA) en los cinco chips y en los dos estados.
 *   2. ANILLO: >= 3.0 (WCAG 1.4.11, contorno de componente) contra el fondo
 *      del propio chip, que es lo unico que lo rodea.
 *   3. El tono NO cambia entre estados: es la afirmacion que impide volver al
 *      patron viejo sin que la prueba se entere.
 *
 * POR QUE UN NAVEGADOR. Los colores son `var(--ds-semantic-*)` resueltos por
 * el tema publicado; jsdom no resuelve la cascada de tokens.
 */

const root = path.resolve(__dirname, '..');
const fixture = path.join(root, 'tests/fixtures/clientes_insight_filter_contrast.php');

const chromium = [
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

if (!chromium) {
    console.log('clientes_insight_filter_contrast_render_test: SKIPPED (no hay binario de Chromium)');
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

  var efectivo = function (el) {
    while (el) {
      var cs = getComputedStyle(el);
      if (cs.backgroundColor && cs.backgroundColor !== 'rgba(0, 0, 0, 0)') return cs.backgroundColor;
      el = el.parentElement;
    }
    return 'rgb(255, 255, 255)';
  };

  var out = {};
  document.querySelectorAll('[data-chip]').forEach(function (caja) {
    var b = caja.querySelector('button');
    var cs = getComputedStyle(b);
    out[caja.getAttribute('data-chip') + ':' + caja.getAttribute('data-estado')] = {
      texto: cs.color,
      fondo: efectivo(b),
      borde: cs.borderTopColor,
      sombra: cs.boxShadow
    };
  });
  document.getElementById('probe-out').textContent = JSON.stringify(out);
`;

let page;
try {
    page = execFileSync('php', [fixture, 'page'], { encoding: 'utf8', maxBuffer: 32 * 1024 * 1024 });
} catch (error) {
    assert(false, `La fixture no pudo montar los chips: ${String(error.stderr || error.message).trim()}`);
    console.log(`Failures: ${failures}`);
    process.exit(1);
}
page = page.replace('</body>', `<script>window.addEventListener('load', function () {${probe}});</script></body>`);
const file = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'insight-')), 'page.html');
fs.writeFileSync(file, page);
const dom = execFileSync(chromium, [
    '--headless=new', '--disable-gpu', '--no-sandbox', '--hide-scrollbars',
    '--window-size=1200,1400', '--virtual-time-budget=6000', '--dump-dom', `file://${file}`,
], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024, stdio: ['ignore', 'pipe', 'ignore'] });
const match = dom.match(/<pre id="probe-out"[^>]*>([\s\S]*?)<\/pre>/);
if (!match || match[1].trim() === '') {
    throw new Error('El navegador no devolvio medidas de los chips.');
}
const medidas = JSON.parse(match[1].replace(/&quot;/g, '"').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>'));

const canales = (valor) => (String(valor).match(/[\d.]+/g) || []).slice(0, 3).map(Number);
const luminancia = (rgb) => {
    const [r, g, b] = rgb.map((c) => {
        const v = c / 255;
        return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
    });
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
};
const contraste = (a, b) => {
    const A = luminancia(canales(a));
    const B = luminancia(canales(b));
    return (Math.max(A, B) + 0.05) / (Math.min(A, B) + 0.05);
};
// El anillo llega dentro de `box-shadow`: `rgb(...) 0px 0px 0px 2px inset`.
const colorDeSombra = (sombra) => {
    const m = String(sombra).match(/rgba?\([^)]*\)/);
    return m ? m[0] : null;
};

const claves = Object.keys(medidas);
assert(claves.length === 10, `Se miden los CINCO chips en los DOS estados (obtenido: ${claves.length}).`);

claves.forEach((clave) => {
    const m = medidas[clave];
    const texto = contraste(m.texto, m.fondo);
    assert(
        texto >= 4.5,
        `${clave}: TEXTO ${texto.toFixed(2)}:1 sobre ${m.fondo} (AA exige 4.5).`
    );
});

claves.filter((c) => c.endsWith(':on')).forEach((clave) => {
    const m = medidas[clave];
    const anillo = colorDeSombra(m.sombra);
    assert(
        anillo !== null && /inset/.test(String(m.sombra)),
        `${clave}: el seleccionado lleva anillo interior (sombra: ${String(m.sombra).slice(0, 60)}).`
    );
    if (anillo === null) {
        return;
    }
    const razon = contraste(anillo, m.fondo);
    assert(
        razon >= 3,
        `${clave}: ANILLO ${razon.toFixed(2)}:1 contra el fondo del chip (1.4.11 exige 3).`
    );
});

// EL TONO NO CAMBIA ENTRE ESTADOS. Es lo que separa este patron del anterior.
claves.filter((c) => c.endsWith(':on')).forEach((clave) => {
    const id = clave.replace(':on', '');
    const on = medidas[clave];
    const off = medidas[`${id}:off`];
    assert(
        on.texto === off.texto && on.fondo === off.fondo && on.borde === off.borde,
        `${id}: EL TONO ES EL MISMO seleccionado y sin seleccionar (texto ${on.texto}/${off.texto}, fondo ${on.fondo}/${off.fondo}).`
    );
});

// El seleccionado tiene que distinguirse de algo: sin anillo, dos chips del
// mismo tono se leerian identicos.
claves.filter((c) => c.endsWith(':off')).forEach((clave) => {
    const m = medidas[clave];
    assert(
        !/inset/.test(String(m.sombra)) || /rgba\(0, 0, 0, 0\)/.test(String(m.sombra)),
        `${clave}: el NO seleccionado no lleva anillo (sombra: ${String(m.sombra).slice(0, 60)}).`
    );
});

console.log(failures === 0
    ? 'OK: los cinco chips de insight pasan AA en los dos estados y la seleccion se marca sin tocar el tono.'
    : `Failures: ${failures}`);
process.exit(failures === 0 ? 0 : 1);
