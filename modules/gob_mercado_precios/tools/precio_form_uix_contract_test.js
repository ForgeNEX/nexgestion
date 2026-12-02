const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '../../..');
const moduleRoot = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(moduleRoot, 'includes/precio_form.php'), 'utf8');
assert.ok(!source.includes('gob_input_cls('), 'El formulario compartido delega directamente la piel en CoreField.');

const helpers = path.join(root, 'helpers.php').replace(/\\/g, '/');
const form = path.join(moduleRoot, 'includes/precio_form.php').replace(/\\/g, '/');
const [secondaryButtonClasses, primaryButtonClasses] = execFileSync('php', ['-r', `
require ${JSON.stringify(helpers)};
echo ui_button_classes('secondary', 'sm') . "\\n" . ui_button_classes('primary', 'sm');
`], { encoding: 'utf8' }).trim().split('\n').map((line) => line.split(/\s+/));
const rendered = execFileSync('php', ['-r', `
require ${JSON.stringify(helpers)};
function gobm_unidades(): array { return ['m3' => ['label' => 'm³']]; }
function gob_tipos_obra(): array { return ['reforma_integral' => ['label' => 'Reforma integral']]; }
function gobm_fiabilidades(): array { return ['media' => ['label' => 'Media', 'ayuda' => 'Confianza media']]; }
function gobm_ajustes(): array { return ['provincia_def' => 'Sevilla']; }
function gob_label(string $text, bool $required = false): string {
  return '<label>' . htmlspecialchars($text, ENT_QUOTES) . ($required ? ' *' : '') . '</label>';
}
require ${JSON.stringify(form)};
echo gobm_precio_modal_html(['id' => 12, 'municipio' => 'Carmona', 'provincia' => 'Sevilla', 'unidad' => 'm3', 'tipo_obra' => 'reforma_integral'], 'gobm_estudio_detalle');
echo gobm_precio_modal_html(null, 'gobm_precios');
`], { encoding: 'utf8' });

const dom = new JSDOM(`<!doctype html><body>${rendered}</body>`);
const { document } = dom.window;
const modals = Array.from(document.querySelectorAll('form'));
assert.equal(modals.length, 2, 'El partial renderiza tanto para el detalle como para la lista global.');

for (const [index, formElement] of modals.entries()) {
  const fields = Array.from(formElement.querySelectorAll('input:not([type="hidden"]), select, textarea'));
  assert.equal(fields.length, 17, 'Se conservan los 17 controles de dominio.');
  assert.ok(fields.every((field) => field.classList.contains('ui-field')), 'Todos los controles consumen CoreField.');
  assert.equal(fields.filter((field) => field.matches('input[type="checkbox"]') && field.classList.contains('ui-field--choice')).length, 3, 'Las tres casillas consumen CoreField choice.');
  assert.equal(fields.filter((field) => field.matches('select.ui-field')).length, 3, 'Los tres select nativos consumen CoreField select.');
  assert.equal(fields.filter((field) => field.matches('textarea.ui-field--area')).length, 2, 'Los dos textarea conservan su tipo y consumen CoreField textarea.');
  assert.deepEqual(Array.from(formElement.querySelectorAll('[name]')).map((field) => field.name), [
    'id', 'estudio_id', 'concepto', 'descripcion', 'precio_min', 'precio_medio', 'precio_max', 'unidad',
    'municipio', 'provincia', 'tipo_obra', 'fecha_vigencia', 'fiabilidad', 'fuente_nombre', 'fuente_url',
    'incluye_iva', 'incluye_mo', 'verificado', 'notas'
  ], 'Se mantienen los nombres de campos y el orden del payload HTML.');
  assert.equal(formElement.getAttribute('hx-target'), '#main-content', 'El target HTMX permanece intacto.');
  assert.equal(formElement.getAttribute('hx-swap'), 'innerHTML', 'La estrategia de swap permanece intacta.');
  assert.equal(formElement.getAttribute('hx-post'), index === 0
    ? 'router.php?view=gobm_estudio_detalle&action=gobm_precio_save'
    : 'router.php?view=gobm_precios&action=gobm_precio_save_lista', 'Cada contexto conserva su ruta y action del manifest.');

  const cancel = Array.from(formElement.querySelectorAll('button')).find((button) => button.textContent.trim() === 'Cancelar');
  const save = Array.from(formElement.querySelectorAll('button')).find((button) => button.textContent.trim() === 'Guardar precio');
  assert.ok(secondaryButtonClasses.every((className) => cancel.classList.contains(className)), 'Cancelar usa CoreButton secundario.');
  assert.ok(primaryButtonClasses.every((className) => save.classList.contains(className)), 'Guardar usa CoreButton primario.');
  assert.equal(cancel.getAttribute('@click'), 'precioOpen=false', 'Cancelar conserva el cierre Alpine.');
  assert.equal(cancel.type, 'button', 'Cancelar no envía el formulario.');
  assert.equal(save.type, 'submit', 'Guardar conserva el envío HTML/HTMX.');
}

assert.equal(document.querySelector('form input[name="municipio"]').value, 'Carmona', 'El detalle conserva el contexto inicial del estudio.');
assert.equal(document.querySelectorAll('form input[name="provincia"]')[0].value, 'Sevilla', 'Se conserva la provincia prellenada.');
assert.equal(document.querySelectorAll('form input[name="estudio_id"]')[0].getAttribute(':value'), "precio.estudio_id || '12'", 'El binding del id contextual permanece intacto.');

process.stdout.write('OK: precio_form usa CoreField/CoreButton y conserva campos, handlers, targets y actions por contexto.\n');
dom.window.close();
