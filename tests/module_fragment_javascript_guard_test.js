/**
 * Trinquete: el JavaScript y las expresiones Alpine que publica un modulo
 * tienen que COMPILAR.
 *
 * Dos averias reales de esta sesion, ninguna detectable leyendo el codigo:
 *
 *  - modules/proveedores: un comentario partido en dos dejo su cola suelta en
 *    medio del script -« del layout (const duplicado → SyntaxError). Con»- y
 *    el IIFE entero moria con «Unexpected identifier 'layout'». La barra de
 *    herramientas llevaba tiempo muerta y nadie lo veia, porque `php -l` da el
 *    fichero por bueno: el error esta en el JavaScript que emite, no en PHP.
 *  - admin.php: unas comillas dobles dentro de un comentario alojado en el
 *    atributo `x-data="{ … }"` cerraban el atributo. Alpine recibia un trozo
 *    suelto y el lateral del CRM se quedaba sin su componente.
 *
 * El unico juez de las dos es un parser de JavaScript. Este guarda lo aplica a
 * modules/, imitando como compila Alpine cada tipo de atributo:
 *  - `x-data` y los enlaces `:attr` son EXPRESIONES;
 *  - un manejador `@evento`, `x-init` y `x-effect` son CUERPOS DE FUNCION
 *    ASINCRONA -Alpine usa AsyncFunction, asi que `await` es legal ahi-.
 *
 * El marcado se obtiene con el lexer de PHP (tests/fixtures/extract_inline_markup.php),
 * no con una expresion regular: un `<script>` escrito dentro de una cadena PHP
 * no es marcado y parsearlo daria falsos positivos. Lo que emite un heredoc
 * queda fuera de esta version.
 *
 * Es un trinquete: no exige limpiarlo todo hoy, exige que no crezca. Lo que se
 * arregle debe ademas salir de la lista.
 */

const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');

const base = path.resolve(__dirname, '..');
let failures = 0;
const assert = (ok, message) => {
  if (!ok) { failures++; console.log(`[FAIL] ${message}`); return; }
  console.log(`[PASS] ${message}`);
};

/**
 * Deuda declarada. Hoy esta VACIA: los 46 modulos instalados publican
 * JavaScript y expresiones Alpine que compilan. Si alguna vez hay que tolerar
 * un fichero, se anota aqui con su motivo, y al limpiarlo se borra de aqui.
 */
const PENDIENTES = [];

const collect = (dir, out) => {
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    if (entry.name === 'node_modules' || entry.name === 'vendor' || entry.name === '.git') continue;
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) { collect(full, out); continue; }
    if (/\.php$/i.test(entry.name)) out.push(full);
  }
  return out;
};

const SENTINEL = '__PHP__';
const SCRIPT = /<script\b(?![^>]*\bsrc=)[^>]*>([\s\S]*?)<\/script>/gi;
const ATTR = /(?:^|\s)((?:x-(?:data|init|show|if|text|html|model|effect)|@[\w.:-]+|:[\w.:-]+)\s*=\s*)"([^"]*)"/g;
const AsyncFunction = Object.getPrototypeOf(async function () {}).constructor;

const decode = (value) => value
  .replace(/&quot;/g, '"').replace(/&#0?39;/g, "'").replace(/&apos;/g, "'")
  .replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&nbsp;/g, ' ')
  .replace(/&#(\d+);/g, (_, d) => String.fromCharCode(Number(d)))
  .replace(/&amp;/g, '&');

const isExpression = (name) => name.startsWith('x-data')
  || name.startsWith(':')
  || /^x-(show|if|text|html|model)\b/.test(name);

const lineAt = (source, index) => source.slice(0, index).split('\n').length;

const files = collect(path.join(base, 'modules'), []);
const masked = {};
for (let i = 0; i < files.length; i += 120) {
  const batch = files.slice(i, i + 120);
  const raw = execFileSync('php', [path.join(base, 'tests', 'fixtures', 'extract_inline_markup.php'), ...batch], {
    encoding: 'utf8', maxBuffer: 256 * 1024 * 1024,
  });
  Object.assign(masked, JSON.parse(raw));
}

let scriptsSeen = 0;
let attrsSeen = 0;
const broken = new Map();
const note = (file, detail) => {
  const rel = file.replace(base + '/', '');
  if (!broken.has(rel)) broken.set(rel, []);
  broken.get(rel).push(detail);
};

for (const [file, source] of Object.entries(masked)) {
  // Rangos de <script> para no confundir un comentario JS que hable de
  // `x-data="…"` con un atributo de verdad.
  const scriptRanges = [];
  SCRIPT.lastIndex = 0;
  let match;
  while ((match = SCRIPT.exec(source)) !== null) {
    scriptRanges.push([match.index, match.index + match[0].length]);
    const body = match[1];
    if (body.includes(SENTINEL) || body.trim() === '') continue;
    scriptsSeen++;
    try { new Function(body); }
    catch (error) { note(file, `script L${lineAt(source, match.index)}: ${error.message}`); }
  }

  ATTR.lastIndex = 0;
  while ((match = ATTR.exec(source)) !== null) {
    const start = match.index;
    if (scriptRanges.some(([a, b]) => start >= a && start < b)) continue;
    const name = match[1].trim().replace(/\s*=$/, '');
    if (match[2].includes(SENTINEL) || match[2].trim() === '') continue;
    const expression = decode(match[2]);
    attrsSeen++;
    try {
      if (isExpression(name)) { new AsyncFunction(`return (${expression})`); }
      else { new AsyncFunction(expression); }
    } catch (error) {
      note(file, `${name} L${lineAt(source, start)}: ${error.message}`);
    }
  }
}

assert(scriptsSeen > 300 && attrsSeen > 2000,
  `Se revisa marcado real de módulos: ${scriptsSeen} scripts y ${attrsSeen} expresiones Alpine.`);

const offenders = Array.from(broken.keys()).sort();
const expected = PENDIENTES.slice().sort();
const nuevos = offenders.filter((f) => !expected.includes(f));
const resueltos = expected.filter((f) => !offenders.includes(f));

assert(nuevos.length === 0,
  'Ningún módulo NUEVO publica JavaScript o expresiones Alpine que no compilen.'
  + (nuevos.length === 0 ? '' : '\n        ' + nuevos.map((f) => `${f}\n          - ` + broken.get(f).join('\n          - ')).join('\n        ')));
assert(resueltos.length === 0,
  'La lista de pendientes está al día: lo que ya compila, sale de ella.'
  + (resueltos.length === 0 ? '' : ' Ya limpios, bórralos del test: ' + resueltos.join(', ')));

console.log(`\nFailures: ${failures}`);
process.exit(failures > 0 ? 1 : 0);
