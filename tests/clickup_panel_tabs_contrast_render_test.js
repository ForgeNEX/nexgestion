const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');

/**
 * PESTAÑAS DEL PANEL DEL RAIL, MEDIDAS EN CLARO Y EN OSCURO.
 *
 * QUÉ SE REPORTÓ. De las veintiocho barras del core, "Navegación / Acciones"
 * era la única que seguía con el diseño viejo.
 *
 * POR QUÉ NO SE VEÍA ANTES. Al migrarla se conservó su aspecto alimentando la
 * primitiva con `--clickup-panel-bg`, que es el fondo DEL PANEL. La fixture
 * compartida la medía con valores fijos inyectados a mano, así que daba verde:
 * medía un decorado, no la cadena de tokens real. Con los tokens de producción,
 * el seleccionado salía en rgb(221,226,235) sobre una pista rgb(233,238,245)
 * -es decir, HUNDIDO, y exactamente del color del panel que hay detrás-, justo
 * al revés que las otras veintisiete, donde el seleccionado se ELEVA.
 *
 * QUÉ FIJA. El fondo y la marca del seleccionado salen ya de
 * `.ui-selectable--segment` con los tokens semánticos: `surface-card` sobre
 * `surface-sunken`. Eso es una RELACIÓN -elevado sobre hundido-, no un color,
 * y por eso esta prueba la mide en los DOS modos: un tema oscuro voltea los
 * primitivos y la relación tiene que sobrevivir. Una pista que funcione en
 * claro y desaparezca en oscuro es la misma separación 0 que ya se cazó once
 * veces.
 *
 * SOBRE EL MODO OSCURO. El repositorio sólo envía `nexo-foundation`, que es
 * claro, así que la fixture simula el oscuro volteando los primitivos de
 * superficie y contenido. No mide "el tema oscuro real" -no existe todavía-,
 * mide lo único que hay que garantizar: que la separación no dependa de que el
 * fondo sea claro.
 */

const root = path.resolve(__dirname, '..');
const fixture = path.join(root, 'tests/fixtures/clickup_panel_tabs_render.php');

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
    console.log('clickup_panel_tabs_contrast_render_test: SKIPPED (no hay binario de Chromium)');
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
  var st = document.createElement('style');
  st.textContent = '*{transition:none !important}';
  document.head.appendChild(st);
  var panel = document.querySelector('.clickup-context-panel');
  var pista = document.querySelector('.clickup-context-panel__tabs');
  var tabs = pista.querySelectorAll('.clickup-context-panel__tab');
  var lee = function (el) {
    var cs = getComputedStyle(el);
    var r = el.getBoundingClientRect();
    return { fondo: cs.backgroundColor, texto: cs.color, sombra: cs.boxShadow,
             alto: Math.round(r.height), relleno: cs.padding };
  };
  document.getElementById('probe-out').textContent = JSON.stringify({
    panel: getComputedStyle(panel).backgroundColor,
    pistaFondo: getComputedStyle(pista).backgroundColor,
    pistaRelleno: getComputedStyle(pista).padding,
    activa: lee(tabs[0]),
    inactiva: lee(tabs[1]),
    usanPrimitiva: Array.prototype.every.call(tabs, function (t) { return t.classList.contains('ui-selectable--segment'); }),
    pistaEsPrimitiva: pista.classList.contains('ui-selectable-track')
  });
`;

const medir = (modo) => {
    let page;
    try {
        page = execFileSync('php', [fixture, modo], { encoding: 'utf8', maxBuffer: 32 * 1024 * 1024 });
    } catch (error) {
        assert(false, `No se pudo montar el panel en modo ${modo}: ${String(error.stderr || error.message).split('\n')[0]}`);
        return null;
    }
    page = page.replace('</body>', `<script>window.addEventListener('load', function () {${probe}});</script></body>`);
    const file = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'clickup-')), 'page.html');
    fs.writeFileSync(file, page);
    const dom = execFileSync(chromium, [
        '--headless=new', '--disable-gpu', '--no-sandbox', '--hide-scrollbars',
        '--window-size=700,500', '--virtual-time-budget=5000', '--dump-dom', `file://${file}`,
    ], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024, stdio: ['ignore', 'pipe', 'ignore'] });
    const match = dom.match(/<pre id="probe-out"[^>]*>([\s\S]*?)<\/pre>/);
    if (!match || match[1].trim() === '') {
        assert(false, `El navegador no devolvió medidas del panel en modo ${modo}.`);
        return null;
    }
    return JSON.parse(match[1].replace(/&quot;/g, '"').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>'));
};

