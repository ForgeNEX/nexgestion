<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.exportar'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Listado de prospectos en HTML print-friendly. Aplica los mismos filtros del
 * querystring que la vista de Prospectos. Auto-abre print al cargar.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

$q        = trim((string)($_GET['q'] ?? ''));
$fSector  = (int)($_GET['sector'] ?? 0);
$fSub     = (int)($_GET['sub'] ?? 0);
$fTag     = (int)($_GET['tag'] ?? 0);
$fScore   = (string)($_GET['score'] ?? '');
$fSection = (string)($_GET['section'] ?? 'PROSPECTS');

$where = []; $params = [];
if ($fSection !== '' && $fSection !== 'ALL') { $where[] = "p.section = ?"; $params[] = $fSection; }
if ($q !== '') {
    $where[] = "(p.name LIKE ? OR p.company_name LIKE ? OR p.email LIKE ?)";
    $like = '%' . $q . '%'; array_push($params, $like, $like, $like);
}
if ($fSector > 0) { $where[] = "p.sector_id = ?";    $params[] = $fSector; }
if ($fSub > 0)    { $where[] = "p.subsector_id = ?"; $params[] = $fSub; }
if ($fScore !== ''){ $where[] = "p.lead_score = ?"; $params[] = $fScore; }
if ($fTag > 0)    {
    $where[] = "EXISTS (SELECT 1 FROM mod_gpc_prospect_tags pt WHERE pt.prospect_id = p.id AND pt.tag_id = ?)";
    $params[] = $fTag;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

try {
    $sql = "SELECT p.id, p.name, p.company_name, p.mobile_phone, p.email, p.section, p.lead_score, p.created_at,
                   s.name AS sector_name
            FROM mod_gpc_prospects p
            LEFT JOIN mod_gpc_sectors s ON s.id = p.sector_id
            $whereSql
            ORDER BY p.id DESC LIMIT 2000";
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $rows = [];
}
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Listado de prospectos</title>
<style>
@page { size: A4 landscape; margin: 12mm 10mm; }
* { box-sizing: border-box; }
body { font-family: Inter, Arial, sans-serif; color: #0f172a; font-size: 11px; margin: 0; padding: 0; }
header { padding-bottom: 8px; border-bottom: 2px solid #6366f1; margin-bottom: 12px; display: flex; justify-content: space-between; }
header h1 { margin: 0; font-size: 18px; }
header .meta { text-align: right; color: #64748b; font-size: 10px; }
table { width: 100%; border-collapse: collapse; }
thead { background: #f8fafc; }
th, td { padding: 5px 6px; border-bottom: 1px solid #e2e8f0; text-align: left; vertical-align: top; }
th { text-transform: uppercase; font-size: 9px; color: #64748b; letter-spacing: 0.05em; }
.score-hot   { color: #b91c1c; font-weight: 600; }
.score-warm  { color: #b45309; font-weight: 600; }
.score-cold  { color: #475569; }
.no-print { text-align: center; margin-bottom: 12px; }
.no-print button { padding: 8px 16px; background: #6366f1; color: white; border: 0; border-radius: 6px; cursor: pointer; font-size: 13px; }
.print-hint { background: #fef3c7; border: 1px solid #fcd34d; padding: 6px 10px; border-radius: 6px; margin-bottom: 10px; color: #92400e; font-size: 11px; }
@media print { .no-print { display: none !important; } }
</style>
</head>
<body>
<div class="no-print">
    <p class="print-hint">Pulsa el botón o usa Ctrl+P y elige "Guardar como PDF".</p>
    <button onclick="window.print()">Imprimir / Guardar PDF</button>
</div>

<header>
    <div>
        <h1>Listado de prospectos</h1>
        <p style="color:#64748b; font-size: 10px; margin: 4px 0 0;">
            Filtros: sección=<?php echo s($fSection ?: 'ALL'); ?>
            <?php if ($q !== ''):       ?> · q="<?php echo s($q); ?>"<?php endif; ?>
            <?php if ($fSector > 0):    ?> · sector_id=<?php echo $fSector; ?><?php endif; ?>
            <?php if ($fScore !== ''):  ?> · score=<?php echo s($fScore); ?><?php endif; ?>
        </p>
    </div>
    <div class="meta">
        <p><?php echo count($rows); ?> resultados</p>
        <p>Generado: <?php echo date('d/m/Y H:i'); ?></p>
    </div>
</header>

<table>
    <thead>
        <tr>
            <th>ID</th>
            <th>Nombre</th>
            <th>Empresa</th>
            <th>Móvil</th>
            <th>Email</th>
            <th>Sector</th>
            <th>Sección</th>
            <th>Score</th>
            <th>Alta</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td><?php echo (int)$r['id']; ?></td>
                <td><?php echo s((string)$r['name']); ?></td>
                <td><?php echo s((string)($r['company_name'] ?? '')); ?></td>
                <td><?php echo s((string)($r['mobile_phone'] ?? '')); ?></td>
                <td><?php echo s((string)($r['email'] ?? '')); ?></td>
                <td><?php echo s((string)($r['sector_name'] ?? '')); ?></td>
                <td><?php echo s((string)$r['section']); ?></td>
                <td class="<?php echo s(gpc_lead_score_output_class((string)$r['lead_score'])); ?>"><?php echo s(gpc_lead_score_label((string)$r['lead_score'])); ?></td>
                <td><?php echo s(substr((string)$r['created_at'], 0, 10)); ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?>
            <tr><td colspan="9" style="text-align:center; padding: 20px; color: #94a3b8;">Sin resultados.</td></tr>
        <?php endif; ?>
    </tbody>
</table>

<script>
window.addEventListener('load', () => setTimeout(() => window.print(), 400));
</script>
</body>
</html>
<?php exit;
