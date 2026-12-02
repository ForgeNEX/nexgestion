<?php
/**
 * Orden de trabajo y flujo operativo · configuración del flujo de la empresa.
 * Fases: renombrar, añadir, borrar, reordenar y decidir sus reglas y a qué
 * estado del taller corresponden (kanban, seguimiento público y avisos).
 */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/orden_flujo.php';

gt_workshop_ensure_operational_schema($pdo);
gtot_ensure_schema($pdo);

$gtotOk = null;
$gtotError = null;
$gtotMensaje = '';
if (isset($module_action_result) && is_array($module_action_result)) {
    $gtotOk = ($module_action_result['ok'] ?? false) === true;
    $gtotError = $module_action_result['error'] ?? null;
    $gtotMensaje = (string) ($module_action_result['message'] ?? '');
}

$gtotFases = gtot_fases($pdo, true);
$gtotEstados = gtot_estados_taller($pdo);
$gtotAjustes = gtot_ajustes($pdo);
$gtotEnFase = [];
try {
    foreach ($pdo->query("SELECT f.fase, COUNT(*) AS n FROM mod_gt_ot_ordenes f INNER JOIN mod_gt_work_orders o ON o.id = f.work_order_id WHERE o.status <> 'entregado' GROUP BY f.fase")->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
        $gtotEnFase[(string) $r['fase']] = (int) $r['n'];
    }
} catch (Throwable $e) {
    $gtotEnFase = [];
}
$gtotHayFinal = array_filter($gtotFases, static fn ($f) => !empty($f['final'])) !== [];
$gtotLigadas = [];
foreach ($gtotFases as $f) {
    $gtotLigadas[(string) $f['status']] = true;
}
$gtotSinFase = array_diff_key($gtotEstados, $gtotLigadas, ['esperando_piezas' => true]);

