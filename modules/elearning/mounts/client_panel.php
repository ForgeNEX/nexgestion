<?php
/** @var PDO $pdo */
$targetClientId = isset($module_mount_client_id) ? (int) $module_mount_client_id : 0;
$count = 0;
if ($targetClientId > 0) {
    try {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM mod_prueba_notes WHERE client_id = :client_id');
        $stmt->execute([':client_id' => $targetClientId]);
        $count = (int) ($stmt->fetchColumn() ?: 0);
    } catch (Throwable $e) {
        $count = 0;
    }
}
?>
<section class="bg-surface rounded-lg border border-secondary/10 p-4 space-y-2">
    <h3 class="font-display font-bold text-primary">Modulo Prueba</h3>
    <p class="label-mono text-[10px] text-secondary">Cliente #<?php echo $targetClientId; ?> · notas asociadas: <?php echo $count; ?></p>
    <p class="text-sm text-primary">Este bloque demuestra el uso de <code>client.profile.panels</code> y <code>module_mount_client_id</code>.</p>
</section>
