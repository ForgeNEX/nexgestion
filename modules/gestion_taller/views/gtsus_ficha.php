<?php
/**
 * Sustitución coche · ficha de la cesión (alta, edición, firma, devolución e impresión).
 *
 * A la izquierda, el documento: quién y qué, entrega, estado del vehículo,
 * observaciones, condiciones y firma del cliente. A la derecha, el estado de
 * la cesión, el documento para imprimir (firma en papel) y la devolución.
 */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/sustitucion.php';

gtsus_ensure_schema($pdo);
$gtsusRes = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$gtsusId = (int) ($_GET['id'] ?? 0);
if ($gtsusId <= 0 && $gtsusRes !== null && ($gtsusRes['ok'] ?? false) === true) {
    $gtsusId = (int) ($gtsusRes['id'] ?? 0);
}
if ($gtsusId <= 0) {
    $gtsusId = (int) ($_POST['cesion_id'] ?? 0);
}
$gtsusC = $gtsusId > 0 ? gtsus_cesion($pdo, $gtsusId) : null;
if ($gtsusId > 0 && $gtsusC === null) {
    echo '<div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700">No se encontró la cesión.</p></div>';
    return;
}
$gtsusError = $gtsusRes !== null && ($gtsusRes['ok'] ?? false) !== true ? (string) ($gtsusRes['error'] ?? 'No se pudo guardar.') : null;
$gtsusOk = $gtsusRes !== null && ($gtsusRes['ok'] ?? false) === true ? (string) ($gtsusRes['message'] ?? 'Guardado.') : '';
// Con error se repinta lo que escribió el usuario (salvo la firma, que se vuelve a pedir).
$gtsusD = $gtsusC ?? [];
if ($gtsusError !== null && $_POST !== [] && ($_GET['action'] ?? '') === 'sus_guardar') {
    $gtsusD = array_merge($gtsusD, array_diff_key($_POST, ['firma_cliente' => 1]));
}
$gtsusAj = gtsus_ajustes($pdo);
$gtsusEmpresa = gtdoc_empresa($pdo);
$gtsusVehiculos = gtsus_vehiculos($pdo);
$gtsusSinMarcados = $gtsusVehiculos === [];
if ($gtsusSinMarcados) {
    $gtsusVehiculos = gtsus_vehiculos($pdo, true);
}
$gtsusClientes = [];
try {
    $gtsusClientes = $pdo->query('SELECT id, name FROM clients ORDER BY name LIMIT 3000')->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
}
$gtsusOrdenes = gtsus_ordenes_abiertas($pdo, (int) ($gtsusD['work_order_id'] ?? ($_GET['work_order_id'] ?? 0)));
$gtsusDep = gtsus_deposito_opciones();
$gtsusNeu = gtsus_neumaticos_opciones();

$gtsusEntrega = (string) ($gtsusD['entrega_at'] ?? '');
$gtsusFecha = (string) ($gtsusD['entrega_fecha'] ?? ($gtsusEntrega !== '' ? substr($gtsusEntrega, 0, 10) : date('Y-m-d')));
$gtsusHora = (string) ($gtsusD['entrega_hora'] ?? ($gtsusEntrega !== '' ? substr($gtsusEntrega, 11, 5) : date('H:i')));
$gtsusClientSel = (int) ($gtsusD['client_id'] ?? ($_GET['client_id'] ?? 0));
$gtsusOrdenSel = (int) ($gtsusD['work_order_id'] ?? ($_GET['work_order_id'] ?? 0));
if ($gtsusClientSel <= 0 && $gtsusOrdenSel > 0) {
    foreach ($gtsusOrdenes as $o) {
        if ((int) $o['id'] === $gtsusOrdenSel) {
            $gtsusClientSel = (int) $o['client_id'];
        }
    }
}
$gtsusVehSel = (int) ($gtsusD['vehicle_id'] ?? ($_GET['vehicle_id'] ?? 0));
$gtsusDevuelto = $gtsusC !== null && (int) $gtsusC['devuelto'] === 1;
$gtsusFirmada = $gtsusC !== null && (string) ($gtsusC['firma_cliente'] ?? '') !== '';

