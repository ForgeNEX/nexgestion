/**
 * Toda expresion Alpine del shell tiene que PARSEAR como JavaScript.
 *
 * Origen (2026-09, lote "panel del CRM base"): un comentario con comillas
 * dobles dentro del atributo `x-data="{ … }"` de #sidebar-clickup-shell. La
 * primera comilla del comentario CERRABA el atributo, el resto del objeto se
 * quedaba fuera y Alpine intentaba compilar un trozo suelto:
 *
 *     Uncaught SyntaxError: Unexpected token ')'
 *
 * El componente del shell no montaba, asi que `sidebarExpanded`,
 * `toggleSidebarExpanded()` y `setSidebarGroup()` desaparecian: el lateral se
 * contraia solo y el area del CRM dejaba de responder al clic. PHP no se
 * entera (el fichero es valido), y una guarda que compara cadenas tampoco: el
 * unico juez es un parser de JavaScript.
 *
 * Se saltan los valores con isla PHP (`<?`): ahi el atributo no es JS literal
 * hasta que el servidor lo resuelve, y ese caso ya lo cubren los contratos de
 * render.
 */

const fs = require('fs');
const path = require('path');

const base = path.resolve(__dirname, '..');
let failures = 0;
const assert = (ok, message) => {
  if (!ok) { failures++; console.log(`[FAIL] ${message}`); return; }
  console.log(`[PASS] ${message}`);
};

// Atributos cuyo valor Alpine compila como expresion.
const ALPINE_ATTR = /(?:^|\s)((?:x-(?:data|init|show|if|text|html|model|effect|id|ref)|@[\w.:-]+|:[\w.:-]+)\s*=\s*)"([^"]*)"/g;

// Alpine compila cada atributo de una forma distinta y la guarda tiene que
// imitarla, o marca en rojo lo que es correcto:
//  - x-data y los enlaces `:attr` son EXPRESIONES (un objeto literal, un
//    ternario, un mapa de clases).
//  - un manejador `@evento` y x-init/x-effect son CUERPOS DE FUNCION: pueden
//    encadenar varias sentencias con `;`, y ahi `return (…)` daria un falso
//    positivo.
const isExpression = (name) => name.startsWith('x-data')
  || name.startsWith(':')
  || /^x-(show|if|text|html|model)\b/.test(name);
const wrap = (name, expr) => (isExpression(name) ? `return (${expr})` : expr);

const scan = (relativePath) => {
  const source = fs.readFileSync(path.join(base, relativePath), 'utf8');
  const broken = [];
  let seen = 0;
  let match;
  ALPINE_ATTR.lastIndex = 0;
  while ((match = ALPINE_ATTR.exec(source)) !== null) {
    const name = match[1].trim();
    const expr = match[2];
    if (expr.includes('<?') || expr.trim() === '') continue;
    seen++;
    try {
      // eslint-disable-next-line no-new-func
      new Function(wrap(name.replace(/\s*=$/, ''), expr));
    } catch (error) {
      const line = source.slice(0, match.index).split('\n').length;
      broken.push(`${relativePath}:${line} ${name} -- ${error.message}`);
    }
  }
  return { seen, broken };
};

const FILES = [
  'admin.php',
  'views/sidebar_clickup.php',
  'views/partials/sidebar_clickup_rail.php',
  'views/partials/sidebar_clickup_panel.php',
];

let total = 0;
const allBroken = [];
FILES.forEach((file) => {
  const { seen, broken } = scan(file);
  total += seen;
  allBroken.push(...broken);
});
assert(total > 60, `Se revisan las expresiones Alpine del shell: ${total} encontradas.`);
assert(allBroken.length === 0, `Toda expresion Alpine del shell parsea como JavaScript.${allBroken.length ? '\n        ' + allBroken.join('\n        ') : ''}`);

// El x-data del shell es el que sostiene sidebarExpanded/setSidebarGroup: se
// comprueba aparte y por su contenido, no solo porque parsee.
const admin = fs.readFileSync(path.join(base, 'admin.php'), 'utf8');
const shellAt = admin.indexOf('id="sidebar-clickup-shell"');
const dataAt = admin.indexOf('x-data="', shellAt);
const endAt = admin.indexOf('"', dataAt + 8);
const shellExpr = shellAt >= 0 && dataAt >= 0 ? admin.slice(dataAt + 8, endAt) : '';
let shellData = null;
try {
  // eslint-disable-next-line no-new-func
  shellData = new Function(`return (${shellExpr})`)();
} catch (error) {
  shellData = null;
  console.log(`        ${error.message}`);
}
assert(shellData !== null, 'El x-data de #sidebar-clickup-shell compila entero.');
assert(
  shellData !== null
    && typeof shellData.setSidebarGroup === 'function'
    && typeof shellData.railGroups === 'function'
    && typeof shellData.resolvedSidebarGroup === 'function'
    && typeof shellData.isSidebarGroup === 'function',
  'El x-data del shell entrega el conmutador de areas completo.'
);

// DETECCION DE DANO: la misma comilla que rompio el shell tiene que verse.
const damaged = admin.slice(0, dataAt + 8)
  + shellExpr.replace('setSidebarGroup(id) {', 'setSidebarGroup(id) { // abre el "segundo sidebar"\n')
  + admin.slice(endAt);
const damagedAt = damaged.indexOf('x-data="', damaged.indexOf('id="sidebar-clickup-shell"'));
const damagedExpr = damaged.slice(damagedAt + 8, damaged.indexOf('"', damagedAt + 8));
let damagedParses = true;
try {
  // eslint-disable-next-line no-new-func
  new Function(`return (${damagedExpr})`);
} catch (error) {
  damagedParses = false;
}
assert(!damagedParses, 'DETECCION DE DANO: una comilla doble dentro del x-data del shell se ve.');

console.log(`\nFailures: ${failures}`);
process.exit(failures > 0 ? 1 : 0);
