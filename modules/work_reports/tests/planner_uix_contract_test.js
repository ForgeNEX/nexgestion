const fs = require('fs');
const path = require('path');

const moduleRoot = path.resolve(__dirname, '..');
const view = fs.readFileSync(path.join(moduleRoot, 'views/planner.php'), 'utf8');
const manifest = JSON.parse(fs.readFileSync(path.join(moduleRoot, 'manifest.json'), 'utf8'));

function assert(condition, message) {
  if (!condition) throw new Error(message);
  process.stdout.write(`[PASS] ${message}\n`);
}

assert(manifest.views.some((item) => item.id === 'work_reports_planner' && item.file === 'planner.php'), 'El planner conserva su vista y registro del manifest.');
assert(manifest.views.find((item) => item.id === 'work_reports_planner').permissions.join(',') === 'ver_todos,crear', 'El planner conserva los permisos publicados.');
for (const contract of [
  'save_work_route_plan',
  'save_work_route_point',
  "fd.append('client_id', String(this.draft.client_id || ''))",
  "fd.append('assignee_user_id', String(this.draft.assignee_user_id || ''))",
  'plan_date=',
  'plan_id='
]) {
  assert(view.includes(contract), `Se conserva el contrato funcional ${contract}.`);
}

assert(view.includes("ui_field_classes('choice')"), 'Las casillas del equipo y formularios pasan por CoreField choice.');
assert(view.includes("ui_field_classes('textarea')"), 'Las notas usan CoreField textarea.');
assert(view.includes("ui_button_classes('danger', 'sm', true)"), 'Eliminar parada usa CoreButton danger icon-only.');
assert(view.includes("ui_button_classes('secondary', 'md')"), 'El toggle de columnas usa CoreButton secondary.');
assert(view.includes("ui_badge_classes('neutral', 'soft', 'xs', true)"), 'Las etiquetas/counters de formularios usan CoreBadge neutral.');

for (const id of [
  'work-route-plan-select',
  'work-route-task-template',
  'work-route-client-select',
  'work-route-priority-select',
  'work-route-point-template'
]) {
  const tag = view.match(new RegExp(`<select\\b(?=[^>]*\\bid="${id}")[^>]*>`));
  assert(tag && /\bdata-core-select\b/.test(tag[0]), `${id} declara CoreSelect con id estable.`);
  assert(/\bname="[^"]+"/.test(tag[0]), `${id} conserva un nombre serializable.`);
}
assert(view.includes('data-core-select-search="true" data-core-select-options-count="<?= count($clients) + 1 ?>"'), 'El catálogo grande de clientes fuerza búsqueda PineUI.');
assert(view.includes('data-core-select-engine="native"'), 'Los catálogos estáticos pequeños pueden fijar el motor nativo.');

for (const [model, expression] of [['draft.assignee_user_id', 'availableAssignees()'], ['draft.marker_icon', 'markerIcons']]) {
  const selectStart = view.indexOf(`<select x-model="${model}"`);
  const selectEnd = view.indexOf('</select>', selectStart);
  const dynamicSelect = selectStart >= 0 && selectEnd >= 0 ? view.slice(selectStart, selectEnd + '</select>'.length) : '';
  assert(dynamicSelect.includes(expression) && !/\bdata-core-select\b/.test(dynamicSelect), `${expression} mantiene el select nativo porque Alpine genera sus opciones dinámicamente.`);
  assert(/ui_field_classes\('select'/.test(dynamicSelect), `${expression} conserva la primitive visual del select.`);
}

assert(view.includes('pointStatusAccent(point.status)'), 'El acento del estado de parada se expresa con tokens semánticos CoreStates.');
assert(!view.includes('pointStatusTone(status)'), 'Se retiró la paleta Tailwind local del estado de parada.');
assert(!view.includes('border-sky-200 bg-sky-50 text-sky-700'), 'No queda la paleta física del estado en el planner.');

process.stdout.write('OK: planner UIX usa contratos oficiales y conserva rutas, permisos y payloads.\n');
