<?php
/**
 * Etiqueta QR del vehículo (1.8.0): se imprime al registrar la entrada y se pega
 * en el vehículo. Formatos para impresoras de etiquetas, de tickets y hojas A4
 * de etiquetas (con posición de inicio para aprovechar hojas empezadas). El
 * formato de serie se elige en Config Taller › Etiquetas.
 */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/movil.php';

gtm_ensure_schema($pdo);
$gteId = (int) ($_GET['id'] ?? 0);
$gteOrden = $gteId > 0 ? gtot_orden_taller($pdo, $gteId) : null;
if ($gteOrden === null) {
    echo '<div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="text-sm text-red-700">No se encontró la orden.</p></div>';
    return;
}
if (!gt_perm_puede_orden($pdo, $gteId)) {
    echo gt_perm_aviso_orden();
    return;
}
if (!gtm_puede($pdo, 'etiqueta')) {
    echo '<div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3"><p class="text-sm text-amber-700">' . s(gtm_sin_permiso('etiqueta')['error']) . '</p></div>';
    return;
}
$gteAj = gtm_etiqueta_ajustes($pdo);
$gteFormatos = gtm_etiqueta_formatos();
$gteFormato = (string) ($_GET['formato'] ?? $gteAj['formato']);
if (!isset($gteFormatos[$gteFormato])) {
    $gteFormato = $gteAj['formato'];
}
$gteCopias = max(1, min(48, (int) ($_GET['copias'] ?? $gteAj['copias'])));
$gteInicio = max(1, (int) ($_GET['inicio'] ?? 1));
$gteAncho = (float) str_replace(',', '.', (string) ($_GET['ancho'] ?? $gteAj['ancho']));
$gteAlto = (float) str_replace(',', '.', (string) ($_GET['alto'] ?? $gteAj['alto']));
$gteCampos = isset($_GET['f']) ? array_values(array_intersect((array) ($_GET['campos'] ?? []), array_keys(gtm_etiqueta_campos()))) : $gteAj['campos'];
$gteHtml = gtm_etiqueta_html($pdo, $gteId, $gteFormato, $gteCopias, $gteInicio, $gteCampos, [$gteAncho, $gteAlto]);
$gteCodigo = gtm_codigo_orden($pdo, $gteId);
$gteDesdeMovil = (string) ($_GET['desde'] ?? '') === 'movil';
$gteAuto = (string) ($_GET['auto'] ?? '') === '1';
$gteHoja = $gteFormatos[$gteFormato]['hoja'] ?? null;
$gteLabel = 'block ' . ui_field_label_classes('sm');
$gteBtn = ui_button_classes('primary', 'md') . ' inline-flex items-center justify-center gap-2 min-h-11';
$gteBtn2 = ui_button_classes('secondary', 'md') . ' inline-flex items-center justify-center gap-2 min-h-11';
$gteVolver = $gteDesdeMovil ? ['router.php?view=gtm_movil&id=' . $gteId, 'admin.php?view=gtm_movil&id=' . $gteId, 'Volver a la app'] : ['router.php?view=gtot_orden&id=' . $gteId, 'admin.php?view=gtot_orden&id=' . $gteId, 'Volver a la orden'];
$gteGrupos = [];
foreach ($gteFormatos as $k => $f) {
    $gteGrupos[$f['grupo']][$k] = $f['label'];
}
?>
<div class="max-w-4xl mx-auto space-y-4" data-gte-root data-gte-orden="<?php echo $gteId; ?>" data-gte-formato="<?php echo s($gteFormato); ?>" data-gte-copias="<?php echo $gteCopias; ?>" data-gte-auto="<?php echo $gteAuto ? '1' : '0'; ?>" data-gte-canal="<?php echo $gteDesdeMovil ? 'movil' : 'escritorio'; ?>">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div data-guia="etq-cabecera"><p class="label-mono text-[10px] text-secondary">Etiqueta del vehículo</p><h2 class="font-display font-bold text-primary uppercase tracking-tight text-lg"><?php echo s(trim((string) $gteOrden['plate'])); ?> · <?php echo s(gtm_codigo_mostrar($gteCodigo)); ?></h2><p class="text-xs text-secondary">Pégala en un sitio visible (parabrisas, llavero, cuadro). Escaneándola se abre la orden en la app del taller; fuera del taller el enlace no da acceso sin usuario.</p></div>
        <div class="flex flex-wrap items-center gap-2"><?php require_once __DIR__ . '/../lib/guia.php'; echo gt_guia_boton('gtm_etiqueta'); ?>
        <a href="<?php echo s($gteVolver[1]); ?>" hx-get="<?php echo s($gteVolver[0]); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($gteVolver[1]); ?>" data-guia="etq-volver" class="<?php echo s($gteBtn2); ?>"><?php echo s($gteVolver[2]); ?></a></div>
    </div>

    <form method="get" action="admin.php" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="false" hx-trigger="change" class="bg-surface rounded-lg border border-secondary/10 p-4 grid grid-cols-1 md:grid-cols-2 gap-3">
        <input type="hidden" name="view" value="gtm_etiqueta"><input type="hidden" name="id" value="<?php echo $gteId; ?>"><input type="hidden" name="f" value="1">
        <?php if ($gteDesdeMovil): ?><input type="hidden" name="desde" value="movil"><?php endif; ?>
        <div class="md:col-span-2" data-guia="etq-formato"><label class="<?php echo s($gteLabel); ?>" for="gte-formato">Impresora / formato</label>
            <select id="gte-formato" name="formato" class="<?php echo s(ui_field_classes('select')); ?> min-h-11">
                <?php foreach ($gteGrupos as $g => $ops): ?><optgroup label="<?php echo s($g); ?>"><?php foreach ($ops as $k => $l): ?><option value="<?php echo s($k); ?>"<?php echo $k === $gteFormato ? ' selected' : ''; ?>><?php echo s($l); ?></option><?php endforeach; ?></optgroup><?php endforeach; ?>
            </select></div>
        <?php if ($gteFormato === 'personalizado'): ?>
            <div><label class="<?php echo s($gteLabel); ?>" for="gte-ancho">Ancho (mm)</label><input id="gte-ancho" type="number" name="ancho" min="20" max="210" step="0.1" value="<?php echo s((string) $gteAncho); ?>" class="<?php echo s(ui_field_classes('text')); ?> min-h-11"></div>
            <div><label class="<?php echo s($gteLabel); ?>" for="gte-alto">Alto (mm)</label><input id="gte-alto" type="number" name="alto" min="15" max="297" step="0.1" value="<?php echo s((string) $gteAlto); ?>" class="<?php echo s(ui_field_classes('text')); ?> min-h-11"></div>
        <?php endif; ?>
        <div data-guia="etq-copias"><label class="<?php echo s($gteLabel); ?>" for="gte-copias">Copias</label><input id="gte-copias" type="number" name="copias" min="1" max="48" value="<?php echo $gteCopias; ?>" class="<?php echo s(ui_field_classes('text')); ?> min-h-11"></div>
        <?php if ($gteHoja !== null): ?>
            <div data-guia="etq-inicio"><label class="<?php echo s($gteLabel); ?>" for="gte-inicio">Empezar en la etiqueta nº (hoja empezada)</label><input id="gte-inicio" type="number" name="inicio" min="1" max="<?php echo (int) ($gteHoja['cols'] * $gteHoja['filas']); ?>" value="<?php echo $gteInicio; ?>" class="<?php echo s(ui_field_classes('text')); ?> min-h-11"></div>
        <?php endif; ?>
        <fieldset class="md:col-span-2" data-guia="etq-campos"><legend class="<?php echo s($gteLabel); ?>">Qué aparece</legend>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-1">
                <?php foreach (gtm_etiqueta_campos() as $k => [$l]): ?><label class="flex items-center gap-2 text-sm text-primary min-h-9"><input type="checkbox" name="campos[]" value="<?php echo s($k); ?>"<?php echo in_array($k, $gteCampos, true) ? ' checked' : ''; ?>> <?php echo s($l); ?></label><?php endforeach; ?>
            </div>
            <p class="text-xs text-secondary mt-1">Protección de datos: la etiqueta queda a la vista de cualquiera. No incluyas el nombre del cliente salvo que el taller lo necesite.</p>
        </fieldset>
    </form>

    <div class="flex flex-wrap gap-2">
        <button type="button" data-gte-imprimir data-guia="etq-imprimir" class="<?php echo s($gteBtn); ?>"><i <?php echo core_icon_attrs('printer', 'h-4 w-4'); ?>></i>Imprimir etiqueta</button>
        <p class="text-xs text-secondary self-center">En el diálogo de impresión elige la impresora de etiquetas, tamaño de papel «<?php echo s($gteFormato === 'personalizado' ? $gteAncho . ' × ' . $gteAlto . ' mm' : ($gteHoja !== null ? 'A4' : $gteFormatos[$gteFormato]['w'] . ' × ' . $gteFormatos[$gteFormato]['h'] . ' mm')); ?>», márgenes «ninguno» y escala 100 %.</p>
    </div>
    <iframe data-gte-vista data-guia="etq-vista" title="Vista previa de la etiqueta" class="w-full rounded-lg border border-secondary/10 bg-surface" style="height:<?php echo $gteHoja !== null || $gteFormato === 'a4_1' || $gteFormato === 'e100x150' ? '720' : '360'; ?>px" srcdoc="<?php echo s($gteHtml); ?>"></iframe>
</div>
<script data-fragment-script="gtm-etiqueta">
(() => {
    const root = document.querySelector('[data-gte-root]');
    if (!root) return;
    const marco = root.querySelector('[data-gte-vista]');
    const registrar = () => {
        const fd = new FormData();
        fd.append('work_order_id', root.getAttribute('data-gte-orden'));
        fd.append('copias', root.getAttribute('data-gte-copias'));
        fd.append('formato', root.getAttribute('data-gte-formato'));
        fd.append('canal', root.getAttribute('data-gte-canal'));
        fetch('router.php?view=gtm_etiqueta&action=etq_impresa&ajax=1', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } }).catch(() => {});
    };
    const imprimir = () => {
        const w = marco && marco.contentWindow;
        if (!w) return;
        w.focus();
        w.print();
        registrar();
    };
    root.querySelector('[data-gte-imprimir]')?.addEventListener('click', imprimir);
    if (root.getAttribute('data-gte-auto') === '1' && marco) {
        marco.addEventListener('load', () => setTimeout(imprimir, 250), { once: true });
    }
})();
</script>
