<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/inventory_ops.php';

$actionOk = null;
$actionError = null;
$actionMessage = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = (bool) ($module_action_result['ok'] ?? false);
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = $module_action_result['message'] ?? null;
}

$selectedClientId = (int) ($_GET['client_id'] ?? 0);
if (isset($module_action_result['selected_client_id'])) {
    $selectedClientId = (int) $module_action_result['selected_client_id'];
}
$selectedType = strtolower(trim((string) ($_GET['doc_type'] ?? '')));
if (!array_key_exists($selectedType, it_inventory_document_type_catalog())) {
    $selectedType = '';
}

$clients = [];
$assets = [];
$assignableUsers = [];
$documents = [];
$mediaCountMap = [];

try {
    it_inventory_ensure_schema($pdo);

    $clients = ($pdo->query('SELECT id, name FROM clients ORDER BY name ASC LIMIT 1200'))->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $assets = ($pdo->query('SELECT a.id, a.client_id, a.asset_name, c.name AS client_name FROM mod_it_assets a INNER JOIN clients c ON c.id = a.client_id ORDER BY c.name ASC, a.asset_name ASC LIMIT 2000'))->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $assignableUsers = it_inventory_fetch_assignable_users($pdo);

    $where = [];
    $params = [];
    if ($selectedClientId > 0) {
        $where[] = 'd.client_id = :client_id';
        $params[':client_id'] = $selectedClientId;
    }
    if ($selectedType !== '') {
        $where[] = 'd.doc_type = :doc_type';
        $params[':doc_type'] = $selectedType;
    }
    $whereSql = $where !== [] ? ' WHERE ' . implode(' AND ', $where) : '';
    $stmt = $pdo->prepare("
        SELECT d.*, c.name AS client_name, a.asset_name, u.name AS assigned_user_name
        FROM mod_it_documents d
        INNER JOIN clients c ON c.id = d.client_id
        LEFT JOIN mod_it_assets a ON a.id = d.asset_id
        LEFT JOIN users u ON u.id = d.assigned_user_id
        {$whereSql}
        ORDER BY d.id DESC
        LIMIT 500
    ");
    $stmt->execute($params);
    $documents = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    if ($documents !== []) {
        $ids = array_map(static fn(array $d): int => (int) $d['id'], $documents);
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $mStmt = $pdo->prepare("SELECT entity_id, COUNT(*) AS total FROM core_media WHERE entity_type = 'it_document' AND entity_id IN ($ph) GROUP BY entity_id");
        $mStmt->execute($ids);
        foreach ($mStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $mediaCountMap[(int) $row['entity_id']] = (int) $row['total'];
        }
    }
} catch (Throwable $e) {
    $actionError = $actionError ?: 'No se pudo cargar IT Documentos.';
    error_log('Error it documentos: ' . $e->getMessage());
}

$typeCatalog = it_inventory_document_type_catalog();
$statusCatalog = it_inventory_document_status_catalog();
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'IT Documentos';
    $moduleHeroDescription = 'Manuales, contratos, configuraciones y runbooks indexados por cliente, con el archivo adjunto desde Medios.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<section class="space-y-4">
    <header>
        <p class="label-mono text-[10px] text-secondary">Área TI</p>
        <p class="text-sm text-secondary mt-1">Índice de documentación técnica. El archivo real se adjunta con "Medios"; aquí se guarda título, tipo, cliente, activo relacionado y responsable para poder encontrarlo.</p>
    </header>

    <?php if ($actionOk === true): ?>
        <div class="<?php echo ui_badge_skin_classes('success'); ?> rounded-md px-4 py-3">
            <p class="label-mono text-[10px]"><?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?></p>
        </div>
    <?php elseif ($actionOk === false && $actionError): ?>
        <div class="<?php echo ui_badge_skin_classes('danger'); ?> rounded-md px-4 py-3">
            <p class="label-mono text-[10px]"><?php echo s((string) $actionError); ?></p>
        </div>
    <?php endif; ?>

    <section class="bg-surface border border-secondary/10 rounded-lg p-5 space-y-4">
        <form method="get" action="router.php" class="flex flex-wrap items-end gap-3">
            <input type="hidden" name="view" value="it_documentos">
            <div>
                <label class="<?php echo ui_field_label_classes('sm'); ?>">Cliente</label>
                <select name="client_id" data-core-select data-core-select-placeholder="Todos" class="<?php echo ui_field_classes('select', 'sm'); ?> min-w-[260px]">
                    <option value="0">Todos</option>
                    <?php foreach ($clients as $client): ?>
                        <?php $cid = (int) ($client['id'] ?? 0); ?>
                        <option value="<?php echo $cid; ?>" <?php echo $selectedClientId === $cid ? 'selected' : ''; ?>><?php echo s((string) ($client['name'] ?? 'Cliente')); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="<?php echo ui_field_label_classes('sm'); ?>">Tipo</label>
                <select name="doc_type" data-core-select data-core-select-search="false" data-core-select-placeholder="Todos" class="<?php echo ui_field_classes('select', 'sm'); ?> min-w-[200px]">
                    <option value="">Todos</option>
                    <?php foreach ($typeCatalog as $key => $label): ?>
                        <option value="<?php echo s($key); ?>" <?php echo $selectedType === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Aplicar</button>
        </form>
        <?php if ($selectedClientId > 0): ?>
            <div class="rounded-md border border-secondary/20 bg-neutral/20 px-3 py-2 flex items-center justify-between gap-2">
                <p class="label-mono text-[10px] text-secondary">Contexto activo: cliente #<?php echo $selectedClientId; ?></p>
                <button hx-get="router.php?view=clientes&modo=detalle&id=<?php echo $selectedClientId; ?>&tab=it_services" hx-target="#main-content" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Abrir Espacio TI del cliente</button>
            </div>
        <?php endif; ?>

        <details>
            <summary class="<?php echo ui_button_classes('primary', 'md'); ?> cursor-pointer list-none">Nuevo documento</summary>
            <form hx-post="router.php?view=it_documentos&action=create_document" hx-target="#main-content" hx-swap="innerHTML" class="mt-4 grid grid-cols-1 md:grid-cols-3 gap-3">
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Cliente *</span>
                    <select name="client_id" required data-core-select data-core-select-placeholder="Seleccionar cliente" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="">Seleccionar cliente</option>
                        <?php foreach ($clients as $client): ?>
                            <?php $cid = (int) ($client['id'] ?? 0); ?>
                            <option value="<?php echo $cid; ?>" <?php echo $selectedClientId === $cid ? 'selected' : ''; ?>><?php echo s((string) ($client['name'] ?? 'Cliente')); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="md:col-span-2">
                    <span class="<?php echo ui_field_label_classes(); ?>">Título *</span>
                    <input type="text" name="title" required maxlength="220" placeholder="Ej. Manual del firewall UniFi" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Tipo</span>
                    <select name="doc_type" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
                        <?php foreach ($typeCatalog as $key => $label): ?>
                            <option value="<?php echo s($key); ?>" <?php echo $key === 'otro' ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Activo relacionado</span>
                    <select name="asset_id" data-core-select data-core-select-placeholder="Ninguno" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="0">Ninguno</option>
                        <?php foreach ($assets as $asset): ?>
                            <option value="<?php echo (int) $asset['id']; ?>"><?php echo s((string) $asset['client_name'] . ' — ' . (string) $asset['asset_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Responsable</span>
                    <select name="assigned_user_id" data-core-select data-core-select-placeholder="Sin asignar" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="0">Sin asignar</option>
                        <?php foreach ($assignableUsers as $user): ?>
                            <option value="<?php echo (int) $user['id']; ?>"><?php echo s((string) $user['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="md:col-span-3">
                    <span class="<?php echo ui_field_label_classes(); ?>">Enlace externo (opcional)</span>
                    <input type="url" name="external_url" placeholder="https://..." maxlength="500" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label class="md:col-span-3">
                    <span class="<?php echo ui_field_label_classes(); ?>">Notas</span>
                    <textarea name="notes" rows="2" maxlength="2000" class="<?php echo ui_field_classes('textarea'); ?>"></textarea>
                </label>
                <div class="md:col-span-3 flex justify-end">
                    <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Guardar</button>
                </div>
            </form>
        </details>
    </section>

    <section class="bg-surface border border-secondary/10 rounded-lg overflow-hidden">
        <div class="px-5 py-3 border-b border-secondary/10">
            <p class="font-display font-bold text-primary uppercase tracking-tight">Documentos</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[1080px]">
                <thead>
                    <tr class="bg-neutral/30 border-b border-secondary/10">
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Cliente</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Título</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Tipo</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Activo</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Responsable</th>
                        <th class="px-4 py-3 text-left label-mono text-[10px] text-secondary">Estado</th>
                        <th class="px-4 py-3 text-right label-mono text-[10px] text-secondary">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if ($documents === []): ?>
                        <tr><td colspan="7" class="px-4 py-8 text-center label-mono text-[10px] text-secondary">Sin documentos.</td></tr>
                    <?php else: foreach ($documents as $doc): ?>
                        <?php
                            $docId = (int) ($doc['id'] ?? 0);
                            $status = (string) ($doc['status'] ?? 'vigente');
                        ?>
                        <tr>
                            <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($doc['client_name'] ?? '')); ?></td>
                            <td class="px-4 py-3 text-sm text-primary font-medium"><?php echo s((string) ($doc['title'] ?? '')); ?></td>
                            <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s($typeCatalog[(string) ($doc['doc_type'] ?? '')] ?? $typeCatalog['otro']); ?></td>
                            <td class="px-4 py-3 text-xs text-secondary"><?php echo s((string) ($doc['asset_name'] ?? '-')); ?></td>
                            <td class="px-4 py-3 text-xs text-secondary"><?php echo s((string) ($doc['assigned_user_name'] ?? '-')); ?></td>
                            <td class="px-4 py-3">
                                <span class="<?php echo ui_badge_classes(it_inventory_status_tone($status), 'soft', 'sm'); ?>"><?php echo s($statusCatalog[$status] ?? $status); ?></span>
                            </td>
                            <td class="px-4 py-3 text-right space-x-1 whitespace-nowrap">
                                <?php if (!empty($doc['external_url'])): ?>
                                    <a href="<?php echo s((string) $doc['external_url']); ?>" target="_blank" rel="noopener noreferrer" class="<?php echo ui_button_classes('secondary', 'sm'); ?> inline-flex">Abrir</a>
                                <?php endif; ?>
                                <button type="button" class="<?php echo ui_button_classes('secondary', 'sm'); ?> it-open-document-media" data-document-id="<?php echo $docId; ?>">Medios (<?php echo (int) ($mediaCountMap[$docId] ?? 0); ?>)</button>
                                <button type="button" class="<?php echo ui_button_classes('secondary', 'sm'); ?> it-edit-document" data-document="<?php echo htmlspecialchars(json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8'); ?>">Editar</button>
                                <form hx-post="router.php?view=it_documentos&action=delete_document" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar este documento del índice?" class="inline">
                                    <input type="hidden" name="id" value="<?php echo $docId; ?>">
                                    <input type="hidden" name="client_id" value="<?php echo (int) ($doc['client_id'] ?? $selectedClientId); ?>">
                                    <button type="submit" class="<?php echo ui_button_classes('danger', 'sm'); ?>">Eliminar</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</section>

<div id="it-document-edit-modal" data-core-pines-modal-root="1" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
        <section class="core-pines-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="it-document-edit-title" tabindex="-1" data-core-pines-modal-dialog="1">
            <header class="core-pines-modal__header">
                <div>
                    <p class="core-pines-modal__eyebrow">IT Documentos</p>
                    <h3 id="it-document-edit-title" class="core-pines-modal__title">Editar documento</h3>
                </div>
                <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar">Cerrar</button>
            </header>
            <form hx-post="router.php?view=it_documentos&action=update_document" hx-target="#main-content" hx-swap="innerHTML" class="core-pines-modal__body core-pines-modal__form grid grid-cols-1 md:grid-cols-2 gap-3">
                <input type="hidden" name="id" id="it-document-edit-id">
                <input type="hidden" name="client_id" id="it-document-edit-client_id">
                <label class="md:col-span-2">
                    <span class="<?php echo ui_field_label_classes(); ?>">Título *</span>
                    <input type="text" name="title" id="it-document-edit-title" required maxlength="220" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Tipo</span>
                    <select name="doc_type" id="it-document-edit-doc_type" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
                        <?php foreach ($typeCatalog as $key => $label): ?>
                            <option value="<?php echo s($key); ?>"><?php echo s($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Estado</span>
                    <select name="status" id="it-document-edit-status" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
                        <?php foreach ($statusCatalog as $key => $label): ?>
                            <option value="<?php echo s($key); ?>"><?php echo s($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Activo relacionado</span>
                    <select name="asset_id" id="it-document-edit-asset_id" data-core-select data-core-select-placeholder="Ninguno" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="0">Ninguno</option>
                        <?php foreach ($assets as $asset): ?>
                            <option value="<?php echo (int) $asset['id']; ?>"><?php echo s((string) $asset['client_name'] . ' — ' . (string) $asset['asset_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    <span class="<?php echo ui_field_label_classes(); ?>">Responsable</span>
                    <select name="assigned_user_id" id="it-document-edit-assigned_user_id" data-core-select data-core-select-placeholder="Sin asignar" class="<?php echo ui_field_classes('select'); ?>">
                        <option value="0">Sin asignar</option>
                        <?php foreach ($assignableUsers as $user): ?>
                            <option value="<?php echo (int) $user['id']; ?>"><?php echo s((string) $user['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="md:col-span-2">
                    <span class="<?php echo ui_field_label_classes(); ?>">Enlace externo</span>
                    <input type="url" name="external_url" id="it-document-edit-external_url" maxlength="500" class="<?php echo ui_field_classes('text'); ?>">
                </label>
                <label class="md:col-span-2">
                    <span class="<?php echo ui_field_label_classes(); ?>">Notas</span>
                    <textarea name="notes" id="it-document-edit-notes" rows="2" maxlength="2000" class="<?php echo ui_field_classes('textarea'); ?>"></textarea>
                </label>
                <footer class="core-pines-modal__footer md:col-span-2">
                    <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                    <button type="submit" class="core-pines-modal__primary-action <?php echo ui_button_classes('primary', 'md'); ?>">Guardar</button>
                </footer>
            </form>
        </section>
    </div>
</div>
<script>
(() => {
    const root = document.querySelector('section.space-y-4');
    if (!root || root.dataset.itDocumentEditMounted === '1') return;
    root.dataset.itDocumentEditMounted = '1';

    root.addEventListener('click', (event) => {
        const editTrigger = event.target.closest('.it-edit-document');
        if (editTrigger instanceof HTMLElement) {
            let doc = {};
            try {
                doc = JSON.parse(editTrigger.dataset.document || '{}');
            } catch (_) {
                doc = {};
            }
            const setValue = (id, value) => {
                const el = document.getElementById(id);
                if (el) el.value = value === null || value === undefined ? '' : value;
            };
            setValue('it-document-edit-id', doc.id);
            setValue('it-document-edit-client_id', doc.client_id);
            setValue('it-document-edit-title', doc.title);
            setValue('it-document-edit-doc_type', doc.doc_type);
            setValue('it-document-edit-status', doc.status);
            setValue('it-document-edit-asset_id', doc.asset_id || 0);
            setValue('it-document-edit-assigned_user_id', doc.assigned_user_id || 0);
            setValue('it-document-edit-external_url', doc.external_url);
            setValue('it-document-edit-notes', doc.notes);
            if (window.CorePines && typeof window.CorePines.openModal === 'function') {
                window.CorePines.openModal('it-document-edit-modal');
            }
            return;
        }

        const mediaTrigger = event.target.closest('.it-open-document-media[data-document-id]');
        if (mediaTrigger instanceof HTMLElement) {
            const documentId = parseInt(String(mediaTrigger.getAttribute('data-document-id') || '0'), 10) || 0;
            if (documentId <= 0) return;
            if (typeof window.coreOpenMediaPicker === 'function') {
                window.coreOpenMediaPicker({
                    entityType: 'it_document',
                    entityId: documentId,
                    contextTitle: 'Documento TI #' + documentId,
                    targetInputId: '',
                    targetLabelId: ''
                });
                return;
            }
            alert('No se pudo abrir Medios en este momento.');
        }
    });
})();
</script>
<?php include dirname(__DIR__, 3) . '/views/partials/media_picker_modal.php'; ?>
