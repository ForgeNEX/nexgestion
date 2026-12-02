<?php
/** @var PDO $pdo */
$jobId = isset($_GET['job_id']) ? max(0, (int) $_GET['job_id']) : 0;

if ($jobId <= 0) {
    echo '<div class="p-4 text-red-500">ID de trabajo inválido.</div>';
    return;
}

$job = null;
$components = [];

try {
    $stmt = $pdo->prepare('SELECT * FROM mod_print_jobs WHERE id = ?');
    $stmt->execute([$jobId]);
    $job = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($job) {
        $stmt = $pdo->prepare('SELECT * FROM mod_print_job_components WHERE job_id = ? ORDER BY id ASC');
        $stmt->execute([$jobId]);
        $components = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
} catch (Throwable $e) {}

if (!$job) {
    echo '<div class="p-4 text-red-500">Trabajo no encontrado.</div>';
    return;
}

if (!function_exists('dashboard_tooltip_trigger')) {
    function dashboard_tooltip_trigger(string $message, string $placement = 'top'): string {
        $safeMessage = s($message);
        $safePlacement = s($placement);
        return '<span class="core-pines-tooltip-trigger" data-core-pines-tooltip="1" data-tooltip-content="' . $safeMessage . '" data-tooltip-placement="' . $safePlacement . '" aria-label="' . $safeMessage . '" tabindex="0" role="button"><span class="core-pines-tooltip-trigger__icon">?</span></span>';
    }
}
?>
<div data-module-root="imprenta_ops" class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between px-2">
        <div>
            <a href="#" hx-get="router.php?view=imprenta_ops_trabajo_detalle&id=<?php echo (int) $jobId; ?>" hx-target="#main-content" class="text-xs font-medium text-tertiary hover:underline flex items-center gap-1 mb-2">← Volver al detalle</a>
            <h2 class="text-2xl font-display font-semibold tracking-tight text-primary flex items-center gap-2">
                Parte de Trabajo: <?php echo s((string)$job['title']); ?>
                <?php echo dashboard_tooltip_trigger('Esquema visual de impresión e imposición para el técnico del taller.'); ?>
            </h2>
        </div>
        <div>
            <button onclick="window.print()" class="rounded-md bg-tertiary px-4 py-2 text-xs font-medium text-white shadow-xs hover:opacity-90">Imprimir Parte</button>
        </div>
    </div>

    <div class="grid gap-6">
        <?php if (empty($components)): ?>
            <div class="rounded-xl border border-secondary/15 bg-surface p-8 text-center text-secondary">
                No hay componentes en este trabajo.
            </div>
        <?php else: ?>
            <?php foreach ($components as $comp): 
                $setup = !empty($comp['setup_json']) ? json_decode((string)$comp['setup_json'], true) : [];
                $rec = $setup['recommended'] ?? null;
                $layout = $rec['layout'] ?? null;
            ?>
                <article class="rounded-xl border border-secondary/15 bg-surface overflow-hidden">
                    <div class="bg-neutral/30 border-b border-secondary/15 px-5 py-4 flex flex-col md:flex-row md:items-center justify-between gap-4">
                        <div>
                            <h3 class="text-lg font-display font-semibold text-primary"><?php echo s((string)$comp['name']); ?></h3>
                            <p class="text-xs text-secondary mt-1">
                                Tipo: <?php echo s((string)$comp['component_type']); ?> | 
                                Colores: <?php echo s((string)$comp['colors_spec'] ?: '--'); ?> | 
                                Páginas: <?php echo (int)$comp['pages']; ?>
                            </p>
                        </div>
                        <?php if ($rec): ?>
                            <div class="text-right text-xs">
                                <p class="font-medium text-primary"><?php echo s((string)$rec['machine_name']); ?></p>
                                <p class="text-secondary"><?php echo s((string)$rec['material_name']); ?></p>
                                <p class="text-secondary mt-1 font-semibold">Tirada: <?php echo number_format((int)$rec['total_sheets'], 0, ',', '.'); ?> pliegos (<?php echo (int)$rec['ups']; ?> cortes/pliego)</p>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="p-5 flex flex-col xl:flex-row gap-6">
                        <?php if (!$layout): ?>
                            <div class="flex-1 rounded-lg border border-dashed border-secondary/25 p-8 text-center text-sm text-secondary">
                                No se ha calculado el esquema de corte. Recuerda "Recalcular" el trabajo técnico.
                            </div>
                        <?php else: 
                            $sW = (float)$layout['sheet_width'];
                            $sH = (float)$layout['sheet_height'];
                            $pW = (float)$layout['piece_width'];
                            $pH = (float)$layout['piece_height'];
                            $cols = (int)$layout['cols'];
                            $rows = (int)$layout['rows'];
                            $orient = $layout['orientation']; // 'portrait_piece' or 'landscape_piece'
                            
                            // Visual proportions
                            // Make max width of the diagram container 400px
                            $maxW = 400;
                            if ($sW > 0 && $sH > 0) {
                                $ratio = $sH / $sW;
                                $renderW = $maxW;
                                $renderH = $maxW * $ratio;
                                
                                $pieceRenderW = ($orient === 'portrait_piece' ? $pW : $pH) / $sW * 100;
                                $pieceRenderH = ($orient === 'portrait_piece' ? $pH : $pW) / $sH * 100;
                            } else {
                                $renderW = 0; $renderH = 0;
                            }
                        ?>
                            <div class="flex-none bg-neutral/10 p-4 rounded-lg flex items-center justify-center border border-secondary/10" style="min-width: <?php echo $maxW + 40; ?>px;">
                                <?php if ($renderW > 0): ?>
                                    <div class="relative bg-white shadow-xs border border-secondary/20" style="width: <?php echo $renderW; ?>px; height: <?php echo $renderH; ?>px;">
                                        <!-- Grid of pieces -->
                                        <div class="absolute inset-0 flex flex-wrap" style="align-content: flex-start;">
                                            <?php for ($r=0; $r<$rows; $r++): ?>
                                                <?php for ($c=0; $c<$cols; $c++): ?>
                                                    <div class="border border-tertiary/40 bg-tertiary/5 flex items-center justify-center overflow-hidden" 
                                                         style="width: <?php echo $pieceRenderW; ?>%; height: <?php echo $pieceRenderH; ?>%;">
                                                         <span class="text-[8px] text-tertiary/60 select-none">Corte</span>
                                                    </div>
                                                <?php endfor; ?>
                                            <?php endfor; ?>
                                        </div>
                                        
                                        <!-- Dimensions Labels -->
                                        <div class="absolute -top-5 left-0 right-0 text-center text-[10px] font-mono text-secondary"><?php echo $sW; ?> mm</div>
                                        <div class="absolute top-0 bottom-0 -left-10 flex items-center justify-center text-[10px] font-mono text-secondary" style="writing-mode: vertical-lr; transform: rotate(180deg);"><?php echo $sH; ?> mm</div>
                                    </div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="flex-1 space-y-4">
                                <div>
                                    <h4 class="text-sm font-semibold text-primary">Instrucciones de Corte</h4>
                                    <p class="text-xs text-secondary mt-1">El pliego de <?php echo $sW; ?>x<?php echo $sH; ?> mm admite <strong><?php echo $cols * $rows; ?> cortes</strong> por hoja.</p>
                                </div>
                                
                                <dl class="grid grid-cols-2 gap-3 text-sm">
                                    <div class="rounded-lg border border-secondary/10 p-3">
                                        <dt class="text-[10px] uppercase font-medium text-secondary">Tamaño Corte</dt>
                                        <dd class="mt-1 font-semibold text-primary"><?php echo $pW; ?> x <?php echo $pH; ?> mm</dd>
                                    </div>
                                    <div class="rounded-lg border border-secondary/10 p-3">
                                        <dt class="text-[10px] uppercase font-medium text-secondary">Distribución</dt>
                                        <dd class="mt-1 font-semibold text-primary"><?php echo $cols; ?> columnas x <?php echo $rows; ?> filas</dd>
                                    </div>
                                    <div class="rounded-lg border border-secondary/10 p-3">
                                        <dt class="text-[10px] uppercase font-medium text-secondary">Aprovechamiento</dt>
                                        <?php 
                                            $areaSheet = $sW * $sH;
                                            $areaCuts = ($pW * $pH) * ($cols * $rows);
                                            $efficiency = $areaSheet > 0 ? ($areaCuts / $areaSheet) * 100 : 0;
                                        ?>
                                        <dd class="mt-1 font-semibold <?php echo $efficiency >= 80 ? 'text-green-600' : 'text-yellow-600'; ?>"><?php echo number_format($efficiency, 1); ?>%</dd>
                                    </div>
                                    <div class="rounded-lg border border-secondary/10 p-3">
                                        <dt class="text-[10px] uppercase font-medium text-secondary">Desperdicio</dt>
                                        <dd class="mt-1 font-semibold text-red-500/80"><?php echo number_format(100 - $efficiency, 1); ?>%</dd>
                                    </div>
                                </dl>
                                
                                <div class="rounded-lg bg-yellow-500/10 border border-yellow-500/20 p-3 flex gap-2">
                                    <span class="text-yellow-700">⚠️</span>
                                    <p class="text-xs text-yellow-800">Recuerda añadir marcas de corte y sangrado de +3mm por lado en pre-impresión antes de la filmación/ripeo. Esta representación asume el corte final a sangre.</p>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
