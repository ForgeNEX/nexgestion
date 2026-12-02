<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';

use App\AI\AIEngine;

$guard = inventario_action_bootstrap(__FILE__, ['inventario_resumen.ver'], ['POST']);
if (!$guard['ok']) {
    inventario_action_emit_json((int)($guard['http_status'] ?? 403), $guard);
}

header('Content-Type: application/json');

// AIEngine vive en <raíz>/src/AI; la profundidad del módulo varía según el entorno
// (producción: modules/inventario → 3 niveles; preview: inventario → 2 niveles).
if (!class_exists(AIEngine::class)) {
    $__aiEngine = null;
    foreach ([3, 2, 4] as $__lvl) {
        $__p = dirname(__DIR__, $__lvl) . '/src/AI/AIEngine.php';
        if (is_file($__p)) { $__aiEngine = $__p; break; }
    }
    if ($__aiEngine === null) {
        echo json_encode(['ok' => false, 'error' => 'Motor de IA no disponible en esta instalación (src/AI/AIEngine.php no encontrado).']);
        return;
    }
    require_once $__aiEngine;
}

$userId = (int)($guard['user_id'] ?? 0);
$dias   = max(30, min(90, (int)($_POST['dias_rotacion'] ?? 30)));

// ── 1. Recopilar contexto ──────────────────────────────────────────────────────
$productos   = [];
$pedidosActivos = [];
$alertasActivas = [];
$histPrecios = [];

try {
    // Productos con stock e info de proveedor habitual
    $drv = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $fechaDesde = date('Y-m-d', strtotime("-{$dias} days"));

    $st = $pdo->prepare(
        "SELECT p.id, p.nombre, p.codigo, p.categoria, p.unidad_medida,
                COALESCE(s.stock_actual,0) AS stock_actual,
                COALESCE(s.stock_minimo,0) AS stock_minimo,
                s.stock_maximo,
                s.proveedor_habitual_id,
                pv.nombre AS proveedor_nombre,
                pp.precio_compra AS precio_coste,
                COALESCE(rot.cantidad_total, 0) AS rotacion_{$dias}d
         FROM prov_productos p
         LEFT JOIN inv_stock s ON s.producto_id = p.id
         LEFT JOIN prov_proveedores pv ON pv.id = s.proveedor_habitual_id
         LEFT JOIN prov_proveedor_producto pp ON pp.producto_id = p.id AND pp.proveedor_id = s.proveedor_habitual_id
         LEFT JOIN (
             SELECT producto_id, SUM(cantidad) AS cantidad_total
             FROM inv_movimientos
             WHERE tipo = 'salida' AND created_at >= ?
             GROUP BY producto_id
         ) rot ON rot.producto_id = p.id
         WHERE p.activo = 1 AND s.id IS NOT NULL
         ORDER BY s.stock_actual ASC"
    );
    $st->execute([$fechaDesde]);
    $productos = $st->fetchAll(PDO::FETCH_ASSOC);

    // Pedidos activos no recibidos
    $st2 = $pdo->query(
        "SELECT ped.id, ped.numero_pedido, ped.proveedor_id, ped.estado,
                SUM(pl.cantidad) AS qty_total, GROUP_CONCAT(pl.producto_id) AS producto_ids
         FROM prov_pedidos ped
         JOIN prov_pedido_lineas pl ON pl.pedido_id = ped.id
         WHERE ped.estado IN ('enviado','confirmado','parcial')
         GROUP BY ped.id"
    );
    $pedidosActivos = $st2 ? $st2->fetchAll(PDO::FETCH_ASSOC) : [];

    // Alertas activas no resueltas
    $st3 = $pdo->query("SELECT producto_id, tipo FROM inv_alertas WHERE resuelta = 0");
    $alertasActivas = $st3 ? $st3->fetchAll(PDO::FETCH_ASSOC) : [];

    // Historial de precios últimos 90 días
    $fechaHp = date('Y-m-d', strtotime('-90 days'));
    $drv2 = $drv;
    $st4 = $pdo->prepare(
        "SELECT hp.proveedor_producto_id, pp.producto_id, pp.proveedor_id,
                hp.precio AS precio_nuevo, hp.precio_anterior,
                hp.fecha_registro
         FROM prov_historial_precios hp
         JOIN prov_proveedor_producto pp ON pp.id = hp.proveedor_producto_id
         WHERE hp.fecha_registro >= ?
         ORDER BY hp.fecha_registro DESC"
    );
    $st4->execute([$fechaHp]);
    $histPrecios = $st4->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => 'Error al recopilar datos de inventario.']);
    return;
}

