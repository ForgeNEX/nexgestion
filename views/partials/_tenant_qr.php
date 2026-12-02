<?php

use App\Mobile\TenantQrConfig;
use App\Mobile\AppReleaseManifest;

$tenantQrId = isset($tenantQrId) && is_string($tenantQrId) && $tenantQrId !== '' ? $tenantQrId : 'tenant-qr';
$tenantQrMode = isset($tenantQrMode) && $tenantQrMode === 'inline' ? 'inline' : 'dialog';

try {
    $tenantQrConfig = TenantQrConfig::forCurrentTenant($pdo);
    $tenantQrPayload = TenantQrConfig::encode($tenantQrConfig);
    $tenantQrUrl = (string) $tenantQrConfig['tenant_url'];
} catch (Throwable) {
    $tenantQrConfig = null;
    $tenantQrPayload = '';
    $tenantQrUrl = '';
}

if ($tenantQrConfig === null) {
    return;
}

$tenantQrCanvasId = $tenantQrId . '-canvas';
$tenantQrDialogId = $tenantQrId . '-dialog';
$tenantQrCopyId = $tenantQrId . '-copy';
$tenantQrPayloadAttribute = s($tenantQrPayload);
$windowsRelease = AppReleaseManifest::currentWindowsRelease();
$windowsDownloadUrl = is_array($windowsRelease) ? (string) ($windowsRelease['download_url'] ?? '') : '';
$windowsVersion = is_array($windowsRelease) ? (string) ($windowsRelease['version'] ?? '') : '';
$macosRelease = AppReleaseManifest::currentMacosRelease();
$macosDownloadUrl = is_array($macosRelease) ? (string) ($macosRelease['download_url'] ?? '') : '';
$macosVersion = is_array($macosRelease) ? (string) ($macosRelease['version'] ?? '') : '';
$androidRelease = AppReleaseManifest::currentAndroidRelease();
$androidStoreUrl = is_array($androidRelease) ? (string) ($androidRelease['store_url'] ?? '') : '';
$androidVersion = is_array($androidRelease) ? (string) ($androidRelease['version'] ?? '') : '';
?>
<?php if ($tenantQrMode === 'inline'): ?>
    <section class="rounded-2xl border border-secondary/10 bg-surface p-5 md:p-6" data-tenant-qr-root="<?php echo s($tenantQrId); ?>" data-tenant-qr-payload="<?php echo $tenantQrPayloadAttribute; ?>">
        <div class="grid gap-6 md:grid-cols-[minmax(0,1fr)_220px] md:items-center">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-secondary">Conexión rápida</p>
                <h2 class="mt-1 text-xl font-bold text-primary">Configura NEXGestion CRM con QR</h2>
                <ol class="mt-4 space-y-3 text-sm text-secondary">
                    <li class="flex gap-3"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-500/10 text-xs font-bold text-blue-600">1</span><span>Abre NEXGestion CRM y toca <strong class="text-primary">Escanear código QR</strong> al añadir un tenant.</span></li>
                    <li class="flex gap-3"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-500/10 text-xs font-bold text-blue-600">2</span><span>Escanea este código y continúa con tu correo y contraseña habituales.</span></li>
                </ol>
                <label class="mt-5 block text-xs font-semibold uppercase tracking-wide text-secondary" for="<?php echo s($tenantQrId); ?>-url">URL del tenant (alternativa manual)</label>
                <div class="mt-2 flex gap-2">
                    <input id="<?php echo s($tenantQrId); ?>-url" type="text" readonly value="<?php echo s($tenantQrUrl); ?>" class="min-w-0 flex-1 text-xs <?php echo ui_field_classes('text', 'md', 'auto', 'mono'); ?>">
                    <button id="<?php echo s($tenantQrCopyId); ?>" type="button" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Copiar</button>
                </div>
            </div>
            <div class="justify-self-center rounded-xl border border-secondary/10 bg-white p-3 shadow-xs">
                <canvas id="<?php echo s($tenantQrCanvasId); ?>" width="196" height="196" aria-label="Código QR de configuración del tenant"></canvas>
            </div>
        </div>
    </section>
