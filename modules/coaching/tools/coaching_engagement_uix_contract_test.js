const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '../../..');
const moduleRoot = path.resolve(__dirname, '..');
const view = fs.readFileSync(path.join(moduleRoot, 'views/engagement.php'), 'utf8');
const manifest = JSON.parse(fs.readFileSync(path.join(moduleRoot, 'manifest.json'), 'utf8'));

function assertContract(condition, message) {
  assert.ok(condition, message);
  process.stdout.write(`[PASS] ${message}\n`);
}

const formSpecs = [
  ['coaching-goal-modal-form', 'goal_save', ['engagement_id', 'goal_id', 'title', 'metric_label', 'due_date', 'description', 'progress_percent', 'status']],
  ['coaching-action-modal-form', 'action_save', ['engagement_id', 'action_id', 'title', 'description', 'goal_id', 'session_id', 'due_at', 'owner_user_id', 'status', 'priority', 'create_task']],
  ['coaching-session-modal-form', 'session_save', ['engagement_id', 'session_id', 'title', 'start_at', 'end_at', 'status', 'attendance_status', 'notes', 'agenda', 'private_notes', 'shared_summary', 'decisions', 'next_steps', 'session_rating']],
  ['coaching-checkin-modal-form', 'checkin_save', ['engagement_id', 'title', 'form_id', 'checkin_type', 'due_at', 'session_id']],
  ['coaching-note-modal-form', 'note_save', ['engagement_id', 'title', 'content']],
  ['coaching-media-modal-form', 'media_save', ['engagement_id', 'coaching_media']]
];

const helperPath = path.join(root, 'helpers.php').replace(/\\/g, '/');
const coachingHelpersPath = path.join(moduleRoot, 'includes/helpers.php').replace(/\\/g, '/');
const phpSetup = `require ${JSON.stringify(helperPath)}; require ${JSON.stringify(coachingHelpersPath)}; $catalogs = coaching_catalogs(); $engagementId = 42; $engagementRoute = 'router.php?view=coaching_engagement&id=42'; $users = [['id' => 7, 'name' => 'Coach test']]; $goals = [['id' => 11, 'title' => 'Objetivo test']]; $sessions = [['id' => 13, 'title' => 'Sesión test', 'start_at' => '2026-09-25 10:00:00']]; $formOptions = [['id' => 17, 'name' => 'Formulario test', 'status' => 'published']]; ?>`;
const forms = {};
const documents = {};

for (const [formId, actionId, expectedNames] of formSpecs) {
  const match = view.match(new RegExp(`<form id="${formId}"[\\s\\S]*?<\\/form>`));
  assertContract(!!match, `${formId} conserva su fragmento funcional.`);
  const html = execFileSync('php', ['-r', `${phpSetup}${match[0]}`], { encoding: 'utf8' });
  const document = new JSDOM(`<!doctype html><body>${html}</body>`).window.document;
  const form = document.getElementById(formId);
  forms[formId] = html;
  documents[formId] = document;

  assertContract(JSON.stringify([...form.querySelectorAll('[name]')].map((field) => field.name)) === JSON.stringify(expectedNames), `${formId} conserva nombres y orden del payload.`);
  assertContract(form.getAttribute('hx-post').includes(`action=${actionId}`) && form.getAttribute('hx-target') === '#main-content' && form.getAttribute('hx-swap') === 'innerHTML', `${formId} conserva action y semántica HTMX.`);
  assertContract([...form.querySelectorAll('label[for]')].every((label) => document.getElementById(label.htmlFor) && label.classList.contains('ui-field-label')), `${formId} mantiene labels asociados con CoreForm.`);

  const visible = [...form.querySelectorAll('input:not([type="hidden"]), select, textarea')];
  for (const field of visible) {
    if (field.type === 'file') {
      assertContract(field.hasAttribute('data-core-filepond') && !field.hasAttribute('class'), 'El adjunto usa CoreFilePond como superficie visual sin clases nativas falsas.');
      continue;
    }
    assertContract(field.classList.contains('core-pines-modal__input') && field.classList.contains('ui-field'), `${formId}/${field.name} conserva alias CorePines y adopta CoreField.`);
    if (field.tagName === 'SELECT') assertContract(field.hasAttribute('data-core-select'), `${formId}/${field.name} conserva el mount CoreSelect.`);
    if (field.hasAttribute('data-core-datepicker')) assertContract(field.type === 'text', `${formId}/${field.name} mantiene el control fuente de CoreDatepicker.`);
  }

  if (formId !== 'coaching-media-modal-form') {
    const cancel = form.querySelector('footer button[type="button"]');
    const submit = form.querySelector('footer button[type="submit"]');
    assertContract(cancel.classList.contains('core-pines-modal__secondary-action') && cancel.classList.contains('ui-btn'), `${formId} Cancelar conserva alias CorePines y adopta CoreButton.`);
    assertContract(submit.classList.contains('core-pines-modal__primary-action') && submit.classList.contains('ui-btn'), `${formId} submit conserva alias CorePines y adopta CoreButton.`);
  }

  const action = manifest.actions.find((entry) => entry.id === actionId);
  assertContract(!!action && action.view === 'coaching_engagement' && action.permission === 'coaching_engagement.editar' && action.methods.includes('POST'), `${actionId} conserva permiso y método del manifest.`);
}

