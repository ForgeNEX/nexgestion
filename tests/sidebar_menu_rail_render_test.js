const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const { JSDOM } = require('jsdom');

/**
 * Carril lateral legacy — prueba de RENDER, no de cadena.
 *
 * Monta el markup REAL de views/sidebar_menu.php (renderizado por PHP con datos
 * sintéticos vía tests/fixtures/sidebar_menu_rail_render.php, sin PDO y sin
 * GestorModulos) dentro del contenedor REAL del carril y con el CSS REAL de
 * assets/css/crm-compact-base.css, y comprueba con getComputedStyle:
 *
 *   1. Colapsado (data-sidebar-rail="collapsed") quedan sólo los iconos: cada
 *      etiqueta, cada rótulo de sección, cada chevron y cada bloque de hijos
 *      computa display:none mientras el icono sigue visible.
 *   2. Expandido aparecen los nombres.
 *   3. Una entrada marcada como oculta en la configuración no llega al DOM.
 *   4. Una entrada guardada SIN el campo nuevo sigue siendo visible: es la
 *      compatibilidad de las configuraciones ya guardadas.
 *
 * Por qué la regla base del colapso no vive dentro de un @media: jsdom NO
 * evalúa media queries al resolver estilos, así que una regla enterrada en
 * `@media (min-width: 1024px)` sería invisible para esta prueba. El colapso se
 * escribe sin media query y se ANULA por debajo de 1024 px, que es donde el
 * mismo <aside> hace de cajón móvil (ver el bloque de comentarios del CSS).
 */

const root = path.resolve(__dirname, '..');
const css = fs.readFileSync(path.join(root, 'assets/css/crm-compact-base.css'), 'utf8');

let failures = 0;
const assert = (condition, message) => {
    console.log(`${condition ? '[PASS]' : '[FAIL]'} ${message}`);
    if (!condition) {
        failures += 1;
    }
};

const menuHtml = execFileSync('php', [path.join(__dirname, 'fixtures', 'sidebar_menu_rail_render.php')], {
    encoding: 'utf8',
});

const railFor = (state) => {
    const dom = new JSDOM(
        `<!doctype html><html><head><style>${css}</style></head><body>
  <aside id="legacy-sidebar-shell" class="nxg-rail" data-sidebar-rail="${state}">
    <div class="nxg-rail__column">
      <div class="nxg-rail__head">
        <a class="nxg-rail__brand"><span class="nxg-rail__brand-name">NEXGestión</span></a>
      </div>
      <div id="sidebar-menu-container" class="nxg-rail__nav">${menuHtml}</div>
    </div>
  </aside>
</body></html>`,
        { pretendToBeVisual: true }
    );

    const { document, getComputedStyle } = dom.window;
    const display = (el) => getComputedStyle(el).display;
    const all = (selector) => Array.from(document.querySelectorAll(selector));

    return { document, display, all };
};

const collapsed = railFor('collapsed');
const expanded = railFor('expanded');

/* 1. Colapsado: sólo iconos. */
const collapsedLabels = collapsed.all('.nxg-rail__nav .nxg-rail__label');
assert(collapsedLabels.length >= 3, `El fixture aporta etiquetas que comprobar (${collapsedLabels.length}).`);
assert(
    collapsedLabels.every((el) => collapsed.display(el) === 'none'),
    'Colapsado: ninguna etiqueta de entrada se pinta.'
);
const collapsedSections = collapsed.all('.nxg-rail__nav .nxg-rail__section');
assert(collapsedSections.length >= 2, `El fixture aporta rótulos de sección que comprobar (${collapsedSections.length}).`);
assert(
    collapsedSections.every((el) => collapsed.display(el) === 'none'),
    'Colapsado: los rótulos de sección tampoco se pintan.'
);
assert(
    collapsed.all('.nxg-rail__nav .nxg-rail__chevron').length > 0
        && collapsed.all('.nxg-rail__nav .nxg-rail__chevron').every((el) => collapsed.display(el) === 'none'),
    'Colapsado: el chevron desaparece, porque en 96 px no hay dónde desplegar.'
);
assert(
    collapsed.all('.nxg-rail__nav .nxg-rail__children').length > 0
        && collapsed.all('.nxg-rail__nav .nxg-rail__children').every((el) => collapsed.display(el) === 'none'),
    'Colapsado: el bloque de hijos queda fuera.'
);

const collapsedIcons = collapsed.all('.nxg-rail__nav .nxg-rail__icon');
assert(collapsedIcons.length >= 3, `El fixture aporta iconos que comprobar (${collapsedIcons.length}).`);
assert(
    collapsedIcons.every((el) => collapsed.display(el) !== 'none'),
    'Colapsado: los iconos siguen visibles. Es lo único que queda.'
);
assert(
    collapsed.all('.nxg-rail__nav .nxg-rail__link').every((el) => el.getAttribute('title')),
    'Colapsado: cada entrada lleva title, que es el nombre accesible al pasar el ratón.'
);
assert(
    collapsed.display(collapsed.document.querySelector('.nxg-rail__brand-name')) === 'none',
    'Colapsado: la marca se reduce a su icono.'
);

/* 2. Expandido: aparecen los nombres. */
const expandedLabels = expanded.all('.nxg-rail__nav .nxg-rail__label');
assert(
    expandedLabels.length === collapsedLabels.length
        && expandedLabels.every((el) => expanded.display(el) !== 'none'),
    'Expandido: se pintan exactamente las mismas etiquetas, ahora visibles.'
);
assert(
    expandedLabels.some((el) => el.textContent.trim() === 'Clientes')
        && expandedLabels.some((el) => el.textContent.trim() === 'Panel'),
    'Expandido: los nombres de las entradas están en el DOM.'
);
assert(
    expanded.all('.nxg-rail__nav .nxg-rail__children').every((el) => expanded.display(el) !== 'none'),
    'Expandido: el bloque de hijos vuelve; quien manda dentro es x-show="openGroup".'
);
assert(
    expanded.display(expanded.document.querySelector('.nxg-rail__brand-name')) !== 'none',
    'Expandido: la marca recupera su nombre.'
);

/* 3 y 4. Visibilidad por configuración. */
const titles = expandedLabels.map((el) => el.textContent.trim());
assert(
    !titles.includes('Informes ocultos'),
    'Una entrada marcada como oculta en la configuración no se pinta.'
);
assert(
    titles.includes('Panel'),
    'Una configuración guardada SIN el campo nuevo sigue siendo visible.'
);
assert(
    !menuHtml.includes('Informes ocultos'),
    'La entrada oculta no viaja al cliente: se filtra en el servidor, no se esconde con CSS.'
);

console.log(`\nFailures: ${failures}`);
process.exit(failures > 0 ? 1 : 0);
