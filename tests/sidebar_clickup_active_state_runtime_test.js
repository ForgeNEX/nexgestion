const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const { JSDOM } = require('jsdom');

/**
 * Frontera del corte que retiró la personalización del sidebar.
 *
 * Al borrar del <script> de views/sidebar_clickup.php los dos runtimes de
 * personalización (__clickupPinContextMenu y __clickupSidebarSortRuntime) el
 * riesgo real no era un error visible sino desalinear las llaves del IIFE y
 * dejar __clickupSidebarActiveState sin engancharse: el rail dejaría de
 * resaltar la vista activa tras cada navegación, en silencio.
 *
 * Este test NO comprueba cadenas. Extrae el <script> del fichero REAL por
 * bytes (sin retipearlo), lo evalúa en jsdom sobre el markup REAL del panel
 * -renderizado por PHP vía tests/fixtures/sidebar_active_state_render.php- y
 * dispara los TRES eventos a los que activeState se ata (DOMContentLoaded,
 * htmx:afterSwap sobre #main-content y popstate), comprobando que la clase
 * .is-active se mueve de verdad en el DOM, alias de vista incluidos.
 */

const sidebarSource = fs.readFileSync(
  path.join(__dirname, '..', 'views', 'sidebar_clickup.php'),
  'utf8'
);

const scriptOpen = sidebarSource.indexOf('<script>');
const scriptClose = sidebarSource.indexOf('</script>', scriptOpen);
if (scriptOpen === -1 || scriptClose === -1) {
  throw new Error('views/sidebar_clickup.php ya no contiene el bloque <script> del shell.');
}
const runtimeSource = sidebarSource.slice(scriptOpen + '<script>'.length, scriptClose);

if (runtimeSource.includes('<?php')) {
  throw new Error(
    'El <script> del sidebar volvió a interpolar PHP: este test lo evalúa tal cual y dejaría de ser fiable.'
  );
}
if (!runtimeSource.includes('window.__clickupSidebarActiveState')) {
  throw new Error('El runtime de estado activo desapareció del <script> del sidebar.');
}

const renderPanel = () =>
  execFileSync('php', [path.join(__dirname, 'fixtures', 'sidebar_active_state_render.php')], {
    encoding: 'utf8',
  });

const dom = new JSDOM(
  `<!doctype html>
<html><body>
  <div id="sidebar-clickup-shell">${renderPanel()}</div>
  <main id="main-content"></main>
</body></html>`,
  {
    runScripts: 'outside-only',
    pretendToBeVisual: true,
    // El fixture renderiza con $active_view = 'dashboard'; la URL dice otra
    // cosa, así que el primer pintado del runtime tiene algo real que corregir.
    url: 'http://localhost/admin.php?view=clientes',
  }
);

const { window } = dom;

const settle = async () => {
  await new Promise((resolve) => window.requestAnimationFrame(() => resolve()));
  await new Promise((resolve) => window.setTimeout(resolve, 20));
};

const activeViews = () =>
  Array.from(window.document.querySelectorAll('[data-clickup-main-item="1"][data-view-id].is-active'))
    .map((el) => el.getAttribute('data-view-id'))
    .sort();

const expectActive = (expected, context) => {
  const got = activeViews();
  if (got.join(',') !== expected.join(',')) {
    throw new Error(`${context}: se esperaba activo [${expected.join(', ')}] y hay [${got.join(', ')}].`);
  }
};

const fireDomContentLoaded = () => {
  window.document.dispatchEvent(new window.Event('DOMContentLoaded', { bubbles: true }));
};
const fireAfterSwap = () => {
  window.document
    .getElementById('main-content')
    .dispatchEvent(new window.Event('htmx:afterSwap', { bubbles: true }));
};
const firePopstate = () => {
  window.dispatchEvent(new window.Event('popstate'));
};