<?php else: ?>
    <div class="mt-4" data-tenant-qr-root="<?php echo s($tenantQrId); ?>" data-tenant-qr-payload="<?php echo $tenantQrPayloadAttribute; ?>">
        <button type="button" data-tenant-qr-open="<?php echo s($tenantQrDialogId); ?>" class="<?php echo ui_button_classes('secondary', 'md'); ?> w-full">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="3" width="7" height="7" rx="1"></rect><rect x="3" y="14" width="7" height="7" rx="1"></rect><path d="M14 14h3v3h-3zM20 14v7h-3M14 20h3"></path></svg>
            Iniciar con QR
        </button>
        <dialog id="<?php echo s($tenantQrDialogId); ?>" class="w-[min(92vw,430px)] rounded-2xl border border-slate-200 bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-slate-950/45">
            <div class="p-6">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">NEXGestion CRM</p>
                        <h2 class="mt-1 text-xl font-black">Configura tu tenant</h2>
                    </div>
                    <button type="button" data-tenant-qr-close="<?php echo s($tenantQrDialogId); ?>" class="rounded-lg p-2 text-slate-500 hover:bg-slate-100" aria-label="Cerrar">✕</button>
                </div>
                <p class="mt-3 text-sm leading-relaxed text-slate-600">Escanea el código desde la app. Después inicia sesión con tu correo y contraseña; este QR no contiene credenciales.</p>
                <div class="mt-5 flex justify-center">
                    <div class="inline-flex rounded-xl border border-slate-200 bg-white p-3 shadow-xs">
                        <canvas id="<?php echo s($tenantQrCanvasId); ?>" width="220" height="220" aria-label="Código QR de configuración del tenant"></canvas>
                    </div>
                </div>
                <label class="mt-5 block text-xs font-semibold uppercase tracking-wide text-slate-500" for="<?php echo s($tenantQrId); ?>-url">O introduce la URL manualmente</label>
                <div class="mt-2 flex gap-2">
                    <input id="<?php echo s($tenantQrId); ?>-url" type="text" readonly value="<?php echo s($tenantQrUrl); ?>" class="min-w-0 flex-1 text-xs <?php echo ui_field_classes('text', 'md', 'auto', 'mono'); ?>">
                    <button id="<?php echo s($tenantQrCopyId); ?>" type="button" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Copiar</button>
                </div>
                <div class="mt-5 grid grid-cols-1 gap-2 sm:grid-cols-3">
                    <?php if ($androidStoreUrl !== ''): ?>
                        <a href="<?php echo s($androidStoreUrl); ?>" target="_blank" rel="noopener noreferrer" class="inline-flex items-center justify-center gap-2 rounded-lg bg-slate-950 px-4 py-3 text-sm font-semibold text-white hover:bg-slate-800">
                            <span aria-hidden="true">▶</span> Google Play<?php echo $androidVersion !== '' ? ' · v' . s($androidVersion) : ''; ?>
                        </a>
                    <?php endif; ?>
                    <?php if ($windowsDownloadUrl !== ''): ?>
                        <a href="<?php echo s($windowsDownloadUrl); ?>" target="_blank" rel="noopener noreferrer" class="<?php echo ui_button_classes('secondary', 'md'); ?>">
                            <span aria-hidden="true">⊞</span> App para Windows<?php echo $windowsVersion !== '' ? ' · v' . s($windowsVersion) : ''; ?>
                        </a>
                    <?php endif; ?>
                    <?php if ($macosDownloadUrl !== ''): ?>
                        <a href="<?php echo s($macosDownloadUrl); ?>" target="_blank" rel="noopener noreferrer" class="<?php echo ui_button_classes('secondary', 'md'); ?>">
                            <span aria-hidden="true">⌘</span> App para macOS<?php echo $macosVersion !== '' ? ' · v' . s($macosVersion) : ''; ?>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </dialog>
    </div>
<?php endif; ?>
<script>
(() => {
    const root = document.querySelector('[data-tenant-qr-root="<?php echo s($tenantQrId); ?>"]');
    if (!root || root.dataset.tenantQrMounted === '1') return;
    root.dataset.tenantQrMounted = '1';
    const payload = root.dataset.tenantQrPayload || '';
    const canvas = document.getElementById('<?php echo s($tenantQrCanvasId); ?>');
    const copyButton = document.getElementById('<?php echo s($tenantQrCopyId); ?>');
    const urlInput = document.getElementById('<?php echo s($tenantQrId); ?>-url');
    const render = () => window.CoreQr && typeof window.CoreQr.renderToCanvas === 'function'
        ? window.CoreQr.renderToCanvas(canvas, payload, { width: <?php echo $tenantQrMode === 'inline' ? '196' : '220'; ?>, margin: 1 }).catch(() => {})
        : Promise.resolve();
    const loadRuntime = () => {
        if (window.CoreQr && typeof window.CoreQr.renderToCanvas === 'function') return render();
        const src = '<?php echo s(app_path('assets/js/core-qr.bundle.js')); ?>';
        const expectedSrc = new URL(src, document.baseURI).href;
        const existing = Array.from(document.scripts).find((item) => item.src === expectedSrc);
        if (existing) { existing.addEventListener('load', render, { once: true }); return; }
        const script = document.createElement('script');
        script.src = src;
        script.defer = true;
        script.addEventListener('load', render, { once: true });
        document.head.appendChild(script);
    };
    loadRuntime();
    root.querySelector('[data-tenant-qr-open]')?.addEventListener('click', (event) => {
        const dialog = document.getElementById(event.currentTarget.dataset.tenantQrOpen);
        if (dialog && typeof dialog.showModal === 'function') dialog.showModal();
        render();
    });
    root.querySelector('[data-tenant-qr-close]')?.addEventListener('click', (event) => document.getElementById(event.currentTarget.dataset.tenantQrClose)?.close());
    copyButton?.addEventListener('click', async () => {
        if (!urlInput) return;
        try { await navigator.clipboard.writeText(urlInput.value); copyButton.textContent = 'Copiado'; } catch (_) { urlInput.select(); document.execCommand('copy'); copyButton.textContent = 'Copiado'; }
        window.setTimeout(() => { copyButton.textContent = 'Copiar'; }, 1600);
    });
})();
</script>
