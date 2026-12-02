'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { JSDOM } = require('jsdom');

const repo = path.resolve(__dirname, '../../..');
const source = fs.readFileSync(path.join(__dirname, '../views/panel.php'), 'utf8');
const filters = source.match(/<form id="cv-panel-filters"[\s\S]*?<\/form>/)?.[0];
assert.ok(filters, 'El formulario GET del panel conserva su ubicación contractual.');
assert.match(filters, /hx-get="router\.php\?view=capt_panel"/, 'El endpoint GET del filtro no cambia.');
assert.match(filters, /hx-target="#cv-panel-region"/, 'El destino HTMX conserva la región SPA.');
for (const name of ['q', 'estado', 'com', 'plat', 'tipo', 'prov', 'marca', 'prio', 'doc', 'fd', 'fh', 'pmin', 'pmax', 'arch']) {
  assert.match(filters, new RegExp('name="' + name + '"'), 'Se conserva el parámetro GET ' + name + '.');
}
for (const name of ['fd', 'fh', 'pmin', 'pmax']) {
  const control = filters.match(new RegExp('<input\\b[^\\n]*\\bname="' + name + '"[^\\n]*'))?.[0] || '';
  assert.match(control, /ui_field_classes\('text', 'sm', 'auto'\)/, name + ' utiliza CoreForm.');
}
const archiveControl = filters.match(/<input\b[^\n]*\bname="arch"[^\n]*/)?.[0] || '';
assert.match(archiveControl, /ui_field_classes\('choice', 'sm', 'auto'\)/, 'El filtro booleano utiliza CoreChoice.');
assert.match(source, /ui-selectable-track[\s\S]*?ui_selectable_classes\('segment'\)[\s\S]*?:aria-pressed/, 'La conmutación de vistas declara CoreSelectable y aria-pressed.');
assert.match(source, /ui_button_classes\('secondary', 'sm'\)/, 'La barra masiva utiliza CoreButton.');
let panelScript = source.match(/<script data-fragment-script="cv-panel">([\s\S]*?)<\/script>/)?.[1];
assert.ok(panelScript, 'El panel publica su fragmento JavaScript.');

panelScript = panelScript
  .replace(/window\.cvMotivosRechazo = <\?=[\s\S]*?\?>;/, 'window.cvMotivosRechazo = [];')
  .replace(/window\.cvEstadosKanban = <\?=[\s\S]*?\?>;/, 'window.cvEstadosKanban = [];')
  .replace(/window\.cvPrioridades = <\?=[\s\S]*?\?>;/, 'window.cvPrioridades = [];')
  .replaceAll('<?php echo s(ui_field_label_classes()); ?>', 'ui-field-label')
  .replaceAll('<?php echo s(ui_field_classes(\'select\')); ?>', 'ui-field-select');
panelScript = panelScript.replaceAll("<?php echo s(ui_field_classes('textarea')); ?>", 'ui-field-textarea');
assert.ok(!panelScript.includes('<?php'), 'Las únicas islas PHP del runtime del panel están resueltas por el harness.');

const html = `<!doctype html><html><body>
  <div id="module-root">
    <button id="trigger" type="button">Archivar</button>
    <div id="cv-pick-modal" data-core-pines-modal-root="1" data-core-pines-modal-dismissible="true" data-core-form-compat="off" hidden aria-hidden="true" class="core-pines-modal">
      <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
      <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="cv-pick-title" aria-describedby="cv-pick-description" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
        <header><div><h2 id="cv-pick-title"></h2><p id="cv-pick-description"></p></div></header>
        <div class="core-pines-modal__body"><div id="cv-pick-explanation"></div><div id="cv-pick-control"></div><p id="cv-pick-note" hidden></p></div>
        <footer><button type="button" data-core-pines-modal-close="1" data-cv-pick-cancel>Cancelar</button><button type="button" data-cv-pick-ok>Continuar</button></footer>
      </section></div>
    </div>
  </div>
</body></html>`;
const dom = new JSDOM(html, { runScripts: 'outside-only', pretendToBeVisual: true, url: 'https://crm.example.test/' });
const { window } = dom;
const read = (relative) => fs.readFileSync(path.join(repo, relative), 'utf8');
window.eval(read('assets/js/core-select.js'));
window.eval(read('assets/js/core-pines.js'));
window.requestAnimationFrame = (callback) => callback();
window.requestIdleCallback = () => {};
window.cvPost = () => Promise.resolve();
window.cvReload = () => {};
window.cvToast = () => {};
window.eval(panelScript);