const mediaDocument = documents['coaching-media-modal-form'];
const mediaInput = mediaDocument.querySelector('[name="coaching_media"]');
assertContract(mediaDocument.querySelector('form').hasAttribute('hx-encoding') && mediaDocument.querySelector('form').getAttribute('hx-encoding') === 'multipart/form-data', 'La subida mantiene la codificación multipart de HTMX.');
assertContract(mediaInput.required && mediaInput.accept === '.pdf,.doc,.docx,.xls,.xlsx,.png,.jpg,.jpeg,.gif,.webp,.txt,.csv,.zip' && mediaInput.dataset.coreFilepondMaxFileSize === '12MB' && mediaInput.dataset.coreFilepondStoreAsFile === 'true', 'CoreFilePond conserva tipos, límite backend de 12 MB y envío del archivo fuente.');
assertContract(view.includes('window.CoreFilePond.mount(modal)') && view.includes('CorePines.openModal(id'), 'FilePond se monta dentro del modal después de abrirlo, usando el wrapper idempotente del core.');
assertContract(view.includes('data-ds-component="progress"') && view.includes('ui_badge_skin_classes(') && view.includes('data-ds-accent-role="icon"'), 'Progreso, insignias y tiles consumen Theme V2/CoreStates sin tonos físicos locales.');

const panel = fs.readFileSync(path.join(root, 'modules/coaching/views/panel.php'), 'utf8');
const coachingMounts = ['client_panel.php', 'dashboard_widget.php', 'sidebar_link.php'].map((file) => fs.readFileSync(path.join(root, 'modules/coaching/mounts', file), 'utf8'));
assertContract(panel.includes('ui_badge_classes(') && panel.includes('data-ds-component="badge"') && panel.includes('data-ds-component="progress"') && panel.includes('data-ds-component="icon-tile"'), 'El panel adopta CoreBadge, progreso e icon tiles semánticos.');
assertContract(!/(?:bg|text|border)-(?:violet|sky|amber|emerald|rose|red|green|orange)-\d/.test(panel), 'El panel no fija la paleta de estados con clases Tailwind físicas.');
assertContract(coachingMounts.every((mount) => mount.includes('data-ds-accent')), 'Los tres mounts declaran sus acentos en Theme V2.');
assertContract(coachingMounts.every((mount) => !/(?:bg|text|border)-(?:violet|sky|amber|emerald|rose|red|green|orange)-\d/.test(mount)), 'Los mounts no fijan la paleta de marca con clases Tailwind físicas.');
assertContract(coachingMounts.every((mount) => mount.includes('router.php?view=coaching_')), 'Los mounts conservan sus destinos de navegación del módulo.');

const script = view.match(/<script>\s*([\s\S]*?)<\/script>/);
assertContract(!!script, 'Se encuentra el script delegado de apertura de modales.');
const dom = new JSDOM(`<!doctype html><body><div id="coaching-engagement-root" data-module-root="coaching"><button type="button" data-coaching-open-media>Añadir documento</button><div id="coaching-media-modal" data-core-pines-modal-root="1"><form>${forms['coaching-media-modal-form']}</form></div></div></body>`, {
  runScripts: 'dangerously',
  pretendToBeVisual: true,
  url: 'https://crm.example.test/'
});
const { window } = dom;
const pondConfigs = [];
window.CRMAssetLoader = { load: () => Promise.resolve() };
window.FilePond = {
  registerPlugin() {},
  create(input, config) {
    pondConfigs.push({ input, config });
    return { on() {}, destroy() {} };
  }
};
window.CorePines = { mountModals() {}, openModal() {} };
window.CoreSelect = { mount() {}, sync() {} };
window.CoreDatepicker = { mount() {} };
window.requestAnimationFrame = (callback) => callback();
window.eval(fs.readFileSync(path.join(root, 'assets/js/core-filepond.js'), 'utf8'));
window.eval(script[1]);
window.document.querySelector('[data-coaching-open-media]').click();

setTimeout(() => {
  assertContract(pondConfigs.length === 1 && pondConfigs[0].input.name === 'coaching_media', 'El mount real de CoreFilePond conserva el input que consume media_save.');
  assertContract(pondConfigs[0].config.storeAsFile === true && pondConfigs[0].config.instantUpload === false && pondConfigs[0].config.maxFileSize === '12MB', 'El runtime CoreFilePond mantiene submit normal, carga diferida y límite de 12 MB.');
  assertContract(pondConfigs[0].config.allowMultiple === false && pondConfigs[0].config.maxFiles === 1, 'La subida sigue siendo de un solo archivo.');
  dom.window.close();
  process.stdout.write('OK: Coaching conserva payloads/HTMX y adopta CoreField, CoreButton, CorePines, CoreSelect, CoreDatepicker, CoreFilePond y Theme V2 en ficha, panel y mounts.\n');
}, 0);
