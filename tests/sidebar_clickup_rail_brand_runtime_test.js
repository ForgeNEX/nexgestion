const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const { JSDOM } = require('jsdom');

/**
 * El rail no tiene destinos propios: solo conmuta grupos.
 *
 * Esta prueba nacio afirmando lo contrario. Durante el lote "un solo pin de
 * CRM" el logo de marca paso a enlazar al Dashboard, porque Panel era un pin
 * aparte y hacia falta una vuelta al inicio. Al plegarse Panel dentro del pin
 * del CRM, ese destino ya vive en la lista de NAVEGACION y el enlace se
 * retiro: dos caminos al mismo sitio en el mismo carril no son un atajo.
 *
 * Se conserva la prueba, invertida, porque esto ha cambiado dos veces en un
 * dia y es justo lo que conviene fijar. Comprueba el markup REAL renderizado
 * por PHP -no una cadena buscada en el fichero-: que nada del rail navega.
 *
 * Lo que NO comprueba, a proposito: que el logo se vea. Eso es CSS y lo
 * gobierna .crm-brand-logo, compartida con la cabecera movil.
 */

const renderRail = (activeView) =>
  execFileSync('php', [path.join(__dirname, 'fixtures', 'sidebar_rail_brand_render.php'), activeView], {
    encoding: 'utf8',
  });

let failures = 0;
const check = (condition, message) => {
  console.log(`${condition ? '[PASS]' : '[FAIL]'} ${message}`);
  if (!condition) failures += 1;
};

for (const activeView of ['dashboard', 'clientes']) {
  const dom = new JSDOM(`<!doctype html><html><body>${renderRail(activeView)}</body></html>`);
  const doc = dom.window.document;

  const brand = doc.querySelector('.crm-brand-logo');
  check(brand !== null, `El rail sigue pintando el logo de marca (vista activa: ${activeView}).`);
  check(
    brand !== null && brand.closest('a') === null,
    'El logo es decorativo: no es ni vive dentro de un enlace.'
  );

  /* La regla de fondo, mas amplia que el logo: en la ZONA DE NAVEGACION del
     rail -la marca y la pista de grupos- nada lleva a una vista. Los destinos
     del CRM viven en el panel contextual.
     El menu de cuenta del pie queda fuera a proposito: perfil y cerrar sesion
     si son enlaces, y deben serlo. Lo descubrio esta misma prueba cuando la
     primera version afirmaba "nada del rail navega" a secas. */
  const navZones = [...doc.querySelectorAll('.clickup-shell__top, .clickup-nav-track')];
  check(navZones.length > 0, 'La prueba encuentra la marca y la pista de grupos.');
  const anchors = navZones.flatMap((zone) => [...zone.querySelectorAll('a[href], [hx-get]')]);
  check(
    anchors.length === 0,
    `Nada navega en la marca ni en la pista de grupos. Encontrados: ${anchors.map((a) => a.outerHTML.slice(0, 60)).join(' | ') || 'ninguno'}.`
  );

  const groupButtons = [...doc.querySelectorAll('[data-clickup-rail-group]')];
  check(groupButtons.length > 0, 'El rail sigue pintando botones de grupo.');
  check(
    groupButtons.every((b) => b.tagName === 'BUTTON'),
    'Cada grupo del rail es un <button>: conmuta, no navega.'
  );
}

console.log(`\nFailures: ${failures}`);
process.exit(failures === 0 ? 0 : 1);
