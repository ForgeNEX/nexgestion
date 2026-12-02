const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'modules/correduria_seguros/includes/ui.php'), 'utf8');
const heredoc = source.match(/return str_replace\('__CS_CONFIRM_BUTTON_CLASSES__',[\s\S]*?<<<'HTML'\n([\s\S]*?)\nHTML\);/);
if (!heredoc) throw new Error('No se encontró el fragmento compartido de confirmación.');

const injectedClasses = {
  cancel: 'ui-btn-secondary',
  primary: 'ui-btn-primary',
  danger: 'ui-btn-danger'
};
const fragment = heredoc[1].replace('__CS_CONFIRM_BUTTON_CLASSES__', JSON.stringify(injectedClasses));
const script = fragment.match(/<script data-fragment-script="cs-shared">([\s\S]*?)<\/script>/);
if (!script) throw new Error('No se encontró el script de csConfirm.');

const dom = new JSDOM('<!doctype html><body></body>', {
  runScripts: 'dangerously',
  pretendToBeVisual: true,
  url: 'http://localhost/'
});
const { window } = dom;
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-select.js'), 'utf8'));
window.eval(script[1]);

function assert(condition, message) {
  if (!condition) throw new Error(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

let cancelledCallback = false;
window.csConfirm('¿Eliminar registro?', () => { cancelledCallback = true; });
let overlay = window.document.getElementById('cs-confirm-overlay');
assert(overlay.querySelector('[data-cs-cancel]').className === injectedClasses.cancel, 'Cancelar monta la variante secundaria del core.');
assert(overlay.querySelector('[data-cs-ok]').className === injectedClasses.danger, 'La confirmación por defecto usa la variante destructiva.');
overlay.querySelector('[data-cs-cancel]').click();
assert(!window.document.getElementById('cs-confirm-overlay') && !cancelledCallback, 'Cancelar retira el modal sin ejecutar el callback.');

let confirmed = false;
window.csConfirm('Enviar propuesta', () => { confirmed = true; }, { danger: false, okLabel: 'Enviar' });
overlay = window.document.getElementById('cs-confirm-overlay');
assert(overlay.querySelector('[data-cs-ok]').className === injectedClasses.primary, 'danger=false usa la variante primaria del core.');
assert(overlay.querySelector('[data-cs-ok]').textContent === 'Enviar', 'okLabel conserva el texto de la acción.');
overlay.querySelector('[data-cs-ok]').click();
assert(!window.document.getElementById('cs-confirm-overlay') && confirmed, 'Confirmar retira el modal y ejecuta una vez el callback.');

window.csConfirm('¿Eliminar otro registro?', () => {});
overlay = window.document.getElementById('cs-confirm-overlay');
overlay.dispatchEvent(new window.MouseEvent('click', { bubbles: true }));
assert(!window.document.getElementById('cs-confirm-overlay'), 'El click en el backdrop sigue cerrando el modal.');

window.__csPolCancelReason = 'precio';
window.csConfirm('<select data-core-select onchange="window.__csPolCancelReason=this.value" class="ui-field"><option value="precio" selected>Precio</option><option value="servicio">Servicio</option></select>', () => {}, { danger: true });
overlay = window.document.getElementById('cs-confirm-overlay');
const cancelReason = overlay.querySelector('select[data-core-select]');
assert(cancelReason.dataset.coreSelectMounted === '1' && window.CoreSelect.engineFor(cancelReason) === 'native', 'CoreSelect monta el select nativo insertado en el diálogo compartido.');
cancelReason.value = 'servicio';
cancelReason.dispatchEvent(new window.Event('change', { bubbles: true }));
assert(window.__csPolCancelReason === 'servicio', 'CoreSelect mantiene el evento change que actualiza el motivo seleccionado.');
