<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../db.php';

$actionOk = null;
$actionError = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = (bool) ($module_action_result['ok'] ?? false);
    $actionError = $module_action_result['error'] ?? null;
}

$selectedClientId = (int) ($_GET['client_id'] ?? 0);
if (isset($module_action_result['selected_client_id'])) {
    $selectedClientId = (int) $module_action_result['selected_client_id'];
}

$clients = [];
$credentials = [];
$credentialMediaCountMap = [];
try {
    $clientsStmt = $pdo->query('SELECT id, name FROM clients ORDER BY name ASC LIMIT 800');
    $clients = $clientsStmt ? $clientsStmt->fetchAll(PDO::FETCH_ASSOC) : [];

    if ($selectedClientId > 0) {
        $credStmt = $pdo->prepare('
            SELECT c.id, c.credential_label, c.credential_type, c.username, c.secret_value, c.access_url, c.notes, cl.name AS client_name
            FROM mod_it_credentials c
            INNER JOIN clients cl ON cl.id = c.client_id
            WHERE c.client_id = :client_id AND c.is_active = 1
            ORDER BY c.id DESC
        ');
        $credStmt->execute([':client_id' => $selectedClientId]);
        $credentials = $credStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } else {
        $credStmt = $pdo->query('
            SELECT c.id, c.client_id, c.credential_label, c.credential_type, c.username, c.secret_value, c.access_url, c.notes, cl.name AS client_name
            FROM mod_it_credentials c
            INNER JOIN clients cl ON cl.id = c.client_id
            WHERE c.is_active = 1
            ORDER BY c.id DESC
            LIMIT 300
        ');
        $credentials = $credStmt ? $credStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }
    if ($credentials !== []) {
        $credentialIds = [];
        foreach ($credentials as $cred) {
            $id = (int) ($cred['id'] ?? 0);
            if ($id > 0) {
                $credentialIds[] = $id;
            }
        }
        if ($credentialIds !== []) {
            $ph = implode(',', array_fill(0, count($credentialIds), '?'));
            $mStmt = $pdo->prepare("
                SELECT entity_id, COUNT(*) AS total
                FROM core_media
                WHERE entity_type = 'it_credential'
                  AND entity_id IN ($ph)
                GROUP BY entity_id
            ");
            $mStmt->execute($credentialIds);
            foreach (($mStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $mRow) {
                $credentialMediaCountMap[(int) ($mRow['entity_id'] ?? 0)] = (int) ($mRow['total'] ?? 0);
            }
        }
    }
} catch (Throwable $e) {
    $actionError = 'No se pudo cargar IT Credenciales.';
    error_log('Error it credenciales: ' . $e->getMessage());
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'IT Credenciales';
    $moduleHeroDescription = 'Gestión operativa de IT Credenciales.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<section class="space-y-4">
    <header>
        <p class="label-mono text-[10px] text-secondary">Area TI</p>
        <p class="text-sm text-secondary mt-1">Listado global por area con alta rapida. El cliente se define al crear la credencial.</p>
    </header>

    <?php if ($actionOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-emerald-700">Operacion ejecutada correctamente.</p>
        </div>
    <?php elseif ($actionError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p>
        </div>
    <?php endif; ?>

    <section class="bg-surface border border-secondary/10 rounded-lg p-5 space-y-4">
        <div class="flex flex-wrap items-end gap-3">
            <form method="get" action="router.php" class="flex flex-wrap items-end gap-3">
                <input type="hidden" name="view" value="it_credenciales">
                <label>
                    <span class="label-mono text-[10px] text-secondary block mb-1">Filtrar por cliente</span>
                    <select name="client_id" class="bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden min-w-[280px]">
                        <option value="0">Todos</option>
                        <?php foreach ($clients as $client): ?>
                            <?php $cid = (int) ($client['id'] ?? 0); ?>
                            <option value="<?php echo $cid; ?>" <?php echo $selectedClientId === $cid ? 'selected' : ''; ?>>
                                <?php echo s((string) ($client['name'] ?? 'Cliente')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="submit" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-primary hover:text-tertiary hover:border-tertiary/30 transition-all">
                    Aplicar
                </button>
            </form>
        </div>
        <?php if ($selectedClientId > 0): ?>
            <div class="rounded-md border border-secondary/20 bg-neutral/20 px-3 py-2 flex items-center justify-between gap-2">
                <p class="label-mono text-[10px] text-secondary">Contexto activo: cliente #<?php echo (int) $selectedClientId; ?></p>
                <button
                    hx-get="router.php?view=clientes&modo=detalle&id=<?php echo (int) $selectedClientId; ?>&tab=it_services"
                    hx-target="#main-content"
                    class="px-3 py-1 rounded-xs border border-secondary/20 text-primary label-mono text-[9px] hover:text-tertiary hover:border-tertiary/30 transition-all"
                >Abrir Espacio TI del cliente</button>
            </div>
        <?php endif; ?>

        <details>
            <summary class="list-none inline-flex px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight cursor-pointer">Nueva credencial</summary>
            <form hx-post="router.php?view=it_credenciales&action=create_credential" hx-target="#main-content" hx-swap="innerHTML" class="mt-4 grid grid-cols-1 md:grid-cols-3 gap-3">
                <?php if ($selectedClientId > 0): ?>
                    <input type="hidden" name="client_id" value="<?php echo (int) $selectedClientId; ?>">
                    <div class="md:col-span-2">
                        <span class="label-mono text-[10px] text-secondary block mb-1">Cliente</span>
                        <div class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 text-primary">
                            <?php
                            $selectedClientLabel = 'Cliente #' . (int) $selectedClientId;
                            foreach ($clients as $client) {
                                if ((int) ($client['id'] ?? 0) === $selectedClientId) {
                                    $selectedClientLabel = (string) ($client['name'] ?? $selectedClientLabel);
                                    break;
                                }
                            }
                            echo s($selectedClientLabel);
                            ?>
                        </div>
                    </div>
                <?php else: ?>
                    <label class="md:col-span-2">
                        <span class="label-mono text-[10px] text-secondary block mb-1">Cliente</span>
                        <select name="client_id" required class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                            <option value="">Seleccionar cliente</option>
                            <?php foreach ($clients as $client): ?>
                                <?php $cid = (int) ($client['id'] ?? 0); ?>
                                <option value="<?php echo $cid; ?>" <?php echo $selectedClientId === $cid ? 'selected' : ''; ?>>
                                    <?php echo s((string) ($client['name'] ?? 'Cliente')); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                <?php endif; ?>
                <label>
                    <span class="label-mono text-[10px] text-secondary block mb-1">Tipo</span>
                    <select name="credential_type" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                        <option value="equipo">Equipo</option>
                        <option value="router">Router</option>
                        <option value="url">URL</option>
                        <option value="rdp">RDP</option>
                        <option value="ssh">SSH</option>
                        <option value="otro">Otro</option>
                    </select>
                </label>
                <label class="md:col-span-2">
                    <span class="label-mono text-[10px] text-secondary block mb-1">Etiqueta</span>
                    <input type="text" name="credential_label" required placeholder="Ej. Router principal oficina" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </label>
                <label>
                    <span class="label-mono text-[10px] text-secondary block mb-1">Usuario</span>
                    <input type="text" name="username" placeholder="Usuario (opcional)" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </label>
                <label class="md:col-span-2">
                    <span class="label-mono text-[10px] text-secondary block mb-1">Password / secreto</span>
                    <input type="text" name="secret_value" placeholder="Password, token o clave (opcional)" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </label>
                <label>
                    <span class="label-mono text-[10px] text-secondary block mb-1">URL acceso rapido</span>
                    <input type="url" name="access_url" placeholder="https://..." class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
                </label>
                <label class="md:col-span-3">
                    <span class="label-mono text-[10px] text-secondary block mb-1">Comentarios</span>
                    <textarea name="notes" rows="2" class="w-full bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden resize-none"></textarea>
                </label>
                <div class="md:col-span-3 flex justify-end">
                    <button type="submit" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">Guardar</button>
                </div>
            </form>
        </details>
    </section>

    <section class="bg-surface border border-secondary/10 rounded-lg overflow-hidden">
        <div class="px-5 py-3 border-b border-secondary/10">
            <p class="font-display font-bold text-primary uppercase tracking-tight">Credenciales</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[980px]">
                <thead>
                    <tr class="bg-neutral/30 border-b border-secondary/10">
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Cliente</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Etiqueta</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Tipo</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Usuario</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Secreto</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">URL</th>
                        <th class="px-4 py-3 text-right label-mono text-[10px] text-secondary">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if (empty($credentials)): ?>
                        <tr><td colspan="7" class="px-4 py-8 text-center label-mono text-[10px] text-secondary">Sin credenciales.</td></tr>
                    <?php else: ?>
                        <?php foreach ($credentials as $cred): ?>
                            <tr>
                                <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($cred['client_name'] ?? '')); ?></td>
                                <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($cred['credential_label'] ?? '')); ?></td>
                                <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) ($cred['credential_type'] ?? '')); ?></td>
                                <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) ($cred['username'] ?? '')); ?></td>
                                <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo !empty($cred['secret_value']) ? '••••••••' : ''; ?></td>
                                <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo !empty($cred['access_url']) ? 'Disponible' : '-'; ?></td>
                                <td class="px-4 py-3 text-right space-x-1">
                                    <?php if (!empty($cred['username'])): ?>
                                        <button type="button" class="px-2 py-1 rounded-xs border border-secondary/20 label-mono text-[9px] text-primary" onclick='navigator.clipboard.writeText(<?php echo json_encode((string) $cred['username'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>)'>Copiar user</button>
                                    <?php endif; ?>
                                    <?php if (!empty($cred['secret_value'])): ?>
                                        <button type="button" class="px-2 py-1 rounded-xs border border-secondary/20 label-mono text-[9px] text-primary" onclick='navigator.clipboard.writeText(<?php echo json_encode((string) $cred['secret_value'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>)'>Copiar secreto</button>
                                    <?php endif; ?>
                                    <?php if (!empty($cred['access_url'])): ?>
                                        <a href="<?php echo s((string) $cred['access_url']); ?>" target="_blank" rel="noopener noreferrer" class="inline-flex px-2 py-1 rounded-xs border border-secondary/20 label-mono text-[9px] text-primary">Abrir</a>
                                    <?php endif; ?>
                                    <button
                                        type="button"
                                        class="px-2 py-1 rounded-xs border border-secondary/20 label-mono text-[9px] text-primary it-open-credential-media"
                                        data-credential-id="<?php echo (int) ($cred['id'] ?? 0); ?>"
                                    >Medios (<?php echo (int) ($credentialMediaCountMap[(int) ($cred['id'] ?? 0)] ?? 0); ?>)</button>
                                    <form hx-post="router.php?view=it_credenciales&action=delete_credential" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar credencial?" class="inline">
                                        <input type="hidden" name="id" value="<?php echo (int) ($cred['id'] ?? 0); ?>">
                                        <input type="hidden" name="client_id" value="<?php echo (int) ($cred['client_id'] ?? $selectedClientId); ?>">
                                        <button type="submit" class="px-2 py-1 rounded-xs border border-red-500/30 bg-red-500/10 label-mono text-[9px] text-red-700">Eliminar</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</section>
<script>
(() => {
    const buttons = document.querySelectorAll('.it-open-credential-media[data-credential-id]');
    buttons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const credentialId = parseInt(String(btn.getAttribute('data-credential-id') || '0'), 10) || 0;
            if (credentialId <= 0) return;
            if (typeof window.coreOpenMediaPicker === 'function') {
                window.coreOpenMediaPicker({
                    entityType: 'it_credential',
                    entityId: credentialId,
                    contextTitle: 'Credencial TI #' + credentialId,
                    targetInputId: '',
                    targetLabelId: ''
                });
                return;
            }
            alert('No se pudo abrir Medios en este momento.');
        });
    });
})();
</script>
<?php include dirname(__DIR__, 3) . '/views/partials/media_picker_modal.php'; ?>
