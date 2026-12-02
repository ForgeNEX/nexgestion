const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const moduleRoot = path.resolve(__dirname, '..');
const view = fs.readFileSync(path.join(moduleRoot, 'views/precios.php'), 'utf8');
const manifest = JSON.parse(fs.readFileSync(path.join(moduleRoot, 'manifest.json'), 'utf8'));

function assertContract(condition, message) {
  assert.ok(condition, message);
  process.stdout.write(`[PASS] ${message}\n`);
}

const fields = {
  q: "ui_field_classes('text', 'sm', 'auto')",
  municipio: "ui_field_classes('text', 'sm')",
  fiabilidad: "ui_field_classes('select', 'sm')",
  fuente_nombre: "ui_field_classes('text', 'sm')",
  fichero: "ui_field_classes('file', 'sm')"
};
for (const [name, primitive] of Object.entries(fields)) {
  const start = view.indexOf(`name="${name}"`);
  assertContract(start >= 0, `${name} conserva su control y name.`);
  assertContract(view.slice(start, start + 500).includes(primitive), `${name} adopta CoreField con tipo/ancho adecuados.`);
}
assertContract(view.includes("ui_field_classes('choice', 'sm')") && view.includes('data-gob-check-all'), 'El selector general conserva data-gob-check-all y adopta CoreField choice.');
assertContract(view.includes('class="gob-row-check <?= htmlspecialchars(ui_field_classes(\'choice\', \'sm\'), ENT_QUOTES) ?>"'), 'La selección de filas conserva .gob-row-check y adopta choice.');
assertContract(view.includes('accept=".csv,.txt"') && view.includes('type="file" name="fichero"'), 'La carga sigue limitada a CSV/TXT y usa el mismo campo multipart.');
assertContract(view.includes("ui_field_classes('textarea', 'sm', 'block', 'mono')") && view.includes('name="datos" rows="8"'), 'El pegado conserva textarea monoespaciado y su nombre de payload.');
assertContract((view.match(/ui_field_classes\(/g) || []).length === 11, 'Los siete controles auditados y los campos ya compatibles declaran CoreField directamente.');

assertContract(view.includes('hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"'), 'Los filtros mantienen su disparador y debounce.');
assertContract(view.includes('hx-get="router.php?view=gobm_precios"') && view.includes('hx-target="#gobm-pre-region"') && view.includes('hx-swap="outerHTML"'), 'Los filtros conservan URL, target y swap HTMX.');
assertContract(view.includes('hx-post="router.php?view=gobm_precios&action=gobm_precio_import"') && view.includes('hx-encoding="multipart/form-data"'), 'La importación conserva su action POST y enctype HTMX.');
const importAction = manifest.actions.find((action) => action.id === 'gobm_precio_import');
assertContract(!!importAction && importAction.file === 'gobm_precio_import.php' && importAction.permission === 'gobm_precios.crear' && importAction.methods.includes('POST'), 'La importación conserva action y permiso del manifest.');

process.stdout.write('OK: precios adopta CoreField en controles de lista/importación y conserva filtros, CSV y payloads.\n');
