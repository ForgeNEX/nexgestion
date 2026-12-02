<?php
// action eventos_export — exporta el registro de eventos (CSV/Excel). Emite y termina.
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_automatizacion', 'permission' => 'rrss_automatizacion.ver', 'methods' => ['GET']]);
if (empty($__g['ok'])) { return $__g; }

require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/export.php';

$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Sin conexión de base de datos.']; }

try {
    $formato = (string) ($_GET['formato'] ?? 'csv');
    if (in_array($formato, ['xls', 'excel'], true)) { $formato = 'xlsx'; }
    if (!in_array($formato, ['csv', 'xlsx'], true)) { $formato = 'csv'; }
    $tipo = trim((string) ($_GET['tipo'] ?? ''));

    // Aislamiento: solo eventos de las marcas visibles para el usuario (+ globales).
    $marcas = gr_user_brands($pdo);
    $ids = array_map(static fn($m) => (int) $m['id'], $marcas);

    $sql = 'SELECT e.*, m.nombre AS marca_nombre, c.name AS cliente_nombre
            FROM gr_eventos e
            LEFT JOIN gr_marcas m ON m.id = e.marca_id
            LEFT JOIN clients c ON c.id = m.client_id
            WHERE (e.marca_id IS NULL' . ($ids ? ' OR e.marca_id IN (' . implode(',', $ids) . ')' : '') . ')';
    $args = [];
    if ($tipo !== '') { $sql .= ' AND e.tipo = ?'; $args[] = $tipo; }
    $sql .= ' ORDER BY e.id DESC LIMIT 2000';

    $st = $pdo->prepare($sql);
    $st->execute($args);

    $rows = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $e) {
        $rows[] = [
            'fecha' => (string) $e['created_at'],
            'evento' => (string) $e['tipo'],
            'cliente' => (string) ($e['cliente_nombre'] ?? ''),
            'marca' => (string) ($e['marca_nombre'] ?? ''),
            'entidad' => trim(((string) ($e['entidad'] ?? '')) . ' ' . ((string) ($e['entidad_id'] ?? ''))),
            'detalle' => (string) $e['detalle'],
        ];
    }

    gr_export_emit('rrss_eventos_' . date('Y-m-d'), $rows, [
        'fecha' => 'Fecha', 'evento' => 'Evento', 'cliente' => 'Cliente', 'marca' => 'Marca',
        'entidad' => 'Entidad', 'detalle' => 'Detalle',
    ], $formato);
    return;
} catch (Throwable $e) {
    error_log('[gestor_rrss eventos_export] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo exportar el registro de eventos.'];
}
