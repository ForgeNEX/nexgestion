<?php
/** @var PDO $pdo */
$targetClientId = isset($module_mount_client_id) ? (int) $module_mount_client_id : 0;
$rows = [];
$clientName = '';

if ($targetClientId > 0) {
    try {
        $cStmt = $pdo->prepare('SELECT name FROM clients WHERE id = :id LIMIT 1');
        $cStmt->execute([':id' => $targetClientId]);
        $clientName = (string) ($cStmt->fetchColumn() ?: '');

        $stmt = $pdo->prepare('SELECT id, pet_name, breed, status, updated_at FROM mod_clientes_peludos_pets WHERE client_id = :client_id ORDER BY updated_at DESC, id DESC LIMIT 20');
        $stmt->execute([':client_id' => $targetClientId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        $rows = [];
    }
}
?>
<section data-module-root="clientes_peludos_client_panel" class="bg-surface rounded-lg border border-secondary/10 p-4 space-y-3">
    <div class="flex items-center justify-between gap-3">
        <h3 class="font-display font-bold text-primary">Clientes Peludos</h3>
        <?php if ($targetClientId > 0): ?>
            <a
                href="router.php?view=clientes_peludos_panel&client_id=<?php echo $targetClientId; ?>"
                hx-get="router.php?view=clientes_peludos_panel&client_id=<?php echo $targetClientId; ?>"
                hx-target="#main-content"
                hx-swap="innerHTML"
                class="text-xs rounded-md border border-secondary/20 px-3 py-1"
            >
                Ver módulo
            </a>
        <?php endif; ?>
    </div>

    <?php if ($targetClientId <= 0): ?>
        <p class="text-sm text-secondary">No hay cliente seleccionado.</p>
    <?php else: ?>
        <p class="label-mono text-[10px] text-secondary">Cliente #<?php echo $targetClientId; ?><?php echo $clientName !== '' ? ' · ' . s($clientName) : ''; ?></p>

        <?php if (empty($rows)): ?>
            <p class="text-sm text-secondary">Sin peludos asociados todavía.</p>
        <?php else: ?>
            <ul class="space-y-2">
                <?php foreach ($rows as $r): ?>
                    <li class="rounded-md border border-secondary/15 px-3 py-2 flex items-center justify-between gap-3">
                        <div>
                            <p class="text-sm font-semibold text-primary"><?php echo s((string) ($r['pet_name'] ?? '')); ?></p>
                            <p class="text-xs text-secondary"><?php echo s((string) (($r['breed'] ?? '') !== '' ? $r['breed'] : 'Raza no indicada')); ?> · <?php echo s((string) ($r['status'] ?? '')); ?></p>
                        </div>
                        <a
                            href="router.php?view=clientes_peludos_expediente&id=<?php echo (int) ($r['id'] ?? 0); ?>"
                            hx-get="router.php?view=clientes_peludos_expediente&id=<?php echo (int) ($r['id'] ?? 0); ?>"
                            hx-target="#main-content"
                            hx-swap="innerHTML"
                            class="text-xs rounded-md border border-secondary/20 px-2 py-1"
                        >
                            Expediente
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    <?php endif; ?>
</section>
