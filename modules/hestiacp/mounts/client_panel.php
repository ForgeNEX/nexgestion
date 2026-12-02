<?php
require_once __DIR__ . '/../lib/HestiaAPI.php';

$clientId = isset($module_mount_client_id) ? (int) $module_mount_client_id : 0;
$linkedAccounts = [];
$forceRefresh = ((string) ($_GET['hestia_refresh'] ?? '0')) === '1';

if ($clientId > 0) {
    try {
        $stmt = $pdo->prepare('SELECT hestia_username FROM hestia_accounts WHERE client_id = :client_id ORDER BY hestia_username ASC');
        $stmt->execute([':client_id' => $clientId]);
        $linkedAccounts = $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) {
        $linkedAccounts = [];
    }
}

$api = new HestiaAPI($pdo);
$isConfigured = $api->isConfigured();
$isReachable = $api->isReachable();
$ttl = $api->getCacheTtlMinutes();
?>

<section class="bg-surface rounded-lg border border-secondary/10 p-5">
    <div class="flex items-center justify-between mb-4">
        <div>
            <p class="label-mono text-[10px] text-secondary">Integración HestiaCP</p>
            <h3 class="font-display font-bold text-primary uppercase tracking-tight">Hosting del cliente</h3>
        </div>
        <div class="inline-flex items-center gap-2">
            <button hx-get="router.php?view=clientes&modo=detalle&id=<?php echo (int) $clientId; ?>&hestia_refresh=1" hx-target="#main-content" class="label-mono text-[9px] text-primary border border-secondary/20 px-2 py-1 rounded-xs hover:bg-neutral/30">Actualizar ahora</button>
            <button hx-get="router.php?view=hestiacp_panel" hx-target="#main-content" class="label-mono text-[9px] text-tertiary">Ir al módulo</button>
        </div>
    </div>

    <?php if (empty($linkedAccounts)): ?>
        <p class="label-mono text-[10px] text-secondary">Este cliente no tiene cuentas de hosting vinculadas.</p>
    <?php elseif (!$isConfigured): ?>
        <p class="label-mono text-[10px] text-amber-600 bg-amber-500/10 p-2 rounded border border-amber-500/30">HestiaCP no está configurado.</p>
    <?php elseif (!$isReachable && $forceRefresh): ?>
        <p class="label-mono text-[10px] text-amber-600 bg-amber-500/10 p-2 rounded border border-amber-500/30">No se pudo refrescar en vivo (offline). Mostrando cache disponible.</p>
    <?php endif; ?>

    <p class="label-mono text-[9px] text-secondary mb-3">TTL cache: <?php echo (int) $ttl; ?> min</p>

    <div class="space-y-6">
        <?php foreach ($linkedAccounts as $hUsername): ?>
            <?php
            $snap = $api->getClientSnapshotCached($clientId, (string) $hUsername, $forceRefresh);
            if (!(bool) ($snap['success'] ?? false)) {
                echo '<p class="label-mono text-[10px] text-red-600">Error al cargar ' . s((string) $hUsername) . ': ' . s((string) ($snap['error'] ?? 'desconocido')) . '</p>';
                continue;
            }
            $data = (array) ($snap['data'] ?? []);
            $uData = (array) ($data['user'] ?? []);
            $domains = (array) ($data['web_domains'] ?? []);
            $mailDomains = (array) ($data['mail_domains'] ?? []);
            $mailByDomain = (array) ($data['mail_accounts_by_domain'] ?? []);
            $fetchedAt = (string) ($snap['fetched_at'] ?? '');
            $fromCache = (bool) ($snap['from_cache'] ?? false);
            ?>
            <div class="border border-secondary/10 rounded-md overflow-hidden">
                <div class="bg-neutral/40 px-4 py-3 border-b border-secondary/10 flex justify-between items-center gap-3">
                    <span class="font-bold text-sm text-primary"><i data-core-icon="server" class="w-4 h-4 text-tertiary mr-2"></i> <?php echo s((string) $hUsername); ?></span>
                    <div class="inline-flex items-center gap-2">
                        <span class="label-mono text-[9px] px-2 py-0.5 rounded-xs bg-surface border border-secondary/20"><?php echo s((string) ($uData['PACKAGE'] ?? 'default')); ?></span>
                        <span class="label-mono text-[8px] px-2 py-0.5 rounded-xs <?php echo $fromCache ? 'bg-amber-500/10 text-amber-700 border border-amber-500/30' : 'bg-emerald-500/10 text-emerald-700 border border-emerald-500/30'; ?>"><?php echo $fromCache ? 'cache' : 'api'; ?></span>
                    </div>
                </div>
                <div class="p-4 space-y-4 bg-surface">
                    <p class="label-mono text-[8px] text-secondary">Actualizado: <?php echo $fetchedAt !== '' ? s($fetchedAt) : 'N/D'; ?></p>

                    <div class="grid grid-cols-3 gap-2">
                        <div class="bg-neutral px-2 py-2 rounded-md text-center">
                            <p class="text-lg font-bold text-primary"><?php echo count($domains); ?></p>
                            <p class="label-mono text-[8px] text-secondary">WEBS</p>
                        </div>
                        <div class="bg-neutral px-2 py-2 rounded-md text-center">
                            <p class="text-lg font-bold text-primary"><?php echo count($mailDomains); ?></p>
                            <p class="label-mono text-[8px] text-secondary">MAIL DOMAINS</p>
                        </div>
                        <div class="bg-neutral px-2 py-2 rounded-md text-center">
                            <?php
                            $mailCount = 0;
                            foreach ($mailByDomain as $accs) {
                                if (is_array($accs)) {
                                    $mailCount += count($accs);
                                }
                            }
                            ?>
                            <p class="text-lg font-bold text-primary"><?php echo (int) $mailCount; ?></p>
                            <p class="label-mono text-[8px] text-secondary">EMAILS</p>
                        </div>
                    </div>

                    <?php if (!empty($domains)): ?>
                        <div>
                            <p class="label-mono text-[9px] text-secondary mb-2">Dominios Web:</p>
                            <div class="flex flex-wrap gap-2">
                                <?php foreach ($domains as $dName => $dInfo): ?>
                                    <a href="http://<?php echo s((string) $dName); ?>" target="_blank" class="inline-flex items-center gap-1 px-2 py-1 rounded border border-secondary/20 bg-neutral/50 text-[10px] text-primary hover:text-tertiary hover:border-tertiary/50 transition-all">
                                        <?php echo s((string) $dName); ?> <i data-core-icon="external-link" class="w-2 h-2"></i>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($mailDomains)): ?>
                        <div>
                            <p class="label-mono text-[9px] text-secondary mb-2">Dominios de correo y cuentas:</p>
                            <div class="space-y-2">
                                <?php foreach ($mailDomains as $mdName => $mdInfo): ?>
                                    <?php $accounts = (array) ($mailByDomain[(string) $mdName] ?? []); ?>
                                    <div class="rounded border border-secondary/10 bg-neutral/20 p-2">
                                        <p class="text-xs font-bold text-primary"><?php echo s((string) $mdName); ?></p>
                                        <?php if (empty($accounts)): ?>
                                            <p class="label-mono text-[8px] text-secondary mt-1">Sin cuentas o no disponibles.</p>
                                        <?php else: ?>
                                            <div class="flex flex-wrap gap-1 mt-1">
                                                <?php foreach ($accounts as $accName => $accInfo): ?>
                                                    <span class="px-2 py-0.5 rounded border border-secondary/20 bg-surface label-mono text-[8px] text-primary"><?php echo s((string) $accName); ?>@<?php echo s((string) $mdName); ?></span>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>
