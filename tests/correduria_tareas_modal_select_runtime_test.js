const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'modules/correduria_seguros/includes/mod_tareas.php'), 'utf8');
const script = source.match(/<script data-fragment-script="cs-task-modal">([\s\S]*?)<\/script>/);
if (!script) throw new Error('No se encontró el script del modal de tareas de Correduría.');

const dom = new JSDOM(`<!doctype html><body>
  <div id="cs-task-modal" data-region="#cs-cal-region">
    <span id="cs-task-modal-title"></span>
    <button id="cs-task-delete-btn" class="hidden"></button>
    <form id="cs-task-form">
      <input type="hidden" name="id" value="0">
      <input name="title" class="cs-task-input">
      <textarea name="description" class="cs-task-input"></textarea>
      <select name="task_type" data-core-select class="cs-task-input"><option value="gestion">Gestión</option><option value="llamada">Llamada</option></select>
      <select name="priority" data-core-select class="cs-task-input"><option value="media">Media</option><option value="alta">Alta</option></select>
      <select name="status" data-core-select class="cs-task-input"><option value="pendiente">Pendiente</option><option value="completada">Completada</option></select>
      <input name="due_date" type="date" class="cs-task-input">
      <input name="due_time" type="time" class="cs-task-input">
      <select name="recurrence" data-core-select class="cs-task-input"><option value="none">Sin repetición</option><option value="diaria">Diaria</option><option value="semanal">Semanal</option></select>
      <select name="assigned_to" data-core-select data-core-select-search="true" class="cs-task-input"><option value="">Sin asignar</option><option value="8">Agente Uno</option></select>
      <select name="client_id" data-core-select data-core-select-search="true" class="cs-task-input"><option value="">Sin cliente</option><option value="9">Cliente Uno</option></select>
      <button type="submit">Guardar</button>
      <button type="button" data-cs-task-close>Cancelar</button>
    </form>
  </div>
</body>`, {
  runScripts: 'dangerously',
  pretendToBeVisual: true,
  url: 'http://localhost/'
});

const { window } = dom;
window.csPost = (_url, payload, callback) => {
  window.lastTaskPayload = payload;
  callback({ ok: false, errors: { client_id: 'Cliente no existe.' } });
};
window.csReload = () => {};
window.csConfirm = () => {};
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-select.js'), 'utf8'));
window.eval(script[1]);

function assert(condition, message) {
  if (!condition) throw new Error(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

(async () => {
  const form = window.document.getElementById('cs-task-form');
  await window.CoreSelect.mount(form);
  window.csTaskOpen({
    id: 42,
    title: 'Renovar póliza',
    description: 'Llamar al titular',
    task_type: 'llamada',
    priority: 'alta',
    status: 'pendiente',
    due_date: '2026-10-04',
    due_time: '10:30',
    recurrence: 'semanal',
    assigned_to: 8,
    client_id: 9
  });
  await new Promise((resolve) => window.setTimeout(resolve, 0));
  const data = new window.FormData(form);
  assert(data.get('id') === '42' && data.get('title') === 'Renovar póliza', 'Editar carga los campos de texto conservando el payload del modal.');
  assert(data.get('due_date') === '2026-10-04' && data.get('due_time') === '10:30', 'Editar conserva fecha y hora nativas.');
  assert(data.get('task_type') === 'llamada' && data.get('priority') === 'alta' && data.get('recurrence') === 'semanal', 'Editar sincroniza estados CoreSelect con FormData.');
  assert(data.get('assigned_to') === '8' && data.get('client_id') === '9', 'Editar sincroniza asignación y cliente CoreSelect con FormData.');
  assert(form.querySelector('[name="client_id"]').__coreSelectPinesWrapper.querySelector('[data-core-select-pines-label]').textContent === 'Cliente Uno', 'El trigger PineUI refleja el cliente que se enviará.');

  form.querySelector('[name="client_id"]').classList.add('border-red-400');
  form.dispatchEvent(new window.Event('submit', { bubbles: true, cancelable: true }));
  const clientTrigger = form.querySelector('[name="client_id"]').__coreSelectPinesWrapper.querySelector('[data-core-select-pines-trigger]');
  assert(clientTrigger.getAttribute('aria-invalid') === 'true' && clientTrigger.classList.contains('ring-red-100'), 'La validación de servidor se refleja en el trigger PineUI visible.');

  window.csTaskNew('2026-10-05');
  await new Promise((resolve) => window.setTimeout(resolve, 0));
  assert(!clientTrigger.hasAttribute('aria-invalid') && !clientTrigger.classList.contains('ring-red-100'), 'Abrir una tarea nueva limpia el error visible heredado.');
})().catch((error) => {
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
