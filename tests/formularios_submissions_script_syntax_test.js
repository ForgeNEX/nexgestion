const fs = require('fs');
const path = require('path');
const vm = require('vm');

const source = fs.readFileSync(
  path.join(__dirname, '..', 'views', 'formularios', 'submissions.php'),
  'utf8'
);
const marker = '<script>\nfunction parseFormulariosSubmissionJson';
const start = source.indexOf(marker);
const end = source.lastIndexOf('</script>');

if (start < 0 || end <= start) {
  throw new Error('No se localizó el script principal de Formularios recibidos.');
}

const script = source.slice(start + '<script>'.length, end);
if (/<\?(?:php|=)?/i.test(script)) {
  throw new Error('El script de Formularios no puede contener islas PHP: los datos deben llegar serializados.');
}

new vm.Script(script, { filename: 'views/formularios/submissions.php' });

if (!source.includes('formularios-submission-ui-json') || !source.includes('JSON_HEX_TAG')) {
  throw new Error('La configuración dinámica de Formularios debe serializarse de forma segura fuera del script ejecutable.');
}

console.log('formularios_submissions_script_syntax_test: OK');
