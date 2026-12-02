const assert = require('assert');
const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const corePinesJs = fs.readFileSync(path.join(root, 'assets/js/core-pines.js'), 'utf8');
const dom = new JSDOM('<!doctype html><html><body><button id="trigger" type="button">Etiquetas</button><button id="outside" type="button">Fuera</button></body></html>', {
  runScripts: 'outside-only',
  pretendToBeVisual: true
});
const { window } = dom;
const document = window.document;
window.eval(corePinesJs);

const trigger = document.getElementById('trigger');
// El ancla se declara movible: el cierre por desplazamiento depende de si el
// ancla SE MUEVE, así que la prueba necesita poder moverla.
let anchorLeft = 24;
let anchorTop = 24;
trigger.getBoundingClientRect = () => ({ left: anchorLeft, top: anchorTop, bottom: anchorTop + 24, width: 80, height: 24 });
const items = [
  { id: 1, label: '<img src=x onerror=alert(1)> Prioridad', color: '#3B82F6', selected: true },
  { id: 2, label: 'Seguimiento', color: 'javascript:alert(1)', selected: false }
];

window.CorePines.openAssignmentPicker({ anchor: trigger, title: 'Etiquetas', items, onToggle: () => Promise.resolve() });
const pickerRoot = document.getElementById('core-pines-assignment-picker-root');
const panel = pickerRoot.querySelector('[data-core-pines-assignment-picker-panel="1"]');
const buttons = panel.querySelectorAll('[data-core-pines-assignment-picker-item="1"]');
assert.strictEqual(pickerRoot.classList.contains('hidden'), false, 'El selector se abre en un portal único de CorePines.');
assert.strictEqual(buttons.length, 2, 'El selector renderiza el catálogo normalizado.');
assert.strictEqual(buttons[0].getAttribute('aria-pressed'), 'true', 'El estado asignado se expresa semánticamente.');
assert.strictEqual(buttons[0].querySelector('.core-pines-assignment-picker__label').textContent, '<img src=x onerror=alert(1)> Prioridad', 'La etiqueta se proyecta como texto, no como HTML.');
assert.strictEqual(buttons[1].querySelector('.core-pines-assignment-picker__dot').style.getPropertyValue('--core-pines-assignment-picker-item-color'), '', 'Un color no válido no alcanza el estilo del portal.');

buttons[0].focus();
buttons[0].dispatchEvent(new window.KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));
assert.strictEqual(document.activeElement, buttons[1], 'Las flechas recorren las opciones del selector.');
document.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
assert.strictEqual(pickerRoot.classList.contains('hidden'), true, 'Escape cierra sólo el selector contextual.');
assert.strictEqual(document.activeElement, trigger, 'Escape devuelve el foco al disparador.');

window.CorePines.openAssignmentPicker({ anchor: trigger, title: 'Etiquetas', items, onToggle: () => Promise.resolve() });
document.getElementById('outside').click();
assert.strictEqual(pickerRoot.classList.contains('hidden'), true, 'El clic exterior cierra el selector.');

(async () => {
  let toggle = null;
  window.CorePines.openAssignmentPicker({
    anchor: trigger,
    title: 'Etiquetas',
    items,
    onToggle: async (item, shouldAssign) => { toggle = [item.id, shouldAssign]; }
  });
  panel.querySelector('[data-assignment-picker-item-id="1"]').click();
  await new Promise((resolve) => window.setTimeout(resolve, 0));
  assert.deepStrictEqual(toggle, [1, false], 'El callback recibe el elemento y la intención de asignar o quitar.');
  assert.strictEqual(pickerRoot.classList.contains('hidden'), true, 'La mutación resuelta cierra el portal antes del recambio del fragmento.');

  window.CorePines.openAssignmentPicker({
    anchor: trigger,
    title: 'Etiquetas',
    items,
    closeOnToggle: false,
    onToggle: async (item, shouldAssign) => { toggle = [item.id, shouldAssign]; }
  });
  const persistentButton = panel.querySelector('[data-assignment-picker-item-id="2"]');
  persistentButton.click();
  await new Promise((resolve) => window.setTimeout(resolve, 0));
  assert.deepStrictEqual(toggle, [2, true], 'El callback conserva la intención al mantener abierto el selector.');
  assert.strictEqual(pickerRoot.classList.contains('hidden'), false, 'closeOnToggle=false permite alternar varias asignaciones sin reabrir.');
  assert.strictEqual(persistentButton.getAttribute('aria-pressed'), 'true', 'El estado visual se actualiza después de alternar sin cerrar.');

  window.CorePines.closeAssignmentPicker({ restoreFocus: false });
  window.CorePines.openAssignmentPicker({
    anchor: trigger,
    title: 'Etiquetas',
    items: Array.from({ length: 16 }, (_, index) => ({ id: index + 1, label: `Etiqueta ${index + 1}`, selected: false })),
    closeOnToggle: false,
    onToggle: async () => {}
  });
  panel.dispatchEvent(new window.Event('scroll', { bubbles: true }));
  assert.strictEqual(pickerRoot.classList.contains('hidden'), false, 'El scroll interno de una lista larga no cuenta como clic exterior ni cierra el selector.');
  // Un desplazamiento exterior que NO mueve el ancla es el que provoca la propia
  // apertura -el navegador desplaza el contenedor del botón al enfocarlo-. Si
  // cerrara aquí, el menú moriría en el fotograma en que nace.
  document.dispatchEvent(new window.Event('scroll', { bubbles: true }));
  assert.strictEqual(pickerRoot.classList.contains('hidden'), false, 'Un scroll exterior que no mueve el ancla no cierra el selector.');
  // En cuanto el desplazamiento mueve el ancla, el panel queda huérfano y cierra.
  anchorLeft += 120;
  document.dispatchEvent(new window.Event('scroll', { bubbles: true }));
  assert.strictEqual(pickerRoot.classList.contains('hidden'), true, 'El scroll exterior que mueve el ancla sigue cerrando el selector contextual.');

  window.CorePines.closeAssignmentPicker({ restoreFocus: false });
  window.CorePines.openAssignmentPicker({
    anchor: trigger,
    title: 'Etiquetas',
    items: [],
    emptyMessage: 'No hay etiquetas disponibles.',
    onToggle: async () => {}
  });
  assert.strictEqual(pickerRoot.classList.contains('hidden'), false, 'El selector puede mostrar estado vacío cuando el dominio lo declara.');
  assert.strictEqual(panel.querySelector('.core-pines-assignment-picker__empty').textContent, 'No hay etiquetas disponibles.', 'El estado vacío lo aporta el dominio.');

  console.log('core_pines_assignment_picker_runtime_test: OK');
})().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
