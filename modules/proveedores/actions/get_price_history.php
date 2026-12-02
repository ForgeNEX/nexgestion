<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_productos.ver'], ['GET']);
if (!$guard['ok']) {
    proveedores_action_emit_json((int)($guard['http_status'] ?? 403), $guard);
}
// GET — Devuelve HTML del historial de precios de un proveedor_producto_id

$ppId = (int)($_GET['pp_id'] ?? 0);
if ($ppId <= 0) {
    echo '<p class="label-mono text-[10px] text-red-600">Parámetros no válidos.</p>';
    return;
}

$prodNom = '';
$provNom = '';
$hist    = [];

try {
    $st = $pdo->prepare('SELECT p.nombre AS prod_nombre, pr.nombre AS prov_nombre FROM prov_proveedor_producto pp JOIN prov_productos p ON p.id=pp.producto_id JOIN prov_proveedores pr ON pr.id=pp.proveedor_id WHERE pp.id=? LIMIT 1');
    $st->execute([$ppId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        $prodNom = (string)$row['prod_nombre'];
        $provNom = (string)$row['prov_nombre'];
    }
} catch (Throwable $e) {}

try {
    $st = $pdo->prepare('SELECT COALESCE(fecha_cambio, fecha_registro) AS fecha_mostrar, precio, precio_anterior, moneda, usuario_nombre FROM prov_historial_precios WHERE proveedor_producto_id = ? ORDER BY id DESC LIMIT 200');
    $st->execute([$ppId]);
    $hist = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

$title = 'Historial de precios';
if ($prodNom) $title .= ' — ' . htmlspecialchars($prodNom, ENT_QUOTES);
if ($provNom) $title .= ' · ' . htmlspecialchars($provNom, ENT_QUOTES);

echo '<h4 class="font-display font-bold text-primary text-sm uppercase mb-3">' . $title . '</h4>';

if (empty($hist)) {
    echo '<p class="label-mono text-[10px] text-secondary italic">Sin historial de cambios de precio para este producto.</p>';
} else {
    echo '<div class="overflow-x-auto">';
    echo '<table class="w-full text-xs"><thead><tr class="border-b border-secondary/10 bg-neutral/30">';
    echo '<th class="px-2 py-1.5 text-left label-mono text-[9px] text-secondary font-normal">Fecha</th>';
    echo '<th class="px-2 py-1.5 text-right label-mono text-[9px] text-secondary font-normal">Precio anterior</th>';
    echo '<th class="px-2 py-1.5 text-right label-mono text-[9px] text-secondary font-normal">Precio nuevo</th>';
    echo '<th class="px-2 py-1.5 text-right label-mono text-[9px] text-secondary font-normal">Variación</th>';
    echo '<th class="px-2 py-1.5 text-left label-mono text-[9px] text-secondary font-normal">Usuario</th>';
    echo '</tr></thead><tbody class="divide-y divide-secondary/5">';
    $cnt = count($hist);
    for ($i = 0; $i < $cnt; $i++) {
        $h      = $hist[$i];
        $nuevo  = (float)$h['precio'];
        $mon    = htmlspecialchars((string)($h['moneda'] ?? 'EUR'), ENT_QUOTES);
        $ant    = $h['precio_anterior'] !== null ? (float)$h['precio_anterior'] : (isset($hist[$i + 1]) ? (float)$hist[$i + 1]['precio'] : null);
        $ts     = strtotime((string)$h['fecha_mostrar']);
        $fecha  = $ts ? date('d/m/Y H:i', $ts) : htmlspecialchars((string)$h['fecha_mostrar'], ENT_QUOTES);
        if ($ant !== null) {
            $diff = $nuevo - $ant;
            $pct  = $ant > 0 ? round($diff / $ant * 100, 1) : 0;
            $sign = $diff >= 0 ? '+' : '';
            if ($diff > 0.001)      $varHtml = '<span class="text-red-600">&#8593; ' . $sign . number_format($diff,2,',','.') . ' ' . $mon . ' (' . $sign . number_format($pct,1) . '%)</span>';
            elseif ($diff < -0.001) $varHtml = '<span class="text-emerald-600">&#8595; ' . number_format($diff,2,',','.') . ' ' . $mon . ' (' . number_format($pct,1) . '%)</span>';
            else                    $varHtml = '<span class="text-secondary">= Sin cambio</span>';
            $antHtml = number_format($ant,2,',','.') . ' ' . $mon;
        } else {
            $varHtml = '<span class="label-mono text-[9px] text-secondary/60 italic">Primera entrada</span>';
            $antHtml = '—';
        }
        $uname = !empty($h['usuario_nombre']) ? htmlspecialchars((string)$h['usuario_nombre'], ENT_QUOTES) : '—';
        echo '<tr class="hover:bg-neutral/20">';
        echo '<td class="px-2 py-1.5 text-secondary label-mono text-[9px] whitespace-nowrap">' . $fecha . '</td>';
        echo '<td class="px-2 py-1.5 text-right font-mono text-secondary">' . $antHtml . '</td>';
        echo '<td class="px-2 py-1.5 text-right font-mono text-primary font-semibold">' . number_format($nuevo,2,',','.') . ' ' . $mon . '</td>';
        echo '<td class="px-2 py-1.5 text-right whitespace-nowrap">' . $varHtml . '</td>';
        echo '<td class="px-2 py-1.5 text-secondary label-mono text-[9px]">' . $uname . '</td>';
        echo '</tr>';
    }
    echo '</tbody></table></div>';
}
