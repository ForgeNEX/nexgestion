<?php
$clientId = isset($module_mount_client_id) ? (int) $module_mount_client_id : 0;
$rows = [];
$vencimientos = [];

if ($clientId > 0) {
    try {
        $st = $pdo->prepare("
            SELECT e.id, e.titulo, e.operacion_tipo, e.estado,
                   SUM(CASE WHEN i.estado_item = 'validado' THEN 1 ELSE 0 END) AS validados,
                   COUNT(i.id) AS total_items
            FROM mod_docuinmo_expedientes e
            LEFT JOIN mod_docuinmo_expediente_items i ON i.expediente_id = e.id
            WHERE e.client_id = ?
            GROUP BY e.id, e.titulo, e.operacion_tipo, e.estado
            ORDER BY e.updated_at DESC
            LIMIT 8
        ");
        $st->execute([$clientId]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $stV = $pdo->prepare("
            SELECT e.id AS expediente_id, i.id AS item_id, i.item_label, i.vencimiento_at
            FROM mod_docuinmo_expedientes e
            INNER JOIN mod_docuinmo_expediente_items i ON i.expediente_id = e.id
            WHERE e.client_id = ?
              AND i.vencimiento_at IS NOT NULL
              AND i.estado_item <> 'validado'
            ORDER BY i.vencimiento_at ASC
            LIMIT 5
        ");
        $stV->execute([$clientId]);
        $vencimientos = $stV->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
    }
}
?>
<section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
    <div class="flex items-center justify-between">
        <div>
            <p class="label-mono text-[10px] text-secondary">Documentacion inmobiliaria</p>
            <h3 class="font-display font-bold text-primary uppercase tracking-tight">DocuInmo</h3>
        </div>
        <button hx-get="router.php?view=docuinmo_panel&client_id=<?= $clientId ?>" hx-target="#main-content" class="label-mono text-[9px] text-tertiary border border-tertiary/30 px-2 py-1 rounded-xs hover:bg-tertiary/10">Abrir modulo</button>
    </div>
    <?php if (empty($rows)): ?>
        <p class="label-mono text-[10px] text-secondary">Este cliente no tiene expedientes activos en DocuInmo.</p>
    <?php else: ?>
        <div class="space-y-2">
            <?php foreach ($rows as $r): $total = max(1, (int) ($r['total_items'] ?? 0)); $pct = (int) round(((int) ($r['validados'] ?? 0) / $total) * 100); ?>
                <div class="bg-neutral/30 border border-secondary/10 rounded-md p-3">
                    <div class="flex items-center justify-between gap-2">
                        <button hx-get="router.php?view=docuinmo_expediente&id=<?= (int) $r['id'] ?>" hx-target="#main-content" class="text-sm font-bold text-primary hover:text-tertiary"><?= s((string) $r['titulo']) ?></button>
                        <span class="label-mono text-[9px] text-secondary uppercase"><?= s((string) $r['estado']) ?></span>
                    </div>
                    <p class="label-mono text-[9px] text-secondary mt-1"><?= s((string) $r['operacion_tipo']) ?> · Progreso <?= $pct ?>%</p>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if (!empty($vencimientos)): ?>
        <div>
            <p class="label-mono text-[10px] text-secondary mb-2">Proximos vencimientos</p>
            <div class="space-y-2">
                <?php foreach ($vencimientos as $v): ?>
                    <div class="flex items-center justify-between bg-amber-500/10 border border-amber-500/20 rounded-md p-2">
                        <button hx-get="router.php?view=docuinmo_expediente&id=<?= (int) $v['expediente_id'] ?>" hx-target="#main-content" class="label-mono text-[10px] text-primary"><?= s((string) $v['item_label']) ?></button>
                        <span class="label-mono text-[9px] text-amber-700"><?= s(substr((string) $v['vencimiento_at'], 0, 10)) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</section>
