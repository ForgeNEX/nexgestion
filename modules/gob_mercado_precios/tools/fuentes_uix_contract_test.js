const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '../../..');
const moduleRoot = path.resolve(__dirname, '..');
const view = fs.readFileSync(path.join(moduleRoot, 'views/fuentes.php'), 'utf8');
const manifest = JSON.parse(fs.readFileSync(path.join(moduleRoot, 'manifest.json'), 'utf8'));

function assertContract(condition, message) {
  assert.ok(condition, message);
  process.stdout.write(`[PASS] ${message}\n`);
}

const fieldTypes = {
  proveedor: 'select',
  api_key: 'text',
  borrar_key: 'choice',
  max_resultados: 'text',
  timeout: 'text',
  provincia_def: 'text',
  usar_ia: 'choice',
  dominio: 'text',
  nombre: 'text',
  tipo: 'select',
  fiabilidad: 'select',
  notas: 'textarea',
  activo: 'choice'
};

for (const [name, variant] of Object.entries(fieldTypes)) {
  const fieldIndex = view.indexOf(`name="${name}"`);
  assertContract(fieldIndex >= 0, `${name} conserva un control nativo con su name.`);
  const fieldMarkup = view.slice(fieldIndex, fieldIndex + 500);
  assertContract(fieldMarkup.includes(`ui_field_classes('${variant}', 'sm')`), `${name} adopta CoreField ${variant} compacto.`);
}

assertContract(!view.includes('gob_input_cls('), 'La vista deja de usar el wrapper de tipo texto en esta superficie.');
assertContract((view.match(/ui_field_classes\(/g) || []).length === 13, 'La superficie declara explícitamente las 13 variantes de CoreField auditadas.');
assertContract(view.includes('x-model="proveedor"') && view.includes("x-show=\"proveedor !== 'duckduckgo'\""), 'La elección de proveedor sigue gobernando visibilidad del campo API.');
assertContract(view.includes("(int)$aj['usar_ia'] === 1 ? 'checked' : ''") && view.includes('name="usar_ia" value="1"'), 'Usar IA conserva el valor inicial y el name del POST.');
assertContract(view.includes('name="borrar_key" value="1"') && view.includes('name="api_key" type="password" autocomplete="off"'), 'El flujo de reemplazo/borrado de la clave conserva sus controles y atributos.');
assertContract(view.includes('name="activo" value="1" :checked="form.activo == 1"'), 'La fuente activa conserva el binding de su estado.');

const expectedActions = [
  ['gobm_ajustes_save', 'gobm_ajustes_save.php', 'gobm_fuentes.editar'],
  ['gobm_fuente_save', 'gobm_fuente_save.php', 'gobm_fuentes.editar']
];
for (const [id, file, permission] of expectedActions) {
  const action = manifest.actions.find((candidate) => candidate.id === id);
  assertContract(!!action && action.file === file && action.permission === permission && action.methods.includes('POST'), `${id} conserva el contrato POST declarado por el manifest.`);
}
assertContract(view.includes('hx-post="router.php?view=gobm_fuentes&action=gobm_ajustes_save"') && view.includes('hx-post="router.php?view=gobm_fuentes&action=gobm_fuente_save"'), 'Ambos formularios conservan sus URLs HTMX.');
assertContract(view.includes('hx-target="#main-content"') && view.includes('hx-swap="innerHTML"'), 'Ambos formularios conservan el target y swap HTMX.');

const helperPath = path.join(root, 'helpers.php').replace(/\\/g, '/');
const primitiveClasses = execFileSync('php', ['-r', `
require ${JSON.stringify(helperPath)};
foreach (['text', 'select', 'textarea', 'choice'] as $variant) {
  echo $variant . ':' . ui_field_classes($variant, 'sm') . "\\n";
}
`], { encoding: 'utf8' });
assertContract(primitiveClasses.includes('choice:ui-field ui-field--sm font-sans') && primitiveClasses.includes('ui-field--choice'), 'CoreField choice devuelve la variante de checkbox, no la de select.');

process.stdout.write('OK: ajustes y fuentes usan variantes CoreField correctas sin modificar POST, HTMX, permisos ni bindings.\n');
