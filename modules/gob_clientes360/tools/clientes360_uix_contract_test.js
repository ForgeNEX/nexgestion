const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '../../..');
const moduleRoot = path.resolve(__dirname, '..');
const clientsView = fs.readFileSync(path.join(moduleRoot, 'views/clientes.php'), 'utf8');
const detailView = fs.readFileSync(path.join(moduleRoot, 'views/cliente_detalle.php'), 'utf8');
const manifest = JSON.parse(fs.readFileSync(path.join(moduleRoot, 'manifest.json'), 'utf8'));

function assertContract(condition, message) {
  assert.ok(condition, message);
  process.stdout.write(`[PASS] ${message}\n`);
}

for (const [name, binding] of [['inact', 'inact'], ['obra', 'obra']]) {
  const fieldStart = clientsView.indexOf(`name="${name}"`);
  assertContract(fieldStart >= 0, `${name} conserva el campo GET del filtro.`);
  const field = clientsView.slice(fieldStart, fieldStart + 300);
  assertContract(field.includes(`x-model="${binding}"`) && field.includes("ui_field_classes('choice', 'sm')"), `${name} conserva Alpine y adopta CoreField choice.`);
  assertContract(field.includes('value="1"') && field.includes('mt-0.5'), `${name} mantiene el valor y la alineación con la etiqueta.`);
}
assertContract(clientsView.includes('<?php if ($hasObras): ?>') && clientsView.includes('name="obra"'), 'El filtro Con obras sigue condicionado a que el módulo de obras exista.');
assertContract(clientsView.includes('hx-get="router.php?view=gobcl_clientes"') && clientsView.includes('hx-target="#gob360-cli-region"') && clientsView.includes('hx-swap="outerHTML"'), 'Los filtros conservan URL, target y swap HTMX.');
assertContract(clientsView.includes('hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"'), 'El formulario mantiene submit, change y debounce de búsqueda.');

const submitStart = detailView.indexOf('<button type="submit"');
const submitEnd = detailView.indexOf('</button>', submitStart);
assertContract(submitStart >= 0 && submitEnd > submitStart, 'Se encuentra el submit real de interacción manual.');
const submit = detailView.slice(submitStart, submitEnd + '</button>'.length);
const helperPath = path.join(root, 'helpers.php').replace(/\\/g, '/');
const primaryClasses = execFileSync('php', ['-r', `require ${JSON.stringify(helperPath)}; echo ui_button_classes('primary', 'sm');`], { encoding: 'utf8' }).trim().split(/\s+/);
assertContract(submit.includes("ui_button_classes('primary', 'sm')") && submit.includes('w-full'), 'Registrar adopta CoreButton primario y conserva ancho completo.');
assertContract(submit.includes('type="submit"') && submit.includes('>Registrar</button>'), 'El control sigue enviando el mismo formulario como submit.');

const interactionSubmit = detailView.match(/window\.gob360CliInterSubmit = function \(e\) \{([\s\S]*?)\n  \};/);
assertContract(!!interactionSubmit && interactionSubmit[1].includes("action=gob360_cliente_interaccion_save") && interactionSubmit[1].includes('new FormData(f)'), 'El submit sigue invocando la action original con FormData.');
const interactionAction = manifest.actions.find((action) => action.id === 'gob360_cliente_interaccion_save');
assertContract(!!interactionAction && interactionAction.permission === 'gobcl_cliente_detalle.editar' && interactionAction.methods.includes('POST'), 'La action conserva permiso y método del manifest.');

const expectedButtonClasses = primaryClasses;
assertContract(expectedButtonClasses.includes('ui-btn'), 'La variante primaria resuelve a la marca CoreButton del core.');
process.stdout.write('OK: Clientes 360 usa CoreField/CoreButton sin cambiar filtros, HTMX ni el POST de interacción.\n');