$gtsusUrl = static fn (string $op): string => s('router.php?view=gtsus_ficha' . ($gtsusId > 0 ? '&id=' . $gtsusId : '') . '&action=' . $op);
$gtsusForm = static fn (string $op): string => 'method="post" action="' . $gtsusUrl($op) . '" hx-post="' . $gtsusUrl($op) . '" hx-target="#main-content" hx-swap="innerHTML"';
$gtsusLabel = 'block ' . ui_field_label_classes('sm');
$gtsusCard = 'bg-surface rounded-lg border border-secondary/10 p-5 space-y-4';
$gtsusPaso = static fn (int $n, string $titulo, string $sub = ''): string => '<div class="flex items-start gap-3"><span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-tertiary/10 text-tertiary font-display font-bold text-sm">' . $n . '</span><div><h3 class="font-display font-bold text-primary uppercase tracking-tight">' . s($titulo) . '</h3>' . ($sub !== '' ? '<p class="text-xs text-secondary">' . s($sub) . '</p>' : '') . '</div></div>';
$gtsusNav = static fn (string $view): string => 'href="admin.php?view=' . s($view) . '" hx-get="router.php?view=' . s($view) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=' . s($view) . '"';
$gtsusChips = static function (string $name, array $opciones, string $sel): string {
    $h = '<div class="flex flex-wrap gap-2" role="radiogroup">';
    foreach ($opciones as $k => $l) {
        $h .= '<label class="cursor-pointer rounded-md border border-secondary/20 px-3 py-1.5 text-sm text-secondary has-[:checked]:border-tertiary/50 has-[:checked]:bg-tertiary/10 has-[:checked]:text-tertiary">'
            . '<input type="radio" class="sr-only" name="' . s($name) . '" value="' . s($k) . '"' . ($sel === (string) $k ? ' checked' : '') . '>' . s($l) . '</label>';
    }
    return $h . '</div>';
};
?>
<div class="space-y-5" data-module-root="gestion_taller" data-gtsus-ficha="<?php echo $gtsusId; ?>">
    <?php if ($gtsusError !== null): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s($gtsusError); ?>"><p class="label-mono text-[10px] text-red-700" data-feedback-text="1"><?php echo s($gtsusError); ?></p></div>
    <?php elseif ($gtsusOk !== ''): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($gtsusOk); ?>"><p class="label-mono text-[10px] text-emerald-700" data-feedback-text="1"><?php echo s($gtsusOk); ?></p></div>
    <?php endif; ?>

    <?php ob_start(); ?>
    <a <?php echo $gtsusNav('gtsus_lista'); ?> data-guia="sus-volver" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Volver a cesiones</a>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = $gtsusC ? 'Cesión ' . (string) $gtsusC['numero'] : 'Nueva cesión de vehículo';
    $moduleHeroDescription = $gtsusC
        ? trim((string) $gtsusC['plate'] . ' · ' . (string) $gtsusC['brand'] . ' ' . (string) $gtsusC['model']) . ' cedido a ' . (string) $gtsusC['client_name']
        : 'Documento de cesión del coche de sustitución: se firma en pantalla o se imprime para firmarlo en papel.';
    require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gtsus_ficha'); include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-5 items-start">
        <form <?php echo $gtsusForm('sus_guardar'); ?> class="xl:col-span-2 space-y-4" data-gtsus-form="1">
            <?php if ($gtsusId > 0): ?><input type="hidden" name="cesion_id" value="<?php echo $gtsusId; ?>"><?php endif; ?>

            <section class="<?php echo s($gtsusCard); ?>" data-guia="sus-paso-cliente">
                <?php echo $gtsusPaso(1, 'Cliente y vehículo', 'A quién se cede y qué coche se lleva.'); ?>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="gtsus-cliente" class="<?php echo s($gtsusLabel); ?>">Cliente *</label>
                        <select id="gtsus-cliente" name="client_id" required data-core-select data-core-select-search="true" class="<?php echo s(ui_field_classes('select')); ?>">
                            <option value="">Elegir cliente…</option>
                            <?php foreach ($gtsusClientes as $c): ?><option value="<?php echo (int) $c['id']; ?>" <?php echo $gtsusClientSel === (int) $c['id'] ? 'selected' : ''; ?>><?php echo s((string) $c['name']); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="gtsus-vehiculo" class="<?php echo s($gtsusLabel); ?>">Vehículo de sustitución *</label>
                        <select id="gtsus-vehiculo" name="vehicle_id" required data-core-select data-core-select-search="true" class="<?php echo s(ui_field_classes('select')); ?>">
                            <option value="">Elegir vehículo…</option>
                            <?php foreach ($gtsusVehiculos as $v):
                                $ocupado = (int) $v['cedido'] > 0 && (int) $v['cedido'] !== $gtsusId; ?>
                                <option value="<?php echo (int) $v['id']; ?>" data-km="<?php echo (int) ($v['mileage'] ?? 0); ?>" <?php echo $gtsusVehSel === (int) $v['id'] ? 'selected' : ''; ?> <?php echo $ocupado ? 'disabled' : ''; ?>><?php echo s(trim((string) $v['plate'] . ' · ' . (string) $v['brand'] . ' ' . (string) $v['model']) . ($ocupado ? ' — cedido' : '')); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($gtsusSinMarcados): ?>
                            <p class="mt-1 text-xs text-amber-700">Aún no hay coches de sustitución: se muestran todos los vehículos. Añádelos en <a <?php echo $gtsusNav('gtsus_lista'); ?> class="underline">Sustitución coche</a> o en la ficha del vehículo («Usar como coche de sustitución»).</p>
                        <?php endif; ?>
                    </div>
                    <div class="md:col-span-2">
                        <label for="gtsus-orden" class="<?php echo s($gtsusLabel); ?>">Orden de trabajo del coche del cliente (opcional)</label>
                        <select id="gtsus-orden" name="work_order_id" class="<?php echo s(ui_field_classes('select')); ?>">
                            <option value="">Sin orden asociada</option>
                            <?php foreach ($gtsusOrdenes as $o): ?><option value="<?php echo (int) $o['id']; ?>" data-cliente="<?php echo (int) $o['client_id']; ?>" <?php echo $gtsusOrdenSel === (int) $o['id'] ? 'selected' : ''; ?>><?php echo s(($o['numero'] ?? '#' . $o['id']) . ' · ' . trim((string) $o['plate'] . ' ' . (string) $o['brand'] . ' ' . (string) $o['model'])); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </section>

            <section class="<?php echo s($gtsusCard); ?>" data-guia="sus-paso-entrega">
                <?php echo $gtsusPaso(2, 'Entrega', 'Cuándo se lo lleva y con cuántos kilómetros.'); ?>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div><label for="gtsus-fecha" class="<?php echo s($gtsusLabel); ?>">Fecha *</label><input id="gtsus-fecha" type="date" name="entrega_fecha" required value="<?php echo s($gtsusFecha); ?>" class="<?php echo s(ui_field_classes('text')); ?>"></div>
                    <div><label for="gtsus-hora" class="<?php echo s($gtsusLabel); ?>">Hora *</label><input id="gtsus-hora" type="time" name="entrega_hora" required value="<?php echo s($gtsusHora); ?>" class="<?php echo s(ui_field_classes('text')); ?>"></div>
                    <div><label for="gtsus-km" class="<?php echo s($gtsusLabel); ?>">Km a la entrega</label><input id="gtsus-km" name="km_entrega" inputmode="numeric" value="<?php echo s((string) ($gtsusD['km_entrega'] ?? '')); ?>" placeholder="Km del cuadro" class="<?php echo s(ui_field_classes('text')); ?>" data-gtsus-km="1"></div>
                </div>
            </section>

            <section class="<?php echo s($gtsusCard); ?>" data-guia="sus-paso-estado">
                <?php echo $gtsusPaso(3, 'Estado del vehículo', 'Cómo sale del taller, para comparar a la vuelta.'); ?>
                <div class="space-y-4">
                    <div><p class="<?php echo s($gtsusLabel); ?>">Depósito</p><?php echo $gtsusChips('deposito_entrega', $gtsusDep, (string) ($gtsusD['deposito_entrega'] ?? '')); ?></div>
                    <div><p class="<?php echo s($gtsusLabel); ?>">Neumáticos</p><?php echo $gtsusChips('neumaticos_entrega', $gtsusNeu, (string) ($gtsusD['neumaticos_entrega'] ?? '')); ?></div>
                    <div><label for="gtsus-danos" class="<?php echo s($gtsusLabel); ?>">Daños previos a la entrega</label><textarea id="gtsus-danos" name="danos_entrega" rows="3" placeholder="Rayón en la puerta trasera derecha, golpe en el paragolpes…" class="<?php echo s(ui_field_classes('textarea')); ?>"><?php echo s((string) ($gtsusD['danos_entrega'] ?? '')); ?></textarea></div>
                    <div><label for="gtsus-obs" class="<?php echo s($gtsusLabel); ?>">Observaciones</label><textarea id="gtsus-obs" name="observaciones" rows="2" class="<?php echo s(ui_field_classes('textarea')); ?>"><?php echo s((string) ($gtsusD['observaciones'] ?? '')); ?></textarea></div>
                </div>
            </section>

            <section class="<?php echo s($gtsusCard); ?>" data-guia="sus-paso-firma">
                <?php echo $gtsusPaso(4, 'Condiciones y firma del cliente', 'El cliente acepta las condiciones al firmar. Si prefiere firmar en papel, guarda sin firma e imprime el documento.'); ?>
                <details class="rounded-md border border-secondary/15 bg-neutral/30">
                    <summary class="cursor-pointer px-3 py-2 text-sm text-primary">Ver o ajustar las condiciones de esta cesión</summary>
                    <div class="px-3 pb-3 space-y-1">
                        <textarea name="condiciones" rows="10" class="<?php echo s(ui_field_classes('textarea')); ?> text-xs"><?php echo s((string) (($gtsusD['condiciones'] ?? '') !== '' ? $gtsusD['condiciones'] : $gtsusAj['condiciones'])); ?></textarea>
                        <p class="text-[11px] text-secondary">Solo cambia en este documento. El texto de serie se edita en <a <?php echo $gtsusNav('gtsus_ajustes'); ?> class="underline">Ajustes de la cesión</a>.</p>
                    </div>
                </details>
                <?php if ($gtsusFirmada): ?>
                    <div class="flex flex-wrap items-center gap-4" data-gtsus-firma-actual="1">
                        <img src="<?php echo s((string) $gtsusC['firma_cliente']); ?>" alt="Firma del cliente" class="h-20 rounded border border-secondary/20 bg-white">
                        <div class="text-xs text-secondary space-y-1">
                            <p>Firmado el <?php echo s(date('d/m/Y H:i', strtotime((string) $gtsusC['firma_cliente_at']))); ?>.</p>
                            <label class="inline-flex items-center gap-2"><input type="checkbox" name="firma_borrar" value="1"> Quitar la firma</label>
                        </div>
                    </div>
                    <p class="text-xs text-secondary">Para sustituirla, firma de nuevo en el recuadro.</p>
                <?php endif; ?>
                <div data-gtsus-firma="cliente" class="space-y-2">
                    <div class="rounded-lg border border-dashed border-secondary/30 bg-white overflow-hidden"><canvas class="block w-full h-[170px] touch-none" data-gtsus-firma-canvas="1" aria-label="Recuadro de firma del cliente"></canvas></div>
                    <input type="hidden" name="firma_cliente" value="" data-gtsus-firma-dato="1">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-[11px] text-secondary">Firme con el dedo o el ratón.</p>
                        <button type="button" data-gtsus-firma-limpiar="1" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Borrar</button>
                    </div>
                </div>
            </section>

            <div class="flex flex-wrap justify-end gap-2" data-guia="sus-guardar">
                <button type="submit" class="<?php echo s(ui_button_classes('primary', 'md')); ?> inline-flex items-center gap-2"><i <?php echo core_icon_attrs('save', 'h-4 w-4'); ?>></i><?php echo $gtsusC ? 'Guardar cambios' : 'Crear cesión'; ?></button>
            </div>
        </form>

        <aside class="space-y-4 xl:sticky xl:top-4">
            <section class="<?php echo s($gtsusCard); ?>" data-guia="sus-estado">
                <p class="label-mono text-[10px] text-secondary">Estado</p>
                <?php if ($gtsusC === null): ?>
                    <p class="text-sm text-primary">Sin guardar. El número se asigna al crearla.</p>
                <?php else: ?>
                    <div class="flex flex-wrap gap-2">
                        <span class="<?php echo s(ui_badge_classes($gtsusDevuelto ? 'success' : 'warning')); ?> inline-flex"><?php echo $gtsusDevuelto ? 'Devuelto' : 'Cedido'; ?></span>
                        <span class="<?php echo s(ui_badge_classes($gtsusFirmada ? 'info' : 'neutral')); ?> inline-flex"><?php echo $gtsusFirmada ? 'Firmado en pantalla' : 'Sin firma digital'; ?></span>
                    </div>
                    <dl class="grid grid-cols-2 gap-2 text-sm">
                        <dt class="text-secondary">Entregado</dt><dd class="text-primary"><?php echo s(date('d/m/Y H:i', strtotime((string) $gtsusC['entrega_at']))); ?></dd>
                        <?php if (!$gtsusDevuelto): ?>
                            <?php $dias = max(0, (int) floor((time() - strtotime((string) $gtsusC['entrega_at'])) / 86400)); ?>
                            <dt class="text-secondary">Lleva</dt><dd class="text-primary"><?php echo $dias; ?> día<?php echo $dias === 1 ? '' : 's'; ?></dd>
                        <?php else: ?>
                            <dt class="text-secondary">Devuelto</dt><dd class="text-primary"><?php echo s(date('d/m/Y H:i', strtotime((string) $gtsusC['devuelto_at']))); ?></dd>
                            <?php if ($gtsusC['km_devolucion'] !== null && $gtsusC['km_entrega'] !== null): ?><dt class="text-secondary">Recorrido</dt><dd class="text-primary"><?php echo s(gtv_km((int) $gtsusC['km_devolucion'] - (int) $gtsusC['km_entrega'])); ?></dd><?php endif; ?>
                        <?php endif; ?>
                    </dl>
                <?php endif; ?>
                <?php if ($gtsusC !== null && (int) ($gtsusC['work_order_id'] ?? 0) > 0): $gtsusOid = (int) $gtsusC['work_order_id']; ?>
                    <a href="admin.php?view=gtot_orden&amp;id=<?php echo $gtsusOid; ?>" hx-get="router.php?view=gtot_orden&amp;id=<?php echo $gtsusOid; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gtot_orden&amp;id=<?php echo $gtsusOid; ?>" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex items-center gap-2 w-full justify-center"><i <?php echo core_icon_attrs('clipboard-list', 'h-4 w-4'); ?>></i>Ver orden <?php echo s(function_exists('gtf_numero') ? gtf_numero($pdo, $gtsusOid) : '#' . $gtsusOid); ?></a>
                <?php endif; ?>
                <div class="border-t border-secondary/10 pt-3 text-xs text-secondary">
                    <p class="label-mono text-[10px]">Cede</p>
                    <p class="text-primary text-sm"><?php echo s($gtsusEmpresa['nombre']); ?></p>
                    <p><?php echo s(implode(' · ', array_filter([$gtsusEmpresa['cif'], $gtsusEmpresa['direccion'], $gtsusEmpresa['telefono']]))); ?></p>
                </div>
            </section>

            <section class="<?php echo s($gtsusCard); ?>" data-guia="sus-imprimir">
                <p class="label-mono text-[10px] text-secondary">Documento para firmar en papel</p>
                <?php if ($gtsusC === null): ?>
                    <p class="text-sm text-secondary">Crea la cesión para poder imprimirla.</p>
                <?php else: ?>
                    <p class="text-sm text-secondary">Documento con los datos, las condiciones y huecos para las firmas y la devolución.</p>
                    <button type="button" data-gtsus-imprimir="1" class="<?php echo s(ui_button_classes('primary', 'sm')); ?> inline-flex items-center gap-2 w-full justify-center"><i <?php echo core_icon_attrs('printer', 'h-4 w-4'); ?>></i>Imprimir / PDF</button>
                <?php endif; ?>
            </section>

            <?php if ($gtsusC !== null): ?>
                <section class="<?php echo s($gtsusCard); ?>" data-guia="sus-devolucion">
                    <p class="label-mono text-[10px] text-secondary">Devolución</p>
                    <?php if (!$gtsusDevuelto): ?>
                        <form <?php echo $gtsusForm('sus_devolver'); ?> class="space-y-3">
                            <input type="hidden" name="cesion_id" value="<?php echo $gtsusId; ?>">
                            <div class="grid grid-cols-2 gap-2">
                                <div><label class="<?php echo s($gtsusLabel); ?>" for="gtsus-dev-fecha">Fecha</label><input id="gtsus-dev-fecha" type="date" name="devuelto_fecha" required value="<?php echo s(date('Y-m-d')); ?>" class="<?php echo s(ui_field_classes('text')); ?>"></div>
                                <div><label class="<?php echo s($gtsusLabel); ?>" for="gtsus-dev-hora">Hora</label><input id="gtsus-dev-hora" type="time" name="devuelto_hora" required value="<?php echo s(date('H:i')); ?>" class="<?php echo s(ui_field_classes('text')); ?>"></div>
                            </div>
                            <div><label class="<?php echo s($gtsusLabel); ?>" for="gtsus-dev-km">Km a la devolución</label><input id="gtsus-dev-km" name="km_devolucion" inputmode="numeric" class="<?php echo s(ui_field_classes('text')); ?>"></div>
                            <div><label class="<?php echo s($gtsusLabel); ?>" for="gtsus-dev-dep">Depósito</label><select id="gtsus-dev-dep" name="deposito_devolucion" class="<?php echo s(ui_field_classes('select')); ?>"><option value="">—</option><?php foreach ($gtsusDep as $k => $l): ?><option value="<?php echo s($k); ?>"><?php echo s($l); ?></option><?php endforeach; ?></select></div>
                            <div><label class="<?php echo s($gtsusLabel); ?>" for="gtsus-dev-danos">Daños nuevos</label><textarea id="gtsus-dev-danos" name="danos_devolucion" rows="2" placeholder="Vacío si vuelve igual" class="<?php echo s(ui_field_classes('textarea')); ?>"></textarea></div>
                            <button type="submit" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex items-center gap-2 w-full justify-center"><i <?php echo core_icon_attrs('check', 'h-4 w-4'); ?>></i>Registrar devolución</button>
                        </form>
                    <?php else: ?>
                        <dl class="grid grid-cols-2 gap-2 text-sm">
                            <dt class="text-secondary">Km</dt><dd class="text-primary"><?php echo s(gtv_km($gtsusC['km_devolucion'])); ?></dd>
                            <dt class="text-secondary">Depósito</dt><dd class="text-primary"><?php echo s($gtsusDep[(string) ($gtsusC['deposito_devolucion'] ?? '')] ?? '—'); ?></dd>
                        </dl>
                        <p class="text-sm text-primary whitespace-pre-line"><?php echo s((string) ($gtsusC['danos_devolucion'] ?? '') !== '' ? (string) $gtsusC['danos_devolucion'] : 'Sin daños nuevos.'); ?></p>
                        <form <?php echo $gtsusForm('sus_devolver'); ?> hx-confirm="¿Anular la devolución? El vehículo volverá a constar como cedido.">
                            <input type="hidden" name="cesion_id" value="<?php echo $gtsusId; ?>"><input type="hidden" name="deshacer" value="1">
                            <button type="submit" class="label-mono text-[10px] text-secondary hover:text-red-600">Anular devolución</button>
                        </form>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        </aside>
    </div>
</div>
<?php if ($gtsusC !== null): ?><template data-gtsus-documento="<?php echo $gtsusId; ?>"><?php echo gtsus_html_documento($pdo, $gtsusId); ?></template><?php endif; ?>
<?php include __DIR__ . '/partials/gtsus_js.php'; ?>
