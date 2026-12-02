<?php
/**
 * @var array<string,mixed>|null $clientPreview
 */
if (!function_exists('s')) {
    require_once __DIR__ . '/../../helpers.php';
}
$client = is_array($clientPreview ?? null) ? $clientPreview : [];
$clientName = trim((string) ($client['name'] ?? 'Cliente'));
$email = trim((string) ($client['email'] ?? ''));
$phone = trim((string) ($client['phone'] ?? ''));
$address = trim((string) ($client['address'] ?? ''));
$type = trim((string) ($client['type'] ?? ''));
$createdAt = trim((string) ($client['created_at'] ?? ''));
$firstName = trim((string) ($client['first_name'] ?? ''));
$lastName1 = trim((string) ($client['last_name1'] ?? ''));
$lastName2 = trim((string) ($client['last_name2'] ?? ''));
$displayPerson = trim($firstName . ' ' . $lastName1 . ' ' . $lastName2);
$detailUrl = 'router.php?view=clientes&modo=detalle&id=' . (int) ($client['id'] ?? 0);
?>
<article class="space-y-4">
    <section class="rounded-[24px] border border-secondary/15 bg-[linear-gradient(135deg,rgba(59,130,246,.08),rgba(255,255,255,.98))] p-5 shadow-xs">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="label-mono text-[10px] uppercase tracking-[0.18em] text-secondary">Cliente</p>
                <h4 class="mt-2 text-3xl font-display font-bold text-primary leading-tight"><?php echo s($clientName); ?></h4>
                <?php if ($displayPerson !== ''): ?>
                    <p class="mt-2 text-sm text-secondary"><?php echo s($displayPerson); ?></p>
                <?php endif; ?>
                <div class="mt-3 flex flex-wrap gap-2">
                    <span class="<?php echo ui_badge_classes('info', 'soft', 'md', true); ?>"><?php echo s($type !== '' ? $type : 'sin clasificar'); ?></span>
                </div>
            </div>
            <div class="rounded-[20px] bg-primary text-white px-4 py-3 text-right shadow-xs">
                <p class="label-mono text-[10px] uppercase tracking-[0.16em] text-white/70">Alta</p>
                <p class="mt-1 text-sm font-semibold"><?php echo s($createdAt !== '' ? $createdAt : 'Sin fecha'); ?></p>
            </div>
        </div>
    </section>

    <section class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div class="rounded-[18px] border border-secondary/15 bg-surface p-4">
            <p class="label-mono text-[10px] text-secondary">Email</p>
            <p class="mt-2 text-sm text-primary break-all"><?php echo s($email !== '' ? $email : 'Sin email'); ?></p>
        </div>
        <div class="rounded-[18px] border border-secondary/15 bg-surface p-4">
            <p class="label-mono text-[10px] text-secondary">Teléfono</p>
            <p class="mt-2 text-sm text-primary"><?php echo s($phone !== '' ? $phone : 'Sin teléfono'); ?></p>
        </div>
    </section>

    <?php if ($address !== ''): ?>
        <section class="rounded-[20px] border border-secondary/15 bg-white p-4 shadow-xs">
            <p class="label-mono text-[10px] text-secondary mb-3">Dirección</p>
            <div class="text-sm leading-relaxed text-primary whitespace-pre-wrap"><?php echo s($address); ?></div>
        </section>
    <?php endif; ?>

    <div class="flex justify-end">
        <button
            type="button"
            hx-get="<?php echo s($detailUrl); ?>"
            hx-target="#main-content"
            class="<?php echo ui_button_classes('primary', 'md'); ?>"
        >Abrir ficha del cliente</button>
    </div>
</article>
