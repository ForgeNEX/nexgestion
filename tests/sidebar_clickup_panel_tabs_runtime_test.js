const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const { JSDOM } = require('jsdom');

/**
 * Comprueba que las pestañas NAVEGACIÓN/ACCIONES del panel contextual
 * CONMUTAN de verdad (CRMUI-053), no sólo que el markup declara las clases.
 *
 * Monta el x-data REAL de views/partials/sidebar_clickup_panel.php -renderizado
 * de verdad por PHP vía tests/fixtures/sidebar_panel_tabs_render.php, sin
 * reescribir su lógica- dentro de un ancestro que reproduce el contrato real
 * de #sidebar-clickup-shell (isSidebarGroup/sidebarExpanded/toggleSidebarExpanded,
 * admin.php), carga Alpine de verdad (mismo bundle que
 * sidebar_clickup_alpine_lifecycle_test.js) y dispara clicks reales sobre los
 * botones de pestaña, verificando el estado resultante en el DOM y en
 * localStorage — no cadenas de texto en el HTML servido.
 *
 * QUÉ CAMBIÓ AL RETIRAR EL SEGUNDO ORIGEN. La pestaña decía su estado DOS
 * veces: `aria-selected` y una clase `is-active` que sólo servía para que
 * `views/sidebar_clickup.php` la pintara por su cuenta, en paralelo a
 * `.ui-selectable`. Esa piel paralela se retiró: el botón consume ahora
 * `ui_selectable_classes('segment')` y su estado es SÓLO `aria-selected`, que
 * es además lo que anuncia un lector de pantalla. Esta prueba dejó de mirar
 * `is-active` EN LA PESTAÑA por eso; lo sigue mirando en el PANEL, donde la
 * clase no es piel sino visibilidad y no ha cambiado.
 */

const alpineSource = fs.readFileSync(
  path.join(__dirname, '..', 'assets', 'vendor', 'alpine', 'alpine.min.js'),
  'utf8'
);

const panelHtml = execFileSync('php', [path.join(__dirname, 'fixtures', 'sidebar_panel_tabs_render.php')], {
  encoding: 'utf8',
});

const dom = new JSDOM(`<!doctype html>
<html><body>
  <div id="sidebar-clickup-shell" x-data="{
    sidebarExpanded: true,
    isSidebarGroup(id) { return String(id || '') === 'grupo_test'; },
    setSidebarGroup() {},
    toggleSidebarExpanded() { this.sidebarExpanded = !this.sidebarExpanded; }
  }">
    ${panelHtml}
  </div>
</body></html>`, {
  runScripts: 'outside-only',
  pretendToBeVisual: true,
  url: 'http://localhost/admin.php',
});

const { window } = dom;
window.eval(alpineSource);

const settle = async () => {
  await Promise.resolve();
  await new Promise((resolve) => window.setTimeout(resolve, 0));
};

const hasClass = (el, cls) => el !== null && el.classList.contains(cls);

