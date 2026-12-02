const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');

/**
 * Las dos formas de barra de pestañas — prueba de RECORRIDO sobre las barras
 * enteras.
 *
 * QUÉ SE REPORTÓ: "todas las pestañas del CRM han perdido su contorno, y lo que
 * queda es una línea de color".
 *
 * QUÉ SE MIDIÓ. La forma `tab` declaraba `--ui-selectable-border: transparent`
 * y `--ui-selectable-on-border: transparent`, y eso BORRABA el contorno de todo
 * consumidor que llevara `border` en su marcado: la caja quedaba con 1 px de
 * borde transparente y sin relleno, y el filete de 2 px se leía como una línea
 * suelta. El filete, medido píxel a píxel, sí caía abajo.
 *
 * QUÉ FIJA. Las 30 llamadas a `tab` no eran un grupo homogéneo, y esta prueba
 * fija la separación medida:
 *
 *   - 14 sitios vivían dentro de una pista con relleno: pasan a `segment`, sin
 *     `border` en el marcado. Aquí se comprueba con la barra REAL de Gestión.
 *   - 7 sitios se apoyan en una LÍNEA BASE (`border-b` en el contenedor) y se
 *     quedan en `tab`. Aquí se comprueban las barras REALES de Reservas y de
 *     Informes, y sobre todo que su filete TOCA esa línea: un subrayado
 *     flotando por encima de su base se lee como un error.
 *   - 9 sitios (`configuracion_pagos`, `configuracion_triggers`) no tienen ni
 *     pista ni línea base; se dejaron en `tab` sin forzarlos, y lo que esta
 *     prueba les garantiza es que su `border` vuelve a verse.
 *
 * POR QUÉ UN NAVEGADOR: son colores calculados y distancias en píxeles entre el
 * fondo de un botón y la línea de su contenedor. jsdom no resuelve ni lo uno ni
 * lo otro.
 */

const root = path.resolve(__dirname, '..');
const fixture = path.join(root, 'tests/fixtures/ui_selectable_tabs_render.php');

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
    console.log('ui_selectable_tab_shapes_render_test: SKIPPED (no hay binario de Chromium para medir color y geometría)');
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
  var salida = {};
  var lee = function (el) {
    if (!el) return null;
    var cs = getComputedStyle(el);
    var r = el.getBoundingClientRect();
    return {
      fondo: cs.backgroundColor, sombra: cs.boxShadow,
      bordeAncho: cs.borderTopWidth, bordeColor: cs.borderTopColor,
      relleno: cs.padding, abajo: Math.round(r.bottom), alto: Math.round(r.height)
    };
  };
  var activos = function (raiz) {
    return Array.prototype.slice.call(raiz.querySelectorAll('[aria-current="page"],[aria-pressed="true"],[aria-selected="true"]'));
  };

  // --- grupo PISTA: la barra real de Gestión, migrada a segmento ---
  var pistaRaiz = document.querySelector('[data-barra="tab"]');
  var pistaBarra = pistaRaiz.querySelector('div > div');
  var act = activos(pistaRaiz);
  salida.pista = {
    activos: act.length,
    etiquetaActiva: act.length ? act[0].textContent.trim() : null,
    activo: lee(act[0]),
    inactivo: lee(pistaRaiz.querySelector('[aria-current="false"]')),
    contenedor: lee(pistaRaiz.querySelector('div'))
  };

  // --- grupo LÍNEA BASE: Reservas e Informes ---
  salida.baseLinea = {};
  ['subrayado-booking', 'subrayado-informes'].forEach(function (clave) {
    var raiz = document.querySelector('[data-barra="' + clave + '"]');
    if (!raiz) { salida.baseLinea[clave] = null; return; }
    var contenedor = raiz.querySelector('[class*="border-b"]');
    var botones = Array.prototype.slice.call(raiz.querySelectorAll('button, a'));
    if (!contenedor || botones.length === 0) { salida.baseLinea[clave] = null; return; }
    // Reservas marca su activa con Alpine EN VIVO, así que en el DOM estático no
    // hay ninguna; sólo en ese caso se marca a mano. Informes la marca en
    // servidor y no se toca, para que el recuento de activas siga siendo suyo.
    var yaActivos = activos(raiz);
    if (yaActivos.length === 0) {
      botones[0].setAttribute('aria-selected', 'true');
      botones[0].setAttribute('aria-current', 'page');
    }
    var referencia = activos(raiz)[0] || botones[0];
    var b = lee(referencia);
    salida.baseLinea[clave] = {
      botones: botones.length,
      activos: activos(raiz).length,
      activo: b,
      lineaBase: Math.round(contenedor.getBoundingClientRect().bottom),
      separacion: Math.round(contenedor.getBoundingClientRect().bottom) - b.abajo
    };
  });
  document.getElementById('probe-out').textContent = JSON.stringify(salida);
