const path = require('path');
const { execFileSync } = require('child_process');
const vm = require('vm');
const { JSDOM } = require('jsdom');

const root = path.resolve(__dirname, '..');
const fixture = path.join(root, 'tests', 'fixtures', 'formularios_submissions_table_render.php');
const html = execFileSync('php', [fixture, 'pdf'], { encoding: 'utf8', maxBuffer: 32 * 1024 * 1024 });
const document = new JSDOM(`<!doctype html><html><body>${html}</body></html>`).window.document;
const button = document.querySelector('button[onclick*="formulariosOpenStoredSubmissionPdf"]');

if (!button) {
    throw new Error('No se renderizó la acción de abrir PDF guardado.');
}

const handler = button.getAttribute('onclick') || '';
new vm.Script(`function submissionPdfAction() { ${handler}; }`, {
    filename: 'formularios-submissions-pdf-action',
});

if (!handler.includes('submission-41.pdf')) {
    throw new Error('La acción de PDF no conservó la URL guardada.');
}

console.log('formularios_submissions_pdf_action_test: OK');