$gtotAct = static fn (string $op): string => 'router.php?view=gtot_ajustes&action=ot_' . $op;
$gtotHx = static function (string $op) use ($gtotAct): string {
    $u = s($gtotAct($op));
    return 'method="post" action="' . $u . '" hx-post="' . $u . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gtot_ajustes"';
};
$gtotNav = static fn (string $router, string $admin): string => 'href="' . s($admin) . '" hx-get="' . s($router) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="' . s($admin) . '"';
$gtotLabel = 'block ' . ui_field_label_classes('sm');
$gtotInput = ui_field_classes('text');
$gtotSelect = ui_field_classes('select');
$gtotBtn = ui_button_classes('primary', 'sm') . ' inline-flex items-center gap-2';
$gtotBtn2 = ui_button_classes('secondary', 'sm') . ' inline-flex items-center gap-2';
$gtotCard = 'bg-surface rounded-lg border border-secondary/10 p-5 space-y-4';
$gtotReglas = [
    'req_autorizacion' => ['Exige autorización del cliente', 'No se entra sin autorización registrada, presupuesto aprobado en el portal o trabajos preautorizados.'],
    'req_terminado' => ['Exige trabajo terminado', 'Sin tareas abiertas, sin piezas pendientes y con el checklist final completo.'],
    'req_factura' => ['Exige factura o motivo', 'Nº de factura o motivo de cierre sin factura registrado en Cierre.'],
];
$gtotCamposFase = static function (array $f, string $idp) use ($gtotEstados, $gtotReglas, $gtotLabel, $gtotInput, $gtotSelect): string {
    ob_start(); ?>
    <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
        <div><label class="<?php echo s($gtotLabel); ?>" for="<?php echo s($idp); ?>-label">Nombre</label><input id="<?php echo s($idp); ?>-label" name="label" required maxlength="80" value="<?php echo s((string) ($f['label'] ?? '')); ?>" class="<?php echo s($gtotInput); ?>"></div>
        <div><label class="<?php echo s($gtotLabel); ?>" for="<?php echo s($idp); ?>-hint">Descripción corta</label><input id="<?php echo s($idp); ?>-hint" name="hint" maxlength="160" value="<?php echo s((string) ($f['hint'] ?? '')); ?>" class="<?php echo s($gtotInput); ?>"></div>
        <div data-guia="ajustes-estado"><label class="<?php echo s($gtotLabel); ?>" for="<?php echo s($idp); ?>-estado">Estado del taller</label>
            <select id="<?php echo s($idp); ?>-estado" name="estado_taller" class="<?php echo s($gtotSelect); ?>">
                <?php foreach ($gtotEstados as $k => $l): ?><option value="<?php echo s($k); ?>" <?php echo (string) ($f['estado_taller'] ?? 'recibido') === $k ? 'selected' : ''; ?>><?php echo s($l); ?></option><?php endforeach; ?>
            </select></div>
        <div><label class="<?php echo s($gtotLabel); ?>" for="<?php echo s($idp); ?>-icon">Icono</label><input id="<?php echo s($idp); ?>-icon" name="icon" maxlength="40" value="<?php echo s((string) ($f['icon'] ?? '')); ?>" placeholder="wrench, receipt…" class="<?php echo s($gtotInput); ?>"></div>
        <div data-guia="ajustes-reglas" class="md:col-span-4 flex flex-wrap gap-x-6 gap-y-2">
            <?php foreach ($gtotReglas as $k => [$titulo, $ayuda]): ?>
                <label class="inline-flex items-start gap-2 text-xs text-primary max-w-xs" title="<?php echo s($ayuda); ?>">
                    <input type="checkbox" name="<?php echo s($k); ?>" value="1" <?php echo (int) ($f[$k] ?? 0) === 1 ? 'checked' : ''; ?> class="mt-0.5">
                    <span><?php echo s($titulo); ?><span class="block text-[10px] text-secondary"><?php echo s($ayuda); ?></span></span>
                </label>
            <?php endforeach; ?>
        </div>
    </div>
    <?php return (string) ob_get_clean();
};
?>
<div class="space-y-5" data-module-root="gestion_taller">
    <?php if ($gtotOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($gtotMensaje !== '' ? $gtotMensaje : 'Guardado.'); ?>"><p class="label-mono text-[10px] text-emerald-700" data-feedback-text="1"><?php echo s($gtotMensaje !== '' ? $gtotMensaje : 'Guardado.'); ?></p></div>
    <?php elseif ($gtotError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $gtotError); ?>"><p class="label-mono text-[10px] text-red-700" data-feedback-text="1"><?php echo s((string) $gtotError); ?></p></div>
    <?php endif; ?>

    <?php ob_start(); ?>
    <a data-guia="ajustes-volver" <?php echo $gtotNav('router.php?view=gtot_flujo', 'admin.php?view=gtot_flujo'); ?> class="<?php echo s($gtotBtn2); ?>">Volver al flujo</a>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Flujo de órdenes · Ajustes';
    $moduleHeroDescription = 'Adapta las fases al flujo de tu taller: cambia nombres, añade o borra fases, reordénalas y decide qué exige cada una.';
    require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gtot_ajustes'); include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <?php if (!$gtotHayFinal): ?>
        <div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-amber-700">Ninguna fase está ligada al estado «Entregado»: las órdenes no podrán cerrarse desde el flujo.</p></div>
    <?php endif; ?>
    <?php if ($gtotSinFase !== []): ?>
        <div class="bg-neutral/40 border border-secondary/15 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-secondary">Estados del taller sin fase: <?php echo s(implode(', ', $gtotSinFase)); ?>. Si otra sección (Órdenes activas, la app) pone una orden en ellos, en el flujo se queda en su fase actual.</p></div>
    <?php endif; ?>

    <section data-guia="ajustes-fases" class="<?php echo s($gtotCard); ?>">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div><p class="label-mono text-[10px] text-secondary">Flujo de la empresa</p><h3 class="font-display font-bold text-primary uppercase tracking-tight">Fases (<?php echo count($gtotFases); ?>)</h3>
                <p class="text-xs text-secondary mt-1">Las reglas se comprueban al avanzar, también si se salta de golpe varias fases. Retroceder es libre indicando el motivo.</p></div>
            <form data-guia="ajustes-restablecer" <?php echo $gtotHx('fases_restablecer'); ?> hx-confirm="¿Volver a las 8 fases de partida? Se pierden los cambios del flujo; las órdenes se recolocan según su estado.">
                <button type="submit" class="<?php echo s($gtotBtn2); ?>">Restablecer fases de partida</button>
            </form>
        </div>
        <ol class="space-y-2">
            <?php $i = 0; $n = count($gtotFases); foreach ($gtotFases as $slug => $f): $i++; $enEsta = (int) ($gtotEnFase[$slug] ?? 0); $idp = 'gtot-f-' . preg_replace('/[^a-z_]/', '', (string) $slug); ?>
                <li class="rounded-md border border-secondary/15 bg-neutral/30 p-3">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-tertiary/15 text-tertiary text-xs font-bold"><?php echo $i; ?></span>
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-primary"><?php echo s((string) $f['label']); ?> <span class="label-mono text-[9px] text-secondary">→ <?php echo s($gtotEstados[(string) $f['status']] ?? (string) $f['status']); ?></span></p>
                                <p class="text-[11px] text-secondary"><?php echo s((string) ($f['hint'] ?? '')); ?>
                                    <?php foreach ($gtotReglas as $k => [$titulo]): if ((int) ($f[$k] ?? 0) === 1): ?><span class="ml-1 rounded border border-tertiary/30 px-1 label-mono text-[8px] text-tertiary"><?php echo s($titulo); ?></span><?php endif; endforeach; ?>
                                    <?php if ($enEsta > 0): ?><span class="ml-1 label-mono text-[9px] text-secondary">· <?php echo $enEsta; ?> orden(es) activas</span><?php endif; ?>
                                </p>
                            </div>
                        </div>
                        <div data-guia="ajustes-mover" class="flex items-center gap-1">
                            <form <?php echo $gtotHx('fase_mover'); ?>><input type="hidden" name="slug" value="<?php echo s((string) $slug); ?>"><input type="hidden" name="direccion" value="arriba"><button type="submit" <?php echo $i === 1 ? 'disabled' : ''; ?> class="<?php echo s($gtotBtn2); ?> disabled:opacity-40" aria-label="Subir <?php echo s((string) $f['label']); ?>">↑</button></form>
                            <form <?php echo $gtotHx('fase_mover'); ?>><input type="hidden" name="slug" value="<?php echo s((string) $slug); ?>"><input type="hidden" name="direccion" value="abajo"><button type="submit" <?php echo $i === $n ? 'disabled' : ''; ?> class="<?php echo s($gtotBtn2); ?> disabled:opacity-40" aria-label="Bajar <?php echo s((string) $f['label']); ?>">↓</button></form>
                        </div>
                    </div>
                    <details data-guia="ajustes-editar" class="mt-2">
                        <summary class="cursor-pointer label-mono text-[10px] text-tertiary">Editar o borrar</summary>
                        <form <?php echo $gtotHx('fase_guardar'); ?> class="mt-3 space-y-3">
                            <input type="hidden" name="slug_original" value="<?php echo s((string) $slug); ?>">
                            <?php echo $gtotCamposFase($f, $idp); ?>
                            <button type="submit" class="<?php echo s($gtotBtn); ?>">Guardar fase</button>
                        </form>
                        <form <?php echo $gtotHx('fase_borrar'); ?> hx-confirm="¿Borrar la fase «<?php echo s((string) $f['label']); ?>» del flujo?" class="mt-3 flex flex-wrap items-end gap-3 border-t border-secondary/10 pt-3">
                            <input type="hidden" name="slug" value="<?php echo s((string) $slug); ?>">
                                                            <div><label class="<?php echo s($gtotLabel); ?>" for="<?php echo s($idp); ?>-dest">Las órdenes que estén en ella pasan a</label>
                                    <select id="<?php echo s($idp); ?>-dest" name="destino" class="<?php echo s($gtotSelect); ?>">
                                        <?php foreach ($gtotFases as $s2 => $f2): if ($s2 === $slug) { continue; } ?><option value="<?php echo s((string) $s2); ?>"><?php echo s((string) $f2['label']); ?></option><?php endforeach; ?>
                                    </select></div>
                            <button type="submit" <?php echo $n <= 1 ? 'disabled' : ''; ?> class="<?php echo s($gtotBtn2); ?> text-red-700 disabled:opacity-40">Borrar fase</button>
                        </form>
                    </details>
                </li>
            <?php endforeach; ?>
        </ol>
    </section>

    <section data-guia="ajustes-anadir" class="<?php echo s($gtotCard); ?>">
        <div><p class="label-mono text-[10px] text-secondary">Flujo de la empresa</p><h3 class="font-display font-bold text-primary uppercase tracking-tight">Añadir fase</h3></div>
        <form <?php echo $gtotHx('fase_guardar'); ?> class="space-y-3">
            <?php echo $gtotCamposFase(['estado_taller' => 'reparando'], 'gtot-fnueva'); ?>
            <div class="flex flex-wrap items-end gap-3">
                <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-fnueva-pos">Posición</label>
                    <select id="gtot-fnueva-pos" name="despues_de" class="<?php echo s($gtotSelect); ?>">
                        <option value="">Al final</option>
                        <option value="__inicio">Al principio</option>
                        <?php foreach ($gtotFases as $s2 => $f2): ?><option value="<?php echo s((string) $s2); ?>">Después de «<?php echo s((string) $f2['label']); ?>»</option><?php endforeach; ?>
                    </select></div>
                <button type="submit" class="<?php echo s($gtotBtn); ?>">Añadir fase</button>
            </div>
        </form>
    </section>

    <section data-guia="ajustes-valores" class="<?php echo s($gtotCard); ?>">
        <div><p class="label-mono text-[10px] text-secondary">Orden de trabajo</p><h3 class="font-display font-bold text-primary uppercase tracking-tight">Valores por defecto</h3></div>
        <form <?php echo $gtotHx('ajustes_guardar'); ?> class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div data-guia="ajustes-globales" class="md:col-span-3 rounded-md border border-secondary/15 bg-neutral/30 px-3 py-3">
                <label class="inline-flex items-start gap-2 text-sm text-primary">
                    <input type="checkbox" name="reglas_globales" value="1" <?php echo !empty($gtotAjustes['reglas_globales']) ? 'checked' : ''; ?> class="mt-1">
                    <span>Aplicar las reglas del flujo en todo el taller
                        <span class="block text-xs text-secondary">Órdenes activas, la ficha de la orden y la app del personal tampoco podrán saltarse las reglas de las fases (autorización, trabajo terminado, factura). Déjalo apagado si el taller no trabaja con el flujo operativo: esas secciones funcionan igual que siempre.</span>
                    </span>
                </label>
            </div>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-aj-iva">Impuesto por defecto (%)</label><input id="gtot-aj-iva" name="iva_pct" value="<?php echo s((string) $gtotAjustes['iva_pct']); ?>" class="<?php echo s($gtotInput); ?>"></div>
            <div><label class="<?php echo s($gtotLabel); ?>" for="gtot-aj-tarifa">Tarifa hora al imputar tareas (€)</label><input id="gtot-aj-tarifa" name="tarifa_hora" value="<?php echo s((string) $gtotAjustes['tarifa_hora']); ?>" class="<?php echo s($gtotInput); ?>"></div>
            <div class="md:col-span-3"><label class="<?php echo s($gtotLabel); ?>" for="gtot-aj-check">Checklist de control final (un punto por línea)</label>
                <textarea id="gtot-aj-check" name="checklist" rows="7" class="<?php echo s(ui_field_classes('textarea')); ?>"><?php echo s(implode("\n", array_values((array) $gtotAjustes['checklist']))); ?></textarea></div>
            <div class="md:col-span-3"><button type="submit" class="<?php echo s($gtotBtn); ?>">Guardar valores</button></div>
        </form>
    </section>
</div>
