const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const moduleRoot = path.resolve(__dirname, '..');
const view = fs.readFileSync(path.join(moduleRoot, 'views/estudio_detalle.php'), 'utf8');
const manifest = JSON.parse(fs.readFileSync(path.join(moduleRoot, 'manifest.json'), 'utf8'));
const stateSelect = view.match(/<select onchange="gobmDet\.estado\([\s\S]*?<\/select>/);
assert.ok(stateSelect, 'Se encuentra el selector real de estado del estudio.');
assert.ok(stateSelect[0].includes("ui_field_classes('select', 'sm')"), 'El selector consume CoreField select compacto.');
assert.ok(stateSelect[0].includes('gobmDet.estado(<?= $id ?>, this.value)'), 'El cambio sigue enviando id y valor actuales al handler.');
assert.ok(stateSelect[0].includes("(string)$e['estado'] === $k ? 'selected' : ''"), 'El estado actual sigue seleccionado en el render.');

const handler = view.match(/estado: function \(id, estado\) \{([\s\S]*?)\n    \},/);
assert.ok(handler && handler[1].includes("gobm_est_estado_detalle") && handler[1].includes('{ id: id, estado: estado }'), 'El handler conserva action y campos del POST.');
const action = manifest.actions.find((candidate) => candidate.id === 'gobm_est_estado_detalle');
assert.ok(action && action.file === 'gobm_est_estado.php' && action.permission === 'gobm_estudio_detalle.editar' && action.methods.includes('POST'), 'La action mantiene el contrato del manifest.');

process.stdout.write('OK: el estado del estudio usa CoreField y conserva el onchange, valor y action POST.\n');
