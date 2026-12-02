<?php
require_once dirname(__DIR__, 2) . '/src/Audit/audit.php';

$recentMemory = is_array($recentMemory ?? null) ? $recentMemory : [];
$recentActivity = is_array($recentActivity ?? null) ? $recentActivity : [];
?>
<div class="grid gap-6 xl:grid-cols-2">
    <div class="admin-shell-card rounded-[1.5rem] p-5">
        <p class="text-sm font-semibold text-primary mb-3">Memoria remota reciente</p>
        <div class="space-y-3">
            <?php if (empty($recentMemory)): ?>
                <p class="text-sm text-secondary">Todavía no hay memoria remota registrada.</p>
            <?php endif; ?>
            <?php foreach ($recentMemory as $item): ?>
                <?php
                $memoryEntity = audit_resource_descriptor(
                    (string) ($item['entity_type'] ?? ''),
                    (string) ($item['entity_id'] ?? '')
                );
                ?>
                <div class="rounded-2xl border border-secondary/10 bg-white/70 px-4 py-3">
                    <p class="text-sm font-medium text-primary"><?php echo s((string) ($item['summary_text'] ?? '')); ?></p>
                    <p class="label-mono text-[10px] text-secondary mt-1">
                        <?php echo s((string) ($item['api_key_name'] ?? '')); ?> · <?php echo s(audit_humanize_token((string) ($item['memory_type'] ?? ''), 'memoria')); ?>
                        <?php if (($memoryEntity['url'] ?? '') !== ''): ?>
                            · <a href="<?php echo s((string) $memoryEntity['url']); ?>" class="text-tertiary underline-offset-2 hover:underline"><?php echo s((string) $memoryEntity['title']); ?></a>
                        <?php elseif (!empty($item['entity_type']) && !empty($item['entity_id'])): ?>
                            · <?php echo s((string) $memoryEntity['title']); ?>
                        <?php endif; ?>
                    </p>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="admin-shell-card rounded-[1.5rem] p-5">
        <p class="text-sm font-semibold text-primary mb-3">Actividad agentica reciente</p>
        <div class="space-y-3">
            <?php if (empty($recentActivity)): ?>
                <p class="text-sm text-secondary">Todavía no hay actividad agentica registrada.</p>
            <?php endif; ?>
            <?php foreach ($recentActivity as $item): ?>
                <?php
                $activityResource = audit_agent_resource_descriptor((string) ($item['resource'] ?? ''));
                $requestMeta = json_decode((string) ($item['request_meta_json'] ?? ''), true);
                $responseMeta = json_decode((string) ($item['response_meta_json'] ?? ''), true);
                $statusCode = (int) ($item['status_code'] ?? 0);
                $statusLabel = $statusCode >= 200 && $statusCode < 400 ? 'Completada' : 'Revisar';
                ?>
                <div class="rounded-2xl border border-secondary/10 bg-white/70 px-4 py-3">
                    <p class="text-sm font-medium text-primary"><?php echo s(audit_agent_activity_summary($item)); ?></p>
                    <p class="label-mono text-[10px] text-secondary mt-1">
                        <?php echo s((string) ($item['agent_name'] ?: $item['api_key_name'] ?: 'agente')); ?>
                        <?php if (!empty($item['profile_name'])): ?>
                            · <?php echo s((string) ($item['profile_name'] ?? '')); ?>
                        <?php endif; ?>
                        · <?php echo s($statusLabel); ?>
                        <?php if (($activityResource['url'] ?? '') !== ''): ?>
                            · <a href="<?php echo s((string) $activityResource['url']); ?>" class="text-tertiary underline-offset-2 hover:underline"><?php echo s((string) $activityResource['title']); ?></a>
                        <?php endif; ?>
                    </p>
                    <details class="mt-2">
                        <summary class="label-mono cursor-pointer text-[9px] text-secondary">Ver detalle técnico</summary>
                        <pre class="mt-2 max-h-52 overflow-auto whitespace-pre-wrap break-words rounded-lg bg-slate-950 p-3 text-[9px] leading-4 text-slate-100"><?php echo s((string) json_encode([
                            'event_type' => (string) ($item['event_type'] ?? ''),
                            'resource' => (string) ($item['resource'] ?? ''),
                            'status_code' => $statusCode,
                            'correlation_id' => (string) ($item['correlation_id'] ?? ''),
                            'request' => is_array($requestMeta) ? $requestMeta : [],
                            'response' => is_array($responseMeta) ? $responseMeta : [],
                        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?></pre>
                    </details>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
