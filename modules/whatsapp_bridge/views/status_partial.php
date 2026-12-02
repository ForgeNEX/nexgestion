<?php
/** @var PDO $pdo */
$whatsStatus = require __DIR__ . '/../actions/whatsapp_status.php';
$available = (bool) ($whatsStatus['available'] ?? false);
$connected = (bool) ($whatsStatus['connected'] ?? false);
$connectionState = (string) ($whatsStatus['connection_state'] ?? 'unknown');
$qrBase64 = trim((string) ($whatsStatus['qr_base64'] ?? ''));
$qrSrc = $qrBase64 !== '' && str_starts_with($qrBase64, 'data:image')
    ? $qrBase64
    : ($qrBase64 !== '' ? ('data:image/png;base64,' . $qrBase64) : '');
$statusError = trim((string) ($whatsStatus['error'] ?? ''));
?>
<div id="wa-bridge-status" class="space-y-3">
    <div class="flex gap-2">
        <button
            type="button"
            hx-get="router.php?view=whatsapp_bridge&action=status_partial"
            hx-target="#wa-bridge-status"
            hx-swap="outerHTML"
            class="px-3 py-2 rounded-md border border-secondary/30 text-primary label-mono text-[10px] hover:text-tertiary"
        >Actualizar estado/QR</button>
        <button
            type="button"
            hx-post="router.php?view=whatsapp_bridge&action=forget_session"
            hx-target="#main-content"
            hx-swap="innerHTML"
            class="px-3 py-2 rounded-md border border-red-500/30 text-red-700 label-mono text-[10px] hover:bg-red-500/10"
        >Desconectar y olvidar sesión</button>
    </div>

    <?php if ($available): ?>
        <div class="rounded-md border border-secondary/20 bg-neutral/40 p-3">
            <p class="label-mono text-[10px] text-secondary">
                Estado: <strong class="text-primary"><?php echo s($connectionState); ?></strong>
                <?php if ($connected): ?>
                    <span class="ml-2 text-emerald-700">Conectado</span>
                <?php else: ?>
                    <span class="ml-2 text-amber-700">Pendiente de escaneo</span>
                <?php endif; ?>
            </p>
            <?php if ($statusError !== ''): ?>
                <p class="label-mono text-[10px] text-red-700 mt-2"><?php echo s($statusError); ?></p>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="rounded-md border border-red-500/30 bg-red-500/10 p-3">
            <p class="label-mono text-[10px] text-red-700"><?php echo s($statusError !== '' ? $statusError : 'No se pudo contactar con WServer.'); ?></p>
        </div>
    <?php endif; ?>

    <?php if (!$connected && $qrSrc !== ''): ?>
        <div class="rounded-md border border-secondary/20 bg-neutral/30 p-3">
            <p class="label-mono text-[10px] text-secondary mb-2">Escanea este QR desde WhatsApp para vincular sesión.</p>
            <img src="<?php echo s($qrSrc); ?>" alt="QR WhatsApp" class="w-64 h-64 object-contain bg-white rounded-md border border-secondary/20">
        </div>
    <?php endif; ?>
</div>
