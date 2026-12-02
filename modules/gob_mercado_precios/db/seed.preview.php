<?php
/**
 * NEX Obras · gob_mercado_precios — seed de PREVIEW (SQLite del harness).
 *
 * Idempotente (guard seed.gobm). Siembra UN estudio de ejemplo con precios
 * introducidos a mano (metodo='manual'), NO resultados de internet inventados:
 * el preview no debe simular una búsqueda que no ha ocurrido. Sirve para ver la
 * pantalla con datos y probar la promoción al banco.
 */

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) return;

require_once __DIR__ . '/../lib.php';

try {
    if (!gob_table_exists($pdo, 'gob_mp_estudios') || !gob_table_exists($pdo, 'gob_settings')) return;
    if (gob_setting_get('seed.gobm') !== null) return;

    $pdo->prepare('INSERT INTO gob_mp_estudios
        (titulo, concepto, unidad, municipio, provincia, tipo_obra, consulta, proveedor, estado, notas, created_by, created_at, updated_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,1,' . gob_sql_now($pdo) . ',' . gob_sql_now($pdo) . ')')
        ->execute([
            'Movimiento de tierras · Carmona',
            'movimiento de tierras',
            'm3',
            'Carmona',
            'Sevilla',
            'obra_nueva',
            'precio movimiento de tierras m³ Carmona Sevilla España',
            'duckduckgo',
            'borrador',
            'Estudio de ejemplo del preview: los precios están introducidos a mano, no proceden de una búsqueda real.',
        ]);
    $estId = (int)$pdo->lastInsertId();

    $ejemplos = [
        ['Excavación en tierras con medios mecánicos', 'm3', 6.80, 8.20, 9.90, 'Tarifa de proveedor (ejemplo)', 'alta'],
        ['Carga y transporte a vertedero autorizado',  'm3', 9.50, 11.40, 13.20, 'Tarifa de proveedor (ejemplo)', 'alta'],
        ['Relleno y compactado con zahorra artificial', 'm3', 14.00, 16.75, 19.50, 'Precio de referencia (ejemplo)', 'media'],
    ];
    foreach ($ejemplos as [$concepto, $uni, $min, $med, $max, $fuente, $fiab]) {
        gobm_precio_insert($pdo, [
            'estudio_id'     => $estId,
            'concepto'       => $concepto,
            'descripcion'    => 'Dato de ejemplo del preview. Sustitúyelo por una búsqueda real.',
            'unidad'         => $uni,
            'precio_min'     => $min, 'precio_medio' => $med, 'precio_max' => $max,
            'incluye_iva'    => 0, 'incluye_mo' => 1,
            'municipio'      => 'Carmona', 'provincia' => 'Sevilla',
            'tipo_obra'      => 'obra_nueva',
            'fecha_vigencia' => date('Y-m-d'),
            'fuente_nombre'  => $fuente,
            'fiabilidad'     => $fiab,
            'metodo'         => 'manual',
            'verificado'     => 0,
            'notas'          => 'Seed de preview.',
        ]);
    }

    gobm_estudio_recalc($pdo, $estId);
    gob_setting_set('seed.gobm', (string)$estId, 'mercado_precios');
} catch (Throwable $e) {
    error_log('[seed gobm] ' . $e->getMessage());
}
