const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const runtimeSource = fs.readFileSync(
  path.join(__dirname, '..', 'assets', 'js', 'core-workspace-breadcrumb.js'),
  'utf8'
);

const catalog = {
  dashboard: {
    module_label: 'CRM',
    view_label: 'Dashboard',
    home_view: 'dashboard',
    root_view: 'dashboard',
  },
  clientes: {
    module_label: 'CRM',
    view_label: 'Clientes',
    home_view: 'dashboard',
    root_view: 'dashboard',
    parent_view: 'dashboard',
    parent_label: 'CRM',
  },
  cliente_ficha: {
    module_label: 'CRM',
    view_label: 'Ficha de cliente',
    home_view: 'dashboard',
    root_view: 'dashboard',
    parent_view: 'clientes',
    parent_label: 'Clientes',
  },
  prospectos: {
    module_label: 'CRM',
    view_label: 'Prospectos',
    home_view: 'dashboard',
    root_view: 'dashboard',
    parent_view: 'dashboard',
    parent_label: 'CRM',
  },
  prospecto_ficha: {
    module_label: 'CRM',
    view_label: 'Ficha de prospecto',
    home_view: 'dashboard',
    root_view: 'dashboard',
    parent_view: 'prospectos',
    parent_label: 'Prospectos',
  },
  tr_orden: {
    module_label: 'Taller de Reparaciones',
    view_label: 'Orden',
    home_view: 'dashboard',
    root_view: 'tr_panel',
  },
  tickets: {
    module_label: 'CRM',
    view_label: 'Tickets',
    home_view: 'dashboard',
    root_view: 'dashboard',
    parent_view: 'dashboard',
    parent_label: 'CRM',
  },
  tickets_view: {
    module_label: 'CRM',
    view_label: 'Ver Ticket',
    home_view: 'dashboard',
    root_view: 'dashboard',
    parent_view: 'tickets',
    parent_label: 'Tickets',
  },
};

const dom = new JSDOM(`<!doctype html><html><body>
  <nav id="workspace-context-nav">
    <ol id="workspace-breadcrumb">
      <li><a data-workspace-breadcrumb-root-link><span data-workspace-breadcrumb-module></span></a></li>
      <li data-workspace-breadcrumb-ancestor-item hidden><a data-workspace-breadcrumb-ancestor-link></a></li>
      <li data-workspace-breadcrumb-ancestor-separator hidden>/</li>
      <li><span data-workspace-breadcrumb-view aria-current="page"></span></li>
    </ol>
    <script id="workspace-breadcrumb-catalog" type="application/json">${JSON.stringify(catalog)}</script>
  </nav>
  <main id="main-content"></main>
</body></html>`, {
  runScripts: 'outside-only',
  pretendToBeVisual: true,
  url: 'http://localhost/admin.php?view=clientes',
});

const { window } = dom;
const htmxCalls = [];
window.htmx = {
  ajax(verb, path, options) {
    htmxCalls.push({ verb, path, options });
  },
};
window.eval(runtimeSource);

const rootLink = () => window.document.querySelector('[data-workspace-breadcrumb-root-link]');
const ancestorLink = () => window.document.querySelector('[data-workspace-breadcrumb-ancestor-link]');
const moduleLabel = () => window.document.querySelector('[data-workspace-breadcrumb-module]').textContent;
const viewLabel = () => window.document.querySelector('[data-workspace-breadcrumb-view]').textContent;
const ancestorLabel = () => ancestorLink().textContent;
const nextFrame = () => new Promise((resolve) => window.requestAnimationFrame(resolve));

if (moduleLabel() !== 'CRM' || viewLabel() !== 'Clientes') {
  throw new Error('La carga inicial no resolvió CRM / Clientes.');
}
if (rootLink().getAttribute('href') !== 'admin.php?view=dashboard' || rootLink().getAttribute('hx-get') !== 'router.php?view=dashboard') {
  throw new Error('La raíz inicial no conserva fallback HTML ni navegación HTMX.');
}