const modal = window.document.getElementById('cv-pick-modal');
const trigger = window.document.getElementById('trigger');
const outcomes = [];
trigger.addEventListener('click', () => {
  window.cvPanelPick('Archivar <registro>', 'Elige el motivo.', [
    { k: 'sin_interes', l: 'Sin interés' },
    { k: 'duplicada', l: '<img src=x onerror=alert(1)>' },
  ], 'Archivar', (value) => outcomes.push(value));
});
trigger.focus();
trigger.click();
assert.equal(modal.hidden, false, 'El picker se abre con CorePines.');
assert.equal(modal.parentNode, window.document.body, 'CorePines portaliza el diálogo.');
assert.equal(window.document.getElementById('cv-pick-title').textContent, 'Archivar <registro>', 'Título de dominio se inserta como texto.');
assert.equal(modal.querySelector('select[data-core-select]').classList.contains('ui-field-select'), true, 'El select dinámico usa CoreForm y declara CoreSelect.');
assert.equal(modal.querySelector('select[data-core-select]').dataset.coreSelectEngine, 'native', 'El catálogo corto conserva el select nativo.');
assert.equal(modal.querySelectorAll('option img').length, 0, 'Las etiquetas de opción no se interpretan como HTML.');
assert.equal(window.document.activeElement.id, 'cv-pick-select', 'CorePines enfoca el control inicial.');
modal.querySelector('[data-core-pines-modal-backdrop="1"]').click();
assert.equal(modal.hidden, false, 'El backdrop no descarta el diálogo conforme al contrato CorePines.');
modal.querySelector('select').value = 'duplicada';
modal.querySelector('[data-cv-pick-ok]').click();
assert.deepEqual(outcomes, ['duplicada'], 'El callback conserva el valor elegido.');
assert.equal(modal.hidden, true, 'La acción cierra el modal.');
assert.equal(modal.parentNode.id, 'module-root', 'CorePines devuelve el modal a su raíz al cerrar.');

window.cvPanelPick('Cancelar', 'Selecciona.', [{ k: 'x', l: 'X' }], 'Aplicar', (value) => outcomes.push(value));
modal.querySelector('[data-cv-pick-cancel]').click();
assert.deepEqual(outcomes, ['duplicada', null], 'Cancelar conserva el callback null del selector anterior.');

let motivo = undefined;
window.cvPanelPedirTexto('¿Liberar <img src=x>?', [
  'Deja de pertenecer a su comercial.',
  'Pasa al estado «Liberada».',
], 'Motivo opcional', 'Sí, liberar', (value) => { motivo = value; });
assert.equal(modal.hidden, false, 'El flujo de motivo usa el mismo CorePines modal.');
assert.equal(window.document.getElementById('cv-pick-title').textContent, '¿Liberar <img src=x>?', 'El label de entidad no se interpreta como HTML.');
assert.equal(modal.querySelectorAll('#cv-pick-title img').length, 0, 'El título no crea nodos ejecutables.');
assert.deepEqual(Array.from(modal.querySelectorAll('#cv-pick-explanation li')).map((item) => item.textContent), [
  'Deja de pertenecer a su comercial.', 'Pasa al estado «Liberada».',
], 'La explicación conserva los puntos de dominio como texto seguro.');
modal.querySelector('textarea[data-cv-pick]').value = '  Motivo de prueba  ';
modal.querySelector('[data-cv-pick-ok]').click();
assert.equal(motivo, 'Motivo de prueba', 'El callback conserva el motivo recortado.');

let escapedCallback = false;
trigger.addEventListener('click', () => {
  window.cvPanelPick('Escape', 'Selecciona.', [{ k: 'x', l: 'X' }], 'Aplicar', () => { escapedCallback = true; });
}, { once: true });
trigger.focus();
trigger.click();
window.document.dispatchEvent(new window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
assert.equal(modal.hidden, true, 'Escape cierra el picker mediante CorePines.');
assert.equal(escapedCallback, false, 'Escape no confirma ni cancela silenciosamente una selección.');
assert.equal(window.document.activeElement, trigger, 'Escape devuelve el foco al activador.');

window.close();
process.stdout.write('captacion_panel_picker_runtime_test: OK\n');
