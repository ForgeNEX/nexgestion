const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '../../..');
const moduleRoot = path.resolve(__dirname, '..');
const view = fs.readFileSync(path.join(moduleRoot, 'views/panel.php'), 'utf8');
const manifest = JSON.parse(fs.readFileSync(path.join(moduleRoot, 'manifest.json'), 'utf8'));

function assertContract(condition, message) {
  assert.ok(condition, message);
  process.stdout.write(`[PASS] ${message}\n`);
}

const formStart = view.indexOf('<form id="coaching-engagement-modal-form"');
const formEnd = view.indexOf('</form>', formStart);
assertContract(formStart >= 0 && formEnd > formStart, 'Se encuentra el formulario real de alta del modal CorePines.');
const formSource = view.slice(formStart, formEnd + '</form>'.length);
const helpersPath = path.join(root, 'helpers.php').replace(/\\/g, '/');
const coachingHelpersPath = path.join(moduleRoot, 'includes/helpers.php').replace(/\\/g, '/');
const phpSetup = `require ${JSON.stringify(helpersPath)}; require ${JSON.stringify(coachingHelpersPath)}; $catalogs = coaching_catalogs(); $clients = [['id' => 17, 'name' => 'Cliente test']]; $users = [['id' => 23, 'name' => 'Coach test']]; ?>${formSource}`;
const markup = execFileSync('php', ['-r', phpSetup], { encoding: 'utf8' });
const document = new JSDOM(`<!doctype html><body>${markup}</body>`).window.document;
const form = document.querySelector('#coaching-engagement-modal-form');

assertContract(!!form, 'El fragmento PHP del formulario se renderiza con las primitivas reales del core.');
assertContract(form.getAttribute('hx-post') === 'router.php?view=coaching_panel&action=engagement_save' && form.getAttribute('hx-target') === '#main-content' && form.getAttribute('hx-swap') === 'innerHTML', 'El formulario conserva action y semántica HTMX.');
assertContract(form.getAttribute('hx-on::after-request').includes("window.CorePines.closeModal('coaching-engagement-modal')"), 'El cierre tras éxito sigue delegado a CorePines.');

const controls = [...form.querySelectorAll('[name]')];
const expectedNames = ['title', 'coaching_type', 'client_id', 'objective', 'start_date', 'target_date', 'next_review_date', 'coach_user_id'];
assertContract(JSON.stringify(controls.map((control) => control.name)) === JSON.stringify(expectedNames), 'Se conservan nombres, orden y payload de los ocho campos.');
assertContract(controls.every((control) => control.classList.contains('core-pines-modal__input') && control.classList.contains('ui-field')), 'Todos los campos combinan el hook estructural CorePines con CoreField.');
assertContract(form.querySelector('#coaching-engagement-title').classList.contains('ui-field--sm') === false, 'Los campos mantienen la densidad md configurada por defecto en CoreField.');
assertContract(form.querySelector('#coaching-engagement-objective').classList.contains('ui-field--area'), 'El objetivo usa la variante textarea oficial.');
assertContract(form.querySelectorAll('select[data-core-select]').length === 3, 'Los tres select conservan su mount CoreSelect.');
assertContract(form.querySelectorAll('input[data-core-datepicker]').length === 3, 'Las tres fechas conservan su mount CoreDatepicker.');
assertContract([...form.querySelectorAll('label[for]')].every((label) => document.getElementById(label.htmlFor)), 'Cada etiqueta mantiene su asociación accesible con el control.');
assertContract(form.querySelector('[name="title"]').required && form.querySelector('[name="title"]').maxLength === 190, 'El campo de título conserva required y maxlength.');

const modalButtons = [...form.querySelectorAll('footer button')];
assertContract(modalButtons[0].classList.contains('core-pines-modal__secondary-action') && modalButtons[0].classList.contains('ui-btn'), 'Cancelar conserva el hook CorePines y adopta CoreButton.');
assertContract(modalButtons[1].type === 'submit' && modalButtons[1].classList.contains('core-pines-modal__primary-action') && modalButtons[1].classList.contains('ui-btn'), 'Crear conserva submit/hook CorePines y adopta CoreButton.');

assertContract(view.includes("ui_button_classes('primary', 'sm')") && view.includes('data-coaching-open-engagement'), 'El CTA de cabecera conserva el disparador del modal y adopta CoreButton primario.');
const openLinkStart = view.indexOf('data-core-list-column="actions"');
const openLink = view.slice(openLinkStart, view.indexOf('</a>', openLinkStart));
assertContract(openLink.includes("ui_button_classes('secondary', 'sm')") && openLink.includes('hx-get=') && openLink.includes('hx-push-url="true"'), 'El enlace Abrir conserva navegación HTMX/URL y adopta CoreButton secundario.');

const action = manifest.actions.find((entry) => entry.id === 'engagement_save');
assertContract(!!action && action.view === 'coaching_panel' && action.permission === 'coaching_panel.crear' && action.methods.includes('POST'), 'La acción declarada mantiene vista, permiso y método POST.');
process.stdout.write('OK: Panel de Coaching conserva contratos CorePines/HTMX y usa CoreField/CoreButton oficiales.\n');