/*
 * Los fondos pueden llegar como `rgb(...)` o como `color(srgb ...)` según de
 * qué token vengan; sin normalizar, un `color(srgb 0.86 0.88 0.92)` se lee como
 * "865, 888, 921" y da separaciones absurdas que tapan el fallo.
 */
const canales = (valor) => {
    const srgb = String(valor).match(/color\(srgb\s+([\d.]+)\s+([\d.]+)\s+([\d.]+)/);
    if (srgb) return [1, 2, 3].map((i) => Math.round(parseFloat(srgb[i]) * 255));
    const n = (String(valor).match(/\d+/g) || []).slice(0, 3).map(Number);
    return n.length < 3 ? null : n;
};
const separacion = (a, b) => {
    const A = canales(a);
    const B = canales(b);
    if (!A || !B) return null;
    return Math.abs(A[0] - B[0]) + Math.abs(A[1] - B[1]) + Math.abs(A[2] - B[2]);
};
const luminancia = (valor) => {
    const c = canales(valor);
    return c ? (0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2]) : null;
};

const MINIMA = 18;

['claro', 'oscuro'].forEach((modo) => {
    const m = medir(modo);
    if (!m) return;

    assert(m.pistaEsPrimitiva, `${modo}: la pista la pide \`.ui-selectable-track\`, no una regla propia del panel.`);
    assert(m.usanPrimitiva, `${modo}: las dos pestañas consumen \`ui_selectable_classes('segment')\`.`);

    const sep = separacion(m.activa.fondo, m.pistaFondo);
    assert(
        sep !== null && sep >= MINIMA,
        `${modo}: LA SELECCIONADA SE DISTINGUE DE LA PISTA (activa ${m.activa.fondo}, pista ${m.pistaFondo}, separación ${sep}).`
    );

    // La dirección importa tanto como la distancia: `segment` marca ELEVANDO.
    // En claro eso es más claro que la pista; en oscuro, más claro también,
    // porque `surface-card` es la superficie elevada en cualquiera de los dos.
    const lActiva = luminancia(m.activa.fondo);
    const lPista = luminancia(m.pistaFondo);
    assert(
        lActiva !== null && lPista !== null && lActiva > lPista,
        `${modo}: la seleccionada va ELEVADA sobre la pista, no hundida (luminancia ${Math.round(lActiva)} frente a ${Math.round(lPista)}).`
    );

    // El fallo concreto que se reportó: la seleccionada era el fondo del panel.
    assert(
        separacion(m.activa.fondo, m.panel) !== null && separacion(m.activa.fondo, m.panel) >= 8,
        `${modo}: la seleccionada NO es el fondo del panel que hay detrás (activa ${m.activa.fondo}, panel ${m.panel}).`
    );

    assert(
        m.inactiva.fondo === 'rgba(0, 0, 0, 0)',
        `${modo}: la no seleccionada no pinta fondo propio: se lee sobre la pista (obtenido: ${m.inactiva.fondo}).`
    );
    assert(
        m.activa.sombra !== 'none' && !/^rgba\(0, 0, 0, 0\) 0px 0px 0px 0px/.test(m.activa.sombra),
        `${modo}: la seleccionada lleva la marca de elevación (sombra: ${m.activa.sombra}).`
    );
    assert(
        m.activa.texto !== m.inactiva.texto,
        `${modo}: y el texto de la seleccionada también cambia (${m.activa.texto} frente a ${m.inactiva.texto}).`
    );

    // La geometría del rail es delicada: darle pista no puede moverla.
    assert(
        m.activa.alto === 28 && m.activa.relleno === '0px 8px' && m.pistaRelleno === '2px',
        `${modo}: la caja del rail no se movió (pestaña ${m.activa.alto}px / ${m.activa.relleno}, pista ${m.pistaRelleno}).`
    );
});

console.log(failures === 0
    ? 'OK: el panel del rail usa pista y segmento, y la seleccionada se eleva sobre la pista en claro y en oscuro.'
    : `Failures: ${failures}`);
process.exit(failures === 0 ? 0 : 1);
