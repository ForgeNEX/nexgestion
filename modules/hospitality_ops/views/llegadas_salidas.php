<?php
require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);
$result = is_array($module_action_result ?? null) ? $module_action_result : [];
$actionOk = ($result['ok'] ?? null) === true;
$actionError = trim((string) ($result['error'] ?? ''));
$actionMessage = trim((string) ($result['message'] ?? ''));
$today = (string) ($_GET['date'] ?? date('Y-m-d'));
$ops = hos_fetch_arrivals_departures($pdo, $today);
$accessAlerts = hos_fetch_access_change_alerts($pdo, $today);
$accessAlertsByReservation = [];
foreach ($accessAlerts as $alert) {
    $accessAlertsByReservation[(int) ($alert['reservation']['id'] ?? 0)] = $alert;
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Llegadas y salidas';
    $moduleHeroDescription = 'Gestión operativa de Llegadas y salidas.';
    $moduleHeroSectionClass = 'mb-6';
    $hospitalitySectionActive = 'hospitality_ops_llegadas_salidas';
    $hospitalitySectionItems = hos_module_navigation_items();
    ob_start();
    include __DIR__ . '/partials/section_actions.php';
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="space-y-6" data-core-select-engine="native" data-theme-surface="module">
    <?php if ($actionOk): ?><div data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($actionMessage ?: 'Operación ejecutada correctamente.'); ?>" class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-emerald-700"><?php echo s($actionMessage ?: 'Operación ejecutada correctamente.'); ?></p></div><?php elseif ($actionError !== ''): ?><div data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s($actionError); ?>" class="rounded-md border border-red-500/30 bg-red-500/10 px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-red-700"><?php echo s($actionError); ?></p></div><?php endif; ?>
    <form method="get" action="admin.php" class="rounded-lg border border-secondary/10 bg-surface p-4" hx-get="router.php?view=hospitality_ops_llegadas_salidas" hx-target="#main-content" hx-push-url="admin.php?view=hospitality_ops_llegadas_salidas">
        <input type="hidden" name="view" value="hospitality_ops_llegadas_salidas">
        <label class="label-mono text-[10px] text-secondary block mb-2">Fecha operativa</label>
        <div class="flex gap-3">
            <input type="text" name="date" value="<?php echo s($today); ?>" data-core-datepicker data-core-datepicker-placeholder="Fecha" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
            <button type="submit" class="rounded-md bg-tertiary px-4 py-2 text-sm font-semibold text-white">Aplicar</button>
        </div>
    </form>
    <?php if ($accessAlerts): ?>
        <section class="rounded-lg border border-amber-500/20 bg-amber-500/5 p-4">
            <h3 class="font-display font-bold text-primary uppercase">Accesos cambiados pendientes</h3>
            <div class="mt-3 space-y-2">
                <?php foreach (array_slice($accessAlerts, 0, 6) as $alert): ?>
                    <?php $row = $alert['reservation']; ?>
                    <div class="rounded-md border border-amber-500/20 bg-surface px-3 py-2 text-sm">
                        <div class="font-medium text-primary"><?php echo s((string) $row['guest_name'] . ' · ' . $row['property_name'] . ' · ' . $row['unit_code']); ?></div>
                        <div class="text-secondary"><?php echo s((string) $alert['reason_label']); ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
    <section id="hospitality-arrivals-board" class="grid gap-4 lg:grid-cols-3" data-hospitality-arrivals-board="1">
        <?php foreach (['arrivals' => ['Llegadas', 'Llegada prevista', 'bg-emerald-500'], 'departures' => ['Salidas', 'Salida prevista', 'bg-amber-500'], 'active' => ['Estancias activas', 'En alojamiento', 'bg-tertiary']] as $key => [$title, $eyebrow, $accent]): ?>
            <article class="overflow-hidden rounded-xl border border-secondary/10 bg-surface shadow-xs">
                <header class="flex items-center gap-3 border-b border-secondary/10 px-5 py-4">
                    <span class="h-8 w-1 rounded-full <?php echo s($accent); ?>"></span>
                    <div><p class="label-mono text-[9px] text-secondary"><?php echo s(strtoupper($eyebrow)); ?></p><h3 class="mt-1 font-display font-bold text-primary uppercase"><?php echo s($title); ?></h3></div>
                    <span class="ml-auto rounded-full bg-neutral px-2 py-1 text-xs font-semibold text-secondary"><?php echo count($ops[$key]); ?></span>
                </header>
                <div class="space-y-3 p-4">
                    <?php if (!$ops[$key]): ?><p class="text-sm text-secondary">Sin elementos.</p><?php endif; ?>
                    <?php foreach ($ops[$key] as $row): ?>
                        <?php
                            $reservationId = (int) $row['id'];
                            $alert = $accessAlertsByReservation[$reservationId] ?? null;
                            $isDelayedCheckin = !empty($row['is_delayed_checkin']);
                            $latestDelivery = $alert['latest_delivery'] ?? [];
                            $detailAdminUrl = 'admin.php?view=hospitality_ops_estancias&open_detail=' . $reservationId;
                            $detailRouteUrl = 'router.php?view=hospitality_ops_estancias&open_detail=' . $reservationId;
                            $time = $key === 'departures' ? (string) ($row['departure_time_expected'] ?? '') : (string) ($row['arrival_time_expected'] ?? '');
                            $pdfPayload = ['id' => $reservationId, 'guest' => (string) ($row['guest_name'] ?? ''), 'property' => (string) ($row['property_name'] ?? ''), 'unit' => (string) ($row['unit_code'] ?? ''), 'unit_name' => (string) ($row['unit_name'] ?? ''), 'checkin' => (string) ($row['checkin_date'] ?? ''), 'checkout' => (string) ($row['checkout_date'] ?? ''), 'arrival' => (string) ($row['arrival_time_expected'] ?? ''), 'departure' => (string) ($row['departure_time_expected'] ?? ''), 'status' => (string) ($row['status'] ?? '')];
                        ?>
                        <article class="rounded-lg border border-secondary/10 bg-neutral/30 p-4 transition hover:border-tertiary/30 hover:bg-surface">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-1.5"><a href="<?php echo s($detailAdminUrl); ?>" hx-get="<?php echo s($detailRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($detailAdminUrl); ?>" class="truncate font-display text-lg font-bold text-primary underline decoration-tertiary/30 underline-offset-4 hover:text-tertiary"><?php echo s((string) $row['guest_name']); ?></a><button type="button" data-core-pines-tooltip="1" data-tooltip-placement="top" data-tooltip-content="Abrir ficha completa de la reserva" aria-label="Información de la reserva" class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full border border-secondary/20 text-[10px] text-secondary hover:text-tertiary">i</button></div>
                                    <p class="mt-1 text-sm text-secondary"><?php echo s((string) $row['property_name'] . ' · ' . $row['unit_code'] . ' · ' . $row['unit_name']); ?></p>
                                </div>
                                <span class="shrink-0 rounded-full border border-secondary/15 bg-surface px-2 py-1 text-[10px] font-semibold uppercase tracking-[.12em] text-secondary"><?php echo s(str_replace('_', ' ', (string) $row['status'])); ?></span>
                            </div>
                            <div class="mt-4 grid grid-cols-2 gap-2 text-xs">
                                <div class="rounded-md border border-secondary/10 bg-surface px-3 py-2"><p class="label-mono text-[9px] text-secondary">ENTRADA</p><p class="mt-1 font-semibold text-primary"><?php echo s((string) $row['checkin_date']); ?> · <?php echo s((string) $row['arrival_time_expected']); ?></p></div>
                                <div class="rounded-md border border-secondary/10 bg-surface px-3 py-2"><p class="label-mono text-[9px] text-secondary">SALIDA</p><p class="mt-1 font-semibold text-primary"><?php echo s((string) $row['checkout_date']); ?> · <?php echo s((string) $row['departure_time_expected']); ?></p></div>
                            </div>
                            <?php if ($isDelayedCheckin): ?>
                                <div class="mt-3 rounded-md border border-red-500/20 bg-red-500/5 px-3 py-2 text-xs font-semibold text-red-700">Llegada retrasada: la hora prevista de check-in ya ha pasado.</div>
                            <?php endif; ?>
                            <?php if ($alert): ?>
                                <div class="mt-3 rounded-md border border-amber-500/20 bg-amber-500/5 px-3 py-2 text-xs text-amber-700"><?php echo s((string) $alert['reason_label']); ?> · <?php echo s((string) ('PIN actual ***' . (($alert['current_code_last4'] ?? '') ?: '—') . ' / enviado ***' . (($alert['sent_code_last4'] ?? '') ?: '—'))); ?></div>
                            <?php endif; ?>
                            <div class="mt-4 flex flex-wrap items-center gap-2">
                            <a href="<?php echo s($detailAdminUrl); ?>" hx-get="<?php echo s($detailRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($detailAdminUrl); ?>" class="rounded-md border border-tertiary/30 bg-surface px-3 py-2 text-xs font-semibold text-tertiary">Ver ficha</a>
                            <button type="button" data-hospitality-arrival-pdf="1" data-hospitality-arrival-pdf-payload="<?php echo s((string) json_encode($pdfPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>" data-core-pines-tooltip="1" data-tooltip-placement="top" data-tooltip-content="Descargar ficha operativa en PDF" class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-secondary/20 bg-surface text-secondary hover:border-tertiary/30 hover:text-tertiary" aria-label="Descargar PDF"><svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12m0 0 4-4m-4 4-4-4M5 21h14"/></svg></button>
                            <?php if ($key === 'arrivals' && in_array((string) $row['status'], ['confirmed', 'in_progress'], true)): ?>
                                <form method="post" action="router.php?view=hospitality_ops_llegadas_salidas&action=complete_checkin" hx-post="router.php?view=hospitality_ops_llegadas_salidas&action=complete_checkin" hx-target="#main-content" class="inline-block">
                                    <input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
                                    <button type="submit" class="rounded-md border border-emerald-500/30 px-2 py-1 text-xs text-emerald-700">Check-in</button>
                                </form>
                            <?php elseif ($key === 'departures' && in_array((string) $row['status'], ['in_progress', 'checked_in'], true)): ?>
                                <form method="post" action="router.php?view=hospitality_ops_llegadas_salidas&action=complete_checkout" hx-post="router.php?view=hospitality_ops_llegadas_salidas&action=complete_checkout" hx-target="#main-content" class="mt-2 inline-block">
                                    <input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
                                    <button type="submit" class="rounded-md border border-amber-500/30 px-2 py-1 text-xs text-amber-700">Check-out</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($alert && (int) ($latestDelivery['id'] ?? 0) > 0): ?>
                                <form method="post" action="router.php?view=hospitality_ops_llegadas_salidas&action=resend_message_delivery" hx-post="router.php?view=hospitality_ops_llegadas_salidas&action=resend_message_delivery" hx-target="#main-content" class="mt-2 inline-block">
                                    <input type="hidden" name="delivery_id" value="<?php echo (int) $latestDelivery['id']; ?>">
                                    <button type="submit" class="rounded-md border border-violet-500/30 px-2 py-1 text-xs text-violet-700">Reenviar acceso</button>
                                </form>
                            <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
</div>
<script data-fragment-script="hospitality-arrivals-pdf">
(function () {
    var root = document.getElementById('hospitality-arrivals-board');
    if (!root || root.dataset.pdfMounted === '1') return;
    root.dataset.pdfMounted = '1';
    var ensurePdf = function () {
        if (window.jspdf && typeof window.jspdf.jsPDF === 'function') return Promise.resolve();
        return new Promise(function (resolve, reject) {
            var existing = document.querySelector('script[data-hospitality-jspdf="1"]');
            if (existing) { if (existing.dataset.loaded === '1') { resolve(); return; } existing.addEventListener('load', resolve, {once:true}); existing.addEventListener('error', reject, {once:true}); return; }
            var script = document.createElement('script'); script.src = 'assets/vendor/jspdf/jspdf.umd.min.js?v=1'; script.dataset.hospitalityJspdf = '1'; script.onload = function () { script.dataset.loaded = '1'; resolve(); }; script.onerror = reject; document.head.appendChild(script);
        });
    };
    root.addEventListener('click', function (event) {
        var trigger = event.target.closest('[data-hospitality-arrival-pdf="1"]'); if (!trigger) return;
        var item = {}; try { item = JSON.parse(trigger.getAttribute('data-hospitality-arrival-pdf-payload') || '{}'); } catch (error) { return; }
        ensurePdf().then(function () {
            var doc = new window.jspdf.jsPDF({unit:'mm', format:'a4'});
            doc.setFontSize(18); doc.text('Ficha operativa de reserva', 18, 20);
            doc.setFontSize(11);
            [['Huésped', item.guest], ['Alojamiento', item.property], ['Habitación', (item.unit || '') + ' · ' + (item.unit_name || '')], ['Entrada', (item.checkin || '') + ' · ' + (item.arrival || '')], ['Salida', (item.checkout || '') + ' · ' + (item.departure || '')], ['Estado', String(item.status || '').replace(/_/g, ' ')], ['Reserva', '#' + String(item.id || '')]].forEach(function (line, index) { doc.text(line[0] + ': ' + line[1], 18, 38 + index * 10); });
            doc.setFontSize(8); doc.text('Documento operativo. Los códigos de acceso no se incluyen por seguridad.', 18, 118);
            doc.save('reserva-' + String(item.id || 'ficha') + '.pdf');
        }).catch(function () { window.alert('No se pudo cargar el motor PDF.'); });
    });
    window.CorePines?.mountTooltips?.(root);
})();
</script>
