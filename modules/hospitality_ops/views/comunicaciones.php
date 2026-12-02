<?php
use App\UI\List\ListColumn;
use App\UI\List\ListDefinition;
use App\UI\List\ListFilter;
use App\UI\List\ListNavigation;
use App\UI\List\ListPagination;
use App\UI\List\ListResult;
use App\UI\List\ListSearch;
use App\UI\List\ListSort;
use App\UI\List\ListState;
use App\UI\List\ListSurface;

require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);
$result = is_array($module_action_result ?? null) ? $module_action_result : [];
$actionOk = ($result['ok'] ?? null) === true;
$actionError = (string) ($result['error'] ?? '');
$actionMessage = (string) ($result['message'] ?? '');
$baseAdminUrl = 'admin.php?view=hospitality_ops_comunicaciones';
$baseRouteUrl = 'router.php?view=hospitality_ops_comunicaciones';
$propertyId = hos_primary_property_id($pdo);
$unitFilter = (int) ($_GET['unit_id'] ?? 0);
$templateEditId = (int) ($_GET['open_edit_template'] ?? 0);
$previewReservationId = (int) ($_GET['preview_reservation_id'] ?? 0);
$previewTemplateId = (int) ($_GET['preview_template_id'] ?? 0);
$units = hos_fetch_units($pdo, $propertyId);
$reservations = hos_fetch_reservations($pdo, ['property_id' => $propertyId]);
$templates = hos_fetch_message_templates($pdo, ['property_id' => $propertyId]);
$deliveries = hos_fetch_message_deliveries($pdo, ['property_id' => $propertyId, 'limit' => 20]);
$templateSearch = trim((string) ($_GET['template_q'] ?? ''));
$templateSortOptions = ['name_asc' => 'Nombre', 'event_asc' => 'Evento', 'recent_desc' => 'Más recientes'];
$templateSort = trim((string) ($_GET['template_sort'] ?? 'name_asc'));
$templateSort = array_key_exists($templateSort, $templateSortOptions) ? $templateSort : 'name_asc';
$templatePage = max(1, (int) ($_GET['template_page'] ?? 1));
$templatePerPage = hos_core_list_size('template_per_page', [5, 10, 25], 5);
$templateList = hos_prepare_core_list_rows($templates, $templateSearch, ['template_name', 'event_key', 'channel'], $templateSort, [
    'name_asc' => ['field' => 'template_name'],
    'event_asc' => ['field' => 'event_key'],
    'recent_desc' => ['field' => 'id', 'direction' => 'desc', 'numeric' => true],
], $templatePage, $templatePerPage);
$templateRows = $templateList['rows'];
$templatePage = $templateList['page'];
$deliveryStatuses = [];
foreach ($deliveries as $delivery) {
    $reservationId = (int) ($delivery['reservation_id'] ?? 0);
    if ($reservationId <= 0 || isset($deliveryStatuses[$reservationId])) {
        continue;
    }
    $deliveryStatuses[$reservationId] = hos_reservation_delivery_access_status($pdo, $reservationId);
}
$selectedUnitId = $unitFilter > 0 ? $unitFilter : (isset($units[0]['id']) ? (int) $units[0]['id'] : 0);
$guide = $selectedUnitId > 0 ? hos_fetch_access_guide($pdo, $selectedUnitId) : null;
$editTemplate = $templateEditId > 0 ? hos_fetch_message_template($pdo, $templateEditId) : null;
$preview = ($previewReservationId > 0 && $previewTemplateId > 0) ? hos_preview_reservation_message($pdo, $previewReservationId, $previewTemplateId) : null;
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Comunicaciones';
    $moduleHeroDescription = 'Gestión operativa de Comunicaciones.';
    $moduleHeroSectionClass = 'mb-6';
    $hospitalitySectionActive = 'hospitality_ops_comunicaciones';
    $hospitalitySectionItems = hos_module_navigation_items();
    ob_start();
    include __DIR__ . '/partials/section_actions.php';
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="space-y-6" data-core-select-engine="native">
    <?php if ($actionOk): ?><div data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($actionMessage ?: 'Operación ejecutada correctamente.'); ?>" class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-emerald-700"><?php echo s($actionMessage ?: 'Operación ejecutada correctamente.'); ?></p></div><?php elseif ($actionError !== ''): ?><div data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s($actionError); ?>" class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-red-700"><?php echo s($actionError); ?></p></div><?php endif; ?>

    <div class="flex justify-end"><form method="post" action="router.php?view=hospitality_ops_comunicaciones&action=process_message_automation" hx-post="router.php?view=hospitality_ops_comunicaciones&action=process_message_automation" hx-target="#main-content" class="inline"><button type="submit" class="bg-tertiary px-4 h-10 rounded-md text-white label-mono text-[10px]">Procesar 24h</button></form></div>

    <section class="grid gap-6 xl:grid-cols-2">
        <div class="rounded-lg border border-secondary/10 bg-surface p-4">
            <h3 class="font-display font-bold text-primary uppercase">Guía de acceso</h3>
            <form method="post" action="router.php?view=hospitality_ops_comunicaciones&action=save_access_guide" hx-post="router.php?view=hospitality_ops_comunicaciones&action=save_access_guide" hx-target="#main-content" class="mt-4 grid gap-3 md:grid-cols-2">
                <div class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm text-primary">Alojamiento operativo</div>
                <select name="unit_id" data-core-select required class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                    <option value="">Unidad</option>
                    <?php foreach ($units as $unit): ?><option value="<?php echo (int) $unit['id']; ?>" <?php echo ($selectedUnitId === (int) $unit['id']) ? 'selected' : ''; ?>><?php echo s((string) $unit['property_name'] . ' · ' . $unit['unit_code']); ?></option><?php endforeach; ?>
                </select>
                <select name="access_mode" data-core-select class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                    <?php foreach (hos_access_guide_mode_options() as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo (($guide['access_mode'] ?? 'manual') === $value) ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?>
                </select>
                <select name="provider_key" data-core-select class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                    <?php foreach (hos_access_provider_options() as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo (($guide['provider_key'] ?? 'manual') === $value) ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?>
                </select>
                <input type="text" name="guide_title" placeholder="Título guía" value="<?php echo s((string) ($guide['guide_title'] ?? '')); ?>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                <input type="text" name="manual_code" placeholder="Código manual / fallback" value="<?php echo s((string) ($guide['manual_code'] ?? '')); ?>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                <input type="text" name="lockbox_location" placeholder="Ubicación llave/caja" value="<?php echo s((string) ($guide['lockbox_location'] ?? '')); ?>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                <input type="text" name="lockbox_code" placeholder="Código caja llaves" value="<?php echo s((string) ($guide['lockbox_code'] ?? '')); ?>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                <input type="text" name="wifi_name" placeholder="WiFi SSID" value="<?php echo s((string) ($guide['wifi_name'] ?? '')); ?>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                <input type="text" name="wifi_password" placeholder="WiFi password" value="<?php echo s((string) ($guide['wifi_password'] ?? '')); ?>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                <input type="url" name="arrival_guide_url" placeholder="URL guía llegada" value="<?php echo s((string) ($guide['arrival_guide_url'] ?? '')); ?>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                <input type="url" name="video_url" placeholder="URL vídeo tutorial" value="<?php echo s((string) ($guide['video_url'] ?? '')); ?>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                <textarea name="photos_json" rows="4" placeholder='["https://.../foto1.jpg","https://.../foto2.jpg"]' class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm md:col-span-2"><?php echo s((string) ($guide['photos_json'] ?? '')); ?></textarea>
                <textarea name="access_instructions_html" rows="6" placeholder="<p>Instrucciones principales...</p>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm md:col-span-2"><?php echo s((string) ($guide['access_instructions_html'] ?? '')); ?></textarea>
                <textarea name="fallback_instructions_html" rows="4" placeholder="<p>Fallback manual...</p>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm md:col-span-2"><?php echo s((string) ($guide['fallback_instructions_html'] ?? '')); ?></textarea>
                <label class="flex items-center gap-2 rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm text-primary md:col-span-2"><input type="checkbox" name="is_active" value="1" <?php echo !isset($guide['is_active']) || (int) ($guide['is_active'] ?? 1) === 1 ? 'checked' : ''; ?>> Guía activa</label>
                <button type="submit" class="rounded-md bg-tertiary px-4 py-2 text-sm font-semibold text-white md:col-span-2">Guardar guía</button>
            </form>
        </div>

        <div class="rounded-lg border border-secondary/10 bg-surface p-4">
            <h3 class="font-display font-bold text-primary uppercase"><?php echo $editTemplate ? 'Editar plantilla' : 'Nueva plantilla'; ?></h3>
            <form method="post" action="router.php?view=hospitality_ops_comunicaciones&action=save_message_template" hx-post="router.php?view=hospitality_ops_comunicaciones&action=save_message_template" hx-target="#main-content" class="mt-4 grid gap-3 md:grid-cols-2">
                <?php if ($editTemplate): ?><input type="hidden" name="id" value="<?php echo (int) $editTemplate['id']; ?>"><?php endif; ?>
                <div class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm text-primary">Plantilla del alojamiento operativo</div>
                <select name="event_key" data-core-select required class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                    <option value="">Evento</option>
                    <?php foreach (hos_message_event_options() as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo (($editTemplate['event_key'] ?? '') === $value) ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?>
                </select>
                <input type="text" name="template_name" required placeholder="Nombre plantilla" value="<?php echo s((string) ($editTemplate['template_name'] ?? '')); ?>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                <select name="channel" data-core-select class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                    <?php foreach (hos_message_channel_options() as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo (($editTemplate['channel'] ?? 'email') === $value) ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?>
                </select>
                <input type="text" name="subject_template" required placeholder="Asunto: Tu acceso a {property_name}" value="<?php echo s((string) ($editTemplate['subject_template'] ?? '')); ?>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm md:col-span-2">
                <textarea name="html_template" rows="8" placeholder="<p>Hola {guest_name}...</p>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm md:col-span-2"><?php echo s((string) ($editTemplate['html_template'] ?? '')); ?></textarea>
                <textarea name="text_template" rows="5" placeholder="Hola {guest_name}..." class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm md:col-span-2"><?php echo s((string) ($editTemplate['text_template'] ?? '')); ?></textarea>
                <label class="flex items-center gap-2 rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm text-primary md:col-span-2"><input type="checkbox" name="is_active" value="1" <?php echo !isset($editTemplate['is_active']) || (int) ($editTemplate['is_active'] ?? 1) === 1 ? 'checked' : ''; ?>> Plantilla activa</label>
                <div class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-xs text-secondary md:col-span-2">Variables: `{guest_name}`, `{property_name}`, `{unit_name}`, `{door_code}`, `{lockbox_code}`, `{lockbox_location}`, `{wifi_name}`, `{wifi_password}`, `{arrival_guide_url}`, `{video_url}`, `{access_instructions}`, `{fallback_instructions}`, `{payment_url}`, `{payment_amount}`, `{payment_currency}`, `{payment_status}`.</div>
                <button type="submit" class="rounded-md bg-tertiary px-4 py-2 text-sm font-semibold text-white md:col-span-2"><?php echo $editTemplate ? 'Guardar plantilla' : 'Crear plantilla'; ?></button>
            </form>
        </div>
    </section>

    <section class="grid gap-6 xl:grid-cols-2">
        <div class="rounded-lg border border-secondary/10 bg-surface p-4">
            <h3 class="font-display font-bold text-primary uppercase">Plantillas</h3>
            <?php ob_start(); ?>
                        <?php foreach ($templateRows as $template): ?>
                            <tr data-core-list-row data-core-list-row-key="<?php echo (int) ($template['id'] ?? 0); ?>" class="transition-colors hover:bg-neutral/50 focus-within:bg-neutral/50">
                                <td data-core-list-column="name" class="px-3 py-3"><?php echo s((string) $template['template_name']); ?></td>
                                <td data-core-list-column="event" class="px-3 py-3"><?php echo s(hos_message_event_options()[(string) $template['event_key']] ?? (string) $template['event_key']); ?></td>
                                <td data-core-list-column="property" class="px-3 py-3"><?php echo (int) ($template['property_id'] ?? 0) > 0 ? (int) $template['property_id'] : 'Global'; ?></td>
                                <td data-core-list-column="status" class="px-3 py-3"><?php echo (int) ($template['is_active'] ?? 0) === 1 ? 'Activa' : 'Inactiva'; ?></td>
                                <td data-core-list-column="actions" class="px-3 py-3"><a href="<?php echo s($baseAdminUrl . '&open_edit_template=' . (int) $template['id']); ?>" hx-get="<?php echo s($baseRouteUrl . '&open_edit_template=' . (int) $template['id'] . ($selectedUnitId > 0 ? '&unit_id=' . $selectedUnitId : '')); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&open_edit_template=' . (int) $template['id']); ?>" class="rounded-md border border-secondary/20 px-2 py-1 text-xs text-primary">Editar</a></td>
                            </tr>
                        <?php endforeach; ?>
            <?php $coreListRowsHtml = trim((string) ob_get_clean()); ?>
            <?php
            $coreListFilterControlsHtml = '';
            $coreListDefinition = new ListDefinition(
                'hospitality-message-templates',
                'Plantillas',
                [
                    new ListColumn('name', 'Nombre', static fn(array $row): string => ''),
                    new ListColumn('event', 'Evento', static fn(array $row): string => ''),
                    new ListColumn('property', 'Propiedad', static fn(array $row): string => ''),
                    new ListColumn('status', 'Estado', static fn(array $row): string => ''),
                    new ListColumn('actions', 'Acción', static fn(array $row): string => '', align: 'right'),
                ],
                search: ListSearch::server('template_q', 'Buscar plantilla o evento', ['template_name', 'event_key', 'channel']),
                sort: new ListSort($templateSortOptions, 'name_asc', 'template_sort'),
                pagination: ListPagination::paged([5, 10, 25], 5, 'template_page', 'template_per_page'),
                navigation: new ListNavigation($baseRouteUrl . ($selectedUnitId > 0 ? '&unit_id=' . $selectedUnitId : ''), $baseAdminUrl . ($selectedUnitId > 0 ? '&unit_id=' . $selectedUnitId : '')),
                surface: new ListSurface('hospitality-message-templates', 'hospitality_ops:comunicaciones:templates:v2', contractVersion: 'v2')
            );
            $coreListState = new ListState(search: $templateSearch, sort: $templateSort, page: $templatePage, perPage: $templatePerPage);
            $coreListResult = new ListResult($templateRows, $templateList['total'], 'No hay plantillas que coincidan con la vista actual.');
            $coreListTableClass = 'min-w-[760px] w-full text-left border-collapse text-sm';
            include __DIR__ . '/../../../views/partials/core_list_complete.php';
            ?>
        </div>

        <div class="rounded-lg border border-secondary/10 bg-surface p-4">
            <h3 class="font-display font-bold text-primary uppercase">Envío manual</h3>
            <form method="post" action="router.php?view=hospitality_ops_comunicaciones&action=send_reservation_message" hx-post="router.php?view=hospitality_ops_comunicaciones&action=send_reservation_message" hx-target="#main-content" class="mt-4 grid gap-3 md:grid-cols-2">
                <select name="reservation_id" data-core-select required class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm md:col-span-2">
                    <option value="">Reserva</option>
                    <?php foreach ($reservations as $reservation): ?><option value="<?php echo (int) $reservation['id']; ?>"><?php echo s((string) $reservation['property_name'] . ' · ' . $reservation['unit_code'] . ' · ' . $reservation['guest_name'] . ' (' . $reservation['checkin_date'] . ' → ' . $reservation['checkout_date'] . ')'); ?></option><?php endforeach; ?>
                </select>
                <select name="template_id" data-core-select required class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm md:col-span-2">
                    <option value="">Plantilla</option>
                    <?php foreach ($templates as $template): ?><option value="<?php echo (int) $template['id']; ?>"><?php echo s((string) $template['template_name'] . ' · ' . (hos_message_event_options()[(string) $template['event_key']] ?? $template['event_key'])); ?></option><?php endforeach; ?>
                </select>
                <button type="submit" class="rounded-md bg-tertiary px-4 py-2 text-sm font-semibold text-white md:col-span-2">Enviar mensaje</button>
            </form>
            <form method="get" action="admin.php" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="mt-3 grid gap-3 md:grid-cols-2">
                <input type="hidden" name="view" value="hospitality_ops_comunicaciones">
                <select name="preview_reservation_id" data-core-select required class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm md:col-span-2">
                    <option value="">Reserva para preview</option>
                    <?php foreach ($reservations as $reservation): ?><option value="<?php echo (int) $reservation['id']; ?>" <?php echo $previewReservationId === (int) $reservation['id'] ? 'selected' : ''; ?>><?php echo s((string) $reservation['property_name'] . ' · ' . $reservation['unit_code'] . ' · ' . $reservation['guest_name']); ?></option><?php endforeach; ?>
                </select>
                <select name="preview_template_id" data-core-select required class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm md:col-span-2">
                    <option value="">Plantilla para preview</option>
                    <?php foreach ($templates as $template): ?><option value="<?php echo (int) $template['id']; ?>" <?php echo $previewTemplateId === (int) $template['id'] ? 'selected' : ''; ?>><?php echo s((string) $template['template_name']); ?></option><?php endforeach; ?>
                </select>
                <input type="hidden" name="unit_id" value="<?php echo (int) $selectedUnitId; ?>">
                <button type="submit" class="rounded-md border border-secondary/20 px-4 py-2 text-sm text-primary md:col-span-2">Ver preview</button>
            </form>

            <?php if (is_array($preview) && (($preview['ok'] ?? false) === true)): ?>
                <div class="mt-4 rounded-lg border border-secondary/10 bg-neutral p-4 space-y-3">
                    <div>
                        <p class="label-mono text-[10px] text-secondary">Asunto renderizado</p>
                        <p class="text-sm text-primary"><?php echo s((string) ($preview['subject'] ?? '')); ?></p>
                    </div>
                    <div>
                        <p class="label-mono text-[10px] text-secondary">Texto</p>
                        <pre class="whitespace-pre-wrap text-xs text-primary"><?php echo s((string) ($preview['text'] ?? '')); ?></pre>
                    </div>
                    <div>
                        <p class="label-mono text-[10px] text-secondary">HTML renderizado</p>
                        <div class="rounded-md border border-secondary/10 bg-surface p-4 text-sm text-primary"><?php echo (string) ($preview['html'] ?? ''); ?></div>
                    </div>
                </div>
            <?php elseif (is_array($preview) && !empty($preview['error'])): ?>
                <div class="mt-4 rounded-md border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-700"><?php echo s((string) $preview['error']); ?></div>
            <?php endif; ?>

            <h4 class="mt-6 font-display font-bold text-primary uppercase text-sm">Últimos envíos</h4>
            <?php ob_start(); ?>
                        <?php foreach ($deliveries as $delivery): ?>
                            <?php
                            $deliveryStatus = $deliveryStatuses[(int) ($delivery['reservation_id'] ?? 0)] ?? null;
                            $isOutdated = (bool) (($deliveryStatus['ok'] ?? false) && ((int) ($deliveryStatus['latest_delivery']['id'] ?? 0) === (int) ($delivery['id'] ?? 0)) && ($deliveryStatus['is_outdated'] ?? false));
                            ?>
                            <tr data-core-list-row data-core-list-row-key="<?php echo (int) ($delivery['id'] ?? 0); ?>" class="transition-colors hover:bg-neutral/50 focus-within:bg-neutral/50">
                                <td data-core-list-column="reservation" class="px-3 py-3"><?php echo s((string) $delivery['guest_name'] . ' · ' . $delivery['unit_code']); ?></td>
                                <td data-core-list-column="template" class="px-3 py-3"><?php echo s((string) ($delivery['template_name'] ?: $delivery['event_key'])); ?></td>
                                <td data-core-list-column="recipient" class="px-3 py-3"><?php echo s((string) $delivery['recipient_contact']); ?></td>
                                <td data-core-list-column="pin" class="px-3 py-3"><?php echo s((string) (($delivery['access_code_last4'] ?? '') !== '' ? '***' . $delivery['access_code_last4'] : '—')); ?></td>
                                <td data-core-list-column="status" class="px-3 py-3"><span class="<?php echo $isOutdated ? 'text-amber-700' : 'text-primary'; ?>"><?php echo s((string) $delivery['status']); ?><?php echo $isOutdated ? ' · PIN desfasado' : ''; ?></span></td>
                                <td data-core-list-column="actions" class="px-3 py-3">
                                    <?php if ((int) ($delivery['template_id'] ?? 0) > 0): ?>
                                        <form method="post" action="router.php?view=hospitality_ops_comunicaciones&action=resend_message_delivery" hx-post="router.php?view=hospitality_ops_comunicaciones&action=resend_message_delivery" hx-target="#main-content" class="inline">
                                            <input type="hidden" name="delivery_id" value="<?php echo (int) $delivery['id']; ?>">
                                            <button type="submit" class="rounded-md border border-violet-500/30 px-2 py-1 text-xs text-violet-700"><?php echo $isOutdated ? 'Reenviar acceso' : 'Reenviar'; ?></button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-secondary text-xs">Sin plantilla</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
            <?php $coreListRowsHtml = trim((string) ob_get_clean()); ?>
            <?php
            $coreListFilterControlsHtml = '';
            $coreListDefinition = new ListDefinition(
                'hospitality-message-deliveries',
                'Últimos envíos',
                [
                    new ListColumn('reservation', 'Reserva', static fn(array $row): string => ''),
                    new ListColumn('template', 'Plantilla', static fn(array $row): string => ''),
                    new ListColumn('recipient', 'Destino', static fn(array $row): string => ''),
                    new ListColumn('pin', 'PIN enviado', static fn(array $row): string => ''),
                    new ListColumn('status', 'Estado', static fn(array $row): string => ''),
                    new ListColumn('actions', 'Acción', static fn(array $row): string => '', align: 'right'),
                ],
                search: ListSearch::disabled('Los envíos muestran la ventana operativa reciente.'),
                sort: ListSort::disabled('La consulta conserva los envíos más recientes.'),
                pagination: ListPagination::disabled('La ventana operativa está limitada a 20 envíos.'),
                navigation: new ListNavigation($baseRouteUrl . ($selectedUnitId > 0 ? '&unit_id=' . $selectedUnitId : ''), $baseAdminUrl . ($selectedUnitId > 0 ? '&unit_id=' . $selectedUnitId : '')),
                surface: new ListSurface('hospitality-message-deliveries', 'hospitality_ops:comunicaciones:deliveries:v2', contractVersion: 'v2')
            );
            $coreListState = new ListState();
            $coreListResult = new ListResult($deliveries, count($deliveries), 'Sin envíos todavía.');
            $coreListTableClass = 'min-w-[920px] w-full text-left border-collapse text-sm';
            include __DIR__ . '/../../../views/partials/core_list_complete.php';
            ?>
        </div>
    </section>
</div>
<?php include __DIR__ . '/partials/uix_contract.php'; ?>
