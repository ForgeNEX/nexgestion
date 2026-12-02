const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const dom = new JSDOM(`<!doctype html><body>
  <section data-core-list="server-orders" data-core-list-contract="v2">
    <form method="get" action="/admin.php" data-core-list-search-form="1" data-core-list-navigation-form="1">
      <input type="hidden" name="view" value="orders">
      <input type="search" name="q" data-core-list-search="server" data-core-list-search-debounce="150">
    </form>
  </section>
  <section data-core-list="client-orders" data-core-list-contract="v2">
    <button type="button" data-core-list-toggle="filters" aria-expanded="false">Filtros</button>
    <div class="hidden" data-core-list-panel="filters" data-core-list-panel-dismiss-on-outside="1" data-core-list-floating-panel="1">
      <form data-core-list-filter-form="1" data-core-list-filter-debounce="150"><select name="status"><option value="">Todos</option><option value="open">Abierto</option></select></form>
    </div>
    <button type="button" data-core-list-toggle="columns" aria-expanded="false">Columnas</button>
    <div class="hidden" data-core-list-panel="columns" data-core-list-panel-dismiss-on-outside="1" data-core-list-floating-panel="1"></div>
    <form data-core-list-search-form="1">
      <input type="search" data-core-list-search="client" data-core-list-search-debounce="150">
    </form>
    <table><tbody>
      <tr data-core-list-row="1"><td>Pedido Alfa</td></tr>
      <tr data-core-list-row="2"><td>Pedido Beta</td></tr>
      <tr data-core-list-client-empty hidden><td>Sin coincidencias.</td></tr>
    </tbody></table>
    <p data-core-list-footer="summary">Mostrando 2 de 2</p>
  </section>
  <section data-core-list="embedded-users" data-core-list-contract="v2" data-core-list-target="#config-seccion">
    <button type="button" data-core-list-reset data-core-list-reset-url="/router.php?view=configuracion_usuarios" data-core-list-reset-push-url="/admin.php?view=configuracion_usuarios">Restablecer</button>
  </section>
  <section data-core-list="bulk-orders" data-core-list-contract="v2" data-core-list-bulk-total="5">
    <label><input type="checkbox" data-core-list-bulk-select-all> Seleccionar página</label>
    <button type="button" class="hidden" data-core-list-bulk-select-filtered>Seleccionar todos</button>
    <div class="hidden" data-core-list-bulk-bar><span data-core-list-bulk-scope></span><span class="hidden" data-core-list-bulk-count></span></div>
    <table><tbody>
      <tr><td><input type="checkbox" value="11" data-core-list-bulk-select></td></tr>
      <tr><td><input type="checkbox" value="12" data-core-list-bulk-select></td></tr>
    </tbody></table>
  </section>
  <section data-core-list="column-orders" data-core-list-contract="v2" data-core-list-preferences="runtime-column-orders">
    <input type="checkbox" data-core-list-column-toggle="reference" checked>
    <input type="checkbox" data-core-list-column-toggle="status" checked>
    <table>
      <thead><tr><th data-core-list-column="selection">Selección</th><th data-core-list-column="reference">Referencia</th><th data-core-list-column="status">Estado</th><th data-core-list-column="actions">Acciones</th></tr></thead>
      <tbody><tr><td data-core-list-column="selection"><input type="checkbox" data-core-list-bulk-select value="1"></td><td data-core-list-column="reference">PO-1</td><td data-core-list-column="status">Abierto</td><td data-core-list-column="actions"><a href="/orders/1">Editar</a></td></tr></tbody>
    </table>
  </section>
  <section data-core-list="sortable-orders" data-core-list-contract="v2" data-core-list-target="#config-seccion" data-core-list-sort-preferences="runtime-sortable-orders:sort" data-core-list-sort-parameter="sort">
    <table><thead><tr><th data-core-list-sort-column="reference" data-core-list-sort-asc-value="reference_asc" data-core-list-sort-asc-url="/router.php?view=orders&sort=reference_asc" data-core-list-sort-asc-push-url="/admin.php?view=orders&sort=reference_asc" data-core-list-sort-current="created_desc"><button type="button" data-core-list-sort-trigger>Referencia</button></th></tr></thead></table>
  </section>
  <div id="config-seccion"></div>
</body>`, {
  runScripts: 'dangerously',
  pretendToBeVisual: true,
  url: 'http://localhost/'
});

