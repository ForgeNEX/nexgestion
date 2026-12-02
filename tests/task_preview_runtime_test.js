const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { JSDOM } = require('jsdom');

const view = fs.readFileSync(path.join(__dirname, '..', 'views', 'tareas.php'), 'utf8');

const basicQueryStart = view.indexOf("if (!function_exists('tareas_view_fetch_basic_tasks'))");
const basicQueryEnd = view.indexOf("if (!function_exists('tareas_view_fetch_minimal_tasks'))", basicQueryStart);
assert.notEqual(basicQueryStart, -1, 'Debe existir la consulta rápida de Tareas.');
assert.notEqual(basicQueryEnd, -1, 'Debe poder aislarse la consulta rápida de Tareas.');

const basicQuery = view.slice(basicQueryStart, basicQueryEnd);
assert.match(
    basicQuery,
    /LEFT JOIN users creator_user ON creator_user\.id = t\.created_by_user_id/,
    'La consulta rápida debe resolver el usuario creador.',
);
assert.match(
    basicQuery,
    /creator_user\.name AS creator_name/,
    'La vista previa debe recibir el nombre del creador.',
);

const helperStart = view.indexOf('const taskDescriptionText = (rawValue) => {');
const helperEnd = view.indexOf('    const getStatusLabel =', helperStart);
assert.notEqual(helperStart, -1, 'Debe existir el proyector de descripción de Tareas.');
assert.notEqual(helperEnd, -1, 'Debe poder aislarse el proyector de descripción.');

const dom = new JSDOM('<!doctype html><body></body>');
const context = vm.createContext({ document: dom.window.document });
vm.runInContext(`${view.slice(helperStart, helperEnd)}\nthis.projectDescription = taskDescriptionText;`, context);
const projectDescription = context.projectDescription;

assert.equal(
    projectDescription('<p>Comprobar que el <strong>software</strong> funciona.</p>'),
    'Comprobar que el software funciona.',
    'El HTML producido por el editor debe mostrarse como texto legible.',
);
assert.equal(
    projectDescription('<ul><li>Primero</li><li>Segundo</li></ul>'),
    'Primero\nSegundo',
    'Los bloques del editor deben conservar separación visual.',
);
assert.equal(
    projectDescription('<p>Visible</p><script>alert(1)</script>'),
    'Visible',
    'El contenido no visible o ejecutable no debe filtrarse a la vista previa.',
);
assert.match(
    view,
    /const descriptionText = taskDescriptionText\(description\);/,
    'La vista previa debe usar el proyector de descripción.',
);
assert.match(
    view,
    /viewFields\.description\.textContent = descriptionText \|\| 'Sin descripción\.'/,
    'La salida debe insertarse como texto y no como HTML ejecutable.',
);

console.log('[PASS] La vista previa de Tareas proyecta EditorJS y recupera el creador.');
