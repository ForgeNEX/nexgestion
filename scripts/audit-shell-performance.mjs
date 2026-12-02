import fs from 'node:fs';
import path from 'node:path';
import process from 'node:process';
import zlib from 'node:zlib';
import { fileURLToPath } from 'node:url';

const scriptDir = path.dirname(fileURLToPath(import.meta.url));
const projectRoot = path.resolve(scriptDir, '..');
const adminPath = path.join(projectRoot, 'admin.php');
const source = fs.readFileSync(adminPath, 'utf8');
const allowedBlockingScripts = new Set([
    'assets/vendor/htmx/htmx.min.js',
    'assets/vendor/htmx/sse.js',
]);

function byteSizes(relativePath) {
    const absolutePath = path.join(projectRoot, relativePath.split('?')[0]);
    if (!fs.existsSync(absolutePath) || !fs.statSync(absolutePath).isFile()) {
        return null;
    }
    const contents = fs.readFileSync(absolutePath);
    return {
        raw: contents.length,
        gzip: zlib.gzipSync(contents).length,
        brotli: zlib.brotliCompressSync(contents).length,
    };
}

export function collectShellMetrics() {
    const assets = [];
    const seen = new Set();
    const assetPattern = /\$asset_url\('([^']+)'\)/g;
    let match;
    while ((match = assetPattern.exec(source)) !== null) {
        const relativePath = match[1].split('?')[0];
        if (seen.has(relativePath)) continue;
        seen.add(relativePath);
        const sizes = byteSizes(relativePath);
        if (sizes) assets.push({ path: relativePath, ...sizes });
    }

    const scripts = [];
    const scriptPattern = /<script\b([^>]*)src="<\?php echo s\(\$asset_url\('([^']+)'\)\); \?>"([^>]*)><\/script>/g;
    while ((match = scriptPattern.exec(source)) !== null) {
        const relativePath = match[2].split('?')[0];
        const attributes = `${match[1]} ${match[3]}`;
        const mode = /\basync\b/.test(attributes)
            ? 'async'
            : (/\bdefer\b/.test(attributes) ? 'defer' : 'blocking');
        scripts.push({ path: relativePath, mode, ...(byteSizes(relativePath) || {}) });
    }

    const totals = assets.reduce((result, asset) => {
        result.raw += asset.raw;
        result.gzip += asset.gzip;
        result.brotli += asset.brotli;
        return result;
    }, { raw: 0, gzip: 0, brotli: 0 });
    const blockingScripts = scripts.filter((script) => script.mode === 'blocking');
    const blockingTotals = blockingScripts.reduce((result, script) => {
        result.raw += script.raw || 0;
        result.gzip += script.gzip || 0;
        result.brotli += script.brotli || 0;
        return result;
    }, { raw: 0, gzip: 0, brotli: 0 });

    return {
        generatedAt: new Date().toISOString(),
        shell: { assetCount: assets.length, ...totals },
        parsingBlockingJs: { count: blockingScripts.length, ...blockingTotals },
        blockingScripts,
        largestAssets: assets.sort((left, right) => right.raw - left.raw).slice(0, 12),
    };
}

export function validateShellMetrics(metrics) {
    const errors = [];
    const unexpected = metrics.blockingScripts.filter((script) => !allowedBlockingScripts.has(script.path));
    if (unexpected.length > 0) {
        errors.push(`JavaScript inesperado bloqueando el parser: ${unexpected.map((script) => script.path).join(', ')}`);
    }
    if (metrics.parsingBlockingJs.raw > 64 * 1024) {
        errors.push(`El JavaScript bloqueante supera 64 KiB (${metrics.parsingBlockingJs.raw} bytes).`);
    }
    return errors;
}

function formatKiB(bytes) {
    return `${(bytes / 1024).toFixed(1)} KiB`;
}

function printHuman(metrics) {
    console.log(`Shell: ${metrics.shell.assetCount} assets literales, ${formatKiB(metrics.shell.raw)} raw, ${formatKiB(metrics.shell.gzip)} gzip.`);
    console.log(`JS bloqueante: ${metrics.parsingBlockingJs.count} archivos, ${formatKiB(metrics.parsingBlockingJs.raw)} raw, ${formatKiB(metrics.parsingBlockingJs.gzip)} gzip.`);
    for (const asset of metrics.largestAssets) {
        console.log(`- ${asset.path}: ${formatKiB(asset.raw)} raw / ${formatKiB(asset.gzip)} gzip`);
    }
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const metrics = collectShellMetrics();
    if (process.argv.includes('--json')) {
        console.log(JSON.stringify(metrics, null, 2));
    } else {
        printHuman(metrics);
    }
    if (process.argv.includes('--check')) {
        const errors = validateShellMetrics(metrics);
        if (errors.length > 0) {
            for (const error of errors) console.error(`ERROR: ${error}`);
            process.exitCode = 1;
        }
    }
}
