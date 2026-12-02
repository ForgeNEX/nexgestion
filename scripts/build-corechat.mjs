import { build } from 'esbuild';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const rootDir = path.resolve(__dirname, '..');

await build({
  entryPoints: [path.join(rootDir, 'assets/js/src/corechat-editor.js')],
  bundle: true,
  format: 'iife',
  target: ['es2019'],
  outfile: path.join(rootDir, 'assets/js/corechat-editor.bundle.js'),
  logLevel: 'info',
});
