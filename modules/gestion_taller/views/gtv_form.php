<?php
/**
 * Vehículos · alta y edición de la ficha (referencia: flota_vehiculo_form, con
 * secciones plegables). Las secciones se adaptan al tipo de vehículo: una bici
 * no pide ITV ni motor; un patinete o una bici eléctrica piden su batería.
 */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/vehiculos.php';

$gtvId = (int) ($_GET['id'] ?? $_POST['vehicle_id'] ?? 0);
$gtvV = $gtvId > 0 ? gtv_vehiculo($pdo, $gtvId) : null;
if ($gtvId > 0 && $gtvV === null) {
    echo '<div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700">No se encontró el vehículo.</p></div>';
    return;
}
gtv_ensure_schema($pdo);
$gtvError = null;
$gtvOkMsg = '';
if (isset($module_action_result) && is_array($module_action_result)) {
    if (($module_action_result['ok'] ?? false) === true) {
        $gtvOkMsg = (string) ($module_action_result['message'] ?? 'Guardado.');
        $nuevo = (int) ($module_action_result['vehicle_id'] ?? 0);
        if ($nuevo > 0 && $gtvV === null) {
            $gtvV = gtv_vehiculo($pdo, $nuevo);
            $gtvId = $nuevo;
        }
    } else {
        $gtvError = (string) ($module_action_result['error'] ?? 'No se pudo guardar.');
    }
}
// Si hubo error se repinta con lo que escribió el usuario.
$gtvD = $gtvError !== null && $_POST !== [] ? array_merge((array) $gtvV, $_POST) : (array) $gtvV;
if ($gtvV === null && !isset($gtvD['plate'])) {
    $gtvD['plate'] = strtoupper(trim((string) ($_GET['plate'] ?? '')));
    $gtvD['client_id'] = (int) ($_GET['client_id'] ?? 0);
}
$gtvTipoSel = (string) ($gtvD['tipo'] ?? 'turismo');
if (!isset(gtv_tipos()[$gtvTipoSel])) {
    $gtvTipoSel = 'turismo';
}
$gtvClientes = [];
if ($gtvV === null) {
    try {
        $gtvClientes = $pdo->query('SELECT id, name FROM clients ORDER BY name LIMIT 3000')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
    }
}
$gtvUrl = s('router.php?view=gtv_form' . ($gtvId > 0 ? '&id=' . $gtvId : '') . '&action=veh_guardar');
$gtvLabel = 'block ' . ui_field_label_classes('sm');
$gtvVal = static fn (string $k): string => s((string) ($gtvD[$k] ?? ''));
$gtvTiposJs = [];
foreach (gtv_tipos() as $k => $t) {
    $gtvTiposJs[$k] = ['matricula' => $t['matricula'], 'motor' => $t['motor'], 'itv' => $t['itv'], 'bici' => $t['bici'], 'bateria' => $t['bateria']];
}
$gtvControl = static function (string $campo, string $label, string $control) use ($gtvD, $gtvLabel): string {
    $id = 'gtv-f-' . str_replace('_', '-', $campo);
    $valor = (string) ($gtvD[$campo] ?? '');
    $h = '<div class="' . ($control === 'textarea' ? 'md:col-span-3' : '') . '"><label for="' . $id . '" class="' . s($gtvLabel) . '">' . s($label) . '</label>';
    if ($control === 'bool') {
        return '<div class="flex items-end"><label class="inline-flex items-center gap-2 text-xs text-secondary"><input id="' . $id . '" type="checkbox" name="' . $campo . '" value="1"' . ((int) $valor === 1 ? ' checked' : '') . '> ' . s($label) . '</label></div>';
    }
    if (str_starts_with($control, 'select:')) {
        $h .= '<select id="' . $id . '" name="' . $campo . '" class="' . s(ui_field_classes('select')) . '"><option value="">—</option>';
        foreach (gtv_opciones(substr($control, 7)) as $k => $l) {
            $h .= '<option value="' . s($k) . '"' . ($valor === $k ? ' selected' : '') . '>' . s($l) . '</option>';
        }
        $h .= '</select>';
    } elseif ($control === 'textarea') {
        $h .= '<textarea id="' . $id . '" name="' . $campo . '" rows="3" class="' . s(ui_field_classes('textarea')) . '">' . s($valor) . '</textarea>';
    } else {
        $tipo = $control === 'date' ? 'date' : 'text';
        $modo = in_array($control, ['int', 'dec'], true) ? ' inputmode="' . ($control === 'int' ? 'numeric' : 'decimal') . '"' : '';
        $h .= '<input id="' . $id . '" type="' . $tipo . '" name="' . $campo . '" value="' . s($control === 'date' ? substr($valor, 0, 10) : $valor) . '"' . $modo . ' class="' . s(ui_field_classes('text')) . '">';
    }
    return $h . '</div>';
};
?>
<div class="space-y-5" data-module-root="gestion_taller" data-gtv-form="1">
    <?php if ($gtvError !== null): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s($gtvError); ?>"><p class="label-mono text-[10px] text-red-700" data-feedback-text="1"><?php echo s($gtvError); ?></p></div>
    <?php elseif ($gtvOkMsg !== '' && $gtvId > 0): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3 flex items-center justify-between gap-2" data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($gtvOkMsg); ?>"><p class="label-mono text-[10px] text-emerald-700" data-feedback-text="1"><?php echo s($gtvOkMsg); ?></p><a href="admin.php?view=gtv_ficha&amp;id=<?php echo $gtvId; ?>" hx-get="router.php?view=gtv_ficha&amp;id=<?php echo $gtvId; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gtv_ficha&amp;id=<?php echo $gtvId; ?>" data-guia="form-ver-ficha" class="label-mono text-[10px] text-emerald-700 underline">Ver ficha</a></div>
    <?php endif; ?>

    <?php ob_start(); ?>
    <?php $back = $gtvId > 0 ? 'gtv_ficha&id=' . $gtvId : 'gtv_vehiculos'; ?>
    <a href="admin.php?view=<?php echo s($back); ?>" hx-get="router.php?view=<?php echo s($back); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=<?php echo s($back); ?>" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Cancelar</a>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = $gtvV ? 'Editar ' . gtv_identificador($gtvV) : 'Nuevo vehículo';
    $moduleHeroDescription = 'Los datos que no apliquen al tipo de vehículo se ocultan.';
    require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gtv_form'); include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <form method="post" action="<?php echo $gtvUrl; ?>" hx-post="<?php echo $gtvUrl; ?>" hx-target="#main-content" hx-swap="innerHTML" class="space-y-3" data-gtv-form-el="1">
        <?php if ($gtvId > 0): ?><input type="hidden" name="vehicle_id" value="<?php echo $gtvId; ?>"><?php endif; ?>

        <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4" data-guia="form-tipo">
            <p class="label-mono text-[10px] text-secondary">Tipo de vehículo</p>
            <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-2" role="radiogroup" aria-label="Tipo de vehículo">
                <?php foreach (gtv_tipos() as $k => $t): ?>
                    <label class="flex cursor-pointer flex-col items-center gap-1 rounded-lg border border-secondary/15 px-2 py-3 text-center text-xs text-secondary has-[:checked]:border-tertiary/50 has-[:checked]:bg-tertiary/10 has-[:checked]:text-tertiary">
                        <input type="radio" name="tipo" value="<?php echo s($k); ?>" <?php echo $gtvTipoSel === $k ? 'checked' : ''; ?> class="sr-only">
                        <i <?php echo core_icon_attrs($t['icon'], 'h-5 w-5'); ?>></i><span><?php echo s($t['label']); ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </section>

        <details open class="bg-surface rounded-lg border border-secondary/10" data-guia="form-identificacion">
            <summary class="cursor-pointer px-5 py-3 font-display font-bold text-primary uppercase tracking-tight text-sm">Identificación</summary>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 px-5 pb-5">
                <?php if ($gtvV === null): ?>
                    <div class="md:col-span-3"><label for="gtv-f-cliente" class="<?php echo s($gtvLabel); ?>">Propietario *</label>
                        <select id="gtv-f-cliente" name="client_id" required data-core-select data-core-select-search="true" class="<?php echo s(ui_field_classes('select')); ?>"><option value="">Elegir cliente…</option>
                            <?php foreach ($gtvClientes as $c): ?><option value="<?php echo (int) $c['id']; ?>" <?php echo (int) ($gtvD['client_id'] ?? 0) === (int) $c['id'] ? 'selected' : ''; ?>><?php echo s((string) $c['name']); ?></option><?php endforeach; ?>
                        </select></div>
                <?php endif; ?>
                <div data-gtv-matricula="1"><label for="gtv-f-plate" class="<?php echo s($gtvLabel); ?>">Matrícula</label><input id="gtv-f-plate" name="plate" value="<?php echo (int) ($gtvD['sin_matricula'] ?? 0) === 1 ? '' : $gtvVal('plate'); ?>" autocomplete="off" class="<?php echo s(ui_field_classes('text')); ?> uppercase"></div>
                <div class="flex items-end"><label class="inline-flex items-center gap-2 text-xs text-secondary"><input type="checkbox" name="sin_matricula" value="1" <?php echo (int) ($gtvD['sin_matricula'] ?? 0) === 1 ? 'checked' : ''; ?>> Sin matrícula</label></div>
                <div><label for="gtv-f-vin" class="<?php echo s($gtvLabel); ?>" data-gtv-vin-label="1">Bastidor (VIN) / nº de cuadro o serie</label><input id="gtv-f-vin" name="vin" value="<?php echo $gtvVal('vin'); ?>" class="<?php echo s(ui_field_classes('text')); ?> uppercase"></div>
                <div><label for="gtv-f-brand" class="<?php echo s($gtvLabel); ?>">Marca</label><input id="gtv-f-brand" name="brand" value="<?php echo $gtvVal('brand'); ?>" class="<?php echo s(ui_field_classes('text')); ?>"></div>
                <div><label for="gtv-f-model" class="<?php echo s($gtvLabel); ?>">Modelo</label><input id="gtv-f-model" name="model" value="<?php echo $gtvVal('model'); ?>" class="<?php echo s(ui_field_classes('text')); ?>"></div>
                <div><label for="gtv-f-year" class="<?php echo s($gtvLabel); ?>">Año</label><input id="gtv-f-year" name="model_year" inputmode="numeric" maxlength="4" value="<?php echo $gtvVal('model_year'); ?>" class="<?php echo s(ui_field_classes('text')); ?>"></div>
                <div><label for="gtv-f-color" class="<?php echo s($gtvLabel); ?>">Color</label><input id="gtv-f-color" type="color" name="color" value="<?php echo preg_match('/^#[0-9a-f]{6}$/i', (string) ($gtvD['color'] ?? '')) ? $gtvVal('color') : '#94a3b8'; ?>" class="h-10 w-full rounded-md border border-secondary/20"></div>
                <div class="md:col-span-3 rounded-md border border-tertiary/20 bg-tertiary/5 px-3 py-2" data-guia="form-sustitucion"><label class="inline-flex items-center gap-2 text-sm text-primary"><input id="gtv-f-vehiculo-sustitucion" type="checkbox" name="vehiculo_sustitucion" value="1" <?php echo (int) ($gtvD['vehiculo_sustitucion'] ?? 0) === 1 ? 'checked' : ''; ?>> <span><b>Es coche de sustitución del taller</b> <span class="text-xs text-secondary">(se podrá prestar a los clientes desde Sustitución coche)</span></span></label></div>
                <div><label for="gtv-f-km" class="<?php echo s($gtvLabel); ?>">Km actuales</label><input id="gtv-f-km" name="mileage" inputmode="numeric" value="<?php echo $gtvVal('mileage'); ?>" class="<?php echo s(ui_field_classes('text')); ?>"></div>
            </div>
        </details>

        <?php foreach (gtv_grupos() as $grupo => $titulo):
            // «Vehículo de sustitución» se pinta arriba, en Identificación.
            $campos = array_filter(gtv_campos_ficha(), static fn ($d, $k) => $d[2] === $grupo && $k !== 'vehiculo_sustitucion', ARRAY_FILTER_USE_BOTH);
        ?>
            <details <?php echo in_array($grupo, ['general', 'motor'], true) ? 'open' : ''; ?> data-gtv-grupo="<?php echo s($grupo); ?>" <?php echo gtv_grupo_visible($grupo, $gtvTipoSel) ? '' : 'hidden'; ?> data-guia="form-grupo-<?php echo s($grupo); ?>" class="bg-surface rounded-lg border border-secondary/10">
                <summary class="cursor-pointer px-5 py-3 font-display font-bold text-primary uppercase tracking-tight text-sm"><?php echo s($titulo); ?></summary>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 px-5 pb-5">
                    <?php foreach ($campos as $k => [$l, $ctrl]) { echo $gtvControl($k, $l, $ctrl); } ?>
                </div>
            </details>
        <?php endforeach; ?>

        <div class="flex justify-end gap-2" data-guia="form-guardar">
            <button type="submit" class="<?php echo s(ui_button_classes('primary', 'md')); ?> inline-flex items-center gap-2"><i <?php echo core_icon_attrs('save', 'h-4 w-4'); ?>></i><?php echo $gtvV ? 'Guardar cambios' : 'Dar de alta'; ?></button>
        </div>
    </form>
