<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/contracts/mounts/client_panel.php

$clientId = isset($module_mount_client_id) ? (int) $module_mount_client_id : 0;
$contracts = [];

if ($clientId > 0) {
    try {
        $stmt = $pdo->prepare("
            SELECT c.id, c.title, c.type, c.amount, c.status, c.created_at, c.valid_until,
                   COALESCE(cm.media_count, 0) AS media_count
            FROM mod_contracts 
            c
            LEFT JOIN (
                SELECT entity_id, COUNT(*) AS media_count
                FROM core_media
                WHERE entity_type = 'contract'
                GROUP BY entity_id
            ) cm ON cm.entity_id = c.id
            WHERE c.client_id = ?
            ORDER BY c.created_at DESC
        ");
        $stmt->execute([$clientId]);
        $contracts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        // Ignorar
    }
}
$today = new DateTimeImmutable('today');
$expiredContracts = [];
$dueSoonContracts = [];
$draftContracts = [];
foreach ($contracts as $c) {
    if (($c['status'] ?? '') === 'draft' && count($draftContracts) < 6) {
        $draftContracts[] = $c;
    }
    $validUntilRaw = trim((string) ($c['valid_until'] ?? ''));
    if ($validUntilRaw === '') {
        continue;
    }
    $validDate = DateTimeImmutable::createFromFormat('Y-m-d', substr($validUntilRaw, 0, 10));
    if (!($validDate instanceof DateTimeImmutable)) {
        continue;
    }
    if ($validDate < $today) {
        if (count($expiredContracts) < 6) {
            $expiredContracts[] = $c;
        }
        continue;
    }
    $days = (int) $today->diff($validDate)->format('%r%a');
    if ($days <= 30 && count($dueSoonContracts) < 6) {
        $dueSoonContracts[] = $c;
    }
}
?>

<section class="bg-surface rounded-lg border border-secondary/10 p-5">
    <div class="flex items-center justify-between mb-4">
        <div>
            <p class="label-mono text-[10px] text-secondary">Gestión Legal</p>
            <h3 class="font-display font-bold text-primary uppercase tracking-tight">Contratos</h3>
        </div>
        <div class="flex items-center gap-2">
            <button
                type="button"
                id="client-contracts-open-activity-slideover"
                class="label-mono text-[9px] text-secondary border border-secondary/20 px-2 py-1 rounded-xs hover:text-primary"
            >Actividad rápida</button>
            <button hx-get="router.php?view=contracts_form&id=0&client_id=<?php echo $clientId; ?>" hx-target="#main-content" class="label-mono text-[9px] text-tertiary border border-tertiary/30 px-2 py-1 rounded-xs hover:bg-tertiary/10">Nuevo Contrato</button>
        </div>
    </div>

    <?php if (empty($contracts)): ?>
        <p class="label-mono text-[10px] text-secondary">Este cliente no tiene contratos asociados.</p>
    <?php else: ?>
        <div class="space-y-3">
            <?php foreach ($contracts as $c): 
                $statusColor = 'text-slate-500';
                if ($c['status'] === 'signed') $statusColor = 'text-emerald-500';
                if ($c['status'] === 'sent') $statusColor = 'text-indigo-500';
                if ($c['status'] === 'cancelled') $statusColor = 'text-red-500';
            ?>
                <div class="flex justify-between items-center bg-neutral/30 p-3 rounded-md border border-secondary/5 hover:border-tertiary/30 transition-colors">
                    <div>
                        <div class="flex items-center gap-2">
                            <i data-core-icon="file-text" class="w-4 h-4 text-blue-400"></i>
                            <button hx-get="router.php?view=contracts_form&id=<?php echo (int)$c['id']; ?>" hx-target="#main-content" class="text-sm font-bold text-primary hover:text-tertiary transition-colors">
                                <?php echo s($c['title']); ?>
                            </button>
                        </div>
                        <p class="label-mono text-[9px] text-secondary mt-1">
                            Creado el <?php echo s(date('d/m/Y', strtotime($c['created_at']))); ?> 
                            · <span class="<?php echo $statusColor; ?> font-bold uppercase"><?php echo s($c['status']); ?></span>
                        </p>
                    </div>
                    <div class="text-right">
                        <span class="font-mono font-bold text-sm text-primary"><?php echo number_format((float)$c['amount'], 2); ?> €</span>
                        <p class="label-mono text-[8px] text-secondary uppercase"><?php echo $c['type'] === 'recurring' ? 'Recurrente' : 'Único'; ?></p>
                        <button
                            type="button"
                            class="mt-2 px-2 py-1 rounded-xs border border-secondary/20 text-secondary label-mono text-[9px] hover:text-primary hover:border-secondary/40 transition-all contract-open-media"
                            data-contract-id="<?php echo (int) $c['id']; ?>"
                        >Medios (<?php echo (int) ($c['media_count'] ?? 0); ?>)</button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<template id="client-contracts-activity-slideover-template">
    <div class="space-y-4">
        <section class="rounded-md border border-secondary/15 bg-neutral/30 p-3">
            <h4 class="font-display font-bold text-primary uppercase tracking-tight text-sm mb-2">Vencidos</h4>
            <?php if (empty($expiredContracts)): ?>
                <p class="label-mono text-[10px] text-secondary">Sin contratos vencidos.</p>
            <?php else: ?>
                <ul class="space-y-2">
                    <?php foreach ($expiredContracts as $c): ?>
                        <li class="rounded-md border border-secondary/15 bg-surface/80 p-2">
                            <p class="text-xs text-primary"><?php echo s((string) ($c['title'] ?? 'Contrato')); ?></p>
                            <p class="label-mono text-[9px] text-secondary mt-1"><?php echo s((string) ($c['valid_until'] ?? '')); ?></p>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
        <section class="rounded-md border border-secondary/15 bg-neutral/30 p-3">
            <h4 class="font-display font-bold text-primary uppercase tracking-tight text-sm mb-2">Por vencer (30d)</h4>
            <?php if (empty($dueSoonContracts)): ?>
                <p class="label-mono text-[10px] text-secondary">Sin contratos por vencer en 30 días.</p>
            <?php else: ?>
                <ul class="space-y-2">
                    <?php foreach ($dueSoonContracts as $c): ?>
                        <li class="rounded-md border border-secondary/15 bg-surface/80 p-2">
                            <p class="text-xs text-primary"><?php echo s((string) ($c['title'] ?? 'Contrato')); ?></p>
                            <p class="label-mono text-[9px] text-secondary mt-1"><?php echo s((string) ($c['valid_until'] ?? '')); ?></p>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
        <section class="rounded-md border border-secondary/15 bg-neutral/30 p-3">
            <h4 class="font-display font-bold text-primary uppercase tracking-tight text-sm mb-2">Borradores</h4>
            <?php if (empty($draftContracts)): ?>
                <p class="label-mono text-[10px] text-secondary">Sin borradores.</p>
            <?php else: ?>
                <ul class="space-y-2">
                    <?php foreach ($draftContracts as $c): ?>
                        <li class="rounded-md border border-secondary/15 bg-surface/80 p-2 flex items-center justify-between gap-2">
                            <p class="text-xs text-primary"><?php echo s((string) ($c['title'] ?? 'Contrato')); ?></p>
                            <button
                                hx-get="router.php?view=contracts_form&id=<?php echo (int) ($c['id'] ?? 0); ?>"
                                hx-target="#main-content"
                                class="px-2 py-1 rounded-md border border-secondary/20 label-mono text-[9px] text-secondary hover:text-primary"
                            >Editar</button>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
        <div class="flex flex-wrap gap-2">
            <button
                hx-get="router.php?view=contracts_form&id=0&client_id=<?php echo (int) $clientId; ?>"
                hx-target="#main-content"
                class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary hover:text-primary"
            >Nuevo contrato</button>
            <button
                hx-get="router.php?view=contracts_panel"
                hx-target="#main-content"
                class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-secondary hover:text-primary"
            >Ver todos</button>
        </div>
    </div>
</template>
<script>
(() => {
    const activityBtn = document.getElementById('client-contracts-open-activity-slideover');
    const activityTemplate = document.getElementById('client-contracts-activity-slideover-template');
    const buttons = document.querySelectorAll('.contract-open-media[data-contract-id]');
    activityBtn?.addEventListener('click', () => {
        if (!(activityTemplate instanceof HTMLTemplateElement)) return;
        if (!window.CorePines || typeof window.CorePines.openSlideover !== 'function') return;
        window.CorePines.openSlideover({
            title: 'Actividad rápida · Contratos de cliente',
            html: activityTemplate.innerHTML
        });
        const slideoverRoot = document.getElementById('core-pines-slideover-root');
        if (slideoverRoot && window.htmx && typeof window.htmx.process === 'function') {
            window.htmx.process(slideoverRoot);
        }
    });
    if (!buttons.length) return;
    buttons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const contractId = parseInt(String(btn.getAttribute('data-contract-id') || '0'), 10) || 0;
            if (contractId <= 0) return;
            if (typeof window.coreOpenMediaPicker === 'function') {
                window.coreOpenMediaPicker({
                    entityType: 'contract',
                    entityId: contractId,
                    contextTitle: 'Contrato #' + contractId,
                    targetInputId: '',
                    targetLabelId: ''
                });
                return;
            }
            window.crmNotify ? window.crmNotify('No se pudo abrir Medios en este momento.', 'error') : null;
        });
    });
})();
</script>