(async () => {
  await settle();

  const navTab = window.document.getElementById('clickup-panel-tab-grupo_test:nav');
  const actionsTab = window.document.getElementById('clickup-panel-tab-grupo_test:actions');
  const navPane = window.document.getElementById('clickup-panel-pane-grupo_test:nav');
  const actionsPane = window.document.getElementById('clickup-panel-pane-grupo_test:actions');

  if (!navTab || !actionsTab || !navPane || !actionsPane) {
    throw new Error('El fixture no produjo los cuatro nodos esperados (dos pestañas, dos paneles).');
  }

  // Estado inicial: NAVEGACIÓN activa, ACCIONES no, sin preferencia guardada.
  if (navTab.getAttribute('aria-selected') !== 'true' || actionsTab.getAttribute('aria-selected') === 'true') {
    throw new Error('Estado inicial incorrecto: la pestaña Navegación debe empezar activa.');
  }
  if (!navTab.classList.contains('ui-selectable') || !actionsTab.classList.contains('ui-selectable--segment')) {
    throw new Error('Las pestañas del panel deben consumir la primitiva del seleccionado, no una piel propia.');
  }
  if (!hasClass(navPane, 'is-active') || hasClass(actionsPane, 'is-active')) {
    throw new Error('Estado inicial incorrecto: el panel de Navegación debe empezar visible y el de Acciones oculto.');
  }
  if (navTab.getAttribute('aria-selected') !== 'true' || actionsTab.getAttribute('aria-selected') !== 'false') {
    throw new Error('aria-selected inicial incorrecto.');
  }

  // Clic real en la pestaña ACCIONES: debe conmutar, no sólo pintar la clase
  // en el servidor.
  actionsTab.dispatchEvent(new window.MouseEvent('click', { bubbles: true }));
  await settle();

  if (navTab.getAttribute('aria-selected') === 'true' || actionsTab.getAttribute('aria-selected') !== 'true') {
    throw new Error('Tras pulsar Acciones, la pestaña activa debería ser Acciones.');
  }
  if (hasClass(navPane, 'is-active') || !hasClass(actionsPane, 'is-active')) {
    throw new Error('Tras pulsar Acciones, el panel visible debería ser el de Acciones (Navegación debe ocultarse).');
  }
  if (navTab.getAttribute('aria-selected') !== 'false' || actionsTab.getAttribute('aria-selected') !== 'true') {
    throw new Error('aria-selected no se actualizó tras conmutar a Acciones.');
  }

  const storedAfterActions = JSON.parse(window.localStorage.getItem('sideshell_panel_sections') || '{}');
  if (storedAfterActions.grupo_test !== 'actions') {
    throw new Error(
      'La pestaña activa no se persistió en localStorage[\'sideshell_panel_sections\']: ' + JSON.stringify(storedAfterActions)
    );
  }

  // Un swap del sidebar reemplaza el innerHTML del contenedor (CONTRATO_CORE_SHELL
  // §4): remonta el mismo markup con el observer nativo de Alpine, sin Alpine.initTree.
  // La pestaña activa debe restaurarse desde localStorage, no volver a Navegación.
  const shell = window.document.getElementById('sidebar-clickup-shell');
  const panelHtmlAgain = execFileSync('php', [path.join(__dirname, 'fixtures', 'sidebar_panel_tabs_render.php')], {
    encoding: 'utf8',
  });
  shell.innerHTML = panelHtmlAgain;
  await settle();

  const navPaneAfterSwap = window.document.getElementById('clickup-panel-pane-grupo_test:nav');
  const actionsPaneAfterSwap = window.document.getElementById('clickup-panel-pane-grupo_test:actions');
  const actionsTabAfterSwap = window.document.getElementById('clickup-panel-tab-grupo_test:actions');

  if (hasClass(navPaneAfterSwap, 'is-active') || !hasClass(actionsPaneAfterSwap, 'is-active')) {
    throw new Error('Tras un swap del sidebar, la pestaña ACCIONES restaurada desde localStorage debería seguir activa.');
  }
  if (actionsTabAfterSwap.getAttribute('aria-selected') !== 'true') {
    throw new Error('Tras un swap del sidebar, el botón de la pestaña ACCIONES debería marcarse activo de nuevo.');
  }

  // Clic de vuelta en NAVEGACIÓN: debe conmutar en sentido inverso.
  const navTabAfterSwap = window.document.getElementById('clickup-panel-tab-grupo_test:nav');
  navTabAfterSwap.dispatchEvent(new window.MouseEvent('click', { bubbles: true }));
  await settle();

  if (!hasClass(navPaneAfterSwap, 'is-active') || hasClass(actionsPaneAfterSwap, 'is-active')) {
    throw new Error('Tras pulsar Navegación de nuevo, el panel visible debería volver a ser el de Navegación.');
  }
  const storedAfterNav = JSON.parse(window.localStorage.getItem('sideshell_panel_sections') || '{}');
  if (storedAfterNav.grupo_test !== 'nav') {
    throw new Error('El regreso a Navegación no se persistió en localStorage.');
  }

  // Las ACCIONES del fixture mezclan un `quick` (botón data-quick-create) y un
  // `link` con estado (ancla real con hx-get): comprueba que el panel las
  // renderiza con el elemento correcto para cada tipo, no sólo que existen.
  const quickButton = window.document.querySelector('[data-quick-create="cliente"]');
  if (!quickButton || quickButton.tagName !== 'BUTTON') {
    throw new Error('La acción `quick` debe renderizar un <button data-quick-create>.');
  }
  const linkAnchor = Array.from(window.document.querySelectorAll('a.clickup-panel-item--action'))
    .find((a) => a.getAttribute('hx-get') === 'router.php?view=clientes&created_from=2026-01-01');
  if (!linkAnchor) {
    throw new Error('La acción `link` con estado debe renderizar un <a hx-get> con su URL de filtro, no un botón.');
  }

  // CRMUI-053b: este test arranca Alpine, pero en la aplicacion el primer
  // pintado ocurre antes, y tras un swap el componente se recrea. El pane esta
  // oculto por CSS y su unica via de activacion era el binding, asi que el panel
  // llegaba VACIO pese a que todo lo anterior pasara. El servidor debe entregar
  // el pane por defecto ya activo -como ya hacia con el grupo- y Alpine
  // corregir despues.
  if (!/<div class="[^"]*clickup-context-panel__pane[^"]*is-active[^"]*"/.test(panelHtml)) {
    throw new Error('El servidor debe entregar el pane de NAVEGACION ya activo: sin Alpine el panel sale vacio.');
  }
  // CRMUI-053c: la pestana tambien. Marcar solo el pane dejaba el contenido
  // visible con el indicador apagado tras cada navegacion.
  //
  // El estado de la pestana ya no se dice con `is-active`: es `aria-selected`,
  // y la piel la pone `.ui-selectable--segment`. Lo que hay que seguir
  // exigiendo es lo mismo de siempre -que el SERVIDOR la entregue marcada-,
  // solo que en el atributo que ahora manda, y sin confundirlo con el enlace
  // de Alpine `:aria-selected`.
  if (!/<button[\s\S]{0,400}?class="clickup-context-panel__tab ui-selectable[\s\S]{0,300}?\saria-selected="true"/.test(panelHtml)) {
    throw new Error('El servidor debe entregar la pestana de NAVEGACION ya activa: tras navegar el indicador quedaba apagado.');
  }
  if (/clickup-context-panel__tab[\s\S]{0,300}?:class="\{\s*'is-active'/.test(panelHtml)) {
    throw new Error('La pestana vuelve a decir su estado dos veces: `aria-selected` y `is-active`.');
  }
  if (/class="[^"]*"[^>]*\sclass="/.test(panelHtml)) {
    throw new Error('Un pane emite dos atributos class: el navegador conserva el primero e ignora el resto.');
  }

  console.log('sidebar_clickup_panel_tabs_runtime_test: OK');
})().catch((error) => {
  console.error(error);
  process.exit(1);
});