</div>
<script data-fragment-script="gtv-form-tipo">
(() => {
    const form = document.querySelector('[data-gtv-form-el="1"]');
    if (!form || form.dataset.gtvBound === '1') return;
    form.dataset.gtvBound = '1';
    const tipos = <?php echo json_encode($gtvTiposJs, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    const aplicar = () => {
        const sel = form.querySelector('input[name="tipo"]:checked');
        const t = tipos[sel ? sel.value : 'turismo'] || tipos.turismo;
        form.querySelectorAll('[data-gtv-grupo]').forEach((el) => {
            const g = el.getAttribute('data-gtv-grupo');
            el.hidden = (['motor', 'revisiones_fecha', 'revisiones_km', 'carroceria'].includes(g) && !t.motor) || (g === 'itv' && !t.itv) || (g === 'bici' && !t.bici) || (g === 'bateria' && !t.bateria);
        });
        form.querySelectorAll('input[name="tipo"]').forEach((r) => {
            const l = r.closest('label');
            if (!l) return;
            ['border-tertiary/40', 'bg-tertiary/10', 'text-tertiary'].forEach((c) => l.classList.toggle(c, r.checked));
        });
        const vinLabel = form.querySelector('[data-gtv-vin-label]');
        if (vinLabel) vinLabel.textContent = t.bici || t.bateria ? 'Nº de cuadro / serie' : 'Bastidor (VIN)';
        const plate = form.querySelector('#gtv-f-plate');
        if (plate) plate.placeholder = t.matricula ? 'Obligatoria' : 'Opcional';
    };
    form.addEventListener('change', (ev) => { if (ev.target instanceof HTMLInputElement && ev.target.name === 'tipo') aplicar(); });
    aplicar();
})();
</script>
