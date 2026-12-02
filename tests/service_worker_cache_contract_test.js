const fs = require('fs');

const source = fs.readFileSync('service-worker.js', 'utf8');

function assert(condition, message) {
    if (!condition) throw new Error(message);
}

assert(source.includes(".searchParams.get('build')"), 'La caché estática debe reconocer la revisión de despliegue.');
assert(source.includes('pathname.startsWith(ASSET_PATH)'), 'El cache-first debe quedar limitado a recursos estáticos del scope.');
assert(source.includes("pathname.endsWith('.php')"), 'Los endpoints PHP dinámicos deben excluirse explícitamente.');
assert(!source.includes('caches.open(DYNAMIC_CACHE).then((cache) => cache.put(req, copy))'), 'El worker no debe persistir respuestas dinámicas arbitrarias.');

console.log('service_worker_cache_contract_test: OK');
