<?php
/**
 * Exportación de pedidos a proveedores.
 *  - Formatos: CSV, Excel (.xls) y PDF (vista imprimible).
 *  - Periodos: filtros activos · mes concreto (mes+año) · año · rango · todo.
 *  - Respeta SIEMPRE los filtros activos de la lista (estado, proveedor,
 *    búsqueda, totales, factura, etiquetas, origen).
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_pedidos.ver'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/pedidos_helper.php';

$formato   = strtolower(trim($_POST['formato'] ?? 'csv'));
if (!in_array($formato, ['csv', 'excel', 'pdf'], true)) $formato = 'csv';

$fEstado   = trim($_POST['estado'] ?? '');
$fProvId   = (int)($_POST['proveedor_id'] ?? 0);
$fSearch   = trim($_POST['search'] ?? '');
$fFechaD   = trim($_POST['fecha_desde'] ?? '');
$fFechaH   = trim($_POST['fecha_hasta'] ?? '');
$fTotalMin = trim($_POST['total_min'] ?? '');
$fTotalMax = trim($_POST['total_max'] ?? '');
$fFactura  = trim($_POST['factura_estado'] ?? '');
$fOrigen   = trim($_POST['origen'] ?? '');
$fAtraso   = trim($_POST['atrasados'] ?? '');
$fEtiq     = array_filter(array_map('intval', (array)($_POST['etiquetas'] ?? [])));

// ── Periodo seleccionado (manda sobre el rango de los filtros activos) ──────
$periodo = trim($_POST['periodo'] ?? 'activo');
if ($periodo === 'mes') {
    $m = max(1, min(12, (int)($_POST['periodo_mes_m'] ?? date('n'))));
    $y = max(2000, min(2100, (int)($_POST['periodo_mes_y'] ?? date('Y'))));
    $fFechaD = sprintf('%04d-%02d-01', $y, $m);
    $fFechaH = date('Y-m-t', strtotime($fFechaD));
} elseif ($periodo === 'anyo') {
    $y = max(2000, min(2100, (int)($_POST['periodo_anyo'] ?? date('Y'))));
    $fFechaD = $y . '-01-01';
    $fFechaH = $y . '-12-31';
} elseif ($periodo === 'rango') {
    $fFechaD = trim($_POST['periodo_desde'] ?? '');
    $fFechaH = trim($_POST['periodo_hasta'] ?? '');
} elseif ($periodo === 'todo') {
    $fFechaD = $fFechaH = '';
}

$where  = [];
$params = [];
if ($fEstado !== '') {
    // Igual que la vista: admite lista separada por comas (p.ej. «enviado,confirmado,parcial»)
    $lista = array_values(array_intersect(array_map('trim', explode(',', $fEstado)), array_keys(prov_pedido_estados())));
    if ($lista) {
        $where[] = 'pe.estado IN (' . implode(',', array_fill(0, count($lista), '?')) . ')';
        foreach ($lista as $le) $params[] = $le;
    }
}
if ($fProvId > 0)      { $where[] = 'pe.proveedor_id = ?';           $params[] = $fProvId; }
if ($fSearch !== '')   { $like = "%{$fSearch}%"; $where[] = '(pe.numero_pedido LIKE ? OR pr.nombre LIKE ? OR pe.factura_ref LIKE ?)'; array_push($params, $like, $like, $like); }
if ($fFechaD !== '')   { $where[] = 'pe.fecha_pedido >= ?';          $params[] = $fFechaD; }
if ($fFechaH !== '')   { $where[] = 'pe.fecha_pedido <= ?';          $params[] = $fFechaH . ' 23:59:59'; }
if ($fTotalMin !== '') { $where[] = 'pe.total >= ?';                 $params[] = (float)$fTotalMin; }
if ($fTotalMax !== '') { $where[] = 'pe.total <= ?';                 $params[] = (float)$fTotalMax; }
if ($fFactura !== '')  { $where[] = "COALESCE(pe.factura_estado,'sin_factura') = ?"; $params[] = $fFactura; }
if ($fOrigen !== '')   { $where[] = "COALESCE(pe.origen, CASE WHEN pe.referencia_interna LIKE 'inventario:%' THEN substr(pe.referencia_interna, 12) ELSE 'manual' END) = ?"; $params[] = $fOrigen; }
if ($fAtraso === '1')  { $where[] = "pe.estado IN ('enviado','confirmado') AND pe.updated_at < ?"; $params[] = date('Y-m-d H:i:s', strtotime('-15 days')); }
if ($fEtiq) {
    $ph = implode(',', array_fill(0, count($fEtiq), '?'));
    $where[] = "pe.id IN (SELECT pedido_id FROM prov_pedido_etiquetas WHERE etiqueta_id IN ({$ph}))";
    foreach ($fEtiq as $e) $params[] = $e;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

try {
    $st = $pdo->prepare(
        "SELECT pe.numero_pedido, pr.nombre AS proveedor, pe.estado, pe.fecha_pedido, pe.fecha_entrega_prevista,
                pe.fecha_recepcion, pe.total, pe.moneda, COALESCE(pe.factura_estado,'sin_factura') AS factura_estado,
                pe.factura_ref,
                COALESCE(pe.origen, CASE WHEN pe.referencia_interna LIKE 'inventario:%' THEN substr(pe.referencia_interna, 12) ELSE 'manual' END) AS origen,
                pe.notas
         FROM prov_pedidos pe JOIN prov_proveedores pr ON pr.id = pe.proveedor_id
         {$whereSql} ORDER BY pe.fecha_pedido DESC, pe.id DESC LIMIT 10000"
    );
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al exportar pedidos.'];
}

$estadoLabels  = array_map(fn($e) => $e[0], prov_pedido_estados());
$facturaLabels = ['sin_factura' => 'Sin factura', 'factura_pendiente' => 'Pendiente', 'factura_recibida' => 'Recibida', 'conciliada' => 'Conciliada'];
$origenLabels  = ['manual' => 'Manual', 'alerta' => 'Alerta de stock', 'ia' => 'Sugerencia IA', 'auto' => 'Auto-stock'];

$cabecera = ['Nº Pedido', 'Proveedor', 'Estado', 'Fecha pedido', 'Entrega prevista', 'Fecha recepción', 'Total', 'Moneda', 'Factura', 'Ref. factura', 'Origen', 'Notas'];
$fila = function (array $r) use ($estadoLabels, $facturaLabels, $origenLabels): array {
    return [
        $r['numero_pedido'],
        $r['proveedor'],
        $estadoLabels[$r['estado']] ?? $r['estado'],
        substr((string)$r['fecha_pedido'], 0, 10),
        substr((string)($r['fecha_entrega_prevista'] ?? ''), 0, 10),
        substr((string)($r['fecha_recepcion'] ?? ''), 0, 10),
        number_format((float)$r['total'], 2, ',', '.'),
        $r['moneda'],
        $facturaLabels[$r['factura_estado']] ?? $r['factura_estado'],
        $r['factura_ref'] ?? '',
        $origenLabels[$r['origen']] ?? $r['origen'],
        $r['notas'] ?? '',
    ];
};
$nombreBase = 'pedidos_proveedores_' . date('Ymd_His');
$tituloPeriodo = match (true) {
    $fFechaD !== '' && $fFechaH !== '' => 'Periodo: ' . $fFechaD . ' — ' . substr($fFechaH, 0, 10),
    $fFechaD !== ''                    => 'Desde: ' . $fFechaD,
    $fFechaH !== ''                    => 'Hasta: ' . substr($fFechaH, 0, 10),
    default                            => 'Todo el histórico',
};

// ── CSV ─────────────────────────────────────────────────────────────────────
if ($formato === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $nombreBase . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($out, $cabecera, ';');
    foreach ($rows as $r) fputcsv($out, $fila($r), ';');
    fclose($out);
    exit;
}

// ── Tabla HTML compartida por Excel y PDF ───────────────────────────────────
$totalSum = array_sum(array_map(fn($r) => (float)$r['total'], $rows));
$tablaHtml = '<table border="1" cellspacing="0" cellpadding="4" style="border-collapse:collapse;font-family:Arial,sans-serif;font-size:11px;width:100%">';
$tablaHtml .= '<thead><tr style="background:#0f172a;color:#fff">';
foreach ($cabecera as $h) $tablaHtml .= '<th style="padding:6px;text-align:left">' . htmlspecialchars($h, ENT_QUOTES) . '</th>';
$tablaHtml .= '</tr></thead><tbody>';
foreach ($rows as $i => $r) {
    $tablaHtml .= '<tr style="background:' . ($i % 2 ? '#f1f5f9' : '#ffffff') . '">';
    foreach ($fila($r) as $c) $tablaHtml .= '<td style="padding:5px">' . htmlspecialchars((string)$c, ENT_QUOTES) . '</td>';
    $tablaHtml .= '</tr>';
}
$tablaHtml .= '</tbody><tfoot><tr style="background:#e2e8f0;font-weight:bold">'
            . '<td colspan="6" style="padding:6px;text-align:right">TOTAL (' . count($rows) . ' pedidos)</td>'
            . '<td style="padding:6px">' . number_format($totalSum, 2, ',', '.') . '</td><td colspan="5"></td>'
            . '</tr></tfoot></table>';

// ── Excel (.xls compatible: HTML con Content-Type de Excel) ────────────────
if ($formato === 'excel') {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $nombreBase . '.xls"');
    echo "\xEF\xBB\xBF";
    echo '<html xmlns:x="urn:schemas-microsoft-com:office:excel"><head><meta charset="UTF-8">'
       . '<!--[if gte mso 9]><xml><x:ExcelWorkbook><x:ExcelWorksheets><x:ExcelWorksheet>'
       . '<x:Name>Pedidos</x:Name><x:WorksheetOptions><x:DisplayGridlines/></x:WorksheetOptions>'
       . '</x:ExcelWorksheet></x:ExcelWorksheets></x:ExcelWorkbook></xml><![endif]--></head><body>';
    echo '<h3>Pedidos a proveedores · ' . htmlspecialchars($tituloPeriodo, ENT_QUOTES) . '</h3>';
    echo $tablaHtml;
    echo '</body></html>';
    exit;
}

// ── PDF (vista imprimible con diálogo de impresión automático) ─────────────
header('Content-Type: text/html; charset=utf-8');
?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Pedidos a proveedores · Exportación PDF</title>
<style>
  @media print { .no-print { display: none; } @page { size: A4 landscape; margin: 12mm; } }
  body { font-family: Arial, sans-serif; color: #0f172a; margin: 24px; }
  h1 { font-size: 18px; margin: 0 0 4px; }
  .meta { color: #64748b; font-size: 11px; margin-bottom: 14px; }
  .no-print button { padding: 8px 16px; border-radius: 6px; border: 1px solid #cbd5e1; background: #0f172a; color: #fff; cursor: pointer; font-size: 12px; }
</style>
</head>
<body>
  <div class="no-print" style="margin-bottom:14px;display:flex;gap:8px;align-items:center">
    <button onclick="window.print()">🖨 Imprimir / Guardar como PDF</button>
    <span style="color:#64748b;font-size:11px">Usa «Guardar como PDF» en el destino de impresión.</span>
  </div>
  <h1>Pedidos a proveedores</h1>
  <p class="meta">NEXGESTION · <?php echo htmlspecialchars($tituloPeriodo, ENT_QUOTES); ?> · Generado el <?php echo date('d/m/Y H:i'); ?> · <?php echo count($rows); ?> pedido(s)</p>
  <?php echo $tablaHtml; ?>
  <script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 350); });</script>
</body>
</html>
<?php
exit;
