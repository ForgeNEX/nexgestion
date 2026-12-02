<?php
/**
 * Mount: client.profile.panels
 * Bloque informativo en la ficha de cliente del CRM core mostrando si éste
 * cliente proviene del módulo de prospectos.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/../views/_helpers.php';
$clientId = (int)($module_mount_client_id ?? 0);
if ($clientId <= 0) return;

$row = null;
try {
    $st = $pdo->prepare("SELECT c.id, c.prospect_id, c.registered_at, s.name AS sector
                         FROM mod_gpc_clients c
                         LEFT JOIN mod_gpc_sectors s ON s.id = c.sector_id
                         WHERE c.id = ? OR c.prospect_id = ? LIMIT 1");
    $st->execute([$clientId, $clientId]);
    $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Throwable $e) {}
?>
<div data-module-root="gestion_prospectos_clientes" class="bg-surface rounded-lg border border-secondary/15 p-4">
    <p class="text-[10px] label-mono text-secondary uppercase tracking-widest">Origen prospecto</p>
    <?php if ($row): ?>
        <p class="text-[13px] font-semibold text-primary mt-1">
            Convertido desde prospecto <?php echo $row['prospect_id'] ? '#'.(int)$row['prospect_id'] : 'manual'; ?>
        </p>
        <p class="text-[12px] text-secondary">Sector: <?php echo s((string)($row['sector'] ?? '—')); ?> · alta <?php echo s((string)$row['registered_at']); ?></p>
    <?php else: ?>
        <p class="text-[12px] text-secondary mt-1">Sin registro en el módulo de prospectos.</p>
    <?php endif; ?>
</div>