if (empty($productos)) {
    echo json_encode(['ok' => false, 'error' => 'No hay productos con stock registrado para analizar.']);
    return;
}

// Construir índice de productos en pedidos activos (para exclusión)
$productosCubiertos = [];
foreach ($pedidosActivos as $ped) {
    $ids = explode(',', $ped['producto_ids'] ?? '');
    foreach ($ids as $pid) { $productosCubiertos[(int)$pid] = true; }
}

// ── 2. Llamada a IA Core ────────────────────────────────────────────────────────

$contextData = [
    'productos'           => array_map(fn($p) => [
        'id'          => (int)$p['id'],
        'nombre'      => $p['nombre'],
        'codigo'      => $p['codigo'],
        'categoria'   => $p['categoria'],
        'stock_actual' => (float)$p['stock_actual'],
        'stock_minimo' => (float)$p['stock_minimo'],
        'stock_maximo' => $p['stock_maximo'] !== null ? (float)$p['stock_maximo'] : null,
        'proveedor_id'  => (int)$p['proveedor_habitual_id'],
        'proveedor_nombre' => $p['proveedor_nombre'],
        'precio_coste'  => (float)($p['precio_coste'] ?? 0),
        'rotacion'      => (float)$p["rotacion_{$dias}d"],
        'cubierto_por_pedido' => isset($productosCubiertos[(int)$p['id']]),
    ], $productos),
    'pedidos_activos'      => count($pedidosActivos),
    'alertas_activas'      => $alertasActivas,
    'cambios_precio_recientes' => array_slice($histPrecios, 0, 20),
    'periodo_rotacion_dias' => $dias,
];

$systemPrompt = <<<'PROMPT'
Eres el asistente de gestión de inventario de NEXGESTION.
Analiza los datos de stock proporcionados y genera una sugerencia de pedido de compra.
Responde ÚNICAMENTE con JSON válido siguiendo exactamente el esquema indicado. Sin texto extra, sin bloques markdown.
Criterios de análisis:
- Prioriza productos con stock_actual <= stock_minimo
- Ten en cuenta la rotación: productos de alta rotación requieren mayor cantidad sugerida
- Excluye productos ya cubiertos por pedidos activos no recibidos
- Si el precio bajó recientemente, sugiere mayor cantidad
- Agrupa por proveedor para optimizar pedidos
- La cantidad sugerida debe llevar el stock al stock_maximo (si definido) o al 2×stock_minimo
Esquema JSON obligatorio:
{"resumen_texto":"string 3-4 frases","productos_sugeridos":[{"producto_id":0,"nombre":"","stock_actual":0,"stock_minimo":0,"cantidad_sugerida":0,"proveedor_id":0,"proveedor_nombre":"","precio_unitario":0,"total_estimado":0,"motivo":""}],"total_pedido_estimado":0,"alertas_criticas":["string"]}
PROMPT;

$engine = new AIEngine($pdo);
$aiResult = $engine->chatTask([
    ['role' => 'system', 'content' => $systemPrompt],
    ['role' => 'user',   'content' => 'Datos de inventario: ' . json_encode($contextData, JSON_UNESCAPED_UNICODE)],
], 'summary', [
    'temperature' => 0.2,
    'max_tokens' => 1400,
]);

if (!(bool) ($aiResult['ok'] ?? false)) {
    $msg = (string) ($aiResult['error'] ?? 'Error IA Core');
    echo json_encode(['ok' => false, 'error' => "Error en la IA: {$msg}"]);
    return;
}

$content   = (string) ($aiResult['content'] ?? '');
$content   = preg_replace('/```json|```/', '', $content);
$resultado = json_decode(trim($content), true);

if (!is_array($resultado) || !isset($resultado['productos_sugeridos'])) {
    echo json_encode(['ok' => false, 'error' => 'La IA devolvió una respuesta inesperada. Inténtalo de nuevo.']);
    return;
}

// Guardar sugerencia en BD
try {
    $pdo->prepare('INSERT INTO inv_ai_sugerencias (user_id, parametros_json, resultado_json, estado, generada_at) VALUES (?,?,?,?,?)')
        ->execute([$userId, json_encode(['dias' => $dias]), json_encode($resultado), 'pendiente', date('Y-m-d H:i:s')]);
    $sugerenciaId = (int)$pdo->lastInsertId();
} catch (Throwable $e) {
    $sugerenciaId = 0;
}

echo json_encode(['ok' => true, 'sugerencia_id' => $sugerenciaId, 'resultado' => $resultado]);
return;
