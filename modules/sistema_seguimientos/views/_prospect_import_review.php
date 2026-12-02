<?php
/**
 * Partial · pantalla de revisión de la importación.
 * Renderiza la lista de filas pendientes (con sus checkboxes, sector propuesto
 * y resolución de duplicados) y los botones "Importar / Cancelar".
 *
 * Variables esperadas en el ámbito del include:
 *   PDO    $pdo
 *   string $token
 *   array  $rows                 filas pendientes del lote
 *   array  $sources              fuentes originales (solo para la leyenda)
 *   int    $rowsRead             filas a revisar en esta pantalla
 *   int    $dupCount             duplicados detectados (informativo)
 *   int    $invalidCount         emails inválidos (informativo)
 *   array  $sectors              sectores con subsectores
 *   array  $subsBySector         sectorId => [subsectores]
 *   bool   $reviewLeftovers      true cuando son filas "que sobran" tras una importación previa
 *   string $reviewHeaderTitle    título de la cabecera del módulo
 *   string $reviewHeaderSubtitle subtítulo de la cabecera
 *   array  $reviewFlash          flash a pasar a gpc_render_module_header
 *
 * @var PDO $pdo
 */

$reviewLeftovers      = $reviewLeftovers      ?? false;
$reviewHeaderTitle    = $reviewHeaderTitle    ?? 'Importar · Revisar y confirmar';
$reviewHeaderSubtitle = $reviewHeaderSubtitle ?? '';
$reviewFlash          = $reviewFlash          ?? ['ok' => true, 'message' => 'Revisa, ajusta el sector si lo necesitas y pulsa Importar.'];
?>
<div data-module-root="gestion_prospectos_clientes" class="space-y-4" hx-history="false">
    <?php echo gpc_render_module_header('gpc_prospects', $reviewHeaderTitle, $reviewHeaderSubtitle, $reviewFlash); ?>

    <?php $srcCount = count($sources); if (!$reviewLeftovers && $srcCount > 1): ?>
        <section class="bg-neutral/40 rounded-md border border-secondary/15 p-2 text-[11px] flex flex-wrap items-center gap-2">
            <span class="label-mono text-secondary uppercase">Fuentes:</span>
            <?php foreach ($sources as $i => $src):
                $palette = ['#6366f1','#10b981','#f59e0b','#ef4444','#0ea5e9','#a855f7','#14b8a6'];
                $col = $palette[$i % count($palette)]; ?>
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded border" style="border-color: <?php echo s($col); ?>40">
                    <span class="w-1.5 h-1.5 rounded-full" style="background-color: <?php echo s($col); ?>"></span>
                    <strong>#<?php echo $i + 1; ?></strong>
                    <span class="text-secondary truncate max-w-xs"><?php echo s((string)$src['label']); ?></span>
                </span>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <?php $allTags = []; try { $allTags = $pdo->query("SELECT id, name, color FROM mod_gpc_tags ORDER BY name")->fetchAll(PDO::FETCH_ASSOC) ?: []; } catch (Throwable $e) {} ?>
    <?php $batchUnmappedHeaders = $batchUnmappedHeaders ?? []; ?>
    <form class="gpc-form space-y-3"
          hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => 'prospect_import_commit'])); ?>"
          hx-target="#main-content" hx-swap="innerHTML">
        <input type="hidden" name="token" value="<?php echo s($token); ?>">

        <script data-fragment-script="gestion-prospectos-clientes--prospect-import-review-1">
            window.gpcSubMap = <?php echo json_encode($subsBySector, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE); ?>;
            window.gpcEscHtml = function(s) {
                return String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
            };
            window.gpcRebuildSub = function(idx) {
                const form = document.querySelector(`input[name='include[]'][value='${idx}']`)?.form;
                if (!form) return;
                const sectorSel = form.querySelector(`select[name='sector_id[${idx}]']`);
                const subSel    = form.querySelector(`select[name='subsector_id[${idx}]']`);
                if (!subSel || !sectorSel) return;
                const sid = parseInt(sectorSel.value, 10) || 0;
                const subs = window.gpcSubMap[sid] || [];
                const cur = parseInt(subSel.value, 10) || 0;
                const options = [{ value: '0', label: '— Sin subsector —' }].concat(
                    subs.map(sub => ({ value: String(sub.id), label: String(sub.name) }))
                );
                const selected = options.some(option => option.value === String(cur)) ? String(cur) : '0';
                if (window.CoreSelect && typeof window.CoreSelect.setOptions === 'function') {
                    window.CoreSelect.setOptions(subSel, options, selected);
                } else {
                    subSel.replaceChildren();
                    options.forEach(option => {
                        const node = document.createElement('option');
                        node.value = option.value;
                        node.textContent = option.label;
                        subSel.appendChild(node);
                    });
                    subSel.value = selected;
                }
            };
        </script>


        <?php if ($batchUnmappedHeaders): ?>
        <!-- Columnas no reconocidas → mapeo manual -->
        <section class="<?php echo s(ui_badge_skin_classes('warning', 'soft')); ?> rounded-md p-3 space-y-2">
            <p class="text-[10px] label-mono uppercase tracking-widest font-medium flex items-center gap-1.5">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
                <?php echo count($batchUnmappedHeaders); ?> columna<?php echo count($batchUnmappedHeaders) > 1 ? 's' : ''; ?> no reconocida<?php echo count($batchUnmappedHeaders) > 1 ? 's' : ''; ?> — asígnala<?php echo count($batchUnmappedHeaders) > 1 ? 's' : ''; ?> o ignóra<?php echo count($batchUnmappedHeaders) > 1 ? 'las' : 'la'; ?>
            </p>
            <p class="text-[11px] text-secondary">El sistema encontró columnas en el CSV cuyo nombre no reconoce automáticamente. Asigna cada una al campo correcto para que sus datos se importen.</p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 pt-1">
                <?php foreach ($batchUnmappedHeaders as $rawName => $sample): ?>
                <div class="flex items-center gap-2 bg-surface rounded-md border border-secondary/15 px-3 py-2" data-colmap-row>
                    <div class="flex-1 min-w-0">
                        <p class="text-[11px] font-semibold text-primary truncate"><?php echo s($rawName); ?></p>
                        <?php if ($sample !== ''): ?>
                        <p class="text-[10px] text-secondary truncate">Ej: <?php echo s($sample); ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="shrink-0 flex flex-col items-end gap-1">
                        <input type="hidden" name="col_map[<?php echo s($rawName); ?>]" value="" data-colmap-value>
                        <select data-colmap-select data-core-select data-core-select-placeholder="Asignar columna" data-raw-name="<?php echo s($rawName); ?>"
                                onchange="gpcColMapChanged(this)"
                                class="<?php echo s(ui_field_classes('select', 'sm', 'auto')); ?> text-[11px]">
                            <option value="">— Ignorar esta columna —</option>
                            <option value="nombre">Nombre</option>
                            <option value="empresa">Empresa</option>
                            <option value="movil">Móvil / WhatsApp</option>
                            <option value="fijo">Teléfono fijo</option>
                            <option value="email">Email</option>
                            <option value="direccion">Dirección</option>
                            <option value="provincia">Provincia / Ciudad</option>
                            <option value="web">Web</option>
                            <option value="notas">Notas</option>
                            <option value="mensaje">Mensaje personalizado</option>
                            <option disabled>──────────</option>
                            <option value="__custom__">✏️ Crear campo personalizado con este nombre</option>
                        </select>
                        <input type="text" data-colmap-custom-name
                               oninput="gpcColMapCustomChanged(this)"
                               placeholder="Nombre del campo personalizado"
                               class="<?php echo s(ui_field_classes('text', 'sm', 'auto')); ?> hidden w-48 text-[11px]">
                    </div>
                </div>
                <?php endforeach; ?>
                <script data-fragment-script="gpc-colmap-custom">
                    // Mapeo de columnas no reconocidas: el selector visible no se envía;
                    // sincroniza el hidden col_map[...] (campo de sistema o "custom:Nombre").
                    window.gpcColMapChanged = function (sel) {
                        var row    = sel.closest('[data-colmap-row]');
                        var hidden = row.querySelector('[data-colmap-value]');
                        var input  = row.querySelector('[data-colmap-custom-name]');
                        if (sel.value === '__custom__') {
                            if (input.value.trim() === '') input.value = sel.getAttribute('data-raw-name') || '';
                            input.classList.remove('hidden');
                            hidden.value = 'custom:' + input.value.trim();
                            input.focus();
                        } else {
                            input.classList.add('hidden');
                            hidden.value = sel.value;
                        }
                    };
                    window.gpcColMapCustomChanged = function (input) {
                        var row    = input.closest('[data-colmap-row]');
                        var hidden = row.querySelector('[data-colmap-value]');
                        var name   = input.value.trim();
                        hidden.value = name !== '' ? 'custom:' + name : '';
                    };
                </script>
            </div>
            <div class="flex items-center justify-between pt-2 border-t border-secondary/10 mt-1">
                <p class="text-[10px] text-secondary">La asignación se aplicará al importar. Pulsa el botón para guardar los campos y confirmar la importación de todos los registros.</p>
                <button type="submit"
                        onclick="document.querySelectorAll('input.gpc-include-row').forEach(function(c){c.checked=true;}); gpcUpdateCheckedCount();"
                        class="<?php echo s(ui_button_classes('primary', 'sm')); ?> shrink-0 ml-3">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                    Guardar y importar todo
                </button>
            </div>
        </section>
        <?php endif; ?>

        <!-- Sector / Subsector lote completo -->
        <section class="<?php echo s(ui_badge_skin_classes('info', 'soft')); ?> rounded-md p-3">
            <p class="text-[10px] label-mono uppercase tracking-widest">Sector y subsector lote completo</p>
            <p class="text-[12px] text-secondary mt-0.5 mb-2">Si eliges aquí un sector (y opcionalmente un subsector), se guardará en TODOS los prospectos importados, sustituyendo la propuesta de cada fila. Déjalo en "No aplicar" para usar el sector propio de cada fila.</p>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-2 items-end">
                <label class="space-y-0.5 min-w-0">
                    <span class="text-[10px] label-mono text-secondary uppercase">Sector</span>
                    <select id="gpc-bulk-sector" name="apply_sector_id" data-core-select data-core-select-placeholder="Seleccionar sector"
                            onchange="gpcBulkRebuildSub(); gpcBulkApplySectorToRows();"
                            class="<?php echo s(ui_field_classes('select', 'sm')); ?> text-[12px]">
                        <option value="0">— No aplicar —</option>
                        <?php foreach ($sectors as $sec): ?>
                            <option value="<?php echo (int)$sec['id']; ?>"><?php echo s((string)$sec['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="space-y-0.5 min-w-0">
                    <span class="text-[10px] label-mono text-secondary uppercase">Subsector (por defecto)</span>
                    <select id="gpc-bulk-subsector" name="apply_subsector_id" data-core-select data-core-select-placeholder="Seleccionar subsector"
                            onchange="gpcBulkApplySubsectorToRows()"
                            class="<?php echo s(ui_field_classes('select', 'sm')); ?> text-[12px]">
                        <option value="0">— Sin subsector —</option>
                    </select>
                    <span class="text-[10px] text-secondary">Se aplica a todas las filas; puedes afinar el subsector fila a fila más abajo.</span>
                </label>
            </div>
            <div class="mt-2 flex flex-wrap gap-2">
                <button type="button" onclick="gpcApplyAISectors()"
                        class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">
                    <i data-lucide="sparkles" class="w-3.5 h-3.5"></i>
                    Aplicar propuesta IA a filas sin sector
                </button>
                <button type="button"
                        onclick="document.querySelectorAll('[data-prospect-row]').forEach(r => r.setAttribute('data-user-modified','0')); gpcBulkApplySectorToRows();"
                        class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">
                    <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>
                    Aplicar a todas las filas
                </button>
            </div>
        </section>

        <?php if ($allTags): ?>
        <details class="<?php echo s(ui_badge_skin_classes('warning', 'soft')); ?> rounded-md overflow-hidden">
            <summary class="px-3 py-2 cursor-pointer select-none list-none flex items-center gap-2 text-[11px] font-medium hover:bg-neutral">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2H2v10l9.29 9.29c.94.94 2.48.94 3.42 0l6.58-6.58c.94-.94.94-2.48 0-3.42L12 2Z"/><path d="M7 7h.01"/></svg>
                <span class="label-mono uppercase tracking-widest">Etiquetar lote completo</span>
                <span class="ml-auto text-[10px] text-secondary/70 font-normal normal-case">Click para desplegar</span>
            </summary>
            <div class="px-3 pb-3 pt-1 border-t border-secondary/10">
                <p class="text-[11px] text-secondary mb-2">Aplica estas etiquetas a TODOS los prospectos importados (además de las que vengan en el CSV).</p>
                <div class="flex flex-wrap gap-1.5">
                    <?php foreach ($allTags as $t): ?>
                        <label class="inline-flex items-center gap-1.5 has-[:checked]:border-tertiary has-[:checked]:bg-tertiary/10">
                            <input type="checkbox" name="apply_tag_ids[]" value="<?php echo (int)$t['id']; ?>" class="<?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?>">
                            <span class="w-2 h-2 rounded-full" style="background-color: <?php echo s((string)$t['color']); ?>"></span>
                            <?php echo s((string)$t['name']); ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
        </details>
        <?php endif; ?>

        <script data-fragment-script="gpc-bulk-sector-picker">
            // Reconstruye el select de subsectores del bloque superior al cambiar el sector bulk.
            window.gpcBulkRebuildSub = function () {
                const sectorSel = document.getElementById('gpc-bulk-sector');
                const subSel    = document.getElementById('gpc-bulk-subsector');
                if (!sectorSel || !subSel) return;
                const sid = parseInt(sectorSel.value, 10) || 0;
                const subs = (window.gpcSubMap && window.gpcSubMap[sid]) || [];
                const options = [{ value: '0', label: '— Sin subsector —' }].concat(
                    subs.map(sub => ({ value: String(sub.id), label: String(sub.name) }))
                );
                if (window.CoreSelect && typeof window.CoreSelect.setOptions === 'function') {
                    window.CoreSelect.setOptions(subSel, options, '0');
                } else {
                    subSel.replaceChildren();
                    options.forEach(option => {
                        const node = document.createElement('option');
                        node.value = option.value;
                        node.textContent = option.label;
                        subSel.appendChild(node);
                    });
                }
            };

            function gpcSyncCoreSelects(root) {
                if (window.CoreSelect && typeof window.CoreSelect.sync === 'function') {
                    window.CoreSelect.sync(root);
                }
            }

            // Devuelve true si la fila tiene el checkbox marcado.
            function gpcRowIsIncluded(row) {
                const cb = row.querySelector('input.gpc-include-row');
                return !cb || cb.checked;
            }

            // Aplica el sector del bloque superior SOLO a las filas seleccionadas
            // que no hayan sido modificadas manualmente por el usuario.
            // Si sid === 0 ("No aplicar"), revierte esas filas al sector propuesto por IA.
            window.gpcBulkApplySectorToRows = function () {
                const sectorSel = document.getElementById('gpc-bulk-sector');
                if (!sectorSel) return;
                const sid = parseInt(sectorSel.value, 10) || 0;

                document.querySelectorAll('select[name^="sector_id["]').forEach(sel => {
                    const row = sel.closest('[data-prospect-row]');
                    if (!row) return;
                    // Solo actuar sobre filas seleccionadas
                    if (!gpcRowIsIncluded(row)) return;
                    // No sobrescribir lo que el usuario ya cambió manualmente en esa fila
                    if (row.getAttribute('data-user-modified') === '1') return;
                    const m = sel.name.match(/sector_id\[(\d+)\]/);
                    if (!m) return;
                    if (sid === 0) {
                        // Revertir al sector propuesto por IA si existe
                        const proposed = parseInt(sel.getAttribute('data-sector-proposed'), 10) || 0;
                        sel.value = String(proposed);
                    } else {
                        sel.value = String(sid);
                    }
                    window.gpcRebuildSub(parseInt(m[1], 10));
                });
                window.gpcBulkApplySubsectorToRows();
                gpcSyncCoreSelects(document.querySelector('form.gpc-form'));
            };

            window.gpcApplyAISectors = function() {
                document.querySelectorAll('[data-prospect-row]').forEach(row => {
                    if (row.getAttribute('data-user-modified') === '1') return;
                    if (!gpcRowIsIncluded(row)) return;
                    var sel = row.querySelector('select[name^="sector_id["]');
                    if (!sel) return;
                    var proposed = parseInt(sel.getAttribute('data-sector-proposed'), 10) || 0;
                    if (proposed > 0) {
                        sel.value = String(proposed);
                        var m = sel.name.match(/sector_id\[(\d+)\]/);
                        if (m) window.gpcRebuildSub(parseInt(m[1], 10));
                    }
                });
                gpcSyncCoreSelects(document.querySelector('form.gpc-form'));
            };

            // Aplica el subsector del bloque superior SOLO a las filas seleccionadas
            // cuyo sector ya coincide con el sector bulk elegido.
            window.gpcBulkApplySubsectorToRows = function () {
                const subSel    = document.getElementById('gpc-bulk-subsector');
                const sectorSel = document.getElementById('gpc-bulk-sector');
                if (!subSel || !sectorSel) return;
                const subId = parseInt(subSel.value, 10) || 0;
                const sid   = parseInt(sectorSel.value, 10) || 0;
                if (subId === 0) return;

                document.querySelectorAll('select[name^="subsector_id["]').forEach(sel => {
                    const row = sel.closest('[data-prospect-row]');
                    if (!row) return;
                    // Solo filas seleccionadas
                    if (!gpcRowIsIncluded(row)) return;
                    // Solo si el sector de la fila coincide con el bulk (evita subsectores de otro sector)
                    if (sid > 0) {
                        const rowSectorSel = row.querySelector('select[name^="sector_id["]');
                        if (rowSectorSel && parseInt(rowSectorSel.value, 10) !== sid) return;
                    }
                    const opt = Array.from(sel.options).find(o => parseInt(o.value, 10) === subId);
                    if (opt) sel.value = String(subId);
                });
                gpcSyncCoreSelects(document.querySelector('form.gpc-form'));
            };

            // Actualiza el contador de filas seleccionadas en el botón Importar.
            function gpcUpdateCheckedCount() {
                const n = document.querySelectorAll('input.gpc-include-row:checked').length;
                const span = document.getElementById('gpc-checked-count');
                if (span) span.textContent = String(n);
            }

            // Marca/desmarca todas las filas y re-aplica el sector bulk al instante.
            window.gpcImportToggleAll = function (cb) {
                const form = cb.closest('form');
                if (!form) return;
                form.querySelectorAll('input.gpc-include-row').forEach(c => { c.checked = cb.checked; });
                gpcUpdateCheckedCount();
                // Re-sincronizar sector/subsector bulk con el nuevo estado de selección
                window.gpcBulkApplySectorToRows();
            };

            // Al marcar/desmarcar UNA fila:
            // - actualiza el contador
            // - aplica o revierte el sector bulk en esa fila concreta según quede marcada o no
            window.gpcImportToggleRow = function(cb) {
                gpcUpdateCheckedCount();

                const row = cb.closest('[data-prospect-row]');
                if (!row) return;

                const sectorSel = document.getElementById('gpc-bulk-sector');
                const subSel    = document.getElementById('gpc-bulk-subsector');
                const sid    = sectorSel ? (parseInt(sectorSel.value, 10) || 0) : 0;
                const subId  = subSel    ? (parseInt(subSel.value, 10)    || 0) : 0;
                const rowSel = row.querySelector('select[name^="sector_id["]');
                const rowSubSel = row.querySelector('select[name^="subsector_id["]');

                if (cb.checked) {
                    // Fila recién seleccionada: aplicar sector bulk si hay uno elegido
                    // y la fila no fue modificada manualmente
                    if (sid > 0 && row.getAttribute('data-user-modified') !== '1' && rowSel) {
                        const m = rowSel.name.match(/sector_id\[(\d+)\]/);
                        rowSel.value = String(sid);
                        if (m) window.gpcRebuildSub(parseInt(m[1], 10));
                        // Aplicar subsector si coincide
                        if (subId > 0 && rowSubSel) {
                            const opt = Array.from(rowSubSel.options).find(o => parseInt(o.value, 10) === subId);
                            if (opt) rowSubSel.value = String(subId);
                        }
                    }
                } else {
                    // Fila recién deseleccionada: revertir al sector propuesto por IA
                    // (solo si no fue modificada manualmente)
                    if (row.getAttribute('data-user-modified') !== '1' && rowSel) {
                        const proposed = parseInt(rowSel.getAttribute('data-sector-proposed'), 10) || 0;
                        const m = rowSel.name.match(/sector_id\[(\d+)\]/);
                        rowSel.value = String(proposed);
                        if (m) window.gpcRebuildSub(parseInt(m[1], 10));
                    }
                }
                gpcSyncCoreSelects(row);
            };

            // Inicializa el contador al cargar.
            gpcUpdateCheckedCount();
        </script>

        <section class="bg-surface rounded-lg border border-secondary/15 overflow-hidden">
            <header class="px-3 py-2 bg-neutral/60 flex items-start gap-3 text-[10px] label-mono text-secondary uppercase tracking-widest">
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> w-2/5 flex items-center gap-2 shrink-0 normal-case">
                    <input type="checkbox" id="gpc-select-all"
                           onchange="gpcImportToggleAll(this)"
                           class="<?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?>">
                    <span class="label-mono uppercase text-[10px] text-secondary">Incluir todo · Empresa</span>
                </label>
                <div class="flex-1 grid grid-cols-3 gap-3 min-w-0">
                    <span>Contacto</span>
                    <span>Sector · Subsector</span>
                    <span>Duplicado</span>
                </div>
            </header>

            <div class="divide-y divide-secondary/10">
                <?php foreach ($rows as $row):
                    $idx = (int)$row['idx'];
                    $isDup = !empty($row['dup_base_id']) || !empty($row['dup_in_batch']);
                    $bgCls = $isDup ? 'bg-amber-50/30' : (!empty($row['invalid_email']) ? 'bg-red-50/20' : '');
                ?>
                    <div data-prospect-row="<?php echo $idx; ?>" data-user-modified="0" class="px-3 py-2 flex items-start gap-3 text-[12px] <?php echo $bgCls; ?>">
                        <!-- Izquierda: incluir + nombre/empresa -->
                        <label class="w-2/5 flex items-start gap-2 min-w-0 shrink-0 cursor-pointer">
                            <input type="checkbox" name="include[]" value="<?php echo $idx; ?>"
                                   onchange="gpcImportToggleRow(this)"
                                   class="<?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?> mt-1 gpc-include-row">
                            <div class="min-w-0">
                                <p class="font-semibold text-primary truncate"><?php echo s((string)$row['nombre']); ?></p>
                                <?php if ($row['empresa']): ?><p class="text-[10px] text-secondary truncate"><?php echo s((string)$row['empresa']); ?></p><?php endif; ?>
                                <span class="inline-block mt-0.5 px-1 py-0.5 rounded text-[9px] bg-secondary/10 text-secondary"><?php echo s((string)$row['tipo']); ?></span>
                            </div>
                        </label>
                        <!-- Derecha: contacto · sector · duplicado -->
                        <div class="flex-1 grid grid-cols-3 gap-3 min-w-0">
                            <div class="text-[11px] text-secondary min-w-0">
                                <?php if ($row['movil']): ?><p class="truncate">📱 <?php echo s((string)$row['movil']); ?></p><?php endif; ?>
                                <?php if ($row['email']): ?>
                                    <p <?php echo !empty($row['invalid_email']) ? 'data-ds-accent="danger" data-ds-accent-role="text"' : ''; ?> class="truncate">
                                        ✉ <?php echo s((string)$row['email']); ?>
                                    </p>
                                <?php endif; ?>
                                <?php if ($row['provincia']): ?><p class="truncate text-[10px]">📍 <?php echo s((string)$row['provincia']); ?></p><?php endif; ?>
                            </div>
                            <div class="min-w-0">
                                <select name="sector_id[<?php echo $idx; ?>]" data-core-select data-core-select-placeholder="Seleccionar sector"
                                        data-sector-proposed="<?php echo (int)($row['sector_proposed_id'] ?? 0); ?>"
                                        onchange="this.closest('[data-prospect-row]').setAttribute('data-user-modified','1'); gpcRebuildSub(<?php echo $idx; ?>);"
                                        class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?> text-[11px]">
                                    <option value="0">— Sin sector —</option>
                                    <?php foreach ($sectors as $sec): ?>
                                        <option value="<?php echo (int)$sec['id']; ?>">
                                            <?php echo s((string)$sec['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <select name="subsector_id[<?php echo $idx; ?>]" data-core-select data-core-select-placeholder="Seleccionar subsector"
                                        class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?> mt-1 text-[11px]">
                                    <option value="0">— Sin subsector —</option>
                                    <?php foreach (($subsBySector[(int)($row['sector_proposed_id'] ?? 0)] ?? []) as $ss): ?>
                                        <option value="<?php echo (int)$ss['id']; ?>"><?php echo s((string)$ss['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (!empty($row['sector_proposed_name'])): ?>
                                    <p class="text-[9px] text-secondary mt-0.5">
                                        Propuesta IA: <strong><?php echo s((string)$row['sector_proposed_name']); ?></strong>
                                        (<?php echo (int)round((float)$row['sector_confidence'] * 100); ?>%)
                                    </p>
                                <?php endif; ?>
                            </div>
                            <div class="min-w-0">
                                <?php if (!empty($row['dup_base_id'])): ?>
                                    <p data-ds-accent="warning" data-ds-accent-role="text" class="text-[10px] mb-1">
                                        Coincide con base: <strong>#<?php echo (int)$row['dup_base_id']; ?> <?php echo s((string)$row['dup_base_name']); ?></strong>
                                    </p>
                                    <div class="flex flex-wrap gap-2 text-[10px]">
                                        <label class="inline-flex items-center gap-1"><input type="radio" name="dup_action[<?php echo $idx; ?>]" value="skip" checked class="<?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?>"> Saltar</label>
                                        <label class="inline-flex items-center gap-1"><input type="radio" name="dup_action[<?php echo $idx; ?>]" value="merge" class="<?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?>"> Fusionar</label>
                                        <label class="inline-flex items-center gap-1"><input type="radio" name="dup_action[<?php echo $idx; ?>]" value="duplicate" class="<?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?>"> Duplicar</label>
                                    </div>
                                <?php elseif (!empty($row['dup_in_batch'])): ?>
                                    <p data-ds-accent="warning" data-ds-accent-role="text" class="text-[10px]">
                                        Aparece más de una vez en el CSV<?php echo !empty($row['dup_reason']) ? ' (mismo ' . s((string)$row['dup_reason']) . ')' : ''; ?>.
                                    </p>
                                    <div class="flex flex-wrap gap-2 text-[10px]">
                                        <label class="inline-flex items-center gap-1"><input type="radio" name="dup_action[<?php echo $idx; ?>]" value="skip" checked class="<?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?>"> Saltar</label>
                                        <label class="inline-flex items-center gap-1"><input type="radio" name="dup_action[<?php echo $idx; ?>]" value="duplicate" class="<?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?>"> Crear</label>
                                    </div>
                                <?php else: ?>
                                    <span data-ds-accent="success" data-ds-accent-role="text" class="text-[10px]">✓ nuevo</span>
                                <?php endif; ?>
                                <?php if ($allTags): ?>
                                <details class="mt-1.5">
                                    <summary class="cursor-pointer select-none list-none inline-flex items-center gap-1 text-[9px] text-secondary hover:text-primary">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="10" height="10" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2H2v10l9.29 9.29c.94.94 2.48.94 3.42 0l6.58-6.58c.94-.94.94-2.48 0-3.42L12 2Z"/><path d="M7 7h.01"/></svg>
                                        Etiquetas
                                    </summary>
                                    <div class="mt-1 flex flex-wrap gap-1">
                                        <?php foreach ($allTags as $t): ?>
                                        <label class="inline-flex items-center gap-1 px-1 py-0.5 rounded text-[9px] border border-secondary/15 bg-surface cursor-pointer has-[:checked]:border-tertiary has-[:checked]:bg-tertiary/10">
                                            <input type="checkbox" name="tag_ids[<?php echo $idx; ?>][]" value="<?php echo (int)$t['id']; ?>" class="<?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?>">
                                            <span class="w-1.5 h-1.5 rounded-full shrink-0" style="background-color:<?php echo s((string)$t['color']); ?>"></span>
                                            <?php echo s((string)$t['name']); ?>
                                        </label>
                                        <?php endforeach; ?>
                                    </div>
                                </details>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php $msgVal = trim((string)($row['mensaje'] ?? '')); if ($msgVal !== ''): ?>
                        <div class="px-3 pb-2 mt-0.5">
                            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">
                                Mensaje WhatsApp / Email
                            </label>
                            <textarea name="mensaje[<?php echo $idx; ?>]" rows="2"
                                      class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?> w-full resize-y"
                                      placeholder="Mensaje personalizado para este prospecto…"><?php echo s($msgVal); ?></textarea>
                        </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <?php if (!$rows): ?>
                    <p class="px-3 py-4 text-[12px] text-secondary text-center">No quedan filas pendientes.</p>
                <?php endif; ?>
            </div>
        </section>

        <div class="flex items-center justify-end gap-2">
            <button type="button"
                    hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => 'prospect_import_cancel'])); ?>"
                    hx-vals='<?php echo json_encode(['token' => $token], JSON_HEX_APOS | JSON_HEX_QUOT); ?>'
                    hx-target="#main-content" hx-swap="innerHTML"
                    hx-confirm="<?php echo $reviewLeftovers
                        ? '¿Descartar las filas pendientes? No podrás recuperarlas.'
                        : '¿Cancelar la importación? Se perderán las filas pendientes.'; ?>"
                    class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">
                Cancelar<?php echo $reviewLeftovers ? ' importación de pendientes' : ''; ?>
            </button>
            <button type="submit" id="gpc-import-btn" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>" data-motion-pop="1">
                <?php echo $reviewLeftovers ? 'Importar pendientes' : 'Importar'; ?>
                (<span id="gpc-checked-count">0</span> filas)
            </button>
        </div>
    </form>
</div>
<?php echo gpc_enter_to_next_script(); ?>
