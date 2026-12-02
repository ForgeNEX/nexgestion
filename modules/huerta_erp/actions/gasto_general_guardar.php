<?php
/**
 * Contabilidad · alta/edición de un gasto general (alquiler, gestoría, seguros…).
 * POST: id?, fecha, categoria, proveedor, concepto, num_factura, base (€), iva_pct,
 * pagado (0/1), fecha_pago, notas. El IVA y el total se calculan aquí.
 */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['hue_contabilidad.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) {
    return ['ok' => false, 'error' => 'Base de datos no disponible.'];
}
require_once dirname(__DIR__) . '/includes/hue_contabilidad.php';

$id = (int) ($_POST['id'] ?? 0);
$fecha = tec_date((string) ($_POST['fecha'] ?? ''));
$categoria = (string) ($_POST['categoria'] ?? 'otros');
$proveedor = trim((string) ($_POST['proveedor'] ?? ''));
$concepto = trim((string) ($_POST['concepto'] ?? ''));
$numFactura = trim((string) ($_POST['num_factura'] ?? ''));
$base = tec_cents($_POST['base'] ?? '');
$ivaPct = tec_num($_POST['iva_pct'] ?? '21');
$pagado = !empty($_POST['pagado']) && (string) $_POST['pagado'] !== '0' ? 1 : 0;
$fechaPago = tec_date((string) ($_POST['fecha_pago'] ?? ''));
$notas = trim((string) ($_POST['notas'] ?? ''));

if ($fecha === '') {
    return ['ok' => false, 'error' => 'Indica la fecha del gasto (dd/mm/aaaa).'];
}
if ($concepto === '') {
    return ['ok' => false, 'error' => 'Indica el concepto del gasto.'];
}
if (!array_key_exists($categoria, hue_gg_categorias())) {
    return ['ok' => false, 'error' => 'Categoría no válida.'];
}
if ($base <= 0) {
    return ['ok' => false, 'error' => 'La base imponible debe ser mayor que 0.'];
}
if ($ivaPct < 0 || $ivaPct > 30) {
    return ['ok' => false, 'error' => 'El IVA debe estar entre 0 y 30 %.'];
}
$iva = (int) round($base * $ivaPct / 100);
$total = $base + $iva;
if ($pagado && $fechaPago === '') {
    $fechaPago = $fecha;
}
if (!$pagado) {
    $fechaPago = '';
}

try {
    $now = tec_now();
    $vals = [
        mb_substr($fecha, 0, 10), $categoria, $proveedor !== '' ? mb_substr($proveedor, 0, 191) : null, mb_substr($concepto, 0, 255),
        $numFactura !== '' ? mb_substr($numFactura, 0, 80) : null, $base, $ivaPct, $iva, $total, $pagado,
        $fechaPago !== '' ? $fechaPago : null, $notas !== '' ? mb_substr($notas, 0, 2000) : null,
    ];
    if ($id > 0) {
        $chk = $pdo->prepare('SELECT id FROM hue_gastos_generales WHERE id = ?');
        $chk->execute([$id]);
        if (!$chk->fetchColumn()) {
            return ['ok' => false, 'error' => 'El gasto ya no existe.'];
        }
        $st = $pdo->prepare('UPDATE hue_gastos_generales SET fecha = ?, categoria = ?, proveedor = ?, concepto = ?, num_factura = ?, base_cents = ?, iva_pct = ?, iva_cents = ?, total_cents = ?, pagado = ?, fecha_pago = ?, notas = ?, updated_at = ? WHERE id = ?');
        $st->execute(array_merge($vals, [$now, $id]));
        return ['ok' => true, 'message' => 'Gasto actualizado.', 'id' => $id];
    }
    $st = $pdo->prepare('INSERT INTO hue_gastos_generales (fecha, categoria, proveedor, concepto, num_factura, base_cents, iva_pct, iva_cents, total_cents, pagado, fecha_pago, notas, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $st->execute(array_merge($vals, [tec_user_id() ?: null, $now, $now]));
    return ['ok' => true, 'message' => 'Gasto registrado.', 'id' => (int) $pdo->lastInsertId()];
} catch (Throwable $e) {
    error_log('[huerta_erp] gasto_general_guardar: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el gasto. ¿Está actualizado el módulo?'];
}