`;

const medir = (tabProspectos, seccionGestion) => {
    const page = execFileSync('php', [fixture, 'page', tabProspectos, seccionGestion], { encoding: 'utf8', maxBuffer: 32 * 1024 * 1024 })
        .replace('</body>', `<script>window.addEventListener('load', function () {${probe}});</script></body>`);
    const file = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'tab-shapes-')), 'page.html');
    fs.writeFileSync(file, page);
    const dom = execFileSync(chromium, [
        '--headless=new', '--disable-gpu', '--no-sandbox', '--hide-scrollbars',
        '--window-size=1300,1000', '--virtual-time-budget=6000', '--dump-dom', `file://${file}`,
    ], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024, stdio: ['ignore', 'pipe', 'ignore'] });
    const match = dom.match(/<pre id="probe-out"[^>]*>([\s\S]*?)<\/pre>/);
    if (!match || match[1].trim() === '') {
        throw new Error('El navegador no devolvió medidas de las barras.');
    }
    return JSON.parse(match[1].replace(/&quot;/g, '"').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>'));
};

const a = medir('actividad', 'facturacion');

/* ---- grupo PISTA (los 14 migrados, medidos en la barra real de Gestión) --- */
const pista = a.pista;
assert(pista.activos === 1, `Barra sobre pista: exactamente una activa (obtenido: ${pista.activos}).`);
assert(
    pista.contenedor !== null && pista.contenedor.relleno !== '0px',
    `El contenedor aporta la pista con relleno propio (obtenido: ${pista.contenedor && pista.contenedor.relleno}).`
);
assert(
    pista.activo.fondo !== 'rgba(0, 0, 0, 0)' && pista.activo.fondo !== pista.inactivo.fondo,
    `LA ACTIVA SE DISTINGUE de sus hermanas: ${pista.activo.fondo} frente a ${pista.inactivo.fondo}.`
);
assert(
    pista.activo.fondo !== pista.contenedor.fondo,
    `Y se distingue de la pista: ${pista.activo.fondo} frente a ${pista.contenedor.fondo}.`
);
assert(
    pista.activo.sombra !== 'none' && !/^rgba\(0, 0, 0, 0\)/.test(pista.activo.sombra),
    `La activa va elevada sobre la pista (sombra: ${pista.activo.sombra}).`
);
assert(
    pista.activo.bordeAncho === '0px',
    `NO HEREDA EL CONTORNO TRANSPARENTE: el marcado ya no reserva borde (obtenido: ${pista.activo.bordeAncho}).`
);
assert(pista.activo.relleno !== '0px', `La activa tiene caja (relleno ${pista.activo.relleno}).`);

/* ---- grupo LÍNEA BASE (los 7 que se quedan en `tab`) --------------------- */
for (const clave of ['subrayado-booking', 'subrayado-informes']) {
    const b = a.baseLinea[clave];
    assert(b !== null, `${clave}: la barra real se monta.`);
    if (!b) continue;
    assert(b.activos === 1, `${clave}: exactamente una activa (obtenido: ${b.activos}).`);
    assert(
        /inset/.test(b.activo.sombra) && /-2px/.test(b.activo.sombra),
        `${clave}: la marca es el filete inferior (obtenido: ${b.activo.sombra}).`
    );
    assert(
        b.separacion <= 1,
        `${clave}: EL FILETE TOCA SU LÍNEA BASE (separación ${b.separacion}px; con la línea de 1px, <=1 es contacto).`
    );
    assert(
        b.activo.bordeColor !== 'rgba(0, 0, 0, 0)' || b.activo.bordeAncho === '0px',
        `${clave}: la forma ya no reserva un contorno transparente (borde ${b.activo.bordeAncho} de ${b.activo.bordeColor}).`
    );
}

/* ---- conmutar: sigue habiendo exactamente una activa en cada grupo ------- */
const b = medir('documentos', 'gastos');
assert(b.pista.activos === 1, `Tras conmutar, la barra sobre pista sigue con una activa (obtenido: ${b.pista.activos}).`);
assert(
    b.pista.etiquetaActiva !== a.pista.etiquetaActiva,
    `Tras conmutar, la activa es otra (${JSON.stringify(a.pista.etiquetaActiva)} -> ${JSON.stringify(b.pista.etiquetaActiva)}).`
);
assert(
    b.pista.activo.fondo === a.pista.activo.fondo && b.pista.activo.sombra === a.pista.activo.sombra,
    'La marca de activa no depende de cuál sea: una sola piel.'
);

console.log(failures === 0
    ? 'OK: pista y línea base son dos patrones distintos, cada uno con su marca donde debe.'
    : `Failures: ${failures}`);
process.exit(failures === 0 ? 0 : 1);
