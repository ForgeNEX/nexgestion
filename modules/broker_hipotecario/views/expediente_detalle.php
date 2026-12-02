<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

$exp_id = (int) ($_GET['id'] ?? 0);

if ($exp_id <= 0) {
    echo '<div class="p-8 text-center text-secondary">ID de expediente no válido.</div>';
    return;
}

$actionOk    = $module_action_result['ok']    ?? null;
$actionError = $module_action_result['error'] ?? null;
$permissionManager = $gestor_modulos ?? null;
$canEditExpediente = is_object($permissionManager)
    && method_exists($permissionManager, 'tienePermiso')
    && $permissionManager->tienePermiso('broker_hipotecario', 'broker_expediente_detalle.editar', $current_group_id ?? null);

try {
    $stmt = $pdo->prepare("
        SELECT e.*,
               c.name  AS cliente_nombre,
               b.nombre AS banco_nombre,
               n.nombre AS notaria_nombre,
               COALESCE(NULLIF(pcol.name, ''), col.nombre) AS colaborador_nombre,
               i.referencia AS inmueble_ref, i.direccion AS inmueble_dir
        FROM broker_expedientes e
        JOIN clients c ON c.id = e.client_id
        LEFT JOIN broker_bancos b ON b.id = e.banco_id
        LEFT JOIN broker_notarias n ON n.id = e.notaria_id
        LEFT JOIN broker_colaboradores col ON col.id = e.colaborador_id
        LEFT JOIN prospects pcol ON pcol.id = col.prospect_id
        LEFT JOIN broker_inmuebles i ON i.id = e.inmueble_id
        WHERE e.id = ?
    ");
    $stmt->execute([$exp_id]);
    $exp = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $exp = null;
}

if (!$exp) {
    echo '<div class="p-8 text-center text-secondary">Expediente no encontrado.</div>';
    return;
}

// Hitos
$hitos_raw = [];
try {
    $sh = $pdo->prepare('SELECT * FROM broker_hitos_expediente WHERE expediente_id=? ORDER BY FIELD(tipo,"fein","oferta_vinculante","tasacion","firma")');
    $sh->execute([$exp_id]);
    $hitos_raw = $sh->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $hitos_raw = []; }
$hitos = array_column($hitos_raw, null, 'tipo');

// Ofertas
$ofertas = [];
try {
    $so = $pdo->prepare('SELECT o.*, b.nombre AS banco_nombre FROM broker_ofertas_bancarias o JOIN broker_bancos b ON b.id=o.banco_id WHERE o.expediente_id=? ORDER BY o.creado_en');
    $so->execute([$exp_id]);
    $ofertas = $so->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $ofertas = []; }

// Notas
$notas = [];
try {
    $sn = $pdo->prepare('SELECT no.*, u.name AS autor FROM broker_notas_expediente no LEFT JOIN users u ON u.id=no.user_id WHERE no.expediente_id=? ORDER BY no.creado_en DESC');
    $sn->execute([$exp_id]);
    $notas = $sn->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $notas = []; }

// Perfil financiero del titular
$ingresos = [];
$deudas   = [];
try {
    $si = $pdo->prepare('SELECT * FROM broker_ingresos WHERE client_id=? ORDER BY creado_en');
    $si->execute([$exp['client_id']]);
    $ingresos = $si->fetchAll(PDO::FETCH_ASSOC);

    $sd = $pdo->prepare('SELECT * FROM broker_deudas WHERE client_id=? ORDER BY creado_en');
    $sd->execute([$exp['client_id']]);
    $deudas = $sd->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $ingresos = []; $deudas = []; }

$total_ingresos = array_sum(array_column($ingresos, 'prorrateo_mensual'));
$total_deudas   = array_sum(array_column($deudas,   'cuota_mensual'));
$dti = ($total_ingresos > 0) ? round($total_deudas / $total_ingresos * 100, 1) : null;

// Bancos para selector de ofertas
$bancos_lista = [];
try {
    $bancos_lista = $pdo->query('SELECT id, nombre FROM broker_bancos WHERE activo=1 ORDER BY nombre')->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $bancos_lista = []; }

// Tonos semánticos y labels de estado expediente
$estado_exp_meta = [
    'nuevo'         => ['label' => 'Nuevo',         'tone' => 'info'],
    'documentacion' => ['label' => 'Documentación', 'tone' => 'warning'],
    'analisis'      => ['label' => 'Análisis',      'tone' => 'special'],
    'aprobado'      => ['label' => 'Aprobado',      'tone' => 'success'],
    'firma'         => ['label' => 'Firma',          'tone' => 'info'],
    'cerrado'       => ['label' => 'Cerrado',        'tone' => 'neutral'],
    'cancelado'     => ['label' => 'Cancelado',      'tone' => 'danger'],
];
$estado_actual = $estado_exp_meta[$exp['estado']] ?? ['label' => $exp['estado'], 'tone' => 'neutral'];

$hito_labels = [
    'fein'              => 'FEIN',
    'oferta_vinculante' => 'Oferta Vinculante',
    'tasacion'          => 'Tasación',
    'firma'             => 'Firma',
];

$oferta_estado_tone = [
    'pendiente'  => 'warning',
    'aceptada'   => 'success',
    'rechazada'  => 'danger',
];

$hitos_completos = count(array_filter($hitos_raw, fn($h) => $h['completado']));
$hitos_total     = count($hitos_raw);
$progreso_pct    = $hitos_total > 0 ? round($hitos_completos / $hitos_total * 100) : 0;
$honorarios_fijos = isset($exp['honorarios_fijos']) ? (float)$exp['honorarios_fijos'] : null;
$honorarios_pct = isset($exp['honorarios_porcentaje']) ? (float)$exp['honorarios_porcentaje'] : null;
$cesion_pct = isset($exp['cesion_honorarios']) ? (float)$exp['cesion_honorarios'] : null;
?>

<div x-data="{ tab: 'hitos', openOferta: false, editOferta: null, openHito: null, openNota: false }"
     class="p-6 space-y-6">

    <?php if ($actionError): ?>
        <div data-ds-accent="danger" data-ds-accent-role="text" role="alert" aria-live="assertive" class="rounded-md border border-danger/30 bg-danger/10 px-4 py-3 label-mono text-[10px] text-danger"><?php echo s($actionError); ?></div>
    <?php endif; ?>

    <!-- Header -->
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <div class="flex items-center gap-3 mb-1">
                <button hx-get="router.php?view=broker_expedientes" hx-target="#main-content"
                        class="label-mono text-[9px] text-tertiary hover:text-primary">← Expedientes</button>
                <span class="label-mono text-[9px] text-tertiary">·</span>
                <span class="label-mono text-[10px] text-secondary"><?php echo s($exp['codigo']); ?></span>
            </div>
            <h1 class="font-display text-2xl font-bold text-primary tracking-tight"><?php echo s($exp['cliente_nombre']); ?></h1>
            <p class="label-mono text-[10px] text-secondary mt-1">
                <?php echo $exp['precio_compraventa'] ? '€' . number_format((float)$exp['precio_compraventa'], 0, ',', '.') . ' compraventa' : ''; ?>
                <?php echo ($exp['precio_compraventa'] && $exp['hipoteca_solicitada']) ? ' · ' : ''; ?>
                <?php echo $exp['hipoteca_solicitada'] ? '€' . number_format((float)$exp['hipoteca_solicitada'], 0, ',', '.') . ' hipoteca' : ''; ?>
                <?php echo $exp['plazo_anios'] ? ' · ' . (int)$exp['plazo_anios'] . ' años' : ''; ?>
            </p>
        </div>
        <div class="flex items-center gap-3">
            <span data-ds-accent="<?php echo s($estado_actual['tone']); ?>" data-ds-component="badge" class="inline-flex px-2 py-1 rounded-xs border label-mono text-[9px] <?php echo s(ui_badge_skin_classes($estado_actual['tone'], 'soft')); ?>">
                <?php echo $estado_actual['label']; ?>
            </span>
            <!-- Cambio de estado rápido -->
            <?php if ($canEditExpediente): ?>
            <form hx-post="router.php?action=update_expediente_status&view=broker_expediente_detalle&id=<?php echo $exp_id; ?>"
                  hx-target="#main-content" class="flex items-center gap-2">
                <input type="hidden" name="id" value="<?php echo $exp_id; ?>">
                <select name="estado" data-core-select data-core-select-engine="native" onchange="this.form.requestSubmit()"
                        class="<?php echo s(ui_field_classes('select', 'sm', 'auto')); ?> label-mono text-[9px]">
                    <?php foreach ($estado_exp_meta as $slug => $meta): ?>
                        <option value="<?php echo $slug; ?>" <?php if ($exp['estado'] === $slug) echo 'selected'; ?>>
                            <?php echo $meta['label']; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
            <?php endif; ?>
        </div>
    </div>

    <!-- Info grid -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <?php
        $info_items = [
            ['Banco',        $exp['banco_nombre']        ?? '—'],
            ['Notaría',      $exp['notaria_nombre']      ?? '—'],
            ['Colaborador',  $exp['colaborador_nombre']  ?? '—'],
            ['Inmueble',     $exp['inmueble_ref'] ? $exp['inmueble_ref'] . ' · ' . ($exp['inmueble_dir'] ?? '') : '—'],
        ];
        foreach ($info_items as [$label, $value]):
        ?>
        <div class="bg-surface rounded-lg border border-secondary/10 px-4 py-3">
            <p class="label-mono text-[9px] text-secondary mb-1"><?php echo $label; ?></p>
            <p class="text-sm font-semibold text-primary truncate"><?php echo s((string)$value); ?></p>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Honorarios -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div class="bg-surface rounded-lg border border-secondary/10 px-4 py-3">
            <p class="label-mono text-[9px] text-secondary mb-1">Honorarios fijos</p>
            <p class="text-sm font-semibold text-primary">
                <?php echo $honorarios_fijos !== null && $honorarios_fijos > 0 ? '€' . number_format($honorarios_fijos, 2, ',', '.') : '—'; ?>
            </p>
        </div>
        <div class="bg-surface rounded-lg border border-secondary/10 px-4 py-3">
            <p class="label-mono text-[9px] text-secondary mb-1">Honorarios %</p>
            <p class="text-sm font-semibold text-primary">
                <?php echo $honorarios_pct !== null && $honorarios_pct > 0 ? number_format($honorarios_pct, 2, ',', '.') . '%' : '—'; ?>
            </p>
        </div>
        <div class="bg-surface rounded-lg border border-secondary/10 px-4 py-3">
            <p class="label-mono text-[9px] text-secondary mb-1">Cesión honorarios %</p>
            <p class="text-sm font-semibold text-primary">
                <?php echo $cesion_pct !== null && $cesion_pct > 0 ? number_format($cesion_pct, 2, ',', '.') . '%' : '—'; ?>
            </p>
        </div>
    </div>

    <!-- Progreso hitos -->
    <div class="bg-surface rounded-lg border border-secondary/10 px-4 py-3">
        <div class="flex items-center justify-between mb-2">
            <p class="label-mono text-[9px] text-secondary">Progreso del expediente</p>
            <p class="label-mono text-[9px] text-secondary"><?php echo $hitos_completos; ?>/<?php echo $hitos_total; ?> hitos</p>
        </div>
        <div class="w-full bg-neutral rounded-full h-1.5">
            <div data-ds-component="progress" data-ds-accent="success" data-ds-accent-role="indicator" class="bg-success h-1.5 rounded-full transition-all" style="width: <?php echo $progreso_pct; ?>%"></div>
        </div>
    </div>

    <!-- Tabs -->
    <div class="border-b border-secondary/10">
        <nav class="flex gap-1 -mb-px">
            <?php
            $tabs = [
                ['hitos',   'Hitos',   $hitos_total . ' pasos'],
                ['ofertas', 'Ofertas', count($ofertas) . ' bancos'],
                ['notas',   'Notas',   count($notas)],
                ['perfil',  'Perfil Financiero', ''],
            ];
            foreach ($tabs as [$key, $label, $badge]):
            ?>
            <button @click="tab = '<?php echo $key; ?>'"
                    :class="tab === '<?php echo $key; ?>' ? 'border-b-2 border-primary text-primary' : 'text-secondary hover:text-primary'"
                    class="label-mono text-[10px] px-4 py-2.5 transition-colors whitespace-nowrap">
                <?php echo $label; ?>
                <?php if ($badge !== ''): ?>
                    <span data-ds-accent="neutral" data-ds-component="badge" class="ml-1 label-mono text-[8px] border rounded px-1.5 py-0.5 <?php echo s(ui_badge_skin_classes('neutral', 'soft')); ?>"><?php echo $badge; ?></span>
                <?php endif; ?>
            </button>
            <?php endforeach; ?>
        </nav>
    </div>

    <!-- ── TAB: HITOS ── -->
    <div x-show="tab === 'hitos'" x-transition.opacity>
        <div class="space-y-2">
            <?php foreach ($hito_labels as $tipo => $label):
                $h = $hitos[$tipo] ?? null;
                if (!$h) continue;
                $completado = (bool)$h['completado'];
            ?>
            <div class="bg-surface rounded-lg border border-secondary/10 p-4"
                 x-data="{ open: false }">
                <div class="flex items-center gap-3">
                    <!-- Toggle checkbox -->
                    <?php if ($canEditExpediente): ?>
                    <form hx-post="router.php?action=toggle_hito&view=broker_expediente_detalle&id=<?php echo $exp_id; ?>"
                          hx-target="#main-content" class="shrink-0">
                        <input type="hidden" name="id" value="<?php echo (int)$h['id']; ?>">
                        <input type="hidden" name="expediente_id" value="<?php echo $exp_id; ?>">
                        <button type="submit"
                                class="w-5 h-5 rounded border-2 flex items-center justify-center transition-colors
                                       <?php echo $completado ? 'bg-success border-success' : 'border-secondary/30 hover:border-success'; ?>">
                            <?php if ($completado): ?>
                                <svg class="w-3 h-3 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                </svg>
                            <?php endif; ?>
                        </button>
                    </form>
                    <?php endif; ?>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-semibold <?php echo $completado ? 'text-secondary line-through' : 'text-primary'; ?>">
                            <?php echo $label; ?>
                        </p>
                        <?php if ($h['fecha']): ?>
                            <p class="label-mono text-[9px] text-secondary"><?php echo date('d/m/Y', strtotime($h['fecha'])); ?></p>
                        <?php endif; ?>
                    </div>
                    <?php if ($canEditExpediente): ?><button @click="open = !open"
                            class="label-mono text-[9px] text-tertiary hover:text-primary px-2 py-1 rounded border border-secondary/10">
                        Editar
                    </button><?php endif; ?>
                </div>
                <!-- Inline edit form -->
                <?php if ($canEditExpediente): ?><div x-show="open" x-transition.opacity class="mt-3 pt-3 border-t border-secondary/10">
                    <form hx-post="router.php?action=save_hito&view=broker_expediente_detalle&id=<?php echo $exp_id; ?>"
                          hx-target="#main-content" class="grid grid-cols-2 gap-3">
                        <input type="hidden" name="id" value="<?php echo (int)$h['id']; ?>">
                        <input type="hidden" name="expediente_id" value="<?php echo $exp_id; ?>">
                        <div>
                            <label class="label-mono text-[9px] text-secondary block mb-1">Fecha</label>
                            <input type="text" name="fecha" value="<?php echo s((string)($h['fecha'] ?? '')); ?>" data-core-datepicker data-core-datepicker-placeholder="Fecha" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d"
                                   class="<?php echo s(ui_field_classes('text', 'md')); ?>">
                        </div>
                        <div>
                            <label class="label-mono text-[9px] text-secondary block mb-1">Notas</label>
                            <input type="text" name="notas" value="<?php echo s((string)($h['notas'] ?? '')); ?>"
                                   placeholder="Observaciones..."
                                   class="<?php echo s(ui_field_classes('text', 'md')); ?>">
                        </div>
                        <div class="col-span-2 flex justify-end gap-2">
                            <button type="button" @click="open = false" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Cancelar</button>
                            <button type="submit" class="<?php echo s(ui_button_classes('primary', 'sm')); ?>">Guardar</button>
                        </div>
                    </form>
                </div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- ── TAB: OFERTAS ── -->
    <div x-show="tab === 'ofertas'" x-transition.opacity>
        <div class="flex items-center justify-between mb-4">
            <p class="label-mono text-[10px] text-secondary">Comparativa de ofertas bancarias</p>
            <?php if ($canEditExpediente): ?><button @click="openOferta = true; editOferta = null"
                    class="label-mono text-[9px] text-primary border border-primary/30 bg-primary/5 hover:bg-primary/10 rounded px-3 py-1.5">
                + Añadir oferta
            </button><?php endif; ?>
        </div>

        <?php if (empty($ofertas)): ?>
            <p class="label-mono text-[10px] text-secondary text-center py-8">No hay ofertas registradas.</p>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[700px]">
                <thead>
                    <tr class="bg-neutral/40 border-b border-secondary/10">
                        <th class="px-4 py-3 label-mono text-secondary">Banco</th>
                        <th class="px-4 py-3 label-mono text-secondary">TIN</th>
                        <th class="px-4 py-3 label-mono text-secondary">TAE</th>
                        <th class="px-4 py-3 label-mono text-secondary">Cuota/mes</th>
                        <th class="px-4 py-3 label-mono text-secondary">Plazo</th>
                        <th class="px-4 py-3 label-mono text-secondary">Estado</th>
                        <th class="px-4 py-3 label-mono text-secondary"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php foreach ($ofertas as $of): ?>
                    <tr class="hover:bg-neutral/30 transition-colors">
                        <td class="px-4 py-3 text-sm font-semibold text-primary"><?php echo s($of['banco_nombre']); ?></td>
                        <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo number_format((float)$of['tin'], 3); ?>%</td>
                        <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo $of['tae'] ? number_format((float)$of['tae'], 3) . '%' : '—'; ?></td>
                        <td class="px-4 py-3 label-mono text-[10px] text-primary font-semibold">€<?php echo number_format((float)$of['cuota'], 2, ',', '.'); ?></td>
                        <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo (int)$of['plazo_anios']; ?> años</td>
                        <td class="px-4 py-3">
                            <?php $ofertaTone = $oferta_estado_tone[$of['estado']] ?? 'neutral'; ?>
                            <span data-ds-accent="<?php echo s($ofertaTone); ?>" data-ds-component="badge" class="inline-flex px-2 py-1 rounded-xs border label-mono text-[9px] <?php echo s(ui_badge_skin_classes($ofertaTone, 'soft')); ?>">
                                <?php echo ucfirst($of['estado']); ?>
                            </span>
                        </td>
                        <td class="px-4 py-3" onclick="event.stopPropagation()">
                            <?php if ($canEditExpediente): ?><div class="flex items-center gap-2">
                                <button @click="editOferta = <?php echo htmlspecialchars(json_encode($of), ENT_QUOTES); ?>; openOferta = true"
                                        class="label-mono text-[9px] text-secondary hover:text-primary">Editar</button>
                                <form hx-post="router.php?action=delete_oferta&view=broker_expediente_detalle&id=<?php echo $exp_id; ?>"
                                      hx-target="#main-content"
                                      onsubmit="return confirm('¿Eliminar esta oferta?')">
                                    <input type="hidden" name="id" value="<?php echo (int)$of['id']; ?>">
                                    <input type="hidden" name="expediente_id" value="<?php echo $exp_id; ?>">
                                    <button type="submit" data-ds-accent="danger" data-ds-accent-role="text" class="label-mono text-[9px] text-danger">Eliminar</button>
                                </form>
                            </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <!-- Modal oferta -->
        <?php if ($canEditExpediente): ?><div x-show="openOferta" x-transition.opacity @keydown.escape.window="openOferta = false"
             class="fixed inset-0 bg-black/40 z-50 flex items-center justify-center p-4">
            <div @click.outside="openOferta = false"
                 class="bg-surface rounded-xl border border-secondary/10 w-full max-w-lg p-6 shadow-xl">
                <h2 class="font-display font-bold text-primary text-lg mb-5"
                    x-text="editOferta ? 'Editar Oferta' : 'Nueva Oferta'"></h2>
                <form hx-post="router.php?action=save_oferta&view=broker_expediente_detalle&id=<?php echo $exp_id; ?>"
                      hx-target="#main-content"
                      @htmx:before-request="openOferta = false"
                      class="space-y-4">
                    <input type="hidden" name="expediente_id" value="<?php echo $exp_id; ?>">
                    <template x-if="editOferta"><input type="hidden" name="id" :value="editOferta.id"></template>

                    <div>
                        <label class="label-mono text-[9px] text-secondary block mb-1">Banco *</label>
                        <select name="banco_id" data-core-select data-core-select-engine="native" :value="editOferta?.banco_id ?? ''"
                                class="<?php echo s(ui_field_classes('select', 'md')); ?>">
                            <option value="">Seleccionar banco…</option>
                            <?php foreach ($bancos_lista as $b): ?>
                            <option value="<?php echo $b['id']; ?>"><?php echo s($b['nombre']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <label class="label-mono text-[9px] text-secondary block mb-1">TIN % *</label>
                            <input type="number" name="tin" step="0.001" min="0" :value="editOferta?.tin ?? ''"
                                   class="<?php echo s(ui_field_classes('text', 'md')); ?>">
                        </div>
                        <div>
                            <label class="label-mono text-[9px] text-secondary block mb-1">TAE %</label>
                            <input type="number" name="tae" step="0.001" min="0" :value="editOferta?.tae ?? ''"
                                   class="<?php echo s(ui_field_classes('text', 'md')); ?>">
                        </div>
                        <div>
                            <label class="label-mono text-[9px] text-secondary block mb-1">Plazo (años)</label>
                            <input type="number" name="plazo_anios" min="1" max="40" :value="editOferta?.plazo_anios ?? 30"
                                   class="<?php echo s(ui_field_classes('text', 'md')); ?>">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="label-mono text-[9px] text-secondary block mb-1">Cuota mensual € *</label>
                            <input type="number" name="cuota" step="0.01" min="0" :value="editOferta?.cuota ?? ''"
                                   class="<?php echo s(ui_field_classes('text', 'md')); ?>">
                        </div>
                        <div>
                            <label class="label-mono text-[9px] text-secondary block mb-1">Estado</label>
                            <select name="estado" data-core-select data-core-select-engine="native"
                                    class="<?php echo s(ui_field_classes('select', 'md')); ?>">
                                <option value="pendiente" :selected="!editOferta || editOferta.estado==='pendiente'">Pendiente</option>
                                <option value="aceptada"  :selected="editOferta?.estado==='aceptada'">Aceptada</option>
                                <option value="rechazada" :selected="editOferta?.estado==='rechazada'">Rechazada</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="label-mono text-[9px] text-secondary block mb-1">Vinculaciones</label>
                        <input type="text" name="vinculaciones" :value="editOferta?.vinculaciones ?? ''"
                               placeholder="Seguro vida, nómina domiciliada…"
                               class="<?php echo s(ui_field_classes('text', 'md')); ?>">
                    </div>
                    <div>
                        <label class="label-mono text-[9px] text-secondary block mb-1">Notas</label>
                        <textarea name="notas" rows="2" :value="editOferta?.notas ?? ''"
                                  class="<?php echo s(ui_field_classes('textarea', 'md')); ?> resize-none"></textarea>
                    </div>
                    <div class="flex justify-end gap-3 pt-2">
                        <button type="button" @click="openOferta = false" class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">Cancelar</button>
                        <button type="submit" class="<?php echo s(ui_button_classes('primary', 'md')); ?>">Guardar oferta</button>
                    </div>
                </form>
            </div>
        </div><?php endif; ?>
    </div>

    <!-- ── TAB: NOTAS ── -->
    <div x-show="tab === 'notas'" x-transition.opacity>
        <div class="flex items-center justify-between mb-4">
            <p class="label-mono text-[10px] text-secondary">Notas internas</p>
            <?php if ($canEditExpediente): ?><button @click="openNota = !openNota"
                    class="label-mono text-[9px] text-primary border border-primary/30 bg-primary/5 hover:bg-primary/10 rounded px-3 py-1.5">
                + Añadir nota
            </button><?php endif; ?>
        </div>

        <!-- Formulario nueva nota -->
        <?php if ($canEditExpediente): ?><div x-show="openNota" x-transition.opacity class="mb-4">
            <form hx-post="router.php?action=save_nota_expediente&view=broker_expediente_detalle&id=<?php echo $exp_id; ?>"
                  hx-target="#main-content"
                  @htmx:before-request="openNota = false"
                  class="bg-surface rounded-lg border border-secondary/10 p-4 space-y-3">
                <input type="hidden" name="expediente_id" value="<?php echo $exp_id; ?>">
                <textarea name="contenido" rows="3" placeholder="Escribe una nota…" required
                          class="<?php echo s(ui_field_classes('textarea', 'md')); ?> resize-none"></textarea>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="openNota = false" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Cancelar</button>
                    <button type="submit" class="<?php echo s(ui_button_classes('primary', 'sm')); ?>">Guardar</button>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <?php if (empty($notas)): ?>
            <p class="label-mono text-[10px] text-secondary text-center py-8">Sin notas registradas.</p>
        <?php else: ?>
        <div class="space-y-3">
            <?php foreach ($notas as $nota): ?>
            <div class="bg-surface rounded-lg border border-secondary/10 px-4 py-3">
                <div class="flex items-start justify-between gap-3">
                    <p class="text-sm text-primary whitespace-pre-wrap"><?php echo s($nota['contenido']); ?></p>
                    <?php if ($canEditExpediente): ?><form hx-post="router.php?action=delete_nota_expediente&view=broker_expediente_detalle&id=<?php echo $exp_id; ?>"
                          hx-target="#main-content"
                          onsubmit="return confirm('¿Eliminar esta nota?')" class="shrink-0">
                        <input type="hidden" name="id" value="<?php echo (int)$nota['id']; ?>">
                        <input type="hidden" name="expediente_id" value="<?php echo $exp_id; ?>">
                        <button type="submit" data-ds-accent="danger" data-ds-accent-role="text" class="label-mono text-[9px] text-danger">✕</button>
                    </form>
                    <?php endif; ?>
                </div>
                <p class="label-mono text-[9px] text-tertiary mt-2">
                    <?php echo $nota['autor'] ? s($nota['autor']) . ' · ' : ''; ?>
                    <?php echo date('d/m/Y H:i', strtotime($nota['creado_en'])); ?>
                </p>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- ── TAB: PERFIL FINANCIERO ── -->
    <div x-show="tab === 'perfil'" x-transition.opacity>
        <!-- KPIs DTI -->
        <div class="grid grid-cols-3 gap-3 mb-5">
            <div class="bg-surface rounded-lg border border-secondary/10 px-4 py-3">
                <p class="label-mono text-[9px] text-secondary mb-1">Ingresos / mes</p>
                <p class="text-xl font-display font-bold text-primary">€<?php echo number_format($total_ingresos, 0, ',', '.'); ?></p>
            </div>
            <div class="bg-surface rounded-lg border border-secondary/10 px-4 py-3">
                <p class="label-mono text-[9px] text-secondary mb-1">Deudas / mes</p>
                <p class="text-xl font-display font-bold text-primary">€<?php echo number_format($total_deudas, 0, ',', '.'); ?></p>
            </div>
            <div class="bg-surface rounded-lg border border-secondary/10 px-4 py-3">
                <p class="label-mono text-[9px] text-secondary mb-1">DTI</p>
                <p class="text-xl font-display font-bold <?php echo ($dti !== null && $dti > 40) ? 'text-red-600' : 'text-emerald-600'; ?>">
                    <?php echo $dti !== null ? $dti . '%' : '—'; ?>
                </p>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
            <!-- Ingresos -->
            <div class="bg-surface rounded-lg border border-secondary/10 p-4">
                <p class="label-mono text-[10px] text-secondary mb-3">Ingresos del titular</p>
                <?php if (empty($ingresos)): ?>
                    <p class="label-mono text-[10px] text-tertiary">Sin ingresos registrados.</p>
                <?php else: ?>
                <div class="space-y-2">
                    <?php foreach ($ingresos as $ing): ?>
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-primary"><?php echo s($ing['descripcion'] ?? $ing['tipo']); ?></p>
                            <p class="label-mono text-[9px] text-secondary"><?php echo ucfirst($ing['tipo']); ?> · <?php echo $ing['periodicidad']; ?></p>
                        </div>
                        <p class="label-mono text-[10px] text-primary font-semibold">€<?php echo number_format((float)$ing['prorrateo_mensual'], 0, ',', '.'); ?>/mes</p>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <p class="label-mono text-[9px] text-tertiary mt-3">
                    Gestionar en
                    <button hx-get="router.php?view=client_detail&id=<?php echo (int)$exp['client_id']; ?>"
                            hx-target="#main-content"
                            class="underline hover:text-secondary">ficha del cliente</button>
                </p>
            </div>

            <!-- Deudas -->
            <div class="bg-surface rounded-lg border border-secondary/10 p-4">
                <p class="label-mono text-[10px] text-secondary mb-3">Deudas del titular</p>
                <?php if (empty($deudas)): ?>
                    <p class="label-mono text-[10px] text-tertiary">Sin deudas registradas.</p>
                <?php else: ?>
                <div class="space-y-2">
                    <?php foreach ($deudas as $deuda): ?>
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-primary"><?php echo s($deuda['descripcion'] ?? $deuda['tipo']); ?></p>
                            <p class="label-mono text-[9px] text-secondary"><?php echo ucfirst($deuda['tipo']); ?><?php echo $deuda['acreedor'] ? ' · ' . s($deuda['acreedor']) : ''; ?></p>
                        </div>
                        <p class="label-mono text-[10px] text-danger font-semibold">€<?php echo number_format((float)$deuda['cuota_mensual'], 0, ',', '.'); ?>/mes</p>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

</div>
