<?php
/**
 * Catálogo de piezas · importar desde CSV (la tarifa del proveedor o una hoja
 * de Excel guardada como CSV). Crea las piezas nuevas y actualiza las
 * existentes por referencia.
 */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/compras.php';

gtinv_ensure_schema($pdo);
$gtiProv = gtcmp_proveedores($pdo, true);
$gtiLabel = 'block ' . ui_field_label_classes('sm');
$gtiBtn = ui_button_classes('primary', 'sm') . ' inline-flex items-center gap-2';
$gtiBtn2 = ui_button_classes('secondary', 'sm') . ' inline-flex items-center gap-2';
$gtiPlantilla = "referencia;nombre;marca;familia;ref_proveedor;codigo_barras;coste;pvp;iva;unidad;stock;stock_minimo;stock_maximo;ubicacion;compatibilidad;servicio\n"
    . "FIL-ACE-001;Filtro de aceite;Mann;Filtros;W712/95;4011558738005;4,20;9,90;21;ud;12;4;20;A-01;Seat Ibiza 1.4 TDI;no\n"
    . "ACE-5W30-5L;Aceite 5W30 5 litros;Castrol;Aceites;15669E;;28,50;49,00;21;ud;6;2;10;B-03;;no\n"
    . "MO-DIAG;Diagnosis electrónica;;Mano de obra;;;0;40,00;21;ud;;;;;;sí\n";
?>
<div class="space-y-5" data-module-root="gestion_taller" data-gtcat-importar="1">
    <?php echo gtinv_feedback($module_action_result ?? null); ?>
    <?php ob_start(); ?>
    <div class="flex flex-wrap items-center gap-2">
        <button type="button" data-gtcat-plantilla="1" data-guia="imp-plantilla" class="<?php echo s($gtiBtn2); ?>"><i <?php echo core_icon_attrs('save', 'h-4 w-4'); ?>></i>Descargar plantilla</button>
        <a <?php echo gtinv_nav('gtcat_piezas'); ?> data-guia="imp-volver" class="<?php echo s($gtiBtn2); ?>">Volver al catálogo</a>
    </div>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Importar catálogo';
    $moduleHeroDescription = 'Carga la tarifa de tu proveedor o tu listado de piezas desde un CSV (en Excel: Archivo › Guardar como › CSV).';
    require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gtcat_importar'); include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <form <?php echo gtinv_form('gtcat_importar', 'cat_importar', [], true); ?> class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <div class="md:col-span-2" data-guia="imp-fichero"><label class="<?php echo s($gtiLabel); ?>" for="gti-f">Fichero CSV</label><input id="gti-f" type="file" name="fichero" accept=".csv,.txt,text/csv" class="<?php echo s(ui_field_classes('file')); ?>"></div>
            <div data-guia="imp-modo"><label class="<?php echo s($gtiLabel); ?>" for="gti-m">Si la referencia ya existe</label><select id="gti-m" name="modo" data-core-select data-core-select-search="false" data-core-select-engine="native" class="<?php echo s(ui_field_classes('select')); ?>"><option value="actualizar">Actualizar sus datos</option><option value="nuevas">Dejarla como está</option></select></div>
            <div class="md:col-span-3" data-guia="imp-pegar"><label class="<?php echo s($gtiLabel); ?>" for="gti-t">…o pega aquí las filas (con la cabecera)</label><textarea id="gti-t" name="texto" rows="6" placeholder="referencia;nombre;coste;pvp…" class="<?php echo s(ui_field_classes('textarea')); ?> font-mono text-xs"></textarea></div>
            <div class="md:col-span-2" data-guia="imp-proveedor"><label class="<?php echo s($gtiLabel); ?>" for="gti-s">Es la tarifa del proveedor (opcional)</label><select id="gti-s" name="supplier_id" data-core-select class="<?php echo s(ui_field_classes('select')); ?>"><option value="0">No: es mi propio listado</option><?php foreach ($gtiProv as $pv): ?><option value="<?php echo (int) $pv['id']; ?>"><?php echo s((string) $pv['name']); ?></option><?php endforeach; ?></select><p class="mt-1 text-xs text-secondary">Si eliges proveedor, el coste de cada fila queda como su tarifa y como proveedor habitual de las piezas que no tengan otro.</p></div>
        </div>
        <div class="flex justify-end" data-guia="imp-importar"><button type="submit" class="<?php echo s($gtiBtn); ?>"><i <?php echo core_icon_attrs('upload', 'h-4 w-4'); ?>></i>Importar</button></div>
    </form>

    <div class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-3 text-sm text-primary" data-guia="imp-ayuda">
        <h3 class="font-display font-bold uppercase tracking-tight">Cómo preparar el fichero</h3>
        <ul class="list-disc pl-5 space-y-1 text-secondary">
            <li>La primera fila es la cabecera. Solo son obligatorias <b>referencia</b> o <b>nombre</b>; el resto de columnas son opcionales y pueden ir en cualquier orden.</li>
            <li>Columnas reconocidas: referencia, nombre (o descripción), marca, familia, ref_proveedor, codigo_barras (o EAN), coste, pvp (o precio), iva, unidad (ud, l, kg, m, jgo, par), stock, stock_minimo, stock_maximo, ubicacion, compatibilidad, servicio (sí/no).</li>
            <li>Marca <b>servicio = sí</b> en la mano de obra y trabajos (diagnosis, ITV…): no llevan existencias ni cuentan como «sin stock». Si no pones la columna, las referencias nuevas que empiezan por «MO-», las de familia «Mano de obra»/«Servicios» o con unidad en horas entran como servicio.</li>
            <li>Separador punto y coma, coma o tabulador; decimales con coma o con punto.</li>
            <li>La columna <b>stock</b> solo se usa en piezas nuevas (queda como entrada inicial en el almacén). Para corregir el stock de piezas que ya existen usa un recuento de inventario.</li>
            <li>Sin referencia se asigna una automática (P-00001…).</li>
        </ul>
    </div>
    <template data-gtcat-plantilla-csv><?php echo s($gtiPlantilla); ?></template>
</div>
<script data-fragment-script="gtcat-plantilla">
(() => {
    const root = document.querySelector('[data-gtcat-importar="1"]');
    if (!root || root.dataset.gtcBound === '1') return;
    root.dataset.gtcBound = '1';
    root.addEventListener('click', (ev) => {
        const b = ev.target instanceof Element ? ev.target.closest('[data-gtcat-plantilla]') : null;
        if (!b) return;
        const tpl = root.querySelector('template[data-gtcat-plantilla-csv]');
        const blob = new Blob(['﻿' + (tpl ? tpl.innerHTML.replace(/&amp;/g, '&') : '')], { type: 'text/csv;charset=utf-8' });
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = 'plantilla_catalogo_taller.csv';
        document.body.appendChild(a);
        a.click();
        setTimeout(() => { URL.revokeObjectURL(a.href); a.remove(); }, 500);
    });
})();
</script>
<?php echo gtinv_select_script(); ?>