const { window } = dom;
window.localStorage.setItem('runtime-column-orders', JSON.stringify(['reference']));
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-list.js'), 'utf8'));

function assert(condition, message) {
  if (!condition) throw new Error(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

function wait(milliseconds) {
  return new Promise((resolve) => window.setTimeout(resolve, milliseconds));
}

(async () => {
  window.document.dispatchEvent(new window.Event('DOMContentLoaded', { bubbles: true }));

  const columnRoot = window.document.querySelector('[data-core-list="column-orders"]');
  assert(
    Array.from(columnRoot.querySelectorAll('[data-core-list-column="status"]')).every((cell) => cell.hidden),
    'CoreList aplica preferencias únicamente a columnas configurables.'
  );
  assert(
    Array.from(columnRoot.querySelectorAll('[data-core-list-column="actions"]')).every((cell) => !cell.hidden),
    'CoreList mantiene visibles las columnas estructurales sin control, como Acciones.'
  );
  assert(
    Array.from(columnRoot.querySelectorAll('[data-core-list-column="selection"]')).every((cell) => !cell.hidden),
    'CoreList mantiene visible la columna estructural de selección aunque las preferencias antiguas no la incluyan.'
  );

  const serverInput = window.document.querySelector('[data-core-list="server-orders"] [data-core-list-search]');
  const serverForm = serverInput.form;
  let submissions = 0;
  serverForm.requestSubmit = () => { submissions += 1; };
  serverInput.value = 'a';
  serverInput.dispatchEvent(new window.Event('input', { bubbles: true }));
  serverInput.value = 'ac';
  serverInput.dispatchEvent(new window.Event('input', { bubbles: true }));
  serverInput.value = 'acme';
  serverInput.dispatchEvent(new window.Event('input', { bubbles: true }));
  await wait(190);
  assert(submissions === 1, 'La búsqueda servidor agrupa entradas rápidas en un solo submit.');
  serverForm.dispatchEvent(new window.Event('submit', { bubbles: true, cancelable: true }));
  assert(window.location.pathname === '/admin.php' && window.location.search.includes('view=orders') && window.location.search.includes('acme'), 'El submit sincroniza el estado con la URL canónica y no con router.php.');

  const clientRoot = window.document.querySelector('[data-core-list="client-orders"]');
  const filterButton = clientRoot.querySelector('[data-core-list-toggle="filters"]');
  const columnsButton = clientRoot.querySelector('[data-core-list-toggle="columns"]');
  const filterPanel = clientRoot.querySelector('[data-core-list-panel="filters"]');
  const columnsPanel = clientRoot.querySelector('[data-core-list-panel="columns"]');
  filterButton.click();
  assert(!filterPanel.classList.contains('hidden'), 'CoreList abre el popover solicitado.');
  assert(filterPanel.style.position === 'fixed', 'CoreList posiciona los popovers fuera del flujo del toolbar.');
  columnsButton.click();
  assert(filterPanel.classList.contains('hidden') && !columnsPanel.classList.contains('hidden'), 'CoreList mantiene un solo popover del toolbar abierto.');
  filterButton.click();
  const filterForm = clientRoot.querySelector('[data-core-list-filter-form]');
  let filterSubmissions = 0;
  filterForm.requestSubmit = () => { filterSubmissions += 1; };
  filterForm.querySelector('select').value = 'open';
  filterForm.querySelector('select').dispatchEvent(new window.Event('change', { bubbles: true }));
  assert(filterSubmissions === 1, 'CoreList aplica los filtros de selección en vivo.');

  clientRoot.outerHTML = `<section data-core-list="client-orders" data-core-list-contract="v2">
    <button type="button" data-core-list-toggle="filters" aria-expanded="false">Filtros</button>
    <div class="hidden" data-core-list-panel="filters" data-core-list-panel-dismiss-on-outside="1" data-core-list-floating-panel="1"><form data-core-list-filter-form="1"><select name="status"><option value="open">Abierto</option></select></form></div>
    <button type="button" data-core-list-toggle="columns" aria-expanded="false">Columnas</button>
    <div class="hidden" data-core-list-panel="columns" data-core-list-panel-dismiss-on-outside="1" data-core-list-floating-panel="1"></div>
    <form data-core-list-search-form="1"><input type="search" data-core-list-search="client" data-core-list-search-debounce="150"></form>
    <table><tbody>
      <tr data-core-list-row="1"><td>Pedido Alfa</td></tr>
      <tr data-core-list-row="2"><td>Pedido Beta</td></tr>
      <tr data-core-list-client-empty hidden><td>Sin coincidencias.</td></tr>
    </tbody></table>
    <p data-core-list-footer="summary">Mostrando 2 de 2</p>
  </section>`;
  window.document.body.dispatchEvent(new window.CustomEvent('htmx:afterSwap', { bubbles: true, detail: {}, composed: true }));
  assert(!window.document.querySelector('[data-core-list="client-orders"] [data-core-list-panel="filters"]').classList.contains('hidden'), 'CoreList conserva abierto el popover de filtros tras el swap vivo.');

  const refreshedRoot = window.document.querySelector('[data-core-list="client-orders"]');
  const clientInput = refreshedRoot.querySelector('[data-core-list-search]');
  const rows = refreshedRoot.querySelectorAll('[data-core-list-row]');
  clientInput.value = 'beta';
  clientInput.dispatchEvent(new window.Event('input', { bubbles: true }));
  await wait(190);
  assert(rows[0].hidden && !rows[1].hidden, 'La búsqueda cliente filtra exclusivamente el conjunto cargado.');
  assert(refreshedRoot.querySelector('[data-core-list-footer="summary"]').textContent.includes('1 de 2'), 'La búsqueda cliente actualiza el resumen visible.');
  assert(refreshedRoot.querySelector('[data-core-list-client-empty]').hidden, 'El vacío cliente permanece oculto cuando hay coincidencias.');

  clientInput.value = 'inexistente';
  clientInput.dispatchEvent(new window.Event('input', { bubbles: true }));
  await wait(190);
  assert(!refreshedRoot.querySelector('[data-core-list-client-empty]').hidden, 'La búsqueda cliente muestra el vacío canónico sin coincidencias.');

  const bulkRoot = window.document.querySelector('[data-core-list="bulk-orders"]');
  const bulkSelectAll = bulkRoot.querySelector('[data-core-list-bulk-select-all]');
  bulkSelectAll.checked = true;
  bulkSelectAll.dispatchEvent(new window.Event('change', { bubbles: true }));
  assert(window.CoreList.getBulkSelection(bulkRoot).count === 2, 'CoreList selecciona y expone las filas de la página.');
  assert(!bulkRoot.querySelector('[data-core-list-bulk-select-filtered]').classList.contains('hidden'), 'CoreList ofrece resultados filtrados sólo tras seleccionar la página.');
  bulkRoot.querySelector('[data-core-list-bulk-select-filtered]').click();
  assert(window.CoreList.getBulkSelection(bulkRoot).scope === 'filtered' && window.CoreList.getBulkSelection(bulkRoot).count === 5, 'CoreList representa el alcance de resultados filtrados sin enumerar IDs ocultos.');
  window.CoreList.clearBulkSelection(bulkRoot);
  assert(window.CoreList.getBulkSelection(bulkRoot).count === 0 && bulkRoot.querySelector('[data-core-list-bulk-bar]').classList.contains('hidden'), 'CoreList limpia la selección masiva tras una acción de dominio.');

  let sortRequest = null;
  window.htmx = { ajax(method, url, options) { sortRequest = { method, url, options }; } };
  window.document.querySelector('[data-core-list="sortable-orders"] [data-core-list-sort-trigger]').click();
  assert(sortRequest !== null && sortRequest.url.includes('sort=reference_asc') && window.localStorage.getItem('runtime-sortable-orders:sort') === 'reference_asc', 'CoreList ordena por cabecera y persiste el valor autorizado.');

  window.history.replaceState({}, '', '/admin.php?view=orders');
  const restoredSortRoot = window.document.createElement('section');
  restoredSortRoot.setAttribute('data-core-list', 'restored-sort-orders');
  restoredSortRoot.setAttribute('data-core-list-contract', 'v2');
  restoredSortRoot.setAttribute('data-core-list-target', '#config-seccion');
  restoredSortRoot.setAttribute('data-core-list-sort-preferences', 'runtime-restored-sort-orders:sort');
  restoredSortRoot.setAttribute('data-core-list-sort-parameter', 'sort');
  restoredSortRoot.innerHTML = '<table><thead><tr><th data-core-list-sort-column="reference" data-core-list-sort-asc-value="reference_asc" data-core-list-sort-asc-url="/router.php?view=orders&sort=reference_asc" data-core-list-sort-asc-push-url="/admin.php?view=orders&sort=reference_asc" data-core-list-sort-current="created_desc"><button type="button" data-core-list-sort-trigger>Referencia</button></th></tr></thead></table>';
  window.localStorage.setItem('runtime-restored-sort-orders:sort', 'reference_asc');
  window.document.body.appendChild(restoredSortRoot);
  sortRequest = null;
  window.CoreList.mount(restoredSortRoot);
  assert(sortRequest !== null && sortRequest.url.includes('sort=reference_asc'), 'CoreList restaura el orden persistido sólo cuando la URL no declara uno.');

  const clientSortRoot = window.document.createElement('section');
  clientSortRoot.setAttribute('data-core-list', 'client-sort-orders');
  clientSortRoot.setAttribute('data-core-list-contract', 'v1');
  clientSortRoot.setAttribute('data-core-list-sort-mode', 'client');
  clientSortRoot.setAttribute('data-core-list-sort-preferences', 'runtime-client-sort-orders:sort');
  clientSortRoot.setAttribute('data-core-list-sort-parameter', 'sort');
  clientSortRoot.innerHTML = '<table><thead><tr><th data-core-list-sort-column="name" data-core-list-sort-asc-value="name_asc" data-core-list-sort-current="created_desc"><button type="button" data-core-list-sort-trigger>Nombre</button></th></tr></thead></table>';
  let clientSortValue = '';
  clientSortRoot.addEventListener('corelist:sort', (event) => { clientSortValue = event.detail.value; });
  window.document.body.appendChild(clientSortRoot);
  window.CoreList.mount(clientSortRoot);
  clientSortRoot.querySelector('[data-core-list-sort-trigger]').click();
  assert(clientSortValue === 'name_asc' && window.localStorage.getItem('runtime-client-sort-orders:sort') === 'name_asc', 'CoreList permite que una tabla legacy reutilice la cabecera y persistencia mediante su evento cliente.');

  let resetRequest = null;
  window.htmx = {
    ajax(method, url, options) {
      resetRequest = { method, url, options };
    }
  };
  window.document.querySelector('[data-core-list="embedded-users"] [data-core-list-reset]').click();
  assert(
    resetRequest !== null && resetRequest.options.target === '#config-seccion',
    'Restablecer respeta el target HTMX declarado por una superficie embebida.'
  );

  const swapped = window.document.createElement('section');
  swapped.setAttribute('data-core-list', 'swapped-orders');
  swapped.setAttribute('data-core-list-contract', 'v2');
  swapped.innerHTML = '<form data-core-list-search-form="1"><input type="search" data-core-list-search="server" data-core-list-search-debounce="150"></form>';
  window.document.body.appendChild(swapped);
  window.document.body.dispatchEvent(new window.CustomEvent('htmx:afterSwap', { bubbles: true, detail: {}, composed: true }));
  const swappedForm = swapped.querySelector('form');
  let swappedSubmissions = 0;
  swappedForm.requestSubmit = () => { swappedSubmissions += 1; };
  const swappedInput = swapped.querySelector('input');
  swappedInput.value = 'nuevo';
  swappedInput.dispatchEvent(new window.Event('input', { bubbles: true }));
  await wait(190);
  assert(swapped.dataset.coreListMounted === '1', 'CoreList monta la superficie llegada por HTMX.');
  assert(swappedSubmissions === 1, 'El swap HTMX no duplica listeners de búsqueda.');
})().catch((error) => {
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
