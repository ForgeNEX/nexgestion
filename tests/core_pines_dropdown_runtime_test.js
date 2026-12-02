const assert = require('assert');
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const corePinesJs = fs.readFileSync(path.join(root, 'assets/js/core-pines.js'), 'utf8');
const corePinesCss = fs.readFileSync(path.join(root, 'assets/css/core-pines.css'), 'utf8');
const ticketView = fs.readFileSync(path.join(root, 'views/tickets_view.php'), 'utf8');

function nextFrame(window) {
  return new Promise((resolve) => window.requestAnimationFrame(resolve));
}

(async () => {
  const dom = new JSDOM('<!doctype html><html><body><button id="trigger" type="button">Más acciones</button><button id="outside" type="button">Fuera</button></body></html>', {
    runScripts: 'outside-only',
    pretendToBeVisual: true,
    url: 'https://crm.test/admin.php?view=tickets_view&id=42',
  });
  const { window } = dom;
  const { document } = window;
  window.eval(corePinesJs);

  const trigger = document.getElementById('trigger');
  const outside = document.getElementById('outside');
  trigger.getBoundingClientRect = () => ({
    left: 120,
    right: 220,
    top: 30,
    bottom: 66,
    width: 100,
    height: 36,
  });

  let selected = '';
  const items = [
    { label: '<b>Copiar enlace</b>', onClick: () => { selected = 'copy'; } },
    { separator: true },
    { label: 'Deshabilitada', disabled: true, onClick: () => { selected = 'disabled'; } },
    { label: 'Eliminar ticket', danger: true, onClick: () => { selected = 'delete'; } },
  ];

  window.CorePines.openDropdownMenu({ anchor: trigger, items, placement: 'bottom-end' });
  const portal = document.getElementById('core-pines-context-menu-root');
  const panel = portal.querySelector('[data-core-pines-context-menu-panel="1"]');
  await nextFrame(window);

  const buttons = Array.from(panel.querySelectorAll('[data-core-pines-context-menu-item="1"]'));
  assert.strictEqual(typeof window.CorePines.openDropdownMenu, 'function', 'CorePines publica openDropdownMenu.');
  assert.strictEqual(portal.classList.contains('hidden'), false, 'El dropdown se abre en el portal único de menú.');
  assert.strictEqual(portal.dataset.corePinesContextMenuMode, 'dropdown', 'El portal diferencia apertura anclada de menú contextual.');
  assert.strictEqual(panel.getAttribute('role'), 'menu', 'El panel expone semántica de menú.');
  assert.strictEqual(trigger.getAttribute('aria-haspopup'), 'menu', 'El disparador declara menú.');
  assert.strictEqual(trigger.getAttribute('aria-expanded'), 'true', 'El disparador refleja estado abierto.');
  assert.strictEqual(buttons.length, 3, 'Los separadores no se exponen como acciones.');
  assert.strictEqual(buttons[0].textContent, '<b>Copiar enlace</b>', 'Las etiquetas se proyectan como texto, no como HTML.');
  assert.strictEqual(buttons[1].disabled, true, 'Los ítems disabled quedan inactivos.');
  assert.strictEqual(buttons[2].classList.contains('is-danger'), true, 'El estado danger se conserva.');
  assert.strictEqual(document.activeElement, buttons[0], 'Al abrir, el foco entra en la primera acción habilitada.');

  buttons[0].dispatchEvent(new window.KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));
  assert.strictEqual(document.activeElement, buttons[2], 'ArrowDown salta ítems deshabilitados y separadores.');
  buttons[2].dispatchEvent(new window.KeyboardEvent('keydown', { key: 'Home', bubbles: true }));
  assert.strictEqual(document.activeElement, buttons[0], 'Home devuelve el foco a la primera acción habilitada.');
  buttons[0].click();
  assert.strictEqual(selected, 'copy', 'El click ejecuta la acción del dominio.');
  assert.strictEqual(portal.classList.contains('hidden'), true, 'El click de una acción cierra el portal.');
  assert.strictEqual(trigger.getAttribute('aria-expanded'), 'false', 'El disparador refleja estado cerrado.');

  trigger.focus();
  window.CorePines.openDropdownMenu({ anchor: trigger, items });
  await nextFrame(window);
  document.activeElement.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
  assert.strictEqual(portal.classList.contains('hidden'), true, 'Escape cierra el dropdown.');
  assert.strictEqual(document.activeElement, trigger, 'Escape devuelve el foco al disparador.');

  window.CorePines.openDropdownMenu({ anchor: trigger, items });
  await nextFrame(window);
  outside.click();
  assert.strictEqual(portal.classList.contains('hidden'), true, 'El clic exterior cierra el dropdown sin listener local.');

  assert.match(corePinesCss, /\.core-pines-context-menu__item:focus-visible/);
  assert.match(ticketView, /CorePines\.openDropdownMenu\(\{/);
  assert.doesNotMatch(
    ticketView.slice(ticketView.indexOf("ticketMoreBtn?.addEventListener"), ticketView.indexOf("document.addEventListener('click'", ticketView.indexOf("ticketMoreBtn?.addEventListener"))),
    /navigator\.clipboard/,
    'Tickets no reintroduce Clipboard API local al migrar el dropdown.'
  );

  dom.window.close();
  console.log('core_pines_dropdown_runtime_test: OK');
})().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
