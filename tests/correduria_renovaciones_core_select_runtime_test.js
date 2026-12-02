const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'modules/correduria_seguros/views/renovaciones.php'), 'utf8');
const script = source.match(/<script data-fragment-script="cs-renovaciones">([\s\S]*?)<\/script>/);
if (!script) throw new Error('No se encontró el script de Renovaciones.');

const insuranceTypes = ['vida', 'auto', 'hogar', 'salud', 'rc_general', 'rc_profesional', 'multirriesgo_comercio', 'multirriesgo_industrial', 'accidentes', 'decesos', 'viaje', 'transporte', 'agricultura', 'ciberseguridad', 'otros'];
const typeOptions = insuranceTypes.map((value) => `<option value="${value}">${value}</option>`).join('');
const dom = new JSDOM(`<!doctype html><body>
  <form id="cs-ren-filters">
    <input name="q" value="Vega">
    <select name="rl" data-core-select data-core-select-engine="native"><option value="">Riesgo</option><option value="bajo">Bajo</option><option value="medio">Medio</option><option value="alto">Alto</option></select>
    <select name="tp" data-core-select data-core-select-engine="pines" data-core-select-search="true"><option value="">Tipo</option>${typeOptions}</select>
    <select name="ag" data-core-select data-core-select-engine="pines" data-core-select-search="true"><option value="">Agente</option><option value="7">Agente Siete</option><option value="8">Agente Ocho</option></select>
    <select name="win" data-core-select data-core-select-engine="native"><option value="">Ventana</option><option value="7">7</option><option value="30">30</option><option value="60">60</option></select>
  </form>
  <div id="cs-ren-region" data-url="router.php?view=correduria_renovaciones&partial=table&sem=todas"></div>
  <div id="cs-ren-contact-modal" class="cs-ren-overlay hidden"><form id="cs-ren-contact-form">
    <input type="hidden" name="id" value="0">
    <select name="channel" data-core-select data-core-select-engine="native"><option value="email">Email</option><option value="llamada">Llamada</option><option value="whatsapp">WhatsApp</option><option value="reunion">Reunión</option><option value="carta">Carta</option><option value="otro">Otro</option></select>
    <textarea name="note"></textarea><input type="date" name="next_date">
  </form><span id="cs-ren-contact-who"></span></div>
  <div id="cs-ren-neg-modal" class="cs-ren-overlay hidden"><form id="cs-ren-neg-form"><input type="hidden" name="id" value="0"><input type="hidden" name="status" value="en_negociacion"><input name="new_premium"></form></div>
  <div id="cs-ren-cancel-modal" class="cs-ren-overlay hidden"><form id="cs-ren-cancel-form">
    <input type="hidden" name="id" value="0">
    <label><input type="radio" name="outcome" value="no_renovado" checked>No renovado</label>
    <label><input type="radio" name="outcome" value="cancelado">Cancelado</label>
    <select name="reason" data-core-select data-core-select-engine="native"><option value="">Motivo</option><option value="venta_bien">Venta del bien asegurado</option><option value="otro">Otro</option></select>
    <textarea name="notes"></textarea>
    <label><input type="checkbox" name="cancel_policy" value="1">Cancelar también la póliza</label>
  </form><span id="cs-ren-cancel-who"></span></div>
</body>`, { runScripts: 'dangerously', pretendToBeVisual: true, url: 'http://localhost/' });

const { window } = dom;
window.csPost = (url, data, callback) => {
  window.lastRenewalPost = { url, data };
  callback({ ok: true });
};
window.csReload = (target) => { window.lastReload = target; };
window.csToast = () => {};
window.htmx = { ajax: () => {} };
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-select.js'), 'utf8'));
window.eval(script[1]);

