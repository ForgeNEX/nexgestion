import { cp, mkdir } from 'node:fs/promises';
import { resolve } from 'node:path';

const root = resolve(import.meta.dirname, '..');
const source = resolve(root, 'node_modules/driver.js/dist');
const destination = resolve(root, 'assets/vendor/driverjs');

await mkdir(destination, { recursive: true });
await cp(resolve(source, 'driver.js.iife.js'), resolve(destination, 'driver.js'));
await cp(resolve(source, 'driver.css'), resolve(destination, 'driver.css'));
