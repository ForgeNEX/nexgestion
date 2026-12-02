<?php
/**
 * Montaje en `dashboard.widgets`. Fragmento sin URL propia; el core comprueba el
 * permiso (`mounts[].permission`) antes de incluirlo y entrega `$pdo`.
 *
 * Resumen de la bandeja de espera: activas, con plazo vencido y en taller.
 */

require_once __DIR__ . '/../lib/lista_espera.php';

$gtlevPorEstado = gtlev_contar_por_estado($pdo);
$gtlevTotal = array_sum($gtlevPorEstado);
$gtlevEnTaller = (int) ($gtlevPorEstado['en_taller'] ?? 0);
$gtlevDescartadas = (int) ($gtlevPorEstado['descartado'] ?? 0);
$gtlevEnRecepcion = (int) ($gtlevPorEstado['en_recepcion'] ?? 0);
$gtlevActivas = max(0, $gtlevTotal - $gtlevEnTaller - $gtlevDescartadas - $gtlevEnRecepcion);

// Entradas con el plazo vencido (rojo): se cuentan aparte para el aviso.
$gtlevVencidas = 0;
try {
    $stmt = $pdo->query("SELECT plazo_fecha FROM gtlev_entradas WHERE deleted_at IS NULL AND plazo_fecha IS NOT NULL AND estado NOT IN ('en_taller','descartado','en_recepcion')");
    foreach ($stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [] as $gtlevPlazo) {
        if (gtlev_plazo_estado((string) $gtlevPlazo)['tono'] === 'danger') {
            $gtlevVencidas++;
        }
    }
} catch (Throwable $e) {
    $gtlevVencidas = 0;
}
?>
<div class="flex items-center justify-between mb-3">
    <p class="label-mono text-[10px] text-secondary">Lista de espera</p>
    <button hx-get="router.php?view=gtlev_lista" hx-target="#main-content" class="label-mono text-[9px] text-tertiary">Abrir bandeja</button>
</div>

<div class="grid grid-cols-3 gap-2">
    <div class="rounded-md border border-secondary/20 bg-neutral/30 p-2 text-center flex flex-col justify-center">
        <p class="text-lg font-display font-bold text-primary leading-none"><?php echo (int) $gtlevActivas; ?></p>
        <p class="label-mono text-[8px] text-secondary uppercase mt-1">En espera</p>
    </div>
    <div class="rounded-md border border-red-500/30 bg-red-500/10 p-2 text-center flex flex-col justify-center">
        <p class="text-lg font-display font-bold text-red-600 leading-none"><?php echo (int) $gtlevVencidas; ?></p>
        <p class="label-mono text-[8px] text-red-600 uppercase mt-1">Plazo hoy/venc.</p>
    </div>
    <div class="rounded-md border border-emerald-500/30 bg-emerald-500/10 p-2 text-center flex flex-col justify-center">
        <p class="text-lg font-display font-bold text-emerald-700 leading-none"><?php echo (int) $gtlevEnTaller; ?></p>
        <p class="label-mono text-[8px] text-emerald-600 uppercase mt-1">En taller</p>
    </div>
</div>
