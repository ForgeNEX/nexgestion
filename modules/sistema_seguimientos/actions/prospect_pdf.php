<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.exportar'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Genera un HTML print-friendly para la ficha del prospecto. El usuario
 * guarda como PDF desde el navegador (Ctrl+P → Guardar). Auto-abre el diálogo
 * de impresión al cargar.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) { http_response_code(404); echo 'ID requerido'; exit; }

try {
    $st = $pdo->prepare("SELECT p.*, s.name AS sector_name, s.color AS sector_color,
                                ss.name AS subsector_name,
                                ks.name AS kanban_stage_name,
                                fs.name AS followup_stage_name
                         FROM mod_gpc_prospects p
                         LEFT JOIN mod_gpc_sectors s  ON s.id  = p.sector_id
                         LEFT JOIN mod_gpc_sectors ss ON ss.id = p.subsector_id
                         LEFT JOIN mod_gpc_kanban_stages   ks ON ks.id = p.kanban_stage_id
                         LEFT JOIN mod_gpc_followup_stages fs ON fs.id = p.followup_stage_id
                         WHERE p.id = ? LIMIT 1");
    $st->execute([$id]);
    $p = $st->fetch(PDO::FETCH_ASSOC);
    if (!$p) { http_response_code(404); echo 'No encontrado'; exit; }
    $tags = gpc_tags_for_prospect($pdo, $id);
    $assignments = gpc_assignments_for($pdo, $id);
    $stH = $pdo->prepare("SELECT event_type, message, created_at FROM mod_gpc_history WHERE prospect_id = ? ORDER BY id DESC LIMIT 50");
    $stH->execute([$id]);
    $events = $stH->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    http_response_code(500); echo 'Error: ' . s($e->getMessage()); exit;
}

$today = date('d/m/Y');
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Ficha · <?php echo s((string)$p['name']); ?></title>
<style>
@page { size: A4; margin: 16mm 14mm; }
* { box-sizing: border-box; }
body { font-family: Inter, Arial, sans-serif; color: #0f172a; font-size: 12px; margin: 0; padding: 0; }
header { display: flex; justify-content: space-between; align-items: flex-end; padding-bottom: 8px; border-bottom: 2px solid #6366f1; margin-bottom: 16px; }
header h1 { margin: 0; font-size: 22px; }
header .meta { text-align: right; color: #64748b; font-size: 11px; }
.section { margin-bottom: 14px; }
.section h2 { margin: 0 0 6px; font-size: 13px; text-transform: uppercase; letter-spacing: 0.05em; color: #64748b; border-bottom: 1px dashed #e2e8f0; padding-bottom: 4px; }
.grid { display: grid; grid-template-columns: 1fr 1fr; gap: 4px 24px; }
.kv { display: flex; gap: 6px; padding: 3px 0; border-bottom: 1px dotted #f1f5f9; }
.kv .k { font-weight: 600; color: #64748b; width: 32%; }
.kv .v { color: #0f172a; }
.chip { display: inline-block; padding: 2px 8px; border-radius: 4px; font-size: 11px; border: 1px solid #cbd5e1; margin: 1px 2px; }
.chip.sec { background: #eef2ff; border-color: #c7d2fe; color: #4338ca; }
.timeline { border-left: 2px solid #cbd5e1; margin-left: 6px; padding-left: 12px; }
.event { margin: 5px 0; padding: 4px 8px; background: #f8fafc; border-radius: 4px; border-left: 3px solid #6366f1; }
.event .et { font-weight: 700; font-size: 11px; }
.event .em { color: #475569; font-size: 11px; }
.event .ed { color: #94a3b8; font-size: 10px; }
.print-hint { background: #fef3c7; border: 1px solid #fcd34d; padding: 8px 12px; border-radius: 6px; margin-bottom: 14px; color: #92400e; font-size: 11px; }
@media print { .no-print { display: none !important; } body { padding: 0; } }
.no-print { text-align: center; margin-bottom: 14px; }
.no-print button { padding: 8px 16px; background: #6366f1; color: white; border: 0; border-radius: 6px; font-size: 13px; cursor: pointer; }
</style>
</head>
<body>
<div class="no-print">
    <p class="print-hint">⏎ Tu navegador abrirá el diálogo de impresión automáticamente. Elige "Guardar como PDF" como destino.</p>
    <button onclick="window.print()">Imprimir / Guardar PDF</button>
</div>

<header>
    <div>
        <h1><?php echo s((string)$p['name']); ?></h1>
        <?php if (!empty($p['company_name'])): ?>
            <p style="margin: 4px 0 0; color: #64748b; font-size: 13px;"><?php echo s((string)$p['company_name']); ?></p>
        <?php endif; ?>
    </div>
    <div class="meta">
        <p>Ficha #<?php echo (int)$p['id']; ?></p>
        <p>Generada: <?php echo $today; ?></p>
        <p>NEXGestión · Prospectos &amp; Clientes</p>
    </div>
</header>

<div class="section">
    <h2>Datos de contacto</h2>
    <div class="grid">
        <div class="kv"><span class="k">Tipo</span><span class="v"><?php echo s((string)($p['type'] ?? '')); ?></span></div>
        <div class="kv"><span class="k">Sector</span><span class="v"><?php echo s((string)($p['sector_name'] ?? '—')); ?><?php if (!empty($p['subsector_name'])): ?> › <?php echo s((string)$p['subsector_name']); ?><?php endif; ?></span></div>
        <div class="kv"><span class="k">Email</span><span class="v"><?php echo s((string)($p['email'] ?? '—')); ?></span></div>
        <div class="kv"><span class="k">Sección</span><span class="v"><?php echo s((string)$p['section']); ?></span></div>
        <div class="kv"><span class="k">Móvil</span><span class="v"><?php echo s((string)($p['mobile_phone'] ?? '—')); ?></span></div>
        <div class="kv"><span class="k">Estado</span><span class="v"><?php echo s((string)$p['status']); ?></span></div>
        <div class="kv"><span class="k">Fijo</span><span class="v"><?php echo s((string)($p['landline_phone'] ?? '—')); ?></span></div>
        <div class="kv"><span class="k">Lead score</span><span class="v"><?php echo s(gpc_lead_score_label((string)$p['lead_score'])); ?></span></div>
        <div class="kv"><span class="k">Web</span><span class="v"><?php echo s((string)($p['website'] ?? '—')); ?></span></div>
        <div class="kv"><span class="k">Próx. acción</span><span class="v"><?php echo s((string)($p['next_action_date'] ?? '—')); ?></span></div>
        <div class="kv"><span class="k">Dirección</span><span class="v"><?php echo s((string)($p['address'] ?? '—')); ?></span></div>
        <div class="kv"><span class="k">Provincia</span><span class="v"><?php echo s((string)($p['province'] ?? '—')); ?></span></div>
    </div>
</div>

<?php if (!empty($p['kanban_stage_name']) || !empty($p['followup_stage_name']) || $tags || $assignments): ?>
<div class="section">
    <h2>Estado actual</h2>
    <?php if (!empty($p['kanban_stage_name'])): ?><span class="chip sec">Kanban: <?php echo s((string)$p['kanban_stage_name']); ?></span><?php endif; ?>
    <?php if (!empty($p['followup_stage_name'])): ?><span class="chip sec">Seguimiento: <?php echo s((string)$p['followup_stage_name']); ?></span><?php endif; ?>
    <?php foreach ($tags as $t): ?>
        <span class="chip" style="border-color: <?php echo s((string)$t['color']); ?>; color: <?php echo s((string)$t['color']); ?>"><?php echo s((string)$t['name']); ?></span>
    <?php endforeach; ?>
    <?php if ($assignments): ?>
        <p style="margin: 8px 0 0; color: #64748b; font-size: 11px;">
            <strong>Responsables:</strong>
            <?php foreach ($assignments as $a): ?>
                <span class="chip"><?php echo s((string)($a['name'] ?? ('#' . $a['user_id']))); ?> · <?php echo s((string)$a['role']); ?></span>
            <?php endforeach; ?>
        </p>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if (!empty($p['notes'])): ?>
<div class="section">
    <h2>Notas</h2>
    <p style="white-space: pre-wrap; background: #fffbeb; border: 1px solid #fcd34d; padding: 8px; border-radius: 4px;"><?php echo s((string)$p['notes']); ?></p>
</div>
<?php endif; ?>

<div class="section">
    <h2>Historial (<?php echo count($events); ?> eventos)</h2>
    <div class="timeline">
        <?php foreach ($events as $ev): ?>
            <div class="event">
                <p class="et"><?php echo s((string)$ev['event_type']); ?></p>
                <?php if (!empty($ev['message'])): ?><p class="em"><?php echo s((string)$ev['message']); ?></p><?php endif; ?>
                <p class="ed"><?php echo s((string)$ev['created_at']); ?></p>
            </div>
        <?php endforeach; ?>
        <?php if (!$events): ?><p style="color:#94a3b8;">Sin eventos.</p><?php endif; ?>
    </div>
</div>

<script>
window.addEventListener('load', () => setTimeout(() => window.print(), 400));
</script>
</body>
</html>
<?php exit;
