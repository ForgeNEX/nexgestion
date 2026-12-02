const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'modules/correduria_seguros/views/cotizacion_detalle.php'), 'utf8');
const fragment = source.match(/<script data-fragment-script="cs-cotizacion-detalle">([\s\S]*?)<\/script>/);
if (!fragment) throw new Error('No se encontró el script de detalle de cotización.');

const dom = new JSDOM('<!doctype html><body><div id="cs-cot-convert-modal" data-core-pines-modal-root="1" hidden></div></body>', {
  runScripts: 'dangerously',
  pretendToBeVisual: true,
  url: 'http://localhost/'
});
const { window } = dom;
window.requests = [];
window.navigations = [];
window.modalOpenCalls = [];
window.csPost = (url, payload, callback) => { window.requests.push({ url, payload, callback }); };
window.csConfirm = (message, callback, options) => { window.confirmation = { message, callback, options }; };
window.htmx = { ajax: (...args) => window.navigations.push(args) };
window.CorePines = { openModal: (target, options) => window.modalOpenCalls.push({ target, options }), closeModal: () => {} };
window.eval(fragment[1]);

function assert(condition, message) {
  if (!condition) throw new Error(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

window.csCotConvertOpen();
assert(window.modalOpenCalls.length === 1 && window.modalOpenCalls[0].target.id === 'cs-cot-convert-modal', 'El disparador abre el selector de conversión con el modal CorePines oficial.');
assert(window.modalOpenCalls[0].options.initialFocus === '[name="convert_option"]', 'La apertura lleva el foco a las opciones de conversión.');

window.csCotSendD(91);
assert(window.confirmation.options.danger === false && window.confirmation.options.okLabel === 'Enviar', 'Enviar mantiene confirmación no destructiva y su etiqueta.');
window.confirmation.callback();
let request = window.requests.pop();
assert(request.url.endsWith('action=cot_send') && request.payload.id === 91, 'Enviar mantiene endpoint y payload de id.');
request.callback({ ok: true });
assert(window.navigations.pop()[1] === 'router.php?view=correduria_cotizacion_detalle&id=91', 'Enviar vuelve al detalle tras éxito.');

window.csCotDuplicateD(91);
request = window.requests.pop();
assert(request.url.endsWith('action=cot_duplicate') && request.payload.id === 91, 'Duplicar conserva endpoint y payload.');
request.callback({ ok: true, id: 92 });
assert(window.navigations.pop()[1] === 'router.php?view=correduria_cotizacion_detalle&id=92', 'Duplicar navega al detalle nuevo tras éxito.');

window.csCotReject(91, 'COT-091');
assert(window.confirmation.options.danger === undefined, 'Rechazar conserva confirmación destructiva por defecto.');
window.confirmation.callback();
request = window.requests.pop();
assert(request.url.endsWith('action=cot_send') && request.payload.id === 91 && request.payload.op === 'reject', 'Rechazar conserva endpoint, id y operación.');
request.callback({ ok: true });
assert(window.navigations.pop()[1] === 'router.php?view=correduria_cotizacion_detalle&id=91', 'Rechazar vuelve al detalle tras éxito.');

window.csCotConvert(91, 17);
request = window.requests.pop();
assert(request.url.endsWith('action=cot_convert') && request.payload.id === 91 && request.payload.option_id === 17, 'Convertir conserva endpoint y opción elegida.');
request.callback({ ok: true, link: 'router.php?view=correduria_poliza_detalle&id=33' });
assert(window.navigations.pop()[1] === 'router.php?view=correduria_poliza_detalle&id=33', 'Convertir navega al enlace devuelto por la acción.');
