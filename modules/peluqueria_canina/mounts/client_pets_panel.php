<?php
$clientId = isset($module_mount_client_id) ? (int) $module_mount_client_id : 0;
$detailTab = strtolower(trim((string) ($_GET['tab'] ?? 'vista_general')));
if ($detailTab === '') {
    $detailTab = 'vista_general';
}
$detailMonth = trim((string) ($_GET['month'] ?? date('Y-m')));
if (!preg_match('/^\d{4}-\d{2}$/', $detailMonth)) {
    $detailMonth = date('Y-m');
}
$returnUrl = 'router.php?view=clientes&modo=detalle&id=' . $clientId . '&tab=' . urlencode($detailTab) . '&month=' . urlencode($detailMonth);
$rows = [];

if ($clientId > 0) {
    try {
        $stmt = $pdo->prepare("
            SELECT id, nombre, tamano, tipo_pelo, alergias, en_peluqueria
            FROM peluqueria_canina_perros
            WHERE cliente_id = :cliente_id
            ORDER BY nombre ASC, id ASC
            LIMIT 50
        ");
        $stmt->execute([':cliente_id' => $clientId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        $rows = [];
        error_log('peluqueria_canina client_pets_panel error: ' . $e->getMessage());
    }
}
?>

<section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
    <div class="flex items-center justify-between gap-3">
        <div>
            <p class="label-mono text-secondary">Peluquería Canina</p>
            <h3 class="font-display font-bold text-primary uppercase tracking-tight">Mascotas del Cliente</h3>
        </div>
        <button
            hx-get="router.php?view=peluqueria_perros&cliente_id=<?php echo (int) $clientId; ?>"
            hx-target="#main-content"
            hx-swap="innerHTML"
            class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>"
        >Gestionar</button>
    </div>

    <form
        action="router.php?view=peluqueria_perros&action=save_pet"
        method="POST"
        hx-post="router.php?view=peluqueria_perros&action=save_pet"
        hx-target="#main-content"
        hx-swap="innerHTML"
        class="grid grid-cols-1 md:grid-cols-4 gap-2"
    >
        <input type="hidden" name="cliente_id" value="<?php echo (int) $clientId; ?>">
        <input type="hidden" name="redirect" value="<?php echo s($returnUrl); ?>">
        <input type="text" name="nombre" required placeholder="Nombre mascota" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
        <select name="tamano" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>">
            <option value="pequeno">Pequeño</option>
            <option value="mediano" selected>Mediano</option>
            <option value="grande">Grande</option>
            <option value="gigante">Gigante</option>
        </select>
        <input type="text" name="tipo_pelo" placeholder="Tipo de pelo" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
        <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Alta rápida</button>
    </form>

    <?php if (empty($rows)): ?>
        <p class="label-mono text-[10px] text-secondary">Sin mascotas registradas para este cliente.</p>
    <?php else: ?>
        <div class="space-y-2">
            <?php foreach ($rows as $pet): ?>
                <article class="p-3 rounded-md border border-secondary/15 bg-neutral/30">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="text-sm font-semibold text-primary"><?php echo s((string) ($pet['nombre'] ?? 'Mascota')); ?></p>
                        <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>">
                            <?php echo s((string) ($pet['tamano'] ?? '')); ?>
                        </span>
                        <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>">
                            <?php echo s((string) (($pet['tipo_pelo'] ?? '') !== '' ? $pet['tipo_pelo'] : 'Pelo no definido')); ?>
                        </span>
                        <span class="<?= htmlspecialchars(ui_badge_classes(((int) ($pet['en_peluqueria'] ?? 0) === 1) ? 'success' : 'neutral', 'soft', 'sm'), ENT_QUOTES) ?>">
                            <?php echo ((int) ($pet['en_peluqueria'] ?? 0) === 1) ? 'En peluquería' : 'Fuera'; ?>
                        </span>
                    </div>
                    <?php if (trim((string) ($pet['alergias'] ?? '')) !== ''): ?>
                        <p class="label-mono text-[9px] text-secondary mt-2">Alergias: <?php echo s((string) $pet['alergias']); ?></p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
