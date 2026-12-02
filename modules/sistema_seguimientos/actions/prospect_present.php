<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Vista pantalla completa de un prospecto pensada para reuniones comerciales.
 * Sin sidebar, tipografía grande. Atajos teclado:
 *   ← → navegan al siguiente/anterior prospecto del conjunto filtrado
 *   esc cierra (vuelve a la lista)
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) { http_response_code(404); echo 'ID requerido'; exit; }

try {
    $st = $pdo->prepare("SELECT p.*, s.name AS sector_name, s.color AS sector_color,
                                ss.name AS subsector_name
                         FROM mod_gpc_prospects p
                         LEFT JOIN mod_gpc_sectors s  ON s.id  = p.sector_id
                         LEFT JOIN mod_gpc_sectors ss ON ss.id = p.subsector_id
                         WHERE p.id = ? LIMIT 1");
    $st->execute([$id]);
    $p = $st->fetch(PDO::FETCH_ASSOC);
    if (!$p) { http_response_code(404); echo 'No encontrado'; exit; }
    $tags = gpc_tags_for_prospect($pdo, $id);
    $assignments = gpc_assignments_for($pdo, $id);
    $tickets = gpc_tickets_for($pdo, $id);

    // Vecinos para navegación (en la sección del prospecto)
    $section = (string)$p['section'];
    $sectorId = (int)($p['sector_id'] ?? 0);
    $where = "p.section = :sec";
    $params = [':sec' => $section];
    if ($sectorId > 0) { $where .= " AND p.sector_id = :sid"; $params[':sid'] = $sectorId; }
    $prevId = 0; $nextId = 0;
    $sp = $pdo->prepare("SELECT id FROM mod_gpc_prospects p WHERE $where AND p.id < :id ORDER BY p.id DESC LIMIT 1");
    $sp->execute($params + [':id' => $id]); $prevId = (int)($sp->fetchColumn() ?: 0);
    $sn = $pdo->prepare("SELECT id FROM mod_gpc_prospects p WHERE $where AND p.id > :id ORDER BY p.id ASC LIMIT 1");
    $sn->execute($params + [':id' => $id]); $nextId = (int)($sn->fetchColumn() ?: 0);
} catch (Throwable $e) {
    http_response_code(500); echo 'Error: ' . s($e->getMessage()); exit;
}
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Presentación · <?php echo s((string)$p['name']); ?></title>
<style>
* { box-sizing: border-box; }
html, body { height: 100%; margin: 0; padding: 0; }
body { font-family: Inter, system-ui, sans-serif; background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); color: #f1f5f9; min-height: 100vh; padding: 40px 60px; overflow-x: hidden; }
.header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 40px; }
.brand { display: flex; align-items: center; gap: 12px; font-size: 13px; color: #64748b; letter-spacing: 0.08em; text-transform: uppercase; }
.brand .dot { width: 8px; height: 8px; border-radius: 50%; background: #6366f1; }
.actions { display: flex; gap: 8px; }
.btn { padding: 8px 14px; border-radius: 8px; background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.12); color: #e2e8f0; font-size: 13px; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; transition: background 0.15s; }
.btn:hover { background: rgba(255,255,255,0.16); }
.title { font-size: 56px; font-weight: 800; line-height: 1.05; margin: 0 0 8px; letter-spacing: -0.02em; }
.subtitle { font-size: 22px; color: #94a3b8; margin: 0 0 32px; }
.chips { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 40px; }
.chip { padding: 6px 14px; border-radius: 999px; background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); font-size: 14px; }
.chip.sector { padding-left: 8px; display: inline-flex; align-items: center; gap: 8px; }
.chip .swatch { width: 10px; height: 10px; border-radius: 50%; }
.chip.score-hot  { background: rgba(239, 68, 68, 0.18); border-color: rgba(239, 68, 68, 0.4); color: #fecaca; }
.chip.score-warm { background: rgba(245, 158, 11, 0.18); border-color: rgba(245, 158, 11, 0.4); color: #fde68a; }
.chip.score-cold { background: rgba(148, 163, 184, 0.18); border-color: rgba(148, 163, 184, 0.4); color: #cbd5e1; }
.grid { display: grid; grid-template-columns: 1fr 1fr; gap: 32px; }
.block { background: rgba(255,255,255,0.04); border: 1px solid rgba(255,255,255,0.08); border-radius: 16px; padding: 24px; }
.block h2 { font-size: 12px; text-transform: uppercase; letter-spacing: 0.12em; color: #64748b; margin: 0 0 16px; font-weight: 600; }
.kv { display: flex; justify-content: space-between; align-items: flex-start; padding: 10px 0; border-bottom: 1px solid rgba(255,255,255,0.05); }
.kv:last-child { border-bottom: 0; }
.kv .k { color: #94a3b8; font-size: 13px; }
.kv .v { font-size: 17px; font-weight: 500; text-align: right; max-width: 60%; word-break: break-word; }
.kv .v.placeholder { color: rgba(255,255,255,0.25); font-weight: 400; }
.notes { white-space: pre-wrap; font-size: 18px; line-height: 1.6; color: #e2e8f0; }
.pulse { background: linear-gradient(135deg, rgba(99,102,241,0.2) 0%, rgba(168,85,247,0.2) 100%); border-color: rgba(99,102,241,0.4); }
.nav { position: fixed; bottom: 32px; left: 50%; transform: translateX(-50%); display: flex; gap: 12px; padding: 12px 18px; background: rgba(0,0,0,0.7); border: 1px solid rgba(255,255,255,0.1); border-radius: 999px; backdrop-filter: blur(10px); }
.nav kbd { background: rgba(255,255,255,0.1); padding: 3px 6px; border-radius: 4px; font-size: 10px; font-family: monospace; margin: 0 4px; }
.nav span { font-size: 12px; color: #94a3b8; }
.nav .disabled { opacity: 0.3; pointer-events: none; }
</style>
</head>
<body>

<div class="header">
    <div class="brand"><span class="dot"></span> NEXGestión · Modo presentación</div>
    <div class="actions">
        <a class="btn" href="javascript:window.close()" title="Cerrar pestaña"><span>✕</span> Cerrar</a>
    </div>
</div>

<h1 class="title"><?php echo s((string)$p['name']); ?></h1>
<?php if (!empty($p['company_name'])): ?>
    <p class="subtitle"><?php echo s((string)$p['company_name']); ?></p>
<?php endif; ?>

<div class="chips">
    <?php if (!empty($p['sector_name'])): ?>
        <span class="chip sector"><span class="swatch" style="background-color: <?php echo s((string)$p['sector_color']); ?>"></span>
            <?php echo s((string)$p['sector_name']); ?>
            <?php if (!empty($p['subsector_name'])): ?> › <?php echo s((string)$p['subsector_name']); ?><?php endif; ?>
        </span>
    <?php endif; ?>
    <span class="chip <?php echo s(gpc_lead_score_output_class((string)$p['lead_score'])); ?>"><?php echo s(gpc_lead_score_label((string)$p['lead_score'])); ?></span>
    <span class="chip"><?php echo s((string)$p['section']); ?></span>
    <?php foreach ($tags as $t): ?>
        <span class="chip" style="background: <?php echo s((string)$t['color']); ?>22; border-color: <?php echo s((string)$t['color']); ?>55"><?php echo s((string)$t['name']); ?></span>
    <?php endforeach; ?>
</div>

<div class="grid">
    <div class="block">
        <h2>Contacto</h2>
        <div class="kv"><span class="k">Email</span><span class="v <?php echo empty($p['email']) ? 'placeholder' : ''; ?>"><?php echo s((string)($p['email'] ?? '—')); ?></span></div>
        <div class="kv"><span class="k">Móvil</span><span class="v <?php echo empty($p['mobile_phone']) ? 'placeholder' : ''; ?>"><?php echo s((string)($p['mobile_phone'] ?? '—')); ?></span></div>
        <div class="kv"><span class="k">Fijo</span><span class="v <?php echo empty($p['landline_phone']) ? 'placeholder' : ''; ?>"><?php echo s((string)($p['landline_phone'] ?? '—')); ?></span></div>
        <div class="kv"><span class="k">Web</span><span class="v <?php echo empty($p['website']) ? 'placeholder' : ''; ?>"><?php echo s((string)($p['website'] ?? '—')); ?></span></div>
        <div class="kv"><span class="k">Provincia</span><span class="v <?php echo empty($p['province']) ? 'placeholder' : ''; ?>"><?php echo s((string)($p['province'] ?? '—')); ?></span></div>
    </div>

    <div class="block pulse">
        <h2>Próximo paso</h2>
        <?php if (!empty($p['next_action_date'])): ?>
            <p style="font-size: 28px; font-weight: 700; margin: 0 0 12px;"><?php echo s((string)$p['next_action_date']); ?></p>
        <?php else: ?>
            <p style="font-size: 18px; color: #94a3b8;">Sin acción programada.</p>
        <?php endif; ?>
        <?php if (!empty($p['notes'])): ?>
            <p class="notes"><?php echo s((string)$p['notes']); ?></p>
        <?php endif; ?>
    </div>

    <?php if ($assignments): ?>
    <div class="block">
        <h2>Equipo</h2>
        <?php foreach ($assignments as $a): ?>
            <div class="kv">
                <span class="k"><?php echo s((string)$a['role']); ?></span>
                <span class="v"><?php echo s((string)($a['name'] ?? 'Usuario #' . $a['user_id'])); ?></span>
            </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ($tickets): ?>
    <div class="block">
        <h2>Tickets abiertos</h2>
        <?php foreach (array_slice($tickets, 0, 4) as $tkt): ?>
            <div class="kv">
                <span class="k"><?php echo s((string)$tkt['status']); ?> · <?php echo s((string)$tkt['priority']); ?></span>
                <span class="v"><?php echo s((string)$tkt['title']); ?></span>
            </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<div class="nav">
    <span><?php if ($prevId > 0): ?>
        <a class="btn" href="?view=gpc_prospects&action=prospect_present&id=<?php echo $prevId; ?>">← anterior</a>
    <?php else: ?>
        <a class="btn disabled">← anterior</a>
    <?php endif; ?></span>
    <span>Atajos: <kbd>←</kbd><kbd>→</kbd> navegar · <kbd>Esc</kbd> cerrar</span>
    <span><?php if ($nextId > 0): ?>
        <a class="btn" href="?view=gpc_prospects&action=prospect_present&id=<?php echo $nextId; ?>">siguiente →</a>
    <?php else: ?>
        <a class="btn disabled">siguiente →</a>
    <?php endif; ?></span>
</div>

<script>
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') window.close();
    if (e.key === 'ArrowLeft' && <?php echo $prevId; ?>) location.href = '?view=gpc_prospects&action=prospect_present&id=<?php echo $prevId; ?>';
    if (e.key === 'ArrowRight' && <?php echo $nextId; ?>) location.href = '?view=gpc_prospects&action=prospect_present&id=<?php echo $nextId; ?>';
});
</script>
</body>
</html>
<?php exit;