(async () => {
  await nextFrame();
  dom.reconfigure({ url: 'http://localhost/admin.php?view=prospecto_ficha&id=11' });
  window.__workspaceBreadcrumbRuntime.update();
  if (ancestorLabel() !== 'Prospectos' || viewLabel() !== 'Ficha de prospecto') {
    throw new Error('No se pudo preparar la ubicación anterior de Prospectos.');
  }

  dom.reconfigure({ url: 'http://localhost/admin.php?view=cliente_ficha&id=23' });
  const swappedClientRoot = window.document.createElement('section');
  window.document.getElementById('main-content').replaceChildren(swappedClientRoot);
  swappedClientRoot.dispatchEvent(new window.CustomEvent('htmx:afterSwap', {
    bubbles: true,
    detail: { target: window.document.getElementById('main-content') },
  }));
  await nextFrame();

  if (moduleLabel() !== 'CRM' || ancestorLabel() !== 'Clientes' || viewLabel() !== 'Ficha de cliente') {
    throw new Error('La vista canónica no resolvió CRM / Clientes / Ficha de cliente.');
  }
  if (ancestorLink().getAttribute('href') !== 'admin.php?view=clientes'
      || ancestorLink().getAttribute('hx-get') !== 'router.php?view=clientes') {
    throw new Error('El ancestro de la ficha no vuelve a su vista padre declarada.');
  }

  window.document.getElementById('main-content').innerHTML = '';
  dom.reconfigure({ url: 'http://localhost/admin.php?view=tr_orden&id=17' });
  window.document.getElementById('main-content').dispatchEvent(new window.Event('htmx:afterSwap', { bubbles: true }));
  await nextFrame();

  if (moduleLabel() !== 'Taller de Reparaciones' || viewLabel() !== 'Orden') {
    throw new Error('El swap HTMX no actualizó Taller de Reparaciones / Orden.');
  }
  if (ancestorLabel() !== '' || !window.document.querySelector('[data-workspace-breadcrumb-ancestor-item]').hidden) {
    throw new Error('La vista padre visible no se limpió al salir de una vista anidada.');
  }
  if (rootLink().getAttribute('href') !== 'admin.php?view=dashboard') {
    throw new Error('La casa debe salir del módulo y volver al Panel global.');
  }
  if (window.document.getElementById('workspace-context-nav').classList.contains('workspace-context-nav--placeholder')) {
    throw new Error('La raíz de un módulo externo debe conservar su contexto visible.');
  }

  dom.reconfigure({ url: 'http://localhost/admin.php?view=tickets_view&id=29' });
  window.document.getElementById('main-content').innerHTML = '<span hidden data-workspace-breadcrumb-label="Ayuda de Juan"></span>';
  window.document.getElementById('main-content').dispatchEvent(new window.CustomEvent('htmx:afterSwap', {
    bubbles: true,
    detail: { target: window.document.getElementById('main-content') },
  }));
  await nextFrame();

  if (moduleLabel() !== 'CRM' || ancestorLabel() !== 'Tickets' || viewLabel() !== 'Ayuda de Juan') {
    throw new Error('Una ficha de entidad debe usar su etiqueta declarada tras la colección padre.');
  }
  if (ancestorLink().getAttribute('href') !== 'admin.php?view=tickets') {
    throw new Error('La ficha de ticket debe volver a su colección declarada.');
  }
  const parentClick = new window.MouseEvent('click', {
    bubbles: true,
    cancelable: true,
    button: 0,
  });
  ancestorLink().dispatchEvent(parentClick);
  if (!parentClick.defaultPrevented || htmxCalls.length !== 1) {
    throw new Error('El clic del ancestro debe interceptarse una sola vez por el runtime persistente.');
  }
  const parentNavigation = htmxCalls[0];
  if (parentNavigation.verb !== 'GET'
      || parentNavigation.path !== 'router.php?view=tickets'
      || parentNavigation.options.source !== ancestorLink()
      || parentNavigation.options.target !== '#main-content'
      || parentNavigation.options.swap !== 'innerHTML') {
    throw new Error('El clic del ancestro debe resolver la colección vigente, no la URL inicial del shell.');
  }

  dom.reconfigure({ url: 'http://localhost/admin.php?view=dashboard' });
  window.document.getElementById('main-content').replaceChildren();
  window.__workspaceBreadcrumbRuntime.update();
  if (!window.document.getElementById('workspace-context-nav').classList.contains('workspace-context-nav--placeholder')
      || window.document.getElementById('workspace-context-nav').getAttribute('aria-hidden') !== 'true') {
    throw new Error('El Panel raíz del CRM no debe mostrar breadcrumb.');
  }

  dom.reconfigure({ url: 'http://localhost/admin.php?view=clientes' });
  window.__workspaceBreadcrumbRuntime.update();
  if (window.document.getElementById('workspace-context-nav').classList.contains('workspace-context-nav--placeholder')
      || window.document.getElementById('workspace-context-nav').getAttribute('aria-hidden') !== 'false') {
    throw new Error('Una vista CRM fuera del Panel debe recuperar el breadcrumb.');
  }

  const runtime = window.__workspaceBreadcrumbRuntime;
  let updates = 0;
  const realUpdate = runtime.update.bind(runtime);
  runtime.update = function countingUpdate() {
    updates += 1;
    return realUpdate();
  };

  window.eval(runtimeSource);
  window.dispatchEvent(new window.Event('popstate'));
  await nextFrame();
  if (updates !== 2) {
    throw new Error(`El guard debía producir una actualización al reevaluar y una en popstate; produjo ${updates}.`);
  }
  console.log('workspace_breadcrumb_runtime_test: OK');
})().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
