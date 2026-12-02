<?php
/**
 * Montaje en `client.profile.panels`. El core entrega `$module_mount_client_id`
 * (id del cliente cuyo perfil se está viendo) y `$pdo`; comprueba el permiso
 * antes de incluir el fragmento.
 *
 * Muestra las entradas de la lista de espera vinculadas a este cliente.
 */

require_once __DIR__ . '/../lib/lista_espera.php';

$gtlevClientId = isset($module_mount_client_id) ? (int) $module_mount_client_id : 0;
$gtlevEntradas = [];

if ($gtlevClientId > 0) {
    try {
        gtlev_sincronizar_ordenes($pdo);
        $stmt = $pdo->prepare('SELECT * FROM gtlev_entradas WHERE cliente_id = :cid AND deleted_at IS NULL ORDER BY created_at DESC LIMIT 10');
        $stmt->execute([':cid' => $gtlevClientId]);
        $gtlevEntradas = gtlev_preparar_filas($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    } catch (Throwable $e) {
        $gtlevEntradas = [];
    }
}
?>
<section class="bg-surface rounded-lg border border-secondary/10 p-5">
    <div class="flex items-center justify-between mb-4">
        <div>
            <p class="label-mono text-[10px] text-secondary">Vehículos</p>
            <h3 class="font-display font-bold text-primary uppercase tracking-tight">Lista de espera</h3>
        </div>
        <button hx-get="router.php?view=gtlev_lista" hx-target="#main-content" class="label-mono text-[9px] text-tertiary border border-tertiary/30 px-2 py-1 rounded-xs hover:bg-tertiary/10">Abrir bandeja</button>
    </div>

    <?php if ($gtlevEntradas === []): ?>
        <p class="label-mono text-[10px] text-secondary">Este cliente no tiene entradas en la lista de espera.</p>
    <?php else: ?>
        <div class="space-y-3">
            <?php foreach ($gtlevEntradas as $gtlevE): ?>
                <div class="flex justify-between items-center bg-neutral/30 p-3 rounded-md border border-secondary/5 hover:border-tertiary/30 transition-colors">
                    <div>
                        <div class="flex items-center gap-2">
                            <i data-core-icon="<?php echo s((string) $gtlevE['tipo_icono']); ?>" class="w-3 h-3 text-secondary"></i>
                            <button hx-get="router.php?view=gtlev_ficha&id=<?php echo (int) $gtlevE['id']; ?>" hx-target="#main-content" class="text-sm font-bold text-primary hover:text-tertiary transition-colors">
                                <?php echo s((string) $gtlevE['veh_desc'] . ' · ' . (string) $gtlevE['veh_ident']); ?>
                            </button>
                        </div>
                        <p class="label-mono text-[9px] text-secondary mt-1">
                            <?php echo s((string) $gtlevE['estado_label']); ?> · <?php echo s((string) $gtlevE['plazo_label']); ?>
                        </p>
                    </div>
                    <span class="<?php echo s(ui_badge_classes((string) $gtlevE['prioridad_tono'])); ?> inline-flex"><?php echo s((string) $gtlevE['prioridad_label']); ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
