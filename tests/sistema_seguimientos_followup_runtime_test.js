const fs = require('node:fs');
const assert = require('node:assert/strict');
const { JSDOM } = require('jsdom');

const view = fs.readFileSync('modules/sistema_seguimientos/views/followup.php', 'utf8');
const scriptMatch = view.match(/<script data-fragment-script="gpc-followup-dnd">([\s\S]*?)<\/script>/);
assert.ok(scriptMatch, 'El fragmento publica su inicializador de drag/drop.');

const dom = new JSDOM('<!doctype html><main id="main-content"></main>', { runScripts: 'outside-only' });
const { document, Event } = dom.window;

function buildRoot(dragId, stageId) {
  const root = document.createElement('div');
  root.setAttribute('data-gpc-followup-root', '');
  root.innerHTML = `
    <article draggable="true" data-gpc-followup-drag-id="${dragId}"><span>prospecto</span></article>
    <div data-gpc-followup-drop-stage="${stageId}"><span>etapa</span></div>
    <form data-gpc-followup-move-form>
      <input name="id" value="">
      <input name="followup_stage_id" value="">
    </form>`;
  return root;
}

function dispatchWithDataTransfer(target, type) {
  const event = new Event(type, { bubbles: true, cancelable: true });
  event.dataTransfer = {
    effectAllowed: '',
    dropEffect: '',
    values: {},
    setData(key, value) { this.values[key] = value; },
  };
  target.dispatchEvent(event);
  return event;
}

const mountAndDrop = (dragId, stageId) => {
  const root = buildRoot(dragId, stageId);
  document.getElementById('main-content').replaceChildren(root);
  const form = root.querySelector('[data-gpc-followup-move-form]');
  let submitCount = 0;
  form.requestSubmit = () => { submitCount += 1; };

  dom.window.eval(scriptMatch[1]);
  const card = root.querySelector('[data-gpc-followup-drag-id] span');
  const zone = root.querySelector('[data-gpc-followup-drop-stage] span');
  dispatchWithDataTransfer(card, 'dragstart');
  const dragOver = dispatchWithDataTransfer(zone, 'dragover');
  assert.equal(dragOver.defaultPrevented, true, 'La etapa acepta el drop.');
  dispatchWithDataTransfer(zone, 'drop');
  assert.equal(form.elements.id.value, dragId, 'El POST conserva el ID del prospecto.');
  assert.equal(form.elements.followup_stage_id.value, stageId, 'El POST conserva el ID de etapa.');
  assert.equal(submitCount, 1, 'El movimiento se entrega una sola vez al ciclo HTMX.');
};

mountAndDrop('31', '40');
mountAndDrop('32', '41');

dom.window.close();
console.log('sistema_seguimientos_followup_runtime_test: OK (dos montajes y swaps)');