(async () => {
  const nodesBefore = window.document.querySelectorAll('[data-clickup-main-item="1"][data-view-id]').length;
  if (nodesBefore !== 4) {
    throw new Error(`El fixture debe entregar cuatro entradas marcadas; entregó ${nodesBefore}.`);
  }

  window.eval(runtimeSource);
  await settle();

  const runtime = window.__clickupSidebarActiveState;
  if (!runtime || runtime.bound !== true) {
    throw new Error('activeState no quedó publicado en window ni marcado como enganchado tras evaluar el script.');
  }

  // 1. Primer pintado: lo resuelve el requestAnimationFrame del propio script,
  // que corrige el activo obsoleto que traía el markup del servidor.
  expectActive(['clientes'], 'Primer pintado con ?view=clientes');

  // 2. DOMContentLoaded.
  dom.reconfigure({ url: 'http://localhost/admin.php?view=dashboard' });
  fireDomContentLoaded();
  await settle();
  expectActive(['dashboard'], 'Tras DOMContentLoaded con ?view=dashboard');

  // 3. htmx:afterSwap sobre #main-content, con alias de vista
  // (propuestas_presupuestos comparte estado activo con gestion).
  dom.reconfigure({ url: 'http://localhost/admin.php?view=propuestas_presupuestos' });
  fireAfterSwap();
  await settle();
  expectActive(['gestion'], 'Tras htmx:afterSwap con ?view=propuestas_presupuestos');

  // 4. popstate, con el segundo alias declarado.
  dom.reconfigure({ url: 'http://localhost/admin.php?view=formularios_builder' });
  firePopstate();
  await settle();
  expectActive(['formularios_submissions'], 'Tras popstate con ?view=formularios_builder');

  // 5. Un swap reemplaza el markup del panel: los nodos NUEVOS deben quedar
  // marcados, que es justo lo que se pierde si activeState no se engancha.
  dom.reconfigure({ url: 'http://localhost/admin.php?view=clientes' });
  window.document.getElementById('sidebar-clickup-shell').innerHTML = renderPanel();
  // El servidor entrega el activo que conocía al renderizar (dashboard, el
  // $active_view del fixture): es exactamente el estado obsoleto que el
  // runtime tiene que corregir tras el swap.
  expectActive(['dashboard'], 'Markup recién servido, antes del afterSwap');
  fireAfterSwap();
  await settle();
  expectActive(['clientes'], 'Tras un swap real del sidebar');

  // 6. El fragmento se sirve otra vez tras el swap: el guard debe reutilizar la
  // MISMA instancia y no volver a atar los tres listeners (un doble enganche
  // duplicaría cada actualización).
  let updates = 0;
  const realUpdate = runtime.update.bind(runtime);
  runtime.update = function countingUpdate() {
    updates += 1;
    return realUpdate();
  };

  window.eval(runtimeSource);
  await settle();
  if (window.__clickupSidebarActiveState !== runtime) {
    throw new Error('Reevaluar el fragmento creó una segunda instancia de activeState en vez de reutilizar el guard.');
  }
  if (updates !== 1) {
    throw new Error(`Reevaluar el fragmento debe disparar una sola actualización (la del rAF); disparó ${updates}.`);
  }

  updates = 0;
  firePopstate();
  await settle();
  if (updates !== 1) {
    throw new Error(`popstate debe actualizar una sola vez; actualizó ${updates}: los listeners se duplicaron.`);
  }

  updates = 0;
  fireAfterSwap();
  await settle();
  if (updates !== 1) {
    throw new Error(`htmx:afterSwap debe actualizar una sola vez; actualizó ${updates}: los listeners se duplicaron.`);
  }

  updates = 0;
  fireDomContentLoaded();
  await settle();
  if (updates !== 1) {
    throw new Error(`DOMContentLoaded debe actualizar una sola vez; actualizó ${updates}: los listeners se duplicaron.`);
  }

  // 7. Un afterSwap de otro destino no debe tocar el sidebar.
  dom.reconfigure({ url: 'http://localhost/admin.php?view=gestion' });
  updates = 0;
  window.document
    .getElementById('sidebar-clickup-shell')
    .dispatchEvent(new window.Event('htmx:afterSwap', { bubbles: true }));
  await settle();
  if (updates !== 0) {
    throw new Error('Un htmx:afterSwap cuyo target no es #main-content no debe reevaluar el estado activo.');
  }

  console.log('sidebar_clickup_active_state_runtime_test: OK');
})().catch((error) => {
  console.error(error);
  process.exit(1);
});