function assert(condition, message) {
  if (!condition) throw new Error(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

(async () => {
  await window.CoreSelect.mount(window.document.body);
  const filters = window.document.getElementById('cs-ren-filters');
  const type = filters.elements.tp;
  const agent = filters.elements.ag;
  assert(!!type.__coreSelectPinesWrapper && !!agent.__coreSelectPinesWrapper, 'Tipos (15) y agentes montan PineUI buscable sobre sus selects fuente.');
  assert(!filters.elements.rl.__coreSelectPinesWrapper && !filters.elements.win.__coreSelectPinesWrapper, 'Riesgo y ventana conservan motor nativo para sus enums cortos.');

  type.__coreSelectPinesWrapper.querySelector('[data-core-select-pines-trigger]').click();
  type.__coreSelectPinesWrapper.querySelector('[data-core-select-pines-list] [data-value="vida"]').click();
  agent.__coreSelectPinesWrapper.querySelector('[data-core-select-pines-trigger]').click();
  agent.__coreSelectPinesWrapper.querySelector('[data-core-select-pines-list] [data-value="7"]').click();
  window.CoreSelect.setValue(filters.elements.rl, 'alto');
  window.CoreSelect.setValue(filters.elements.win, '30');
  const filterData = new window.FormData(filters);
  assert(filterData.get('q') === 'Vega' && filterData.get('tp') === 'vida' && filterData.get('ag') === '7', 'Los triggers PineUI conservan los valores de filtro en los selects fuente y FormData.');
  assert(filterData.get('rl') === 'alto' && filterData.get('win') === '30', 'Los filtros nativos conservan valor y serialización.');

  window.csRenContact(41, 'Ana Vega', 'POL-41');
  const contact = window.document.getElementById('cs-ren-contact-form');
  window.CoreSelect.setValue(contact.elements.channel, 'llamada');
  contact.elements.note.value = 'Llamada completada';
  contact.elements.next_date.value = '2026-10-14';
  contact.dispatchEvent(new window.Event('submit', { bubbles: true, cancelable: true }));
  assert(window.lastRenewalPost.url.includes('action=ren_contact'), 'El modal de contacto conserva la acción ren_contact.');
  assert(window.lastRenewalPost.data.get('id') === '41' && window.lastRenewalPost.data.get('channel') === 'llamada' && window.lastRenewalPost.data.get('note') === 'Llamada completada' && window.lastRenewalPost.data.get('next_date') === '2026-10-14', 'CoreSelect y los campos nativos conservan el payload del contacto.');

  window.csRenCancel(52, 'Ana Vega', 'POL-52');
  const cancel = window.document.getElementById('cs-ren-cancel-form');
  assert(new window.FormData(cancel).get('outcome') === 'no_renovado' && !new window.FormData(cancel).has('cancel_policy'), 'El cierre mantiene el resultado por defecto y omite cancel_policy si la casilla está desmarcada.');
  cancel.querySelector('[name="outcome"][value="cancelado"]').checked = true;
  window.CoreSelect.setValue(cancel.elements.reason, 'venta_bien');
  cancel.elements.notes.value = 'Vehículo vendido';
  cancel.elements.cancel_policy.checked = true;
  cancel.dispatchEvent(new window.Event('submit', { bubbles: true, cancelable: true }));
  assert(window.lastRenewalPost.url.includes('action=ren_cancel'), 'El modal de cierre conserva la acción ren_cancel.');
  assert(window.lastRenewalPost.data.get('id') === '52' && window.lastRenewalPost.data.get('outcome') === 'cancelado' && window.lastRenewalPost.data.get('reason') === 'venta_bien' && window.lastRenewalPost.data.get('notes') === 'Vehículo vendido' && window.lastRenewalPost.data.get('cancel_policy') === '1', 'CoreChoice, CoreSelect y FormData conservan resultado, motivo, notas y cancelación opcional de póliza.');
  assert(window.lastReload === '#cs-ren-region', 'El éxito mantiene el refresco HTMX de la región de renovaciones.');
})().catch((error) => {
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
