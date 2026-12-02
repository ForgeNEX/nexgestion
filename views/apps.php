<?php

use App\Mobile\AppReleaseManifest;

$tenantQrId = 'apps-tenant-qr';
$tenantQrMode = 'inline';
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
<div class="mx-auto max-w-5xl p-6 pb-24">
    <div class="mb-8">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-secondary">Aplicaciones oficiales</p>
            <h1 class="mt-1 text-2xl font-display font-bold text-primary">Mis aplicaciones</h1>
            <p class="mt-2 text-sm text-secondary">Descarga las aplicaciones de escritorio y móvil disponibles para tu trabajo.</p>
        </div>
    </div>

    <div class="space-y-6">
        <section class="border border-secondary/10 border-l-4 border-l-blue-600 bg-surface p-6 shadow-xs" aria-labelledby="nexgestion-app-heading">
            <div class="flex flex-col gap-6 sm:flex-row sm:items-center">
                <img src="<?php echo s(app_path('assets/logo.png')); ?>" alt="NEXGestion CRM" class="h-16 w-16 shrink-0 rounded-md border border-secondary/10 bg-surface object-contain p-2">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.18em] text-secondary">CRM</p>
                    <h2 id="nexgestion-app-heading" class="mt-1 text-xl font-display font-bold text-primary">NEXGestion CRM</h2>
                    <p class="mt-1 text-sm text-secondary">Conecta el mismo tenant desde escritorio o Android sin volver a escribir la dirección.</p>
                </div>
            </div>
            <div class="mt-6 grid gap-3 md:grid-cols-3">
                <?php if ($windowsDownloadUrl !== ''): ?>
                    <a href="<?php echo s($windowsDownloadUrl); ?>" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg bg-blue-600 px-4 py-3 text-sm font-semibold text-white transition hover:bg-blue-700">
                        <i data-lucide="monitor" class="h-4 w-4" aria-hidden="true"></i>
                        Descargar Windows<?php echo $windowsVersion !== '' ? ' · v' . s($windowsVersion) : ''; ?>
                    </a>
                <?php else: ?>
                    <p class="text-sm text-secondary">La descarga de Windows no está disponible temporalmente.</p>
                <?php endif; ?>
                <?php if ($macosDownloadUrl !== ''): ?>
                    <a href="<?php echo s($macosDownloadUrl); ?>" target="_blank" rel="noopener noreferrer" class="<?php echo ui_button_classes('secondary', 'md'); ?>">
                        <i data-lucide="command" class="h-4 w-4" aria-hidden="true"></i>
                        Descargar macOS<?php echo $macosVersion !== '' ? ' · v' . s($macosVersion) : ''; ?>
                    </a>
                <?php else: ?>
                    <p class="text-sm text-secondary">La descarga de macOS no está disponible temporalmente.</p>
                <?php endif; ?>
                <?php if ($androidStoreUrl !== ''): ?>
                    <a href="<?php echo s($androidStoreUrl); ?>" target="_blank" rel="noopener noreferrer" class="<?php echo ui_button_classes('secondary', 'md'); ?>">
                        <i data-lucide="smartphone" class="h-4 w-4" aria-hidden="true"></i>
                        Descargar Android<?php echo $androidVersion !== '' ? ' · v' . s($androidVersion) : ''; ?>
                    </a>
                <?php else: ?>
                    <p class="text-sm text-secondary">La descarga de Android no está disponible temporalmente.</p>
                <?php endif; ?>
            </div>
        </section>

        <section class="border border-secondary/10 border-l-4 border-l-rose-600 bg-surface p-6 shadow-xs" aria-labelledby="hermes-agent-heading">
            <div class="flex flex-col gap-6 sm:flex-row sm:items-center">
                <img src="<?php echo s(app_path('assets/images/hermes-agent.png')); ?>" alt="Hermes Agent" class="h-16 w-16 shrink-0 rounded-md border border-secondary/10 bg-black object-contain">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.18em] text-secondary">Agentes de IA</p>
                    <h2 id="hermes-agent-heading" class="mt-1 text-xl font-display font-bold text-primary">Hermes Agent</h2>
                    <p class="mt-1 text-sm text-secondary">Aplicación de escritorio para trabajar con agentes de IA.</p>
                </div>
            </div>
            <div class="mt-6 grid gap-3 md:grid-cols-3">
                <a href="https://hermes-agent.nousresearch.com/#downloads" target="_blank" rel="noopener noreferrer" class="<?php echo ui_button_classes('secondary', 'md'); ?>">
                    <i data-lucide="monitor" class="h-4 w-4" aria-hidden="true"></i>
                    Descargar Windows
                </a>
                <a href="https://hermes-agent.nousresearch.com/#downloads" target="_blank" rel="noopener noreferrer" class="<?php echo ui_button_classes('secondary', 'md'); ?>">
                    <i data-lucide="terminal" class="h-4 w-4" aria-hidden="true"></i>
                    Descargar Linux
                </a>
                <a href="https://hermes-agent.nousresearch.com/#downloads" target="_blank" rel="noopener noreferrer" class="<?php echo ui_button_classes('secondary', 'md'); ?>">
                    <i data-lucide="command" class="h-4 w-4" aria-hidden="true"></i>
                    Descargar macOS
                </a>
            </div>
        </section>
    </div>

    <div class="mt-7">
        <?php include __DIR__ . '/partials/_tenant_qr.php'; ?>
    </div>
</div>
