const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '../../..');
const moduleRoot = path.resolve(__dirname, '..');
const view = fs.readFileSync(path.join(moduleRoot, 'views/mercado.php'), 'utf8');
const manifest = JSON.parse(fs.readFileSync(path.join(moduleRoot, 'manifest.json'), 'utf8'));

function assertContract(condition, message) {
  assert.ok(condition, message);
  process.stdout.write(`[PASS] ${message}\n`);
}

const fields = {
  q: "ui_field_classes('text', 'sm', 'auto')",
  est: "ui_field_classes('select', 'sm', 'auto')",
  concepto: "ui_field_classes('text', 'sm')",
  unidad: "ui_field_classes('select', 'sm')",
  tipo_obra: "ui_field_classes('select', 'sm')",
  municipio: "ui_field_classes('text', 'sm')",
  provincia: "ui_field_classes('text', 'sm')",
  consulta: "ui_field_classes('text', 'sm')",
  notas: "ui_field_classes('textarea', 'sm')"
};

for (const [name, primitive] of Object.entries(fields)) {
  const start = view.indexOf(`name="${name}"`);
  assertContract(start >= 0, `${name} conserva su control y name.`);
  assertContract(view.slice(start, start + 500).includes(primitive), `${name} adopta la variante CoreField adecuada.`);
}
assertContract(view.includes("ui_field_classes('choice', 'sm')") && view.includes('data-gob-check-all'), 'El selector general conserva data-gob-check-all y adopta CoreField choice.');
assertContract(view.includes('class="gob-row-check <?= htmlspecialchars(ui_field_classes(\'choice\', \'sm\'), ENT_QUOTES) ?>"'), 'Las filas conservan .gob-row-check para las acciones masivas y adoptan choice.');
assertContract(view.includes('id="gobm-bulk-estado" class="<?= htmlspecialchars(ui_field_classes(\'select\', \'sm\', \'auto\'), ENT_QUOTES) ?>"'), 'El selector de estado masivo conserva su id y adopta CoreField select auto.');
assertContract((view.match(/ui_field_classes\(/g) || []).length === 12, 'Los 11 hallazgos y el select previo ya compatible declaran CoreField directamente.');
assertContract(view.includes('hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"'), 'Los filtros conservan submit, change y debounce de búsqueda.');
assertContract(view.includes('hx-get="router.php?view=gobm_mercado"') && view.includes('hx-target="#gobm-est-region"') && view.includes('hx-swap="outerHTML"'), 'Filtros conservan GET, target y swap HTMX.');
assertContract(view.includes('new FormData(f)') && view.includes("(edita ? 'gobm_est_save' : 'gobm_buscar')"), 'La edición/búsqueda conserva FormData y su bifurcación de actions.');

for (const [id, permission] of [['gobm_est_save', 'gobm_mercado.editar'], ['gobm_buscar', 'gobm_mercado.buscar']]) {
  const action = manifest.actions.find((candidate) => candidate.id === id);
  assertContract(!!action && action.permission === permission && action.methods.includes('POST'), `${id} mantiene su permiso y método declarados.`);
}

const buttonStart = view.indexOf('<button type="submit" :disabled="enviando"');
const buttonEnd = view.indexOf('</button>', buttonStart);
assertContract(buttonStart >= 0 && buttonEnd > buttonStart, 'Se encuentra el botón real de envío de búsqueda.');
const buttonSource = view.slice(buttonStart, buttonEnd + '</button>'.length);
const helperPath = path.join(root, 'helpers.php').replace(/\\/g, '/');
const buttonMarkup = execFileSync('php', ['-r', `require ${JSON.stringify(helperPath)}; ?>${buttonSource}`], { encoding: 'utf8' });
const primaryClasses = execFileSync('php', ['-r', `require ${JSON.stringify(helperPath)}; echo ui_button_classes('primary', 'sm');`], { encoding: 'utf8' }).trim().split(/\s+/);
assertContract(primaryClasses.every((className) => buttonMarkup.match(/class="([^"]+)"/)[1].split(/\s+/).includes(className)), 'El botón usa CoreButton primario compacto.');
assertContract(buttonMarkup.includes(':disabled="enviando"') && buttonMarkup.includes('disabled:cursor-wait'), 'El botón conserva el bloqueo y cursor durante el envío.');
assertContract(buttonMarkup.includes(':class="enviando && \'animate-pulse\'"'), 'El icono conserva la animación ligada a enviando.');

const componentScript = view.match(/<script data-fragment-script="gobm-est">([\s\S]*?)<\/script>/);
assertContract(!!componentScript, 'Se extrae el factory Alpine real de la vista.');
const dom = new JSDOM(`<!doctype html><body><div id="root" x-data="gobmEstUI()"><form>${buttonMarkup}</form></div></body>`, {
  runScripts: 'outside-only',
  pretendToBeVisual: true,
  url: 'http://localhost/'
});
const { window } = dom;
window.eval(componentScript[1]);
window.eval(fs.readFileSync(path.join(root, 'assets/vendor/alpine/alpine.min.js'), 'utf8'));
const tick = () => new Promise((resolve) => setTimeout(resolve, 0));

(async () => {
  await tick();
  const rootElement = window.document.getElementById('root');
  const data = window.Alpine.$data(rootElement);
  const button = rootElement.querySelector('button');
  const icon = button.querySelector('i');
  const label = button.querySelector('span');
  assertContract('enviando' in data && data.enviando === false, 'El factory Alpine inicializa enviando antes de evaluar los bindings.');
  assertContract(!button.disabled && label.textContent === 'Buscar en internet', 'El estado idle habilita la búsqueda con su copy original.');
  data.enviando = true;
  await tick();
  assertContract(button.disabled && icon.classList.contains('animate-pulse') && label.textContent === 'Buscando en internet…', 'El estado de búsqueda bloquea y anima sin referencia Alpine indefinida.');
  data.form.id = 34;
  await tick();
  assert.equal(label.textContent, 'Guardando…', 'El mismo estado comunica actualización al editar un estudio.');

  process.stdout.write('OK: mercado usa CoreField/CoreButton y mantiene filtros, alta/edición y estado Alpine de envío.\n');
  window.close();
})().catch((error) => {
  window.close();
  process.stderr.write(`${error.stack || error}\n`);
  process.exitCode = 1;
});
